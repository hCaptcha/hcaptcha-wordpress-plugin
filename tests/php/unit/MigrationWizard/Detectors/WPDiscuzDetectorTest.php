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
