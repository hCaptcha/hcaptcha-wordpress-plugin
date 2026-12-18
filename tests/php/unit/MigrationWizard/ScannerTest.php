<?php
/**
 * ScannerTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Unit\MigrationWizard;

use HCaptcha\MigrationWizard\DetectionResult;
use HCaptcha\MigrationWizard\Detectors\EssentialBlocksDetector;
use HCaptcha\MigrationWizard\Detectors\ClassifiedListingDetector;
use HCaptcha\MigrationWizard\Detectors\EasyDigitalDownloadsDetector;
use HCaptcha\MigrationWizard\Detectors\GiveWPDetector;
use HCaptcha\MigrationWizard\Detectors\MetFormDetector;
use HCaptcha\MigrationWizard\Detectors\MECDetector;
use HCaptcha\MigrationWizard\Detectors\TutorLMSDetector;
use HCaptcha\MigrationWizard\Detectors\SupportCandyDetector;
use HCaptcha\MigrationWizard\Detectors\WPForoDetector;
use HCaptcha\MigrationWizard\Scanner;
use HCaptcha\MigrationWizard\SourceDetectorInterface;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use Mockery;
use ReflectionException;
use WP_Mock;

/**
 * Test Scanner class.
 *
 * @group migration-wizard
 */
class ScannerTest extends HCaptchaTestCase {

	/**
	 * Test scan with no applicable detectors.
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_scan_no_applicable(): void {
		WP_Mock::userFunction( 'apply_filters' )->andReturnUsing(
			static function ( $tag, $value ) {
				return $value;
			}
		);

		WP_Mock::userFunction( 'get_option' )->andReturn( [] );

		$scanner = new Scanner();

		// Override detectors with a mock that is not applicable.
		$detector = Mockery::mock( SourceDetectorInterface::class );
		$detector->shouldReceive( 'is_applicable' )->andReturn( false );
		$detector->shouldReceive( 'get_source_name' )->andReturn( 'Mock Plugin' );

		$failed = Mockery::mock( SourceDetectorInterface::class );
		$failed->shouldReceive( 'get_source_name' )->andReturn( 'Unavailable' );
		$failed->shouldReceive( 'is_applicable' )->andReturn( true );
		$failed->shouldReceive( 'detect' )->andThrow( new \RuntimeException() );
		$this->set_protected_property( $scanner, 'detectors', [ $failed, $detector ] );

		$result = $scanner->scan();

		self::assertFalse( $result->has_results() );
		self::assertSame( [ 'Unavailable' ], $result->to_array()['incomplete'] );
		self::assertSame( [ 'Mock Plugin' ], $result->get_skipped_sources() );
		self::assertSame( [], $result->get_scanned_sources() );
	}

	/**
	 * Test scan with an applicable detector returning results.
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_scan_with_results(): void {
		WP_Mock::userFunction( 'apply_filters' )->andReturnUsing(
			static function ( $tag, $value ) {
				return $value;
			}
		);

		WP_Mock::userFunction( 'get_option' )->andReturn( [] );

		$detection = new DetectionResult(
			[
				'provider' => 'recaptcha',
				'surface'  => 'wp_login',
			]
		);

		$detector = Mockery::mock( SourceDetectorInterface::class );
		$detector->shouldReceive( 'is_applicable' )->andReturn( true );
		$detector->shouldReceive( 'get_source_name' )->andReturn( 'Test Plugin' );
		$detector->shouldReceive( 'detect' )->andReturn( [ $detection ] );

		$scanner = new Scanner();

		$this->set_protected_property( $scanner, 'detectors', [ $detector ] );

		$result = $scanner->scan();

		self::assertTrue( $result->has_results() );
		self::assertCount( 1, $result->get_results() );
		self::assertSame( [ 'Test Plugin' ], $result->get_scanned_sources() );
	}

	/**
	 * Test default detectors include MetForm.
	 *
	 * @return void
	 */
	public function test_default_detectors_include_metform(): void {
		WP_Mock::userFunction( 'apply_filters' )->andReturnUsing(
			static function ( $tag, $value ) {
				return $value;
			}
		);

		$scanner   = new Scanner();
		$detectors = array_map( 'get_class', $scanner->get_detectors() );

		self::assertContains( MetFormDetector::class, $detectors );
		self::assertContains( MECDetector::class, $detectors );
		self::assertContains( EssentialBlocksDetector::class, $detectors );
		self::assertContains( TutorLMSDetector::class, $detectors );
		self::assertContains( ClassifiedListingDetector::class, $detectors );
		self::assertContains( EasyDigitalDownloadsDetector::class, $detectors );
		self::assertContains( GiveWPDetector::class, $detectors );
		self::assertContains( SupportCandyDetector::class, $detectors );
		self::assertContains( WPForoDetector::class, $detectors );
	}

	/**
	 * Test add_detector.
	 *
	 * @return void
	 */
	public function test_add_detector(): void {
		WP_Mock::userFunction( 'apply_filters' )->andReturnUsing(
			static function ( $tag, $value ) {
				return $value;
			}
		);

		WP_Mock::userFunction( 'get_option' )->andReturn( [] );

		$scanner = new Scanner();

		$detector = Mockery::mock( SourceDetectorInterface::class );
		$scanner->add_detector( $detector );

		$detectors = $scanner->get_detectors();

		self::assertContains( $detector, $detectors );
	}
}
