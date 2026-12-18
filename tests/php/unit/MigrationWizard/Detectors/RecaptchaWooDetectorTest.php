<?php
/**
 * ReCAPTCHA for WooCommerce detector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\RecaptchaWooDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use WP_Mock;

/**
 * Test migration from reCAPTCHA for WooCommerce.
 *
 * @group migration-wizard
 */
class RecaptchaWooDetectorTest extends HCaptchaTestCase {
	/**
	 * Enabled WordPress and WooCommerce forms are mapped individually.
	 */
	public function test_detect_enabled_surfaces(): void {
		$options = [
			'active_plugins'     => [ 'recaptcha-woo/recaptcha-woo.php', 'woocommerce/woocommerce.php' ],
			'rcfwc_key'          => 'site-key',
			'rcfwc_secret'       => 'secret-key',
			'rcfwc_login'        => 'on',
			'rcfwc_woo_reset'    => 'on',
			'rcfwc_woo_checkout' => 'on',
		];

		WP_Mock::userFunction( 'get_option' )->andReturnUsing(
			static function ( $option, $fallback = false ) use ( $options ) {
				return $options[ $option ] ?? $fallback;
			}
		);

		$results  = ( new RecaptchaWooDetector() )->detect();
		$surfaces = array_map(
			static function ( $result ) {
				return $result->get_surface();
			},
			$results
		);

		self::assertSame( [ 'wp_login', 'wp_lost_password', 'wc_lost_password', 'wc_checkout' ], $surfaces );
		self::assertTrue( $results[3]->is_migratable() );
	}

	/**
	 * Missing keys and inactive WooCommerce cannot create false WooCommerce migrations.
	 */
	public function test_missing_keys_or_woocommerce(): void {
		$options = [
			'active_plugins'     => [ 'recaptcha-woo/recaptcha-woo.php' ],
			'rcfwc_key'          => 'site-key',
			'rcfwc_secret'       => '',
			'rcfwc_login'        => 'on',
			'rcfwc_woo_checkout' => 'on',
		];

		WP_Mock::userFunction( 'get_option' )->andReturnUsing(
			static function ( $option, $fallback = false ) use ( &$options ) {
				return $options[ $option ] ?? $fallback;
			}
		);

		$detector = new RecaptchaWooDetector();

		self::assertSame( [], $detector->detect() );

		$options['rcfwc_secret'] = 'secret-key';

		$results = $detector->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'wp_login', $results[0]->get_surface() );
	}
}
