<?php
/**
 * Simple Download Monitor detector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;
use HCaptcha\MigrationWizard\Detectors\SimpleDownloadMonitorDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use WP_Mock;

/**
 * Test Simple Download Monitor migration detection.
 *
 * @group migration-wizard
 */
class SimpleDownloadMonitorDetectorTest extends HCaptchaTestCase {
	/**
	 * Test either configured reCAPTCHA version.
	 *
	 * @param array $options Source settings.
	 *
	 * @dataProvider enabled_versions_provider
	 *
	 * @return void
	 */
	public function test_detect_enabled_recaptcha( array $options ): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'sdm_advanced_options', [] )
			->once()
			->andReturn( $options );

		$results = ( new SimpleDownloadMonitorDetector() )->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'simple_download_form', $results[0]->get_surface() );
		self::assertSame( DetectionResult::CONFIDENCE_HIGH, $results[0]->get_confidence() );
		self::assertTrue( $results[0]->is_migratable() );
	}

	/**
	 * Configured reCAPTCHA versions.
	 *
	 * @return array
	 */
	public function enabled_versions_provider(): array {
		return [
			'v2' => [
				[
					'recaptcha_enable'     => 'on',
					'recaptcha_site_key'   => 'site',
					'recaptcha_secret_key' => 'secret',
				],
			],
			'v3' => [
				[
					'recaptcha_v3_enable'     => 'on',
					'recaptcha_v3_site_key'   => 'site',
					'recaptcha_v3_secret_key' => 'secret',
				],
			],
		];
	}

	/**
	 * Disabled or incomplete settings do not confirm protection.
	 *
	 * @param array|string $options Source settings.
	 *
	 * @dataProvider disabled_versions_provider
	 *
	 * @return void
	 */
	public function test_detect_unconfirmed_recaptcha( $options ): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'sdm_advanced_options', [] )
			->once()
			->andReturn( $options );

		self::assertSame( [], ( new SimpleDownloadMonitorDetector() )->detect() );
	}

	/**
	 * Unconfirmed configurations.
	 *
	 * @return array
	 */
	public function disabled_versions_provider(): array {
		return [
			'disabled'      => [
				[
					'recaptcha_site_key'   => 'site',
					'recaptcha_secret_key' => 'secret',
				],
			],
			'missing key'   => [
				[
					'recaptcha_enable'   => 'on',
					'recaptcha_site_key' => 'site',
				],
			],
			'invalid value' => [
				[
					'recaptcha_enable'     => 'off',
					'recaptcha_site_key'   => 'site',
					'recaptcha_secret_key' => 'secret',
				],
			],
			'not an array'  => [ 'invalid' ],
		];
	}
}
