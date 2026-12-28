<?php
/**
 * WP Job Openings detector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\JobOpeningsDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use WP_Mock;

/**
 * Test native job application CAPTCHA detection.
 *
 * @group migration-wizard
 */
class JobOpeningsDetectorTest extends HCaptchaTestCase {
	/**
	 * A selected Turnstile provider protects the job application form.
	 *
	 * @return void
	 */
	public function test_detect_turnstile(): void {
		WP_Mock::userFunction( 'awsm_jobs_is_new_captcha_enabled' )->andReturn( 1 );
		WP_Mock::userFunction( 'get_option' )->with( 'awsm_jobs_enable_captcha', 'none' )->andReturn( 'turnstile' );
		WP_Mock::userFunction( 'get_option' )->with( 'awsm_jobs_turnstile_site_key', '' )->andReturn( 'site' );
		WP_Mock::userFunction( 'get_option' )->with( 'awsm_jobs_turnstile_secret_key', '' )->andReturn( 'secret' );

		$results = ( new JobOpeningsDetector() )->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'turnstile', $results[0]->get_provider() );
		self::assertSame( 'wp_job_openings_form', $results[0]->get_surface() );
	}

	/**
	 * An unset provider after an upgrade defaults to no CAPTCHA.
	 */
	public function test_new_format_ignores_legacy_switch(): void {
		WP_Mock::userFunction( 'awsm_jobs_is_new_captcha_enabled' )->andReturn( 1 );
		WP_Mock::userFunction( 'get_option' )->with( 'awsm_jobs_enable_captcha', 'none' )->andReturn( 'none' );

		self::assertSame( [], ( new JobOpeningsDetector() )->detect() );
	}

	/**
	 * An older Pro version forces the legacy switch even with a stored provider.
	 */
	public function test_legacy_format_ignores_provider(): void {
		WP_Mock::userFunction( 'awsm_jobs_is_new_captcha_enabled' )->andReturn( 0 );
		WP_Mock::userFunction( 'get_option' )->with( 'awsm_jobs_enable_recaptcha', '' )->andReturn( 'enable' );
		WP_Mock::userFunction( 'get_option' )->with( 'awsm_jobs_recaptcha_site_key', '' )->andReturn( 'site' );
		WP_Mock::userFunction( 'get_option' )->with( 'awsm_jobs_recaptcha_secret_key', '' )->andReturn( 'secret' );

		$results = ( new JobOpeningsDetector() )->detect();

		self::assertSame( 'recaptcha', $results[0]->get_provider() );
	}
}
