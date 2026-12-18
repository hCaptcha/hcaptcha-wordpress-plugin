<?php
/**
 * Migration Wizard integration tests.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\MigrationWizard;

use HCaptcha\MigrationWizard\MigrationWizard;
use HCaptcha\MigrationWizard\SurfaceMapping;
use HCaptcha\Settings\PluginSettingsBase;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;

/**
 * Test applying a selection to stored WordPress settings.
 *
 * @group migration-wizard
 */
class MigrationWizardTest extends HCaptchaWPTestCase {

	/**
	 * A first application is saved in one write and can be retried after a rejected write.
	 */
	public function test_apply_new_integrations(): void {
		$option = PluginSettingsBase::OPTION_NAME;
		update_option(
			$option,
			[
				'site_key'           => 'site-key',
				'secret_key'         => 'secret-key',
				'wp_status'          => [ 'comment' ],
				'woocommerce_status' => '',
			]
		);
		hcaptcha()->init_hooks();
		$before = get_option( $option );
		self::assertArrayNotHasKey( 'cf7_status', $before );

		$ids      = [ 'wp_comment', 'wp_login', 'cf7_form', 'cf7_embed', 'wc_checkout' ];
		$surfaces = [];
		foreach ( $ids as $id ) {
			[ $key, $value ] = (array) SurfaceMapping::get( $id );
			$surfaces[]      = [
				'surface'               => $id,
				'hcaptcha_option_key'   => $key,
				'hcaptcha_option_value' => $value,
			];
		}

		$wizard       = new MigrationWizard();
		$writes       = 0;
		$reject_write = true;
		$filter       = static function ( $value, $old_value ) use ( &$writes, &$reject_write ) {
			++$writes;

			return $reject_write ? $old_value : $value;
		};
		add_filter( "pre_update_option_$option", $filter, PHP_INT_MAX, 2 );

		try {
			$result = $wizard->apply( $surfaces );
			self::assertSame( [ 'wp_comment' ], $result['enabled'] );
			self::assertSame( array_slice( $ids, 1 ), $result['failed'] );
			self::assertSame( $before, get_option( $option ) );
			self::assertSame( 1, $writes );

			$reject_write = false;
			$result       = $wizard->apply( $surfaces );
			self::assertSame( $ids, $result['enabled'] );
			self::assertSame( [], $result['failed'] );
			$expected = [
				'wp_status'          => [ 'comment', 'login' ],
				'cf7_status'         => [ 'form', 'embed' ],
				'woocommerce_status' => [ 'checkout' ],
			];
			self::assertSame( array_merge( $before, $expected ), get_option( $option ) );
			foreach ( $expected as $key => $value ) {
				self::assertSame( $value, hcaptcha()->settings()->get( $key ) );
			}
			self::assertSame( $result, $wizard->apply( $surfaces ) );
			self::assertSame( 2, $writes );
		} finally {
			remove_filter( "pre_update_option_$option", $filter, PHP_INT_MAX );
		}
	}
}
