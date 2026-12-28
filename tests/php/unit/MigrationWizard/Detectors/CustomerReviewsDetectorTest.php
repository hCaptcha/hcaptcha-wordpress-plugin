<?php
/**
 * Customer Reviews detector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\CustomerReviewsDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use WP_Mock;

/**
 * Test review and Q&A CAPTCHA detection.
 *
 * @group migration-wizard
 */
class CustomerReviewsDetectorTest extends HCaptchaTestCase {
	/**
	 * Detect the selected review and Q&A providers separately.
	 *
	 * @return void
	 */
	public function test_detect_review_and_qna(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'ivole_review_forms', [] )->andReturn(
			[
				[
					'captcha' => [
						'type'       => 'turnstile',
						'site_key'   => 'site',
						'secret_key' => 'secret',
					],
				],
			]
		);
		WP_Mock::userFunction( 'get_option' )->with( 'ivole_qna_captcha_type', false )->andReturn( false, 'turnstile', 'recaptcha3', 'hcaptcha', '' );
		WP_Mock::userFunction( 'get_option' )->with( 'ivole_qna_enable_captcha', 'no' )->andReturn( 'yes' );
		WP_Mock::userFunction( 'get_option' )->with( 'ivole_qna_captcha_site_key', '' )->andReturn( 'site' );
		WP_Mock::userFunction( 'get_option' )->with( 'ivole_qna_captcha_secret_key', '' )->andReturn( 'secret' );

		$results = ( new CustomerReviewsDetector() )->detect();

		self::assertCount( 2, $results );
		self::assertSame( 'turnstile', $results[0]->get_provider() );
		self::assertSame( 'customer_reviews_review', $results[0]->get_surface() );
		self::assertSame( 'customer_reviews_qa', $results[1]->get_surface() );
		$detector = new CustomerReviewsDetector();
		self::assertSame( 'recaptcha', $results[1]->get_provider() );
		self::assertSame( 'turnstile', $detector->detect()[1]->get_provider() );
		self::assertSame( 'recaptcha', $detector->detect()[1]->get_provider() );
		self::assertCount( 1, $detector->detect() );
		self::assertCount( 1, $detector->detect() );
	}

	/**
	 * The product's own hCaptcha option is not a migration source.
	 *
	 * @return void
	 */
	public function test_skip_native_hcaptcha(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'ivole_review_forms', [] )->andReturn(
			[
				[
					'captcha' => [
						'type'       => 'hcaptcha',
						'site_key'   => 'site',
						'secret_key' => 'secret',
					],
				],
			]
		);
		WP_Mock::userFunction( 'get_option' )->with( 'ivole_qna_captcha_type', false )->andReturn( false );
		WP_Mock::userFunction( 'get_option' )->with( 'ivole_qna_enable_captcha', 'no' )->andReturn( 'no' );

		self::assertSame( [], ( new CustomerReviewsDetector() )->detect() );
	}
}
