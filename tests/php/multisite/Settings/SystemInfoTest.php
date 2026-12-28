<?php
/**
 * SystemInfoTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\Settings;

use HCaptcha\Settings\SystemInfo;
use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Test the system info in a network.
 */
class SystemInfoTest extends WPTestCase {

	/**
	 * Load the functions of the admin area.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';
	}

	/**
	 * The administrator of a site does not see information about the whole installation.
	 *
	 * @return void
	 */
	public function test_network_info(): void {
		$site_plugins = '-- WordPress Active Plugins --';
		$network_info = [
			untrailingslashit( ABSPATH ),
			untrailingslashit( WP_CONTENT_DIR ),
			PHP_VERSION,
			'-- Network Active Plugins --',
			'-- Webserver Configuration --',
		];
		$user_id      = self::factory()->user->create( [ 'role' => 'administrator' ] );

		wp_set_current_user( $user_id );

		$info = $this->get_system_info();

		foreach ( $network_info as $item ) {
			self::assertStringNotContainsString( $item, $info );
		}

		self::assertStringNotContainsString( $site_plugins, $info );
		self::assertStringContainsString( '-- hCaptcha Info --', $info );
		self::assertStringContainsString( '-- WordPress Configuration --', $info );
		self::assertStringContainsString( 'Only a network administrator can see', $info );

		// The network allows administrators of sites to manage plugins.
		update_site_option( 'menu_items', [ 'plugins' => '1' ] );

		$info = $this->get_system_info();

		foreach ( $network_info as $item ) {
			self::assertStringNotContainsString( $item, $info );
		}

		self::assertStringContainsString( $site_plugins, $info );

		grant_super_admin( $user_id );

		$info = $this->get_system_info();

		revoke_super_admin( $user_id );

		foreach ( array_merge( $network_info, [ $site_plugins ] ) as $item ) {
			self::assertStringContainsString( $item, $info );
		}

		self::assertStringNotContainsString( 'Only a network administrator can see', $info );
	}

	/**
	 * Get the system info.
	 *
	 * @return string
	 */
	private function get_system_info(): string {
		$system_info = hcaptcha()->settings()->get_tab( SystemInfo::class );

		self::assertInstanceOf( SystemInfo::class, $system_info );

		return $system_info->get_system_info();
	}
}
