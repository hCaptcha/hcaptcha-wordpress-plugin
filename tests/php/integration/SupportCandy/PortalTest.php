<?php
/**
 * PortalTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\SupportCandy;

use HCaptcha\SupportCandy\Portal;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use Mockery;
use WPSC_Current_User;

/**
 * Test the SupportCandy portal scripts.
 *
 * @group support-candy
 */
class PortalTest extends HCaptchaWPTestCase {
	/**
	 * Native plugin entry file that provides the page setting.
	 *
	 * @var string
	 */
	protected static string $plugin = 'supportcandy/supportcandy.php';

	/**
	 * Portal script handle.
	 */
	private const HANDLE = 'hcaptcha-support-candy-portal';

	/**
	 * Protect the portal login and load SupportCandy scripts on no page of this request.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		require_once WP_PLUGIN_DIR . '/supportcandy/includes/class-wpsc-functions.php';
		require_once WP_PLUGIN_DIR . '/supportcandy/includes/class-wpsc-current-user.php';

		hcaptcha()->settings()->set( 'supportcandy_status', [ 'login' ] );
		update_option(
			'wpsc-gs-page-settings',
			[
				'load-scripts'      => 'custom',
				'load-script-pages' => [],
			]
		);
	}

	/**
	 * Remove the portal script.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		wp_dequeue_script( self::HANDLE );
		wp_deregister_script( self::HANDLE );

		parent::tearDown();
	}

	/**
	 * SupportCandy's page setting decides whether the portal script loads.
	 *
	 * @return void
	 */
	public function test_page_setting_controls_portal_script(): void {
		( new Portal() )->enqueue_scripts();

		self::assertFalse( wp_script_is( self::HANDLE ) );
	}

	/**
	 * SupportCandy 3.5.0 and older have no page setting, so the portal script loads on every page.
	 *
	 * @return void
	 */
	public function test_older_supportcandy_loads_portal_script(): void {
		$subject = Mockery::mock( Portal::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'has_scripts_page_setting' )->andReturn( false );

		$subject->enqueue_scripts();

		self::assertTrue( wp_script_is( self::HANDLE ) );
	}

	/**
	 * A missing admin page hook from other code does not stop the dashboard check.
	 *
	 * @return void
	 */
	public function test_admin_hook_accepts_null(): void {
		set_current_screen( 'dashboard' );

		try {
			( new Portal() )->enqueue_scripts( null );
		} finally {
			unset( $GLOBALS['current_screen'] );
		}

		self::assertFalse( wp_script_is( self::HANDLE ) );
	}

	/**
	 * The dashboard ticket form needs the core script before its AJAX response arrives.
	 */
	public function test_admin_ticket_form_only(): void {
		set_current_screen( 'toplevel_page_wpsc-tickets' );
		hcaptcha()->settings()->set( 'supportcandy_status', [ 'form' ] );
		hcaptcha()->form_shown = false;

		try {
			( new Portal() )->enqueue_scripts( 'toplevel_page_wpsc-tickets' );
			ob_start();
			hcaptcha()->print_footer_scripts();
			ob_end_clean();

			self::assertTrue( wp_script_is( self::HANDLE ) );
			self::assertTrue( wp_script_is( 'hcaptcha', 'registered' ) );
			wp_scripts()->all_deps( [ self::HANDLE ] );
			self::assertContains( self::HANDLE, wp_scripts()->to_do );
		} finally {
			unset( $GLOBALS['current_screen'] );
		}
	}

	/** Both editor upload handlers must enforce the File Upload setting. */
	public function test_editor_uploads(): void {
		hcaptcha()->settings()->set( 'supportcandy_status', [ 'upload' ] );
		$portal = new Portal();
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function () {};
			}
		);
		foreach ( [ 'wp_ajax_', 'wp_ajax_nopriv_' ] as $prefix ) {
			$action = $prefix . 'wpsc_tinymce_upload_file';
			self::assertSame( 0, has_action( $action, [ $portal, 'verify' ] ) );
			ob_start();
			do_action( $action );
			$response = json_decode( (string) ob_get_clean(), true );
			self::assertFalse( $response['success'] );
		}
	}

	/**
	 * Only creation by a customer requires the upload widget.
	 */
	public function test_rest_attachments(): void {
		hcaptcha()->settings()->set( 'supportcandy_status', [ 'upload' ] );
		$portal  = new Portal();
		$route   = '/supportcandy/v2/attachments';
		$request = new \WP_REST_Request( 'GET', $route );

		self::assertNull( $portal->verify_attachment( null, $request, $route ) );
		$request->set_method( 'POST' );
		self::assertWPError( $portal->verify_attachment( null, $request, $route ) );

		$current_user = WPSC_Current_User::$current_user;

		try {
			WPSC_Current_User::$current_user = (object) [ 'is_agent' => true ];

			self::assertNull( $portal->verify_attachment( null, $request, $route ) );
		} finally {
			WPSC_Current_User::$current_user = $current_user;
		}
	}
}
