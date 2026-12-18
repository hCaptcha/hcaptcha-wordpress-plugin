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
}
