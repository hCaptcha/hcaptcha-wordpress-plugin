<?php
/**
 * ProtectContent class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\ProtectContent;

use Exception;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\DB;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use LearnPress\Filters\Course\CourseJsonFilter;
use WP_Comment;
use WP_Comment_Query;
use WP_Error;
use WP_Post;
use WP_Post_Type;
use WP_Query;
use WP_REST_Request;
use WP_REST_Response;
use WP_Term;
use WP_User;

/**
 * Class ProtectContent
 */
class ProtectContent {

	/**
	 * Nonce action.
	 */
	protected const ACTION = 'hcaptcha_protect_content';

	/**
	 * Nonce name.
	 */
	protected const NONCE = 'hcaptcha_protect_content_nonce';

	/**
	 * Cookie name.
	 */
	private const COOKIE_NAME = 'hcaptcha_content_protection';

	/**
	 * Browser session cookie name.
	 */
	private const SESSION_COOKIE_NAME = 'hcaptcha_content_protection_session';

	/**
	 * Cookie expiration.
	 *
	 * 5 minutes in seconds.
	 */
	private const COOKIE_EXPIRATION = 5 * MINUTE_IN_SECONDS;

	/**
	 * Number of random bytes in a clearance or session token.
	 */
	private const TOKEN_BYTES = 32;

	/**
	 * REST fields of a term, a user or a post type, which do not show the text of its archive page.
	 *
	 * Other fields come from plugins: the head of the page, custom fields, descriptions for search engines.
	 */
	private const ARCHIVE_FIELDS = [
		'avatar_urls',
		'count',
		'description',
		'has_archive',
		'hierarchical',
		'icon',
		'id',
		'link',
		'meta',
		'name',
		'parent',
		'rest_base',
		'rest_namespace',
		'slug',
		'taxonomies',
		'taxonomy',
		'template',
		'template_lock',
		'url',
	];

	/** Maximum permalink checks before the visibility index is ready. */
	private const REST_LIMIT = 100;

	/** Background indexing parameters. The time is in seconds. */
	private const INDEX_BATCH = 250;
	private const INDEX_TIME  = 10;
	private const INDEX_HOOK  = 'hcap_index_protected_content';
	private const INDEX_STATE = 'hcap_rest_index_state';
	private const INDEX_META  = '_hcap_rest_scope';
	private const INDEX_TYPES = 'hcap_content_post_types';

	/**
	 * Error message.
	 *
	 * @var string
	 */
	protected string $error_message = '';

	/**
	 * Request URI.
	 *
	 * @var string
	 */
	protected string $request_uri = '';

	/**
	 * Matched protected URL rule.
	 *
	 * Each configured rule is an authorization scope. The longest matching rule
	 * allows refreshes and navigation within that set without unlocking another
	 * configured set.
	 *
	 * @var string
	 */
	protected string $resource_scope = '';

	/**
	 * Configured URL rules used before and after WordPress resolves the request.
	 *
	 * @var string[]
	 */
	private array $protected_urls = [];

	/**
	 * REST requests denied by content protection.
	 *
	 * @var array<int, int>
	 */
	private array $denied_rest_requests = [];

	/**
	 * Protection status of listed posts in this request, keyed by post ID and clearance cookies.
	 *
	 * @var array<string, bool>
	 */
	private array $protected_posts = [];

	/**
	 * All registered visibility filters must recognize the same candidate lookup.
	 *
	 * @var WP_Query|null
	 */
	private static ?WP_Query $access_query = null;

	/**
	 * Store API product requests in progress, keyed by request ID for nested REST calls.
	 *
	 * @var array<int,bool>
	 */
	private array $store_requests = [];

	/**
	 * Product visibility SQL prepared before WooCommerce suppresses query execution.
	 *
	 * @var string[]
	 */
	private array $collection_filters = [];

	/**
	 * Slugs and parents of the terms being updated, keyed by term ID.
	 *
	 * @var array<int, array>
	 */
	private array $updated_terms = [];

	/**
	 * Maintain visibility independently of the visitor's cookies and activation rules.
	 * Cron and editor requests can change permalinks even when challenges are disabled for them.
	 */
	public function init_index(): void {
		// Local oEmbed resolution can switch to a site that has its own protection enabled.
		if ( is_multisite() ) {
			add_filter( 'oembed_request_post_id', [ $this, 'protect_oembed' ], PHP_INT_MAX );
		}

		if ( ! $this->load_rules() ) {
			return;
		}

		add_action( self::INDEX_HOOK, [ $this, 'build_index' ] );
		add_action( 'wp_after_insert_post', [ $this, 'index_post' ] );
		add_action( 'set_object_terms', [ $this, 'index_post' ] );
		add_action( 'edit_terms', [ $this, 'remember_term' ], 10, 2 );
		add_action( 'edited_term', [ $this, 'check_term_url' ], 10, 3 );
		add_action( 'delete_term', [ $this, 'refresh_index' ] );
		add_action( 'profile_update', [ $this, 'check_author_url' ], 10, 2 );
		add_action( 'post_updated', [ $this, 'check_parent_url' ], 10, 3 );
		add_action( 'init', [ $this, 'schedule_index' ] );
		add_action( 'registered_post_type', [ $this, 'remember_post_type' ], 10, 2 );
		add_action( 'wp_loaded', [ $this, 'index_registered_types' ] );
		foreach ( get_post_types( [], 'objects' ) as $type ) {
			$this->remember_post_type( $type->name, $type );
		}
	}

	/**
	 * Keep canonical post-type definitions even when another request does not register them.
	 *
	 * @param string       $name Post type name.
	 * @param WP_Post_Type $type Registered post type.
	 */
	public function remember_post_type( string $name, WP_Post_Type $type ): void {
		$rewrite = false;
		if ( false !== $type->rewrite ) {
			$args    = is_array( $type->rewrite ) ? $type->rewrite : [];
			$rewrite = [
				'slug'       => ! empty( $args['slug'] ) ? $args['slug'] : $name,
				'with_front' => $args['with_front'] ?? true,
			];
		}
		$definition = [ $rewrite, $type->hierarchical, $type->query_var, $type->public, $type->publicly_queryable, $type->show_in_rest ];
		$types      = (array) get_option( self::INDEX_TYPES, [] );
		if ( ( $types[ $name ] ?? null ) === $definition ) {
			return;
		}

		$types[ $name ] = $definition;
		ksort( $types );
		update_option( self::INDEX_TYPES, $types, false );
	}

	/** Read configured scopes without evaluating visitor clearance. */
	private function load_rules(): bool {
		$settings = hcaptcha()->settings();

		if ( ! $settings || ! $settings->is_on( 'protect_content' ) ) {
			return false;
		}

		$urls                 = array_map( 'trim', explode( "\n", $settings->get( 'protected_urls' ) ) );
		$this->protected_urls = array_filter( $urls ) ?: [ '/' ];

		return true;
	}

	/** Scope metadata must never be reused across different URL policies. */
	private function index_version(): string {
		$options = [];
		foreach ( [ 'permalink_structure', 'show_on_front', 'page_on_front', 'page_for_posts', 'default_category', 'category_base', 'tag_base', 'rewrite_rules', self::INDEX_TYPES ] as $option ) {
			$options[ $option ] = get_option( $option );
		}

		// Persisted rewrite rules change when WordPress rebuilds its routes. Runtime
		// post types and rewrite objects can differ between admin, cron and frontend requests.
		return hash( 'sha256', wp_json_encode( [ 4, $this->get_site_url(), $options, $this->protected_urls ] ) );
	}

	/** Get the address of the site. Unlike home_url(), it depends neither on the current language nor on the scheme of the request. */
	private function get_site_url(): string {
		return untrailingslashit( set_url_scheme( (string) get_option( 'home' ), 'https' ) );
	}

	/** Whether every post has its visibility for the current rules. */
	private function is_index_ready(): bool {
		$state = (array) get_option( self::INDEX_STATE, [] );

		if ( ( $state['ready'] ?? '' ) !== $this->index_version() ) {
			return false;
		}
		foreach ( array_keys( $state['pending_types'] ?? [] ) as $name ) {
			if ( $this->is_indexed_type( $name ) ) {
				return false;
			}
		}

		return true;
	}

	/** Schedule bounded background work only while a rebuild is needed. */
	public function schedule_index(): void {
		$state = (array) get_option( self::INDEX_STATE, [] );

		if ( ( isset( $state['after'] ) || ( $state['ready'] ?? '' ) !== $this->index_version() ) && ! wp_next_scheduled( self::INDEX_HOOK ) ) {
			wp_schedule_single_event( time() + 1, self::INDEX_HOOK );
		}
	}

	/**
	 * Check all posts again: changes to shared permalink components can affect multiple posts.
	 * The current index stays in use meanwhile.
	 */
	public function refresh_index(): void {
		$state = (array) get_option( self::INDEX_STATE, [] );

		$state['after']  = 0;
		$state['change'] = microtime( true );

		update_option( self::INDEX_STATE, $state, false );
		$this->schedule_index();
	}

	/**
	 * Remember the parts of a term that posts can have in their URLs.
	 *
	 * @param int|mixed    $term_id  Term ID.
	 * @param string|mixed $taxonomy Taxonomy.
	 */
	public function remember_term( $term_id, $taxonomy = '' ): void {
		$this->updated_terms[ (int) $term_id ] = $this->get_term_url_parts( (int) $term_id, (string) $taxonomy );
	}

	/**
	 * Check posts again after a term gets another slug or parent.
	 *
	 * @param int|mixed    $term_id  Term ID.
	 * @param int|mixed    $tt_id    Term taxonomy ID.
	 * @param string|mixed $taxonomy Taxonomy.
	 *
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function check_term_url( $term_id, $tt_id = 0, $taxonomy = '' ): void {
		$term_id = (int) $term_id;
		$before  = $this->updated_terms[ $term_id ] ?? null;

		unset( $this->updated_terms[ $term_id ] );

		if ( $before !== $this->get_term_url_parts( $term_id, (string) $taxonomy ) ) {
			$this->refresh_index();
		}
	}

	/**
	 * Get the parts of a term that posts can have in their URLs.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 */
	private function get_term_url_parts( int $term_id, string $taxonomy ): array {
		$term = get_term( $term_id, $taxonomy );

		return $term instanceof WP_Term ? [ $term->slug, $term->parent ] : [];
	}

	/**
	 * Check posts again after an author gets another slug. Orders and logins update profiles too.
	 *
	 * @param int|mixed     $user_id User ID.
	 * @param WP_User|mixed $before  Original user.
	 */
	public function check_author_url( $user_id, $before = null ): void {
		$user = get_userdata( (int) $user_id );

		if ( $user && $before instanceof WP_User && $user->user_nicename === $before->user_nicename ) {
			return;
		}

		$this->refresh_index();
	}

	/**
	 * Rebuild descendant URLs after a parent moves.
	 *
	 * @param int|mixed     $id     Post ID.
	 * @param WP_Post|mixed $after  Updated post.
	 * @param WP_Post|mixed $before Original post.
	 */
	public function check_parent_url( $id, $after = null, $before = null ): void {
		if (
			! $after instanceof WP_Post ||
			! $before instanceof WP_Post ||
			! is_post_type_hierarchical( $after->post_type ) ||
			( $after->post_name === $before->post_name && $after->post_parent === $before->post_parent )
		) {
			return;
		}

		$children = get_children(
			[
				'post_parent' => (int) $id,
				'post_type'   => [ $after->post_type, 'attachment' ],
				'numberposts' => 1,
				'fields'      => 'ids',
			]
		);

		if ( $children ) {
			$this->refresh_index();
		}
	}

	/** Index posts outside the REST request, until the time is over. */
	public function build_index(): void {
		$deadline = time() + self::INDEX_TIME;

		// Every batch loads posts to the memory: go on only when it can be freed.
		while ( $this->index_batch() && time() < $deadline && wp_cache_supports( 'flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}

		$this->schedule_index();
	}

	/**
	 * Index one batch by primary key.
	 *
	 * @return bool Whether some posts are left.
	 */
	private function index_batch(): bool {
		global $wpdb;

		$state   = $this->read_index_state();
		$version = $this->index_version();
		$after   = ( $state['version'] ?? $version ) === $version ? (int) ( $state['after'] ?? 0 ) : 0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Seek by ID without an unbounded offset or a count query.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM $wpdb->posts WHERE ID > %d AND post_type <> 'revision' ORDER BY ID LIMIT %d",
				$after,
				self::INDEX_BATCH
			)
		);

		$pending = $this->index_batch_posts( $ids, $state, $version );

		// An address has changed meanwhile, and this batch can have the previous one.
		if ( $this->read_index_state() !== $state ) {
			return true;
		}

		$next = [ 'ready' => $version ];
		$left = count( $ids ) === self::INDEX_BATCH;

		if ( $left ) {
			// Posts of an index for other rules are being overwritten, so it must not be used again.
			$next = [
				'ready'   => ( $state['ready'] ?? '' ) === $version ? $version : '',
				'version' => $version,
				'after'   => (int) end( $ids ),
			];
		}
		if ( $pending ) {
			$next['pending_types'] = $pending;
		}

		update_option( self::INDEX_STATE, $next, false );

		return $left;
	}

	/**
	 * Index available posts and retain coverage gaps for conditionally registered types.
	 *
	 * @param array  $ids     Post IDs in this batch.
	 * @param array  $state   Previous index state.
	 * @param string $version Current policy version.
	 *
	 * @return array Types requiring a later batch.
	 */
	private function index_batch_posts( array $ids, array $state, string $version ): array {
		$pending = ( $state['version'] ?? $state['ready'] ?? '' ) === $version ? ( $state['pending_types'] ?? [] ) : [];
		_prime_post_caches( $ids, true, true );
		foreach ( $ids as $id ) {
			$post = get_post( (int) $id );
			if ( $post && ! post_type_exists( $post->post_type ) ) {
				$pending[ $post->post_type ] = 0;
			}
			$this->index_post( (int) $id );
		}

		return $pending;
	}

	/** Finish one bounded batch for a type that was absent during background indexing. */
	public function index_registered_types(): void {
		global $wpdb;

		if ( empty( get_option( self::INDEX_STATE, [] )['pending_types'] ) ) {
			return;
		}

		$state = $this->read_index_state();
		if ( ( $state['ready'] ?? '' ) !== $this->index_version() || isset( $state['after'] ) ) {
			return;
		}
		foreach ( $state['pending_types'] ?? [] as $name => $after ) {
			if ( ! $this->is_indexed_type( $name ) ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Seek a bounded batch only while this conditional type is registered.
			$ids = $wpdb->get_col(
				$wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type = %s AND ID > %d ORDER BY ID LIMIT %d", $name, (int) $after, self::REST_LIMIT )
			);
			_prime_post_caches( $ids, true, true );
			foreach ( $ids as $id ) {
				$this->index_post( (int) $id );
			}
			$this->advance_type_index( $state, $name, $ids );
			return;
		}
	}

	/**
	 * Advance a conditional type only if no other request changed the index meanwhile.
	 *
	 * @param array  $state Original index state.
	 * @param string $name Post type name.
	 * @param array  $ids   Indexed post IDs.
	 */
	private function advance_type_index( array $state, string $name, array $ids ): void {
		$next = $state;
		if ( count( $ids ) === self::REST_LIMIT ) {
			$next['pending_types'][ $name ] = (int) end( $ids );
		} else {
			unset( $next['pending_types'][ $name ] );
		}
		if ( ! $next['pending_types'] ) {
			unset( $next['pending_types'] );
		}
		if ( $this->read_index_state() === $state ) {
			update_option( self::INDEX_STATE, $next, false );
		}
	}

	/** Read the state from the database: another request could change it during the indexing. */
	private function read_index_state(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The cached value can be outdated.
		$state = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", self::INDEX_STATE ) );

		return (array) maybe_unserialize( $state );
	}

	/**
	 * Record the most specific rule for a permalink, never a user's clearance.
	 *
	 * @param int|mixed $id Post ID.
	 */
	public function index_post( $id ): void {
		$id   = (int) $id;
		$post = $id ? get_post( $id ) : null;

		if ( ! $post || ! $this->is_indexed_type( $post->post_type ) ) {
			return;
		}

		$permalink = get_permalink( $post );

		if ( ! $permalink ) {
			delete_post_meta( $id, self::INDEX_META );
			return;
		}

		$scope = $this->match_resource_scope( $this->normalize_url( $permalink, true ) );
		update_post_meta( $id, self::INDEX_META, $this->scope_value( $scope ) );
	}

	/**
	 * Whether posts of this type have public addresses or REST routes, so the index has their visibility.
	 *
	 * @param string $post_type Post type.
	 */
	private function is_indexed_type( string $post_type ): bool {
		$object = get_post_type_object( $post_type );

		return $object && ( $object->show_in_rest || is_post_type_viewable( $object ) );
	}

	/**
	 * Derive a site-local visibility value for a rule.
	 *
	 * @param string $scope URL rule, or an empty string for public content.
	 */
	private function scope_value( string $scope ): string {
		return hash( 'sha256', $this->index_version() . $scope );
	}

	/** Remove the visibility index on uninstall. */
	public static function delete_index(): void {
		wp_clear_scheduled_hook( self::INDEX_HOOK );
		delete_option( self::INDEX_STATE );
		delete_option( self::INDEX_TYPES );
		delete_post_meta_by_key( self::INDEX_META );
	}

	/**
	 * Init class.
	 *
	 * @return void
	 */
	public function init(): void {
		$this->resource_scope       = '';
		$this->protected_urls       = [];
		$this->denied_rest_requests = [];
		$this->protected_posts      = [];

		$enabled = $this->load_rules();
		if ( $enabled || is_multisite() ) {
			add_action( 'init', [ $this, 'forbid_caching_after_clearance' ], -PHP_INT_MAX );
			add_action( 'template_redirect', [ $this, 'forbid_caching_after_clearance' ], -PHP_INT_MAX );
			add_filter( 'oembed_request_post_id', [ $this, 'protect_oembed' ], PHP_INT_MAX );
			add_filter( 'em_event_password_required', [ $this, 'protect_event' ], PHP_INT_MAX, 2 );
			add_filter( 'bp_activity_get', [ $this, 'protect_activity_collection' ], PHP_INT_MAX );
			add_filter( 'bp_activity_get_specific', [ $this, 'protect_activity_collection' ], PHP_INT_MAX );
			add_filter( 'bp_activity_get_embed_excerpt', [ $this, 'protect_activity_excerpt' ], PHP_INT_MAX );
			( new NativeExports( $this ) )->init_hooks();
			( new ForumFeeds( $this ) )->init_hooks();
		}

		if ( ! $enabled ) {
			return;
		}

		add_filter( 'the_comments', [ $this, 'protect_comments' ], PHP_INT_MAX, 2 );
		add_filter( 'bbp_has_topics', [ $this, 'protect_topics' ], PHP_INT_MAX, 2 );
		add_filter( 'learn-press/layout/list-courses/item/section/bottom/end', [ $this, 'protect_course_excerpt' ], PHP_INT_MAX, 2 );
		add_filter( 'mec_ical_single_description', [ $this, 'protect_calendar_description' ], PHP_INT_MAX, 2 );
		add_action( 'wpdm_onstart_download', [ $this, 'protect_download' ], -PHP_INT_MAX );
		add_filter( 'wpdiscuz_ajax_callbacks', [ $this, 'protect_discuz_message' ], PHP_INT_MAX, 2 );
		add_filter( 'tutor_course_additional_info', [ $this, 'protect_course_info' ], PHP_INT_MAX, 2 );
		if ( Request::is_xml_rpc() ) {
			add_filter( 'xmlrpc_methods', [ $this, 'protect_ping_methods' ], PHP_INT_MAX );
			add_filter( 'xmlrpc_prepare_comment', [ $this, 'protect_xmlrpc_comment' ], PHP_INT_MAX, 2 );
			add_filter( 'xmlrpc_prepare_post', [ $this, 'protect_xmlrpc_post' ], PHP_INT_MAX, 2 );
			add_filter( 'xmlrpc_prepare_page', [ $this, 'protect_xmlrpc_post' ], PHP_INT_MAX, 2 );

			return;
		}

		( new ActivityPub( $this ) )->init_hooks();

		add_action( 'rest_api_init', [ $this, 'init_rest_hooks' ], PHP_INT_MAX );
		add_filter( 'rest_request_after_callbacks', [ $this, 'protect_rest_response' ], PHP_INT_MAX, 3 );
		add_filter( 'rest_dispatch_request', [ $this, 'protect_store_request' ], 10, 3 );
		add_filter( 'rest_request_after_callbacks', [ $this, 'protect_store_response' ], PHP_INT_MAX, 3 );
		add_filter( 'rest_request_after_callbacks', [ $this, 'protect_store_terms' ], PHP_INT_MAX, 3 );
		add_filter( 'posts_where', [ $this, 'protect_store_query' ], PHP_INT_MAX, 2 );
		add_filter( 'rest_dispatch_request', [ $this, 'protect_yoast_head' ], 10, 3 );
		add_filter( 'rest_request_after_callbacks', [ $this, 'protect_rank_math_head' ], PHP_INT_MAX, 3 );
		add_filter( 'the_posts', [ $this, 'protect_listed_posts' ], PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_pre_product_filter_data', [ $this, 'protect_filter_data' ], PHP_INT_MAX, 4 );
		foreach ( [ 'product', 'product_variation' ] as $type ) {
			add_filter( 'woocommerce_' . $type . '_get_description', [ $this, 'protect_cart_description' ], PHP_INT_MAX, 2 );
			add_filter( 'woocommerce_' . $type . '_get_short_description', [ $this, 'protect_cart_description' ], PHP_INT_MAX, 2 );
		}
		add_filter( 'bp_rest_activity_prepare_value', [ $this, 'protect_activity' ], PHP_INT_MAX, 3 );
		add_action( 'mec-ajax-load-single-page-before', [ $this, 'protect_event_modal' ], 0 );
		add_filter( 'lp/rest-api/frontend/course/archive_course/courses', [ $this, 'protect_course' ], PHP_INT_MAX );
		add_filter( 'lp/services/courses/filter', [ $this, 'protect_course_query' ], PHP_INT_MAX );
		add_filter( 'em_event_output_placeholder', [ $this, 'protect_event_excerpt' ], PHP_INT_MAX, 3 );
		add_filter( 'rest_dispatch_request', [ $this, 'protect_dynamic_preview' ], 10, 3 );
		add_filter( 'woocommerce_available_variation', [ $this, 'protect_variation' ], PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_short_description', [ $this, 'protect_quick_view' ], PHP_INT_MAX );
		add_filter( 'fusion_live_search_query_args', [ $this, 'scope_cached_query' ], PHP_INT_MAX );
		add_filter( 'eael/load_more/prepare_query', [ $this, 'protect_load_more' ], PHP_INT_MAX );
		add_filter( 'woocommerce_shortcode_products_query_results', [ $this, 'protect_shortcode_products' ], PHP_INT_MAX );
		add_filter( 'woocommerce_related_products', [ $this, 'protect_product_ids' ], PHP_INT_MAX );
		add_filter( 'posts_where', [ $this, 'protect_search' ], PHP_INT_MAX, 2 );
		add_filter( 'getarchives_where', [ $this, 'protect_archives' ], PHP_INT_MAX, 2 );
		add_filter( 'get_previous_post_where', [ $this, 'protect_adjacent' ], PHP_INT_MAX, 5 );
		add_filter( 'get_next_post_where', [ $this, 'protect_adjacent' ], PHP_INT_MAX, 5 );
		add_filter( 'wp_get_nav_menu_items', [ $this, 'protect_menu_items' ], PHP_INT_MAX );
		add_filter( 'render_block_core/navigation-link', [ $this, 'protect_navigation_block' ], PHP_INT_MAX, 2 );
		add_filter( 'render_block_core/navigation-submenu', [ $this, 'protect_navigation_block' ], PHP_INT_MAX, 2 );
		add_filter( 'get_pages', [ $this, 'protect_pages' ], PHP_INT_MAX );

		if ( ! Request::is_frontend() ) {
			return;
		}

		// Do not use Request::filter_input() here: sanitize_text_field() strips
		// percent-encoded octets and can make routed URLs miss the protection list.
		$request_uri = '';

		if ( isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$request_uri = wp_unslash( $_SERVER['REQUEST_URI'] );
		}

		$this->request_uri    = $this->normalize_url( $request_uri );
		$request_uri          = $this->normalize_url( $request_uri, true );
		$this->resource_scope = $this->match_resource_scope( $request_uri );

		$this->init_hooks();
	}

	/**
	 * Register a response guard for every REST-enabled post type.
	 *
	 * @return void
	 */
	public function init_rest_hooks(): void {
		add_filter( 'rest_post_search_query', [ $this, 'protect_rest_query' ], PHP_INT_MAX, 2 );

		foreach ( get_post_types( [ 'show_in_rest' => true ] ) as $post_type ) {
			add_filter( 'rest_' . $post_type . '_query', [ $this, 'protect_rest_query' ], PHP_INT_MAX, 2 );
			add_filter( 'rest_prepare_' . $post_type, [ $this, 'protect_rest_post' ], PHP_INT_MAX, 3 );
		}
		add_filter( 'rest_prepare_wp_navigation', [ $this, 'protect_rest_navigation' ], PHP_INT_MAX, 3 );

		foreach ( get_taxonomies( [ 'show_in_rest' => true ] ) as $taxonomy ) {
			add_filter( 'rest_prepare_' . $taxonomy, [ $this, 'protect_term' ], PHP_INT_MAX, 2 );
		}

		add_filter( 'rest_prepare_user', [ $this, 'protect_author' ], PHP_INT_MAX, 2 );
		add_filter( 'rest_prepare_post_type', [ $this, 'protect_post_type' ], PHP_INT_MAX, 2 );
		add_filter( 'rest_comment_query', [ $this, 'protect_rest_comment_query' ], PHP_INT_MAX, 2 );
		add_action( 'pre_get_comments', [ $this, 'protect_store_reviews' ], PHP_INT_MAX );
		add_filter( 'comments_clauses', [ $this, 'restrict_comment_posts' ], PHP_INT_MAX, 2 );
		add_filter( 'rest_prepare_comment', [ $this, 'protect_rest_comment' ], PHP_INT_MAX, 3 );
	}

	/**
	 * Limit comment collections before WordPress calculates totals, including HEAD and count queries.
	 *
	 * @param array|mixed     $args    Native query arguments.
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return array
	 */
	public function protect_rest_comment_query( $args, WP_REST_Request $request ): array {
		$args = (array) $args;

		if ( ! $this->is_rest_read( $request ) || current_user_can( 'moderate_comments' ) ) {
			return $args;
		}

		return $this->filter_comment_access( $args );
	}

	/**
	 * WooCommerce runs a direct WP_Comment_Query for both reviews and the fallback count.
	 *
	 * @param WP_Comment_Query $query Native comment query.
	 */
	public function protect_store_reviews( WP_Comment_Query $query ): void {
		$args = $query->query_vars;
		if ( 'review' !== $args['type'] || 0 !== strpos( (string) $args['cache_domain'], 'wc_store_api_product_reviews_' ) || current_user_can( 'moderate_comments' ) ) {
			return;
		}

		$query->query_vars = $this->filter_comment_access( $args );
	}

	/**
	 * Apply post visibility before counting comments.
	 *
	 * @param array $args Native comment query arguments.
	 */
	private function filter_comment_access( array $args ): array {
		$posts = wp_parse_id_list( $args['post__in'] ?? [] );

		if ( $posts && count( $posts ) <= self::REST_LIMIT ) {
			$allowed = array_filter(
				$posts,
				function ( $id ) {
					return current_user_can( 'edit_post', $id ) || ! $this->is_post_id_protected( $id );
				}
			);

			if ( $allowed ) {
				$args['post__in'] = array_values( $allowed );
			} else {
				$args['comment__in'] = [ 0 ];
			}

			return $args;
		}

		if ( ! $this->is_index_ready() ) {
			// Check a bounded set of candidate comments while post visibility is being indexed.
			$this->schedule_index();
			$probe = array_merge(
				$args,
				[
					'count'         => false,
					'cache_domain'  => 'hcap_comment_probe_' . ( $args['cache_domain'] ?? 'core' ),
					'number'        => self::REST_LIMIT,
					'offset'        => 0,
					'fields'        => '',
					'no_found_rows' => true,
				]
			);

			$comments            = $this->filter_protected_comments( get_comments( $probe ) );
			$args['comment__in'] = wp_list_pluck( $comments, 'comment_ID' ) ?: [ 0 ];

			return $args;
		}

		// WP_Comment_Query ignores custom query variables when generating its cache key.
		$args['hcap_post_scopes'] = $this->visible_scopes();
		$args['cache_domain']     = ( $args['cache_domain'] ?? 'core' ) . ':' . md5( wp_json_encode( $args['hcap_post_scopes'] ) . wp_cache_get_last_changed( 'posts' ) );

		return $args;
	}

	/**
	 * Match the parent post's visibility index without duplicating comment rows.
	 *
	 * @param array|mixed      $clauses Query clauses.
	 * @param WP_Comment_Query $query   Comment query.
	 *
	 * @return array
	 */
	public function restrict_comment_posts( $clauses, WP_Comment_Query $query ): array {
		global $wpdb;

		$clauses = (array) $clauses;
		$scopes  = $query->query_vars['hcap_post_scopes'] ?? [];

		if ( ! isset( $scopes[0] ) ) {
			return $clauses;
		}

		// A visitor can hold one clearance in addition to the public scope.
		$condition = $wpdb->prepare(
			"EXISTS (SELECT 1 FROM $wpdb->postmeta AS hcap_scope WHERE hcap_scope.post_id = $wpdb->comments.comment_post_ID
				AND hcap_scope.meta_key = %s AND hcap_scope.meta_value IN (%s, %s))",
			self::INDEX_META,
			$scopes[0],
			$scopes[1] ?? $scopes[0]
		);

		$clauses['where'] = empty( $clauses['where'] ) ? $condition : '(' . $clauses['where'] . ') AND ' . $condition;

		return $clauses;
	}

	/**
	 * Suppress a comment on a protected post before it enters a REST response.
	 *
	 * Comment collections are filtered by the_comments, but a single comment is loaded by ID.
	 *
	 * @param mixed           $response Prepared response.
	 * @param WP_Comment      $comment  Server-selected comment.
	 * @param WP_REST_Request $request  REST request.
	 *
	 * @return mixed
	 */
	public function protect_rest_comment( $response, $comment, WP_REST_Request $request ) {
		if (
			! $response instanceof WP_REST_Response ||
			! $comment instanceof WP_Comment ||
			! $this->is_rest_read( $request ) ||
			! $this->is_comment_hidden( $comment )
		) {
			return $response;
		}

		$this->denied_rest_requests[ spl_object_id( $request ) ] = 403;

		return new WP_REST_Response( [], 403 );
	}

	/**
	 * Do not embed a protected post: the oEmbed response carries its title and author.
	 *
	 * @param int|mixed $post_id Post ID selected by the oEmbed endpoint.
	 *
	 * @return int|mixed
	 */
	public function protect_oembed( $post_id ) {
		if ( ! is_numeric( $post_id ) || (int) $post_id <= 0 ) {
			return $post_id;
		}

		$post_id = (int) $post_id;
		$target  = $this;
		if ( is_multisite() ) {
			// Settings refresh on switch_blog. Keep the requesting site's rules and ID cache intact.
			$target = new self();
			if ( ! $target->load_rules() ) {
				return $post_id;
			}
		}

		if ( ! $target->is_rest_post_protected( get_post( $post_id ) ) ) {
			return $post_id;
		}

		return 0;
	}

	/**
	 * Suppress a protected resource before it enters a REST response.
	 *
	 * @param mixed           $response Prepared response.
	 * @param WP_Post         $post     Server-selected post.
	 * @param WP_REST_Request $request  REST request.
	 *
	 * @return mixed
	 */
	public function protect_rest_post( $response, WP_Post $post, WP_REST_Request $request ) {
		if ( ! $response instanceof WP_REST_Response || ! $this->is_rest_read( $request ) ) {
			return $response;
		}

		if ( ! $this->is_rest_post_protected( $post ) ) {
			return $response;
		}

		$this->denied_rest_requests[ spl_object_id( $request ) ] = 403;

		return new WP_REST_Response( [], 403 );
	}

	/**
	 * Remove uncleared posts before REST queries calculate totals and pages.
	 *
	 * Search results do not pass through rest_prepare_post. Excluding IDs in
	 * native searches and collections also protects keyword counts.
	 *
	 * @param array|mixed     $query_args Native search query arguments.
	 * @param WP_REST_Request $request    REST request.
	 *
	 * @return array
	 */
	public function protect_rest_query( $query_args, WP_REST_Request $request ): array {
		$query_args = (array) $query_args;

		if ( ! $this->is_rest_read( $request ) ) {
			return $query_args;
		}

		$types = (array) ( $query_args['post_type'] ?? 'post' );

		// An author may edit only some of the requested posts.
		if ( $this->can_edit_post_types( $types ) ) {
			return $query_args;
		}

		if ( ! $this->is_index_ready() ) {
			$this->schedule_index();

			return $this->filter_by_post_access( $query_args );
		}

		$query_args['hcap_rest_collection'] = true;

		if ( is_user_logged_in() ) {
			// Query arguments have no place for a condition on own posts, so it is added to SQL.
			$query_args['hcap_rest_user'] = true;

			return $query_args;
		}

		$condition = [
			'key'     => self::INDEX_META,
			'value'   => $this->visible_scopes(),
			'compare' => 'IN',
		];

		// Preserve existing OR groups and apply visibility before SQL pagination and counts.
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A single private meta key avoids materializing the entire result set in PHP.
		$query_args['meta_query'] = empty( $query_args['meta_query'] )
			? [ $condition ]
			: [
				'relation' => 'AND',
				$query_args['meta_query'],
				$condition,
			];

		return $query_args;
	}

	/**
	 * Get the public scope and any scope cleared by this visitor.
	 *
	 * @return string[]
	 */
	private function visible_scopes(): array {
		$visible  = [ $this->scope_value( '' ) ];
		$previous = $this->resource_scope;

		foreach ( $this->protected_urls as $scope ) {
			$this->resource_scope = $scope;
			if ( $this->is_valid_cookie() ) {
				$visible[] = $this->scope_value( $scope );
				break;
			}
		}

		$this->resource_scope = $previous;

		return $visible;
	}

	/**
	 * While the background index builds, expose only a bounded, checked prefix.
	 * Never return unchecked IDs, including on REST search and explicit include lists.
	 *
	 * @param array $args Original REST query.
	 */
	private function filter_by_post_access( array $args ): array {
		$size   = max( 1, (int) ( $args['posts_per_page'] ?? 10 ) );
		$offset = $args['offset'] ?? ( max( 1, (int) ( $args['paged'] ?? 1 ) ) - 1 ) * $size;
		$limit  = min( self::REST_LIMIT, max( 16, (int) $offset + 2 * $size ) );
		$probe  = array_merge(
			$args,
			[
				'fields'              => 'ids',
				'posts_per_page'      => $limit,
				'paged'               => 1,
				'offset'              => 0,
				'nopaging'            => false,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			]
		);

		// Skip our visibility SQL only for this lookup. Other filters may start their own queries.
		$previous           = self::$access_query;
		self::$access_query = new WP_Query();
		try {
			$ids = array_unique( array_slice( self::$access_query->query( $probe ), 0, $limit ) );
		} finally {
			self::$access_query = $previous;
		}

		if ( $ids ) {
			_prime_post_caches( $ids, true, false );
		}

		$visible = [];

		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post && ! $this->is_rest_post_protected( $post ) ) {
				$visible[] = $post->ID;
			}
		}

		$args['post__in'] = $visible ?: [ 0 ];

		return $args;
	}

	/**
	 * Remove protected posts before a feed or a listing prints their content.
	 *
	 * Search results, the blog index, archives, and post blocks print the excerpt or
	 * the full content of posts that the visitor has not cleared. The singular main
	 * query is left to the challenge page.
	 *
	 * Third-party code can apply the_posts with one argument or after a filter returned a non-array.
	 *
	 * @param array|mixed   $posts Query results.
	 * @param WP_Query|null $query The current query.
	 *
	 * @return array|mixed
	 */
	public function protect_listed_posts( $posts, $query = null ) {
		if ( ! is_array( $posts ) || ! $query instanceof WP_Query || ! $this->is_listing_query( $query ) ) {
			return $posts;
		}

		if ( $query->is_comment_feed() && is_array( $query->comments ) ) {
			$query->comments      = $this->filter_protected_comments( $query->comments );
			$query->comment_count = count( $query->comments );
		}

		return array_values(
			array_filter(
				$posts,
				function ( $post ) {
					return ! $post instanceof WP_Post ||
						! is_post_type_viewable( $post->post_type ) ||
						! $this->is_post_id_protected( $post->ID ) ||
						$this->is_own_post( $post );
				}
			)
		);
	}

	/**
	 * Remove comments on protected posts from comment lists, widgets, and REST collections.
	 *
	 * @param array|mixed $comments Comment query results.
	 * @param mixed       $query    The comment query.
	 *
	 * @return array|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function protect_comments( $comments, $query = null ) {
		if ( ! is_array( $comments ) || ! $this->is_visitor_request() ) {
			return $comments;
		}

		return $this->filter_protected_comments( $comments );
	}

	/**
	 * Whether the request serves visitors: a front-end page, an AJAX call, or REST.
	 *
	 * Cron, WP-CLI, XML-RPC and admin screens read comments for notifications, exports and moderation.
	 *
	 * @return bool
	 */
	private function is_visitor_request(): bool {
		if ( Request::is_cli() || wp_doing_cron() ) {
			return false;
		}

		return Request::is_frontend() || wp_doing_ajax() || Request::is_rest() || Request::is_xml_rpc();
	}

	/**
	 * Filter individual comments that do not pass through a collection query.
	 *
	 * @param array|mixed $data    Prepared response.
	 * @param WP_Comment  $comment Original comment.
	 *
	 * @return array
	 */
	public function protect_xmlrpc_comment( $data, WP_Comment $comment ): array {
		return $this->is_comment_hidden( $comment ) ? [] : (array) $data;
	}

	/**
	 * Check the actual post before XML-RPC serializes its fields.
	 *
	 * @param array|mixed   $data Prepared response.
	 * @param WP_Post|array $post Original post or page.
	 *
	 * @return array
	 */
	public function protect_xmlrpc_post( $data, $post ): array {
		$post_id = (int) ( (array) $post )['ID'];

		return current_user_can( 'edit_post', $post_id ) || ! $this->is_post_id_protected( $post_id ) ? (array) $data : [];
	}

	/**
	 * Whether a comment must be hidden from the current user.
	 *
	 * Moderators and users who can edit the post read its comments without clearance.
	 *
	 * @param WP_Comment $comment Comment.
	 *
	 * @return bool
	 */
	private function is_comment_hidden( WP_Comment $comment ): bool {
		$post_id = (int) $comment->comment_post_ID;

		if ( current_user_can( 'moderate_comments' ) || ( $post_id && current_user_can( 'edit_post', $post_id ) ) ) {
			return false;
		}

		return $this->is_post_id_protected( $post_id );
	}

	/**
	 * Whether a query lists content outside the singular page that the challenge protects.
	 *
	 * @param WP_Query $query Query.
	 *
	 * @return bool
	 */
	private function is_listing_query( WP_Query $query ): bool {
		if ( wp_doing_ajax() || Request::is_rest() ) {
			return true;
		}

		if ( $query->is_feed() || $query->get( 'hcap_rest_collection' ) ) {
			return true;
		}

		return Request::is_frontend() && ! ( $query->is_main_query() && $query->is_singular() );
	}

	/**
	 * Drop comments whose post requires content protection.
	 *
	 * @param array $comments Comments.
	 *
	 * @return array
	 */
	private function filter_protected_comments( array $comments ): array {
		return array_values(
			array_filter(
				$comments,
				function ( $comment ) {
					return ! $comment instanceof WP_Comment || ! $this->is_comment_hidden( $comment );
				}
			)
		);
	}

	/**
	 * Check a post once per request.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return bool
	 */
	private function is_post_id_protected( int $post_id ): bool {
		// The result depends on the clearance cookies, so they are part of the key.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Hashed as a cache key only.
		$key = $post_id . '|' . md5( wp_json_encode( [ $_COOKIE[ self::COOKIE_NAME ] ?? '', $_COOKIE[ self::SESSION_COOKIE_NAME ] ?? '' ] ) );

		if ( ! array_key_exists( $key, $this->protected_posts ) ) {
			$this->protected_posts[ $key ] = $this->is_post_protected( get_post( $post_id ) );
		}

		return $this->protected_posts[ $key ];
	}

	/**
	 * Check the selected post against its own URL rule and clearance scope.
	 *
	 * @param WP_Post|null $post Selected post.
	 *
	 * @return bool
	 */
	private function is_rest_post_protected( ?WP_Post $post ): bool {
		if ( ! $post || $this->is_own_post( $post ) ) {
			return false;
		}

		return $this->is_post_protected( $post );
	}

	/**
	 * Whether the current user works with this post: wrote it, can edit it, or can edit all posts of its type.
	 *
	 * An editor cannot edit the privacy policy page, and a contributor cannot edit own published posts.
	 *
	 * @param WP_Post $post Post.
	 *
	 * @return bool
	 */
	private function is_own_post( WP_Post $post ): bool {
		$user_id = get_current_user_id();

		return ( $user_id && $user_id === (int) $post->post_author ) ||
			current_user_can( 'edit_post', $post->ID ) ||
			$this->can_edit_post_types( $post->post_type );
	}

	/**
	 * Whether a REST request only reads data.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return bool
	 */
	private function is_rest_read( WP_REST_Request $request ): bool {
		return in_array( $request->get_method(), [ 'GET', 'HEAD' ], true );
	}

	/**
	 * Whether the current user can edit posts of every given type.
	 *
	 * @param string|string[]|mixed $post_types Post types.
	 *
	 * @return bool
	 */
	private function can_edit_post_types( $post_types ): bool {
		$post_types = array_filter( (array) $post_types, 'is_string' );

		if ( ! $post_types || ! is_user_logged_in() ) {
			return false;
		}

		foreach ( $post_types as $post_type ) {
			$object = get_post_type_object( $post_type );

			// WordPress shows all media to authors.
			if ( 'attachment' === $post_type && current_user_can( 'upload_files' ) ) {
				continue;
			}

			if ( ! $object ) {
				return false;
			}
			foreach ( [ 'edit_posts', 'edit_others_posts', 'edit_published_posts', 'edit_private_posts' ] as $capability ) {
				if ( empty( $object->cap->$capability ) || ! current_user_can( $object->cap->$capability ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Check whether a post has a protected URL without a clearance cookie.
	 *
	 * @param WP_Post|null $post Post to check.
	 *
	 * @return bool
	 */
	private function is_post_protected( ?WP_Post $post ): bool {
		if ( ! $post ) {
			return false;
		}

		$permalink = get_permalink( $post->ID );

		return $permalink && $this->is_url_protected( $permalink );
	}

	/**
	 * Check clearance for the matched local rule.
	 *
	 * @param string $url Local URL.
	 */
	private function is_url_protected( string $url ): bool {
		$scope = $this->match_resource_scope( $this->normalize_url( $url, true ) );

		if ( '' === $scope ) {
			return false;
		}

		$previous_scope       = $this->resource_scope;
		$this->resource_scope = $scope;
		$cleared              = $this->is_valid_cookie();
		$this->resource_scope = $previous_scope;

		return ! $cleared;
	}

	/**
	 * Reject the entire response when it includes an uncleared resource.
	 *
	 * @param mixed           $response Existing REST response.
	 * @param array           $handler  Matched route handler.
	 * @param WP_REST_Request $request  REST request.
	 *
	 * @return mixed|WP_Error
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function protect_rest_response( $response, array $handler, WP_REST_Request $request ) {
		$request_id = spl_object_id( $request );

		if ( ! isset( $this->denied_rest_requests[ $request_id ] ) ) {
			return $response;
		}

		unset( $this->denied_rest_requests[ $request_id ] );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return $this->access_error();
	}

	/** Return the same denial for protected REST resources. */
	private function access_error(): WP_Error {
		return new WP_Error(
			'hcaptcha_content_protected',
			__( 'Complete the content protection challenge before accessing this resource.', 'hcaptcha-for-forms-and-more' ),
			[ 'status' => 403 ]
		);
	}

	/**
	 * Select the most specific configured rule matching a normalized URL.
	 *
	 * @param string $url Normalized URL.
	 *
	 * @return string
	 */
	private function match_resource_scope( string $url ): string {
		$urls  = array_unique( [ $url, $this->get_legacy_url( $url ) ] );
		$scope = '';

		foreach ( $this->protected_urls as $rule ) {
			if ( strlen( $rule ) <= strlen( $scope ) ) {
				continue;
			}

			foreach ( $urls as $candidate ) {
				if ( $this->matches_protected_url( $rule, $candidate ) ) {
					$scope = $rule;
					break;
				}
			}
		}

		return $scope;
	}

	/**
	 * Get a normalized URL in the form used before 5.6.0.
	 *
	 * That form took the scheme from the current request and had no port. Full-URL
	 * rules written for it must keep protecting the same pages, so both forms are matched.
	 *
	 * @param string $url Normalized URL.
	 *
	 * @return string
	 */
	private function get_legacy_url( string $url ): string {
		$origin = $this->normalize_url( '/' );
		$origin = substr( $origin, 0, -1 );

		if ( 0 !== strpos( $url, $origin ) ) {
			return $url;
		}

		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		return ( is_ssl() ? 'https' : 'http' ) . '://' . $host . substr( $url, strlen( $origin ) );
	}

	/**
	 * Match literal URL rules and the regular expressions supported by settings.
	 *
	 * @param string $rule URL rule without regex delimiters.
	 * @param string $url  Normalized request URL.
	 *
	 * @return bool
	 */
	private function matches_protected_url( string $rule, string $url ): bool {
		// Literal paths use the same single decoding pass as the request path.
		$literal_parts = explode( '?', $rule, 2 );
		$literal_rule  = rawurldecode( $literal_parts[0] );
		$literal_rule .= isset( $literal_parts[1] ) ? '?' . $literal_parts[1] : '';

		if ( false !== stripos( $url, $rule ) || false !== stripos( $url, $literal_rule ) ) {
			return true;
		}

		// Choose a delimiter absent from the expression, preserving existing escapes.
		foreach ( [ '~', '#', '!', '%', '@', ';', "\x01" ] as $delimiter ) {
			if ( false !== strpos( $rule, $delimiter ) ) {
				continue;
			}

			$pattern = $delimiter . $rule . $delimiter . 'i';

			// Invalid expressions remain literal URL rules; do not emit compile warnings.
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false === @preg_match( $pattern, '' ) ) {
				// Compilation errors are internal errors; execution limits fail closed.
				return PREG_INTERNAL_ERROR !== preg_last_error();
			}

			// A request-specific regex execution error must not disable protection.
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$result = @preg_match( $pattern, $url );

			return false === $result || 1 === $result;
		}

		return false;
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		add_action( 'init', [ $this, 'protect_selected_request' ], -PHP_INT_MAX );
		add_action( 'template_redirect', [ $this, 'protect_content' ], -PHP_INT_MAX );
		add_action( 'before_signup_header', [ $this, 'protect_content' ], -PHP_INT_MAX );
	}

	/**
	 * Protect site content.
	 *
	 * @return void
	 */
	public function protect_content(): void {
		$this->resolve_resource_scope();
		$this->enforce_clearance();
	}

	/**
	 * Apply the current scope's cache, session and challenge requirements.
	 */
	private function enforce_clearance(): void {
		if ( '' === $this->resource_scope ) {
			return;
		}

		$this->forbid_caching();

		if ( $this->is_valid_cookie() ) {
			return;
		}

		$this->ensure_session_cookie();

		if ( 'post' === strtolower( Request::filter_input( INPUT_SERVER, 'REQUEST_METHOD' ) ) ) {
			$this->error_message = $this->verify();
		}

		$this->show_protection_page();
	}

	/**
	 * Forbid caching of public pages for a visitor with a clearance.
	 *
	 * Lists show the cleared content to this visitor. Other visitors must not get such a page from a cache.
	 *
	 * @return void
	 */
	public function forbid_caching_after_clearance(): void {
		if ( '' !== $this->get_cookie( self::COOKIE_NAME ) ) {
			$this->forbid_caching();
		}
	}

	/**
	 * Keep the response out of page caches, proxies and the browser cache.
	 *
	 * @return void
	 */
	private function forbid_caching(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Page cache plugins check this exact constant.
			define( 'DONOTCACHEPAGE', true );
		}

		nocache_headers();

		if ( ! headers_sent() ) {
			// Older WordPress versions omit private and no-store for anonymous visitors.
			header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		}
	}

	/**
	 * Bind the protection scope to the resource selected by WordPress.
	 *
	 * @return void
	 */
	private function resolve_resource_scope(): void {
		if ( ! is_singular() ) {
			$this->resolve_archive_scope();
			return;
		}

		$this->resolve_singular_scope();
	}

	/**
	 * Add the rules of the lists which the request selected at an address of another page.
	 *
	 * A longer match in a query value cannot replace the archive path's own rule.
	 */
	private function resolve_archive_scope(): void {
		$this->resolve_path_scope();

		$rules = [];

		foreach ( ( new ArchiveUrls( $GLOBALS['wp_query'] ) )->get() as $urls ) {
			$rules += $this->get_archive_rule( $urls );
		}

		if ( ! $rules ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$has_address = '' === $this->resource_scope && ! array_intersect_key( $_POST, (array) $GLOBALS['wp_query']->query );

		$this->resource_scope = trim( implode( "\n", array_keys( $rules ) ) . "\n" . $this->resource_scope );

		if ( ! $has_address ) {
			// The body of the request is lost after the challenge. An address with its own rule is also checked before
			// the main query, and one clearance cannot satisfy both checks.
			$this->request_uri = $this->normalize_url( reset( $rules ) );
		}
	}

	/**
	 * Get the rule of a list, if the address of the request does not have it already.
	 *
	 * @param string[] $urls Equal addresses of the list.
	 *
	 * @return string[] Address of the list by its rule.
	 */
	private function get_archive_rule( array $urls ): array {
		$rules = [];

		foreach ( $urls as $url ) {
			$rules[ $this->match_resource_scope( $this->normalize_url( $url, true ) ) ] = $url;
		}

		unset( $rules[''] );

		$known = array_intersect_key( $rules, array_flip( explode( "\n", $this->resource_scope ) ) );

		return $known ? [] : array_slice( $rules, 0, 1, true );
	}

	/**
	 * Resolve the canonical address after WordPress selects a singular post.
	 */
	private function resolve_singular_scope(): void {
		// Core can cache a pagename object before page_id overrides the selected SQL row.
		$post       = $GLOBALS['wp_query']->post ?? null;
		$queried_id = $post instanceof WP_Post ? $post->ID : get_queried_object_id();
		$permalink  = $queried_id ? get_permalink( $queried_id ) : false;

		if ( $permalink ) {
			[ $address, $routed_scope ] = $this->get_singular_rule( $permalink );

			$request_path = untrailingslashit( rawurldecode( (string) wp_parse_url( $this->request_uri, PHP_URL_PATH ) ) );
			$routed_path  = untrailingslashit( (string) wp_parse_url( $this->normalize_url( $address, true ), PHP_URL_PATH ) );

			if ( $request_path !== $routed_path ) {
				$this->resource_scope = $routed_scope;

				if ( '' !== $routed_scope ) {
					// A POST-selected page must remain the target after the challenge.
					$this->request_uri = $this->normalize_url( $address );
				}
			} elseif ( '' !== $routed_scope && '' !== $this->resource_scope && $routed_scope !== $this->resource_scope ) {
				// Both rules must be satisfied when a query matches another scope.
				$this->resource_scope = $routed_scope . "\n" . $this->resource_scope;
			} elseif ( '' !== $routed_scope ) {
				$this->resource_scope = $routed_scope;
			}
		}
	}

	/**
	 * Get the most specific rule for the requested content of a page.
	 *
	 * @param string $permalink Address of the page.
	 *
	 * @return string[] Address of the content and its rule.
	 */
	private function get_singular_rule( string $permalink ): array {
		$urls    = array_merge( $this->get_part_urls( $permalink ), [ $permalink ] );
		$address = $urls[0];
		$scope   = '';

		foreach ( $urls as $url ) {
			$url_scope = $this->match_resource_scope( $this->normalize_url( $url, true ) );

			if ( strlen( $url_scope ) > strlen( $scope ) ) {
				$address = $url;
				$scope   = $url_scope;
			}
		}

		return [ $address, $scope ];
	}

	/**
	 * Get addresses of the requested parts of a page: endpoints of plugins and next pages of the content.
	 *
	 * WordPress shows a part at its own address and, selected by parameters, at the address of the page.
	 *
	 * @param string $permalink Address of the page.
	 *
	 * @return string[]
	 */
	private function get_part_urls( string $permalink ): array {
		global $wp_rewrite;

		if ( ! $wp_rewrite->using_permalinks() || wp_parse_url( $permalink, PHP_URL_QUERY ) ) {
			return [];
		}

		$vars  = (array) $GLOBALS['wp_query']->query;
		$parts = [];

		foreach ( (array) $wp_rewrite->endpoints as $endpoint ) {
			if ( isset( $vars[ $endpoint[2] ] ) ) {
				$value   = is_scalar( $vars[ $endpoint[2] ] ) ? (string) $vars[ $endpoint[2] ] : '';
				$parts[] = trim( $endpoint[1] . '/' . $value, '/' );
			}
		}

		$pages = [
			'page'  => '',
			'paged' => $wp_rewrite->pagination_base . '/',
		];

		foreach ( $pages as $var => $base ) {
			$page = (int) ( $vars[ $var ] ?? 0 );

			if ( $page > 1 ) {
				$parts[] = $base . $page;
			}
		}

		return array_map(
			static function ( string $part ) use ( $permalink ): string {
				$part = implode( '/', array_map( 'rawurlencode', explode( '/', $part ) ) );

				return user_trailingslashit( trailingslashit( $permalink ) . $part );
			},
			$parts
		);
	}

	/**
	 * Verify hCaptcha.
	 *
	 * @return string
	 */
	protected function verify(): string {
		$settings = hcaptcha()->settings();

		// It is always too fast with Pro.
		$settings && $settings->set( 'set_min_submit_time', [ '' ] );

		$error_message = API::verify_post( self::NONCE, self::ACTION, $this->get_expected_id() );

		if ( null === $error_message ) {
			$session_id = $this->get_session_id();

			if ( '' === $session_id || '' === $this->resource_scope ) {
				return __( 'Your browser session could not be established. Please try again.', 'hcaptcha-for-forms-and-more' );
			}

			$time   = time();
			$cookie = $this->create_clearance( $session_id, $time );

			$this->setcookie(
				self::COOKIE_NAME,
				$cookie,
				[
					'expires'  => $time + self::COOKIE_EXPIRATION,
					'path'     => '/',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				]
			);

			wp_safe_redirect( $this->request_uri );
		}

		return (string) $error_message;
	}

	/**
	 * Get the content protection form identity.
	 *
	 * @return array
	 */
	private function get_expected_id(): array {
		$settings = hcaptcha()->settings();

		return [
			'source'  => [ $settings ? $settings->get_plugin_name() : '' ],
			'form_id' => 'protect',
		];
	}

	/**
	 * Check whether the cookie is valid.
	 *
	 * @return bool
	 */
	protected function is_valid_cookie(): bool {
		$cookie     = $this->get_cookie( self::COOKIE_NAME );
		$session_id = $this->get_session_id();
		$parts      = (array) explode( '.', $cookie );

		if (
			6 !== count( $parts ) ||
			'v3' !== $parts[0] ||
			'' === $session_id ||
			'' === $this->resource_scope
		) {
			return false;
		}

		[ , $expires, $token, $session_binding, $scope_binding, $signature ] = $parts;

		if (
			! preg_match( '/^[0-9]{1,12}$/D', $expires ) ||
			! preg_match( '/^[a-f0-9]{64}$/D', $token ) ||
			! preg_match( '/^[a-f0-9]{64}$/D', $session_binding ) ||
			! preg_match( '/^[a-f0-9]{64}$/D', $scope_binding ) ||
			! preg_match( '/^[a-f0-9]{64}$/D', $signature )
		) {
			return false;
		}

		$payload = implode( '.', array_slice( $parts, 0, 5 ) );

		if ( ! hash_equals( $this->sign_clearance( $payload ), $signature ) ) {
			return false;
		}

		$expires = (int) $expires;
		$now     = time();

		if ( $expires <= $now || $expires > $now + self::COOKIE_EXPIRATION ) {
			return false;
		}

		return hash_equals( $this->hash_binding( 'session', $session_id ), $session_binding ) &&
			hash_equals( $this->hash_binding( 'scope', $this->resource_scope ), $scope_binding );
	}

	/**
	 * Establish the independent browser credential before a challenge succeeds.
	 *
	 * Copying a later clearance response does not copy this credential. Theft of
	 * both cookies is equivalent to theft of the browser session and is outside
	 * the clearance-only replay protection model.
	 *
	 * @return void
	 */
	protected function ensure_session_cookie(): void {
		if ( '' !== $this->get_session_id() ) {
			return;
		}

		$this->setcookie(
			self::SESSION_COOKIE_NAME,
			'v1.' . $this->generate_token(),
			[
				'expires'  => 0,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			]
		);
	}

	/**
	 * Get the browser session ID from the request.
	 *
	 * @return string
	 */
	private function get_session_id(): string {
		$session_id = $this->get_cookie( self::SESSION_COOKIE_NAME );

		return preg_match( '/^v1\.[a-f0-9]{64}$/D', $session_id ) ? $session_id : '';
	}

	/**
	 * Get a scalar cookie value.
	 *
	 * @param string $name Cookie name.
	 *
	 * @return string
	 */
	private function get_cookie( string $name ): string {
		$value = Request::filter_input( INPUT_COOKIE, $name );

		return is_string( $value ) ? $value : '';
	}

	/**
	 * Generate an unpredictable token.
	 *
	 * @return string
	 */
	protected function generate_token(): string {
		try {
			return bin2hex( random_bytes( self::TOKEN_BYTES ) );
		} catch ( Exception $e ) {
			return '';
		}
	}

	/**
	 * Create a signed, session- and resource-bound clearance.
	 *
	 * The payload is stateless on the server and cannot outlive its embedded
	 * five-minute expiry, so successful challenges create no records to prune.
	 *
	 * @param string $session_id Browser session ID.
	 * @param int    $time       Issuance time.
	 *
	 * @return string
	 */
	private function create_clearance( string $session_id, int $time ): string {
		$payload = implode(
			'.',
			[
				'v3',
				(string) ( $time + self::COOKIE_EXPIRATION ),
				$this->generate_token(),
				$this->hash_binding( 'session', $session_id ),
				$this->hash_binding( 'scope', $this->resource_scope ),
			]
		);

		return $payload . '.' . $this->sign_clearance( $payload );
	}

	/**
	 * Hash a session or resource binding.
	 *
	 * @param string $type  Binding type.
	 * @param string $value Binding value.
	 *
	 * @return string
	 */
	private function hash_binding( string $type, string $value ): string {
		return hash_hmac( 'sha256', $type . '|' . $value, wp_salt() );
	}

	/**
	 * Sign a clearance payload.
	 *
	 * @param string $payload Clearance payload.
	 *
	 * @return string
	 */
	private function sign_clearance( string $payload ): string {
		$site = get_current_blog_id() . '|' . $this->get_site_url();

		return hash_hmac( 'sha256', 'clearance|' . $site . '|' . $payload, wp_salt() );
	}

	/**
	 * Display the protection page.
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	protected function show_protection_page(): void {
		$css = /* @lang CSS */ '
	* {
		box-sizing: border-box;
		margin: 0;
		padding: 0;
	}

	html {
		line-height: 1.15;
		-webkit-text-size-adjust: 100%;
		color: #5c6f8a;
		font-family: system-ui, -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, Noto Sans, sans-serif, Apple Color Emoji, Segoe UI Emoji, Segoe UI Symbol, Noto Color Emoji;
	}

	body {
		display: flex;
		flex-direction: column;
		height: 100vh;
		min-height: 100vh;
		margin-top: 0;
		margin-bottom: 0;
	}

	.main-content {
		margin: 8rem auto;
		max-width: 60rem;
		padding-left: 1.5rem;
	}

	@media (width <= 720px) {
		.main-content {
			margin-top: 4rem;
		}
	}

	.h2 {
		font-size: 1.5rem;
		font-weight: 500;
		line-height: 2.25rem;
	}

	@media (width <= 720px) {
		.h2 {
			font-size: 1.25rem;
			line-height: 1.5rem;
		}
	}

	body.theme-dark {
		background-color: #1b1b1d;
		color: #e3e3e3;
	}

	body.theme-dark a {
		color: #00bcb7;
	}

	body.theme-dark a:hover {
		color: #00bcb7;
		text-decoration: underline;
	}

	body.theme-dark .footer-inner {
		border-top: 1px solid #e3e3e3;
	}

	body.theme-light {
		background-color: #fff;
		color: #5c6f8a;
	}

	body.theme-light a {
		color: #0075ab;
	}

	body.theme-light a:hover {
		color: #0075ab;
		text-decoration: underline;
	}
	
	body.theme-light .footer-inner {
		border-top: 1px solid #5c6f8a;
	}

	a {
		background-color: transparent;
		color: #0075ab;
		text-decoration: none;
		transition: color .15s ease;
	}

	a:hover {
		color: #0075ab;
		text-decoration: underline;
	}

	.main-content {
		margin: 8rem auto;
		max-width: 60rem;
		padding-left: 1.5rem;
		padding-right: 1.5rem;
		width: 100%;
	}

	.spacer {
		margin: 2rem 0;
	}

	.spacer-top {
		margin-top: 2rem;
	}

	.spacer-bottom {
		margin-bottom: 2rem;
	}

	@media (width <= 720px) {
		.main-content {
			margin-top: 4rem;
		}
	}

	.main-wrapper {
		align-items: center;
		display: flex;
		flex: 1;
		flex-direction: column;
	}

	.h1 {
		font-size: 2.5rem;
		font-weight: 500;
		line-height: 3.75rem;
	}

	.h2 {
		font-weight: 500;
	}

	.core-msg, .h2 {
		font-size: 1.5rem;
		line-height: 2.25rem;
	}

	.core-msg {
		font-weight: 400;
	}

	@media (width <= 720px) {
		.h1 {
			font-size: 1.5rem;
			line-height: 1.75rem;
		}

		.h2 {
			font-size: 1.25rem;
		}

		.core-msg, .h2 {
			line-height: 1.5rem;
		}

		.core-msg {
			font-size: 1rem;
		}
	}

	.text-center {
		text-align: center;
	}

	.footer {
		font-size: .75rem;
		line-height: 1.125rem;
		margin: 0 auto;
		max-width: 60rem;
		padding-left: 1.5rem;
		padding-right: 1.5rem;
		width: 100%;
	}

	.footer-inner {
		border-top: 1px solid #5c6f8a;
		padding-bottom: 1rem;
		padding-top: 1rem;
	}

	.clearfix:after {
		clear: both;
		content: "";
		display: table;
	}

	.footer-text {
		margin-bottom: .5rem;
	}

	.core-msg, .zone-name-title {
		overflow-wrap: break-word;
	}

	@media (width <= 720px) {
		.zone-name-title {
			margin-bottom: 1rem;
		}
	}

	@media (prefers-color-scheme: dark) {
		body {
			background-color: #1b1b1d;
			color: #e3e3e3;
		}

		body a {
			color: #00bcb7;
		}

		body a:hover {
			color: #00bcb7;
			text-decoration: underline;
		}

		.footer-inner {
			border-top: 1px solid #e3e3e3;
		}
	}
	
	.main-content .h-captcha {
		margin-bottom: 0;
	}
	
	#hcaptcha-submit {
		display: none;
	}
';

		?>
		<html lang="en-US" dir="ltr">
		<head>
			<title>Content Protection</title>
			<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
			<meta http-equiv="X-UA-Compatible" content="IE=Edge">
			<meta name="robots" content="noindex,nofollow">
			<meta name="viewport" content="width=device-width,initial-scale=1">
			<meta http-equiv="refresh" content="<?php echo esc_attr( self::COOKIE_EXPIRATION ); ?>">
			<style>
				<?php

				HCaptcha::css_display( $css );
				hcaptcha()->print_inline_styles();

				?>
			</style>
			<?php wp_site_icon(); ?>
		</head>
		<body>
		<div class="main-wrapper" role="main">
			<div class="main-content">
				<h1 class="zone-name-title h1">
					<?php echo wp_kses_post( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?>
				</h1>

				<p class="h2 spacer-bottom">
					<?php esc_html_e( 'Verifying you are human. This may take a few seconds.', 'hcaptcha-for-forms-and-more' ); ?>
				</p>

				<form method="post" action="<?php echo esc_url( $this->request_uri ); ?>">
				<?php

				$args = [
					'action' => static::ACTION,
					'name'   => static::NONCE,
					'force'  => true,
					'theme'  => 'auto',
					'size'   => 'normal',
					'id'     => $this->get_expected_id(),
				];

				HCaptcha::form_display( $args );

				?>
				<p id="hcaptcha-error"><?php echo esc_html( $this->error_message ); ?></p>
				<input type="submit" id="hcaptcha-submit" value="Submit">
				</form>

				<div class="core-msg spacer spacer-top">
					<?php

					echo wp_kses_post(
						sprintf(
						/* translators: 1: Site link. */
							__( '%1$s needs to review the security of your connection before proceeding.', 'hcaptcha-for-forms-and-more' ),
							wp_parse_url( home_url(), PHP_URL_HOST )
						)
					);

					?>
				</div>
			</div>
		</div>
		<div class="footer text-center" role="contentinfo">
			<div class="footer-inner">
				<div class="clearfix footer-text">
					<div>
						<?php esc_html_e( 'The hCaptcha plugin', 'hcaptcha-for-forms-and-more' ); ?>
					</div>
				</div>
				<div>
					<?php

					echo wp_kses_post(
						sprintf(
						/* translators: 1: hCaptcha link. */
							__( 'Privacy and security by %1$s', 'hcaptcha-for-forms-and-more' ),
							'<a href="https://www.hcaptcha.com/?r=wp&utm_source=wordpress&utm_medium=wpplugin&utm_campaign=sk" target="_blank" rel="noopener noreferrer">hCaptcha</a>'
						)
					);

					?>
				</div>
			</div>
		</div>
		<script>
			document.addEventListener( 'hCaptchaLoaded', function() {
				if ( document.getElementById( 'hcaptcha-error' ).innerText.length === 0 ) {
					document.getElementById( 'hcaptcha-submit' ).click();
				}
			} );
		</script>
		<?php

		hcaptcha()->print_footer_scripts();
		_wp_footer_scripts();

		?>
		</body>
		</html>
		<?php

		$this->exit();
	}

	/**
	 * Setcookie wrapper for test purposes.
	 *
	 * @param string $name    The name of the cookie.
	 * @param string $value   The value of the cookie.
	 * @param array  $options The cookie options.
	 *
	 * @return bool
	 */
	protected function setcookie( string $name, string $value = '', array $options = [] ): bool {
		// @codeCoverageIgnoreStart
		$options = wp_parse_args(
			$options,
			[
				'expires'  => 0,
				'path'     => '',
				'domain'   => '',
				'secure'   => false,
				'httponly' => false,
				'samesite' => 'Lax',
			]
		);

		return setcookie( $name, $value, $options );
		// @codeCoverageIgnoreEnd
	}

	/**
	 * Exit wrapper for test purposes.
	 *
	 * @return void
	 */
	protected function exit(): void {
		// @codeCoverageIgnoreStart
		exit();
		// @codeCoverageIgnoreEnd
	}

	/**
	 * Normalize URL.
	 *
	 * @param string $url         URL.
	 * @param bool   $decode_path Whether to decode percent-encoded path octets.
	 *
	 * @return string
	 */
	private function normalize_url( string $url, bool $decode_path = false ): string {
		$site   = wp_parse_args(
			wp_parse_url( home_url() ),
			[
				'scheme' => 'http',
				'host'   => '',
				'port'   => null,
			]
		);
		$scheme = $site['scheme'];
		$host   = $site['host'];
		$port   = $site['port'];
		$url    = 0 === strpos( $url, '//' ) ? $scheme . '://' . $host . $url : $url;

		$parts = wp_parse_url( $url );
		$parts = wp_parse_args(
			$parts,
			[
				'scheme'   => $scheme,
				'host'     => $host,
				'path'     => '',
				'query'    => '',
				'fragment' => '',
			]
		);

		// Force the site origin so a supplied URL cannot move the challenge action.
		$parts = array_merge(
			$parts,
			[
				'scheme' => $scheme,
				'host'   => $host,
				'port'   => $port,
			]
		);

		if ( $decode_path ) {
			$parts['path'] = rawurldecode( $parts['path'] );
		}

		// Rebuild the URL.
		$url = $parts['scheme'] . '://';

		$url .= $parts['host'];
		$url .= null !== $parts['port'] ? ':' . $parts['port'] : '';
		$url .= $parts['path'] ?: '';
		$url .= $parts['query'] ? '?' . $parts['query'] : '';
		$url .= $parts['fragment'] ? '#' . $parts['fragment'] : '';

		return $url;
	}

	/**
	 * WordPress before 6.3 loads pages directly, including on cache hits.
	 *
	 * @param WP_Post[]|mixed $pages Selected pages.
	 *
	 * @return array
	 */
	public function protect_pages( $pages ): array {
		$pages = (array) ( $pages ?: [] );

		if ( ! Request::is_frontend() ) {
			return $pages;
		}

		return array_values(
			array_filter(
				$pages,
				function ( $page ) {
					return ! $page instanceof WP_Post || ! $this->is_rest_post_protected( $page );
				}
			)
		);
	}

	/**
	 * Check saved targets independently of the menu item posts.
	 *
	 * @param array|mixed $items Menu items.
	 *
	 * @return array
	 */
	public function protect_menu_items( $items ): array {
		$items = (array) ( $items ?: [] );

		if ( ! Request::is_frontend() ) {
			return $items;
		}

		foreach ( $items as $key => $item ) {
			$id = 'post_type' === ( $item->type ?? '' ) ? (int) $item->object_id : 0;
			if ( $this->is_hidden_menu_link( $id, (string) ( $item->url ?? '' ) ) ) {
				unset( $items[ $key ] );
			}
		}

		return array_values( $items );
	}

	/**
	 * Check the linked post even if the block contains a saved label.
	 *
	 * @param string|mixed $html  Rendered link.
	 * @param array        $block Parsed navigation block.
	 *
	 * @return string
	 */
	public function protect_navigation_block( $html, array $block ): string {
		$html  = (string) $html;
		$attrs = $block['attrs'] ?? [];
		$id    = 'post-type' === ( $attrs['kind'] ?? '' ) ? (int) ( $attrs['id'] ?? 0 ) : 0;

		return Request::is_frontend() && $this->is_hidden_menu_link( $id, (string) ( $attrs['url'] ?? '' ) ) ? '' : $html;
	}

	/**
	 * Saved navigation labels and targets also occur in native REST raw and rendered content.
	 *
	 * @param WP_REST_Response|mixed $response Prepared navigation.
	 * @param WP_Post                $post     Saved navigation post.
	 * @param WP_REST_Request        $request  REST request.
	 *
	 * @return WP_REST_Response|mixed
	 */
	public function protect_rest_navigation( $response, WP_Post $post, WP_REST_Request $request ) {
		if ( ! $response instanceof WP_REST_Response || ! $this->is_rest_read( $request ) || current_user_can( 'edit_theme_options' ) ) {
			return $response;
		}
		$blocks = parse_blocks( $post->post_content );
		$kept   = $this->filter_navigation_blocks( $blocks );
		if ( $blocks === $kept ) {
			return $response;
		}
		$data    = $response->get_data();
		$content = serialize_blocks( $kept );
		if ( isset( $data['content']['raw'] ) ) {
			$data['content']['raw'] = $content;
		}
		if ( isset( $data['content']['rendered'] ) ) {
			$data['content']['rendered'] = apply_filters( 'the_content', $content );
		}
		$response->set_data( $data );

		return $response;
	}

	/**
	 * Remove protected targets while retaining public and external links in nested menus.
	 *
	 * @param array $blocks Saved blocks.
	 *
	 * @return array
	 */
	private function filter_navigation_blocks( array $blocks ): array {
		$kept = [];
		foreach ( $blocks as $key => $block ) {
			if ( in_array( $block['blockName'], [ 'core/navigation-link', 'core/navigation-submenu' ], true ) ) {
				$attrs = $block['attrs'] ?? [];
				$id    = 'post-type' === ( $attrs['kind'] ?? '' ) ? (int) ( $attrs['id'] ?? 0 ) : 0;
				if ( $this->is_hidden_menu_link( $id, (string) ( $attrs['url'] ?? '' ) ) ) {
					continue;
				}
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$block = $this->filter_navigation_children( $block );
			}
			$kept[ $key ] = $block;
		}

		return $kept;
	}

	/**
	 * Keep the original HTML fragments aligned with the retained child blocks.
	 *
	 * @param array $block Parent block.
	 *
	 * @return array
	 */
	private function filter_navigation_children( array $block ): array {
		$children = $this->filter_navigation_blocks( $block['innerBlocks'] );
		$content  = [];
		$index    = 0;
		foreach ( $block['innerContent'] as $part ) {
			if ( null !== $part ) {
				$content[] = $part;
			} elseif ( isset( $children[ $index++ ] ) ) {
				$content[] = null;
			}
		}
		$block['innerBlocks']  = array_values( $children );
		$block['innerContent'] = $content;

		return $block;
	}

	/**
	 * Whether a link of a menu leads to a page which the current user has not cleared.
	 *
	 * Every page shows menus with many links, and to find a post by a link takes a query. The path of a link is
	 * enough for a visitor. Only a link with an ID has no path, and only a user can have access to the post itself.
	 *
	 * @param int    $id  Post ID, if available.
	 * @param string $url Link URL.
	 *
	 * @return bool
	 */
	private function is_hidden_menu_link( int $id, string $url ): bool {
		$post = $id ? get_post( $id ) : null;

		if ( $post && ( '' === $url || get_permalink( $post ) === $url || $this->is_rest_post_protected( $post ) ) ) {
			return $this->is_rest_post_protected( $post );
		}

		if ( ! $this->is_local_url( $url ) ) {
			return false;
		}

		$is_protected = $this->is_url_protected( $url );

		if ( preg_match( '#[?&](?:p|page_id|attachment_id)=\d#', $url ) || ( $is_protected && is_user_logged_in() ) ) {
			return $this->is_hidden_link( 0, $url );
		}

		return $is_protected;
	}

	/**
	 * Whether a link leads to a page of this site.
	 *
	 * @param string $url Link URL.
	 *
	 * @return bool
	 */
	private function is_local_url( string $url ): bool {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );

		return '' !== $url && ( '' === $host || 0 === strcasecmp( $host, (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	}

	/**
	 * Whether a post, a comment or a term belongs to a page which the current user has not cleared.
	 *
	 * @param WP_Post|WP_Comment|WP_Term|mixed $wp_object Object.
	 *
	 * @return bool
	 */
	public function is_hidden_object( $wp_object ): bool {
		if ( $wp_object instanceof WP_Post ) {
			return $this->is_rest_post_protected( $wp_object );
		}

		if ( $wp_object instanceof WP_Comment ) {
			return $this->is_comment_hidden( $wp_object );
		}

		return $wp_object instanceof WP_Term && $this->is_term_hidden( $wp_object );
	}

	/**
	 * Check both the saved object and any local permalink stored alongside it.
	 *
	 * @param int    $id  Post ID, if available.
	 * @param string $url Link URL.
	 */
	public function is_hidden_link( int $id, string $url ): bool {
		if ( $id && $this->is_rest_post_protected( get_post( $id ) ) ) {
			return true;
		}

		if ( ! $this->is_local_url( $url ) ) {
			return false;
		}

		$target = url_to_postid( $url );
		if ( $target ) {
			$post = get_post( $target );
			if ( $post && $this->is_own_post( $post ) ) {
				return false;
			}
			if ( $this->is_rest_post_protected( $post ) ) {
				return true;
			}
		}

		// Native descendants can resolve to a public parent; the actual URL retains its own rule.
		// A secondary query can also omit the protected target.
		return $this->is_url_protected( $url );
	}

	/**
	 * Yoast selects the indexable by host and path, ignoring query arguments.
	 *
	 * @param mixed           $result  Previous dispatch result.
	 * @param WP_REST_Request $request Incoming request.
	 * @param string          $route   Matched REST route.
	 *
	 * @return mixed
	 */
	public function protect_yoast_head( $result, WP_REST_Request $request, string $route ) {
		if ( null !== $result || '/yoast/v1/get_head' !== strtolower( rtrim( $route, '/' ) ) || ! is_string( $request['url'] ) ) {
			return $result;
		}

		$url  = esc_url_raw( utf8_uri_encode( $request['url'] ) );
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$home = 0 === strcasecmp( $host, (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

		if ( ! $home && strcasecmp( $host, (string) wp_parse_url( site_url(), PHP_URL_HOST ) ) ) {
			return $result;
		}

		$permalink = wp_parse_url( $home ? home_url() : site_url(), PHP_URL_SCHEME ) . '://' . $host . wp_parse_url( $url, PHP_URL_PATH );
		$id        = url_to_postid( $url );

		return $this->is_hidden_link( $id, $permalink ) ? $this->access_error() : $result;
	}

	/**
	 * Check the page which Rank Math has described.
	 *
	 * It runs the main query for the given address, and parameters of the REST request take part in this query.
	 *
	 * @param mixed           $response Existing REST response.
	 * @param array           $handler  Matched route handler.
	 * @param WP_REST_Request $request  REST request.
	 *
	 * @return mixed|WP_Error
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function protect_rank_math_head( $response, array $handler, WP_REST_Request $request ) {
		if (
			is_wp_error( $response ) ||
			// Match the route as WP_REST_Server does: its pattern also matches a trailing newline.
			! preg_match( '@^/rankmath/v1/getHead$@i', $request->get_route() ) ||
			current_user_can( 'edit_others_posts' )
		) {
			return $response;
		}

		$previous = [ $this->request_uri, $this->resource_scope ];
		$url      = (string) $request->get_param( 'url' );

		$this->request_uri    = $this->normalize_url( $url );
		$this->resource_scope = $this->match_resource_scope( $this->normalize_url( $url, true ) );
		$this->resolve_resource_scope();
		$cleared = '' === $this->resource_scope || $this->is_valid_cookie();

		[ $this->request_uri, $this->resource_scope ] = $previous;

		return $cleared ? $response : $this->access_error();
	}

	/**
	 * Preserve disabled methods and third-party replacements. IXR requires named callbacks.
	 *
	 * @param array|mixed $methods XML-RPC method map.
	 *
	 * @return array
	 */
	public function protect_ping_methods( $methods ): array {
		$methods = (array) $methods;

		if ( 'this:pingback_extensions_getPingbacks' === ( $methods['pingback.extensions.getPingbacks'] ?? '' ) ) {
			$methods['pingback.extensions.getPingbacks'] = [ $this, 'get_pingbacks' ];
		}

		if ( 'this:mt_getTrackbackPings' === ( $methods['mt.getTrackbackPings'] ?? '' ) ) {
			$methods['mt.getTrackbackPings'] = [ $this, 'get_trackbacks' ];
		}

		return $methods;
	}

	/**
	 * Resolve the same escaped URL as the WordPress pingback handler.
	 *
	 * @param mixed $url Target URL.
	 *
	 * @return array|\IXR_Error
	 */
	public function get_pingbacks( $url ) {
		global $wp_xmlrpc_server;

		// A secondary lookup can hide the post itself; retain the URL's own protection rule as well.
		if ( ! is_string( $url ) || $this->is_hidden_link( 0, wp_slash( $url ) ) ) {
			return [];
		}

		return $wp_xmlrpc_server->pingback_extensions_getPingbacks( $url );
	}

	/**
	 * Check the selected post before the direct trackback query.
	 *
	 * @param mixed $id Target ID.
	 *
	 * @return array|\IXR_Error
	 */
	public function get_trackbacks( $id ) {
		global $wp_xmlrpc_server;

		if ( ! is_scalar( $id ) || $this->is_post_id_protected( (int) $id ) ) {
			return [];
		}

		return $wp_xmlrpc_server->mt_getTrackbackPings( $id );
	}

	/**
	 * Restrict the target before WordPress chooses and caches a neighbor.
	 *
	 * @param string|mixed $where    Native WHERE clause.
	 * @param bool         $same     Whether to limit results to the same term.
	 * @param mixed        $excluded Excluded terms.
	 * @param string       $taxonomy Taxonomy.
	 * @param WP_Post      $post     Current post.
	 *
	 * @return string
	 */
	public function protect_adjacent( $where, $same, $excluded, $taxonomy, WP_Post $post ): string {
		$where = (string) $where;

		if ( ! Request::is_frontend() ) {
			return $where;
		}

		return $where . $this->visibility_sql( 'p.ID', [ 'post_type' => $post->post_type ] );
	}

	/**
	 * Share the site index across direct queries. The SQL itself partitions WordPress caches.
	 *
	 * @param string $column Internal post ID column.
	 * @param array  $args   Candidate query for a pending index.
	 */
	private function visibility_sql( string $column, array $args ): string {
		return $this->can_edit_post_types( $args['post_type'] ) ? '' : ' AND (' . $this->visible_posts_sql( $column, $args ) . ')';
	}

	/**
	 * Get the condition for public posts and posts which the visitor has cleared.
	 *
	 * @param string $column Internal post ID column.
	 * @param array  $args   Candidate query for a pending index.
	 */
	private function visible_posts_sql( string $column, array $args ): string {
		global $wpdb;

		if ( ! $this->is_index_ready() ) {
			$this->schedule_index();
			// Limit work until the background rebuild finishes.
			$args['posts_per_page'] = self::REST_LIMIT;
			$visible                = $this->filter_by_post_access( $args );

			return $column . ' IN (' . DB::prepare_in( $visible['post__in'], '%d' ) . ')';
		}

		$scopes    = $this->visible_scopes();
		$condition = $column . ' IN ' . $wpdb->prepare(
			"(SELECT post_id FROM $wpdb->postmeta WHERE meta_key = %s AND meta_value IN (%s, %s))",
			self::INDEX_META,
			$scopes[0],
			$scopes[1] ?? $scopes[0]
		);

		if ( $this->can_edit_some_posts( (array) $args['post_type'] ) ) {
			$allowed    = $this->filter_by_post_access( $args );
			$condition .= ' OR ' . $column . ' IN (' . DB::prepare_in( $allowed['post__in'], '%d' ) . ')';
		}

		return $condition;
	}

	/**
	 * Whether the user can edit posts of others without having all capabilities for their type.
	 *
	 * @param array $post_types Post types.
	 */
	private function can_edit_some_posts( array $post_types ): bool {
		foreach ( $post_types as $post_type ) {
			$object = get_post_type_object( $post_type );

			// Queries of the Store API have no condition on own products.
			if ( $object && current_user_can( 'product' === $post_type ? $object->cap->edit_posts : $object->cap->edit_others_posts ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Apply the same restriction to all date aggregates and individual archive links.
	 *
	 * @param string|mixed $where Native WHERE clause.
	 * @param array|mixed  $args  Archive arguments.
	 *
	 * @return string
	 */
	public function protect_archives( $where, $args ): string {
		global $wpdb;

		$where = (string) $where;
		$args  = (array) $args;

		if ( ! Request::is_frontend() ) {
			return $where;
		}

		return $where . $this->visibility_sql( $wpdb->posts . '.ID', [ 'post_type' => $args['post_type'] ?? 'post' ] );
	}

	/**
	 * Limit the matched rows before SQL_CALC_FOUND_ROWS and the query cache.
	 *
	 * Serves the search on the site, and REST collections of users.
	 *
	 * @param string|mixed $where Search conditions.
	 * @param WP_Query     $query Current query.
	 *
	 * @return string
	 */
	public function protect_search( $where, WP_Query $query ): string {
		global $wpdb;

		if ( $query === self::$access_query ) {
			return (string) $where;
		}

		$where = (string) $where;
		// Core applies s to singular ID queries too, even though is_search() is false.
		$search    = $query->get( 's' );
		$is_search = ( $query->is_search() || ( is_scalar( $search ) && '' !== (string) $search ) ) &&
			$this->is_visitor_request() && ! $query->get( 'hcap_rest_collection' );

		if ( ! $is_search && ! $query->get( 'hcap_rest_user' ) ) {
			return $where;
		}

		// Posts of other types are always visible: the user can edit all of them, or they have no visibility in the index.
		$closed_types = array_filter(
			get_post_types(),
			function ( $post_type ) {
				return $this->is_indexed_type( $post_type ) && ! $this->can_edit_post_types( $post_type );
			}
		);

		$args              = $query->query_vars;
		$types             = array_filter( (array) $args['post_type'] ) ?: [ 'any' ];
		$types             = in_array( 'any', $types, true ) ? get_post_types( [ 'exclude_from_search' => false ] ) : $types;
		$args['post_type'] = array_values( array_intersect( $types, $closed_types ) );

		if ( ! $args['post_type'] ) {
			return $where;
		}

		$user_id = get_current_user_id();

		return $where .
			" AND ($wpdb->posts.post_type NOT IN (" . DB::prepare_in( $closed_types ) . ') OR ' .
			( $user_id ? "$wpdb->posts.post_author = $user_id OR " : '' ) .
			$this->visible_posts_sql( $wpdb->posts . '.ID', $args ) . ')';
	}

	/**
	 * WooCommerce returns the same results object on cold and cached shortcode paths.
	 *
	 * @param object $results Shortcode result.
	 */
	public function protect_shortcode_products( $results ) {
		if ( ! isset( $results->ids ) || ! is_array( $results->ids ) ) {
			return $results;
		}

		$ids = $this->protect_product_ids( $results->ids );
		if ( $ids === $results->ids ) {
			return $results;
		}

		// Avoid mutating an object shared through a persistent cache.
		$copy      = clone $results;
		$copy->ids = $ids;
		if ( isset( $copy->total ) ) {
			$copy->total = max( 0, $copy->total - count( $results->ids ) + count( $ids ) );
			if ( isset( $copy->per_page ) && $copy->per_page > 0 ) {
				$copy->total_pages = (int) ceil( $copy->total / $copy->per_page );
			}
		}

		return $copy;
	}

	/**
	 * Filter only the current visitor's copy of the selected card IDs.
	 *
	 * @param int[]|mixed $ids Product IDs.
	 *
	 * @return array
	 */
	public function protect_product_ids( $ids ): array {
		$ids = (array) ( $ids ?: [] );

		if ( ! $this->is_visitor_request() ) {
			return $ids;
		}

		return array_values(
			array_filter(
				$ids,
				function ( $id ) {
					return ! $this->is_post_id_protected( (int) $id ) || current_user_can( 'edit_post', $id );
				}
			)
		);
	}

	/**
	 * Use the matched Store API route so other resources such as categories stay independent.
	 *
	 * @param mixed           $result  Prior dispatch result.
	 * @param WP_REST_Request $request Incoming request.
	 * @param string          $route   Registered route pattern.
	 *
	 * @return mixed
	 */
	public function protect_store_request( $result, WP_REST_Request $request, string $route ) {
		global $wpdb;

		if ( null === $result && preg_match( '#^/wc/store/(?:v1/)?products/collection-data$#i', $route ) ) {
			$column = "CASE WHEN $wpdb->posts.post_type = 'product_variation' THEN $wpdb->posts.post_parent ELSE $wpdb->posts.ID END";
			$this->collection_filters[ spl_object_id( $request ) ] = $this->visibility_sql( $column, [ 'post_type' => 'product' ] );

			return $result;
		}

		if ( null !== $result || ! preg_match( '#^/wc/store/(?:v1/)?products(?:/\(\?P<(id|slug)>.*)?$#i', $route, $match ) ) {
			return $result;
		}

		$this->store_requests[ spl_object_id( $request ) ] = empty( $match[1] );

		return $result;
	}

	/**
	 * Constrain the ID query before WooCommerce builds objects, pagination and HEAD totals.
	 *
	 * @param string|mixed $where Native conditions.
	 * @param WP_Query     $query Product query.
	 *
	 * @return string
	 */
	public function protect_store_query( $where, WP_Query $query ): string {
		global $wpdb;

		$where = (string) $where;

		if ( $query === self::$access_query || 'ids' !== $query->get( 'fields' ) ) {
			return $where;
		}

		if ( ! $this->collection_filters && ! in_array( true, $this->store_requests, true ) ) {
			return $where;
		}

		$types = (array) $query->get( 'post_type' );
		if ( ! array_intersect( [ 'product', 'product_variation' ], $types ) ) {
			return $where;
		}

		if ( $this->collection_filters ) {
			return $where . end( $this->collection_filters );
		}

		$column = $wpdb->posts . '.ID';
		$args   = $query->query_vars;
		if ( in_array( 'product_variation', $types, true ) ) {
			$column = "CASE WHEN $wpdb->posts.post_type = 'product_variation' THEN $wpdb->posts.post_parent ELSE $wpdb->posts.ID END";
			$args   = [ 'post_type' => 'product' ];
		}

		return $where . $this->visibility_sql( $column, $args );
	}

	/**
	 * Check the actual serialized ID, including slug lookups and cached results.
	 *
	 * @param mixed           $response Native response.
	 * @param array           $handler  Route handler.
	 * @param WP_REST_Request $request  Incoming request.
	 *
	 * @return mixed
	 */
	public function protect_store_response( $response, array $handler, WP_REST_Request $request ) {
		$key = spl_object_id( $request );
		unset( $this->collection_filters[ $key ] );

		if ( ! isset( $this->store_requests[ $key ] ) ) {
			return $response;
		}

		$collection = $this->store_requests[ $key ];
		unset( $this->store_requests[ $key ] );

		if ( ! $response instanceof WP_REST_Response || ! is_array( $response->get_data() ) ) {
			return $response;
		}

		$data = $response->get_data();
		if ( ! $collection ) {
			return $this->is_hidden_product( $data ) ? $this->access_error() : $response;
		}

		foreach ( $data as $index => $item ) {
			if ( $this->is_hidden_product( $item ) ) {
				unset( $data[ $index ] );
			}
		}

		$response->set_data( array_values( $data ) );

		return $response;
	}

	/**
	 * Variations can inherit their parent product's descriptions.
	 *
	 * @param mixed $item Serialized product.
	 */
	private function is_hidden_product( $item ): bool {
		$id   = (int) ( $item['id'] ?? 0 );
		$post = $id ? get_post( $id ) : null;

		return $this->is_rest_post_protected( $post ) ||
			( $post && 'product_variation' === $post->post_type && $this->is_rest_post_protected( get_post( $post->post_parent ) ) );
	}

	/**
	 * Remove descriptions of protected archives from product categories, tags, brands and attributes.
	 *
	 * @param mixed           $response Native response.
	 * @param array           $handler  Route handler.
	 * @param WP_REST_Request $request  Incoming request.
	 *
	 * @return mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function protect_store_terms( $response, array $handler, WP_REST_Request $request ) {
		// Match the route as WP_REST_Server does: its pattern also matches a trailing newline.
		$route = '@^/wc/store/(?:v1/)?products/(?:(?:categories|tags|brands)(?:/[\w-]+)?|attributes/\d+/terms)$@i';

		if ( ! $response instanceof WP_REST_Response || ! preg_match( $route, $request->get_route() ) ) {
			return $response;
		}

		$data = (array) $response->get_data();

		$response->set_data(
			isset( $data['id'] ) ? $this->clear_store_term( $data ) : array_map( [ $this, 'clear_store_term' ], $data )
		);

		return $response;
	}

	/**
	 * Remove the description of a term, if its archive is protected.
	 *
	 * @param array|mixed $item Serialized term.
	 *
	 * @return array
	 */
	private function clear_store_term( $item ): array {
		$item = (array) $item;
		$term = get_term( (int) ( $item['id'] ?? 0 ) );

		if ( $term instanceof WP_Term && $this->is_term_hidden( $term ) ) {
			$item['description'] = '';
		}

		return $item;
	}

	/**
	 * ID-only queries skip the_posts before Essential Addons hydrates each post.
	 *
	 * @param array|mixed $prepared Load More widget settings and query arguments.
	 *
	 * @return array
	 */
	public function protect_load_more( $prepared ): array {
		$prepared = (array) $prepared;

		if ( isset( $prepared['args'] ) && is_array( $prepared['args'] ) ) {
			$prepared['args']['fields']           = 'all';
			$prepared['args']['suppress_filters'] = false;
		}

		return $prepared;
	}

	/**
	 * Only the term archive's own rule governs its text.
	 *
	 * @param WP_REST_Response|mixed $response Prepared term.
	 * @param WP_Term                $term     Term being serialized.
	 *
	 * @return WP_REST_Response|mixed
	 */
	public function protect_term( $response, $term ) {
		return $this->is_term_hidden( $term ) ? $this->clear_archive( $response ) : $response;
	}

	/**
	 * Only the author archive's own rule governs its text.
	 *
	 * @param WP_REST_Response|mixed $response Prepared user.
	 * @param WP_User                $user     User being serialized.
	 *
	 * @return WP_REST_Response|mixed
	 */
	public function protect_author( $response, $user ) {
		return $this->is_hidden_author( $user ) ? $this->clear_archive( $response ) : $response;
	}

	/**
	 * Whether a local author's archive biography is protected for this visitor.
	 *
	 * @param WP_User $user Local author.
	 *
	 * @return bool
	 */
	public function is_hidden_author( WP_User $user ): bool {
		if ( current_user_can( 'list_users' ) || current_user_can( 'edit_user', $user->ID ) ) {
			return false;
		}

		$url = get_author_posts_url( $user->ID, $user->user_nicename );

		return $this->is_url_protected( $url );
	}

	/**
	 * Only the rule of the post type archive governs its text.
	 *
	 * @param WP_REST_Response|mixed $response  Prepared post type.
	 * @param WP_Post_Type           $post_type Post type being serialized.
	 *
	 * @return WP_REST_Response|mixed
	 */
	public function protect_post_type( $response, $post_type ) {
		$url = ArchiveUrls::get_post_type_url( $post_type->name );

		if ( ! $url || current_user_can( $post_type->cap->edit_posts ) ) {
			return $response;
		}

		return $this->is_url_protected( $url ) ? $this->clear_archive( $response ) : $response;
	}

	/**
	 * Whether the archive of a term needs a clearance from the current user.
	 *
	 * @param WP_Term|mixed $term Term.
	 *
	 * @return bool
	 */
	private function is_term_hidden( $term ): bool {
		if ( current_user_can( 'edit_term', $term->term_id ) ) {
			return false;
		}

		$url = get_term_link( $term );

		return is_string( $url ) && $this->is_url_protected( $url );
	}

	/**
	 * Leave in the response only what a link to the archive page shows.
	 *
	 * @param WP_REST_Response|mixed $response Prepared term, user or post type.
	 *
	 * @return WP_REST_Response|mixed
	 */
	private function clear_archive( $response ) {
		if ( ! $response instanceof WP_REST_Response ) {
			return $response;
		}

		$data  = array_intersect_key( (array) $response->get_data(), array_flip( self::ARCHIVE_FIELDS ) );
		$empty = [
			'description' => '',
			'meta'        => [],
		];

		$response->set_data( array_merge( $data, array_intersect_key( $empty, $data ) ) );

		return $response;
	}

	/**
	 * Cache completed queries only for the same rules, clearance and editor.
	 *
	 * @param array|mixed $args Native query arguments.
	 *
	 * @return array
	 */
	public function scope_cached_query( $args ): array {
		$args = (array) $args;

		$args['hcap_visibility'] = hash(
			'sha256',
			wp_json_encode( [ $this->index_version(), $this->visible_scopes(), get_current_user_id(), wp_cache_get_last_changed( 'posts' ) ] )
		);

		return $args;
	}

	/**
	 * Check the post selected by Avada after its native nonce check.
	 *
	 * @param string $excerpt Product excerpt.
	 *
	 * @return string
	 */
	public function protect_quick_view( $excerpt ) {
		if ( doing_action( 'fusion_quick_view_summary_content' ) && $this->is_rest_post_protected( get_post() ) ) {
			return '';
		}

		return $excerpt;
	}

	/**
	 * Check the parent before serializing an available variation.
	 *
	 * @param array  $data    Variation data.
	 * @param object $product Variable product.
	 *
	 * @return array
	 */
	public function protect_variation( $data, $product ) {
		if ( ! empty( $data['variation_description'] ) && $this->is_rest_post_protected( get_post( $product->get_id() ) ) ) {
			$data['variation_description'] = '';
		}

		return $data;
	}

	/**
	 * Check the post Otter will render after its native permission callback.
	 *
	 * @param mixed           $result  Existing response.
	 * @param WP_REST_Request $request REST request.
	 * @param string          $route   Matched route.
	 *
	 * @return mixed
	 */
	public function protect_dynamic_preview( $result, WP_REST_Request $request, string $route ) {
		if ( null !== $result || '/otter/v1/dynamic/preview' !== $route || ! is_scalar( $request['context'] ) ) {
			return $result;
		}

		return $this->is_rest_post_protected( get_post( $request['context'] ) ) ? $this->access_error() : $result;
	}

	/**
	 * Check event text after native model rendering, including length arguments.
	 *
	 * @param mixed  $value       Rendered placeholder.
	 * @param object $event       Event model.
	 * @param string $placeholder Original placeholder.
	 *
	 * @return mixed
	 */
	public function protect_event_excerpt( $value, $event, $placeholder ) {
		if (
			! empty( $event->post_id ) &&
			preg_match( '/^#_(?:EVENT)?(?:EXCERPT|NOTES)/i', $placeholder ) &&
			$this->protect_event( false, $event )
		) {
			return '';
		}

		return $value;
	}

	/**
	 * LearnPress may supply a cached course without running WP_Query.
	 *
	 * @param object $course Prepared archive item.
	 *
	 * @return object
	 */
	public function protect_course( $course ) {
		if ( ! empty( $course->ID ) && $this->is_rest_post_protected( get_post( $course->ID ) ) ) {
			$course->description = '';
		}

		return $course;
	}

	/**
	 * Restrict LearnPress's custom-table selection before native pagination and totals.
	 *
	 * @param CourseJsonFilter|mixed $filter Native course query.
	 * @return CourseJsonFilter|mixed
	 */
	public function protect_course_query( $filter ) {
		global $wpdb;

		if ( ! $filter instanceof CourseJsonFilter || ! $this->is_visitor_request() || $this->can_edit_post_types( 'lp_course' ) ) {
			return $filter;
		}

		$copy  = clone $filter;
		$alias = $filter->collection_alias ?: 'c';
		if ( ! is_string( $alias ) || ! preg_match( '/^[A-Za-z_][A-Za-z0-9_]*$/D', $alias ) ) {
			$copy->where[] = ' AND 1=0';

			return $copy;
		}

		$condition = $this->visible_posts_sql( $alias . '.ID', [ 'post_type' => 'lp_course' ] );
		$user_id   = get_current_user_id();
		if ( $user_id ) {
			$condition .= ' OR ' . $alias . '.ID IN (' . $wpdb->prepare(
				"SELECT ID FROM $wpdb->posts WHERE post_author = %d AND post_type = %s",
				$user_id,
				'lp_course'
			) . ')';
		}

		$copy->where[] = ' AND (' . $condition . ')';

		return $copy;
	}

	/**
	 * Stop the modal before MEC reads the shared guest cache.
	 *
	 * @param int $id Resolved event post ID.
	 */
	public function protect_event_modal( $id ): void {
		if ( $this->is_rest_post_protected( get_post( $id ) ) ) {
			wp_die( esc_html( $this->access_error()->get_error_message() ), '', [ 'response' => 403 ] );
		}
	}

	/**
	 * Check the source of a blog post activity after the activity cache lookup.
	 *
	 * @param WP_REST_Response $response Prepared activity.
	 * @param WP_REST_Request  $request  REST request.
	 * @param object           $activity Stored activity.
	 *
	 * @return WP_REST_Response
	 */
	public function protect_activity( $response, $request, $activity ) {
		if (
			$response instanceof WP_REST_Response &&
			isset( $response->data['content'] ) &&
			$this->activity_hidden( $activity )
		) {
			$response->data['content'] = array_fill_keys( array_keys( $response->data['content'] ), '' );
		}

		return $response;
	}

	/**
	 * Both cart item and cross-sell schemas read descriptions from the product.
	 *
	 * @param string $description Product text.
	 * @param object $product     Product or variation.
	 *
	 * @return string
	 */
	public function protect_cart_description( $description, $product ) {
		if ( $description &&
			( Request::is_rest() || ( function_exists( 'wp_is_rest_endpoint' ) && wp_is_rest_endpoint() ) ) &&
			$this->is_hidden_product( [ 'id' => $product->get_id() ] )
		) {
			return '';
		}

		return $description;
	}

	/**
	 * WooCommerce caches both counts and matching IDs before it runs WP_Query.
	 * Include the same visibility condition in both native cache keys.
	 *
	 * @param mixed  $counts Existing count override.
	 * @param string $type   Aggregate type.
	 * @param array  $args   Product query.
	 * @param array  $extra  Additional filter options.
	 *
	 * @return mixed
	 */
	public function protect_filter_data( $counts, $type, $args, $extra ) {
		if ( ! $this->collection_filters || isset( $args['hcap_visibility'] ) ||
			! in_array( $type, [ 'attribute', 'taxonomy' ], true ) || empty( $extra['taxonomy'] )
		) {
			return $counts;
		}

		$args                = $this->scope_cached_query( $args );
		$args['hcap_filter'] = md5( end( $this->collection_filters ) );

		$provider = wc_get_container()->get( \Automattic\WooCommerce\Internal\ProductFilters\FilterDataProvider::class );
		$filters  = $provider->with( new \Automattic\WooCommerce\StoreApi\Utilities\ProductQuery() );

		return 'attribute' === $type
			? $filters->get_attribute_counts( $args, $extra['taxonomy'] )
			: $filters->get_taxonomy_counts( $args, $extra['taxonomy'] );
	}

	/**
	 * Hide authored Tutor details outside the cleared course page.
	 *
	 * @param array|mixed $detail  Native course details after guest redaction.
	 * @param int|mixed   $post_id Course ID.
	 *
	 * @return array
	 */
	public function protect_course_info( $detail, $post_id ): array {
		$detail  = (array) $detail;
		$post_id = (int) $post_id;

		if ( $post_id && $this->is_rest_post_protected( get_post( $post_id ) ) ) {
			foreach ( [ 'course_benefits', 'course_requirements', 'course_target_audience', 'course_material_includes' ] as $key ) {
				if ( isset( $detail[ $key ] ) ) {
					$detail[ $key ] = [];
				}
			}
		}

		return $detail;
	}

	/**
	 * Suppress the complete rendered message, including any inline quotation.
	 *
	 * @param mixed  $response Native AJAX payload.
	 * @param string $action wpDiscuz operation.
	 *
	 * @return mixed
	 */
	public function protect_discuz_message( $response, $action ) {
		if ( ! is_array( $response ) || ! in_array( $action, [ 'wpdGetSingleComment', 'wpdReadMore' ], true ) ) {
			return $response;
		}

		// Read the same original input as WpdiscuzHelper::sanitize().
		$id = filter_input( INPUT_POST, 'commentId', FILTER_SANITIZE_NUMBER_INT );
		if ( null === $id ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- wpDiscuz has already validated the operation.
			$id = filter_var( wp_unslash( $_POST['commentId'] ?? '' ), FILTER_SANITIZE_NUMBER_INT );
		}
		$comment = $id ? get_comment( $id ) : null;
		if ( $comment && $this->is_comment_hidden( $comment ) ) {
			$response['message'] = '';
		}

		return $response;
	}

	/**
	 * Preserve native password protection and apply the source site's clearance.
	 *
	 * @param bool   $required Native decision.
	 * @param object $event Events Manager event.
	 *
	 * @return bool
	 */
	public function protect_event( $required, $event ): bool {
		return $required || ( ! empty( $event->post_id ) && $this->source_hidden(
			(int) ( $event->blog_id ?? 0 ),
			(int) $event->post_id
		) );
	}

	/**
	 * Resolve content on its owning site with isolated settings and post caches.
	 *
	 * @param int  $blog_id Origin site, or zero for local content.
	 * @param int  $id Source object ID.
	 * @param bool $comment Whether the source is a WordPress comment.
	 *
	 * @return bool
	 */
	public function source_hidden( int $blog_id, int $id, bool $comment = false ): bool {
		$switch = $blog_id && get_current_blog_id() !== $blog_id;
		if ( $switch && ( ! is_multisite() || ! get_site( $blog_id ) ) ) {
			return false;
		}

		if ( $switch ) {
			switch_to_blog( $blog_id );
		}

		try {
			$target = new self();
			if ( ! $target->load_rules() ) {
				return false;
			}

			if ( $comment ) {
				$source = get_comment( $id );

				return $source && $target->is_comment_hidden( $source );
			}

			return $target->is_rest_post_protected( get_post( $id ) );
		} finally {
			if ( $switch ) {
				restore_current_blog();
			}
		}
	}

	/**
	 * Check each event at the shared single and upcoming iCalendar serializer.
	 *
	 * @param string $description Event description.
	 * @param int    $id Source event ID.
	 *
	 * @return string
	 */
	public function protect_calendar_description( $description, $id ) {
		return $id && $this->is_rest_post_protected( get_post( $id ) ) ? '' : $description;
	}

	/**
	 * Check the package selected by Download Manager before it streams bytes on any entry script.
	 *
	 * @param array $package Native package data.
	 */
	public function protect_download( $package ): void {
		$id = is_array( $package ) ? (int) ( $package['ID'] ?? 0 ) : 0;

		if ( $id && $this->is_rest_post_protected( get_post( $id ) ) ) {
			wp_die( esc_html( $this->access_error()->get_error_message() ), '', [ 'response' => 403 ] );
		}
	}

	/**
	 * Filter the excerpt before LearnPress assembles a course list item.
	 *
	 * @param array|mixed $section Course item markup.
	 * @param object      $course  LearnPress course model.
	 *
	 * @return array
	 */
	public function protect_course_excerpt( $section, $course ): array {
		$section = (array) $section;

		if ( $this->is_rest_post_protected( get_post( $course->get_id() ) ) ) {
			unset( $section['short_des'] );
		}

		return $section;
	}

	/**
	 * Recheck the final loop after bbPress prepends sticky topics.
	 *
	 * @param bool     $has_topics Native loop result.
	 * @param WP_Query $query Final topic query.
	 *
	 * @return bool
	 */
	public function protect_topics( $has_topics, WP_Query $query ): bool {
		if ( ! $has_topics || empty( $query->posts ) ) {
			return false;
		}

		$count   = count( $query->posts );
		$visible = array_filter(
			$query->posts,
			function ( $post ) {
				return ! $post instanceof WP_Post || ! $this->is_rest_post_protected( $post );
			}
		);
		$removed = $count - count( $visible );
		if ( ! $removed ) {
			return true;
		}

		$query->posts            = array_values( $visible );
		$query->post_count       = count( $visible );
		$query->post             = $query->posts[0] ?? null;
		$query->found_posts      = max( $query->post_count, $query->found_posts - $removed );
		$per_page                = (int) ( $query->posts_per_page ?? $query->get( 'posts_per_page' ) );
		$query->max_num_pages    = $per_page > 0 ? (int) ceil( $query->found_posts / $per_page ) : (int) (bool) $visible;
		$query->pagination_links = $this->topic_links( $query );

		return $query->have_posts();
	}

	/**
	 * Rebuild bbPress pagination with the visible totals.
	 *
	 * @param WP_Query $query Final topic query.
	 *
	 * @return string
	 */
	private function topic_links( WP_Query $query ): string {
		if ( $query->max_num_pages < 2 || ! function_exists( 'bbp_paginate_links' ) ) {
			return '';
		}

		$args = [
			'base'      => bbp_get_topics_pagination_base( $query->get( 'post_parent' ) ),
			'format'    => '',
			'total'     => $query->max_num_pages,
			'current'   => $query->paged ?? 1,
			'prev_text' => is_rtl() ? '&rarr;' : '&larr;',
			'next_text' => is_rtl() ? '&larr;' : '&rarr;',
			'mid_size'  => 1,
			'add_args'  => bbp_get_view_all_for_object( 'edit_others_topics', absint( $query->get( 'post_parent' ) ) ) ? [ 'view' => 'all' ] : false,
		];

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- bbPress filter.
		return (string) bbp_paginate_links( apply_filters( 'bbp_topic_pagination', $args ) );
	}

	/**
	 * Work on a private copy after BuddyPress loads the cached activity tree.
	 *
	 * @param array $result Collection and pagination metadata.
	 *
	 * @return array
	 */
	public function protect_activity_collection( $result ) {
		if ( ! empty( $result['activities'] ) && is_array( $result['activities'] ) ) {
			$result['activities'] = $this->visible_activities( $result['activities'] );
		}

		return $result;
	}

	/**
	 * Keep comment keys and the original source post while traversing replies.
	 *
	 * @param array       $items Activities or child replies.
	 * @param object|null $root Root activity.
	 *
	 * @return array
	 */
	private function visible_activities( array $items, $root = null ): array {
		$visible = [];

		foreach ( $items as $key => $item ) {
			if ( ! is_object( $item ) ) {
				$visible[ $key ] = $item;
				continue;
			}

			$copy = clone $item;
			if ( $this->activity_hidden( $item, $root ) ) {
				$copy->content = '';
			}

			if ( ! empty( $item->children ) && is_array( $item->children ) ) {
				$copy->children = $this->visible_activities( $item->children, $root ?? $item );
			}

			$visible[ $key ] = $copy;
		}

		return $visible;
	}

	/**
	 * The embed of an activity takes its content past the queries of BuddyPress.
	 *
	 * @param string|mixed $excerpt Excerpt of the current activity.
	 *
	 * @return string
	 */
	public function protect_activity_excerpt( $excerpt ): string {
		$activity = $GLOBALS['activities_template']->activity ?? null;

		return $activity && $this->activity_hidden( $activity ) ? '' : (string) $excerpt;
	}

	/**
	 * Resolve direct tracking records and synchronized WordPress comments.
	 *
	 * @param object      $item Activity record.
	 * @param object|null $root Root activity for nested replies.
	 *
	 * @return bool
	 */
	private function activity_hidden( $item, $root = null ): bool {
		if ( 'activity_comment' === ( $item->type ?? '' ) ) {
			return $this->synced_comment_hidden( $item, $root );
		}

		$source = $this->get_activity_source( $item );

		return $source && $this->source_hidden( ...$source );
	}

	/**
	 * Get the post or the comment which an activity shows.
	 *
	 * @param object $item Activity record.
	 *
	 * @return array Blog ID, object ID and whether the object is a comment. An empty array for other activities.
	 */
	private function get_activity_source( $item ): array {
		$type = (string) ( $item->type ?? '' );

		if ( in_array( $type, [ 'bbp_topic_create', 'bbp_reply_create' ], true ) ) {
			return $this->get_forum_source( $item );
		}

		$id         = (int) ( $item->secondary_item_id ?? 0 );
		$is_comment = 'new_blog_comment' === $type;
		$is_post    = 'new_blog_post' === $type;

		if ( ! $is_comment && ! $is_post && function_exists( 'bp_activity_post_type_get_tracking_arg' ) ) {
			$is_tracked = (bool) bp_activity_post_type_get_tracking_arg( $type, 'post_type' );
			// Only the arguments of posts have a callback for their comments.
			$is_post    = $is_tracked && bp_activity_post_type_get_tracking_arg( $type, 'comment_format_callback' );
			$is_comment = $is_tracked && ! $is_post;
		}

		return $id && ( $is_post || $is_comment ) ? [ (int) $item->item_id, $id, $is_comment ] : [];
	}

	/**
	 * Get the topic of bbPress which an activity shows. A reply is shown on the page of its topic.
	 *
	 * @param object $item Activity record.
	 *
	 * @return array Blog ID, topic ID and false, as the topic is not a comment.
	 */
	private function get_forum_source( $item ): array {
		// An activity of a group has the ID of the group first.
		$id      = (int) ( 'groups' === $item->component ? $item->secondary_item_id : $item->item_id );
		$blog_id = 0;
		if ( is_multisite() && ! empty( $item->primary_link ) ) {
			$url  = wp_parse_url( $item->primary_link );
			$site = empty( $url['host'] ) ? null : get_site_by_path( $url['host'], $url['path'] ?? '/' );
			if ( ! $site ) {
				return [];
			}
			$blog_id = (int) $site->blog_id;
		}

		if ( $id && 'bbp_reply_create' === $item->type ) {
			$switch = $blog_id && get_current_blog_id() !== $blog_id;
			if ( $switch ) {
				switch_to_blog( $blog_id );
			}
			try {
				$id = (int) wp_get_post_parent_id( $id );
			} finally {
				if ( $switch ) {
					restore_current_blog();
				}
			}
		}

		return $id ? [ $blog_id, $id, false ] : [];
	}

	/**
	 * Follow the native comment mapping, never an activity ID as a WP comment ID.
	 *
	 * @param object      $item Activity reply.
	 * @param object|null $root Parent post activity, if already available.
	 *
	 * @return bool
	 */
	private function synced_comment_hidden( $item, $root ): bool {
		if ( empty( $item->id ) || ! function_exists( 'bp_activity_get_meta' ) ) {
			return false;
		}

		$id = (int) bp_activity_get_meta( $item->id, 'bp_blogs_post_comment_id' );
		if ( ! $id ) {
			return false;
		}

		if ( ! $root && ! empty( $item->item_id ) ) {
			$root = new \BP_Activity_Activity( $item->item_id );
		}

		$source = $root ? $this->get_activity_source( $root ) : [];

		return $source && ! $source[2] && $this->source_hidden( $source[0], $id, true );
	}

	/**
	 * Check the selected URL before init serializers and request rewriting.
	 * The main query is not ready yet, so defer canonical checks to template_redirect.
	 */
	public function protect_selected_request(): void {
		if ( '' === $this->resource_scope || 'wp-login.php' === ( $GLOBALS['pagenow'] ?? '' ) ) {
			return;
		}

		$scope = $this->resource_scope;
		$this->resolve_path_scope();
		$this->enforce_clearance();
		$this->resource_scope = $scope;
	}

	/**
	 * Combine path and query rules consistently at both clearance checks.
	 */
	private function resolve_path_scope(): void {
		$path       = explode( '?', $this->request_uri, 2 )[0];
		$path_scope = $this->match_resource_scope( $this->normalize_url( $path, true ) );
		if ( '' !== $path_scope && $path_scope !== $this->resource_scope ) {
			$this->resource_scope = '' === $this->resource_scope ? $path_scope : $path_scope . "\n" . $this->resource_scope;
		}
	}
}
