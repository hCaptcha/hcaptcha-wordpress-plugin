<?php
/**
 * Modern Events Calendar detector tests.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;
use HCaptcha\MigrationWizard\Detectors\MECDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use WP_Mock;

/**
 * Test MEC migration detection.
 *
 * @group migration-wizard
 */
class MECDetectorTest extends HCaptchaTestCase {
	/**
	 * Check source identity and active-plugin detection.
	 *
	 * @return void
	 */
	public function test_source_and_applicability(): void {
		$detector = new MECDetector();

		self::assertSame( 'modern-events-calendar/mec.php', $detector->get_source_plugin() );
		self::assertSame( 'Modern Events Calendar Pro', $detector->get_source_name() );

		WP_Mock::userFunction( 'get_option' )
			->with( 'active_plugins', [] )
			->andReturn( [ 'modern-events-calendar/mec.php' ], [] );

		self::assertTrue( $detector->is_applicable() );
		self::assertFalse( $detector->is_applicable() );
	}

	/**
	 * Each MEC provider maps an enabled booking form to hCaptcha booking.
	 *
	 * @param array  $settings MEC CAPTCHA settings.
	 * @param string $provider Expected provider.
	 * @dataProvider dp_booking_providers
	 * @return void
	 */
	public function test_detect_booking( array $settings, string $provider ): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'mec_options', [] )
			->andReturn( [ 'settings' => $settings ] );

		$results = ( new MECDetector() )->detect();

		self::assertCount( 1, $results );
		self::assertSame( $provider, $results[0]->get_provider() );
		self::assertSame( 'mec_booking', $results[0]->get_surface() );
		self::assertSame( DetectionResult::CONFIDENCE_HIGH, $results[0]->get_confidence() );
		self::assertSame( DetectionResult::STATUS_SUPPORTED, $results[0]->get_support_status() );
		self::assertSame( 'mec_status', $results[0]->get_hcaptcha_option_key() );
		self::assertSame( 'booking', $results[0]->get_hcaptcha_option_value() );
		self::assertTrue( $results[0]->is_migratable() );
	}

	/**
	 * Disabling the booking module leaves frontend submissions independent.
	 *
	 * @param array  $settings MEC CAPTCHA settings.
	 * @param string $provider Expected provider.
	 * @dataProvider dp_booking_providers
	 */
	public function test_disabled_booking_module( array $settings, string $provider ): void {
		$settings['booking_status']          = '0';
		$settings['google_recaptcha_fes']    = '1';
		$settings['google_recaptcha_v3_fes'] = '1';
		$settings['mtcaptcha_fes']           = '1';
		WP_Mock::userFunction( 'get_option' )
			->with( 'mec_options', [] )
			->andReturn( [ 'settings' => $settings ] );

		$results = ( new MECDetector() )->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'mec_fes', $results[0]->get_surface() );
		self::assertSame( $provider, $results[0]->get_provider() );
	}

	/**
	 * MEC Frontend Event Submission can migrate separately from booking.
	 *
	 * @return void
	 */
	public function test_detect_fes_as_migratable(): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'mec_options', [] )
			->andReturn(
				[
					'settings' => [
						'mtcaptcha_status'     => '1',
						'mtcaptcha_sitekey'    => 'site-key',
						'mtcaptcha_privatekey' => 'private-key',
						'mtcaptcha_booking'    => '1',
						'mtcaptcha_fes'        => '1',
					],
				]
			);

		$results = ( new MECDetector() )->detect();

		self::assertCount( 2, $results );
		self::assertTrue( $results[0]->is_migratable() );
		self::assertSame( 'mec_fes', $results[1]->get_surface() );
		self::assertSame( 'Modern Events Calendar Frontend Event Submission', $results[1]->get_surface_label() );
		self::assertSame( DetectionResult::STATUS_SUPPORTED, $results[1]->get_support_status() );
		self::assertSame( 'fes', $results[1]->get_hcaptcha_option_value() );
		self::assertTrue( $results[1]->is_migratable() );
	}

	/**
	 * Inactive or incomplete MEC CAPTCHA configuration is not an active surface.
	 *
	 * @param mixed $options MEC option value.
	 * @dataProvider dp_inactive_options
	 * @return void
	 */
	public function test_detect_inactive_or_incomplete( $options ): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'mec_options', [] )
			->andReturn( $options );

		self::assertSame( [], ( new MECDetector() )->detect() );
	}

	/**
	 * A higher-priority MEC provider blocks later providers if its keys are missing.
	 *
	 * @return void
	 */
	public function test_detect_respects_mec_provider_priority(): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'mec_options', [] )
			->andReturn(
				[
					'settings' => [
						'google_recaptcha_status'  => '1',
						'google_recaptcha_booking' => '1',
						'mtcaptcha_status'         => '1',
						'mtcaptcha_booking'        => '1',
						'mtcaptcha_sitekey'        => 'site-key',
						'mtcaptcha_privatekey'     => 'private-key',
					],
				]
			);

		self::assertSame( [], ( new MECDetector() )->detect() );
	}

	/**
	 * Provider cases for booking detection.
	 *
	 * @return array
	 */
	public function dp_booking_providers(): array {
		return [
			'reCAPTCHA v2' => [
				[
					'google_recaptcha_status'    => '1',
					'google_recaptcha_sitekey'   => 'site-key',
					'google_recaptcha_secretkey' => 'secret-key',
					'google_recaptcha_booking'   => '1',
				],
				'recaptcha',
			],
			'reCAPTCHA v3' => [
				[
					'google_recaptcha_v3_status'    => '1',
					'google_recaptcha_v3_sitekey'   => 'site-key',
					'google_recaptcha_v3_secretkey' => 'secret-key',
					'google_recaptcha_v3_booking'   => '1',
				],
				'recaptcha',
			],
			'MTCaptcha'    => [
				[
					'mtcaptcha_status'     => '1',
					'mtcaptcha_sitekey'    => 'site-key',
					'mtcaptcha_privatekey' => 'private-key',
					'mtcaptcha_booking'    => '1',
				],
				'mtcaptcha',
			],
		];
	}

	/**
	 * Cases with no active MEC CAPTCHA on booking or FES.
	 *
	 * @return array
	 */
	public function dp_inactive_options(): array {
		return [
			'non-array option'    => [ false ],
			'missing settings'    => [ [] ],
			'invalid settings'    => [ [ 'settings' => 'invalid' ] ],
			'disabled provider'   => [
				[
					'settings' => [
						'google_recaptcha_status'    => '0',
						'google_recaptcha_sitekey'   => 'site-key',
						'google_recaptcha_secretkey' => 'secret-key',
						'google_recaptcha_booking'   => '1',
					],
				],
			],
			'missing secret'      => [
				[
					'settings' => [
						'google_recaptcha_status'  => '1',
						'google_recaptcha_sitekey' => 'site-key',
						'google_recaptcha_booking' => '1',
					],
				],
			],
			'whitespace site'     => [
				[
					'settings' => [
						'mtcaptcha_status'     => '1',
						'mtcaptcha_sitekey'    => '   ',
						'mtcaptcha_privatekey' => 'private-key',
						'mtcaptcha_booking'    => '1',
					],
				],
			],
			'no enabled location' => [
				[
					'settings' => [
						'mtcaptcha_status'     => '1',
						'mtcaptcha_sitekey'    => 'site-key',
						'mtcaptcha_privatekey' => 'private-key',
						'mtcaptcha_booking'    => '0',
						'mtcaptcha_fes'        => '0',
					],
				],
			],
		];
	}
}
