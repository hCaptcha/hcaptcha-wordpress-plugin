<?php
/**
 * WordfenceMigrationTest class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Integration\MigrationWizard;

use HCaptcha\MigrationWizard\DetectionResult;
use HCaptcha\MigrationWizard\MigrationWizard;
use HCaptcha\MigrationWizard\Scanner;
use HCaptcha\MigrationWizard\ScanResult;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use Mockery;

/**
 * Test the Wordfence Login migration with stored WordPress settings.
 *
 * @group migration-wizard
 */
class WordfenceMigrationTest extends HCaptchaWPTestCase {

	/**
	 * Scan and apply the Wordfence Login migration with different stored flags.
	 *
	 * @param array $wp_status        WordPress Core integration settings.
	 * @param array $wordfence_status Wordfence integration settings.
	 * @param bool  $already_enabled  Whether both login settings are enabled.
	 * @param bool  $reject_write     Whether the settings write is rejected.
	 *
	 * @dataProvider dp_test_wordfence_login_migration
	 */
	public function test_wordfence_login_migration(
		array $wp_status,
		array $wordfence_status,
		bool $already_enabled,
		bool $reject_write
	): void {
		$option = 'hcaptcha_settings';
		update_option(
			$option,
			[
				'site_key'         => 'site-key',
				'secret_key'       => 'secret-key',
				'wp_status'        => $wp_status,
				'wordfence_status' => $wordfence_status,
				'cf7_status'       => [ 'form' ],
			]
		);
		hcaptcha()->init_hooks();

		$surface   = [
			'surface'               => 'wordfence_login',
			'hcaptcha_option_key'   => 'wordfence_status',
			'hcaptcha_option_value' => 'login',
		];
		$detection = new DetectionResult( $surface + [ 'support_status' => DetectionResult::STATUS_SUPPORTED ] );
		$scanner   = Mockery::mock( Scanner::class );
		$wizard    = Mockery::mock( MigrationWizard::class )->makePartial();

		$scanner->shouldReceive( 'scan' )->twice()->andReturn( new ScanResult( [ $detection ], [], [] ) );
		$wizard->shouldAllowMockingProtectedMethods();
		$wizard->shouldReceive( 'create_scanner' )->twice()->andReturn( $scanner );

		self::assertSame( $already_enabled ? [ 'wordfence_login' ] : [], $wizard->scan()['already_enabled'] );

		$writes        = 0;
		$count_updates = static function () use ( &$writes ) {
			++$writes;
		};
		$block_write   = static function ( $value, $old_value ) {
			return $old_value;
		};

		add_action( "update_option_$option", $count_updates );
		if ( $reject_write ) {
			add_filter( "pre_update_option_$option", $block_write, PHP_INT_MAX, 2 );
		}

		try {
			$result = $wizard->apply( [ $surface ] );

			self::assertSame( $reject_write ? [] : [ 'wordfence_login' ], $result['enabled'] );
			self::assertSame( $reject_write ? [ 'wordfence_login' ] : [], $result['failed'] );
			self::assertSame( $already_enabled || $reject_write ? 0 : 1, $writes );
			self::assertSame( $reject_write ? [] : [ 'wordfence_login' ], $wizard->scan()['already_enabled'] );
			self::assertSame( $result, $wizard->apply( [ $surface ] ) );
			self::assertSame( $already_enabled || $reject_write ? 0 : 1, $writes );
		} finally {
			remove_action( "update_option_$option", $count_updates );
			remove_filter( "pre_update_option_$option", $block_write, PHP_INT_MAX );
		}

		$expected_wp        = $reject_write ? $wp_status : [ 'comment', 'login' ];
		$expected_wordfence = $reject_write ? $wordfence_status : [ 'login' ];
		$settings           = get_option( $option );

		self::assertSame( $expected_wp, $settings['wp_status'] );
		self::assertSame( $expected_wordfence, $settings['wordfence_status'] );
		self::assertSame( [ 'form' ], $settings['cf7_status'] );
		self::assertSame( $expected_wp, hcaptcha()->settings()->get( 'wp_status' ) );
		self::assertSame( $expected_wordfence, hcaptcha()->settings()->get( 'wordfence_status' ) );
	}

	/**
	 * Data provider for the saved Wordfence and WordPress Login settings.
	 *
	 * @return array
	 */
	public function dp_test_wordfence_login_migration(): array {
		return [
			'neither login enabled'   => [ [ 'comment' ], [], false, false ],
			'only WordPress enabled'  => [ [ 'comment', 'login' ], [], false, false ],
			'only Wordfence enabled'  => [ [ 'comment' ], [ 'login' ], false, false ],
			'both enabled'            => [ [ 'comment', 'login' ], [ 'login' ], true, false ],
			'settings write rejected' => [ [ 'comment' ], [], false, true ],
		];
	}
}
