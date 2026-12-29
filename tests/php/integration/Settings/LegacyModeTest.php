<?php
/**
 * LegacyModeTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\Settings;

use HCaptcha\Migrations\Migrations;
use HCaptcha\Settings\General;
use HCaptcha\Settings\PluginSettingsBase;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;

/**
 * Existing live credentials must not inherit a new-install test-mode default.
 */
class LegacyModeTest extends HCaptchaWPTestCase {

	/**
	 * Consolidated settings saved before the mode field retain their live keys.
	 */
	public function test_configured_keys_without_mode_remain_live(): void {
		update_option(
			PluginSettingsBase::OPTION_NAME,
			[
				'site_key'   => 'live-site',
				'secret_key' => 'live-secret',
			]
		);
		hcaptcha()->settings()->refresh_settings();

		self::assertSame( General::MODE_LIVE, hcaptcha()->settings()->get_mode() );
		self::assertSame( General::MODE_LIVE, hcaptcha()->settings()->get( 'mode' ) );
		self::assertSame( 'live-site', hcaptcha()->settings()->get_site_key() );
		self::assertSame( 'live-secret', hcaptcha()->settings()->get_secret_key() );
	}

	/**
	 * A mode selected by the administrator, including one set for this request, wins.
	 */
	public function test_explicit_mode_and_new_install_defaults_are_preserved(): void {
		delete_option( PluginSettingsBase::OPTION_NAME );
		hcaptcha()->settings()->refresh_settings();
		self::assertSame( General::MODE_TEST_PUBLISHER, hcaptcha()->settings()->get_mode() );

		update_option(
			PluginSettingsBase::OPTION_NAME,
			[
				'site_key'   => 'live-site',
				'secret_key' => 'live-secret',
				'mode'       => General::MODE_TEST_ENTERPRISE_SAFE_END_USER,
			]
		);
		hcaptcha()->settings()->refresh_settings();
		self::assertSame( General::MODE_TEST_ENTERPRISE_SAFE_END_USER, hcaptcha()->settings()->get_mode() );
		self::assertSame( General::MODE_TEST_ENTERPRISE_SAFE_END_USER_SITE_KEY, hcaptcha()->settings()->get_site_key() );

		hcaptcha()->settings()->set( 'mode', General::MODE_LIVE );
		self::assertSame( General::MODE_LIVE, hcaptcha()->settings()->get_mode() );
	}

	/**
	 * The 1.x import persists live mode, without replacing an explicit modern mode.
	 */
	public function test_legacy_import_persists_live_mode(): void {
		foreach ( [ null, General::MODE_TEST_PUBLISHER ] as $mode ) {
			delete_option( Migrations::LEGACY_IMPORT_FIELDS );
			delete_option( Migrations::LEGACY_IMPORT_COMPLETE );
			update_option( 'hcaptcha_api_key', 'legacy-site' );
			update_option( 'hcaptcha_secret_key', 'legacy-secret' );
			update_option( PluginSettingsBase::OPTION_NAME, null === $mode ? [] : [ 'mode' => $mode ] );
			$subject = new Migrations();
			$method  = $this->set_method_accessibility( $subject, 'migrate_200' );

			self::assertTrue( $method->invoke( $subject ) );
			$stored = get_option( PluginSettingsBase::OPTION_NAME );
			self::assertSame( $mode ?? General::MODE_LIVE, $stored['mode'] ?? null );
			self::assertSame( 'legacy-site', $stored['site_key'] );
			self::assertSame( 'legacy-secret', $stored['secret_key'] );
		}
	}
}
