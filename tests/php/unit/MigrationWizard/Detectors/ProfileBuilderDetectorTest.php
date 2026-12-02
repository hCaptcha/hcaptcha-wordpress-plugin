<?php
/**
 * Profile Builder detector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\ProfileBuilderDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use WP_Mock;

/**
 * Test native CAPTCHA fields on Profile Builder forms.
 *
 * @group migration-wizard
 */
class ProfileBuilderDetectorTest extends HCaptchaTestCase {
	/**
	 * Only the forms selected for each CAPTCHA field are reported.
	 *
	 * @return void
	 */
	public function test_detect_selected_forms(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'wppb_manage_fields', [] )->andReturn(
			[
				[
					'field'            => 'reCAPTCHA',
					'public-key'       => 'site',
					'private-key'      => 'secret',
					'captcha-pb-forms' => 'pb_register',
					'captcha-wp-forms' => 'default_wp_comments',
				],
				[
					'field'                => 'Turnstile',
					'turnstile-site-key'   => 'site',
					'turnstile-secret-key' => 'secret',
					'turnstile-pb-forms'   => 'pb_login,pb_recover_password',
				],
			]
		);

		$results = ( new ProfileBuilderDetector() )->detect();

		self::assertCount( 4, $results );
		self::assertSame( 'profile_builder_register', $results[0]->get_surface() );
		self::assertSame( 'recaptcha', $results[0]->get_provider() );
		self::assertSame( 'wp_comment', $results[1]->get_surface() );
		self::assertSame( 'profile_builder_login', $results[2]->get_surface() );
		self::assertSame( 'profile_builder_lost_pass', $results[3]->get_surface() );
		self::assertSame( 'turnstile', $results[3]->get_provider() );
	}

	/**
	 * WordPress forms can be protected without selecting Profile Builder forms.
	 *
	 * @return void
	 */
	public function test_detect_wordpress_form_only(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'wppb_manage_fields', [] )->andReturn(
			[
				[
					'field'            => 'reCAPTCHA',
					'public-key'       => 'site',
					'private-key'      => 'secret',
					'captcha-wp-forms' => 'default_wp_login',
				],
			]
		);

		$results = ( new ProfileBuilderDetector() )->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'wp_login', $results[0]->get_surface() );
	}
}
