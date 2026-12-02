<?php
/**
 * EssentialAddonsDetector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\EssentialAddonsDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use WP_Mock;

/**
 * Test detection in saved Elementor widgets.
 *
 * @group migration-wizard
 */
class EssentialAddonsDetectorTest extends HCaptchaTestCase {
	/**
	 * Only forms with enabled protection in a saved widget are detected.
	 *
	 * @noinspection JsonEncodingApiUsageInspection
	 * @noinspection ProperNullCoalescingOperatorUsageInspection
	 */
	public function test_detect_nested_widget_protection(): void {
		$document = [
			[
				'elType'   => 'section',
				'elements' => [
					[
						'widgetType' => 'eael-login-register',
						'settings'   => [
							'enable_login_register_recaptcha' => 'yes',
							'enable_login_recaptcha'      => 'yes',
							'enable_register_recaptcha'   => 'no',
							'lost_password_link_type'     => 'form',
							'enable_lostpassword_recaptcha' => 'yes',
							'enable_cloudflare_turnstile' => 'yes',
							'enable_cloudflare_turnstile_on_login' => 'no',
							'enable_cloudflare_turnstile_on_register' => 'yes',
						],
					],
				],
			],
		];

		WP_Mock::userFunction( 'get_posts' )->andReturn( [ 42 ] );
		WP_Mock::userFunction( 'get_post_meta' )
			->with( 42, '_elementor_data', true )
			->andReturn( json_encode( $document ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Unit fixture.
		WP_Mock::userFunction( 'get_option' )
			->andReturnUsing(
				static function ( $option ) {
					// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned, WordPress.Arrays.MultipleStatementAlignment.LongIndexSpaceBeforeDoubleArrow
					$keys = [
						'eael_recaptcha_sitekey'              => 'recaptcha-key',
						'eael_cloudflare_turnstile_sitekey'   => 'turnstile-key',
						'eael_cloudflare_turnstile_secretkey' => 'turnstile-secret',
					];
					// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned, WordPress.Arrays.MultipleStatementAlignment.LongIndexSpaceBeforeDoubleArrow

					return $keys[ $option ] ?? false;
				}
			);

		$results = ( new EssentialAddonsDetector() )->detect();

		self::assertCount( 3, $results );
		self::assertSame( 'essential_addons_login', $results[0]->get_surface() );
		self::assertSame( 'recaptcha', $results[0]->get_provider() );
		self::assertSame( 'essential_addons_lost_pass', $results[1]->get_surface() );
		self::assertSame( 'essential_addons_register', $results[2]->get_surface() );
		self::assertSame( 'turnstile', $results[2]->get_provider() );
		self::assertTrue( $results[2]->is_migratable() );
	}

	/**
	 * Incomplete or invalid Elementor data produces no migration.
	 */
	public function test_detect_invalid_document(): void {
		WP_Mock::userFunction( 'get_option' )
			->andReturnUsing(
				static function ( $option ) {
					return 'eael_recaptcha_sitekey' === $option ? 'site-key' : false;
				}
			);
		WP_Mock::userFunction( 'get_posts' )->andReturn( [ 42 ] );
		WP_Mock::userFunction( 'get_post_meta' )
			->with( 42, '_elementor_data', true )
			->andReturn( '{invalid' );

		self::assertSame( [], ( new EssentialAddonsDetector() )->detect() );
	}
}
