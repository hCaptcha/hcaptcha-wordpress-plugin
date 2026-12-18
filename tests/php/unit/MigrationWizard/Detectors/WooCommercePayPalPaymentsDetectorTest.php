<?php
/**
 * WooCommerce PayPal Payments detector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;
use HCaptcha\MigrationWizard\Detectors\WooCommercePayPalPaymentsDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use WP_Mock;

/**
 * Test PayPal Payments migration detection.
 *
 * @group migration-wizard
 */
class WooCommercePayPalPaymentsDetectorTest extends HCaptchaTestCase {
	/**
	 * Enabled native reCAPTCHA produces a reviewable migration.
	 */
	public function test_detect_enabled_recaptcha(): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'woocommerce_ppcp-recaptcha_settings', [] )
			->once()
			->andReturn(
				[
					'enabled'       => 'yes',
					'site_key_v3'   => 'v3-site',
					'secret_key_v3' => 'v3-secret',
					'site_key_v2'   => 'v2-site',
					'secret_key_v2' => 'v2-secret',
				]
			);

		$results = ( new WooCommercePayPalPaymentsDetector() )->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'paypal_payments_button', $results[0]->get_surface() );
		self::assertSame( DetectionResult::CONFIDENCE_HIGH, $results[0]->get_confidence() );
		self::assertTrue( $results[0]->is_migratable() );
	}

	/**
	 * Disabled native reCAPTCHA produces no migration.
	 */
	public function test_detect_disabled_recaptcha(): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'woocommerce_ppcp-recaptcha_settings', [] )
			->once()
			->andReturn( [ 'enabled' => 'no' ] );

		self::assertSame( [], ( new WooCommercePayPalPaymentsDetector() )->detect() );
	}

	/**
	 * An incomplete key pair cannot activate the native protection.
	 */
	public function test_detect_incomplete_keys(): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'woocommerce_ppcp-recaptcha_settings', [] )
			->once()
			->andReturn(
				[
					'enabled'       => 'yes',
					'site_key_v3'   => 'v3-site',
					'secret_key_v3' => 'v3-secret',
					'site_key_v2'   => 'v2-site',
				]
			);

		self::assertSame( [], ( new WooCommercePayPalPaymentsDetector() )->detect() );
	}
}
