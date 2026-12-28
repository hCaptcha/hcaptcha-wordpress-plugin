<?php
/**
 * Settings transfer integration tests.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\Settings;

use HCaptcha\Admin\OnboardingWizard;
use HCaptcha\Settings\General;
use HCaptcha\Settings\SettingsStorage;
use HCaptcha\Settings\SettingsTransfer;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;

/** Test the local settings preserved during transfers. */
class SettingsTransferTest extends HCaptchaWPTestCase {
	/** Legacy files must not resume a different site's setup wizard. */
	public function test_onboarding_progress_stays_local(): void {
		$key = OnboardingWizard::OPTION_NAME;
		SettingsStorage::update(
			[
				$key    => 'step 3',
				'theme' => 'dark',
			]
		);
		$transfer = new SettingsTransfer();
		$payload  = $transfer->build_export_payload();
		self::assertArrayNotHasKey( $key, $payload['settings'] );

		$payload['settings'][ $key ] = 'step 3';
		SettingsStorage::update(
			[
				$key    => 'completed',
				'theme' => 'light',
			]
		);
		hcaptcha()->settings()->init();
		self::assertNull( $transfer->apply_import_payload( $payload ) );
		self::assertSame( 'completed', SettingsStorage::get()[ $key ] );
		self::assertSame( 'dark', SettingsStorage::get()['theme'] );
	}

	/**
	 * Theme editor JSON must survive both partial imports and explicit replacement.
	 */
	public function test_import_preserves_theme_json(): void {
		$json = '{"label":"R&D","image":"/images/a.png?w=20&h=25"}';
		SettingsStorage::update(
			[
				'theme'         => 'dark',
				'config_params' => $json,
				'statistics'    => [ 'on' ],
			]
		);
		$settings = hcaptcha()->settings();
		$settings->init();

		$transfer            = new SettingsTransfer();
		$payload             = $transfer->build_export_payload();
		$payload['settings'] = [ 'theme' => 'light' ];

		self::assertNull( $transfer->apply_import_payload( $payload ) );
		self::assertSame( 'light', $settings->get( 'theme' ) );
		self::assertSame( [ 'on' ], $settings->get( 'statistics' ) );
		self::assertSame( $json, SettingsStorage::get()['config_params'] );

		$replacement         = '{"label":"D&R","image":"/images/b.png?w=25&h=20"}';
		$payload['settings'] = [ 'config_params' => $replacement ];

		self::assertNull( $transfer->apply_import_payload( $payload ) );
		self::assertSame( 'D&R', $settings->get_config_params()['label'] );
		self::assertSame( $replacement, $transfer->build_export_payload()['settings']['config_params'] );

		$payload['settings'] = [ 'config_params' => '{"label":"<b>R&D</b>","map":{},"list":[],"enabled":false}' ];

		self::assertNull( $transfer->apply_import_payload( $payload ) );
		self::assertSame( '{"label":"R&D","map":{},"list":[],"enabled":false}', SettingsStorage::get()['config_params'] );
	}

	/**
	 * Readers in the importing request must see the recalculated license.
	 *
	 * @param string $license      Previous license on the destination site.
	 * @param bool   $custom_theme Whether the site configuration reports paid features.
	 * @param string $expected     Expected destination license after import.
	 *
	 * @dataProvider dp_test_import_refreshes_license
	 */
	public function test_import_refreshes_license( string $license, bool $custom_theme, string $expected ): void {
		SettingsStorage::update(
			[
				'mode'       => General::MODE_LIVE,
				'site_key'   => 'destination-site',
				'secret_key' => 'destination-secret',
				'license'    => $license,
				'theme'      => 'light',
			]
		);
		$settings = hcaptcha()->settings();
		$settings->init();
		self::assertSame( $license, $settings->get_license() );

		$transfer            = new SettingsTransfer();
		$payload             = $transfer->build_export_payload();
		$payload['settings'] = [
			'theme'   => 'dark',
			'license' => 'free',
		];

		$response = static function () use ( $custom_theme ): array {
			return [
				'body' => wp_json_encode(
					[
						'pass'     => true,
						'features' => [ 'custom_theme' => $custom_theme ],
					]
				),
			];
		};
		add_filter( 'pre_http_request', $response );

		try {
			self::assertNull( $transfer->apply_import_payload( $payload ) );
		} finally {
			remove_filter( 'pre_http_request', $response );
		}

		self::assertSame( 'dark', $settings->get( 'theme' ) );
		self::assertSame( $expected, SettingsStorage::get()['license'] );
		self::assertSame( $expected, $settings->get_license() );
	}

	/**
	 * License changes reported by the destination site configuration.
	 *
	 * @return array
	 */
	public function dp_test_import_refreshes_license(): array {
		return [
			'keep Enterprise'    => [ 'enterprise', true, 'enterprise' ],
			'detect Pro'         => [ 'free', true, 'pro' ],
			'drop paid features' => [ 'enterprise', false, 'free' ],
		];
	}
}
