<?php
/**
 * Content protection request-boundary tests.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\ProtectContent;

use HCaptcha\Main;
use HCaptcha\ProtectContent\ProtectContent;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use Mockery;
use tad\FunctionMocker\FunctionMocker;

/** Test the resource selected by native WordPress and early serializers. */
class RequestBoundaryTest extends HCaptchaWPTestCase {

	/** The cached pagename object can differ from the page selected by page_id. */
	public function test_selected_page_controls_scope(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$free   = self::factory()->post->create(
			[
				'post_type' => 'page',
				'post_name' => 'free-page',
			]
		);
		$hidden = self::factory()->post->create(
			[
				'post_type' => 'page',
				'post_name' => 'private-page',
			]
		);
		$rule   = get_permalink( $hidden );
		$this->configure( $rule );
		$this->go_to( home_url( '/?page_id=' . $free ) );
		$public = new ProtectContent();
		$public->init();
		$this->set_method_accessibility( $public, 'resolve_resource_scope' )->invoke( $public );
		self::assertSame( '', $this->get_protected_property( $public, 'resource_scope' ) );
		foreach ( [ 'pagename=free-page&page_id=', 'pagename=%66ree-page&%70age_id=' ] as $query ) {
			$this->go_to( home_url( '/?' . $query . $hidden ) );
			self::assertSame( $free, get_queried_object_id() );
			self::assertSame( $hidden, get_the_ID() );
			$subject = new ProtectContent();
			$subject->init();
			$this->set_method_accessibility( $subject, 'resolve_resource_scope' )->invoke( $subject );
			self::assertSame( $rule, $this->get_protected_property( $subject, 'resource_scope' ) );
		}
	}

	/** A singular ID plus search text must not become an oracle about protected text. */
	public function test_singular_search_hides_matching_and_missing_rows(): void {
		$free   = self::factory()->post->create( [ 'post_content' => 'Boundaryneedle public body.' ] );
		$hidden = self::factory()->post->create( [ 'post_content' => 'Boundaryneedle hidden body.' ] );
		$this->configure( get_permalink( $hidden ) );
		$subject = new ProtectContent();
		$subject->init();
		$this->go_to( home_url( '/?p=' . $free . '&s=Boundaryneedle' ) );
		self::assertSame( $free, get_the_ID() );
		$this->go_to( home_url( '/?p=' . $hidden ) );
		self::assertSame( $hidden, get_the_ID() );
		foreach ( [ 'Boundaryneedle', 'NotInEitherBody' ] as $word ) {
			$this->go_to( home_url( '/?p=' . $hidden . '&s=' . $word ) );
			self::assertSame( [], $GLOBALS['wp_query']->posts );
		}
	}

	/**
	 * Signup loads a header without the ordinary template_redirect dispatch.
	 *
	 * @param bool $is_protected Select a protected page.
	 * @dataProvider dp_protected
	 */
	public function test_signup_header_checks_selected_page( bool $is_protected ): void {
		$this->set_permalink_structure( '/%postname%/' );
		$id = self::factory()->post->create(
			[
				'post_type' => 'page',
				'post_name' => 'signup-query',
			]
		);
		$this->configure( $is_protected ? get_permalink( $id ) : '/another-protected-resource/' );
		$this->go_to( home_url( '/?page_id=' . $id ) );
		$_SERVER['REQUEST_URI'] = '/wp-signup.php?page_id=' . $id;
		$previous               = $GLOBALS['wp_filter']['before_signup_header'] ?? null;
		remove_all_actions( 'before_signup_header' );
		try {
			$subject = Mockery::mock( ProtectContent::class )->makePartial();
			$subject->shouldAllowMockingProtectedMethods();
			$subject->shouldReceive( 'ensure_session_cookie' )->times( $is_protected ? 1 : 0 );
			$subject->shouldReceive( 'show_protection_page' )->times( $is_protected ? 1 : 0 );
			$subject->init();
			if ( $is_protected ) {
				self::assertSame( -PHP_INT_MAX, has_action( 'before_signup_header', [ $subject, 'protect_content' ] ) ); }
			do_action( 'before_signup_header' );
		} finally {
			if ( null === $previous ) {
				unset( $GLOBALS['wp_filter']['before_signup_header'] ); } else {
				$GLOBALS['wp_filter']['before_signup_header'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the lifecycle fixture.
				}
		}
	}

	/**
	 * Cron must install serializer read guards without loading frontend modules.
	 *
	 * @param bool $is_protected Content protection enabled.
	 * @dataProvider dp_protected
	 */
	public function test_cron_loads_calendar_guard( bool $is_protected ): void {
		$id = self::factory()->post->create();
		$this->configure( get_permalink( $id ), $is_protected );
		add_filter( 'wp_doing_cron', '__return_true' );
		$_GET = [ 'doing_wp_cron' => '1' ];
		try {
			$subject = new Main();
			$subject->init_hooks();
			$guard = $this->get_protected_property( $subject, 'protect_content' );
			self::assertSame( $is_protected ? PHP_INT_MAX : false, has_filter( 'mec_ical_single_description', [ $guard, 'protect_calendar_description' ] ) );
			self::assertFalse( has_action( 'plugins_loaded', [ $subject, 'load_modules' ] ) );
			if ( $is_protected ) {
				self::assertSame( '', apply_filters( 'mec_ical_single_description', 'Hidden event description', $id ) ); }
		} finally {
			remove_filter( 'wp_doing_cron', '__return_true' );
			$_GET = [];
		}
	}

	/**
	 * The native download-start hook must check the package's own content rule.
	 *
	 * @param string $transport Entry context.
	 * @param bool   $cleared Valid native clearance.
	 * @param bool   $is_protected Protected package.
	 * @dataProvider dp_downloads
	 */
	public function test_download_checks_actual_package( string $transport, bool $cleared, bool $is_protected ): void {
		$id   = self::factory()->post->create();
		$rule = get_permalink( $id );
		$this->configure( $is_protected ? $rule : '/another-protected-resource/' );
		$_SERVER['REQUEST_URI'] = '/' . ( 'login' === $transport ? 'wp-login.php' : '' ) . '?wpdmdl=' . $id;
		if ( 'xmlrpc' === $transport ) {
			FunctionMocker::replace( 'HCaptcha\Helpers\Request::is_xml_rpc', true ); }
		if ( 'cron' === $transport ) {
			add_filter( 'wp_doing_cron', '__return_true' ); }
		$previous = $GLOBALS['wp_filter']['wpdm_onstart_download'] ?? null;
		remove_all_actions( 'wpdm_onstart_download' );
		$status = 0;
		add_filter(
			'wp_die_handler',
			static function () use ( &$status ) {
				return static function ( $message, $title, $args ) use ( &$status ) {
					$status = $args['response'];
				};
			}
		);
		try {
			$subject = new ProtectContent();
			$subject->init();
			if ( $cleared ) {
				$session                                        = 'v1.' . str_repeat( 'a', 64 );
				$_COOKIE['hcaptcha_content_protection_session'] = $session;
				$this->set_protected_property( $subject, 'resource_scope', $rule );
				$_COOKIE['hcaptcha_content_protection'] = $this->set_method_accessibility( $subject, 'create_clearance' )->invoke( $subject, $session, time() );
				$this->set_protected_property( $subject, 'resource_scope', '' );
			}
			do_action( 'wpdm_onstart_download', [ 'ID' => $id ] );
			self::assertSame( $is_protected && ! $cleared ? 403 : 0, $status );
		} finally {
			unset( $_COOKIE['hcaptcha_content_protection'], $_COOKIE['hcaptcha_content_protection_session'] );
			remove_filter( 'wp_doing_cron', '__return_true' );
			if ( null === $previous ) {
				unset( $GLOBALS['wp_filter']['wpdm_onstart_download'] ); } else {
				$GLOBALS['wp_filter']['wpdm_onstart_download'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the native hook.
				}
		}
	}

	/**
	 * Protected and independent public controls.
	 *
	 * @return array[]
	 */
	public function dp_protected(): array {
		return [
			'protected' => [ true ],
			'public'    => [ false ],
		]; }

	/**
	 * Early native entry contexts, plus cleared and public controls.
	 *
	 * @return array[]
	 */
	public function dp_downloads(): array {
		return [
			'normal'  => [ 'normal', false, true ],
			'XMLRPC'  => [ 'xmlrpc', false, true ],
			'cron'    => [ 'cron', false, true ],
			'login'   => [ 'login', false, true ],
			'cleared' => [ 'normal', true, true ],
			'public'  => [ 'normal', false, false ],
		];
	}

	/**
	 * A filtered secondary URL lookup must not erase the target's direct protection rule.
	 *
	 * @param bool $is_protected Protected ping target.
	 * @dataProvider dp_protected
	 */
	public function test_pingback_target_fallback( bool $is_protected ): void {
		global $wp_xmlrpc_server;

		$this->set_permalink_structure( '/%postname%/' );
		$id  = self::factory()->post->create();
		$url = get_permalink( $id );
		$this->configure( $is_protected ? $url : '/other-protected-resource/' );
		$subject = new ProtectContent();
		$subject->init();
		$previous         = $wp_xmlrpc_server;
		$wp_xmlrpc_server = Mockery::mock(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate the native callback.
		$wp_xmlrpc_server->shouldReceive( 'pingback_extensions_getPingbacks' )->times( $is_protected ? 0 : 1 )->with( $url )->andReturn( [ 'public-ping' ] );
		try {
			self::assertSame( $is_protected ? [] : [ 'public-ping' ], $subject->get_pingbacks( $url ) );
			if ( $is_protected ) {
				self::assertSame( [], $subject->get_pingbacks( home_url( '/?p=' . $id ) ) );
			}
		} finally {
			$wp_xmlrpc_server = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the server.
		}
	}

	/**
	 * Configure the same protection policy read by native request guards.
	 *
	 * @param string $rule Protected URL.
	 * @param bool   $enabled Content protection enabled.
	 */
	private function configure( string $rule, bool $enabled = true ): void {
		update_option(
			'hcaptcha_settings',
			[
				'protect_content' => $enabled ? [ 'on' ] : [],
				'protected_urls'  => $rule,
			]
		);
		hcaptcha()->init_hooks();
	}
}
