<?php
/**
 * Ultimate Addons detector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\UltimateAddonsDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use WP_Mock;

/**
 * Test Ultimate Addons reCAPTCHA detection.
 *
 * @group migration-wizard
 */
class UltimateAddonsDetectorTest extends HCaptchaTestCase {
	/**
	 * Detect a reCAPTCHA field in a published registration widget.
	 *
	 * @return void
	 */
	public function test_detect_registration_recaptcha(): void {
		WP_Mock::userFunction( 'is_multisite' )->andReturn( false );
		WP_Mock::userFunction( 'get_option' )
			->with( '_uael_integration', [] )
			->andReturn(
				[
					'recaptcha_v3_key'       => 'site',
					'recaptcha_v3_secretkey' => 'secret',
				]
			);
		WP_Mock::userFunction( 'get_post_types' )->with( [ 'exclude_from_search' => false ] )->andReturn( [ 'page' ] );
		WP_Mock::userFunction( 'get_posts' )->andReturnUsing(
			static function ( array $args ): array {
				self::assertContains( 'elementor_library', $args['post_type'] );
				self::assertContains( 'page', $args['post_type'] );
				return [ 12 ];
			}
		);
		WP_Mock::userFunction( 'get_post_meta' )
			->with( 12, '_elementor_data', true )
			->andReturn( '[{"elements":[{"widgetType":"uael-registration-form","settings":{"fields_list":[{"field_type":"recaptcha_v3"}]}}]}]' );

		$results = ( new UltimateAddonsDetector() )->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'ultimate_addons_register', $results[0]->get_surface() );
	}

	/**
	 * Stored keys without a reCAPTCHA field do not prove prior protection.
	 *
	 * @return void
	 */
	public function test_skip_registration_without_recaptcha(): void {
		WP_Mock::userFunction( 'is_multisite' )->andReturn( false );
		WP_Mock::userFunction( 'get_option' )
			->with( '_uael_integration', [] )
			->andReturn(
				[
					'recaptcha_v3_key'       => 'site',
					'recaptcha_v3_secretkey' => 'secret',
				]
			);
		WP_Mock::userFunction( 'get_post_types' )->andReturn( [ 'page' ] );
		WP_Mock::userFunction( 'get_posts' )->andReturn( [ 12 ] );
		WP_Mock::userFunction( 'get_post_meta' )
			->with( 12, '_elementor_data', true )
			->andReturn( '[{"widgetType":"uael-registration-form","settings":{"fields_list":[{"field_type":"email"}]}}]' );

		self::assertSame( [], ( new UltimateAddonsDetector() )->detect() );
	}
}
