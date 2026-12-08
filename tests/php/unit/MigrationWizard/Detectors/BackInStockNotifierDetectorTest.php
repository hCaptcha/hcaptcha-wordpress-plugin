<?php
/**
 * Back In Stock Notifier detector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\BackInStockNotifierDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use WP_Mock;

/**
 * Test native stock notification CAPTCHA detection.
 *
 * @group migration-wizard
 */
class BackInStockNotifierDetectorTest extends HCaptchaTestCase {
	/**
	 * An enabled reCAPTCHA v3 configuration is migratable.
	 *
	 * @return void
	 */
	public function test_detect_recaptcha_v3(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'cwginstocksettings', [] )->andReturn(
			[
				'enable_recaptcha'         => '1',
				'select_recaptcha_version' => 'v3',
				'recaptcha_v3_site_key'    => 'site',
				'recaptcha_v3_secret_key'  => 'secret',
			]
		);

		$results = ( new BackInStockNotifierDetector() )->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'recaptcha', $results[0]->get_provider() );
		self::assertSame( 'back_in_stock_form', $results[0]->get_surface() );
	}

	/**
	 * The selected Turnstile configuration wins over stored reCAPTCHA keys.
	 *
	 * @return void
	 */
	public function test_detect_turnstile(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'cwginstocksettings', [] )->andReturn(
			[
				'bot_protection_via'   => 'turnstile',
				'enable_turnstile'     => '1',
				'turnstile_site_key'   => 'site',
				'turnstile_secret_key' => 'secret',
			]
		);

		$results = ( new BackInStockNotifierDetector() )->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'turnstile', $results[0]->get_provider() );
	}

	/**
	 * Stored keys alone do not mean the old provider is active.
	 *
	 * @return void
	 */
	public function test_skip_disabled_recaptcha(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'cwginstocksettings', [] )->andReturn(
			[
				'enable_recaptcha'     => '2',
				'recaptcha_site_key'   => 'site',
				'recaptcha_secret_key' => 'secret',
			]
		);

		self::assertSame( [], ( new BackInStockNotifierDetector() )->detect() );
	}
}
