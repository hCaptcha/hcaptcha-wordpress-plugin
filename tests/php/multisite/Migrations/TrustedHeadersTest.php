<?php
/**
 * TrustedHeadersTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\Migrations;

use HCaptcha\Migrations\Migrations;
use HCaptcha\Settings\PluginSettingsBase;
use lucatume\WPBrowser\TestCase\WPTestCase;
use ReflectionMethod;

/**
 * Trusted-header migrations must cover each existing settings scope.
 */
class TrustedHeadersTest extends WPTestCase {

	/**
	 * A completed blog migration must not leave network settings unmigrated.
	 */
	public function test_existing_network_settings_are_migrated_without_overwriting_local_settings(): void {
		$local   = [
			'trusted_address_headers' => [ 'HTTP_X_FORWARDED_FOR' ],
			'secret_key'              => 'local-secret',
		];
		$network = [
			'site_key'   => 'network-site',
			'secret_key' => 'network-secret',
			'mode'       => 'live',
		];
		update_option( PluginSettingsBase::OPTION_NAME, $local );
		update_site_option( PluginSettingsBase::OPTION_NAME, $network );
		$filter = static function (): array {
			return [ 'HTTP_CF_CONNECTING_IP' ];
		};
		add_filter( 'hcap_trusted_address_headers', $filter );

		try {
			$subject = new Migrations();
			$method  = new ReflectionMethod( $subject, 'add_trusted_address_headers' );
			$method->setAccessible( true );
			$method->invoke( $subject );
			$method->invoke( $subject );

			self::assertSame( $local, get_option( PluginSettingsBase::OPTION_NAME ) );
			self::assertSame( $network + [ 'trusted_address_headers' => [ 'HTTP_CF_CONNECTING_IP' ] ], get_site_option( PluginSettingsBase::OPTION_NAME ) );
		} finally {
			remove_filter( 'hcap_trusted_address_headers', $filter );
			delete_site_option( PluginSettingsBase::OPTION_NAME );
			delete_option( PluginSettingsBase::OPTION_NAME );
		}
	}

	/**
	 * A blog-only installation must not gain a network option during migration.
	 */
	public function test_migration_does_not_create_absent_network_settings(): void {
		delete_site_option( PluginSettingsBase::OPTION_NAME );
		update_option( PluginSettingsBase::OPTION_NAME, [ 'site_key' => 'local-site' ] );
		$subject = new Migrations();
		$method  = new ReflectionMethod( $subject, 'add_trusted_address_headers' );
		$method->setAccessible( true );
		$method->invoke( $subject );

		self::assertNull( get_site_option( PluginSettingsBase::OPTION_NAME, null ) );
		self::assertSame( 'local-site', get_option( PluginSettingsBase::OPTION_NAME )['site_key'] );
		self::assertSame( [], get_option( PluginSettingsBase::OPTION_NAME )['trusted_address_headers'] );
	}

	/**
	 * Sites already migrated to 5.7.0 are repaired only by a network administrator.
	 */
	public function test_completed_migration_can_repair_network_settings_on_admin_init(): void {
		update_site_option( PluginSettingsBase::OPTION_NAME, [ 'secret_key' => 'network-secret' ] );
		update_option(
			Migrations::MIGRATED_VERSIONS_OPTION_NAME,
			[
				'5.0.0' => time(),
				'5.7.0' => time(),
			]
		);
		$subject = new Migrations();
		wp_set_current_user( 0 );
		$subject->maybe_migrate_network_trusted_headers();
		self::assertArrayNotHasKey( 'trusted_address_headers', get_site_option( PluginSettingsBase::OPTION_NAME ) );
		$user_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		grant_super_admin( $user_id );
		wp_set_current_user( $user_id );

		try {
			$subject->maybe_migrate_network_trusted_headers();
			$stored = get_site_option( PluginSettingsBase::OPTION_NAME );
			self::assertSame( 'network-secret', $stored['secret_key'] );
			self::assertSame( [], $stored['trusted_address_headers'] );
			self::assertSame( 'on', $stored[ Migrations::REVIEW_TRUSTED_ADDRESS_HEADERS_OPTION ] );
		} finally {
			revoke_super_admin( $user_id );
			wp_set_current_user( 0 );
			delete_site_option( PluginSettingsBase::OPTION_NAME );
		}
	}
}
