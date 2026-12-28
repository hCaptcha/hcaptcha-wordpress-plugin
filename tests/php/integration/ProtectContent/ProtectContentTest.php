<?php
/**
 * ProtectContentTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\ProtectContent;

use HCaptcha\PasswordProtected\Protect;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\ProtectContent\ProtectContent;
use HCaptcha\Settings\Advanced;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use Mockery;
use ReflectionException;
use tad\FunctionMocker\FunctionMocker;
use WP_Query;
use WP_REST_Request;
use WP_REST_Response;
use WP_Scripts;
use WP_Styles;

/**
 * Test ProtectContent class.
 *
 * @group protect-content
 */
class ProtectContentTest extends HCaptchaWPTestCase {

	/**
	 * Clearance cookie name.
	 */
	private const COOKIE_NAME = 'hcaptcha_content_protection';

	/**
	 * Browser session cookie name.
	 */
	private const SESSION_COOKIE_NAME = 'hcaptcha_content_protection_session';

	/**
	 * Feed queries must exclude posts that require content protection.
	 */
	public function test_feed_excludes_protected_posts(): void {
		$protected_id = $this->factory()->post->create(
			[
				'post_status'  => 'publish',
				'post_content' => 'Protected feed marker.',
			]
		);
		$public_id    = $this->factory()->post->create( [ 'post_status' => 'publish' ] );

		$this->configure_protected_urls( get_permalink( $protected_id ) );
		$_SERVER['REQUEST_URI'] = '/feed/';
		$subject                = new ProtectContent();
		$subject->init();

		$feed = new WP_Query( [ 'feed' => 'rss2' ] );
		$ids  = wp_list_pluck( $feed->posts, 'ID' );

		self::assertContains( $public_id, $ids );
		self::assertNotContains( $protected_id, $ids );

		$session_id                           = 'v1.' . str_repeat( 'a', 64 );
		$_COOKIE[ self::SESSION_COOKIE_NAME ] = $session_id;
		$_COOKIE[ self::COOKIE_NAME ]         = $this->create_clearance_cookie(
			str_repeat( 'b', 64 ),
			$session_id,
			get_permalink( $protected_id ),
			time() + 300
		);

		$cleared_feed = new WP_Query( [ 'feed' => 'rss2' ] );
		self::assertContains( $protected_id, wp_list_pluck( $cleared_feed->posts, 'ID' ) );
	}

	/**
	 * Unexpected the_posts values from other filters pass through.
	 */
	public function test_the_posts_filter_accepts_unexpected_arguments(): void {
		$post_id = $this->factory()->post->create( [ 'post_status' => 'publish' ] );

		$this->configure_protected_urls( get_permalink( $post_id ) );
		$_SERVER['REQUEST_URI'] = '/feed/';
		$subject                = new ProtectContent();
		$subject->init();

		$posts = [ get_post( $post_id ) ];

		self::assertSame( $posts, $subject->protect_listed_posts( $posts ) );
		self::assertNull( $subject->protect_listed_posts( null, new WP_Query() ) );

		$feed = new WP_Query();
		$feed->parse_query( [ 'feed' => 'rss2' ] );

		self::assertSame( [ 'not a post' ], $subject->protect_listed_posts( [ 'not a post', get_post( $post_id ) ], $feed ) );
	}

	/**
	 * Search results, archives, and post blocks exclude posts that require content protection.
	 */
	public function test_listings_exclude_protected_posts(): void {
		$protected_id = $this->factory()->post->create(
			[
				'post_status'  => 'publish',
				'post_content' => 'Protected listing marker.',
			]
		);
		$public_id    = $this->factory()->post->create(
			[
				'post_status'  => 'publish',
				'post_content' => 'Public listing marker.',
			]
		);

		$this->configure_protected_urls( get_permalink( $protected_id ) );
		$_SERVER['REQUEST_URI'] = '/?s=marker';
		$subject                = new ProtectContent();
		$subject->init();

		$search = new WP_Query( [ 's' => 'listing marker' ] );
		$ids    = wp_list_pluck( $search->posts, 'ID' );

		self::assertContains( $public_id, $ids );
		self::assertNotContains( $protected_id, $ids );

		// WordPress does not filter this list by default. The FAQ in readme.txt advises this argument.
		self::assertSame( [ $public_id ], wp_list_pluck( get_posts( [ 'suppress_filters' => false ] ), 'ID' ) );

		// A post block that selects the protected post on another page.
		$block = new WP_Query( [ 'p' => $protected_id ] );

		self::assertSame( [], $block->posts );

		// The singular main query is left to the challenge page.
		$main                    = new WP_Query( [ 'p' => $protected_id ] );
		$GLOBALS['wp_the_query'] = $main; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		try {
			self::assertTrue( $main->is_main_query() );
			self::assertSame( [ $protected_id ], wp_list_pluck( $main->query( [ 'p' => $protected_id ] ), 'ID' ) );

			add_filter( 'wp_doing_ajax', '__return_true' );
			self::assertSame( [], $main->query( [ 'p' => $protected_id ] ) );
			remove_filter( 'wp_doing_ajax', '__return_true' );
		} finally {
			$GLOBALS['wp_the_query'] = $GLOBALS['wp_query']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		$session_id                           = 'v1.' . str_repeat( 'a', 64 );
		$_COOKIE[ self::SESSION_COOKIE_NAME ] = $session_id;
		$_COOKIE[ self::COOKIE_NAME ]         = $this->create_clearance_cookie(
			str_repeat( 'b', 64 ),
			$session_id,
			get_permalink( $protected_id ),
			time() + 300
		);

		$cleared = new WP_Query( [ 's' => 'listing marker' ] );

		self::assertContains( $protected_id, wp_list_pluck( $cleared->posts, 'ID' ) );
	}

	/**
	 * Comment lists, REST collections, and comment feeds exclude comments on protected posts.
	 */
	public function test_comments_exclude_protected_posts(): void {
		$protected_id      = $this->factory()->post->create( [ 'post_status' => 'publish' ] );
		$public_id         = $this->factory()->post->create( [ 'post_status' => 'publish' ] );
		$protected_comment = $this->factory()->comment->create( [ 'comment_post_ID' => $protected_id ] );
		$public_comment    = $this->factory()->comment->create( [ 'comment_post_ID' => $public_id ] );

		$this->configure_protected_urls( get_permalink( $protected_id ) );
		$_SERVER['REQUEST_URI'] = '/comments/feed/';
		$subject                = new ProtectContent();
		$subject->init();

		$ids = wp_list_pluck( get_comments(), 'comment_ID' );

		self::assertContains( (string) $public_comment, $ids );
		self::assertNotContains( (string) $protected_comment, $ids );

		$rest = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/comments' ) );
		$ids  = wp_list_pluck( $rest->get_data(), 'id' );

		self::assertContains( $public_comment, $ids );
		self::assertNotContains( $protected_comment, $ids );

		$feed = new WP_Query( [ 'feed' => 'comments-rss2' ] );
		$ids  = wp_list_pluck( $feed->comments, 'comment_ID' );

		self::assertTrue( $feed->is_comment_feed() );
		self::assertContains( (string) $public_comment, $ids );
		self::assertNotContains( (string) $protected_comment, $ids );
		self::assertSame( count( $feed->comments ), $feed->comment_count );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		self::assertContains( (string) $protected_comment, wp_list_pluck( get_comments(), 'comment_ID' ) );
	}

	/**
	 * XML-only requests load the guard before WordPress prepares comments and posts.
	 */
	public function test_xmlrpc_comment_visibility(): void {
		$author = $this->factory()->user->create( [ 'role' => 'author' ] );
		$post   = $this->factory()->post->create_and_get(
			[
				'post_author' => $author,
				'post_status' => 'publish',
			]
		);
		$reply  = $this->factory()->comment->create_and_get( [ 'comment_post_ID' => $post->ID ] );
		$data   = [ 'content' => 'Private content' ];
		$_GET   = [];
		$_POST  = [];
		FunctionMocker::replace( 'HCaptcha\Helpers\Request::is_xml_rpc', true );
		$this->configure_protected_urls( get_permalink( $post ) );
		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'subscriber' ] ) );

		self::assertSame( [], get_comments( [ 'post_id' => $post->ID ] ) );
		self::assertSame( [], apply_filters( 'xmlrpc_prepare_comment', $data, $reply ) );
		self::assertSame( [], apply_filters( 'xmlrpc_prepare_post', $data, $post ) );
		self::assertSame( [], apply_filters( 'xmlrpc_prepare_page', $data, (array) $post ) );

		wp_set_current_user( $author );
		self::assertCount( 1, get_comments( [ 'post_id' => $post->ID ] ) );
		self::assertSame( $data, apply_filters( 'xmlrpc_prepare_comment', $data, $reply ) );
		self::assertSame( $data, apply_filters( 'xmlrpc_prepare_post', $data, $post ) );
	}

	/**
	 * Comment counts and pagination must use the same clearance as the returned items.
	 */
	public function test_rest_comment_totals_follow_visibility(): void {
		$hidden = $this->factory()->post->create( [ 'post_status' => 'publish' ] );
		$public = $this->factory()->post->create( [ 'post_status' => 'publish' ] );

		foreach ( [ $public, $hidden ] as $post_id ) {
			$this->factory()->comment->create(
				[
					'comment_post_ID' => $post_id,
					'comment_content' => 'Visibility marker ' . $post_id,
				]
			);
		}

		$this->configure_protected_urls( get_permalink( $hidden ) );
		$subject = new ProtectContent();
		$subject->init();
		$subject->init_rest_hooks();

		foreach ( [ 'GET', 'HEAD' ] as $method ) {
			$request = new WP_REST_Request( $method, '/wp/v2/comments' );
			$request->set_query_params( [ 'search' => 'Visibility marker ' . $hidden ] );

			foreach ( [ false, true ] as $indexed ) {
				if ( $indexed ) {
					$subject->build_index();
				}

				$response = rest_do_request( $request );
				self::assertSame( 200, $response->get_status() );
				self::assertSame( 0, (int) $response->get_headers()['X-WP-Total'] );
				self::assertSame( 0, (int) $response->get_headers()['X-WP-TotalPages'] );
			}

			$request->set_query_params(
				[
					'search'   => 'Visibility marker',
					'per_page' => 1,
				]
			);
			$response = rest_do_request( $request );
			self::assertSame( 1, (int) $response->get_headers()['X-WP-Total'] );
			self::assertSame( 1, (int) $response->get_headers()['X-WP-TotalPages'] );
			if ( 'GET' === $method ) {
				self::assertSame( [ $public ], wp_list_pluck( $response->get_data(), 'post' ) );
			}

			$request->set_query_params( [ 'post' => [ $hidden ] ] );
			self::assertSame( 0, (int) rest_do_request( $request )->get_headers()['X-WP-Total'] );
			$request->set_query_params( [ 'post' => [ $hidden, $public ] ] );
			self::assertSame( 1, (int) rest_do_request( $request )->get_headers()['X-WP-Total'] );
		}

		$request->set_query_params( [ 'search' => 'Visibility marker' ] );
		$session_id                           = 'v1.' . str_repeat( 'a', 64 );
		$_COOKIE[ self::SESSION_COOKIE_NAME ] = $session_id;
		$_COOKIE[ self::COOKIE_NAME ]         = $this->create_clearance_cookie(
			str_repeat( 'b', 64 ),
			$session_id,
			get_permalink( $hidden ),
			time() + 300
		);
		self::assertSame( 2, (int) rest_do_request( $request )->get_headers()['X-WP-Total'] );
	}

	/**
	 * Comment filtering serves visitors only and covers single REST comments and oEmbed.
	 */
	public function test_comment_scope_and_single_resources(): void {
		$author_id         = $this->factory()->user->create( [ 'role' => 'author' ] );
		$protected_id      = $this->factory()->post->create(
			[
				'post_status' => 'publish',
				'post_author' => $author_id,
			]
		);
		$public_id         = $this->factory()->post->create( [ 'post_status' => 'publish' ] );
		$protected_comment = (string) $this->factory()->comment->create( [ 'comment_post_ID' => $protected_id ] );
		$public_comment    = (string) $this->factory()->comment->create( [ 'comment_post_ID' => $public_id ] );

		$this->configure_protected_urls( get_permalink( $protected_id ) );
		$_SERVER['REQUEST_URI'] = '/';
		$subject                = new ProtectContent();
		$subject->init();

		self::assertNotContains( $protected_comment, wp_list_pluck( get_comments(), 'comment_ID' ) );

		$previous_server = $GLOBALS['wp_rest_server'] ?? null;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate the native REST registry.
		$GLOBALS['wp_rest_server'] = null;

		try {
			$server           = rest_get_server();
			$comment_response = $server->dispatch( new WP_REST_Request( 'GET', '/wp/v2/comments/' . $protected_comment ) );
			$public_response  = $server->dispatch( new WP_REST_Request( 'GET', '/wp/v2/comments/' . $public_comment ) );
			$protected_embed  = new WP_REST_Request( 'GET', '/oembed/1.0/embed' );
			$public_embed     = new WP_REST_Request( 'GET', '/oembed/1.0/embed' );
			$protected_embed->set_param( 'url', get_permalink( $protected_id ) );
			$public_embed->set_param( 'url', get_permalink( $public_id ) );

			self::assertSame( 403, $comment_response->get_status() );
			self::assertSame( 'hcaptcha_content_protected', $comment_response->get_data()['code'] );
			self::assertSame( 200, $public_response->get_status() );
			self::assertSame( 404, $server->dispatch( $protected_embed )->get_status() );
			self::assertSame( 200, $server->dispatch( $public_embed )->get_status() );
		} finally {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the native REST registry.
			$GLOBALS['wp_rest_server'] = $previous_server;
		}

		// Cron reads comments for notifications and exports.
		add_filter( 'wp_doing_cron', '__return_true' );

		try {
			self::assertContains( $protected_comment, wp_list_pluck( get_comments(), 'comment_ID' ) );
		} finally {
			remove_filter( 'wp_doing_cron', '__return_true' );
		}

		// The post's author reads its comments without clearance.
		wp_set_current_user( $author_id );

		self::assertContains( $protected_comment, wp_list_pluck( get_comments(), 'comment_ID' ) );
		self::assertSame( $protected_id, $subject->protect_oembed( $protected_id ) );
	}

	/**
	 * REST post and page responses use the selected resource's clearance scope.
	 *
	 * @return void
	 */
	public function test_rest_posts_and_pages_require_resource_clearance(): void {
		$post_id    = $this->factory()->post->create(
			[
				'post_status'  => 'publish',
				'post_content' => 'Protected REST post marker.',
			]
		);
		$page_id    = $this->factory()->post->create(
			[
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => 'Protected REST page marker.',
			]
		);
		$public_id  = $this->factory()->post->create( [ 'post_status' => 'publish' ] );
		$post_scope = get_permalink( $post_id );
		$page_scope = get_permalink( $page_id );

		$this->configure_protected_urls( $post_scope . "\n" . $page_scope );
		$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/posts';
		$subject                = new ProtectContent();
		$subject->init();

		$previous_server = $GLOBALS['wp_rest_server'] ?? null;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate the native REST registry.
		$GLOBALS['wp_rest_server'] = null;

		try {
			$server          = rest_get_server();
			$post_response   = $server->dispatch( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $post_id ) );
			$page_response   = $server->dispatch( new WP_REST_Request( 'GET', '/wp/v2/pages/' . $page_id ) );
			$public_response = $server->dispatch( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $public_id ) );

			self::assertSame( 403, $post_response->get_status() );
			self::assertSame( 'hcaptcha_content_protected', $post_response->get_data()['code'] );
			self::assertSame( 403, $page_response->get_status() );
			self::assertSame( 'hcaptcha_content_protected', $page_response->get_data()['code'] );
			self::assertSame( 200, $public_response->get_status() );

			wp_set_current_user( $this->factory()->user->create( [ 'role' => 'editor' ] ) );
			$edit_request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . $post_id );
			$edit_request->set_query_params( [ 'context' => 'edit' ] );
			$edit_response = $server->dispatch( $edit_request );

			self::assertSame( 200, $edit_response->get_status() );
			self::assertSame( 'Protected REST post marker.', $edit_response->get_data()['content']['raw'] );
			wp_set_current_user( 0 );

			$collection = new WP_REST_Request( 'GET', '/wp/v2/posts' );
			$collection->set_query_params( [ '_fields' => 'content' ] );
			$collection_response      = $server->dispatch( $collection );
			$page_collection_response = $server->dispatch( new WP_REST_Request( 'GET', '/wp/v2/pages' ) );

			self::assertSame( 200, $collection_response->get_status() );
			self::assertStringNotContainsString( 'Protected REST post marker.', wp_json_encode( $collection_response->get_data() ) );
			self::assertSame( 200, $page_collection_response->get_status() );
			self::assertStringNotContainsString( 'Protected REST page marker.', wp_json_encode( $page_collection_response->get_data() ) );

			$session_id                           = 'v1.' . str_repeat( 'a', 64 );
			$_COOKIE[ self::SESSION_COOKIE_NAME ] = $session_id;
			$_COOKIE[ self::COOKIE_NAME ]         = $this->create_clearance_cookie( str_repeat( 'b', 64 ), $session_id, $post_scope, time() + 300 );

			$cleared_response     = $server->dispatch( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $post_id ) );
			$cleared_collection   = $server->dispatch( new WP_REST_Request( 'GET', '/wp/v2/posts' ) );
			$other_scope_response = $server->dispatch( new WP_REST_Request( 'GET', '/wp/v2/pages/' . $page_id ) );

			self::assertSame( 200, $cleared_response->get_status() );
			self::assertStringContainsString( 'Protected REST post marker.', $cleared_response->get_data()['content']['rendered'] );
			self::assertSame( 200, $cleared_collection->get_status() );
			self::assertStringContainsString( 'Protected REST post marker.', wp_json_encode( $cleared_collection->get_data() ) );
			self::assertSame( 403, $other_scope_response->get_status() );
		} finally {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the native REST registry.
			$GLOBALS['wp_rest_server'] = $previous_server;
		}
	}

	/**
	 * REST search must not expose protected results or keyword match counts.
	 *
	 * @return void
	 */
	public function test_rest_search_excludes_uncleared_resources_before_pagination(): void {
		$protected_post = $this->factory()->post->create(
			[
				'post_status'  => 'publish',
				'post_title'   => 'Restindexneedle hidden post',
				'post_content' => 'Restindexsecretword',
			]
		);
		$protected_page = $this->factory()->post->create(
			[
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Restindexneedle hidden page',
			]
		);
		$public_post    = $this->factory()->post->create(
			[
				'post_status' => 'publish',
				'post_title'  => 'Restindexneedle public post',
			]
		);
		$post_scope     = get_permalink( $protected_post );
		$page_scope     = get_permalink( $protected_page );

		$this->configure_protected_urls( $post_scope . "\n" . $page_scope );
		$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/search';
		$subject                = new ProtectContent();
		$subject->init();

		$previous_server = $GLOBALS['wp_rest_server'] ?? null;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate the native REST registry.
		$GLOBALS['wp_rest_server'] = null;

		try {
			$subject->build_index();
			$server = rest_get_server();
			$search = new WP_REST_Request( 'GET', '/wp/v2/search' );
			$search->set_query_params(
				[
					'search'   => 'Restindexneedle',
					'per_page' => 1,
					'_fields'  => 'title',
				]
			);
			$response = $server->dispatch( $search );

			self::assertSame( 200, $response->get_status() );
			self::assertCount( 1, $response->get_data() );
			self::assertSame( 'Restindexneedle public post', $response->get_data()[0]['title'] );
			self::assertSame( 1, $response->get_headers()['X-WP-Total'] );
			self::assertSame( 1, $response->get_headers()['X-WP-TotalPages'] );

			$second_page = new WP_REST_Request( 'GET', '/wp/v2/search' );
			$second_page->set_query_params(
				[
					'search'   => 'Restindexneedle',
					'per_page' => 1,
					'page'     => 2,
				]
			);
			$second_page_response = $server->dispatch( $second_page );

			self::assertSame( 200, $second_page_response->get_status() );
			self::assertSame( [], $second_page_response->get_data() );
			self::assertSame( 0, $second_page_response->get_headers()['X-WP-Total'] );

			$secret = new WP_REST_Request( 'GET', '/wp/v2/search' );
			$secret->set_query_params( [ 'search' => 'Restindexsecretword' ] );
			$secret_response = $server->dispatch( $secret );

			self::assertSame( [], $secret_response->get_data() );
			self::assertSame( 0, $secret_response->get_headers()['X-WP-Total'] );

			$post_collection = new WP_REST_Request( 'GET', '/wp/v2/posts' );
			$post_collection->set_query_params(
				[
					'search'  => 'Restindexneedle',
					'_fields' => 'id',
				]
			);
			$post_collection_response = $server->dispatch( $post_collection );

			self::assertSame( 200, $post_collection_response->get_status() );
			self::assertSame( [ [ 'id' => $public_post ] ], $post_collection_response->get_data() );
			self::assertSame( 1, $post_collection_response->get_headers()['X-WP-Total'] );

			$post_collection->set_query_params( [ 'search' => 'Restindexsecretword' ] );
			$post_secret_response = $server->dispatch( $post_collection );

			self::assertSame( [], $post_secret_response->get_data() );
			self::assertSame( 0, $post_secret_response->get_headers()['X-WP-Total'] );

			$page_collection = new WP_REST_Request( 'GET', '/wp/v2/pages' );
			$page_collection->set_query_params( [ 'search' => 'Restindexneedle' ] );
			$page_collection_response = $server->dispatch( $page_collection );

			self::assertSame( [], $page_collection_response->get_data() );
			self::assertSame( 0, $page_collection_response->get_headers()['X-WP-Total'] );

			$slug_request = new WP_REST_Request( 'HEAD', '/wp/v2/posts' );
			$slug_request->set_query_params( [ 'slug' => get_post_field( 'post_name', $protected_post ) ] );
			$slug_response = $server->dispatch( $slug_request );

			self::assertSame( 200, $slug_response->get_status() );
			self::assertSame( 0, $slug_response->get_headers()['X-WP-Total'] );

			$include = new WP_REST_Request( 'GET', '/wp/v2/search' );
			$include->set_query_params(
				[
					'include' => [ $protected_post, $public_post ],
					'_fields' => 'id',
				]
			);
			$include_response = $server->dispatch( $include );

			self::assertSame( [ [ 'id' => $public_post ] ], $include_response->get_data() );
			self::assertSame( 1, $include_response->get_headers()['X-WP-Total'] );

			$include->set_query_params( [ 'include' => [ $protected_post ] ] );
			$hidden_include_response = $server->dispatch( $include );

			self::assertSame( [], $hidden_include_response->get_data() );
			self::assertSame( 0, $hidden_include_response->get_headers()['X-WP-Total'] );

			$page_search = new WP_REST_Request( 'HEAD', '/wp/v2/search' );
			$page_search->set_query_params(
				[
					'search'  => 'Restindexneedle',
					'subtype' => 'page',
				]
			);
			$page_response = $server->dispatch( $page_search );

			self::assertSame( 0, $page_response->get_headers()['X-WP-Total'] );

			$session_id                           = 'v1.' . str_repeat( 'a', 64 );
			$_COOKIE[ self::SESSION_COOKIE_NAME ] = $session_id;
			$_COOKIE[ self::COOKIE_NAME ]         = $this->create_clearance_cookie( str_repeat( 'b', 64 ), $session_id, $post_scope, time() + 300 );
			$cleared_response                     = $server->dispatch( $search );

			self::assertSame( 2, $cleared_response->get_headers()['X-WP-Total'] );
		} finally {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the native REST registry.
			$GLOBALS['wp_rest_server'] = $previous_server;
		}
	}

	/** The visibility index filters SQL totals and pages without a candidate scan. */
	public function test_indexed_rest_pagination(): void {
		$hidden = $this->factory()->post->create( [ 'post_status' => 'publish' ] );
		$public = $this->factory()->post->create_many( 3, [ 'post_status' => 'publish' ] );
		$this->configure_protected_urls( get_permalink( $hidden ) );
		$subject = new ProtectContent();
		$subject->init();
		$subject->build_index();
		$request = new WP_REST_Request( 'GET', '/wp/v2/search' );
		$args    = [
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'paged'          => 2,
			'post__in'       => array_merge( [ $hidden ], $public ),
		];
		$indexed = $subject->protect_rest_query( $args, $request );
		self::assertArrayHasKey( 'meta_query', $indexed );
		$query = new WP_Query( $indexed );
		self::assertSame( 3, (int) $query->found_posts );
		self::assertSame( $public[1], $query->posts[0]->ID );
		$this->configure_protected_urls( get_permalink( $public[1] ) );
		$subject->init();
		self::assertArrayNotHasKey( 'meta_query', $subject->protect_rest_query( $args, $request ) );
	}

	/**
	 * Changes which do not affect addresses leave the index alone. Other changes update it in the background.
	 */
	public function test_index_refresh(): void {
		global $wp_rewrite;

		$structure = $wp_rewrite->permalink_structure;
		$user      = $this->factory()->user->create( [ 'role' => 'author' ] );
		$parent    = $this->factory()->category->create( [ 'slug' => 'archive' ] );
		$category  = $this->factory()->category->create( [ 'slug' => 'news' ] );
		$post      = $this->factory()->post->create(
			[
				'post_author'   => $user,
				'post_category' => [ $category ],
				'post_title'    => 'Refreshneedle',
			]
		);
		$page      = $this->factory()->post->create( [ 'post_type' => 'page' ] );
		$count     = static function (): int {
			return ( new WP_Query( [ 's' => 'Refreshneedle' ] ) )->found_posts;
		};

		$wp_rewrite->set_permalink_structure( '/%category%/%author%/%postname%/' );
		$this->configure_protected_urls( "/secret/\n/writer/" );

		try {
			$subject = new ProtectContent();
			$subject->init_index();
			$subject->init();
			$subject->build_index();
			self::assertTrue( $this->is_index_used( $subject ) );
			self::assertFalse( wp_next_scheduled( 'hcap_index_protected_content' ) );
			self::assertSame( 1, $count() );

			// An order updates the profile of its buyer.
			wp_update_user(
				[
					'ID'         => $user,
					'first_name' => 'Buyer',
				]
			);
			wp_update_term( $category, 'category', [ 'description' => 'New description' ] );
			wp_update_post(
				[
					'ID'        => $page,
					'post_name' => 'page-without-children',
				]
			);
			self::assertTrue( $this->is_index_used( $subject ) );
			self::assertFalse( wp_next_scheduled( 'hcap_index_protected_content' ) );

			$changes = [
				static function () use ( $category ) {
					wp_update_term( $category, 'category', [ 'slug' => 'secret' ] );
				},
				static function () use ( $category ) {
					wp_update_term( $category, 'category', [ 'slug' => 'news' ] );
				},
				static function () use ( $user ) {
					wp_update_user(
						[
							'ID'            => $user,
							'user_nicename' => 'writer',
						]
					);
				},
				static function () use ( $user ) {
					wp_update_user(
						[
							'ID'            => $user,
							'user_nicename' => 'reporter',
						]
					);
				},
				static function () use ( $parent, $category ) {
					wp_update_term( $parent, 'category', [ 'slug' => 'secret' ] );
					wp_update_term( $category, 'category', [ 'parent' => $parent ] );
				},
				static function () use ( $parent ) {
					wp_delete_term( $parent, 'category' );
				},
			];

			foreach ( $changes as $key => $change ) {
				$change();
				self::assertTrue( $this->is_index_used( $subject ), "Change $key" );
				self::assertNotFalse( wp_next_scheduled( 'hcap_index_protected_content' ), "Change $key" );

				wp_clear_scheduled_hook( 'hcap_index_protected_content' );
				$subject->build_index();
				self::assertTrue( $this->is_index_used( $subject ), "Change $key" );
				self::assertFalse( wp_next_scheduled( 'hcap_index_protected_content' ), "Change $key" );
				self::assertSame( $key % 2, $count(), "Change $key" );
			}

			$this->factory()->post->create(
				[
					'post_type'   => 'page',
					'post_parent' => $page,
				]
			);
			wp_update_post(
				[
					'ID'        => $page,
					'post_name' => 'page-with-children',
				]
			);
			self::assertTrue( $this->is_index_used( $subject ) );
			self::assertNotFalse( wp_next_scheduled( 'hcap_index_protected_content' ) );

			// Other rules need another index.
			$this->configure_protected_urls( '/other/' );
			$subject->init();
			self::assertFalse( $this->is_index_used( $subject ) );
		} finally {
			$wp_rewrite->set_permalink_structure( $structure );
		}
	}

	/**
	 * One background task indexes as many posts as it has time for, and does not lose changes made meanwhile.
	 */
	public function test_index_in_batches(): void {
		global $wpdb;

		$moved = $this->factory()->post->create( [ 'post_title' => 'Batchneedle' ] );
		$rows  = array_fill( 0, 600, "('Batchneedle', '', '', '', '', '', 'publish', 'post')" );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( "INSERT INTO $wpdb->posts (post_title, post_content, post_excerpt, to_ping, pinged, post_content_filtered, post_status, post_type) VALUES " . implode( ',', $rows ) );
		$this->configure_protected_urls( '/moved/' );

		$subject = new ProtectContent();
		$subject->init();

		$url  = home_url( '/public/' );
		$move = static function ( $link, $post ) use ( $subject, $moved, &$url ) {
			if ( $post->ID !== $moved ) {
				return $link;
			}

			$link = $url;

			if ( home_url( '/moved/' ) !== $url ) {
				$url = home_url( '/moved/' );
				$subject->refresh_index();
			}

			return $link;
		};

		add_filter( 'post_link', $move, 10, 2 );
		$subject->build_index();

		self::assertTrue( $this->is_index_used( $subject ) );
		self::assertSame( 600, ( new WP_Query( [ 's' => 'Batchneedle' ] ) )->found_posts );
	}

	/**
	 * Whether queries use the index instead of a check of several posts.
	 *
	 * @param ProtectContent $subject Subject.
	 *
	 * @return bool
	 */
	private function is_index_used( ProtectContent $subject ): bool {
		return isset( $subject->protect_rest_query( [ 'post_type' => 'post' ], new WP_REST_Request( 'GET', '/wp/v2/posts' ) )['meta_query'] );
	}

	/**
	 * The REST candidate scan loads posts in batches instead of one query per post.
	 */
	public function test_rest_collection_scan_primes_post_caches(): void {
		global $wpdb;

		$post_ids = $this->factory()->post->create_many( 20, [ 'post_status' => 'publish' ] );
		$this->configure_protected_urls( get_permalink( $post_ids[0] ) );
		$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/posts';
		$subject                = new ProtectContent();
		$subject->init();

		array_map( 'clean_post_cache', $post_ids );

		$queries = $wpdb->num_queries;
		$result  = $subject->protect_rest_query( [ 'post_type' => 'post' ], new WP_REST_Request( 'GET', '/wp/v2/posts' ) );

		self::assertNotContains( $post_ids[0], $result['post__in'] );
		self::assertLessThan( 10, $wpdb->num_queries - $queries );
	}

	/** Authors may read their own protected posts but cannot clear another author's scope. */
	public function test_rest_author_access_is_per_post(): void {
		$author = self::factory()->user->create( [ 'role' => 'author' ] );
		$own    = self::factory()->post->create(
			[
				'post_status' => 'publish',
				'post_author' => $author,
			]
		);
		$other  = self::factory()->post->create( [ 'post_status' => 'publish' ] );
		$this->configure_protected_urls( get_permalink( $own ) . "\n" . get_permalink( $other ) );
		wp_set_current_user( $author );
		$subject = new ProtectContent();
		$subject->init();
		$args = [ 'post__in' => [ $own, $other ] ];

		foreach ( [ 'GET', 'HEAD' ] as $method ) {
			$request  = new WP_REST_Request( $method, '/wp/v2/search' );
			$response = new WP_REST_Response( [] );
			self::assertSame( $response, $subject->protect_rest_post( $response, get_post( $own ), $request ) );
			self::assertSame( 403, $subject->protect_rest_post( $response, get_post( $other ), $request )->get_status() );
			self::assertSame( [ $own ], $subject->protect_rest_query( $args, $request )['post__in'] );
		}
	}

	/** Users who write posts see in the editor all public posts, their own posts and all media. */
	public function test_rest_collections_of_authors(): void {
		global $wpdb;

		$rows = array_fill( 0, 120, "('Public', '', '', '', '', '', 'publish', 'post')" );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( "INSERT INTO $wpdb->posts (post_title, post_content, post_excerpt, to_ping, pinged, post_content_filtered, post_status, post_type) VALUES " . implode( ',', $rows ) );

		$users = [];
		$posts = [ 'other' => $this->factory()->post->create() ];

		foreach ( [ 'author', 'contributor', 'subscriber' ] as $role ) {
			$users[ $role ] = $this->factory()->user->create( [ 'role' => $role ] );
			$posts[ $role ] = $this->factory()->post->create( [ 'post_author' => $users[ $role ] ] );
		}

		$privacy = $this->factory()->post->create( [ 'post_type' => 'page' ] );
		$image   = $this->factory()->attachment->create_and_get( [ 'post_mime_type' => 'image/png' ] );

		update_option( 'wp_page_for_privacy_policy', $privacy );
		$this->configure_protected_urls( implode( "\n", array_map( 'get_permalink', array_merge( $posts, [ $privacy, $image->ID ] ) ) ) );

		$subject = new ProtectContent();
		$subject->init();
		$subject->init_rest_hooks();
		$subject->build_index();

		$get = static function ( string $route, array $ids = [] ): array {
			$request = new WP_REST_Request( 'GET', $route );
			$request->set_query_params( array_filter( [ 'include' => $ids ] ) + [ '_fields' => 'id' ] );
			$response = rest_do_request( $request );

			self::assertSame( 200, $response->get_status(), $route );

			return [ (int) $response->get_headers()['X-WP-Total'], $ids ? wp_list_pluck( $response->get_data(), 'id' ) : [] ];
		};

		self::assertSame( [ 120, [] ], $get( '/wp/v2/posts' ) );
		self::assertSame( [ 0, [] ], $get( '/wp/v2/posts', array_values( $posts ) ) );

		foreach ( $users as $role => $user ) {
			wp_set_current_user( $user );
			self::assertSame( [ 121, [] ], $get( '/wp/v2/posts' ), $role );
			self::assertSame( [ 1, [ $posts[ $role ] ] ], $get( '/wp/v2/posts', array_values( $posts ) ), $role );
			self::assertSame( [ 1, [ $posts[ $role ] ] ], $get( '/wp/v2/search', array_values( $posts ) ), $role );
			self::assertSame( [ 0, [] ], $get( '/wp/v2/pages', [ $privacy ] ), $role );
			self::assertSame( [ (int) ( 'author' === $role ), 'author' === $role ? [ $image->ID ] : [] ], $get( '/wp/v2/media', [ $image->ID ] ), $role );
		}

		// The media library of WordPress uses AJAX.
		add_filter( 'wp_doing_ajax', '__return_true' );
		wp_set_current_user( $users['author'] );
		self::assertSame( [ $image ], $subject->protect_listed_posts( [ $image ], new WP_Query() ) );
		wp_set_current_user( $users['subscriber'] );
		self::assertSame( [], $subject->protect_listed_posts( [ $image ], new WP_Query() ) );

		// An editor cannot edit the privacy policy page, but the list of pages must be available.
		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'editor' ] ) );
		self::assertFalse( current_user_can( 'edit_post', $privacy ) );
		self::assertSame( [ 1, [ $privacy ] ], $get( '/wp/v2/pages', [ $privacy ] ) );
	}

	/**
	 * Users who edit the queried posts skip the candidate scan and its limit.
	 */
	public function test_rest_collection_scan_skipped_for_editors(): void {
		$post_id = $this->factory()->post->create( [ 'post_status' => 'publish' ] );
		$this->configure_protected_urls( get_permalink( $post_id ) );
		$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/search';
		$subject                = new ProtectContent();
		$subject->init();
		$scans   = 0;
		$pretend = static function ( $posts, WP_Query $query ) use ( &$scans, $post_id ) {
			if ( 'ids' !== $query->get( 'fields' ) ) {
				return $posts;
			}

			++$scans;

			return array_fill( 0, 500, $post_id );
		};

		add_filter( 'posts_pre_query', $pretend, 10, 2 );

		try {
			wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

			$request  = new WP_REST_Request( 'GET', '/wp/v2/search' );
			$args     = [ 'post_type' => [ 'post' ] ];
			$result   = $subject->protect_rest_query( $args, $request );
			$response = new WP_REST_Response( [] );

			self::assertSame( $args, $result );
			self::assertSame( 0, $scans );
			self::assertSame( $response, $subject->protect_rest_response( $response, [], $request ) );
			self::assertSame( $response, $subject->protect_rest_post( $response, get_post( $post_id ), $request ) );

			wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

			$request = new WP_REST_Request( 'GET', '/wp/v2/search' );
			$result  = $subject->protect_rest_query( $args, $request );

			self::assertSame( [ 0 ], $result['post__in'] );
			self::assertGreaterThan( 0, $scans );
		} finally {
			remove_filter( 'posts_pre_query', $pretend );
		}
	}

	/** One-item requests do bounded work even when thousands of candidates match. */
	public function test_rest_collection_candidate_scan_is_bounded(): void {
		$hidden = $this->factory()->post->create( [ 'post_status' => 'publish' ] );
		$public = $this->factory()->post->create( [ 'post_status' => 'publish' ] );
		$this->configure_protected_urls( get_permalink( $hidden ) );
		$subject = new ProtectContent();
		$subject->init();
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts' );
		$limits  = [];
		$pretend = static function ( $posts, WP_Query $query ) use ( &$limits, $hidden, $public ) {
			if ( 'ids' !== $query->get( 'fields' ) ) {
				return $posts;
			}

			$limits[] = $query->get( 'posts_per_page' );

			return array_merge( [ $hidden, $public ], range( 10000, 15000 ) );
		};
		add_filter( 'posts_pre_query', $pretend, 10, 2 );

		try {
			$args = [ 'posts_per_page' => 1 ];
			foreach ( [ $args, $args + [ 'post__in' => range( 1, 5001 ) ] ] as $query ) {
				$result = $subject->protect_rest_query( $query, $request );
				self::assertSame( [ $public ], $result['post__in'] );
				$response = new WP_REST_Response( [] );
				self::assertSame( $response, $subject->protect_rest_response( $response, [], $request ) );
			}
			self::assertSame( [ 16, 16 ], $limits );
		} finally {
			remove_filter( 'posts_pre_query', $pretend );
		}
	}

	/**
	 * Tear down.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		unset(
			$_SERVER['REQUEST_URI'],
			$_SERVER['REQUEST_METHOD'],
			$_SERVER['HTTPS'],
			$_COOKIE[ self::COOKIE_NAME ],
			$_COOKIE[ self::SESSION_COOKIE_NAME ]
		);
		parent::tearDown();
	}

	/**
	 * Test init().
	 *
	 * @return void
	 */
	public function test_init_and_init_hooks(): void {
		$subject = new ProtectContent();

		add_filter( 'wp_doing_ajax', '__return_true' );

		// Not a frontend request.
		$subject->init();

		self::assertFalse( has_action( 'template_redirect', [ $subject, 'protect_content' ] ) );

		// A frontend request, but feature not activated.
		add_filter( 'wp_doing_ajax', '__return_false' );

		$subject->init();

		self::assertFalse( has_action( 'template_redirect', [ $subject, 'protect_content' ] ) );

		// The final WordPress route can be protected even when the raw URI is not.
		update_option(
			'hcaptcha_settings',
			[
				'protect_content' => [ 'on' ],
				'protected_urls'  => '/some-url',
			]
		);
		hcaptcha()->init_hooks();

		$_SERVER['REQUEST_URI'] = '/protected-content';

		$subject->init();

		self::assertSame( -PHP_INT_MAX, has_action( 'template_redirect', [ $subject, 'protect_content' ] ) );

		// The request uri is in the list.
		update_option(
			'hcaptcha_settings',
			[
				'protect_content' => [ 'on' ],
				'protected_urls'  => "/some-url\n/protected-content",
			]
		);
		hcaptcha()->init_hooks();

		$_SERVER['REQUEST_URI'] = '/protected-content';

		$subject->init();

		self::assertSame( -PHP_INT_MAX, has_action( 'template_redirect', [ $subject, 'protect_content' ] ) );
		self::assertSame( '/protected-content', $this->get_protected_property( $subject, 'resource_scope' ) );

		// A percent-encoded path resolving to a protected URL is also protected.
		remove_action( 'template_redirect', [ $subject, 'protect_content' ], -PHP_INT_MAX );

		$_SERVER['REQUEST_URI'] = '/protected-%63ontent';

		$subject->init();

		self::assertSame( -PHP_INT_MAX, has_action( 'template_redirect', [ $subject, 'protect_content' ] ) );
		self::assertSame( '/protected-content', $this->get_protected_property( $subject, 'resource_scope' ) );

		// The most specific matching configured rule defines the resource set.
		remove_action( 'template_redirect', [ $subject, 'protect_content' ], -PHP_INT_MAX );
		update_option(
			'hcaptcha_settings',
			[
				'protect_content' => [ 'on' ],
				'protected_urls'  => "/members\n/members/admin",
			]
		);
		hcaptcha()->init_hooks();

		$_SERVER['REQUEST_URI'] = '/members/admin/dashboard';

		$subject->init();

		self::assertSame( '/members/admin', $this->get_protected_property( $subject, 'resource_scope' ) );

		// The list is empty.
		remove_action( 'template_redirect', [ $subject, 'protect_content' ], -PHP_INT_MAX );
		update_option(
			'hcaptcha_settings',
			[
				'protect_content' => [ 'on' ],
			]
		);
		hcaptcha()->init_hooks();

		$_SERVER['REQUEST_URI'] = '/protected-content';

		$subject->init();

		self::assertSame( -PHP_INT_MAX, has_action( 'template_redirect', [ $subject, 'protect_content' ] ) );
	}

	/**
	 * Configured expressions and literal URLs select the intended clearance scope.
	 *
	 * @dataProvider dp_test_init_matches_url_rules
	 *
	 * @param string $rules Rules separated by newlines.
	 * @param string $uri   Request URI.
	 * @param string $scope Expected matching rule.
	 */
	public function test_init_matches_url_rules( string $rules, string $uri, string $scope ): void {
		update_option(
			'hcaptcha_settings',
			[
				'protect_content' => [ 'on' ],
				'protected_urls'  => $rules,
			]
		);
		hcaptcha()->init_hooks();
		$_SERVER['REQUEST_URI'] = $uri;
		$subject                = new ProtectContent();
		$subject->init();

		self::assertSame( $scope, $this->get_protected_property( $subject, 'resource_scope' ) );
		self::assertSame( -PHP_INT_MAX, has_action( 'template_redirect', [ $subject, 'protect_content' ] ) );
	}

	/**
	 * URL rules retain literal compatibility and regular expression semantics.
	 *
	 * @return array
	 */
	public function dp_test_init_matches_url_rules(): array {
		$expression = '/private/(members|reports)/[0-9]+';
		$limited    = '(*NO_AUTO_POSSESS)(*LIMIT_MATCH=10)https?://.*/(a+)+$';
		$preflight  = '(*NO_START_OPT)(*LIMIT_MATCH=1)(?:/private/.*|(?:a?)*)';

		return [
			'wildcard'          => [ '/private/.*', '/private/welcome', '/private/.*' ],
			'alternation'       => [ $expression, '/private/reports/42', $expression ],
			'nonmatch'          => [ $expression, '/public/welcome', '' ],
			'case variation'    => [ '/private/.*', '/PRIVATE/welcome', '/private/.*' ],
			'encoded path'      => [ '/private/.*', '/%70rivate/welcome', '/private/.*' ],
			'encoded literal'   => [ '/private/%61ccount', '/private/%61ccount', '/private/%61ccount' ],
			'decoded literal'   => [ '/private/%61ccount', '/private/account', '/private/%61ccount' ],
			'literal query'     => [ '/private/file.php?download=1', '/private/file.php?download=1', '/private/file.php?download=1' ],
			'absolute URL'      => [ home_url( '/private/.*' ), '/private/welcome', home_url( '/private/.*' ) ],
			'delimiter'         => [ '/private/!.*', '/private/!welcome', '/private/!.*' ],
			'escaped delimiter' => [ '/private/\!.*', '/private/!welcome', '/private/\!.*' ],
			'delimiter choice'  => [ '/private/[~#!%@;]+', '/private/~', '/private/[~#!%@;]+' ],
			'invalid literal'   => [ '/private/[', '/private/[', '/private/[' ],
			'invalid nonmatch'  => [ '/private/[', '/public/welcome', '' ],
			'longest scope'     => [ "/private/.*\n/private/reports/[0-9]+", '/private/reports/42', '/private/reports/[0-9]+' ],
			'CRLF whitespace'   => [ "\r\n /private/.* \r\n", '/private/welcome', '/private/.*' ],
			'empty list'        => [ "\r\n \t", '/public/welcome', '/' ],
			'execution error'   => [ $limited, '/' . str_repeat( 'a', 200 ) . 'X', $limited ],
			'preflight error'   => [ $preflight, '/private/welcome', $preflight ],
		];
	}

	/**
	 * Named regex groups survive the actual settings sanitizer and textarea render.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_named_group_survives_settings_round_trip(): void {
		$rule     = '/private/(?<id>[0-9]+)';
		$text     = $rule . "\n</textarea><script>alert(1)</script>";
		$settings = new Advanced();
		$value    = $settings->sanitize_option_callback(
			[
				'protect_content' => [ 'on' ],
				'protected_urls'  => $text,
			]
		);

		self::assertSame( $text, $value['protected_urls'] );
		update_option( 'hcaptcha_settings', $value );
		hcaptcha()->init_hooks();
		$settings = new Advanced();
		$method   = $this->set_method_accessibility( $settings, 'print_textarea_field' );

		ob_start();
		$method->invoke(
			$settings,
			[
				'field_id'      => 'protected_urls',
				'placeholder'   => '',
				'disabled'      => false,
				'preserve_text' => true,
			]
		);
		$html = ob_get_clean();
		$method->setAccessible( false );

		self::assertStringContainsString( esc_textarea( $text ), $html );
		self::assertStringNotContainsString( '<id>', $html );
		self::assertStringNotContainsString( '<script>', $html );
		self::assertSame( 1, substr_count( $html, '</textarea>' ) );
		$_SERVER['REQUEST_URI'] = '/private/42';
		$subject                = new ProtectContent();
		$subject->init();

		self::assertSame( $rule, $this->get_protected_property( $subject, 'resource_scope' ) );
		self::assertSame( -PHP_INT_MAX, has_action( 'template_redirect', [ $subject, 'protect_content' ] ) );
	}

	/**
	 * Test normalize_url() with a protocol-relative request URI.
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_normalize_url_forces_site_origin(): void {
		$subject = new ProtectContent();
		$method  = $this->set_method_accessibility( $subject, 'normalize_url' );

		self::assertSame(
			untrailingslashit( home_url() ) . '//attacker.example/anything?foo=bar',
			$method->invoke( $subject, '//attacker.example/anything?foo=bar' )
		);

		$method->setAccessible( false );
	}

	/**
	 * Full URL rules retain the site's nonstandard port and reject supplied origins.
	 *
	 * @return void
	 */
	public function test_full_url_rule_with_site_port_protects_request(): void {
		$site_url = static function (): string {
			return 'https://example.test:8443';
		};
		$subject  = new ProtectContent();

		add_filter( 'home_url', $site_url );

		try {
			$this->configure_protected_urls( 'https://example.test:8443/private' );
			$_SERVER['REQUEST_URI'] = '/private';
			$subject->init();

			self::assertSame( 'https://example.test:8443/private', $this->get_protected_property( $subject, 'resource_scope' ) );

			$method = $this->set_method_accessibility( $subject, 'normalize_url' );
			self::assertSame( 'https://example.test:8443/private', $method->invoke( $subject, 'http://attacker.example:9999/private' ) );
			$method->setAccessible( false );

		} finally {
			remove_action( 'template_redirect', [ $subject, 'protect_content' ], -PHP_INT_MAX );
			remove_filter( 'home_url', $site_url );
		}
	}

	/**
	 * Full URL rules written for the 5.5.0 form without the port keep protecting the page.
	 *
	 * @param string $rule Rule saved for the 5.5.0 URL form.
	 *
	 * @return void
	 * @dataProvider dp_test_legacy_full_url_rule_still_protects_request
	 */
	public function test_legacy_full_url_rule_still_protects_request( string $rule ): void {
		$site_url = static function (): string {
			return 'https://example.test:8443';
		};
		$subject  = new ProtectContent();

		add_filter( 'home_url', $site_url );

		try {
			$this->configure_protected_urls( $rule );
			$_SERVER['REQUEST_URI'] = '/private';
			$subject->init();

			$normalized = $this->get_protected_property( $subject, 'request_uri' );

			self::assertSame( 'https://example.test:8443/private', $normalized );
			self::assertSame( $rule, $this->get_protected_property( $subject, 'resource_scope' ) );
		} finally {
			remove_action( 'template_redirect', [ $subject, 'protect_content' ], -PHP_INT_MAX );
			remove_filter( 'home_url', $site_url );
		}
	}

	/**
	 * Data provider for test_legacy_full_url_rule_still_protects_request().
	 *
	 * The test request is not over SSL, so the 5.5.0 form used the http scheme.
	 *
	 * @return array
	 */
	public function dp_test_legacy_full_url_rule_still_protects_request(): array {
		return [
			'literal' => [ 'http://example.test/private' ],
			'regex'   => [ '^http://example\.test/private$' ],
		];
	}

	/**
	 * A leading double slash stays a path on the site, not another origin.
	 *
	 * @return void
	 */
	public function test_leading_double_slash_is_protected_on_site_origin(): void {
		$this->configure_protected_urls( '/private' );
		$_SERVER['REQUEST_URI'] = '//attacker.example/private';
		$subject                = new ProtectContent();
		$subject->init();

		self::assertSame( '/private', $this->get_protected_property( $subject, 'resource_scope' ) );
		self::assertSame(
			untrailingslashit( home_url() ) . '//attacker.example/private',
			$this->get_protected_property( $subject, 'request_uri' )
		);
		remove_action( 'template_redirect', [ $subject, 'protect_content' ], -PHP_INT_MAX );
	}

	/**
	 * A plain page selector is challenged when WordPress resolves a protected page.
	 *
	 * @return void
	 */
	public function test_resolved_protected_page_challenges_unprotected_raw_uri(): void {
		$this->with_queried_page(
			'private-page',
			function ( int $page_id ): void {
				$this->configure_protected_urls( '/private-page' );
				$_SERVER['REQUEST_URI']    = '/?page_id=' . $page_id;
				$_SERVER['REQUEST_METHOD'] = 'GET';

				$subject = Mockery::mock( ProtectContent::class )->makePartial();
				$subject->shouldAllowMockingProtectedMethods();
				$subject->shouldReceive( 'is_valid_cookie' )->once()->andReturnFalse();
				$subject->shouldReceive( 'ensure_session_cookie' )->once();
				$subject->shouldReceive( 'show_protection_page' )->once();
				$subject->shouldNotReceive( 'verify' );
				$subject->init();

				self::assertSame( '', $this->get_protected_property( $subject, 'resource_scope' ) );
				$subject->protect_content();
				self::assertSame( '/private-page', $this->get_protected_property( $subject, 'resource_scope' ) );
				self::assertSame( get_permalink( $page_id ), $this->get_protected_property( $subject, 'request_uri' ) );
				remove_action( 'template_redirect', [ $subject, 'protect_content' ], -PHP_INT_MAX );
			}
		);
	}

	/**
	 * The routed page restores a protected scope when the direct scope is empty.
	 */
	public function test_resolved_page_restores_empty_direct_scope(): void {
		$this->with_queried_page(
			'private-page',
			function (): void {
				$this->configure_protected_urls( '/private-page' );
				$_SERVER['REQUEST_URI'] = '/private-page/';
				$subject                = new ProtectContent();
				$subject->init();
				$this->set_protected_property( $subject, 'resource_scope', '' );
				$method = $this->set_method_accessibility( $subject, 'resolve_resource_scope' );
				$method->invoke( $subject );

				self::assertSame( '/private-page', $this->get_protected_property( $subject, 'resource_scope' ) );
			}
		);
	}

	/**
	 * Rules containing every available regex delimiter cannot become expressions.
	 */
	public function test_url_rule_with_no_available_delimiter(): void {
		$subject = new ProtectContent();
		$method  = $this->set_method_accessibility( $subject, 'matches_protected_url' );
		$rule    = '~#!%@;' . "\x01";

		self::assertFalse( $method->invoke( $subject, $rule, '/public-page' ) );
	}

	/**
	 * A clearance for one page does not unlock a POST to another protected page.
	 *
	 * @return void
	 */
	public function test_resolved_post_rejects_clearance_from_another_scope(): void {
		$this->with_queried_page(
			'private-page',
			function ( int $page_id ): void {
				$this->factory()->post->create(
					[
						'post_type'   => 'page',
						'post_status' => 'publish',
						'post_name'   => 'members-page',
					]
				);
				$this->configure_protected_urls( "/members-page\n/private-page" );

				$session_id                           = 'v1.' . str_repeat( 'a', 64 );
				$_COOKIE[ self::SESSION_COOKIE_NAME ] = $session_id;
				$_COOKIE[ self::COOKIE_NAME ]         = $this->create_clearance_cookie(
					str_repeat( 'b', 64 ),
					$session_id,
					'/members-page',
					time() + 300
				);
				$_SERVER['REQUEST_URI']               = '/?page_id=' . $page_id;
				$_SERVER['REQUEST_METHOD']            = 'POST';

				$subject = Mockery::mock( ProtectContent::class )->makePartial();
				$subject->shouldAllowMockingProtectedMethods();
				$subject->shouldReceive( 'ensure_session_cookie' )->once();
				$subject->shouldReceive( 'verify' )->once()->andReturn( 'Challenge required.' );
				$subject->shouldReceive( 'show_protection_page' )->once();
				$subject->init();

				$this->set_protected_property( $subject, 'resource_scope', '/members-page' );
				$subject->shouldAllowMockingProtectedMethods();
				self::assertTrue( $subject->is_valid_cookie() );
				$this->set_protected_property( $subject, 'resource_scope', '' );

				$subject->protect_content();
				self::assertSame( '/private-page', $this->get_protected_property( $subject, 'resource_scope' ) );
				$subject->shouldAllowMockingProtectedMethods();
				self::assertFalse( $subject->is_valid_cookie() );
				self::assertSame( 'Challenge required.', $this->get_protected_property( $subject, 'error_message' ) );
				self::assertSame( get_permalink( $page_id ), $this->get_protected_property( $subject, 'request_uri' ) );
				remove_action( 'template_redirect', [ $subject, 'protect_content' ], -PHP_INT_MAX );
			}
		);
	}

	/**
	 * A resolved public page without a matching rule is not challenged.
	 *
	 * @return void
	 */
	public function test_resolved_unprotected_page_is_not_challenged(): void {
		$this->with_queried_page(
			'public-page',
			function ( int $page_id ): void {
				$this->configure_protected_urls( '/private-page' );
				$_SERVER['REQUEST_URI'] = '/?page_id=' . $page_id;

				$subject = Mockery::mock( ProtectContent::class )->makePartial();
				$subject->shouldAllowMockingProtectedMethods();
				$subject->shouldNotReceive( 'is_valid_cookie' );
				$subject->shouldNotReceive( 'ensure_session_cookie' );
				$subject->shouldNotReceive( 'show_protection_page' );
				$subject->init();
				$subject->protect_content();

				self::assertSame( '', $this->get_protected_property( $subject, 'resource_scope' ) );
				remove_action( 'template_redirect', [ $subject, 'protect_content' ], -PHP_INT_MAX );
			}
		);
	}

	/**
	 * A query-specific direct rule remains distinct from the resolved permalink.
	 *
	 * @return void
	 */
	public function test_query_specific_direct_rule_survives_resolved_page(): void {
		$this->with_queried_page(
			'reports',
			function (): void {
				$this->configure_protected_urls( '/reports/?download=1' );
				$_SERVER['REQUEST_URI'] = '/reports/?download=1';

				$subject = Mockery::mock( ProtectContent::class )->makePartial();
				$subject->shouldAllowMockingProtectedMethods();
				$subject->shouldReceive( 'is_valid_cookie' )->once()->andReturnTrue();
				$subject->shouldNotReceive( 'show_protection_page' );
				$subject->init();
				$subject->protect_content();

				self::assertSame( '/reports/?download=1', $this->get_protected_property( $subject, 'resource_scope' ) );
				self::assertSame(
					home_url( '/reports/?download=1' ),
					$this->get_protected_property( $subject, 'request_uri' )
				);

				$_SERVER['REQUEST_URI'] = '/reports/';
				$plain_subject          = Mockery::mock( ProtectContent::class )->makePartial();
				$plain_subject->shouldAllowMockingProtectedMethods();
				$plain_subject->shouldNotReceive( 'is_valid_cookie' );
				$plain_subject->shouldNotReceive( 'show_protection_page' );
				$plain_subject->init();
				$plain_subject->protect_content();

				self::assertSame( '', $this->get_protected_property( $plain_subject, 'resource_scope' ) );
				remove_action( 'template_redirect', [ $subject, 'protect_content' ], -PHP_INT_MAX );
				remove_action( 'template_redirect', [ $plain_subject, 'protect_content' ], -PHP_INT_MAX );
			}
		);
	}

	/**
	 * Query-specific archive rules supplement the required path clearance.
	 */
	public function test_archive_scope_preserves_path_and_query_rules(): void {
		$this->configure_protected_urls( "/members\n/other-membership\n?plan=premium" );
		$subject = new ProtectContent();
		$resolve = $this->set_method_accessibility( $subject, 'resolve_resource_scope' );
		self::assertFalse( is_singular() );

		foreach ( [
			'/members/?next=/other-membership' => "/members\n/other-membership",
			'/members/?next=public'            => '/members',
			'/members/?plan=premium'           => "/members\n?plan=premium",
			'/public/?plan=premium'            => '?plan=premium',
		] as $uri => $scope ) {
			$_SERVER['REQUEST_URI'] = $uri;
			$subject->init();
			$resolve->invoke( $subject );
			self::assertSame( $scope, $this->get_protected_property( $subject, 'resource_scope' ) );
		}
	}

	/**
	 * A rule appearing only in a query value cannot reuse another page's clearance.
	 *
	 * @return void
	 */
	public function test_query_value_cannot_switch_resolved_page_clearance_scope(): void {
		$this->with_queried_page(
			'private-page',
			function (): void {
				$this->configure_protected_urls( "/private-page\n/members-page-long" );

				$session_id                           = 'v1.' . str_repeat( 'a', 64 );
				$_COOKIE[ self::SESSION_COOKIE_NAME ] = $session_id;
				$_COOKIE[ self::COOKIE_NAME ]         = $this->create_clearance_cookie(
					str_repeat( 'b', 64 ),
					$session_id,
					'/members-page-long',
					time() + 300
				);

				$_SERVER['REQUEST_URI']    = '/private-page/?next=/members-page-long';
				$_SERVER['REQUEST_METHOD'] = 'GET';

				$subject = Mockery::mock( ProtectContent::class )->makePartial();
				$subject->shouldAllowMockingProtectedMethods();
				$subject->shouldReceive( 'ensure_session_cookie' )->once();
				$subject->shouldReceive( 'show_protection_page' )->once();
				$subject->init();

				self::assertSame( '/members-page-long', $this->get_protected_property( $subject, 'resource_scope' ) );
				$subject->shouldAllowMockingProtectedMethods();
				self::assertTrue( $subject->is_valid_cookie() );
				$subject->protect_content();
				self::assertSame( "/private-page\n/members-page-long", $this->get_protected_property( $subject, 'resource_scope' ) );
				$subject->shouldAllowMockingProtectedMethods();
				self::assertFalse( $subject->is_valid_cookie() );
				remove_action( 'template_redirect', [ $subject, 'protect_content' ], -PHP_INT_MAX );
			}
		);
	}

	/**
	 * Test protect_content().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_protect_content(): void {
		$is_valid_cookie = true;

		$subject = Mockery::mock( ProtectContent::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$this->set_protected_property( $subject, 'resource_scope', '/protected-content' );
		$subject->shouldReceive( 'is_valid_cookie' )->andReturnUsing(
			static function () use ( &$is_valid_cookie ) {
				return $is_valid_cookie;
			}
		);
		$subject->shouldReceive( 'ensure_session_cookie' )->twice();

		// The cookie is valid.
		ob_start();

		$subject->protect_content();

		self::assertSame( '', ob_get_clean() );

		self::assertTrue( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE );

		// No valid cookie found; GET request.
		$is_valid_cookie = false;
		$error_message   = 'Some error message';
		$page_content    = 'Some page content';

		$subject->shouldReceive( 'verify' )->andReturn( $error_message );
		$subject->shouldReceive( 'show_protection_page' )->andReturnUsing(
			static function () use ( $page_content ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo $page_content;
			}
		);

		ob_start();

		$subject->protect_content();

		self::assertSame( $page_content, ob_get_clean() );
		self::assertSame( '', $this->get_protected_property( $subject, 'error_message' ) );

		// No valid cookie found; POST request.
		$_SERVER['REQUEST_METHOD'] = 'POST';

		ob_start();

		$subject->protect_content();

		self::assertSame( $page_content, ob_get_clean() );
		self::assertSame( $error_message, $this->get_protected_property( $subject, 'error_message' ) );
	}

	/**
	 * A visitor with a clearance sees the cleared content in public lists. A page cache must not keep such a page.
	 */
	public function test_page_of_cleared_visitor_is_not_cached(): void {
		$id    = self::factory()->post->create();
		$marks = 0;

		$this->configure_protected_urls( get_permalink( $id ) );

		$subject = new ProtectContent();
		$subject->init();

		FunctionMocker::replace(
			'defined',
			static function ( string $name ) use ( &$marks ): bool {
				$is_mark = 'DONOTCACHEPAGE' === $name;
				$marks  += (int) $is_mark;

				return $is_mark;
			}
		);

		foreach ( [ 'init', 'template_redirect' ] as $hook ) {
			$_COOKIE = [];
			$marks   = 0;

			self::assertSame( -PHP_INT_MAX, has_action( $hook, [ $subject, 'forbid_caching_after_clearance' ] ) );

			$subject->forbid_caching_after_clearance();

			self::assertSame( 0, $marks );
			self::assertSame( [], ( new WP_Query( [ 'feed' => 'rss2' ] ) )->posts );

			$this->clear_post( $id );
			$subject->forbid_caching_after_clearance();

			self::assertSame( 1, $marks );
			self::assertSame( [ $id ], wp_list_pluck( ( new WP_Query( [ 'feed' => 'rss2' ] ) )->posts, 'ID' ) );
		}
	}

	/**
	 * Test verify().
	 *
	 * @param bool $verified Verified or not.
	 *
	 * @return void
	 * @dataProvider dp_test_verify
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_verify( bool $verified ): void {
		$this->prepare_content_verification( $verified );

		$subject = Mockery::mock( ProtectContent::class )->makePartial();

		if ( $verified ) {
			$time              = time();
			$uri               = '/protected-content';
			$scope             = '/protected-content';
			$session_id        = 'v1.' . str_repeat( 'a', 64 );
			$token             = str_repeat( 'b', 64 );
			$cookie            = $this->create_clearance_cookie( $token, $session_id, $scope, $time + 300 );
			$redirect_location = '';
			$expected_location = $uri;
			$_SERVER['HTTPS']  = 'on';

			FunctionMocker::replace( 'time', $time );

			$this->set_protected_property( $subject, 'request_uri', $uri );
			$this->set_protected_property( $subject, 'resource_scope', $scope );
			$_COOKIE[ self::SESSION_COOKIE_NAME ] = $session_id;
			$subject->shouldAllowMockingProtectedMethods();
			$subject->shouldReceive( 'generate_token' )->once()->andReturn( $token );
			$subject->shouldReceive( 'setcookie' )->once()->with(
				self::COOKIE_NAME,
				$cookie,
				[
					'expires'  => $time + 300,
					'path'     => '/',
					'secure'   => true,
					'httponly' => true,
					'samesite' => 'Lax',
				]
			)->andReturnTrue();

			add_filter(
				'wp_redirect',
				static function ( $location ) use ( &$redirect_location ) {
					$redirect_location = $location;

					return '';
				}
			);

			self::assertSame( '', $subject->verify() );
			self::assertSame( $expected_location, $redirect_location );
		} else {
			$subject->shouldAllowMockingProtectedMethods();

			self::assertEquals( 'The hCaptcha is invalid.', $subject->verify() );
		}
	}

	/**
	 * Test that a successful challenge requires the pre-existing session cookie.
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_verify_requires_preexisting_session_cookie(): void {
		$this->prepare_content_verification();

		$subject = Mockery::mock( ProtectContent::class )->makePartial();

		$this->set_protected_property( $subject, 'resource_scope', '/members' );
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldNotReceive( 'generate_token' );
		$subject->shouldNotReceive( 'setcookie' );

		self::assertSame(
			'Your browser session could not be established. Please try again.',
			$subject->verify()
		);
	}

	/**
	 * Test creating the independent browser session cookie.
	 *
	 * @return void
	 */
	public function test_ensure_session_cookie(): void {
		$_SERVER['HTTPS'] = 'on';

		$token   = str_repeat( 'c', 64 );
		$subject = Mockery::mock( ProtectContent::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'generate_token' )->once()->andReturn( $token );
		$subject->shouldReceive( 'setcookie' )->once()->with(
			self::SESSION_COOKIE_NAME,
			'v1.' . $token,
			[
				'expires'  => 0,
				'path'     => '/',
				'secure'   => true,
				'httponly' => true,
				'samesite' => 'Lax',
			]
		)->andReturnTrue();

		$subject->ensure_session_cookie();

		$_COOKIE[ self::SESSION_COOKIE_NAME ] = 'v1.' . $token;

		$subject->ensure_session_cookie();
	}

	/**
	 * Data provider for test_verify().
	 *
	 * @return array
	 */
	public function dp_test_verify(): array {
		return [
			[ 'not verified' => false ],
			[ 'verified' => true ],
		];
	}

	/**
	 * Test is_valid_cookie().
	 *
	 * @return void
	 */
	public function test_is_valid_cookie(): void {
		$subject = Mockery::mock( ProtectContent::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$this->set_protected_property( $subject, 'resource_scope', '/members' );

		// Malformed and legacy unbound cookies fail closed.
		$_COOKIE[ self::COOKIE_NAME ] = 'not-a-clearance';

		$subject->shouldAllowMockingProtectedMethods();
		self::assertFalse( $subject->is_valid_cookie() );

		$time = time();
		FunctionMocker::replace( 'time', $time );

		$_COOKIE[ self::COOKIE_NAME ] = $time . '|' . wp_hash( $time );

		$subject->shouldAllowMockingProtectedMethods();
		self::assertFalse( $subject->is_valid_cookie() );

		$_COOKIE[ self::COOKIE_NAME ]         = [ 'v2.invalid' ];
		$_COOKIE[ self::SESSION_COOKIE_NAME ] = 'v1.' . str_repeat( 'a', 64 );

		$subject->shouldAllowMockingProtectedMethods();
		self::assertFalse( $subject->is_valid_cookie() );

		// A valid, unexpired token works in its bound session and scope.
		$token      = str_repeat( 'b', 64 );
		$session_id = 'v1.' . str_repeat( 'a', 64 );
		$cookie     = $this->create_clearance_cookie( $token, $session_id, '/members', $time + 300 );

		$_COOKIE[ self::COOKIE_NAME ]         = $cookie;
		$_COOKIE[ self::SESSION_COOKIE_NAME ] = $session_id;

		self::assertTrue( $subject->is_valid_cookie() );

		// A structurally invalid token is rejected before its signature is checked.
		$_COOKIE[ self::COOKIE_NAME ] = str_replace( $token, str_repeat( 'g', 64 ), $cookie );
		self::assertFalse( $subject->is_valid_cookie() );

		// A well-formed but tampered token fails the stateless integrity check.
		$_COOKIE[ self::COOKIE_NAME ] = str_replace( $token, str_repeat( 'd', 64 ), $cookie );

		self::assertFalse( $subject->is_valid_cookie() );

		// Expired stateless clearance is rejected.
		$_COOKIE[ self::COOKIE_NAME ] = $this->create_clearance_cookie(
			$token,
			$session_id,
			'/members',
			$time - 1
		);

		self::assertFalse( $subject->is_valid_cookie() );

		// Even an intact signature cannot extend the fixed five-minute lifetime.
		$_COOKIE[ self::COOKIE_NAME ] = $this->create_clearance_cookie(
			$token,
			$session_id,
			'/members',
			$time + 301
		);

		self::assertFalse( $subject->is_valid_cookie() );
	}

	/**
	 * Failure to obtain entropy must not produce a clearance token.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @group process-isolation-php74
	 */
	public function test_generate_token_fails_closed_when_entropy_fails(): void {
		$subject = new ProtectContent();
		require_once dirname( __DIR__ ) . '/Stubs/ProtectContent/random_bytes.php';

		$method = $this->set_method_accessibility( $subject, 'generate_token' );
		self::assertSame( '', $method->invoke( $subject ) );
	}

	/**
	 * Test that copying the complete clearance response does not cross sessions.
	 *
	 * The session cookie is established on the earlier challenge response. A
	 * successful clearance response contains only the clearance cookie, so moving
	 * that complete response cookie set to another client lacks the binding. If
	 * both cookies are stolen, that is session theft outside this protection model.
	 *
	 * @return void
	 */
	public function test_clearance_response_cannot_be_replayed_in_another_session(): void {
		$this->prepare_content_verification();

		$time             = time();
		$token            = str_repeat( 'e', 64 );
		$session_a        = 'v1.' . str_repeat( 'a', 64 );
		$session_b        = 'v1.' . str_repeat( 'b', 64 );
		$cookie           = $this->create_clearance_cookie( $token, $session_a, '/members', $time + 300 );
		$response_cookies = [];
		$subject          = Mockery::mock( ProtectContent::class )->makePartial();

		FunctionMocker::replace( 'time', $time );
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'generate_token' )->once()->andReturn( $token );
		$subject->shouldReceive( 'setcookie' )->once()->andReturnUsing(
			static function ( string $name, string $value ) use ( &$response_cookies ): bool {
				$response_cookies[ $name ] = $value;

				return true;
			}
		);
		$this->set_protected_property( $subject, 'resource_scope', '/members' );
		$this->set_protected_property( $subject, 'request_uri', '/members' );
		$_COOKIE[ self::SESSION_COOKIE_NAME ] = $session_a;

		add_filter( 'wp_redirect', '__return_empty_string' );

		$subject->shouldAllowMockingProtectedMethods();
		self::assertSame( '', $subject->verify() );
		self::assertSame( [ self::COOKIE_NAME => $cookie ], $response_cookies );

		$_COOKIE = array_merge( $_COOKIE, $response_cookies );

		$subject->shouldAllowMockingProtectedMethods();
		self::assertTrue( $subject->is_valid_cookie() );

		// Fresh client receives the complete successful clearance response.
		$_COOKIE = $response_cookies;

		$subject->shouldAllowMockingProtectedMethods();
		self::assertFalse( $subject->is_valid_cookie() );

		// Even an independently established session cannot use session A's token.
		$_COOKIE[ self::SESSION_COOKIE_NAME ] = $session_b;

		$subject->shouldAllowMockingProtectedMethods();
		self::assertFalse( $subject->is_valid_cookie() );

		$_COOKIE[ self::SESSION_COOKIE_NAME ] = $session_a;

		$subject->shouldAllowMockingProtectedMethods();
		self::assertTrue( $subject->is_valid_cookie() );
	}

	/**
	 * Test navigation within one configured set and isolation from another set.
	 *
	 * @return void
	 */
	public function test_clearance_is_limited_to_configured_resource_set(): void {
		$session_id = 'v1.' . str_repeat( 'a', 64 );
		$cookie     = $this->create_clearance_cookie(
			str_repeat( 'f', 64 ),
			$session_id,
			'/members',
			time() + 300
		);

		update_option(
			'hcaptcha_settings',
			[
				'protect_content' => [ 'on' ],
				'protected_urls'  => "/members\n/private",
			]
		);
		hcaptcha()->init_hooks();

		$_COOKIE[ self::COOKIE_NAME ]         = $cookie;
		$_COOKIE[ self::SESSION_COOKIE_NAME ] = $session_id;

		$subject = $this->init_subject_for_uri( '/members/welcome' );

		$subject->shouldAllowMockingProtectedMethods();
		self::assertTrue( $subject->is_valid_cookie() );

		$subject = $this->init_subject_for_uri( '/members/account' );

		$subject->shouldAllowMockingProtectedMethods();
		self::assertTrue( $subject->is_valid_cookie() );

		$subject = $this->init_subject_for_uri( '/private/welcome' );

		$subject->shouldAllowMockingProtectedMethods();
		self::assertFalse( $subject->is_valid_cookie() );
	}

	/**
	 * Enable content protection for the given URL rules.
	 *
	 * @param string $rules URL rules.
	 *
	 * @return void
	 */
	private function configure_protected_urls( string $rules ): void {
		update_option(
			'hcaptcha_settings',
			[
				'protect_content' => [ 'on' ],
				'protected_urls'  => $rules,
			]
		);
		hcaptcha()->init_hooks();
	}

	/**
	 * Run assertions with a published page selected by the main WordPress query.
	 *
	 * @param string   $slug       Page slug.
	 * @param callable $assertions Assertions to run with the selected page ID.
	 *
	 * @return void
	 */
	private function with_queried_page( string $slug, callable $assertions ): void {
		$old_structure = (string) get_option( 'permalink_structure' );
		$old_query     = $GLOBALS['wp_query'] ?? null;

		try {
			$this->set_permalink_structure( '/%postname%/' );
			$page_id = $this->factory()->post->create(
				[
					'post_type'   => 'page',
					'post_status' => 'publish',
					'post_name'   => $slug,
				]
			);
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$GLOBALS['wp_query'] = new WP_Query( [ 'page_id' => $page_id ] );

			self::assertTrue( is_singular( 'page' ) );
			self::assertSame( $page_id, get_queried_object_id() );
			$assertions( $page_id );
		} finally {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$GLOBALS['wp_query'] = $old_query;
			$this->set_permalink_structure( $old_structure );
		}
	}

	/**
	 * Create a signed clearance test fixture.
	 *
	 * @param string $token      Random clearance token.
	 * @param string $session_id Browser session ID.
	 * @param string $scope      Resource scope.
	 * @param int    $expires    Expiration timestamp.
	 *
	 * @return string
	 */
	private function create_clearance_cookie( string $token, string $session_id, string $scope, int $expires ): string {
		$key     = wp_salt();
		$payload = implode(
			'.',
			[
				'v3',
				(string) $expires,
				$token,
				hash_hmac( 'sha256', 'session|' . $session_id, $key ),
				hash_hmac( 'sha256', 'scope|' . $scope, $key ),
			]
		);

		$site = get_current_blog_id() . '|' . untrailingslashit( set_url_scheme( home_url(), 'https' ) );

		return $payload . '.' . hash_hmac( 'sha256', 'clearance|' . $site . '|' . $payload, $key );
	}

	/**
	 * Initialize a subject for a protected request URI.
	 *
	 * @param string $uri Request URI.
	 *
	 * @return ProtectContent|Mockery\MockInterface
	 */
	private function init_subject_for_uri( string $uri ): ProtectContent {
		$_SERVER['REQUEST_URI'] = $uri;

		$subject = Mockery::mock( ProtectContent::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->init();

		return $subject;
	}

	/**
	 * Test show_protection_page().
	 *
	 * @return void
	 * @noinspection ES6ConvertVarToLetConst
	 */
	public function test_show_protection_page(): void {
		global $wp_scripts, $wp_styles;

		$current_version = HCAPTCHA_VERSION;

		// Clean all scripts and styles left registered in other tests.

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
		$wp_scripts = new WP_Scripts();
		$wp_styles  = new WP_Styles();
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited

		$wp_hooks_version = $wp_scripts->registered['wp-hooks']->ver;

		$hcap_form = $this->get_hcap_form(
			[
				'action' => 'hcaptcha_protect_content',
				'name'   => 'hcaptcha_protect_content_nonce',
				'force'  => true,
				'theme'  => 'auto',
				'size'   => 'normal',
				'id'     => [
					'source'  => [ 'hCaptcha for WP' ],
					'form_id' => 'protect',
				],
			]
		);

		ob_start();
		hcaptcha()->print_inline_styles();
		$hcaptcha_styles = (string) ob_get_clean();

		// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript
		$expected = <<<HTML
		<html lang="en-US" dir="ltr">
		<head>
			<title>Content Protection</title>
			<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
			<meta http-equiv="X-UA-Compatible" content="IE=Edge">
			<meta name="robots" content="noindex,nofollow">
			<meta name="viewport" content="width=device-width,initial-scale=1">
			<meta http-equiv="refresh" content="300">
			<style>
				<style>
*{box-sizing:border-box;margin:0;padding:0}html{line-height:1.15;-webkit-text-size-adjust:100%;color:#5c6f8a;font-family:system-ui,-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica Neue,Arial,Noto Sans,sans-serif,Apple Color Emoji,Segoe UI Emoji,Segoe UI Symbol,Noto Color Emoji}body{display:flex;flex-direction:column;height:100vh;min-height:100vh;margin-top:0;margin-bottom:0}.main-content{margin:8rem auto;max-width:60rem;padding-left:1.5rem}@media (width <=720px){.main-content{margin-top:4rem}}.h2{font-size:1.5rem;font-weight:500;line-height:2.25rem}@media (width <=720px){.h2{font-size:1.25rem;line-height:1.5rem}}body.theme-dark{background-color:#1b1b1d;color:#e3e3e3}body.theme-dark a{color:#00bcb7}body.theme-dark a:hover{color:#00bcb7;text-decoration:underline}body.theme-dark .footer-inner{border-top:1px solid #e3e3e3}body.theme-light{background-color:#fff;color:#5c6f8a}body.theme-light a{color:#0075ab}body.theme-light a:hover{color:#0075ab;text-decoration:underline}body.theme-light .footer-inner{border-top:1px solid #5c6f8a}a{background-color:#fff0;color:#0075ab;text-decoration:none;transition:color .15s ease}a:hover{color:#0075ab;text-decoration:underline}.main-content{margin:8rem auto;max-width:60rem;padding-left:1.5rem;padding-right:1.5rem;width:100%}.spacer{margin:2rem 0}.spacer-top{margin-top:2rem}.spacer-bottom{margin-bottom:2rem}@media (width <=720px){.main-content{margin-top:4rem}}.main-wrapper{align-items:center;display:flex;flex:1;flex-direction:column}.h1{font-size:2.5rem;font-weight:500;line-height:3.75rem}.h2{font-weight:500}.core-msg,.h2{font-size:1.5rem;line-height:2.25rem}.core-msg{font-weight:400}@media (width <=720px){.h1{font-size:1.5rem;line-height:1.75rem}.h2{font-size:1.25rem}.core-msg,.h2{line-height:1.5rem}.core-msg{font-size:1rem}}.text-center{text-align:center}.footer{font-size:.75rem;line-height:1.125rem;margin:0 auto;max-width:60rem;padding-left:1.5rem;padding-right:1.5rem;width:100%}.footer-inner{border-top:1px solid #5c6f8a;padding-bottom:1rem;padding-top:1rem}.clearfix:after{clear:both;content:"";display:table}.footer-text{margin-bottom:.5rem}.core-msg,.zone-name-title{overflow-wrap:break-word}@media (width <=720px){.zone-name-title{margin-bottom:1rem}}@media (prefers-color-scheme:dark){body{background-color:#1b1b1d;color:#e3e3e3}body a{color:#00bcb7}body a:hover{color:#00bcb7;text-decoration:underline}.footer-inner{border-top:1px solid #e3e3e3}}.main-content .h-captcha{margin-bottom:0}#hcaptcha-submit{display:none}
</style>
$hcaptcha_styles			</style>
					</head>
		<body>
		<div class="main-wrapper" role="main">
			<div class="main-content">
				<h1 class="zone-name-title h1">
					test.test				</h1>

				<p class="h2 spacer-bottom">
					Verifying you are human. This may take a few seconds.				</p>

				<form method="post" action="">
				$hcap_form				<p id="hcaptcha-error"></p>
				<input type="submit" id="hcaptcha-submit" value="Submit">
				</form>

				<div class="core-msg spacer spacer-top">
					test.test needs to review the security of your connection before proceeding.				</div>
			</div>
		</div>
		<div class="footer text-center" role="contentinfo">
			<div class="footer-inner">
				<div class="clearfix footer-text">
					<div>
						The hCaptcha plugin					</div>
				</div>
				<div>
					Privacy and security by <a href="https://www.hcaptcha.com/?r=wp&amp;utm_source=wordpress&amp;utm_medium=wpplugin&amp;utm_campaign=sk" target="_blank" rel="noopener noreferrer">hCaptcha</a>				</div>
			</div>
		</div>
		<script>
			document.addEventListener( 'hCaptchaLoaded', function() {
				if ( document.getElementById( 'hcaptcha-error' ).innerText.length === 0 ) {
					document.getElementById( 'hcaptcha-submit' ).click();
				}
			} );
		</script>
HTML;

		$expected .= "\n";

		if ( version_compare( $GLOBALS['wp_version'], '7.0-RC1', '>=' ) ) {
			$expected .= <<<'HTML'
		<script>
var HCaptchaMainObject = {"params":"{\"sitekey\":\"10000000-ffff-ffff-ffff-000000000001\",\"theme\":\"\",\"size\":\"\",\"hl\":\"en\"}"};
</script>
HTML;
		} else {
			$expected .= <<<'HTML'
		<script type="text/javascript">
/* <![CDATA[ */
var HCaptchaMainObject = {"params":"{\"sitekey\":\"10000000-ffff-ffff-ffff-000000000001\",\"theme\":\"\",\"size\":\"\",\"hl\":\"en\"}"};
/* ]]> */
</script>
HTML;
		}

		$expected .= "\n";

		$expected .= <<<'HTML'
<script>
(()=>{'use strict';let loaded=!1,scrolled=!1,timerId;function load(){if(loaded){return}
loaded=!0;clearTimeout(timerId);window.removeEventListener('touchstart',load);document.body.removeEventListener('mouseenter',load);document.body.removeEventListener('click',load);window.removeEventListener('keydown',load);window.removeEventListener('scroll',scrollHandler);const t=document.getElementsByTagName('script')[0];const s=document.createElement('script');s.type='text/javascript';s.id='hcaptcha-api';const scriptArgs={"src":"https://js.hcaptcha.com/1/api.js?onload=hCaptchaOnLoad\u0026render=explicit"};for(const[key,value]of Object.entries(scriptArgs)){if('data'===key){for(const[dataKey,dataValue]of Object.entries(value)){s.setAttribute('data-'+dataKey,dataValue)}
continue}
s[key]=value}
s.async=!0;t.parentNode.insertBefore(s,t)}
function scrollHandler(){if(!scrolled){scrolled=!0;return}
load()}
document.addEventListener('hCaptchaBeforeAPI',function(){const delay=-100;if(delay>=0){timerId=setTimeout(load,delay)}
const options={passive:!0};window.addEventListener('touchstart',load,options);document.body.addEventListener('mouseenter',load);document.body.addEventListener('click',load);window.addEventListener('keydown',load);window.addEventListener('scroll',scrollHandler,options)})})()
</script>
HTML;

		$expected .= "\n";

		if ( version_compare( $GLOBALS['wp_version'], '7.0-RC1', '>=' ) ) {
			$expected .= <<<HTML
<script id="wp-hooks-js" src="http://test.test/wp-includes/js/dist/hooks.min.js?ver=$wp_hooks_version"></script>
<script id="hcaptcha-js" src="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/js/apps/hcaptcha.js?ver=$current_version"></script>
		</body>
		</html>
		
HTML;
		} else {
			$expected .= <<<HTML
<script type="text/javascript" src="http://test.test/wp-includes/js/dist/hooks.min.js?ver=$wp_hooks_version" id="wp-hooks-js"></script>
<script type="text/javascript" src="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/js/apps/hcaptcha.js?ver=$current_version" id="hcaptcha-js"></script>
		</body>
		</html>
		
HTML;
		}

		// phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedScript

		$expected = str_replace( 'http://test.test', home_url(), $expected );

		$subject = Mockery::mock( ProtectContent::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'exit' )->once();

		ob_start();

		$subject->show_protection_page();

		$actual = ob_get_clean();
		// WordPress 7.2 changes the order of these anchor attributes.
		$actual = str_replace( 'rel="noopener noreferrer" target="_blank"', 'target="_blank" rel="noopener noreferrer"', $actual );
		self::assertSame( $expected, $actual );
	}

	/**
	 * Prepare a submission from the content protection renderer.
	 *
	 * @param bool $verified Remote challenge result.
	 */
	private function prepare_content_verification( bool $verified = true ): void {
		$this->prepare_verify_post( 'hcaptcha_protect_content_nonce', 'hcaptcha_protect_content', $verified );

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ hcaptcha()->settings()->get_plugin_name() ],
				'form_id' => 'protect',
			]
		);
	}

	/**
	 * Test add_hcaptcha().
	 *
	 * @return void
	 */
	public function est_add_hcaptcha(): void {
		$form_id   = 'protect';
		$hcap_form = $this->get_hcap_form(
			[
				'action' => 'hcaptcha_password_protected',
				'name'   => 'hcaptcha_password_protected_nonce',
				'id'     => [
					'source'  => [ 'password-protected/password-protected.php' ],
					'form_id' => $form_id,
				],
			]
		);

		$subject = new Protect();

		ob_start();

		$subject->add_hcaptcha();

		self::assertSame( $hcap_form, ob_get_clean() );
	}

	/** A matching session and path on a different site must not be sufficient. */
	public function test_clearance_site_context(): void {
		$subject = Mockery::mock( ProtectContent::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$this->set_protected_property( $subject, 'resource_scope', '/' );

		$session                              = 'v1.' . str_repeat( 'a', 64 );
		$_COOKIE[ self::SESSION_COOKIE_NAME ] = $session;
		$_COOKIE[ self::COOKIE_NAME ]         = $this->create_clearance_cookie( str_repeat( 'b', 64 ), $session, '/', time() + 300 );
		self::assertTrue( $subject->is_valid_cookie() );

		$other = static function () {
			return 'https://other.example.org/';
		};
		add_filter( 'option_home', $other );
		self::assertFalse( $subject->is_valid_cookie() );
		remove_filter( 'option_home', $other );
		self::assertTrue( $subject->is_valid_cookie() );

		$blog = get_current_blog_id();
		try {
			$GLOBALS['blog_id'] = $blog + 1; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate a sibling with the same mapped domain.
			self::assertFalse( $subject->is_valid_cookie() );
		} finally {
			$GLOBALS['blog_id'] = $blog; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the test site.
		}
	}

	/** Multilingual plugins add the current language to the home URL. Its scheme follows the request. */
	public function test_language_of_visitor(): void {
		$post = $this->factory()->post->create();

		$this->configure_protected_urls( get_permalink( $post ) );

		$subject = new ProtectContent();
		$subject->init();
		$subject->build_index();
		$this->clear_post( $post );

		self::assertTrue( $this->is_index_used( $subject ) );
		self::assertFalse( $subject->is_hidden_object( get_post( $post ) ) );

		$_SERVER['HTTPS'] = 'on';

		add_filter(
			'home_url',
			static function ( $url, $path ) {
				return $path ? $url : $url . '/de/';
			},
			10,
			2
		);

		self::assertSame( 'https', wp_parse_url( home_url(), PHP_URL_SCHEME ) );
		self::assertTrue( $this->is_index_used( $subject ) );
		self::assertFalse( $subject->is_hidden_object( get_post( $post ) ) );
	}

	/** Filter the public Beaver Builder search loop without affecting other AJAX callers. */
	public function test_beaver_search(): void {
		$hidden = $this->factory()->post->create_and_get();
		$public = $this->factory()->post->create_and_get();
		$this->configure_protected_urls( get_permalink( $hidden ) );
		$subject = new ProtectContent();
		$subject->init();
		add_filter( 'wp_doing_ajax', '__return_true' );
		$posts = [ $hidden, $public ];
		$query = new WP_Query();
		self::assertSame( [ $public ], $subject->protect_listed_posts( $posts, $query ) );

		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'subscriber' ] ) );
		self::assertSame( [ $public ], $subject->protect_listed_posts( $posts, $query ) );
		wp_set_current_user( 0 );

		add_action(
			'wp_ajax_nopriv_fl_search_query',
			static function () use ( $subject, $posts, $query, $public ) {
				self::assertSame( [ $public ], $subject->protect_listed_posts( $posts, $query ) );
			}
		);
		do_action( 'wp_ajax_nopriv_fl_search_query' );
	}

	/** The legacy get_pages filter receives the same list on a cache hit. */
	public function test_legacy_pages(): void {
		$hidden = $this->factory()->post->create_and_get( [ 'post_type' => 'page' ] );
		$public = $this->factory()->post->create_and_get( [ 'post_type' => 'page' ] );
		$this->configure_protected_urls( get_permalink( $hidden ) );
		( new ProtectContent() )->init();
		$pages = [ $hidden, $public ];
		self::assertSame( [ $public ], apply_filters( 'get_pages', $pages, [] ) );
		self::assertSame( [ $public ], apply_filters( 'get_pages', $pages, [] ) );
		self::assertNotContains( $hidden->ID, wp_list_pluck( get_pages(), 'ID' ) );
		$this->clear_post( $hidden->ID );
		self::assertSame( $pages, apply_filters( 'get_pages', $pages, [] ) );
		self::assertContains( $hidden->ID, wp_list_pluck( get_pages(), 'ID' ) );
	}

	/**
	 * Give the test visitor a clearance for this exact permalink.
	 *
	 * @param int $id Post ID.
	 */
	private function clear_post( int $id ): void {
		$session                              = 'v1.' . str_repeat( 'a', 64 );
		$_COOKIE[ self::SESSION_COOKIE_NAME ] = $session;
		$_COOKIE[ self::COOKIE_NAME ]         = $this->create_clearance_cookie( str_repeat( 'b', 64 ), $session, get_permalink( $id ), time() + 300 );
	}

	/** Stored titles must follow the target on both menu rendering paths. */
	public function test_saved_navigation(): void {
		$id  = $this->factory()->post->create();
		$url = get_permalink( $id );
		$this->configure_protected_urls( $url );
		( new ProtectContent() )->init();
		$item   = (object) [
			'type'      => 'post_type',
			'object_id' => $id,
			'url'       => $url,
		];
		$public = (object) [ 'url' => 'https://other.example.org/' ];
		$block  = [ 'attrs' => [ 'url' => $url ] ];
		self::assertSame( [ $public ], apply_filters( 'wp_get_nav_menu_items', [ $item, $public ], null, [] ) );
		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Native dynamic block hook.
		self::assertSame( '', apply_filters( 'render_block_core/navigation-link', 'Saved', $block ) );
		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Native dynamic block hook.
		self::assertSame( '', apply_filters( 'render_block_core/navigation-submenu', 'Saved', $block ) );

		$this->clear_post( $id );
		self::assertSame( [ $item ], apply_filters( 'wp_get_nav_menu_items', [ $item ], null, [] ) );
		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Native dynamic block hook.
		self::assertSame( 'Saved', apply_filters( 'render_block_core/navigation-link', 'Saved', $block ) );
	}

	/**
	 * A value lost in a callback of another plugin must be treated as an empty one.
	 *
	 * @param string $hook  Filter name.
	 * @param mixed  $lost  Value returned by the callback of another plugin.
	 * @param mixed  $value Empty value of the filter.
	 * @param array  $args  Other arguments of the filter.
	 *
	 * @return void
	 * @dataProvider dp_test_lost_filter_value
	 */
	public function test_lost_filter_value( string $hook, $lost, $value, array $args = [] ): void {
		$args = array_map(
			function ( $arg ) {
				if ( 'post' === $arg ) {
					return $this->factory()->post->create_and_get();
				}

				if ( 'course' === $arg ) {
					return new class() {
						/** The course is not a post. */
						public function get_id(): int {
							return 0;
						}
					};
				}

				return 'query' === $arg ? new WP_Query( [ 's' => 'text' ] ) : $arg;
			},
			$args
		);

		$this->configure_protected_urls( '/hidden/' );

		$subject = new ProtectContent();
		$subject->init();

		// The hook of XML-RPC requests only.
		add_filter( 'xmlrpc_methods', [ $subject, 'protect_ping_methods' ], PHP_INT_MAX );

		self::assertSame( apply_filters( $hook, $value, ...$args ), apply_filters( $hook, $lost, ...$args ) );
	}

	/**
	 * Data provider for test_lost_filter_value().
	 *
	 * @return array
	 */
	public function dp_test_lost_filter_value(): array {
		return [
			'pages'            => [ 'get_pages', null, [], [ [] ] ],
			'no pages'         => [ 'get_pages', false, [], [ [] ] ],
			'menu items'       => [ 'wp_get_nav_menu_items', null, [], [ null, [] ] ],
			'no menu items'    => [ 'wp_get_nav_menu_items', false, [], [ null, [] ] ],
			'navigation link'  => [ 'render_block_core/navigation-link', null, '', [ [ 'attrs' => [] ] ] ],
			'search'           => [ 'posts_where', null, '', [ 'query' ] ],
			'archives'         => [ 'getarchives_where', null, '', [ [] ] ],
			'adjacent post'    => [ 'get_previous_post_where', null, '', [ false, '', 'category', 'post' ] ],
			'related products' => [ 'woocommerce_related_products', null, [], [ 1, [] ] ],
			'no products'      => [ 'woocommerce_related_products', false, [], [ 1, [] ] ],
			'live search'      => [ 'fusion_live_search_query_args', null, [] ],
			'load more'        => [ 'eael/load_more/prepare_query', null, [] ],
			'course details'   => [ 'tutor_course_additional_info', null, [], [ null ] ],
			'course list item' => [ 'learn-press/layout/list-courses/item/section/bottom/end', null, [], [ 'course' ] ],
			'XML-RPC methods'  => [ 'xmlrpc_methods', null, [] ],
		];
	}

	/** Menus are on every page, so a post must not be looked for by the address of every link. */
	public function test_links_of_menu(): void {
		global $wp_rewrite;

		$structure = $wp_rewrite->permalink_structure;

		$wp_rewrite->set_permalink_structure( '/%postname%/' );

		try {
			$hidden   = $this->factory()->post->create_and_get( [ 'post_name' => 'hidden' ] );
			$public   = $this->factory()->post->create_and_get( [ 'post_name' => 'public' ] );
			$get_item = static function ( string $url, int $id = 0 ): object {
				return (object) array_filter(
					[
						'type'      => $id ? 'post_type' : 'custom',
						'object_id' => $id,
						'url'       => $url,
					]
				);
			};
			$visible  = [
				$get_item( get_permalink( $public ), $public->ID ),
				$get_item( get_permalink( $public ) ),
				$get_item( '/public/' ),
				$get_item( '#' ),
				$get_item( 'https://other.example.org/hidden/' ),
			];
			$closed   = [
				$get_item( get_permalink( $hidden ), $hidden->ID ),
				$get_item( get_permalink( $public ), $hidden->ID ),
				$get_item( get_permalink( $hidden ), $public->ID ),
				$get_item( get_permalink( $hidden ) ),
				$get_item( '/hidden/' ),
			];
			$with_id  = $get_item( home_url( '/?p=' . $hidden->ID ) );
			$searches = 0;

			$this->configure_protected_urls( '/hidden/' );
			( new ProtectContent() )->init();
			add_filter(
				'url_to_postid',
				static function ( $url ) use ( &$searches ) {
					++$searches;

					return $url;
				}
			);

			self::assertSame( $visible, apply_filters( 'wp_get_nav_menu_items', array_merge( $visible, $closed ), null, [] ) );
			self::assertSame( 0, $searches );
			self::assertSame( [], apply_filters( 'wp_get_nav_menu_items', [ $with_id ], null, [] ) );
			self::assertSame( 1, $searches );

			wp_set_current_user( $this->factory()->user->create( [ 'role' => 'administrator' ] ) );
			$all = array_merge( $visible, $closed, [ $with_id ] );
			self::assertSame( $all, apply_filters( 'wp_get_nav_menu_items', $all, null, [] ) );
		} finally {
			$wp_rewrite->set_permalink_structure( $structure );
		}
	}

	/** A query string must not change the protected Yoast indexable. */
	public function test_yoast_head(): void {
		$id    = $this->factory()->post->create();
		$other = $this->factory()->post->create();
		$this->configure_protected_urls( get_permalink( $id ) );
		$subject = new ProtectContent();
		$subject->init();
		$request = new WP_REST_Request( 'GET', '/yoast/v1/get_head' );
		$request->set_param( 'url', get_permalink( $other ) );
		self::assertNull( $subject->protect_yoast_head( null, $request, $request->get_route() ) );
		$request->set_param( 'url', add_query_arg( 'ref', 'test', get_permalink( $id ) ) );
		self::assertWPError( $subject->protect_yoast_head( null, $request, $request->get_route() ) );
		$this->clear_post( $id );
		self::assertNull( $subject->protect_yoast_head( null, $request, $request->get_route() ) );
	}

	/** Both native ping methods must gate the actual target before querying comments. */
	public function test_xmlrpc_pings(): void {
		global $wp_xmlrpc_server;

		$id  = $this->factory()->post->create();
		$url = get_permalink( $id );
		$this->configure_protected_urls( $url );
		$subject = new ProtectContent();
		$subject->init();
		$methods = $subject->protect_ping_methods(
			[
				'pingback.extensions.getPingbacks' => 'this:pingback_extensions_getPingbacks',
				'mt.getTrackbackPings'             => 'this:mt_getTrackbackPings',
			]
		);
		self::assertSame( [], $subject->protect_ping_methods( [] ) );
		$previous         = $wp_xmlrpc_server;
		$wp_xmlrpc_server = Mockery::mock(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate the native IXR server.
		$wp_xmlrpc_server->shouldReceive( 'pingback_extensions_getPingbacks' )->once()->with( $url )->andReturn( [ 'ping' ] );
		$wp_xmlrpc_server->shouldReceive( 'mt_getTrackbackPings' )->once()->with( $id )->andReturn( [ 'trackback' ] );

		try {
			self::assertSame( [], $methods['pingback.extensions.getPingbacks']( $url ) );
			self::assertSame( [], $methods['mt.getTrackbackPings']( $id ) );
			$this->clear_post( $id );
			self::assertSame( [ 'ping' ], $methods['pingback.extensions.getPingbacks']( $url ) );
			self::assertSame( [ 'trackback' ], $methods['mt.getTrackbackPings']( $id ) );
		} finally {
			$wp_xmlrpc_server = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate the native IXR server.
		}
	}

	/** Skip a hidden neighbor in both directions and vary cached results by clearance. */
	public function test_adjacent_visibility(): void {
		global $post;

		$previous = $post;
		$first    = $this->factory()->post->create_and_get( [ 'post_date' => '2023-02-01 10:00:00' ] );
		$hidden   = $this->factory()->post->create_and_get( [ 'post_date' => '2023-02-02 10:00:00' ] );
		$last     = $this->factory()->post->create_and_get( [ 'post_date' => '2023-02-03 10:00:00' ] );
		$this->configure_protected_urls( get_permalink( $hidden ) );
		$subject = new ProtectContent();
		$subject->init();

		try {
			$post = $first; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Set the loop post.
			self::assertSame( $last->ID, get_next_post()->ID );
			$subject->build_index();
			$post = $last; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Set the loop post.
			self::assertSame( $first->ID, get_previous_post()->ID );
			$this->clear_post( $hidden->ID );
			self::assertSame( $hidden->ID, get_previous_post()->ID );
		} finally {
			$post = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the loop post.
		}
	}

	/** Archive counts and links must reflect the same set of posts. */
	public function test_archive_visibility(): void {
		$id = $this->factory()->post->create(
			[
				'post_title' => 'Private archive entry',
				'post_date'  => '2021-06-10 10:00:00',
			]
		);
		$this->factory()->post->create(
			[
				'post_title' => 'Visible archive entry',
				'post_date'  => '2021-06-12 10:00:00',
			]
		);
		$this->configure_protected_urls( get_permalink( $id ) );
		$subject = new ProtectContent();
		$subject->init();
		$subject->build_index();
		$links  = 'type=postbypost&echo=0';
		$months = 'type=monthly&show_post_count=1&echo=0';
		self::assertStringContainsString( 'Visible archive entry', wp_get_archives( $links ) );
		self::assertStringNotContainsString( 'Private archive entry', wp_get_archives( $links ) );
		self::assertStringContainsString( '(1)', wp_get_archives( $months ) );
		$this->clear_post( $id );
		self::assertStringContainsString( 'Private archive entry', wp_get_archives( $links ) );
		self::assertStringContainsString( '(2)', wp_get_archives( $months ) );
	}

	/** The first page must fill up with visible results, with corresponding totals. */
	public function test_search_totals(): void {
		$visible = $this->factory()->post->create( [ 'post_title' => 'Visible matchsearch' ] );
		$hidden  = $this->factory()->post->create( [ 'post_title' => 'Hidden matchsearch' ] );
		$this->configure_protected_urls( get_permalink( $hidden ) );
		$subject = new ProtectContent();
		$subject->init();
		$args = [
			's'              => 'matchsearch',
			'posts_per_page' => 1,
			'orderby'        => 'ID',
		];

		foreach ( [ false, true ] as $indexed ) {
			if ( $indexed ) {
				$subject->build_index();
			}
			$query = new WP_Query( $args );
			self::assertSame( [ $visible ], wp_list_pluck( $query->posts, 'ID' ) );
			self::assertSame( 1, $query->found_posts );
			self::assertSame( 1, $query->max_num_pages );
		}

		$this->clear_post( $hidden );
		$query = new WP_Query( $args );
		self::assertSame( 2, $query->found_posts );
		self::assertSame( 2, $query->max_num_pages );
	}

	/** Filters on the candidate IDs can start another search that still needs protection. */
	public function test_search_candidate_filters(): void {
		$public = $this->factory()->post->create( [ 'post_title' => 'Outerneedle' ] );
		$hidden = $this->factory()->post->create( [ 'post_title' => 'Innerneedle' ] );
		$this->configure_protected_urls( get_permalink( $hidden ) );
		$subject = new ProtectContent();
		$subject->init();

		$nested = null;
		add_filter(
			'posts_where',
			static function ( $where, WP_Query $query ) use ( &$nested ) {
				if ( 'ids' === $query->get( 'fields' ) && 'Outerneedle' === $query->get( 's' ) ) {
					$nested = ( new WP_Query(
						[
							's'      => 'Innerneedle',
							'fields' => 'ids',
						]
					) )->posts;
				}

				return $where;
			},
			10,
			2
		);

		$query = new WP_Query( [ 's' => 'Outerneedle' ] );
		self::assertSame( [ $public ], wp_list_pluck( $query->posts, 'ID' ) );
		self::assertSame( [], $nested );
	}

	/**
	 * Users find by a search on the site everything they can open: other post types, and posts they can edit.
	 */
	public function test_search_of_users_and_types(): void {
		register_post_type(
			'hcap_faq',
			[
				'public'              => false,
				'exclude_from_search' => false,
			]
		);

		$title  = [ 'post_title' => 'Siteneedle' ];
		$public = $this->factory()->post->create( $title );
		$hidden = $this->factory()->post->create( $title );
		$faq    = $this->factory()->post->create( [ 'post_type' => 'hcap_faq' ] + $title );

		$this->configure_protected_urls( get_permalink( $hidden ) );

		$subject = new ProtectContent();
		$subject->init();

		$search = static function ( array $args = [] ): array {
			$query = new WP_Query(
				$args + [
					's'       => 'Siteneedle',
					'orderby' => 'ID',
					'order'   => 'ASC',
				]
			);

			self::assertSame( count( $query->posts ), $query->found_posts );

			return wp_list_pluck( $query->posts, 'ID' );
		};

		try {
			foreach ( [ false, true ] as $indexed ) {
				if ( $indexed ) {
					$subject->build_index();
				}

				wp_set_current_user( 0 );
				self::assertSame( [ $public, $faq ], $search() );
				self::assertSame( [ $faq ], $search( [ 'post_type' => 'hcap_faq' ] ) );
				self::assertSame( [ $public ], $search( [ 'post_type' => [ 'post', 'page' ] ] ) );

				foreach ( [ 'editor', 'administrator' ] as $role ) {
					wp_set_current_user( $this->factory()->user->create( [ 'role' => $role ] ) );
					self::assertSame( [ $public, $hidden, $faq ], $search() );
					self::assertSame( [ $public, $hidden ], $search( [ 'post_type' => 'post' ] ) );
				}
			}
		} finally {
			unregister_post_type( 'hcap_faq' );
		}
	}

	/** Store API review queries use the same domain for rows and the fallback count. */
	public function test_store_review_totals(): void {
		$hidden = $this->factory()->post->create();
		$public = $this->factory()->post->create();
		foreach ( [ $hidden, $public ] as $id ) {
			$this->factory()->comment->create(
				[
					'comment_post_ID'  => $id,
					'comment_type'     => 'review',
					'comment_approved' => 1,
				]
			);
		}
		$this->configure_protected_urls( get_permalink( $hidden ) );
		$subject = new ProtectContent();
		$subject->init();
		$subject->init_rest_hooks();
		$args  = [
			'type'          => 'review',
			'status'        => 'approve',
			'no_found_rows' => false,
			'cache_domain'  => 'wc_store_api_product_reviews_',
		];
		$count = [ 'count' => true ] + $args;
		foreach ( [ false, true ] as $indexed ) {
			if ( $indexed ) {
				$subject->build_index();
			}
			$query = new \WP_Comment_Query( [ 'number' => 1 ] + $args );
			self::assertSame( 1, (int) $query->found_comments );
			self::assertSame( 1, (int) $query->max_num_pages );
			self::assertSame( $public, (int) $query->comments[0]->comment_post_ID );
			self::assertSame( 1, (int) get_comments( $count ) );
			self::assertSame( 0, (int) get_comments( [ 'post__in' => [ $hidden ] ] + $count ) );
		}
		$this->clear_post( $hidden );
		self::assertSame( 2, (int) get_comments( $count ) );
	}

	/** A cleared visitor must still see the original cached card IDs. */
	public function test_product_cards(): void {
		$id     = $this->factory()->post->create();
		$public = $this->factory()->post->create();
		$this->configure_protected_urls( get_permalink( $id ) );
		( new ProtectContent() )->init();
		$cached = (object) [
			'ids'      => [ $id, $public ],
			'total'    => 2,
			'per_page' => 2,
		];
		$cards  = apply_filters( 'woocommerce_shortcode_products_query_results', $cached, null );
		self::assertSame( [ $public ], $cards->ids );
		self::assertSame( 1, $cards->total );
		self::assertSame( [ $public ], apply_filters( 'woocommerce_related_products', $cached->ids, 0, [] ) );
		self::assertSame( [ $id, $public ], $cached->ids );

		$this->clear_post( $id );
		self::assertSame( $cached, apply_filters( 'woocommerce_shortcode_products_query_results', $cached, null ) );
		self::assertSame( $cached->ids, apply_filters( 'woocommerce_related_products', $cached->ids, 0, [] ) );
	}

	/** Check both Store namespaces, the ID query and the final serialized product. */
	public function test_store_products(): void {
		$registered = post_type_exists( 'product' );
		if ( ! $registered ) {
			register_post_type( 'product', [ 'public' => true ] );
		}

		try {
			$id     = $this->factory()->post->create( [ 'post_type' => 'product' ] );
			$public = $this->factory()->post->create( [ 'post_type' => 'product' ] );
			$this->configure_protected_urls( get_permalink( $id ) );
			$subject = new ProtectContent();
			$subject->init();
			$request = new WP_REST_Request( 'GET', '/wc/store/v1/products' );
			$subject->protect_store_request( null, $request, $request->get_route() );
			foreach ( [ false, true ] as $indexed ) {
				if ( $indexed ) {
					$subject->build_index();
				}
				$query = new WP_Query(
					[
						'post_type' => 'product',
						'fields'    => 'ids',
					]
				);
				self::assertSame( [ $public ], $query->posts );
				self::assertSame( 1, $query->found_posts );
			}

			$item     = [
				'id'          => $id,
				'description' => 'Protected body',
			];
			$open     = [ 'id' => $public ];
			$response = new WP_REST_Response( [ $item, $open ] );
			self::assertSame( [ $open ], $subject->protect_store_response( $response, [], $request )->get_data() );

			$response = new WP_REST_Response( $item );
			foreach ( [ '/wc/store/products/(?P<id>[\d]+)', '/wc/store/v1/products/(?P<slug>[\S]+)' ] as $route ) {
				$subject->protect_store_request( null, $request, $route );
				self::assertWPError( $subject->protect_store_response( $response, [], $request ) );
			}
			$this->clear_post( $id );
			$subject->protect_store_request( null, $request, $route );
			self::assertSame( $response, $subject->protect_store_response( $response, [], $request ) );
		} finally {
			if ( ! $registered ) {
				unregister_post_type( 'product' );
			}
		}
	}

	/**
	 * Load More must run the listing filter even for a request for IDs.
	 */
	public function test_load_more_ids(): void {
		$id = $this->factory()->post->create();
		$this->configure_protected_urls( get_permalink( $id ) );
		( new ProtectContent() )->init();

		$prepared = apply_filters(
			'eael/load_more/prepare_query', // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Native hook.
			[
				'args' => [
					'fields' => 'ids',
					'p'      => $id,
				],
			]
		);

		self::assertSame( [], ( new WP_Query( $prepared['args'] ) )->posts );
	}

	/**
	 * Yoast accepts the public home even when WordPress runs on a separate host.
	 */
	public function test_split_host_home(): void {
		update_option( 'home', 'https://public.example.org' );
		$this->configure_protected_urls( home_url( '/' ) );
		$subject = new ProtectContent();
		$subject->init();

		$request = new WP_REST_Request( 'GET', '/yoast/v1/get_head' );
		$request->set_param( 'url', home_url( '/' ) );

		self::assertWPError( $subject->protect_yoast_head( null, $request, $request->get_route() ) );
	}

	/**
	 * REST term lists and items use the same archive clearance.
	 */
	public function test_rest_term_description(): void {
		$term = $this->factory()->category->create_and_get();
		$this->configure_protected_urls( get_term_link( $term ) );
		$subject = new ProtectContent();
		$subject->init();
		$subject->init_rest_hooks();
		$response = new WP_REST_Response( [ 'description' => 'Term summary' ] );

		apply_filters( 'rest_prepare_category', $response, $term, new WP_REST_Request() );

		self::assertSame( '', $response->data['description'] );
	}

	/**
	 * REST responses about protected archives contain only what a link to them shows.
	 */
	public function test_rest_archive_text(): void {
		$this->set_permalink_structure( '/%postname%/' );
		create_initial_taxonomies();
		register_post_type(
			'hcap_film',
			[
				'public'       => true,
				'show_in_rest' => true,
				'has_archive'  => 'films',
				'taxonomies'   => [ 'category' ],
			]
		);
		flush_rewrite_rules();

		$term = self::factory()->category->create(
			[
				'slug'        => 'premium',
				'description' => 'Archive text',
			]
		);
		$user = self::factory()->user->create(
			[
				'role'          => 'author',
				'user_nicename' => 'jane',
				'description'   => 'Archive text',
			]
		);

		self::factory()->post->create( [ 'post_author' => $user ] );

		$routes = [
			'/wp/v2/categories/' . $term => 'category',
			'/wp/v2/users/' . $user      => 'user',
			'/wp/v2/types/hcap_film'     => 'type',
		];

		foreach ( $routes as $type ) {
			register_rest_field( $type, 'yoast_head', [ 'get_callback' => fn() => 'Archive text' ] );
		}

		$meta = [
			'single'       => true,
			'show_in_rest' => true,
		];

		register_term_meta( 'category', 'hcap_seo', $meta );
		add_term_meta( $term, 'hcap_seo', 'Archive text' );
		register_meta( 'user', 'hcap_seo', $meta );
		add_user_meta( $user, 'hcap_seo', 'Archive text' );

		foreach ( [ 0, $this->factory()->user->create( [ 'role' => 'administrator' ] ) ] as $viewer ) {
			wp_set_current_user( $viewer );

			foreach ( $this->get_rest_texts( '/no-such-page/', array_keys( $routes ) ) as $route => $text ) {
				self::assertStringContainsString( 'Archive text', $text, $route );
			}

			foreach ( $this->get_rest_texts( "/category/premium/\n/author/jane/\n/films/", array_keys( $routes ) ) as $route => $text ) {
				self::assertSame( $viewer ? 1 : 0, preg_match( '/Archive text/', $text ), $route );
				self::assertStringContainsString( '"slug":', $text );
			}
		}
	}

	/**
	 * Get REST responses under given rules.
	 *
	 * @param string   $rules  Protected addresses.
	 * @param string[] $routes REST routes.
	 *
	 * @return string[]
	 */
	private function get_rest_texts( string $rules, array $routes ): array {
		remove_all_actions( 'rest_api_init', PHP_INT_MAX );

		foreach ( [ 'rest_prepare_category', 'rest_prepare_user', 'rest_prepare_post_type' ] as $hook ) {
			remove_all_filters( $hook, PHP_INT_MAX );
		}

		$this->configure_protected_urls( $rules );
		( new ProtectContent() )->init();

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate the native REST registry.
		$GLOBALS['wp_rest_server'] = null;

		$texts = [];

		foreach ( $routes as $route ) {
			$texts[ $route ] = (string) wp_json_encode( rest_do_request( $route )->get_data() );
		}

		return $texts;
	}

	/**
	 * The Store API must not return descriptions of protected archives.
	 */
	public function test_store_terms(): void {
		$this->set_permalink_structure( '/%postname%/' );
		create_initial_taxonomies();
		flush_rewrite_rules();

		$premium = self::factory()->category->create( [ 'slug' => 'premium' ] );
		$free    = self::factory()->category->create( [ 'slug' => 'free' ] );

		$this->configure_protected_urls( '/category/premium/' );
		( new ProtectContent() )->init();

		$get_descriptions = static function ( string $route, array $data ): array {
			$request  = new WP_REST_Request( 'GET', $route );
			$response = apply_filters( 'rest_request_after_callbacks', new WP_REST_Response( $data ), [], $request );
			$data     = $response->get_data();

			return array_column( isset( $data['id'] ) ? [ $data ] : $data, 'description' );
		};

		$terms = [
			[
				'id'          => $premium,
				'description' => 'Premium text',
			],
			[
				'id'          => $free,
				'description' => 'Free text',
			],
		];

		foreach ( [
			'/wc/store/v1/products/categories',
			'/wc/store/products/tags',
			'/wc/store/v1/products/BRANDS',
			"/wc/store/v1/products/categories\n",
			'/wc/store/v1/products/attributes/7/terms',
		] as $route ) {
			self::assertSame( [ '', 'Free text' ], $get_descriptions( $route, $terms ), $route );
		}

		self::assertSame( [ '' ], $get_descriptions( '/wc/store/v1/products/categories/' . $premium, $terms[0] ) );
		self::assertSame( [ '' ], $get_descriptions( '/wc/store/v1/products/brands/premium', $terms[0] ) );
		self::assertSame( [ 'Free text' ], $get_descriptions( '/wc/store/v1/products/categories/' . $free, $terms[1] ) );

		// Attributes and other resources are not terms.
		self::assertSame( [ 'Premium text', 'Free text' ], $get_descriptions( '/wc/store/v1/products/attributes', $terms ) );

		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'editor' ] ) );
		self::assertSame( [ 'Premium text', 'Free text' ], $get_descriptions( '/wc/store/v1/products/categories', $terms ) );
	}

	/**
	 * Rank Math describes the page selected by the main query.
	 */
	public function test_rank_math_head(): void {
		$ids = $this->create_lists();

		$this->configure_protected_urls( '/category/premium/' );
		( new ProtectContent() )->init();
		add_action(
			'rest_api_init',
			static function (): void {
				register_rest_route(
					'rankmath/v1',
					'/getHead',
					[
						'permission_callback' => '__return_true',
						'callback'            => static function ( WP_REST_Request $request ): array {
							$_SERVER['REQUEST_URI'] = wp_parse_url( $request['url'], PHP_URL_PATH );

							$GLOBALS['wp']->init();
							$GLOBALS['wp']->parse_request();
							$GLOBALS['wp']->query_posts();

							return [ 'head' => wp_get_document_title() ];
						},
					]
				);
			}
		);

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate the native REST registry.
		$GLOBALS['wp_rest_server'] = null;

		$get_status = function ( string $url, array $args = [], string $route = '/rankmath/v1/getHead' ): int {
			$this->go_to( home_url() );

			$_GET    = array_merge( [ 'url' => home_url( $url ) ], $args );
			$request = new WP_REST_Request( 'GET', $route );

			$request->set_query_params( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			return rest_do_request( $request )->get_status();
		};

		self::assertSame( 200, $get_status( '/category/free/' ) );
		self::assertSame( 403, $get_status( '/category/premium/' ) );
		self::assertSame( 403, $get_status( '/category/premium/', [], "/rankmath/v1/gethead\n" ) );

		// Parameters of the REST request take part in the main query.
		self::assertSame( 403, $get_status( '/', [ 'cat' => $ids['{premium}'] ] ) );
		self::assertSame( 200, $get_status( '/', [ 'cat' => $ids['{free}'] ] ) );

		$session                              = 'v1.' . str_repeat( 'a', 64 );
		$_COOKIE[ self::SESSION_COOKIE_NAME ] = $session;
		$_COOKIE[ self::COOKIE_NAME ]         = $this->create_clearance_cookie( str_repeat( 'b', 64 ), $session, '/category/premium/', time() + 300 );

		self::assertSame( 200, $get_status( '/category/premium/' ) );

		unset( $_COOKIE[ self::COOKIE_NAME ] );
		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'editor' ] ) );

		self::assertSame( 200, $get_status( '/category/premium/' ) );

		$_GET = [];
	}

	/**
	 * An uncleared search cannot reuse the cleared search result.
	 */
	public function test_avada_live_search_cache(): void {
		$id = $this->factory()->post->create();
		$this->configure_protected_urls( get_permalink( $id ) );
		( new ProtectContent() )->init();
		$args = [ 's' => 'example' ];
		$cold = apply_filters( 'fusion_live_search_query_args', $args );

		$this->clear_post( $id );

		self::assertNotSame( $cold, apply_filters( 'fusion_live_search_query_args', $args ) );
	}

	/**
	 * Otter preview checks the submitted post context.
	 */
	public function test_dynamic_preview(): void {
		$id = $this->factory()->post->create();
		$this->configure_protected_urls( get_permalink( $id ) );
		$subject = new ProtectContent();
		$subject->init();
		$request = new WP_REST_Request( 'GET', '/otter/v1/dynamic/preview' );
		$request->set_param( 'context', $id );

		self::assertWPError( $subject->protect_dynamic_preview( null, $request, $request->get_route() ) );
		$this->clear_post( $id );
		self::assertNull( $subject->protect_dynamic_preview( null, $request, $request->get_route() ) );
	}

	/**
	 * Both the saved and generated event summaries are protected.
	 */
	public function test_event_excerpt(): void {
		$id = $this->factory()->post->create();
		$this->configure_protected_urls( get_permalink( $id ) );
		( new ProtectContent() )->init();

		$event = (object) [ 'post_id' => $id ];
		foreach ( [ '#_EVENTEXCERPT', '#_EVENTEXCERPT{25}', '#_EVENTEXCERPTCUT' ] as $tag ) {
			self::assertSame( '', apply_filters( 'em_event_output_placeholder', 'Summary', $event, $tag ) );
		}

		self::assertSame( 'Date', apply_filters( 'em_event_output_placeholder', 'Date', $event, '#_EVENTDATES' ) );
	}

	/**
	 * Course descriptions require clearance even on a model cache hit.
	 */
	public function test_course_archive(): void {
		$id = $this->factory()->post->create();
		$this->configure_protected_urls( get_permalink( $id ) );
		$subject = new ProtectContent();
		$subject->init();
		$course = (object) [
			'ID'          => $id,
			'description' => 'Course summary',
		];

		self::assertSame( '', $subject->protect_course( clone $course )->description );
		$this->clear_post( $id );
		self::assertSame( 'Course summary', $subject->protect_course( $course )->description );
	}

	/**
	 * Only blog post activity from the same site uses the local post ID.
	 */
	public function test_activity_summary(): void {
		$id = $this->factory()->post->create();
		$this->configure_protected_urls( get_permalink( $id ) );
		( new ProtectContent() )->init();
		$activity = (object) [
			'component'         => 'blogs',
			'type'              => 'new_blog_post',
			'item_id'           => get_current_blog_id(),
			'secondary_item_id' => $id,
		];
		$response = new WP_REST_Response( [ 'content' => [ 'rendered' => 'Summary' ] ] );
		$request  = new WP_REST_Request();

		$hidden = apply_filters( 'bp_rest_activity_prepare_value', clone $response, $request, $activity );
		self::assertSame( '', $hidden->data['content']['rendered'] );

		++$activity->item_id;
		$other = apply_filters( 'bp_rest_activity_prepare_value', clone $response, $request, $activity );
		self::assertSame( 'Summary', $other->data['content']['rendered'] );
	}

	/**
	 * Collection-data aggregates do not have a list of products to filter later.
	 */
	public function test_collection_data_visibility(): void {
		$id = $this->factory()->post->create();
		$this->configure_protected_urls( get_permalink( $id ) );
		$subject = new ProtectContent();
		$subject->init();
		$route   = '/wc/store/v1/products/collection-data';
		$request = new WP_REST_Request( 'GET', $route );
		$query   = new WP_Query();
		$query->set( 'post_type', 'product' );
		$query->set( 'fields', 'ids' );

		self::assertNull( $subject->protect_store_request( null, $request, $route ) );
		self::assertNotSame( '', $subject->protect_store_query( '', $query ) );

		$response = new WP_REST_Response( [ 'price_range' => null ] );
		self::assertSame( $response, $subject->protect_store_response( $response, [], $request ) );
		self::assertSame( '', $subject->protect_store_query( '', $query ) );
	}

	/** Filter only the protected course's authored text. */
	public function test_tutor_detail(): void {
		$id = $this->factory()->post->create();
		$this->configure_protected_urls( get_permalink( $id ) );
		( new ProtectContent() )->init();
		$info = [
			'course_benefits'     => [ 'Text' ],
			'course_requirements' => [ 'Text' ],
			'disable_qa'          => true,
		];

		$hidden = apply_filters( 'tutor_course_additional_info', $info, $id, true );
		self::assertSame( [], $hidden['course_benefits'] );
		self::assertSame( [], $hidden['course_requirements'] );
		self::assertTrue( $hidden['disable_qa'] );
		$this->clear_post( $id );
		self::assertSame( $info, apply_filters( 'tutor_course_additional_info', $info, $id, true ) );
	}

	/** Both native comment serializers respect the actual parent. */
	public function test_discuz_message(): void {
		$id                 = $this->factory()->post->create();
		$_POST['commentId'] = $this->factory()->comment->create( [ 'comment_post_ID' => $id ] );
		$this->configure_protected_urls( get_permalink( $id ) );
		( new ProtectContent() )->init();
		$response = [ 'message' => 'Comment and quote' ];
		foreach ( [ 'wpdGetSingleComment', 'wpdReadMore' ] as $action ) {
			self::assertSame( '', apply_filters( 'wpdiscuz_ajax_callbacks', $response, $action )['message'] );
		}
		self::assertSame( $response, apply_filters( 'wpdiscuz_ajax_callbacks', $response, 'wpdVoteOnComment' ) );
		$this->clear_post( $id );
		self::assertSame( $response, apply_filters( 'wpdiscuz_ajax_callbacks', $response, 'wpdReadMore' ) );
	}

	/** Events Manager must continue to enforce native passwords after clearance. */
	public function test_event_clearance(): void {
		$id = $this->factory()->post->create();
		$this->configure_protected_urls( get_permalink( $id ) );
		( new ProtectContent() )->init();
		$event = (object) [
			'post_id' => $id,
			'blog_id' => get_current_blog_id(),
		];
		self::assertTrue( apply_filters( 'em_event_password_required', false, $event ) );
		$this->clear_post( $id );
		self::assertFalse( apply_filters( 'em_event_password_required', false, $event ) );
		self::assertTrue( apply_filters( 'em_event_password_required', true, $event ) );
	}

	/** Each iCalendar description follows its own permalink. */
	public function test_calendar_description(): void {
		$id    = $this->factory()->post->create();
		$other = $this->factory()->post->create();
		$this->configure_protected_urls( get_permalink( $id ) );
		( new ProtectContent() )->init();
		self::assertSame( '', apply_filters( 'mec_ical_single_description', 'Text', $id ) );
		self::assertSame( 'Text', apply_filters( 'mec_ical_single_description', 'Text', $other ) );
		$this->clear_post( $id );
		self::assertSame( 'Text', apply_filters( 'mec_ical_single_description', 'Text', $id ) );
	}

	/** LearnPress list items preserve their other sections. */
	public function test_course_excerpt(): void {
		$id = $this->factory()->post->create();
		$this->configure_protected_urls( get_permalink( $id ) );
		( new ProtectContent() )->init();
		$course = Mockery::mock();
		$course->shouldReceive( 'get_id' )->andReturn( $id );
		$hook    = 'learn-press/layout/list-courses/item/section/bottom/end';
		$section = [
			'short_des' => 'Text',
			'price'     => 'Price',
		];
		self::assertSame( [ 'price' => 'Price' ], apply_filters( $hook, $section, $course ) );
		$this->clear_post( $id );
		self::assertSame( $section, apply_filters( $hook, $section, $course ) );
	}

	/** An uncleared sticky cannot keep a topic loop or extra page alive. */
	public function test_final_topic_loop(): void {
		$id = $this->factory()->post->create();
		$this->configure_protected_urls( get_permalink( $id ) );
		( new ProtectContent() )->init();
		$query                   = new WP_Query();
		$query->posts            = [ get_post( $id ) ];
		$query->post_count       = 1;
		$query->found_posts      = 1;
		$query->pagination_links = 'Old links';
		self::assertFalse( apply_filters( 'bbp_has_topics', true, $query ) );
		self::assertSame( [], $query->posts );
		self::assertSame( 0, $query->post_count );
		self::assertSame( 0, $query->found_posts );
		self::assertSame( 0, $query->max_num_pages );
		self::assertSame( '', $query->pagination_links );
	}

	/** Redaction must leave the shared cache and unrelated replies intact. */
	public function test_activity_collection(): void {
		$id      = $this->factory()->post->create();
		$comment = $this->factory()->comment->create( [ 'comment_post_ID' => $id ] );
		$this->configure_protected_urls( get_permalink( $id ) );
		( new ProtectContent() )->init();
		$post                     = (object) [
			'type'              => 'new_blog_post',
			'component'         => 'blogs',
			'item_id'           => get_current_blog_id(),
			'secondary_item_id' => $id,
			'content'           => 'Summary',
		];
		$child                    = clone $post;
		$child->secondary_item_id = $comment;
		$child->type              = 'new_blog_comment';
		$child->content           = 'Comment';
		$post->children           = [
			45 => $child,
			46 => (object) [ 'content' => 'Unrelated' ],
		];
		$data                     = [
			'activities' => [ $post, $child ],
			'total'      => 2,
		];

		$filtered = apply_filters( 'bp_activity_get', $data );
		self::assertSame( '', $filtered['activities'][0]->content );
		self::assertSame( '', $filtered['activities'][0]->children[45]->content );
		self::assertSame( 'Unrelated', $filtered['activities'][0]->children[46]->content );
		self::assertSame( '', $filtered['activities'][1]->content );
		self::assertSame( 'Comment', $child->content );
		self::assertSame( 'Summary', $post->content );
		$this->clear_post( $id );
		self::assertEquals( $data, apply_filters( 'bp_activity_get', $data ) );
	}

	/**
	 * Selected activities must not show protected content.
	 *
	 * BuddyPress loads them for the page of an activity, its full text and its embed.
	 */
	public function test_specific_activities(): void {
		register_post_type( 'hcap_film', [ 'public' => true ] );

		$post    = self::factory()->post->create();
		$film    = self::factory()->post->create( [ 'post_type' => 'hcap_film' ] );
		$comment = self::factory()->comment->create( [ 'comment_post_ID' => $film ] );
		$reply   = self::factory()->post->create( [ 'post_parent' => $film ] );

		$this->configure_protected_urls( get_permalink( $post ) . "\n" . get_permalink( $film ) );
		( new ProtectContent() )->init();

		FunctionMocker::replace(
			'bp_activity_post_type_get_tracking_arg',
			static function ( string $type, string $arg ) {
				$tracked = [
					'new_hcap_film'         => [
						'post_type'               => 'hcap_film',
						'comment_format_callback' => 'bp_activity_format_activity_action_custom_post_type_comment',
					],
					'new_hcap_film_comment' => [ 'post_type' => 'hcap_film' ],
				];

				return $tracked[ $type ][ $arg ] ?? false;
			}
		);

		$blog       = get_current_blog_id();
		$activities = [
			// Type, component, item ID, secondary item ID, whether the content is protected.
			[ 'new_blog_post', 'blogs', $blog, $post, true ],
			[ 'new_blog_post', 'blogs', $blog, $reply, false ],
			[ 'new_hcap_film', 'activity', $blog, $film, true ],
			[ 'new_hcap_film_comment', 'activity', $blog, $comment, true ],
			[ 'bbp_topic_create', 'bbpress', $film, 7, true ],
			[ 'bbp_topic_create', 'groups', 7, $film, true ],
			[ 'bbp_topic_create', 'bbpress', $reply, 7, false ],
			[ 'bbp_reply_create', 'bbpress', $reply, $film, true ],
			[ 'bbp_reply_create', 'groups', 7, $reply, true ],
			[ 'activity_update', 'activity', 0, $post, false ],
		];

		foreach ( $activities as $index => [ $type, $component, $item_id, $secondary_item_id, $protected ] ) {
			$activity = (object) [
				'type'              => $type,
				'component'         => $component,
				'item_id'           => $item_id,
				'secondary_item_id' => $secondary_item_id,
				'content'           => 'Text',
			];
			$result   = apply_filters( 'bp_activity_get_specific', [ 'activities' => [ $activity ] ], [], [] );

			self::assertSame( $protected ? '' : 'Text', $result['activities'][0]->content, (string) $index );
			self::assertSame( 'Text', $activity->content );

			$GLOBALS['activities_template'] = (object) [ 'activity' => $activity ];

			self::assertSame( $protected ? '' : 'Excerpt', apply_filters( 'bp_activity_get_embed_excerpt', 'Excerpt', 'Text' ), (string) $index );
		}

		$this->clear_post( $post );
		$GLOBALS['activities_template']->activity = (object) [
			'type'              => 'new_blog_post',
			'item_id'           => $blog,
			'secondary_item_id' => $post,
		];

		self::assertSame( 'Excerpt', apply_filters( 'bp_activity_get_embed_excerpt', 'Excerpt', 'Text' ) );

		unset( $GLOBALS['activities_template'] );

		// The plugin also applies this filter to descriptions of embedded media.
		self::assertSame( 'Media', apply_filters( 'bp_activity_get_embed_excerpt', 'Media' ) );
	}

	/**
	 * ActivityPub must not show documents of protected content.
	 */
	public function test_activitypub_documents(): void {
		$this->set_permalink_structure( '/%postname%/' );
		create_initial_taxonomies();
		register_post_type( 'ap_outbox', [ 'public' => false ] );
		flush_rewrite_rules();

		$post      = self::factory()->post->create_and_get( [ 'post_name' => 'premium' ] );
		$free      = self::factory()->post->create_and_get();
		$term      = self::factory()->category->create_and_get( [ 'slug' => 'premium' ] );
		$documents = [
			[ $post, true ],
			[ self::factory()->comment->create_and_get( [ 'comment_post_ID' => $post->ID ] ), true ],
			[ $term, true ],
			[ $free, false ],
			[ self::factory()->comment->create_and_get( [ 'comment_post_ID' => $free->ID ] ), false ],
			[ self::factory()->category->create_and_get(), false ],
			[ get_user_by( 'id', 1 ), false ],
			[ null, false ],
		];
		$objects   = [
			[ home_url( '/?p=' . $post->ID ), true ],
			[ get_permalink( $post ), true ],
			[ home_url( '/?c=' . $documents[1][0]->comment_ID ), true ],
			[ home_url( '/?p=' . $free->ID ), false ],
			[ home_url( '/?c=' . $documents[4][0]->comment_ID ), false ],
			[ 'https://remote.example.org/?p=' . $post->ID, false ],
			[ 'https://remote.example.org/?c=' . $documents[1][0]->comment_ID, false ],
		];

		foreach ( $objects as [ $id, $protected ] ) {
			$activity = self::factory()->post->create_and_get( [ 'post_type' => 'ap_outbox' ] );

			update_post_meta( $activity->ID, '_activitypub_object_id', $id );

			$documents[] = [ $activity, $protected ];
		}

		$this->configure_protected_urls( "/premium/\n/category/premium/" );
		( new ProtectContent() )->init();

		foreach ( $documents as $index => [ $wp_object, $protected ] ) {
			self::assertSame( $protected ? null : $wp_object, apply_filters( 'activitypub_queried_object', $wp_object ), (string) $index );
		}

		$session                              = 'v1.' . str_repeat( 'a', 64 );
		$_COOKIE[ self::SESSION_COOKIE_NAME ] = $session;
		$_COOKIE[ self::COOKIE_NAME ]         = $this->create_clearance_cookie( str_repeat( 'b', 64 ), $session, '/premium/', time() + 300 );

		self::assertSame( $post, apply_filters( 'activitypub_queried_object', $post ) );
	}

	/**
	 * ActivityPub collections must contain only IDs of protected content.
	 */
	public function test_activitypub_collections(): void {
		$this->set_permalink_structure( '/%postname%/' );
		flush_rewrite_rules();

		$post    = self::factory()->post->create( [ 'post_name' => 'premium' ] );
		$free    = self::factory()->post->create();
		$comment = self::factory()->comment->create( [ 'comment_post_ID' => $post ] );

		$this->configure_protected_urls( '/premium/' );
		( new ProtectContent() )->init();

		$get_document = static function ( string $id ): array {
			return [
				'id'      => $id,
				'content' => 'Text',
			];
		};
		$get_activity = static function ( $wp_object ): array {
			return [
				'id'     => home_url( '/?post_type=ap_outbox&p=99999' ),
				'type'   => 'Create',
				'object' => $wp_object,
			];
		};
		$get_items    = static function ( array $items, string $key, string $route ): array {
			$request  = new WP_REST_Request( 'GET', $route );
			$response = new WP_REST_Response(
				[
					'totalItems' => count( $items ),
					$key         => $items,
				]
			);
			$data     = apply_filters( 'rest_request_after_callbacks', $response, [], $request )->get_data();

			self::assertSame( count( $items ), $data['totalItems'] );

			return $data[ $key ];
		};

		$post_id    = home_url( '/?p=' . $post );
		$comment_id = home_url( '/?c=' . $comment );
		$free_item  = $get_document( home_url( '/?p=' . $free ) );
		$post_item  = $get_document( $post_id );

		foreach ( [ '/activitypub/1.0/actors/1/outbox', '/ActivityPub/1.0/actors/1/outbox' ] as $route ) {
			self::assertSame(
				[
					$get_activity( $post_id ),
					$get_activity( get_permalink( $post ) ),
					$get_activity( $comment_id ),
					$get_activity( $free_item ),
					$get_activity( $post_id ),
					$post_id,
					$free_item,
				],
				$get_items(
					[
						$get_activity( $post_item ),
						$get_activity( $get_document( get_permalink( $post ) ) ),
						$get_activity( $get_document( $comment_id ) ),
						$get_activity( $free_item ),
						$get_activity( $post_id ),
						$post_item,
						$free_item,
					],
					'orderedItems',
					$route
				)
			);
		}

		self::assertSame( [ $comment_id, $post_id ], $get_items( [ $comment_id, $post_item ], 'items', '/activitypub/1.0/posts/1/replies' ) );
		self::assertSame( [ $post_item ], $get_items( [ $post_item ], 'items', '/hcap/v1/items' ) );

		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'editor' ] ) );
		self::assertSame( [ $post_item ], $get_items( [ $post_item ], 'orderedItems', '/activitypub/1.0/actors/1/outbox' ) );
	}

	/** A POST-selected category retains its destination through the challenge. */
	public function test_selected_category_archive(): void {
		$id  = $this->factory()->category->create();
		$url = get_category_link( $id );
		$this->configure_protected_urls( $url );
		$previous = $GLOBALS['wp_query'];
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Exercise the server-selected main query.
		$GLOBALS['wp_query']    = new WP_Query( [ 'cat' => $id ] );
		$_POST['cat']           = $id;
		$_SERVER['REQUEST_URI'] = '/';
		try {
			$subject = new ProtectContent();
			$subject->init();
			$this->set_method_accessibility( $subject, 'resolve_archive_scope' )->invoke( $subject );
			self::assertSame( $url, $this->get_protected_property( $subject, 'resource_scope' ) );
			self::assertSame( $url, $this->get_protected_property( $subject, 'request_uri' ) );
		} finally {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the previous main query.
			$GLOBALS['wp_query'] = $previous;
		}
	}

	/**
	 * A rule for the address of a list must work for the same list at any other address.
	 *
	 * @param string $rule Protected address.
	 * @param array  $urls Whether the requested addresses need the clearance.
	 *
	 * @dataProvider dp_test_list_selected_by_parameters
	 */
	public function test_list_selected_by_parameters( string $rule, array $urls ): void {
		$ids = $this->create_lists();

		$this->configure_protected_urls( $rule );

		foreach ( $urls as $url => $protected ) {
			$subject = $this->resolve_request( strtr( $url, $ids ) );

			self::assertSame( $protected ? $rule : '', $this->get_protected_property( $subject, 'resource_scope' ), $url );
			self::assertSame( home_url( strtr( $url, $ids ) ), $this->get_protected_property( $subject, 'request_uri' ) );
		}
	}

	/**
	 * Data provider for test_list_selected_by_parameters().
	 *
	 * @return array
	 */
	public function dp_test_list_selected_by_parameters(): array {
		return [
			'Terms'          => [
				'/category/premium/',
				[
					'/?cat={premium}'               => true,
					'/?cat={free},{premium}'        => true,
					'/?category_name=free,premium'  => true,
					'/category/free/?cat={premium}' => true,
					'/author/jane/?cat={premium}'   => true,
					'/blog/?cat={premium}'          => true,
					'/feed/?cat={premium}'          => true,
					'/?cat={free}'                  => false,
					'/?cat=-{premium}'              => false,
				],
			],
			'Authors'        => [
				'/author/jane/',
				[
					'/?author_name=jane'     => true,
					'/?author={john},{jane}' => true,
					'/?author=-{john}'       => true,
					'/blog/?author={jane}'   => true,
					'/?author={john}'        => false,
				],
			],
			'Post types'     => [
				'/books/',
				[
					'/?post_type=hcap_book'      => true,
					'/?post_type[]=hcap_book'    => true,
					'/blog/?post_type=hcap_book' => true,
					'/?post_type=post'           => false,
				],
			],
			'Dates'          => [
				'/2020/03/',
				[
					'/?m=202003'             => true,
					'/?year=2020&monthnum=3' => true,
					'/?monthnum=3'           => true,
					'/?m=20200305'           => true,
					'/?year=2020&w=10'       => true,
					'/blog/?m=202003'        => true,
					'/?m=2020'               => false,
					'/?m=201902'             => false,
				],
			],
			'Search by path' => [
				'/search/',
				[
					'/?s=premium'      => true,
					'/blog/?s=premium' => true,
					'/blog/'           => false,
				],
			],
			'Search'         => [
				'/\?s=',
				[
					'/search/premium/'      => true,
					'/?order=asc&s=premium' => true,
					'/blog/'                => false,
				],
			],
			'Posts page'     => [
				'/blog/',
				[
					'/?order=asc'                => true,
					'/?pagename=blog'            => true,
					'/author/jane/?author_name=' => true,
					'/author/jane/'              => false,
					'/hcap-endpoint/'            => false,
					'/'                          => false,
				],
			],
		];
	}

	/**
	 * A rule for a part of a page must work at any address of this part, and only for it.
	 *
	 * @param string $rules Protected addresses.
	 * @param array  $urls  Rule and own address of the content shown at each requested address.
	 *
	 * @dataProvider dp_test_part_of_page
	 */
	public function test_part_of_page( string $rules, array $urls ): void {
		$this->set_permalink_structure( '/%postname%/' );
		add_rewrite_endpoint( 'hcap-orders', EP_PAGES );
		add_rewrite_endpoint( 'hcap-files', EP_PAGES );
		flush_rewrite_rules();
		add_filter(
			'query_vars',
			static function ( array $vars ): array {
				return array_merge( $vars, [ 'hcap-orders', 'hcap-files' ] );
			}
		);

		$id = self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_name'    => 'account',
				'post_content' => 'One<!--nextpage-->Two<!--nextpage-->Three',
			]
		);

		$this->configure_protected_urls( $rules );

		foreach ( $urls as $url => [ $scope, $address ] ) {
			$url     = str_replace( '{id}', (string) $id, $url );
			$subject = $this->resolve_request( $url );

			self::assertTrue( is_page( $id ), $url );
			self::assertSame( $scope, $this->get_protected_property( $subject, 'resource_scope' ), $url );
			self::assertSame( home_url( $address ?: $url ), $this->get_protected_property( $subject, 'request_uri' ), $url );
		}
	}

	/**
	 * Data provider for test_part_of_page().
	 *
	 * @return array
	 */
	public function dp_test_part_of_page(): array {
		$orders = '/account/hcap-orders/';

		return [
			'Endpoint'          => [
				$orders,
				[
					'/account/hcap-orders/'            => [ $orders, '' ],
					'/account/hcap-orders/5/'          => [ $orders, '' ],
					'/account/?hcap-orders'            => [ $orders, $orders ],
					'/account/?hcap-orders[]=5'        => [ $orders, $orders ],
					'/?page_id={id}&hcap-orders=5'     => [ $orders, '/account/hcap-orders/5/' ],
					'/account/?hcap-files&hcap-orders' => [ $orders, $orders ],
					'/account/hcap-files/?hcap-orders=a%20b' => [ $orders, '/account/hcap-orders/a%20b/' ],
					'/account/'                        => [ '', '' ],
					'/account/hcap-files/'             => [ '', '' ],
				],
			],
			'Page and endpoint' => [
				"/account/\n$orders",
				[
					// The address is also checked before the main query, and the same clearance must satisfy both checks.
					'/account/hcap-orders/' => [ $orders, '' ],
					'/account/hcap-files/'  => [ '/account/', '' ],
					'/account/?hcap-orders' => [ $orders, $orders ],
					'/account/'             => [ '/account/', '' ],
				],
			],
			'Page of content'   => [
				'/account/2/',
				[
					'/account/2/'            => [ '/account/2/', '' ],
					'/account/?page=2'       => [ '/account/2/', '/account/2/' ],
					'/?page_id={id}&page=02' => [ '/account/2/', '/account/2/' ],
					'/account/?page=3'       => [ '', '' ],
					'/account/'              => [ '', '' ],
				],
			],
			'Page of list'      => [
				'/account/page/2/',
				[
					'/account/page/2/'  => [ '/account/page/2/', '' ],
					'/account/?paged=2' => [ '/account/page/2/', '/account/page/2/' ],
					'/account/?paged=1' => [ '', '' ],
				],
			],
		];
	}

	/**
	 * A rule for the front page only must not depend on the name of the index file.
	 */
	public function test_latest_posts_on_front_page(): void {
		$this->create_lists();
		update_option( 'show_on_front', 'posts' );

		$rule = '^' . home_url( '/' ) . '$';

		$this->configure_protected_urls( $rule );

		foreach ( [
			'/'                          => $rule,
			'/index.php'                 => $rule,
			'/author/jane/?author_name=' => $rule,
			'/author/jane/'              => '',
			'/hcap-endpoint/'            => '',
			'/page/2/'                   => '',
		] as $url => $scope ) {
			self::assertSame( $scope, $this->get_protected_property( $this->resolve_request( $url ), 'resource_scope' ), $url );
		}
	}

	/**
	 * A visitor must be able to pass the check of a request with several rules.
	 */
	public function test_several_rules_of_lists(): void {
		$ids = $this->create_lists();

		// Every selected list needs the clearance, and only the requested address shows them all.
		$this->configure_protected_urls( "/category/free/\n/category/premium/\n/author/jane/" );

		$url     = strtr( '/?cat={free},{premium}', $ids );
		$subject = $this->resolve_request( $url );

		self::assertSame( "/category/free/\n/category/premium/", $this->get_protected_property( $subject, 'resource_scope' ) );
		self::assertSame( home_url( $url ), $this->get_protected_property( $subject, 'request_uri' ) );

		// The address has its own rule, which is checked before the main query. One clearance cannot satisfy both checks.
		$subject = $this->resolve_request( strtr( '/category/free/?author={jane}', $ids ) );

		self::assertSame( "/author/jane/\n/category/free/", $this->get_protected_property( $subject, 'resource_scope' ) );
		self::assertSame( home_url( '/author/jane/' ), $this->get_protected_property( $subject, 'request_uri' ) );

		// The body of the request is lost after the check.
		$_POST   = [ 'author_name' => 'jane' ];
		$subject = $this->resolve_request( '/?author_name=jane' );

		self::assertSame( '/author/jane/', $this->get_protected_property( $subject, 'resource_scope' ) );
		self::assertSame( home_url( '/author/jane/' ), $this->get_protected_property( $subject, 'request_uri' ) );

		$_POST = [];

		// Two addresses of the search are the same list.
		$this->configure_protected_urls( "/search/\n/\\?s=" );

		foreach ( [
			'/?s=premium'           => '/\?s=',
			'/search/premium/'      => '/search/',
			'/?order=asc&s=premium' => '/search/',
		] as $url => $scope ) {
			$subject = $this->resolve_request( $url );

			self::assertSame( $scope, $this->get_protected_property( $subject, 'resource_scope' ), $url );
			self::assertSame( home_url( $url ), $this->get_protected_property( $subject, 'request_uri' ) );
		}
	}

	/**
	 * Create lists of posts of every kind.
	 *
	 * @return array IDs by placeholders.
	 */
	private function create_lists(): array {
		$this->set_permalink_structure( '/%postname%/' );
		create_initial_taxonomies();
		register_post_type(
			'hcap_book',
			[
				'public'      => true,
				'has_archive' => 'books',
			]
		);
		add_rewrite_tag( '%hcap_endpoint%', '([^&]+)' );
		add_rewrite_rule( '^hcap-endpoint/?$', 'index.php?hcap_endpoint=1', 'top' );
		flush_rewrite_rules();

		$ids = [
			'{free}'    => self::factory()->category->create( [ 'slug' => 'free' ] ),
			'{premium}' => self::factory()->category->create( [ 'slug' => 'premium' ] ),
			'{john}'    => self::factory()->user->create( [ 'user_nicename' => 'john' ] ),
			'{jane}'    => self::factory()->user->create( [ 'user_nicename' => 'jane' ] ),
		];

		self::factory()->post->create(
			[
				'post_author'   => $ids['{john}'],
				'post_category' => [ $ids['{free}'] ],
				'post_date'     => '2019-02-05 10:00:00',
			]
		);
		self::factory()->post->create(
			[
				'post_author'   => $ids['{jane}'],
				'post_category' => [ $ids['{free}'], $ids['{premium}'] ],
				'post_date'     => '2020-03-05 10:00:00',
				'post_title'    => 'Premium',
			]
		);
		self::factory()->post->create( [ 'post_type' => 'hcap_book' ] );

		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', self::factory()->post->create( [ 'post_type' => 'page' ] ) );
		update_option(
			'page_for_posts',
			self::factory()->post->create(
				[
					'post_type' => 'page',
					'post_name' => 'blog',
				]
			)
		);

		return $ids;
	}

	/**
	 * Run the main query of a request and resolve its rules.
	 *
	 * @param string $url Requested address.
	 *
	 * @return ProtectContent
	 * @throws ReflectionException ReflectionException.
	 */
	private function resolve_request( string $url ): ProtectContent {
		$post = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		$this->go_to( home_url( $url ) );

		$_POST   = $post;
		$subject = new ProtectContent();

		$subject->init();
		$this->set_method_accessibility( $subject, 'resolve_resource_scope' )->invoke( $subject );

		$_GET = [];

		return $subject;
	}

	/** Selected feeds are challenged before a template or main query is available. */
	public function test_early_request_clearance(): void {
		$this->configure_protected_urls( "/events.ics\n?plan=premium" );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI']    = '/events.ics?plan=premium';
		$subject                   = Mockery::mock( ProtectContent::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'ensure_session_cookie' )->once();
		$subject->shouldReceive( 'show_protection_page' )->once();
		$subject->init();

		self::assertSame( -PHP_INT_MAX, has_action( 'init', [ $subject, 'protect_selected_request' ] ) );
		$subject->protect_selected_request();
		$session                              = 'v1.' . str_repeat( 'a', 64 );
		$_COOKIE[ self::SESSION_COOKIE_NAME ] = $session;
		$_COOKIE[ self::COOKIE_NAME ]         = $this->create_clearance_cookie( str_repeat( 'b', 64 ), $session, "/events.ics\n?plan=premium", time() + 300 );
		$subject->protect_selected_request();
		remove_action( 'init', [ $subject, 'protect_selected_request' ], -PHP_INT_MAX );
	}
}
