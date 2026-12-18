<?php
/**
 * Additional integration detector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\ClassifiedListingDetector;
use HCaptcha\MigrationWizard\Detectors\EasyDigitalDownloadsDetector;
use HCaptcha\MigrationWizard\Detectors\GiveWPDetector;
use HCaptcha\MigrationWizard\Detectors\SupportCandyDetector;
use HCaptcha\MigrationWizard\Detectors\WPForoDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use WP_Mock;

/**
 * Verify that only configured legacy CAPTCHA forms become migration candidates.
 *
 * @group migration-wizard
 */
class AdditionalIntegrationDetectorsTest extends HCaptchaTestCase {
	/**
	 * Classified Listing uses a per-form reCAPTCHA list.
	 *
	 * @return void
	 */
	public function test_classified_listing_detects_selected_forms_only(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'rtcl_misc_settings', [] )->andReturn(
			[
				'recaptcha_site_key'   => 'site',
				'recaptcha_secret_key' => 'secret',
				'recaptcha_forms'      => [ 'listing', 'report_abuse' ],
			]
		);

		$results = ( new ClassifiedListingDetector() )->detect();

		self::assertSame(
			[ 'classified_listing', 'classified_report_abuse' ],
			array_map(
				static function ( $result ) {
					return $result->get_surface();
				},
				$results
			)
		);
	}

	/**
	 * GiveWP's enabled option and keys must all be present.
	 *
	 * @return void
	 */
	public function test_give_wp_requires_enabled_recaptcha(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'give_settings', [] )->andReturn(
			[
				'enable_recaptcha' => 'disabled',
				'recaptcha_key'    => 'site',
				'recaptcha_secret' => 'secret',
			],
			[
				'enable_recaptcha' => 'enabled',
				'recaptcha_key'    => 'site',
				'recaptcha_secret' => 'secret',
			]
		);

		$detector = new GiveWPDetector();

		self::assertSame( [], $detector->detect() );
		self::assertSame( 'give_wp_donor_dashboard', $detector->detect()[0]->get_surface() );
	}

	/**
	 * SupportCandy upload validation is limited to reCAPTCHA v3.
	 *
	 * @return void
	 */
	public function test_support_candy_v3_includes_upload(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'wpsc-recaptcha-settings', [] )->andReturn(
			[
				'captcha-provider'     => 'google-recaptcha',
				'recaptcha-version'    => 3,
				'recaptcha-site-key'   => 'site',
				'recaptcha-secret-key' => 'secret',
			]
		);

		$results = ( new SupportCandyDetector() )->detect();

		self::assertCount( 5, $results );
		self::assertSame( 'supportcandy_upload', $results[4]->get_surface() );
	}

	/**
	 * SupportCandy Turnstile does not protect uploads.
	 *
	 * @return void
	 */
	public function test_support_candy_turnstile_excludes_upload(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'wpsc-recaptcha-settings', [] )->andReturn(
			[
				'captcha-provider'      => 'cloudflare-turnstile',
				'cloudflare-site-key'   => 'site',
				'cloudflare-secret-key' => 'secret',
			]
		);

		$results = ( new SupportCandyDetector() )->detect();

		self::assertCount( 4, $results );
		self::assertSame( 'turnstile', $results[0]->get_provider() );
	}

	/**
	 * WpForo own forms and WordPress forms have separate switches.
	 *
	 * @return void
	 */
	public function test_wpforo_detects_enabled_forms_only(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'wpforo_recaptcha', [] )->andReturn(
			[
				'site_key'          => 'site',
				'secret_key'        => 'secret',
				'topic_editor'      => true,
				'wpf_lostpass_form' => true,
				'login_form'        => true,
			]
		);

		$results = ( new WPForoDetector() )->detect();

		self::assertSame(
			[ 'wpforo_new_topic', 'wpforo_lost_password', 'wp_login' ],
			array_map(
				static function ( $result ) {
					return $result->get_surface();
				},
				$results
			)
		);
	}

	/**
	 * EDD provides Turnstile for account forms and selected checkout modes.
	 *
	 * @return void
	 */
	public function test_edd_detects_provider_and_checkout_switch(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'edd_settings', [] )->andReturn(
			[
				'captcha_provider'     => 'turnstile',
				'turnstile_site_key'   => 'site',
				'turnstile_secret_key' => 'secret',
				'recaptcha_checkout'   => 'always',
			]
		);

		$results = ( new EasyDigitalDownloadsDetector() )->detect();

		self::assertSame(
			[ 'edd_register', 'edd_lost_password', 'edd_checkout' ],
			array_map(
				static function ( $result ) {
					return $result->get_surface();
				},
				$results
			)
		);
		self::assertSame( 'turnstile', $results[0]->get_provider() );
	}

	/**
	 * EDD must not migrate when the provider is switched off.
	 *
	 * @return void
	 */
	public function test_edd_skips_disabled_provider(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'edd_settings', [] )->andReturn(
			[
				'captcha_provider'     => 'none',
				'recaptcha_site_key'   => 'site',
				'recaptcha_secret_key' => 'secret',
			]
		);

		self::assertSame( [], ( new EasyDigitalDownloadsDetector() )->detect() );
	}
}
