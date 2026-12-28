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
				'recaptcha_forms'      => [ 'listing', 'contact', 'report_abuse' ],
			]
		);
		WP_Mock::userFunction( 'get_option' )->with( 'rtcl_single_listing_settings', [] )->andReturn(
			[
				'has_contact_form' => 'no',
				'has_report_abuse' => 'yes',
			],
			[ 'has_contact_form' => 'yes' ],
			[]
		);

		$results = ( new ClassifiedListingDetector() )->detect();

		$contact = ( new ClassifiedListingDetector() )->detect();
		self::assertCount( 2, $contact );
		self::assertSame( 'classified_contact', $contact[1]->get_surface() );
		self::assertCount( 1, ( new ClassifiedListingDetector() )->detect() );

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
	 * GiveWP accepts UI, legacy and boolean settings saved via give_update_option().
	 *
	 * @return array
	 */
	public function give_wp_settings(): array {
		return [
			'enabled'             => [ 'enabled', 'enabled', true ],
			'email off'           => [ 'disabled', 'enabled', false ],
			'captcha off'         => [ 'enabled', 'disabled', false ],
			'missing email'       => [ null, 'enabled', false ],
			'missing captcha'     => [ 'enabled', null, false ],
			'legacy on'           => [ 'on', 'yes', true ],
			'legacy yes'          => [ 'yes', 'on', true ],
			'boolean email'       => [ true, 'enabled', true ],
			'boolean captcha'     => [ 'enabled', true, true ],
			'boolean off'         => [ false, 'enabled', false ],
			'integer is not true' => [ 1, 'enabled', false ],
		];
	}

	/**
	 * GiveWP must enable both the email access form and its reCAPTCHA.
	 *
	 * @dataProvider give_wp_settings
	 *
	 * @param mixed $access   Email Access setting, or null if absent.
	 * @param mixed $captcha  reCAPTCHA setting, or null if absent.
	 * @param bool  $expected Whether the form should be detected.
	 */
	public function test_give_wp_requires_enabled_recaptcha( $access, $captcha, bool $expected ): void {
		$options = [
			'recaptcha_key'    => 'site',
			'recaptcha_secret' => 'secret',
		];
		if ( null !== $access ) {
			$options['email_access'] = $access;
		}
		if ( null !== $captcha ) {
			$options['enable_recaptcha'] = $captcha;
		}
		WP_Mock::userFunction( 'get_option' )->with( 'give_settings', [] )->andReturn( $options );

		$results = ( new GiveWPDetector() )->detect();
		self::assertCount( $expected ? 1 : 0, $results );
		if ( $expected ) {
			self::assertSame( 'give_wp_donor_dashboard', $results[0]->get_surface() );
		}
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
				'purchase_page'        => 42,
			]
		);
		WP_Mock::userFunction( 'has_block' )->with( 'edd/checkout', 42 )->andReturn( true, false );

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
		self::assertCount( 2, ( new EasyDigitalDownloadsDetector() )->detect() );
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
