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
		WP_Mock::userFunction( 'get_option' )->with( 'awsm_jobs_enable_captcha', null )->andReturn( 'turnstile' );
		WP_Mock::userFunction( 'get_option' )->with( 'awsm_jobs_turnstile_site_key', '' )->andReturn( 'site' );
		WP_Mock::userFunction( 'get_option' )->with( 'awsm_jobs_turnstile_secret_key', '' )->andReturn( 'secret' );

		$results = ( new JobOpeningsDetector() )->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'turnstile', $results[0]->get_provider() );
		self::assertSame( 'wp_job_openings_form', $results[0]->get_surface() );
	}
}
