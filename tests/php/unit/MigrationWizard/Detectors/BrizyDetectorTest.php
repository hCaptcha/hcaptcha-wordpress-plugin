<?php
/**
 * Brizy detector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\BrizyDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use Mockery;
use WP_Mock;

/**
 * Test Brizy reCAPTCHA detection.
 *
 * @group migration-wizard
 */
class BrizyDetectorTest extends HCaptchaTestCase {
	/**
	 * An account and a published form confirm reCAPTCHA.
	 */
	public function test_detect_configured_form(): void {
		WP_Mock::userFunction( 'get_posts' )->andReturn( [ 10, 20 ] );
		WP_Mock::userFunction( 'wp_cache_delete' );
		WP_Mock::userFunction( 'get_post_field' )->with( 'post_content', 10 )->andReturn( '<p>Plain page with brz-form text</p>' );
		WP_Mock::userFunction( 'get_post_field' )->with( 'post_content', 20 )->andReturn( '<form class="brz-form"></form>' );

		$subject = Mockery::mock( BrizyDetector::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'has_recaptcha_account' )->andReturn( true );

		$results = $subject->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'brizy_form', $results[0]->get_surface() );
	}

	/**
	 * A form without an account is not protected by reCAPTCHA.
	 */
	public function test_skip_without_account(): void {
		$subject = Mockery::mock( BrizyDetector::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'has_recaptcha_account' )->andReturn( false );

		self::assertSame( [], $subject->detect() );
	}

	/**
	 * An unused account does not prove a live form exists.
	 */
	public function test_skip_without_form(): void {
		WP_Mock::userFunction( 'get_posts' )->andReturn( [ 10 ] );
		WP_Mock::userFunction( 'wp_cache_delete' );
		WP_Mock::userFunction( 'get_post_field' )->with( 'post_content', 10 )->andReturn( '<p>Plain page</p>' );

		$subject = Mockery::mock( BrizyDetector::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'has_recaptcha_account' )->andReturn( true );

		self::assertSame( [], $subject->detect() );
	}
}
