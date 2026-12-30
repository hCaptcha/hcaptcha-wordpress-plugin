<?php
/**
 * AutoVerify class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\AutoVerify;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use WP_Query;
use WP_Widget_Block;

/**
 * Class AutoVerify
 */
class AutoVerify {

	/**
	 * Transient name where to store registered forms.
	 */
	public const TRANSIENT = 'hcaptcha_auto_verify';

	/**
	 * Prefix for persistent registrations, keyed by the form action path.
	 */
	private const OPTION_PREFIX = 'hcaptcha_auto_verify_form_';

	/**
	 * Public WordPress query variables selecting a single post.
	 */
	private const QUERY_SELECTORS = [ 'page_id', 'p', 'pagename', 'name', 'attachment_id', 'subpost_id', 'attachment', 'subpost' ];

	/**
	 * Prefixes of the fields added to a form by the hCaptcha widget and its nonce.
	 */
	private const SERVICE_FIELDS = [ 'hcap_', 'hcaptcha-', 'hcaptcha_', 'h-captcha-response', '_wp_http_referer' ];

	/**
	 * Legacy transient size limit, retained for compatibility.
	 *
	 * @deprecated Registrations are stored in persistent options.
	 * @noinspection PhpUnused
	 */
	public const MAX_TRANSIENT_SIZE = 512 * 1024;

	/**
	 * Script handle.
	 */
	public const HANDLE = 'hcaptcha-auto-verify';

	/**
	 * Script localization object.
	 */
	public const OBJECT = 'HCaptchaAutoVerifyObject';

	/**
	 * The hCaptcha forms' registry.
	 *
	 * @var array
	 */
	protected array $registry = [];

	/**
	 * Raw registration reads, scoped to this request and site.
	 *
	 * @var array
	 */
	private array $registration_cache = [];

	/**
	 * Legacy registration reads, scoped to this request and site.
	 *
	 * @var array
	 */
	private array $legacy_registration_cache = [];

	/**
	 * Unregistered post types selected by the current request.
	 *
	 * @var array
	 */
	private array $pending_post_types = [];

	/**
	 * Delete stored form registrations during plugin uninstallation.
	 *
	 * @return void
	 */
	public static function delete_all(): void {
		global $wpdb;

		$like = $wpdb->esc_like( self::OPTION_PREFIX ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$option_names = $wpdb->get_col(
			$wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s", $like )
		);

		foreach ( $option_names as $option_name ) {
			delete_option( $option_name );
		}

		delete_transient( self::TRANSIENT );
	}

	/**
	 * Init class.
	 *
	 * @return void
	 */
	public function init(): void {
		$this->init_hooks();
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		add_action( 'init', [ $this, 'verify' ], - PHP_INT_MAX );
		add_filter( 'hcap_form_args', [ $this, 'add_default_id' ] );
		add_filter( 'the_content', [ $this, 'content_filter' ], PHP_INT_MAX );
		add_filter( 'widget_block_content', [ $this, 'widget_block_content_filter' ], PHP_INT_MAX, 3 );
		add_filter( 'widget_text_content', [ $this, 'content_filter' ], PHP_INT_MAX );
		add_filter( 'widget_text', [ $this, 'content_filter' ], PHP_INT_MAX );
		add_action( 'hcap_auto_verify_register', [ $this, 'content_filter' ] );
		add_action( 'hcap_register_form', [ $this, 'register_hcaptcha' ] );
		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
	}

	/**
	 * Add default id to the auto-verified hCaptcha form.
	 *
	 * @param array|mixed $args hCaptcha form arguments.
	 *
	 * @return array
	 */
	public function add_default_id( $args ): array {
		$args = (array) $args;
		$auto = filter_var( $args['auto'] ?? false, FILTER_VALIDATE_BOOLEAN );

		if ( ! $auto ) {
			return $args;
		}

		$args['id'] = $this->normalize_id( $args );

		return $args;
	}

	/**
	 * Filter page content and register the form for auto verification.
	 *
	 * @param string|mixed $content Content.
	 *
	 * @return string
	 */
	public function content_filter( $content ): string {
		return $this->process_content( $content );
	}

	/**
	 * Filter block widget content and register the form for auto verification.
	 *
	 * @param string|mixed    $content  The widget content.
	 * @param array           $instance Array of settings for the current widget.
	 * @param WP_Widget_Block $widget   Current Block widget instance.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function widget_block_content_filter( $content, array $instance, WP_Widget_Block $widget ): string {
		return $this->process_content( $content );
	}

	/**
	 * Register hCaptcha form.
	 *
	 * @param array|mixed $args Arguments.
	 *
	 * @return void
	 */
	public function register_hcaptcha( $args ): void {
		if ( ! is_array( $args ) ) {
			return;
		}

		$args['id'] = $this->normalize_id( $args );
		$widget_id  = HCaptcha::widget_id_value( $args['id'] );

		$this->registry[ $widget_id ] = $args;
	}

	/**
	 * Normalize hCaptcha widget id.
	 *
	 * @param array $args Arguments.
	 *
	 * @return array
	 */
	private function normalize_id( array $args ): array {
		$id            = (array) ( $args['id'] ?? [] );
		$normalized_id = [
			'source'  => empty( $id['source'] ) ? [ self::class ] : (array) $id['source'],
			'form_id' => empty( $id['form_id'] ) ? (int) get_the_ID() : $id['form_id'],
		];
		$honeypot      = $id['honeypot'] ?? $args['honeypot'] ?? null;

		if ( null !== $honeypot ) {
			$normalized_id['honeypot'] = filter_var( $honeypot, FILTER_VALIDATE_BOOLEAN );
		}

		return $normalized_id;
	}

	/**
	 * Enqueue scripts.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		if ( ! array_filter( array_column( $this->registry ?? [], 'ajax' ) ) ) {
			return;
		}

		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::HANDLE,
			constant( 'HCAPTCHA_URL' ) . "/assets/js/hcaptcha-auto-verify$min.js",
			[ 'jquery' ],
			constant( 'HCAPTCHA_VERSION' ),
			true
		);

		wp_localize_script(
			self::HANDLE,
			self::OBJECT,
			[
				'successMsg'      => __( 'The form was submitted successfully.', 'hcaptcha-for-forms-and-more' ),
				'submittingMsg'   => __( 'Submitting the form...', 'hcaptcha-for-forms-and-more' ),
				'errorMsg'        => __( 'The form could not be submitted. Please try again.', 'hcaptcha-for-forms-and-more' ),
				'networkErrorMsg' => __( 'Could not confirm whether the form was submitted. Check before trying again.', 'hcaptcha-for-forms-and-more' ),
			]
		);

		wp_enqueue_script( 'hcaptcha' );
	}

	/**
	 * Verify a form automatically.
	 *
	 * @return void
	 * @noinspection ForgottenDebugOutputInspection
	 */
	public function verify(): void {
		// Do not let client-controlled REST request shape bypass verification.
		if ( ! Request::is_post() || ! Request::is_frontend( false ) ) {
			return;
		}

		$registered_form = $this->get_registered_form_for_request();

		if ( null === $registered_form ) {
			$this->defer_post_type_verification();

			return;
		}

		// A response token belongs to one verification even when more types register later in the request.
		remove_action( 'registered_post_type', [ $this, 'verify_post_type' ], -PHP_INT_MAX );
		$this->pending_post_types = [];

		$args   = $registered_form['args'] ?? [];
		$ajax   = $args['ajax'] ?? '';
		$result = $this->verify_submission( $registered_form );

		if ( $ajax ) {
			add_filter( 'wp_doing_ajax', '__return_true' );
		}

		if ( null !== $result ) {
			$_POST = [];

			wp_die(
				esc_html( $result ),
				'hCaptcha',
				[
					'back_link' => true,
					'response'  => 403,
				]
			);
		}
	}

	/**
	 * Retry only when a post type selected by the native request becomes available.
	 *
	 * @param string $post_type Registered post type.
	 */
	public function verify_post_type( string $post_type ): void {
		if ( ! isset( $this->pending_post_types[ $post_type ] ) ) {
			return;
		}

		remove_action( 'registered_post_type', [ $this, 'verify_post_type' ], -PHP_INT_MAX );
		$this->pending_post_types = [];
		$this->verify();
	}

	/**
	 * Wait for a relevant CPT without retrying unrelated frontend submissions.
	 */
	private function defer_post_type_verification(): void {
		remove_action( 'registered_post_type', [ $this, 'verify_post_type' ], -PHP_INT_MAX );
		$this->pending_post_types = [];
		$query_vars               = $this->get_request_query_vars();
		$selectors                = array_intersect_key( $query_vars, array_flip( self::QUERY_SELECTORS ) );

		if ( ! array_filter( array_filter( $selectors, 'is_scalar' ) ) ||
			'wp-login.php' === basename( Request::filter_input( INPUT_SERVER, 'SCRIPT_NAME' ) ) ) {
			return;
		}

		$post_id    = $this->get_query_post_id( $query_vars );
		$post       = $post_id ? get_post( $post_id ) : null;
		$post_types = $post ? [ $post->post_type ] : (array) ( $query_vars['post_type'] ?? [] );

		foreach ( $post_types as $post_type ) {
			if ( is_string( $post_type ) && '' !== $post_type && ! post_type_exists( $post_type ) ) {
				$this->pending_post_types[ $post_type ] = true;
			}
		}

		if ( $this->pending_post_types ) {
			add_action( 'registered_post_type', [ $this, 'verify_post_type' ], -PHP_INT_MAX );
		}
	}

	/**
	 * Get the registered form for the current request.
	 *
	 * @return array|null
	 */
	private function get_registered_form_for_request(): ?array {
		$request_uri = $this->get_request_uri();

		if ( ! $request_uri ) {
			return null;
		}

		$path       = $this->get_path( $request_uri );
		$target_key = $this->get_target_key( $request_uri );

		if ( $target_key !== $path ) {
			$registered_form = $this->get_registered_form( $target_key );

			if ( null !== $registered_form ) {
				return $registered_form;
			}
		}

		$registered_form = $path ? $this->get_registered_form( $path ) : null;

		if ( null !== $registered_form ) {
			return $registered_form;
		}

		foreach ( $this->get_canonical_request_keys() as $canonical_key ) {
			if ( ! $canonical_key || $canonical_key === $path || $canonical_key === $target_key ) {
				continue;
			}

			$registered_form = $this->get_registered_form( $canonical_key );

			if ( null !== $registered_form ) {
				return $registered_form;
			}
		}

		return $this->get_signed_form();
	}

	/**
	 * Get the form of a request that has our widget, but comes to an address without registered forms.
	 *
	 * A list of posts and a 404 page do not own the forms in their widgets, and a form can be sent to another page.
	 * The signed id proves that this class has to verify the form, wherever it is sent.
	 *
	 * @return array|null
	 */
	private function get_signed_form(): ?array {
		$info = HCaptcha::decode_id_info();

		if ( ! $info['valid'] || [ self::class ] !== $info['id']['source'] ) {
			return null;
		}

		// Only a registration has the names of the nonce, so it is not checked here.
		return [ 'args' => [ 'id' => $info['id'] ] ];
	}

	/**
	 * Verify a registered form submission.
	 *
	 * @param array $registered_form Registered form.
	 *
	 * @return string|null
	 */
	private function verify_submission( array $registered_form ): ?string {
		if ( ! $registered_form ) {
			return API::filtered_result( hcap_get_error_messages()['bad-signature'], [ 'bad-signature' ] );
		}

		$args   = $registered_form['args'] ?? [];
		$action = $args['action'] ?? null;
		$name   = $args['name'] ?? null;

		return API::verify(
			$this->get_entry( $name, $action, $this->get_expected_id( $args ) )
		);
	}

	/**
	 * Get entry.
	 *
	 * @param string|null $name        Nonce field name. The nonce is not checked if the name and the action are null.
	 * @param string|null $action      Nonce action name.
	 * @param array       $expected_id Expected hCaptcha widget id.
	 *
	 * @return array
	 */
	private function get_entry( ?string $name, ?string $action, array $expected_id ): array {
		$entry = [
			'nonce_name'         => $name,
			'nonce_action'       => $action,
			'h-captcha-response' => Request::filter_input( INPUT_POST, 'h-captcha-response' ),
			'data'               => $this->get_data(),
			'expected_id'        => $expected_id,
		];

		/**
		 * Filter entry data for the server-registered automatic form.
		 *
		 * @param array $entry Verification entry with the registered form identity.
		 */
		return (array) apply_filters( 'hcap_auto_verify_entry', $entry );
	}

	/**
	 * Get expected hCaptcha widget id.
	 *
	 * @param array $args hCaptcha form arguments.
	 *
	 * @return array
	 */
	private function get_expected_id( array $args ): array {
		return (array) ( $args['id'] ?? [] );
	}

	/**
	 * Get form data for anti-spam checks.
	 *
	 * @return array
	 */
	private function get_data(): array {
		$data = [];

		// Nonce is verified later, in \HCaptcha\Helpers\API::verify().
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		foreach ( $_POST as $key => $value ) {
			if ( ! $this->is_service_field( (string) $key ) ) {
				$data[ $key ] = Request::filter_input( INPUT_POST, $key );
			}
		}

		return $data;
	}

	/**
	 * Whether the field is added to a form by the hCaptcha widget and its nonce.
	 *
	 * @param string $name Field name.
	 *
	 * @return bool
	 */
	private function is_service_field( string $name ): bool {
		foreach ( self::SERVICE_FIELDS as $prefix ) {
			if ( 0 === strpos( $name, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Register forms.
	 *
	 * @param array $forms Forms found in the content.
	 */
	protected function register_forms( array $forms ): void {
		$forms_data = [];

		foreach ( $forms as $form ) {
			$source  = $this->get_registration_source();
			$trusted = 'hcap_auto_verify_register' === current_filter();
			$action  = $this->get_registration_action( $form, $source, $trusted );

			if ( ! $action ) {
				// We cannot register a form without action specified or determined from $_SERVER['REQUEST_URI'].
				continue;
			}

			$widget_id_value = $this->get_widget_id_value( $form );
			$args            = $this->registry[ $widget_id_value ] ?? [];

			if ( ! $trusted && ( '' === $source || ! $this->owns_action( $source, $action ) ) ) {
				continue;
			}

			if ( $source === $action && ! empty( $args['auto'] ) && ! $this->allow_path( $action ) ) {
				continue;
			}

			$registration = [
				'action'    => $action,
				'inputs'    => $this->get_visible_input_names( $form ),
				'widget_id' => $widget_id_value,
				'source'    => $source,
				'args'      => $args,
			];

			if ( $trusted ) {
				// Only the explicit server-side registration hook can delegate a shared target.
				$registration['trusted'] = true;
			} elseif ( 0 === strpos( $source, 'post:' ) ) {
				$registration['content_hash'] = $this->content_hash( $source );
			}

			if ( $this->get_path( home_url( '/' ) ) === $action ) {
				// AJAX, API and webhook requests of other plugins come to the site address too.
				$registration['fields'] = $this->get_field_names( $form, (string) ( $args['name'] ?? '' ) );
			}

			$forms_data[] = $registration;
		}

		$this->update_form_registrations( $forms_data );
	}

	/**
	 * Limit the number of self-posting paths that have no persistent WordPress owner.
	 *
	 * @param string $action Normalized action path.
	 */
	private function allow_path( string $action ): bool {
		global $wpdb;

		if ( is_404() || strlen( $action ) > 2048 ) {
			return false;
		}

		$key   = self::OPTION_PREFIX . 'paths';
		$id    = hash( 'sha256', $action );
		$paths = get_option( $key, [] );
		if ( isset( $paths[ $id ] ) || false !== get_option( $this->get_option_name( $action ), false ) ) {
			return true;
		}

		if ( count( $paths ) >= 256 ) {
			return false;
		}

		// Serialize first visits so concurrent requests cannot grow the registry past the limit.
		$lock = 'hcap_paths_' . md5( $wpdb->options );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 1)', $lock ) );

		// Only 0 means that the lock is taken. A database without named locks, such as SQLite, returns something else.
		if ( '0' === (string) $acquired ) {
			return false;
		}

		try {
			wp_cache_delete( $key, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			$paths = get_option( $key, [] );
			if ( isset( $paths[ $id ] ) ) {
				return true;
			}

			return count( $paths ) < 256 && update_option( $key, $paths + [ $id => true ], false );
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * Scope actionless delegation to the selected owner instead of a visitor's alias.
	 *
	 * @param string $form Rendered form.
	 * @param string $source Selected owner.
	 * @param bool   $trusted Explicit integration registration.
	 * @return string
	 */
	private function get_registration_action( string $form, string $source, bool $trusted ): string {
		$attribute = trim( $this->get_form_action_attribute( $form ), "\x00..\x20" );

		if ( $trusted && '' === $attribute && 0 === strpos( $source, 'post:' ) ) {
			$permalink = get_permalink( (int) substr( $source, 5 ) );

			return $permalink ? $this->get_target_key( $permalink ) : '';
		}

		return $this->get_form_action( $form );
	}

	/**
	 * Get form action.
	 *
	 * @param string $form Form.
	 *
	 * @return string
	 */
	private function get_form_action( string $form ): string {
		$form_action = $this->get_form_action_attribute( $form );
		$form_action = trim( str_replace( [ "\t", "\r", "\n" ], '', $form_action ), "\x00..\x20" );

		if ( '' === $form_action ) {
			$form_action = $this->get_request_uri();
		} else {
			$form_action = $this->resolve_form_action( $form_action );
		}

		return $this->get_target_key( $form_action );
	}

	/**
	 * Read the first action attribute from the form's opening tag.
	 *
	 * @param string $form Form.
	 *
	 * @return string
	 */
	private function get_form_action_attribute( string $form ): string {

		// Read only the opening tag, consuming quoted values before inspecting the next attribute.
		if ( preg_match( '#<form(?=[\x09\x0a\x0c\x0d\x20/>])(?:[^>"\']|"[^"]*"|\'[^\']*\')*>#i', $form, $tag ) ) {
			preg_match_all(
				'#([^\x09\x0a\x0c\x0d\x20=/>]+)(?:[\x09\x0a\x0c\x0d\x20]*=[\x09\x0a\x0c\x0d\x20]*(?:"([^"]*)"|\'([^\']*)\'|([^\x09\x0a\x0c\x0d\x20>]*)))?#',
				substr( $tag[0], 5, -1 ),
				$attributes,
				PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL
			);

			foreach ( $attributes as $attribute ) {
				if ( 'action' !== strtolower( $attribute[1] ) ) {
					continue;
				}

				// Browsers use the first duplicate attribute and decode its entities once.
				return $this->decode_action_attribute( $attribute[2] ?? $attribute[3] ?? $attribute[4] ?? '' );
			}
		}

		return '';
	}

	/**
	 * Decode HTML attribute references once, including browser forms without semicolons.
	 *
	 * @param string $value Attribute value.
	 *
	 * @return string
	 */
	private function decode_action_attribute( string $value ): string {
		$legacy = [ 'AMP', 'COPY', 'GT', 'LT', 'QUOT', 'REG', 'amp', 'gt', 'lt', 'quot' ];

		foreach ( get_html_translation_table( HTML_ENTITIES, ENT_QUOTES | ENT_HTML401 ) as $character => $entity ) {
			if ( preg_match( '/^(?:\xc2[\xa0-\xbf]|\xc3[\x80-\xbf])$/', $character ) ) {
				$legacy[] = substr( $entity, 1, -1 );
			}
		}

		return preg_replace_callback(
			'/&#(?:[xX][\da-fA-F]+|\d+);?|&([a-zA-Z][a-zA-Z\d]*)(;|(?![a-zA-Z\d=]))/',
			function ( array $matches ) use ( $legacy ): string {
				if ( 0 === strpos( $matches[0], '&#' ) ) {
					return $this->decode_numeric_reference( $matches[0] );
				}

				if ( ';' !== $matches[2] && ! in_array( $matches[1], $legacy, true ) ) {
					return $matches[0];
				}

				return html_entity_decode( '&' . $matches[1] . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			},
			$value
		);
	}

	/**
	 * Decode a numeric reference with HTML's replacement and legacy control mapping.
	 *
	 * @param string $reference Numeric character reference.
	 *
	 * @return string
	 */
	private function decode_numeric_reference( string $reference ): string {
		$number = substr( rtrim( $reference, ';' ), 2 );
		$code   = 'x' === strtolower( $number[0] ) ? hexdec( substr( $number, 1 ) ) : (float) $number;

		if ( 0 === (int) $code || $code > 0x10ffff || ( $code >= 0xd800 && $code <= 0xdfff ) ) {
			return "\xef\xbf\xbd";
		}

		$controls = [
			0x80 => 0x20ac,
			0x82 => 0x201a,
			0x83 => 0x0192,
			0x84 => 0x201e,
			0x85 => 0x2026,
			0x86 => 0x2020,
			0x87 => 0x2021,
			0x88 => 0x02c6,
			0x89 => 0x2030,
			0x8a => 0x0160,
			0x8b => 0x2039,
			0x8c => 0x0152,
			0x8e => 0x017d,
			0x91 => 0x2018,
			0x92 => 0x2019,
			0x93 => 0x201c,
			0x94 => 0x201d,
			0x95 => 0x2022,
			0x96 => 0x2013,
			0x97 => 0x2014,
			0x98 => 0x02dc,
			0x99 => 0x2122,
			0x9a => 0x0161,
			0x9b => 0x203a,
			0x9c => 0x0153,
			0x9e => 0x017e,
			0x9f => 0x0178,
		];
		$code     = $controls[ (int) $code ] ?? (int) $code;

		if ( $code < 0x80 ) {
			return chr( $code );
		}

		if ( $code < 0x800 ) {
			return chr( 0xc0 | ( $code >> 6 ) ) . chr( 0x80 | ( $code & 0x3f ) );
		}

		if ( $code < 0x10000 ) {
			return chr( 0xe0 | ( $code >> 12 ) ) . chr( 0x80 | ( ( $code >> 6 ) & 0x3f ) ) . chr( 0x80 | ( $code & 0x3f ) );
		}

		return chr( 0xf0 | ( $code >> 18 ) ) . chr( 0x80 | ( ( $code >> 12 ) & 0x3f ) ) . chr( 0x80 | ( ( $code >> 6 ) & 0x3f ) ) . chr( 0x80 | ( $code & 0x3f ) );
	}

	/**
	 * Resolve an action against the current document before decoding URL path octets.
	 *
	 * @param string $action Form action.
	 *
	 * @return string
	 */
	private function resolve_form_action( string $action ): string {
		// Backslashes are path separators in browser HTTP URLs, but not in their queries.
		$action = preg_replace_callback(
			'/^[^?#]*/',
			static function ( array $matches ): string {
				return str_replace( '\\', '/', $matches[0] );
			},
			$action
		);
		$parts  = (array) wp_parse_url( $action );
		$base   = (array) wp_parse_url( $this->get_request_uri() );
		$origin = isset( $parts['host'] ) || isset( $parts['scheme'] );
		$path   = $parts['path'] ?? '';

		if ( $origin ) {
			$path = '' === $path ? '/' : $path;
		} elseif ( '' === $path ) {
			$path = $base['path'] ?? '/';
		} elseif ( '/' !== $path[0] ) {
			$base_path = $base['path'] ?? '/';
			$path      = substr( $base_path, 0, (int) strrpos( $base_path, '/' ) + 1 ) . $path;
		}

		$query = $this->get_action_query( $parts, $base, $origin );

		return $this->normalize_action_path( $path ) . ( '' !== $query ? '?' . $query : '' );
	}

	/**
	 * A pathless relative action inherits the document query unless it supplies one.
	 *
	 * @param array $parts  Action URL parts.
	 * @param array $base   Document URL parts.
	 * @param bool  $origin Whether the action specifies an origin.
	 *
	 * @return string
	 */
	private function get_action_query( array $parts, array $base, bool $origin ): string {
		return $parts['query'] ?? ( ! $origin && ! isset( $parts['path'] ) ? ( $base['query'] ?? '' ) : '' );
	}

	/**
	 * Remove browser dot segments while retaining empty segments and encoded separators.
	 *
	 * @param string $path Action path.
	 *
	 * @return string
	 */
	private function normalize_action_path( string $path ): string {
		$segments = [];

		foreach ( explode( '/', ltrim( $path, '/' ) ) as $segment ) {
			$dot_segment = str_ireplace( '%2e', '.', $segment );

			if ( '..' === $dot_segment ) {
				array_pop( $segments );
			} elseif ( '.' !== $dot_segment ) {
				$segments[] = $segment;
			}
		}

		return '/' . implode( '/', $segments );
	}

	/**
	 * Distinguish WordPress query routes sharing the same URL path.
	 *
	 * @param string $url Form target or request URL.
	 *
	 * @return string
	 */
	private function get_target_key( string $url ): string {
		$path = $this->get_path( $url );

		if ( '' === $path && 0 === strpos( $url, '?' ) ) {
			$path = $this->get_path( $this->get_request_uri() );
		}

		$query = wp_parse_url( $url, PHP_URL_QUERY );

		if ( ! is_string( $query ) || '' === $query ) {
			return $path;
		}

		parse_str( $query, $query_vars );

		if ( ! array_filter( array_intersect_key( $query_vars, array_flip( self::QUERY_SELECTORS ) ) ) ) {
			return $path;
		}

		$home_path  = $this->get_path( home_url( '/' ) );
		$index_path = ( '/' === $home_path ? '' : $home_path ) . '/index.php';

		if ( $path !== $home_path && $path !== $index_path ) {
			return $path;
		}

		$post_id = $this->get_query_post_id( $query_vars );

		return $post_id ? 'post:' . $post_id . ':' . $path : $path;
	}

	/**
	 * Get the post selected by WordPress query variables.
	 *
	 * @param array $query_vars Parsed query variables.
	 *
	 * @return int
	 */
	private function get_query_post_id( array $query_vars ): int {
		// Form fields can share a selector name but contain nested data, e.g. MetaSlider's attachment field.
		$selectors = array_filter( array_intersect_key( $query_vars, array_flip( self::QUERY_SELECTORS ) ), 'is_scalar' );

		if ( ! array_filter( $selectors ) ) {
			return 0;
		}

		$post_type = $query_vars['post_type'] ?? null;

		if ( is_string( $post_type ) || is_array( $post_type ) ) {
			$selectors['post_type'] = is_array( $post_type ) ? array_filter( $post_type, 'is_string' ) : $post_type;
		}

		// Use the installed core's selector normalization, aliases and precedence.
		$query = new WP_Query(
			$selectors + [
				'posts_per_page' => 1,
				'no_found_rows'  => true,
			]
		);

		// Retain page-qualified action keys even when a numeric target does not exist yet.
		return $query->get_queried_object_id() ?: (int) ( $query->query_vars['page_id'] ?: $query->query_vars['p'] );
	}

	/**
	 * Get widget id value.
	 *
	 * @param string $form Form.
	 *
	 * @return string
	 */
	private function get_widget_id_value( string $form ): string {
		$widget_id_value = '';

		if ( preg_match( '#<input\s[\S\s]*?name="hcaptcha-widget-id"\s[\S\s]*?value="(.*?)"[\S\s]*?>#', $form, $m ) ) {
			$widget_id_value = $m[1];
		}

		return $widget_id_value;
	}

	/**
	 * Get equivalent registration keys for the current WordPress page.
	 *
	 * @return array
	 */
	private function get_canonical_request_keys(): array {
		// The native login script does not route page selectors through WordPress's main query.
		if ( 'wp-login.php' === basename( Request::filter_input( INPUT_SERVER, 'SCRIPT_NAME' ) ) ) {
			return [];
		}

		$query_vars = $this->get_request_query_vars();
		$home_path  = $this->get_path( home_url( '/' ) );
		$index_path = ( '/' === $home_path ? '' : $home_path ) . '/index.php';
		$path       = $this->get_path( $this->get_request_uri() );
		$front      = $this->is_static_front_request( $query_vars, $path, [ $home_path, $index_path ] );
		$post_id    = $this->get_request_post_id( $query_vars, $front );

		if ( ! $post_id ) {
			return [];
		}

		$permalink = get_permalink( $post_id );

		if ( ! is_string( $permalink ) ) {
			return [];
		}

		// Existing registrations can use either plain permalink entry point.
		$keys = [
			$this->get_target_key( $permalink ),
			'post:' . $post_id . ':' . $home_path,
			'post:' . $post_id . ':' . $index_path,
			$this->get_path( $permalink ),
		];

		return array_unique( $front ? array_merge( $keys, [ $home_path, $index_path ] ) : $keys );
	}

	/**
	 * Collect native selectors using WordPress's POST-before-GET precedence.
	 *
	 * @return array
	 */
	private function get_request_query_vars(): array {
		$query_vars = [];

		foreach ( array_merge( self::QUERY_SELECTORS, [ 'post_type' ] ) as $key ) {
			// Nonce is verified later, in API::verify().
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			$query_vars[ $key ] = $_POST[ $key ] ?? $_GET[ $key ] ?? '';
		}

		return $query_vars;
	}

	/**
	 * Resolve the selected post while retaining a static front page's script alias.
	 *
	 * @param array $query_vars Native selectors.
	 * @param bool  $front Static front-page request.
	 * @return int
	 */
	private function get_request_post_id( array $query_vars, bool $front ): int {
		$post_id = $front ? (int) get_option( 'page_on_front' ) : $this->get_query_post_id( $query_vars );

		return $post_id ?: url_to_postid( Request::current_url() );
	}

	/**
	 * Whether a selector-free entry script addresses the configured static front page.
	 *
	 * @param array  $query_vars Native selectors.
	 * @param string $path Request path.
	 * @param array  $paths Site and index paths.
	 * @return bool
	 */
	private function is_static_front_request( array $query_vars, string $path, array $paths ): bool {
		return 'page' === get_option( 'show_on_front' ) && in_array( $path, $paths, true ) && ! array_filter( $query_vars );
	}

	/**
	 * Get REQUEST_URI without a trailing slash.
	 *
	 * @return string
	 */
	private function get_request_uri(): string {
		return isset( $_SERVER['REQUEST_URI'] ) ?
			(string) filter_var( wp_unslash( $_SERVER['REQUEST_URI'] ), FILTER_SANITIZE_URL ) :
			'';
	}

	/**
	 * Identify the page that rendered a registration, including plain permalink pages.
	 *
	 * @return string
	 */
	private function get_registration_source(): string {
		$post_id = (int) get_the_ID();
		$post_id = $post_id ?: get_queried_object_id();
		$post_id = $post_id ?: url_to_postid( Request::current_url() );

		return $post_id ? 'post:' . $post_id : $this->get_path( $this->get_request_uri() );
	}

	/**
	 * Accept only the publishing post's permalink or its own plain permalink aliases.
	 *
	 * @param string $source Registration source, independent of shortcode attributes.
	 * @param string $action Canonical target key.
	 */
	private function owns_action( string $source, string $action ): bool {
		if ( preg_match( '#(?:^|/)(?:wp-[^/]+\.php|xmlrpc\.php|wp-admin|wp-json)(?:/|$)#i', $action ) ) {
			return false;
		}

		if ( '' === $source ) {
			// Pre-upgrade registrations have no owner. Never apply them to the shared front controller.
			return '/' !== $action && '/index.php' !== $action;
		}

		if ( 0 !== strpos( $source, 'post:' ) ) {
			// A non-post renderer cannot transfer protection to a different request path.
			return $this->get_target_key( $source ) === $action && '/' !== $action && '/index.php' !== $action;
		}

		$post_id   = (int) substr( $source, 5 );
		$permalink = get_permalink( $post_id );

		if ( ! $permalink ) {
			return false;
		}

		if ( 0 === strpos( $action, 'post:' ) ) {
			return 0 === strpos( $action, 'post:' . $post_id . ':' );
		}

		if ( $action === $this->get_path( home_url( '/' ) ) ) {
			return 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post_id;
		}

		return $action === $this->get_target_key( $permalink );
	}

	/**
	 * Retire the rendered registration when its source is edited, trashed or deleted.
	 *
	 * @param string $source Post registration source.
	 */
	private function content_hash( string $source ): string {
		$post = get_post( (int) substr( $source, 5 ) );

		return $post ? hash( 'sha256', $post->post_status . '|' . $post->post_content ) : '';
	}

	/**
	 * Get a path without a trailing slash.
	 * Return '/' for home page.
	 *
	 * @param string $url URL.
	 *
	 * @return string
	 */
	private function get_path( string $url ): string {
		if ( 0 === strpos( $url, '//' ) ) {
			$url = '/' . ltrim( $url, '/' );
		}

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );

		if ( '' !== $path && '/' === $path[0] ) {
			$path = $this->normalize_action_path( $path );
		}

		$path = rawurldecode( $path );
		$path = preg_replace( '#/+#', '/', $path );
		$home = untrailingslashit( rawurldecode( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) );

		// Core strips the site's directory prefix case-insensitively; content paths retain their case.
		if ( '' !== $home && 0 === strncasecmp( $path, $home, strlen( $home ) ) &&
			( strlen( $path ) === strlen( $home ) || '/' === $path[ strlen( $home ) ] ) ) {
			$path = $home . substr( $path, strlen( $home ) );
		}

		// A decoded separator can expose another dot segment.
		if ( '' !== $path && '/' === $path[0] ) {
			$path = $this->normalize_action_path( $path );
		}

		return '/' === $path ? $path : untrailingslashit( $path );
	}

	/**
	 * Get names of visible inputs on the form.
	 *
	 * @param string $form Form.
	 *
	 * @return array
	 */
	private function get_visible_input_names( string $form ): array {
		$names = [];

		if ( ! preg_match_all( '#<input[\S\s]+?>#', $form, $matches ) ) {
			return $names;
		}

		foreach ( $matches[0] as $input ) {
			if ( ! $this->is_stable_input( $input ) ) {
				continue;
			}

			$name = $this->get_input_name( $input );

			if ( $name && 0 !== strpos( $name, 'hcap_' ) ) {
				$names[] = $name;
			}
		}

		return $names;
	}

	/**
	 * Get names of all form fields, except the ones added by hCaptcha and WordPress.
	 *
	 * @param string $form       Form.
	 * @param string $nonce_name Name of the hCaptcha nonce field.
	 *
	 * @return array
	 */
	private function get_field_names( string $form, string $nonce_name ): array {
		$names = [];

		// Start after the form tag, which has its own name. Do not parse other tags, as a missed field weakens protection.
		$found = preg_match_all(
			'#(?<![\w-])name\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))#i',
			$form,
			$matches,
			PREG_SET_ORDER,
			(int) strpos( $form, '>' )
		);

		foreach ( $found ? $matches : [] as $match ) {
			$name = html_entity_decode( end( $match ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

			// Let PHP normalize the root key, as it does in a submission.
			parse_str( rawurlencode( $name ) . '=1', $parsed );

			$name = (string) array_key_first( $parsed );

			if ( ! in_array( $name, [ '', '_wpnonce', $nonce_name ], true ) && ! $this->is_service_field( $name ) ) {
				$names[] = $name;
			}
		}

		return array_values( array_unique( $names ) );
	}

	/**
	 * Check if an input is always included in a regular form submission.
	 *
	 * @param string $input Input.
	 *
	 * @return bool
	 */
	private function is_stable_input( string $input ): bool {
		if ( preg_match( '#\sdisabled(?:\s|=|/?>)#i', $input ) ) {
			return false;
		}

		if ( ! preg_match( '#type\s*?=\s*?["\'](.+?)["\']#i', $input, $matches ) ) {
			return true;
		}

		return ! in_array(
			strtolower( $matches[1] ),
			[ 'hidden', 'checkbox', 'radio', 'submit', 'button', 'reset', 'image', 'file' ],
			true
		);
	}

	/**
	 * Get input name.
	 *
	 * @param string $input Input.
	 *
	 * @return string|null
	 */
	private function get_input_name( string $input ): ?string {
		if ( preg_match( '#name\s*?=\s*?["\'](.+?)["\']#', $input, $matches ) ) {
			return $matches[1];
		}

		return null;
	}

	/**
	 * Persist form registrations and retire corresponding legacy transient entries.
	 *
	 * @param array $forms_data Forms data to register.
	 */
	protected function update_form_registrations( array $forms_data ): void {
		$this->registration_cache        = [];
		$this->legacy_registration_cache = [];
		$transient                       = get_transient( self::TRANSIENT );
		$legacy_forms                    = is_array( $transient ) ? $transient : [];
		$registered_forms                = $legacy_forms;

		foreach ( $forms_data as $form_data ) {
			$data         = wp_parse_args(
				$form_data,
				[
					'action' => '',
					'inputs' => [],
					'args'   => [],
				]
			);
			$data['args'] = wp_parse_args(
				$data['args'],
				[
					'auto' => false,
				]
			);
			if ( $this->update_form_registration( $registered_forms, $data ) ) {
				unset( $legacy_forms[ $data['action'] ] );
			}
		}

		if ( ! is_array( $transient ) || $legacy_forms === $transient ) {
			return;
		}

		if ( $legacy_forms ) {
			set_transient(
				self::TRANSIENT,
				$legacy_forms,
				/** This filter is documented in wp-includes/pluggable.php. */
				apply_filters( 'nonce_life', constant( 'DAY_IN_SECONDS' ) ) // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			);
		} else {
			delete_transient( self::TRANSIENT );
		}
	}

	/**
	 * Update one action in its persistent registration.
	 *
	 * @param array $registered_forms Registered forms.
	 * @param array $data             Form data.
	 *
	 * @return bool Whether a registration was persisted or removed.
	 */
	private function update_form_registration( array &$registered_forms, array $data ): bool {
		$action = $data['action'];

		unset( $data['action'] );

		$option_name  = $this->get_option_name( $action );
		$saved_forms  = get_option( $option_name, false );
		$action_forms = is_array( $saved_forms ) ? $saved_forms : ( $registered_forms[ $action ] ?? [] );

		// Retire query-specific copies from older versions when the same form is rendered again.
		$path_owned = $this->is_path_registration( $data, $action );
		if ( $path_owned ) {
			$action_forms = $this->canonicalize_sources( $action_forms, $action );
		}

		$key = $this->registration_key( $action_forms, $data );

		if ( $data['args']['auto'] ) {
			if ( false !== $key ) {
				$action_forms[ $key ] = $data;
			} elseif ( $path_owned && 64 <= count( $action_forms ) ) {
				return false;
			} else {
				$action_forms[] = $data;
			}

			$registered_forms[ $action ] = array_values( $action_forms );
			if ( $saved_forms !== $registered_forms[ $action ] ) {
				update_option( $option_name, $registered_forms[ $action ], false );
			}

			return true;
		}

		return $this->remove_form_registration( $registered_forms, $data, $action, $action_forms, $key );
	}

	/**
	 * Locate an existing form belonging to this source.
	 *
	 * @param array $forms Registrations for one action.
	 * @param array $data  Current registration.
	 *
	 * @return int|false
	 */
	private function registration_key( array $forms, array $data ) {
		$inputs    = (array) $data['inputs'];
		$widget_id = (string) ( $data['widget_id'] ?? '' );

		foreach ( $forms as $index => $form ) {
			if (
				( ! isset( $form['source'] ) || ( $data['source'] ?? null ) === $form['source'] ) &&
				$this->is_same_registered_form_identity( (array) $form, $inputs, $widget_id )
			) {
				return $index;
			}
		}

		return false;
	}

	/**
	 * Identify self-posting forms without a post owner.
	 *
	 * @param array  $data   Registration data.
	 * @param string $action Form action.
	 *
	 * @return bool
	 */
	private function is_path_registration( array $data, string $action ): bool {
		return empty( $data['trusted'] ) && 0 === strpos( $action, '/' ) && ( $data['source'] ?? '' ) === $action;
	}

	/**
	 * Collapse duplicate path owners without changing registrations owned by posts or trusted integrations.
	 *
	 * @param array  $forms  Existing registrations.
	 * @param string $action Canonical target path.
	 *
	 * @return array
	 */
	private function canonicalize_sources( array $forms, string $action ): array {
		$result = [];
		foreach ( $forms as $form ) {
			$owner = $form['source'] ?? '';
			if ( ! empty( $form['trusted'] ) || 0 !== strpos( $owner, '/' ) || $this->get_path( $owner ) !== $action ) {
				$result[] = $form;
				continue;
			}

			$form['source']                = $action;
			$identity                      = ! empty( $form['widget_id'] ) ? $form['widget_id'] : wp_json_encode( $form['inputs'] ?? [] );
			$result[ 'form:' . $identity ] = $form;
		}

		return array_values( $result );
	}

	/**
	 * Remove a registration only from the page that created it.
	 *
	 * @param array     $registered_forms Registered forms.
	 * @param array     $data             Rendered form data.
	 * @param string    $action           Form action.
	 * @param array     $action_forms     Forms registered for the action.
	 * @param int|false $key              Form key.
	 *
	 * @return bool Whether a registration was removed.
	 */
	private function remove_form_registration(
		array &$registered_forms,
		array $data,
		string $action,
		array $action_forms,
		$key
	): bool {
		if ( false === $key || ( $action_forms[ $key ]['source'] ?? null ) !== ( $data['source'] ?? null ) ) {
			return false;
		}

		$this->remove_registered_form( $registered_forms, $action, $action_forms, $key );

		$option_name = $this->get_option_name( $action );

		if ( $registered_forms[ $action ] ?? [] ) {
			update_option( $option_name, $registered_forms[ $action ], false );
		} else {
			delete_option( $option_name );
		}

		return true;
	}

	/**
	 * Whether form data has the same registration identity.
	 *
	 * @param array  $registered_form Registered form.
	 * @param array  $inputs Input names.
	 * @param string $widget_id Widget ID.
	 *
	 * @return bool
	 */
	private function is_same_registered_form_identity( array $registered_form, array $inputs, string $widget_id ): bool {
		if ( $widget_id ) {
			return (string) ( $registered_form['widget_id'] ?? '' ) === $widget_id;
		}

		return ( $registered_form['inputs'] ?? [] ) === $inputs;
	}

	/**
	 * Whether a request matches the registered form structure.
	 *
	 * @param array  $registered_form Registered form.
	 * @param array  $post Submitted form data.
	 * @param string $widget_id Submitted widget ID.
	 *
	 * @return bool
	 */
	private function is_same_registered_form( array $registered_form, array $post, string $widget_id ): bool {
		$inputs               = (array) ( $registered_form['inputs'] ?? [] );
		$registered_widget_id = (string) ( $registered_form['widget_id'] ?? '' );

		if ( ! $widget_id || $registered_widget_id !== $widget_id ) {
			return false;
		}

		foreach ( $inputs as $input ) {
			if ( ! $this->has_input( $input, $post ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Check a registered HTML input name against PHP's parsed submission.
	 *
	 * @param string $name Input name.
	 * @param array  $post Submitted form data.
	 *
	 * @return bool
	 */
	private function has_input( string $name, array $post ): bool {
		// Let PHP normalize the root key without interpreting name characters as query separators.
		parse_str( rawurlencode( $name ) . '=1', $parsed );

		if ( ! $parsed ) {
			return false;
		}

		preg_match_all( '/\[([^]]*)]/', $name, $matches );
		$keys = array_merge( [ array_key_first( $parsed ) ], $matches[1] );

		return $this->has_input_path( $post, $keys );
	}

	/**
	 * Resolve named array keys, treating empty brackets as any submitted array element.
	 *
	 * @param mixed $value Submitted value.
	 * @param array $keys  Remaining input name keys.
	 *
	 * @return bool
	 */
	private function has_input_path( $value, array $keys ): bool {
		if ( ! $keys ) {
			return true;
		}

		if ( ! is_array( $value ) ) {
			return false;
		}

		$key = array_shift( $keys );

		if ( '' !== $key ) {
			return array_key_exists( $key, $value ) && $this->has_input_path( $value[ $key ], $keys );
		}

		foreach ( $value as $item ) {
			if ( $this->has_input_path( $item, $keys ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Remove a form from a registered action.
	 *
	 * @param array  $registered_forms Registered forms.
	 * @param string $action           Form action.
	 * @param array  $action_forms     Forms registered for the action.
	 * @param int    $key              Form key.
	 *
	 * @return void
	 */
	private function remove_registered_form(
		array &$registered_forms,
		string $action,
		array $action_forms,
		int $key
	): void {
		unset( $action_forms[ $key ] );

		if ( $action_forms ) {
			$registered_forms[ $action ] = array_values( $action_forms );

			return;
		}

		unset( $registered_forms[ $action ] );
	}

	/**
	 * Get the non-autoloaded option name for a form action path.
	 *
	 * @param string $action Form action path.
	 *
	 * @return string
	 */
	private function get_option_name( string $action ): string {
		return self::OPTION_PREFIX . hash( 'sha256', $action );
	}

	/**
	 * Get registered form.
	 *
	 * @param string $path URL path.
	 *
	 * @return array|null
	 */
	protected function get_registered_form( string $path ): ?array {
		$action_forms = $this->get_stored_action_forms( $path );

		if ( ! $action_forms ) {
			return null;
		}

		$action_forms = $this->get_applicable_action_forms( $action_forms, $path );

		if ( ! $action_forms ) {
			return null;
		}

		// Nonce is verified later, in \HCaptcha\Helpers\API::verify().
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$post      = $_POST;
		$widget_id = Request::filter_input( INPUT_POST, HCaptcha::HCAPTCHA_WIDGET_ID );
		$widget_id = is_string( $widget_id ) ? $widget_id : '';

		foreach ( $action_forms as $registered_form ) {
			if ( $this->is_same_registered_form( (array) $registered_form, $post, $widget_id ) ) {
				return $registered_form;
			}
		}

		/**
		 * Filters an unmatched request for an action that has auto-verified forms.
		 *
		 * A dedicated integration may return null to defer verification when it
		 * owns the submitted signed widget ID and verifies the request itself.
		 *
		 * @param array|null $registered_form Empty array by default.
		 * @param string     $path            Request path.
		 * @param string     $widget_id       Submitted widget ID.
		 */
		$registered_form = apply_filters( 'hcap_auto_verify_unmatched_form', [], $path, $widget_id );

		return is_array( $registered_form ) ? $registered_form : null;
	}

	/**
	 * Read raw registrations once per site and path, without shared negative-cache entries.
	 *
	 * Ownership and submission matching are deliberately evaluated after this cache.
	 *
	 * @param string $path URL path.
	 * @return array
	 */
	private function get_stored_action_forms( string $path ): array {
		global $wpdb;

		$site = get_current_blog_id();
		if ( isset( $this->registration_cache[ $site ][ $path ] ) ) {
			return $this->registration_cache[ $site ][ $path ];
		}

		// An attacker can choose infinitely many missing paths. Do not retain each in core's shared notoptions cache.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Request-local caching avoids persistent negative entries on visitor-controlled keys.
		$saved_forms  = maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s LIMIT 1", $this->get_option_name( $path ) ) ) );
		$action_forms = is_array( $saved_forms ) ? $saved_forms : [];

		if ( ! $action_forms ) {
			if ( ! isset( $this->legacy_registration_cache[ $site ] ) ) {
				$this->legacy_registration_cache[ $site ] = (array) get_transient( self::TRANSIENT );
			}
			$action_forms = (array) ( $this->legacy_registration_cache[ $site ][ $path ] ?? [] );
		}

		$this->registration_cache[ $site ][ $path ] = $action_forms;

		return $action_forms;
	}

	/**
	 * Only enforce registrations whose integration handles this request.
	 *
	 * @param array  $action_forms Forms registered for the action.
	 * @param string $path         Canonical target key.
	 *
	 * @return array
	 */
	private function get_applicable_action_forms( array $action_forms, string $path ): array {
		$brevo = 'subscribe_form_submit' === Request::filter_input( INPUT_POST, 'sib_form_action' );

		return array_values(
			array_filter(
				$action_forms,
				function ( $form ) use ( $brevo, $path ): bool {
					$id     = $form['args']['id'] ?? [];
					$source = (array) ( $id['source'] ?? [] );

					// The saved identity also scopes legacy path-only registrations on wp-login.php.
					if (
						'lost_password' === ( $id['form_id'] ?? '' ) &&
						in_array( $source, [ [ 'bbpress/bbpress.php' ], [ 'sfwd-lms/sfwd_lms.php' ] ], true )
					) {
						// LearnDash verifies its recovery itself. Older versions registered it and locked wp-login.php.
						return [ 'bbpress/bbpress.php' ] === $source && $this->is_bbpress_recovery_request();
					}

					if ( in_array( 'mailin/sendinblue.php', $source, true ) ) {
						return $brevo;
					}

					if ( isset( $form['fields'] ) && ! $this->is_form_request( $form ) ) {
						return false;
					}

					if ( ! empty( $form['trusted'] ) ) {
						return true;
					}

					return $this->is_owned_registration( $form, $path );
				}
			)
		);
	}

	/**
	 * Retain an unchanged owner's registration before its CPT becomes available.
	 *
	 * @param array  $form Saved form.
	 * @param string $path Current target.
	 * @return bool
	 */
	private function is_owned_registration( array $form, string $path ): bool {
		$owner = $form['source'] ?? '';
		if ( isset( $form['content_hash'] ) && $form['content_hash'] !== $this->content_hash( $owner ) ) {
			return false;
		}

		// Legacy entries lack a source and cannot claim WordPress authentication paths.
		return $this->has_pending_post_type( $form, $owner ) || $this->owns_action( $owner, $path );
	}

	/**
	 * Whether an unchanged owner awaits its plugin's ordinary init registration.
	 *
	 * @param array  $form Saved form.
	 * @param string $owner Selected source.
	 * @return bool
	 */
	private function has_pending_post_type( array $form, string $owner ): bool {
		$post = 0 === strpos( $owner, 'post:' ) ? get_post( (int) substr( $owner, 5 ) ) : null;

		return isset( $form['content_hash'] ) && $post && ! post_type_exists( $post->post_type );
	}

	/**
	 * Whether a request to the site address can come from the registered form.
	 *
	 * Any field of the form is enough, so a request cannot avoid verification by omitting the widget or other fields.
	 * A form without named fields cannot be recognized and claims all requests.
	 *
	 * @param array $form Registered form.
	 *
	 * @return bool
	 */
	private function is_form_request( array $form ): bool {
		if ( ! $form['fields'] || Request::filter_input( INPUT_POST, HCaptcha::HCAPTCHA_WIDGET_ID ) === $form['widget_id'] ) {
			return true;
		}

		// Nonce is verified later, in \HCaptcha\Helpers\API::verify().
		// phpcs:ignore WordPress.Security.NonceVerification
		return (bool) array_intersect_key( $_GET + $_POST + $_FILES, array_flip( $form['fields'] ) );
	}

	/**
	 * Match WordPress recovery routing, including its POST-before-GET precedence.
	 */
	private function is_bbpress_recovery_request(): bool {
		// The matching form's nonce is verified in verify_submission().
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$action = Request::filter_input( isset( $_POST['action'] ) ? INPUT_POST : INPUT_GET, 'action' );

		return in_array( $action, [ 'lostpassword', 'retrievepassword' ], true ) &&
			hcaptcha()->settings()->is( 'bbp_status', 'lost_pass' ) &&
			hcaptcha()->is_plugin_active( 'bbpress/bbpress.php' );
	}

	/**
	 * Process content and register the form for auto verification.
	 *
	 * @param string|mixed $content Content.
	 *
	 * @return string
	 */
	private function process_content( $content ): string {
		$content = (string) $content;

		if ( ! Request::is_frontend() ) {
			return $content;
		}

		$forms = $this->get_content_forms( $content );

		if ( $forms ) {
			$this->register_forms( $forms );
		}

		return $content;
	}

	/**
	 * Find complete form elements without treating raw text or comments as markup.
	 *
	 * @param string $content Rendered content.
	 *
	 * @return array
	 */
	private function get_content_forms( string $content ): array {
		$tag = '(?:[^>"\']|"[^"]*"|\'[^\']*\')*>';
		preg_match_all(
			'#<!--[\S\s]*?-->|<(script|style|textarea|title)(?=[\x09\x0a\x0c\x0d\x20/>])' . $tag . '[\S\s]*?</\1[\x09\x0a\x0c\x0d\x20]*>|</?form(?=[\x09\x0a\x0c\x0d\x20/>])' . $tag . '#i',
			$content,
			$matches,
			PREG_OFFSET_CAPTURE
		);
		$forms = [];
		$start = null;

		foreach ( $matches[0] as [ $markup, $offset ] ) {
			if ( null === $start && 0 === stripos( $markup, '<form' ) ) {
				$start = $offset;
			} elseif ( null !== $start && 0 === stripos( $markup, '</form' ) ) {
				$form = substr( $content, $start, $offset + strlen( $markup ) - $start );

				if ( preg_match( '#class="[^"]*\bh-captcha\b[^"]*"#', $form ) ) {
					$forms[] = $form;
				}

				$start = null;
			}
		}

		return $forms;
	}
}
