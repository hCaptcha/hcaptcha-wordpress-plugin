<?php
/**
 * WPDiscuz detector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\WPDiscuzDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use Mockery;
use WP_Mock;

/**
 * Test wpDiscuz migration detection.
 *
 * @group migration-wizard
 */
class WPDiscuzDetectorTest extends HCaptchaTestCase {
	/**
	 * Comment and subscription settings produce separate surfaces.
	 */
	public function test_detect_enabled_forms(): void {
		WP_Mock::userFunction( 'wp_using_ext_object_cache' )->andReturn( true );
		WP_Mock::userFunction( 'get_posts' )->andReturn( [ 1, 2 ] );
		WP_Mock::userFunction( 'get_post_meta' )->with( 1, 'wpdiscuz_form_general_options', true )->andReturn( [ 'show_subscription_bar' => 0 ] );
		WP_Mock::userFunction( 'get_post_meta' )->with( 2, 'wpdiscuz_form_general_options', true )->andReturn( [] );

		$detector = Mockery::mock( WPDiscuzDetector::class )->makePartial();
		$detector->shouldAllowMockingProtectedMethods();
		$detector->shouldReceive( 'get_recaptcha_options' )->once()->andReturn(
			[
				'siteKey'               => 'site-key',
				'secretKey'             => 'secret-key',
				'showForGuests'         => 1,
				'isShowOnSubscribeForm' => 1,
			]
		);

		$results = $detector->detect();

		self::assertCount( 2, $results );
		self::assertSame( 'wpdiscuz_comment_form', $results[0]->get_surface() );
		self::assertSame( 'wpdiscuz_subscribe_form', $results[1]->get_surface() );
		self::assertTrue( $results[0]->is_migratable() );
		self::assertTrue( $results[1]->is_migratable() );
	}

	/**
	 * A global CAPTCHA option cannot enable a hidden subscription bar.
	 */
	public function test_detect_disabled_subscription_bars(): void {
		WP_Mock::userFunction( 'wp_using_ext_object_cache' )->andReturn( true );
		WP_Mock::userFunction( 'get_posts' )->andReturn( [ 1, 2 ] );
		WP_Mock::userFunction( 'get_post_meta' )->twice()->andReturn( [ 'show_subscription_bar' => '0' ] );

		$detector = Mockery::mock( WPDiscuzDetector::class )->makePartial();
		$detector->shouldAllowMockingProtectedMethods();
		$detector->shouldReceive( 'get_recaptcha_options' )->andReturn(
			[
				'siteKey'               => 'site-key',
				'secretKey'             => 'secret-key',
				'isShowOnSubscribeForm' => 1,
			]
		);

		self::assertSame( [], $detector->detect() );
	}

	/**
	 * Incomplete credentials do not prove working reCAPTCHA.
	 */
	public function test_detect_requires_both_keys(): void {
		$detector = Mockery::mock( WPDiscuzDetector::class )->makePartial();
		$detector->shouldAllowMockingProtectedMethods();
		$detector->shouldReceive( 'get_recaptcha_options' )->once()->andReturn(
			[
				'siteKey'       => 'site-key',
				'showForGuests' => 1,
			]
		);

		self::assertSame( [], $detector->detect() );
	}
}
