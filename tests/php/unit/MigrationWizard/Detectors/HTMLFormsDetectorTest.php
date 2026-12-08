<?php
/**
 * HTML Forms detector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\HTMLFormsDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use WP_Mock;

/**
 * Test the global HTML Forms reCAPTCHA setting.
 *
 * @group migration-wizard
 */
class HTMLFormsDetectorTest extends HCaptchaTestCase {
	/**
	 * A configured provider on an available form is detected.
	 *
	 * @return void
	 */
	public function test_detect_recaptcha(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'hf_settings', [] )->andReturn(
			[
				'google_recaptcha' => [
					'site_key'   => 'site',
					'secret_key' => 'secret',
				],
			]
		);
		WP_Mock::userFunction( 'get_posts' )->andReturn( [ 12 ] );

		$results = ( new HTMLFormsDetector() )->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'html_forms_form', $results[0]->get_surface() );
	}
}
