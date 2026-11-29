<?php
/**
 * Password Protected detector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\PasswordProtectedDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use WP_Mock;

/**
 * Test Password Protected reCAPTCHA detection.
 *
 * @group migration-wizard
 */
class PasswordProtectedDetectorTest extends HCaptchaTestCase {
	/**
	 * A configured active version is migratable.
	 *
	 * @param string $version reCAPTCHA version.
	 * @param string $prefix  Key prefix.
	 *
	 * @dataProvider version_provider
	 */
	public function test_detect_enabled_version( string $version, string $prefix ): void {
		WP_Mock::userFunction( 'get_option' )->with( 'password_protected_recaptcha', [] )->andReturn(
			[
				'enable'                => 1,
				'version'               => $version,
				$prefix . '_site_key'   => 'site',
				$prefix . '_secret_key' => 'secret',
			]
		);

		$results = ( new PasswordProtectedDetector() )->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'password_protected_form', $results[0]->get_surface() );
		self::assertTrue( $results[0]->is_migratable() );
	}

	/**
	 * Supported reCAPTCHA versions.
	 *
	 * @return array
	 */
	public function version_provider(): array {
		return [
			'v2' => [ 'google_recaptcha_v2', 'v2' ],
			'v3' => [ 'google_recaptcha_v3', 'v3' ],
		];
	}

	/**
	 * Disabled protection and incomplete keys do not confirm a migration.
	 *
	 * @param array $settings Plugin settings.
	 *
	 * @dataProvider incomplete_provider
	 */
	public function test_skip_incomplete_configuration( array $settings ): void {
		WP_Mock::userFunction( 'get_option' )->with( 'password_protected_recaptcha', [] )->andReturn( $settings );

		self::assertSame( [], ( new PasswordProtectedDetector() )->detect() );
	}

	/**
	 * Incomplete configurations.
	 *
	 * @return array
	 */
	public function incomplete_provider(): array {
		return [
			'disabled'    => [
				[
					'enable'        => 0,
					'version'       => 'google_recaptcha_v2',
					'v2_site_key'   => 'site',
					'v2_secret_key' => 'secret',
				],
			],
			'no secret'   => [
				[
					'enable'      => 1,
					'version'     => 'google_recaptcha_v2',
					'v2_site_key' => 'site',
				],
			],
			'bad version' => [
				[
					'enable'        => 1,
					'version'       => 'other',
					'v2_site_key'   => 'site',
					'v2_secret_key' => 'secret',
				],
			],
		];
	}
}
