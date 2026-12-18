<?php
/**
 * Enterprise host write permissions.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\Settings;

use HCaptcha\Settings\SettingsTransfer;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;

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
}
