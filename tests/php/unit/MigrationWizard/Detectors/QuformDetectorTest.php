<?php
/**
 * Quform detector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\QuformDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use Mockery;
use WP_Mock;

/**
 * Test Quform CAPTCHA detection.
 *
 * @group migration-wizard
 */
class QuformDetectorTest extends HCaptchaTestCase {
	/**
	 * Detect explicitly selected providers in nested form elements.
	 */
	public function test_detect_selected_providers(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'quform_options', [] )->andReturn(
			[
				'recaptchaSiteKey'   => 'site',
				'recaptchaSecretKey' => 'secret',
				'turnstileSiteKey'   => 'site',
				'turnstileSecretKey' => 'secret',
			]
		);

		$subject = Mockery::mock( QuformDetector::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_active_forms' )->andReturn(
			[
				[
					'elements' => [
						[
							'type'     => 'group',
							'elements' => [
								[
									'type'     => 'recaptcha',
									'provider' => 'recaptcha',
								],
							],
						],
						[
							'type'     => 'recaptcha',
							'provider' => 'turnstile',
						],
					],
				],
			]
		);

		$results = $subject->detect();

		self::assertCount( 2, $results );
		self::assertSame( 'recaptcha', $results[0]->get_provider() );
		self::assertSame( 'turnstile', $results[1]->get_provider() );
		self::assertSame( 'quform_form', $results[0]->get_surface() );
	}

	/**
	 * Native hCaptcha and image CAPTCHA are not old provider migrations.
	 */
	public function test_skip_other_providers(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'quform_options', [] )->andReturn(
			[
				'recaptchaSiteKey'   => 'site',
				'recaptchaSecretKey' => 'secret',
			]
		);

		$subject = Mockery::mock( QuformDetector::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_active_forms' )->andReturn(
			[
				[
					'elements' => [
						[
							'type'     => 'recaptcha',
							'provider' => 'hcaptcha',
						],
					],
				],
				[ 'elements' => [ [ 'type' => 'captcha' ] ] ],
			]
		);

		self::assertSame( [], $subject->detect() );
	}

	/**
	 * Legacy Quform elements use Google reCAPTCHA by default.
	 */
	public function test_detect_legacy_recaptcha(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'quform_options', [] )->andReturn(
			[
				'recaptchaSiteKey'   => 'site',
				'recaptchaSecretKey' => 'secret',
			]
		);

		$subject = Mockery::mock( QuformDetector::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_active_forms' )->andReturn( [ [ 'elements' => [ [ 'type' => 'recaptcha' ] ] ] ] );

		$results = $subject->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'recaptcha', $results[0]->get_provider() );
	}

	/**
	 * A form element without provider keys does not confirm active protection.
	 */
	public function test_skip_missing_keys(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'quform_options', [] )->andReturn( [] );

		self::assertSame( [], ( new QuformDetector() )->detect() );
	}
}
