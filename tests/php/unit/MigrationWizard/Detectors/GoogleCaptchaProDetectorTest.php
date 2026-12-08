<?php
/**
 * GoogleCaptchaProDetector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\GoogleCaptchaProDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use WP_Mock;

/**
 * Test BestWebSoft Pro migration surfaces.
 *
 * @group migration-wizard
 */
class GoogleCaptchaProDetectorTest extends HCaptchaTestCase {
	/**
	 * Pro settings for smaller integrations produce supported migration results.
	 */
	public function test_detect_pro_forms(): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'gglcptch_options', [] )
			->andReturn(
				[
					'public_key'            => 'site-key',
					'private_key'           => 'secret-key',
					'sbscrbr'               => 1,
					'wpforo_new_topic_form' => 1,
					'cf7'                   => 1,
				]
			);

		$results  = ( new GoogleCaptchaProDetector() )->detect();
		$surfaces = array_map(
			static function ( $result ) {
				self::assertTrue( $result->is_migratable() );

				return $result->get_surface();
			},
			$results
		);

		self::assertSame( [ 'cf7_form', 'cf7_embed', 'subscriber_form', 'wpforo_new_topic' ], $surfaces );
	}

	/**
	 * The Pro detector is applicable to the Pro slug.
	 */
	public function test_is_applicable(): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'active_plugins', [] )
			->andReturn( [ 'google-captcha-pro/google-captcha-pro.php' ] );

		self::assertTrue( ( new GoogleCaptchaProDetector() )->is_applicable() );
	}
}
