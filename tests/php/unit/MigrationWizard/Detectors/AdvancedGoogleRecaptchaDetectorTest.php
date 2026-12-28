<?php
/**
 * AdvancedGoogleRecaptchaDetectorTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;
use HCaptcha\MigrationWizard\Detectors\AdvancedGoogleRecaptchaDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use tad\FunctionMocker\FunctionMocker;
use WP_Mock;

/**
 * Test AdvancedGoogleRecaptchaDetector class.
 *
 * @group migration-wizard
 */
class AdvancedGoogleRecaptchaDetectorTest extends HCaptchaTestCase {

	/**
	 * Test get_source_plugin.
	 *
	 * @return void
	 */
	public function test_get_source_plugin(): void {
		$detector = new AdvancedGoogleRecaptchaDetector();

		self::assertSame( 'advanced-google-recaptcha/advanced-google-recaptcha.php', $detector->get_source_plugin() );
	}

	/**
	 * Test get_source_name.
	 *
	 * @return void
	 */
	public function test_get_source_name(): void {
		$detector = new AdvancedGoogleRecaptchaDetector();

		self::assertSame( 'Advanced Google reCAPTCHA', $detector->get_source_name() );
	}

	/**
	 * Test is_applicable when the plugin is active.
	 *
	 * @return void
	 */
	public function test_is_applicable_true(): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'active_plugins', [] )
			->andReturn( [ 'advanced-google-recaptcha/advanced-google-recaptcha.php' ] );

		$detector = new AdvancedGoogleRecaptchaDetector();

		self::assertTrue( $detector->is_applicable() );
	}

	/**
	 * Test is_applicable when the plugin is not active.
	 *
	 * @return void
	 */
	public function test_is_applicable_false(): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'active_plugins', [] )
			->andReturn( [] );

		$detector = new AdvancedGoogleRecaptchaDetector();

		self::assertFalse( $detector->is_applicable() );
	}

	/**
	 * Test detect with enabled surfaces and reCAPTCHA v2.
	 *
	 * @return void
	 */
	public function test_detect_with_surfaces(): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'wpcaptcha_options', [] )
			->andReturn(
				[
					'captcha'                       => 'recaptchav2',
					'captcha_show_login'            => 1,
					'captcha_show_wp_registration'  => 1,
					'captcha_show_wp_lost_password' => 0,
					'captcha_show_wp_comment'       => 1,
					'captcha_show_woo_registration' => 0,
					'captcha_show_woo_checkout'     => 1,
				]
			);

		$detector = new AdvancedGoogleRecaptchaDetector();
		$results  = $detector->detect();

		self::assertSame(
			[ 'wp_comment', 'wp_login', 'wp_register' ],
			array_map(
				static function ( DetectionResult $result ): string {
					return $result->get_surface();
				},
				$results
			)
		);
		self::assertSame( 'recaptcha', $results[0]->get_provider() );
		self::assertSame( DetectionResult::CONFIDENCE_HIGH, $results[0]->get_confidence() );
	}

	/**
	 * Shared native switches report every form they protect while its plugin is loaded.
	 *
	 * @return void
	 */
	public function test_detect_shared_switches_with_commerce_plugins(): void {
		FunctionMocker::replace(
			'class_exists',
			static function ( string $class_name ): bool {
				return in_array( $class_name, [ 'WooCommerce', 'Easy_Digital_Downloads' ], true );
			}
		);
		WP_Mock::userFunction( 'get_option' )
			->with( 'wpcaptcha_options', [] )
			->andReturn(
				[
					'captcha'                       => 'recaptchav2',
					'captcha_show_login'            => 1,
					'captcha_show_wp_lost_password' => 1,
				]
			);

		$results = ( new AdvancedGoogleRecaptchaDetector() )->detect();

		self::assertSame(
			[ 'wp_login', 'wc_login', 'edd_login', 'wp_lost_password', 'wc_lost_password' ],
			array_map(
				static function ( DetectionResult $result ): string {
					return $result->get_surface();
				},
				$results
			)
		);
	}

	/**
	 * Test get_surface_map() without and with WooCommerce and Easy Digital Downloads.
	 *
	 * @return void
	 */
	public function test_get_surface_map(): void {
		$loaded = [];

		FunctionMocker::replace(
			'class_exists',
			static function ( string $class_name ) use ( &$loaded ): bool {
				return in_array( $class_name, $loaded, true );
			}
		);

		$map = AdvancedGoogleRecaptchaDetector::get_surface_map();

		self::assertSame( [ 'wp_login' ], $map['captcha_show_login'] );
		self::assertSame( [ 'wp_lost_password' ], $map['captcha_show_wp_lost_password'] );
		self::assertSame( [], $map['captcha_show_woo_checkout'] );
		self::assertSame( [], $map['captcha_show_woo_registration'] );
		self::assertSame( [], $map['captcha_show_edd_registration'] );
		self::assertSame( [ 'wp_comment' ], $map['captcha_show_wp_comment'] );

		$loaded = [ 'WooCommerce', 'Easy_Digital_Downloads' ];
		$map    = AdvancedGoogleRecaptchaDetector::get_surface_map();

		self::assertSame( [ 'wp_login', 'wc_login', 'edd_login' ], $map['captcha_show_login'] );
		self::assertSame( [ 'wp_lost_password', 'wc_lost_password' ], $map['captcha_show_wp_lost_password'] );
		self::assertSame( [ 'wc_checkout', 'wc_order_pay' ], $map['captcha_show_woo_checkout'] );
		self::assertSame( [ 'wc_register' ], $map['captcha_show_woo_registration'] );
		self::assertSame( [ 'edd_register' ], $map['captcha_show_edd_registration'] );
	}

	/**
	 * Test detect with reCAPTCHA v3.
	 *
	 * @return void
	 */
	public function test_detect_with_v3(): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'wpcaptcha_options', [] )
			->andReturn(
				[
					'captcha'            => 'recaptchav3',
					'captcha_show_login' => 1,
				]
			);

		$detector = new AdvancedGoogleRecaptchaDetector();
		$results  = $detector->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'wp_login', $results[0]->get_surface() );
	}

	/**
	 * Test detect with captcha disabled.
	 *
	 * @return void
	 */
	public function test_detect_captcha_disabled(): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'wpcaptcha_options', [] )
			->andReturn(
				[
					'captcha'            => 'disabled',
					'captcha_show_login' => 1,
				]
			);

		$detector = new AdvancedGoogleRecaptchaDetector();
		$results  = $detector->detect();

		self::assertSame( [], $results );
	}

	/**
	 * Test detect with builtin captcha.
	 *
	 * @return void
	 */
	public function test_detect_captcha_builtin(): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'wpcaptcha_options', [] )
			->andReturn(
				[
					'captcha'            => 'builtin',
					'captcha_show_login' => 1,
				]
			);

		$detector = new AdvancedGoogleRecaptchaDetector();
		$results  = $detector->detect();

		self::assertSame( [], $results );
	}

	/**
	 * Test detect with empty options.
	 *
	 * @return void
	 */
	public function test_detect_empty_options(): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'wpcaptcha_options', [] )
			->andReturn( [] );

		$detector = new AdvancedGoogleRecaptchaDetector();
		$results  = $detector->detect();

		self::assertSame( [], $results );
	}
}
