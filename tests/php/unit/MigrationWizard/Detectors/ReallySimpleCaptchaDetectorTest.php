<?php
/**
 * Really Simple CAPTCHA detector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\ReallySimpleCaptchaDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use WP_Mock;

/**
 * Test Really Simple CAPTCHA migration detection.
 *
 * @group migration-wizard
 */
class ReallySimpleCaptchaDetectorTest extends HCaptchaTestCase {
	/**
	 * A saved form with both tags can use the replacement mode.
	 */
	public function test_detect_form_with_captcha_tags(): void {
		WP_Mock::userFunction( 'get_posts' )->once()->andReturn( [ 12, 34 ] );
		WP_Mock::userFunction( 'get_post_meta' )
			->with( 12, '_form', true )
			->once()
			->andReturn( '[text name]' );
		WP_Mock::userFunction( 'get_post_meta' )
			->with( 34, '_form', true )
			->once()
			->andReturn( '[captchac code] [captchar code]' );

		$results = ( new ReallySimpleCaptchaDetector() )->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'really_simple_captcha', $results[0]->get_provider() );
		self::assertSame( 'cf7_replace_rsc', $results[0]->get_surface() );
		self::assertSame( 'replace_rsc', $results[0]->get_hcaptcha_option_value() );
		self::assertTrue( $results[0]->is_migratable() );
	}

	/**
	 * A single CAPTCHA tag cannot be replaced safely.
	 */
	public function test_detect_ignores_incomplete_form(): void {
		WP_Mock::userFunction( 'get_posts' )->once()->andReturn( [ 12 ] );
		WP_Mock::userFunction( 'get_post_meta' )
			->with( 12, '_form', true )
			->once()
			->andReturn( '[captchac code]' );

		self::assertSame( [], ( new ReallySimpleCaptchaDetector() )->detect() );
	}
}
