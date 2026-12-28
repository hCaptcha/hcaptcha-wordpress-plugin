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
	 * Set up the WordPress cache functions used by each scan.
	 */
	public function setUp(): void {
		parent::setUp();

		WP_Mock::userFunction( 'wp_using_ext_object_cache' )->andReturn( false );
		WP_Mock::userFunction( 'wp_cache_delete' );
	}

	/**
	 * An account and a published form confirm reCAPTCHA.
	 */
	public function test_detect_configured_form(): void {
		WP_Mock::userFunction( 'get_posts' )->andReturn( [ 10, 20 ] );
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

	/** A published popup can contain a form only in its compiled sections. */
	public function test_compiled_sections(): void {
		WP_Mock::userFunction( 'get_posts' )->andReturnUsing(
			static function ( $args ) {
				return [ 'brizy-global-block', 'editor-popup' ] === $args['post_type'] ? [ 42 ] : [];
			}
		);
		WP_Mock::userFunction( 'get_post_type' )->with( 42 )->andReturn( 'editor-popup' );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Native Brizy metadata.
		$data = base64_encode( '{"blocks":[{"html":"<form class=brz-form></form>"}]}' );
		WP_Mock::userFunction( 'get_post_meta' )->with( 42, 'brizy-compiled-sections', true )->andReturn( $data );
		$subject = Mockery::mock( BrizyDetector::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'has_recaptcha_account' )->andReturn( true );
		self::assertSame( 'brizy_form', $subject->detect()[0]->get_surface() );
	}

	/**
	 * An unused account does not prove a live form exists.
	 */
	public function test_skip_without_form(): void {
		WP_Mock::userFunction( 'get_post_meta' )->andReturn( '' );
		WP_Mock::userFunction( 'get_posts' )->andReturn( [ 10 ] );
		WP_Mock::userFunction( 'get_post_field' )->with( 'post_content', 10 )->andReturn( '<p>Plain page</p>' );

		$subject = Mockery::mock( BrizyDetector::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'has_recaptcha_account' )->andReturn( true );

		self::assertSame( [], $subject->detect() );
	}
}
