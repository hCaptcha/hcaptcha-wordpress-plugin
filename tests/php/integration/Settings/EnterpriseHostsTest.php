<?php
/**
 * Enterprise host write permissions.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\Settings;

use HCaptcha\Settings\SettingsTransfer;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use tad\FunctionMocker\FunctionMocker;

/** Exercise the shared option boundary used by AJAX and Abilities imports. */
class EnterpriseHostsTest extends HCaptchaWPTestCase {
	/** Only an authorized Enterprise administrator may replace trusted origins. */
	public function test_enterprise_host_permissions(): void {
		$admin = $this->factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin );
		update_option(
			'hcaptcha_settings',
			[
				'api_host' => 'free.example',
				'mode'     => 'live',
				'license'  => 'enterprise',
			]
		);
		self::assertArrayNotHasKey( 'api_host', get_option( 'hcaptcha_settings' ) );
		hcaptcha()->settings()->init();

		$transfer                        = new SettingsTransfer();
		$payload                         = $transfer->build_export_payload( true );
		$payload['settings']['api_host'] = 'approved.example';
		$transfer->apply_import_payload( $payload, true );
		self::assertSame( 'https://approved.example/1/api.js', hcaptcha()->get_api_url() );

		$user = wp_set_current_user( $this->factory()->user->create() );
		$user->add_cap( 'manage_options' );
		$user->add_cap( 'manage_network_options' );
		self::assertTrue( current_user_can( 'manage_network_options' ) );
		self::assertFalse( current_user_can( 'unfiltered_html' ) );
		$payload['settings']['api_host'] = 'unauthorized.example';
		$payload['settings']['backend']  = 'unauthorized.example';
		$payload['settings']['theme']    = 'dark';
		$transfer->apply_import_payload( $payload, true );
		$saved = get_option( 'hcaptcha_settings' );
		self::assertSame( 'dark', $saved['theme'] );
		self::assertSame( 'approved.example', $saved['api_host'] );
		self::assertNotSame( 'unauthorized.example', $saved['backend'] ?? '' );

		update_option( 'hcaptcha_settings', [ 'api_host' => 'direct.example' ] );
		self::assertSame( 'approved.example', get_option( 'hcaptcha_settings' )['api_host'] );
	}

	/**
	 * A new site gets its license only after the import, so the rights of the user decide.
	 *
	 * @param string $who     Who imports the settings.
	 * @param bool   $allowed Whether the hosts are imported.
	 *
	 * @dataProvider dp_test_import_to_new_site
	 */
	public function test_import_to_new_site( string $who, bool $allowed ): void {
		$user = wp_set_current_user( 'cli' === $who ? 0 : $this->factory()->user->create( [ 'role' => 'administrator' ] ) );

		if ( 'restricted' === $who ) {
			$user->add_cap( 'unfiltered_html', false );
		}

		FunctionMocker::replace( '\HCaptcha\Helpers\Request::is_cli', 'cli' === $who );
		update_option( 'hcaptcha_settings', [ 'theme' => 'light' ] );
		hcaptcha()->settings()->init();
		self::assertSame( 'free', hcaptcha()->settings()->get_license() );

		$transfer                        = new SettingsTransfer();
		$payload                         = $transfer->build_export_payload( true );
		$payload['settings']['api_host'] = 'js.enterprise.example';
		$payload['settings']['backend']  = 'api.enterprise.example';
		$payload['settings']['theme']    = 'dark';

		self::assertNull( $transfer->apply_import_payload( $payload, true ) );

		$saved = get_option( 'hcaptcha_settings' );

		self::assertSame( 'dark', $saved['theme'] );
		self::assertSame( $allowed ? 'js.enterprise.example' : '', $saved['api_host'] ?? '' );
		self::assertSame( $allowed ? 'api.enterprise.example' : '', $saved['backend'] ?? '' );
		self::assertSame( ! $allowed, $transfer->has_skipped_hosts( $payload, true ) );

		// Without the keys, the hosts are left out by the user's choice. The default hosts are not worth a warning.
		self::assertFalse( $transfer->has_skipped_hosts( $payload, false ) );

		$payload['settings']['api_host'] = 'js.hcaptcha.com';
		$payload['settings']['backend']  = '';

		self::assertFalse( $transfer->has_skipped_hosts( $payload, true ) );
	}

	/**
	 * Data provider for test_import_to_new_site().
	 *
	 * @return array
	 */
	public function dp_test_import_to_new_site(): array {
		return [
			'WP-CLI'                                => [ 'cli', true ],
			'administrator'                         => [ 'administrator', true ],
			'administrator without unfiltered HTML' => [ 'restricted', false ],
		];
	}
}
