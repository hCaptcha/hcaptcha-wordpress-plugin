<?php
/**
 * UninstallFileTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration;

use HCaptcha\Abstracts\LoginBase;
use HCaptcha\AutoVerify\AutoVerify;
use HCaptcha\Admin\Events\Events;
use HCaptcha\GiveWP\PayPalGrant;
use HCaptcha\Helpers\FormSubmitTimeStore;
use HCaptcha\Helpers\LoginAttempts;
use HCaptcha\Migrations\Migrations;
use HCaptcha\Settings\PluginSettingsBase;
use HCaptcha\WC\OrderPayGrant;
use HCaptcha\Wordfence\LoginGrant;
use KAGG\Settings\Abstracts\SettingsBase;
use tad\FunctionMocker\FunctionMocker;

/**
 * Test the `uninstall.php` file.
 *
 * Cannot test creating/deleting of tables because of WPTestCase class.
 *
 * @requires PHP >= 8.0
 *
 * @group    uninstall-file
 */
class UninstallFileTest extends HCaptchaWPTestCase {

	/**
	 * Set up test.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		// Disable temporary tables creating.
		remove_all_filters( 'query', 10 );
	}

	/**
	 * Test uninstall.php file.
	 *
	 * @param bool $is_multisite Whether the site is multisite.
	 *
	 * @dataProvider dp_test_uninstall_file
	 */
	public function test_uninstall_file( bool $is_multisite ): void {
		global $wpdb;

		$uninstall_file = HCAPTCHA_PATH . '/uninstall.php';

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', true );
		}

		$settings          = [
			'some settings',
			Events::TABLE_CREATED_OPTION_NAME => 'on',
		];
		$network_settings  = [ 'some network settings' ];
		$login_data        = [ 'some login data' ];
		$login_address     = '192.0.2.50';
		$migrated_versions = [ 'some migration data' ];
		$login_attempts    = new LoginAttempts();
		$auto_verify_name  = 'hcaptcha_auto_verify_form_' . hash( 'sha256', '/autoverify' );

		if ( $is_multisite ) {
			update_site_option( PluginSettingsBase::OPTION_NAME, $settings );
			update_site_option( PluginSettingsBase::OPTION_NAME . SettingsBase::NETWORK_WIDE, $network_settings );

			FunctionMocker::replace(
				'defined',
				static function ( $constant_name ) {
					return 'SUBDOMAIN_INSTALL' === $constant_name;
				}
			);
		}

		update_option( PluginSettingsBase::OPTION_NAME, $settings );
		update_option( PluginSettingsBase::OPTION_NAME . SettingsBase::NETWORK_WIDE, $network_settings );
		update_option( LoginBase::LOGIN_DATA, $login_data );
		update_option( FormSubmitTimeStore::REGISTRY_OPTION, [ 'some form timing data' ], false );
		update_option( LoginAttempts::RETIREMENT_OPTION, '1', false );
		update_option( $auto_verify_name, [ 'form registration' ], false );
		set_transient( AutoVerify::TRANSIENT, [ 'form registration' ] );
		update_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME, $migrated_versions );
		update_option( Migrations::LEGACY_OPTIONS_CHECKED, '1' );
		update_option( 'hcap_wf_login_grant', 'some grant', false );
		update_option( 'hcap_givewp_paypal_grant', 'some grant', false );
		update_option( 'hcap_wc_order_pay_grant', 'some grant', false );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', OrderPayGrant::CLEANUP_HOOK );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', LoginGrant::CLEANUP_HOOK );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', PayPalGrant::CLEANUP_HOOK );
		$login_attempts->increment( $login_address, time(), MINUTE_IN_SECONDS );

		$table_name      = 'hcaptcha_events';
		$full_table_name = $wpdb->prefix . $table_name;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS `$full_table_name`" );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $full_table_name ) );

		self::assertFalse( (bool) $exists );

		$charset_collate = $wpdb->get_charset_collate();
		$sql             = "CREATE TABLE $full_table_name (
		    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		    source      VARCHAR(256)    NOT NULL,
		    form_id     VARCHAR(20)     NOT NULL,
		    ip          VARCHAR(39)     NOT NULL,
		    user_agent  VARCHAR(256)    NOT NULL,
		    uuid        VARCHAR(36)     NOT NULL,
		    error_codes VARCHAR(256)    NOT NULL,
		    date_gmt    DATETIME        NOT NULL,
		    PRIMARY KEY (id),
		    KEY source (source(191)),
		    KEY form_id (form_id),
		    KEY hcaptcha_id (source(191), form_id),
		    KEY ip (ip),
		    KEY uuid (uuid),
		    KEY date_gmt (date_gmt)
		) $charset_collate";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$result = $wpdb->query( $sql );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $full_table_name ) );

		self::assertTrue( (bool) $exists );

		// Run testing code.
		if ( ! function_exists( 'hcap_cleanup_data' ) ) {
			require_once $uninstall_file;
		} else {
			hcap_cleanup_data();
		}

		// Should be no result, as cleanup_on_uninstall not set.
		if ( $is_multisite ) {
			self::assertSame( $settings, get_site_option( PluginSettingsBase::OPTION_NAME ) );
			self::assertSame( $network_settings, get_site_option( PluginSettingsBase::OPTION_NAME . SettingsBase::NETWORK_WIDE ) );
		}

		self::assertSame( $settings, get_option( PluginSettingsBase::OPTION_NAME ) );
		self::assertSame( $network_settings, get_option( PluginSettingsBase::OPTION_NAME . SettingsBase::NETWORK_WIDE ) );
		self::assertSame( $login_data, get_option( LoginBase::LOGIN_DATA ) );
		self::assertSame( [ 'some form timing data' ], get_option( FormSubmitTimeStore::REGISTRY_OPTION ) );
		self::assertSame( '1', get_option( LoginAttempts::RETIREMENT_OPTION ) );
		self::assertSame( [ 'form registration' ], get_option( $auto_verify_name ) );
		self::assertSame( [ 'form registration' ], get_transient( AutoVerify::TRANSIENT ) );
		self::assertSame( 1, $login_attempts->read( $login_address, time() ) );
		self::assertSame( $migrated_versions, get_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME ) );
		self::assertSame( '1', get_option( Migrations::LEGACY_OPTIONS_CHECKED ) );
		self::assertSame( 'some grant', get_option( 'hcap_wf_login_grant' ) );
		self::assertNotFalse( wp_next_scheduled( LoginGrant::CLEANUP_HOOK ) );

		$settings = [ 'cleanup_on_uninstall' => [ 'on' ] ];

		update_option( PluginSettingsBase::OPTION_NAME, $settings );

		hcap_cleanup_data();

		// Should be cleaned up.
		if ( $is_multisite ) {
			self::assertFalse( get_site_option( PluginSettingsBase::OPTION_NAME ) );
			self::assertFalse( get_site_option( PluginSettingsBase::OPTION_NAME . SettingsBase::NETWORK_WIDE ) );
		}

		self::assertFalse( get_option( PluginSettingsBase::OPTION_NAME ) );
		self::assertFalse( get_option( PluginSettingsBase::OPTION_NAME . SettingsBase::NETWORK_WIDE ) );
		self::assertFalse( get_option( LoginBase::LOGIN_DATA ) );
		self::assertFalse( get_option( FormSubmitTimeStore::REGISTRY_OPTION ) );
		self::assertFalse( get_option( LoginAttempts::RETIREMENT_OPTION ) );
		self::assertFalse( get_option( $auto_verify_name ) );
		self::assertFalse( get_transient( AutoVerify::TRANSIENT ) );
		self::assertSame( 0, $login_attempts->read( $login_address, time() ) );
		self::assertFalse( get_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME ) );
		self::assertFalse( get_option( Migrations::LEGACY_OPTIONS_CHECKED ) );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'hcap_wf_login_grant', 'options' );
		wp_cache_delete( 'hcap_givewp_paypal_grant', 'options' );
		wp_cache_delete( 'hcap_wc_order_pay_grant', 'options' );
		self::assertFalse( get_option( 'hcap_wf_login_grant' ) );
		self::assertFalse( get_option( 'hcap_givewp_paypal_grant' ) );
		self::assertFalse( get_option( 'hcap_wc_order_pay_grant' ) );
		self::assertFalse( wp_next_scheduled( LoginGrant::CLEANUP_HOOK ) );
		self::assertFalse( wp_next_scheduled( PayPalGrant::CLEANUP_HOOK ) );
		self::assertFalse( wp_next_scheduled( OrderPayGrant::CLEANUP_HOOK ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $full_table_name ) );

		self::assertFalse( (bool) $exists );
	}

	/**
	 * Data provider for test_uninstall_file.
	 *
	 * @return array
	 */
	public function dp_test_uninstall_file(): array {
		return [
			'single site' => [ false ],
			'multisite'   => [ true ],
		];
	}
}
