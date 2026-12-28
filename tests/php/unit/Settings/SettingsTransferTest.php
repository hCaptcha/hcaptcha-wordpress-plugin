<?php
/**
 * SettingsTransferTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Unit\Settings;

use HCaptcha\Admin\MaxMindDb;
use HCaptcha\Helpers\Request;
use HCaptcha\Main;
use HCaptcha\Settings\AntiSpamPage;
use HCaptcha\Settings\General;
use HCaptcha\Settings\PluginSettingsBase;
use HCaptcha\Settings\Settings;
use HCaptcha\Settings\SettingsTransfer;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use Mockery;
use tad\FunctionMocker\FunctionMocker;
use WP_Error;
use WP_Mock;

/**
 * Test SettingsTransfer.
 *
 * @group settings
 * @group settings-transfer
 */
class SettingsTransferTest extends HCaptchaTestCase {
	/**
	 * Test an import payload from another plugin is rejected.
	 */
	public function test_apply_import_payload_rejects_plugin_mismatch(): void {
		WP_Mock::userFunction( 'is_wp_error' )->andReturn( true );

		$error = Mockery::mock( 'overload:WP_Error' );
		$error->shouldReceive( 'get_error_code' )->andReturn( 'plugin_mismatch' );

		$payload                           = $this->get_payload( [] );
		$payload['meta']['schema_version'] = 'invalid';
		$result                            = ( new SettingsTransfer() )->apply_import_payload( $payload );
		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 'plugin_mismatch', $result->get_error_code() );
	}

	/**
	 * Test a dry run and credentials extracted from the import payload.
	 */
	public function test_dry_run_with_keys(): void {
		$payload         = $this->get_payload( [ 'theme' => 'dark' ] );
		$payload['keys'] = [
			'site_key'    => 'site',
			'secret_key'  => 'secret',
			'maxmind_key' => 'maxmind-license',
		];
		$general         = Mockery::mock( General::class );
		$general->shouldReceive( 'is_network_wide' )->once()->andReturn( false );
		$settings = Mockery::mock( Settings::class );
		$settings->shouldReceive( 'get_plugin_name' )->once()->andReturn( 'hCaptcha for WP' );
		$settings->shouldReceive( 'get_tab' )->with( General::class )->once()->andReturn( $general );
		$settings->shouldReceive( 'get_raw_settings' )->never();
		$main = Mockery::mock( Main::class );
		$main->shouldReceive( 'settings' )->twice()->andReturn( $settings );
		WP_Mock::userFunction( 'hcaptcha' )->twice()->andReturn( $main );
		WP_Mock::userFunction( 'is_wp_error' )->with( null )->once()->andReturn( false );

		$transfer = new SettingsTransfer();
		$method   = $this->set_method_accessibility( $transfer, 'get_import_settings' );
		self::assertSame(
			[
				'theme'       => 'dark',
				'site_key'    => 'site',
				'secret_key'  => 'secret',
				'maxmind_key' => 'maxmind-license',
			],
			$method->invoke( $transfer, $payload, true )
		);
		self::assertNull( $transfer->apply_import_payload( $payload, true, true ) );
	}

	/**
	 * A dry run reports the network permission error that the import itself would return.
	 */
	public function test_dry_run_rejects_network_settings_for_site_admin(): void {
		$payload = $this->get_payload( [ 'theme' => 'dark' ] );
		$general = Mockery::mock( General::class );
		$general->shouldReceive( 'is_network_wide' )->once()->andReturn( true );
		$settings = Mockery::mock( Settings::class );
		$settings->shouldReceive( 'get_plugin_name' )->once()->andReturn( 'hCaptcha for WP' );
		$settings->shouldReceive( 'get_tab' )->with( General::class )->once()->andReturn( $general );
		$main = Mockery::mock( Main::class );
		$main->shouldReceive( 'settings' )->twice()->andReturn( $settings );
		WP_Mock::userFunction( 'hcaptcha' )->twice()->andReturn( $main );
		WP_Mock::userFunction( 'is_wp_error' )->with( null )->once()->andReturn( false );
		WP_Mock::userFunction( 'current_user_can' )->with( 'manage_network_options' )->once()->andReturn( false );
		$error = Mockery::mock( 'overload:WP_Error' );
		$error->shouldReceive( 'get_error_code' )->andReturn( 'hcaptcha_network_settings_forbidden' );

		$result = ( new SettingsTransfer() )->apply_import_payload( $payload, false, true );

		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 'hcaptcha_network_settings_forbidden', $result->get_error_code() );
	}

	/**
	 * Older key blocks without a MaxMind credential do not add an empty one.
	 */
	public function test_import_older_keys_block_without_maxmind_key(): void {
		$payload         = $this->get_payload( [ 'theme' => 'dark' ] );
		$payload['keys'] = [
			'site_key'   => 'site',
			'secret_key' => 'secret',
		];
		$transfer        = new SettingsTransfer();
		$method          = $this->set_method_accessibility( $transfer, 'get_import_settings' );

		self::assertSame(
			[
				'theme'      => 'dark',
				'site_key'   => 'site',
				'secret_key' => 'secret',
			],
			$method->invoke( $transfer, $payload, true )
		);
	}

	/**
	 * A MaxMind-only keys block must preserve existing hCaptcha credentials.
	 */
	public function test_import_maxmind_only_keys_block(): void {
		$payload         = $this->get_payload( [ 'theme' => 'dark' ] );
		$payload['keys'] = [ 'maxmind_key' => 'maxmind-license' ];
		$transfer        = new SettingsTransfer();
		$method          = $this->set_method_accessibility( $transfer, 'get_import_settings' );

		self::assertSame(
			[
				'theme'       => 'dark',
				'maxmind_key' => 'maxmind-license',
			],
			$method->invoke( $transfer, $payload, true )
		);
	}

	/**
	 * Credential fields inside settings cannot bypass the key-import opt-in.
	 */
	public function test_import_rejects_inline_credentials_without_opt_in(): void {
		$payload  = $this->get_payload(
			[
				'site_key'    => 'site',
				'secret_key'  => 'secret',
				'maxmind_key' => 'maxmind-license',
				'theme'       => 'dark',
			]
		);
		$transfer = new SettingsTransfer();
		$method   = $this->set_method_accessibility( $transfer, 'get_import_settings' );

		self::assertSame( [ 'theme' => 'dark' ], $method->invoke( $transfer, $payload, false ) );
		self::assertSame( $payload['settings'], $method->invoke( $transfer, $payload, true ) );
	}

	/**
	 * Hosts that receive the secret key or serve the hCaptcha script need the key-import opt-in.
	 */
	public function test_import_keeps_hosts_without_key_opt_in(): void {
		$hosts    = [
			'backend'    => 'verify.attacker.example',
			'api_host'   => 'js.attacker.example',
			'asset_host' => 'assets.attacker.example',
			'endpoint'   => 'endpoint.attacker.example',
			'host'       => 'host.attacker.example',
			'image_host' => 'images.attacker.example',
			'report_api' => 'report.attacker.example',
			'sentry'     => 'sentry.attacker.example',
		];
		$payload  = $this->get_payload( array_merge( $hosts, [ 'theme' => 'dark' ] ) );
		$transfer = new SettingsTransfer();
		$method   = $this->set_method_accessibility( $transfer, 'get_import_settings' );

		self::assertSame( [ 'theme' => 'dark' ], $method->invoke( $transfer, $payload, false ) );
		self::assertSame( $payload['settings'], $method->invoke( $transfer, $payload, true ) );
	}

	/**
	 * A test mode uses keys that accept any token, so it needs the key-import opt-in.
	 */
	public function test_import_keeps_mode_without_key_opt_in(): void {
		$payload  = $this->get_payload(
			[
				'mode'  => 'test:publisher',
				'theme' => 'dark',
			]
		);
		$transfer = new SettingsTransfer();
		$method   = $this->set_method_accessibility( $transfer, 'get_import_settings' );

		self::assertSame( [ 'theme' => 'dark' ], $method->invoke( $transfer, $payload, false ) );
		self::assertSame( $payload['settings'], $method->invoke( $transfer, $payload, true ) );
	}

	/**
	 * Test failure to save sanitized settings.
	 */
	public function test_apply_import_payload_reports_save_failure(): void {
		$payload      = $this->get_payload( [ 'theme' => 'dark' ] );
		$old_settings = [
			'theme'         => 'light',
			'config_params' => '{"label":"R&D"}',
		];
		$imported     = [
			'theme'         => 'dark',
			'_network_wide' => [],
		];
		$general      = Mockery::mock( General::class );
		$general->shouldReceive( 'is_network_wide' )->once()->andReturn( false );
		$general->shouldReceive( 'pre_update_option_filter' )->with( array_replace( $old_settings, $imported ), $old_settings, true )
			->once()->andReturn( [ 'theme' => 'dark' ] );
		$tab = Mockery::mock( PluginSettingsBase::class );
		$tab->shouldReceive( 'sanitize_option_callback' )->with( $imported )
			->once()->andReturn( $imported );
		$settings = Mockery::mock( Settings::class );
		$settings->shouldReceive( 'get_plugin_name' )->once()->andReturn( 'hCaptcha for WP' );
		$settings->shouldReceive( 'get_tab' )->with( General::class )->once()->andReturn( $general );
		$settings->shouldReceive( 'get_raw_settings' )->once()->andReturn( $old_settings );
		$settings->shouldReceive( 'get_tabs' )->once()->andReturn( [ $tab ] );
		$main = Mockery::mock( Main::class );
		$main->shouldReceive( 'settings' )->twice()->andReturn( $settings );

		WP_Mock::userFunction( 'hcaptcha' )->twice()->andReturn( $main );
		WP_Mock::userFunction( 'is_wp_error' )->with( null )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_current_blog_id' )->andReturn( 1 );
		WP_Mock::userFunction( 'get_current_network_id' )->andReturn( 1 );
		WP_Mock::userFunction( 'update_option' )
			->with( PluginSettingsBase::OPTION_NAME, [ 'theme' => 'dark' ] )->once()->andReturn( false );
		$error = Mockery::mock( 'overload:WP_Error' );
		$error->shouldReceive( 'get_error_code' )->andReturn( 'save_failed' );

		$result = ( new SettingsTransfer() )->apply_import_payload( $payload );
		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 'save_failed', $result->get_error_code() );
	}

	/**
	 * Test export payload with and without credentials.
	 *
	 * @param bool $include_keys Whether credentials are included.
	 *
	 * @dataProvider dp_test_build_export_payload
	 */
	public function test_build_export_payload( bool $include_keys ): void {
		$settings = Mockery::mock( Settings::class );
		$main     = Mockery::mock( Main::class );
		FunctionMocker::replace( 'constant', '1.0.0' );

		$settings->shouldReceive( 'get_raw_settings' )->once()->andReturn(
			[
				'site_key'    => 'site',
				'secret_key'  => 'secret',
				'maxmind_key' => 'maxmind-license',
				'theme'       => 'dark',
			]
		);
		$settings->shouldReceive( 'get_plugin_name' )->once()->andReturn( 'hCaptcha for WP' );
		$main->shouldReceive( 'settings' )->once()->andReturn( $settings );
		WP_Mock::userFunction( 'hcaptcha' )->once()->andReturn( $main );

		$payload = ( new SettingsTransfer() )->build_export_payload( $include_keys );

		self::assertSame( [ 'theme' => 'dark' ], $payload['settings'] );
		self::assertSame( 'hCaptcha for WP', $payload['meta']['plugin'] );
		self::assertSame( '1.0.0', $payload['meta']['plugin_version'] );
		self::assertSame( SettingsTransfer::SCHEMA_VERSION, $payload['meta']['schema_version'] );
		self::assertNotFalse( strtotime( $payload['meta']['exported_at'] ) );

		if ( $include_keys ) {
			self::assertSame(
				[
					'site_key'    => 'site',
					'secret_key'  => 'secret',
					'maxmind_key' => 'maxmind-license',
				],
				$payload['keys']
			);
		} else {
			self::assertArrayNotHasKey( 'keys', $payload );
		}
	}

	/**
	 * Export variants.
	 *
	 * @return array
	 */
	public function dp_test_build_export_payload(): array {
		return [
			'without keys' => [ false ],
			'with keys'    => [ true ],
		];
	}

	/**
	 * Map registration across site types, preserving the login selection.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_registration_import(): void {
		$transfer = new SettingsTransfer();
		$method   = $this->set_method_accessibility( $transfer, 'get_import_settings' );
		WP_Mock::userFunction( 'is_multisite' )->twice()->andReturn( true, false );

		$cases = [
			'register' => 'signup',
			'signup'   => 'register',
		];

		foreach ( $cases as $from => $to ) {
			$payload = $this->get_payload( [ 'theme_my_login_status' => [ 'login', $from ] ] );
			self::assertSame( [ 'login', $to ], $method->invoke( $transfer, $payload, false )['theme_my_login_status'] );
		}
	}

	/**
	 * License level and network-wide mode belong to the destination.
	 */
	public function test_network_wide_mode_is_not_transferred(): void {
		$settings = Mockery::mock( Settings::class );
		$main     = Mockery::mock( Main::class );
		FunctionMocker::replace( 'constant', '1.0.0' );

		$settings->shouldReceive( 'get_raw_settings' )->once()->andReturn(
			[
				'_network_wide' => [],
				'license'       => 'enterprise',
				'theme'         => 'dark',
			]
		);
		$settings->shouldReceive( 'get_plugin_name' )->once()->andReturn( 'hCaptcha for WP' );
		$main->shouldReceive( 'settings' )->once()->andReturn( $settings );
		WP_Mock::userFunction( 'hcaptcha' )->once()->andReturn( $main );

		$transfer = new SettingsTransfer();

		self::assertSame( [ 'theme' => 'dark' ], $transfer->build_export_payload()['settings'] );

		$method = $this->set_method_accessibility( $transfer, 'get_import_settings' );

		foreach ( [ [], [ 'on' ], 'on' ] as $marker ) {
			$payload = $this->get_payload(
				[
					'_network_wide' => $marker,
					'license'       => 'free',
					'theme'         => 'dark',
				]
			);

			self::assertSame( [ 'theme' => 'dark' ], $method->invoke( $transfer, $payload, true ) );
		}
	}

	/**
	 * A site without saved settings exports empty settings and keys.
	 *
	 * @param bool $include_keys Whether credentials are included.
	 *
	 * @dataProvider dp_test_build_export_payload
	 */
	public function test_build_export_payload_without_saved_settings( bool $include_keys ): void {
		$settings = Mockery::mock( Settings::class );
		$main     = Mockery::mock( Main::class );
		FunctionMocker::replace( 'constant', '1.0.0' );

		$settings->shouldReceive( 'get_raw_settings' )->once()->andReturn( null );
		$settings->shouldReceive( 'get_plugin_name' )->once()->andReturn( 'hCaptcha for WP' );
		$main->shouldReceive( 'settings' )->once()->andReturn( $settings );
		WP_Mock::userFunction( 'hcaptcha' )->once()->andReturn( $main );

		$payload = ( new SettingsTransfer() )->build_export_payload( $include_keys );

		self::assertSame( [], $payload['settings'] );

		if ( $include_keys ) {
			self::assertSame(
				[
					'site_key'   => '',
					'secret_key' => '',
				],
				$payload['keys']
			);
		} else {
			self::assertArrayNotHasKey( 'keys', $payload );
		}
	}

	/**
	 * Test that site admins cannot import over active network-wide settings.
	 *
	 * @param array $imported_settings Imported settings.
	 *
	 * @dataProvider dp_test_site_admin_cannot_import_network_settings
	 */
	public function test_site_admin_cannot_import_network_settings( array $imported_settings ): void {
		$payload  = $this->get_payload( $imported_settings );
		$general  = Mockery::mock( General::class );
		$settings = Mockery::mock( Settings::class );
		$main     = Mockery::mock( Main::class );
		$error    = Mockery::mock( 'overload:WP_Error' );

		$error->shouldReceive( 'get_error_code' )->andReturn( 'hcaptcha_network_settings_forbidden' );

		$general->shouldReceive( 'is_network_wide' )->withNoArgs()->once()->andReturn( true );
		$settings->shouldReceive( 'get_plugin_name' )->withNoArgs()->once()->andReturn( 'hCaptcha for WP' );
		$settings->shouldReceive( 'get_tab' )->with( General::class )->once()->andReturn( $general );
		$settings->shouldReceive( 'get_tabs' )->never();
		$settings->shouldReceive( 'get_raw_settings' )->never();
		$main->shouldReceive( 'settings' )->withNoArgs()->twice()->andReturn( $settings );

		WP_Mock::userFunction( 'hcaptcha' )->withNoArgs()->twice()->andReturn( $main );
		WP_Mock::userFunction( 'is_wp_error' )->with( null )->once()->andReturn( false );
		WP_Mock::userFunction( 'current_user_can' )
			->with( 'manage_network_options' )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_current_blog_id' )->andReturn( 1 );
		WP_Mock::userFunction( 'get_current_network_id' )->andReturn( 1 );
		WP_Mock::userFunction( 'update_option' )->never();
		FunctionMocker::replace( '\\' . Request::class . '::is_cli', false );

		$result = ( new SettingsTransfer() )->apply_import_payload( $payload );

		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 'hcaptcha_network_settings_forbidden', $result->get_error_code() );
	}

	/**
	 * Data provider for test_site_admin_cannot_import_network_settings().
	 *
	 * @return array
	 */
	public function dp_test_site_admin_cannot_import_network_settings(): array {
		return [
			'network marker omitted'   => [ [ 'theme' => 'dark' ] ],
			'network marker disabled'  => [
				[
					'_network_wide' => [],
					'theme'         => 'dark',
				],
			],
			'canonical network marker' => [
				[
					'_network_wide' => [ 'on' ],
					'theme'         => 'dark',
				],
			],
			'legacy scalar marker'     => [
				[
					'_network_wide' => 'on',
					'theme'         => 'dark',
				],
			],
		];
	}

	/**
	 * Test that legitimate settings imports remain available.
	 *
	 * @param bool $network_wide Network-wide settings are active.
	 * @param bool $is_cli       The import runs through WP-CLI.
	 * @param bool $network_admin The user can manage network settings.
	 *
	 * @dataProvider dp_test_legitimate_imports_remain_available
	 */
	public function test_legitimate_imports_remain_available(
		bool $network_wide,
		bool $is_cli,
		bool $network_admin
	): void {
		$imported_settings = [ 'theme' => 'dark' ];
		$old_settings      = [ 'theme' => 'light' ];
		$prepared_settings = [
			'_network_wide' => $network_wide ? [ 'on' ] : [],
			'theme'         => 'dark',
		];
		$payload           = $this->get_payload( $imported_settings );
		$general           = Mockery::mock( General::class );
		$settings          = Mockery::mock( Settings::class );
		$main              = Mockery::mock( Main::class );

		$general->shouldReceive( 'is_network_wide' )->withNoArgs()->once()->andReturn( $network_wide );
		$general->shouldReceive( 'pre_update_option_filter' )
			->with( array_merge( $imported_settings, [ '_network_wide' => $prepared_settings['_network_wide'] ] ), $old_settings, true )
			->once()->andReturn( $prepared_settings );
		$settings->shouldReceive( 'get_plugin_name' )->withNoArgs()->once()->andReturn( 'hCaptcha for WP' );
		$settings->shouldReceive( 'get_tab' )->with( General::class )->once()->andReturn( $general );
		$settings->shouldReceive( 'get_raw_settings' )->withNoArgs()->once()->andReturn( $old_settings );
		$settings->shouldReceive( 'get_tabs' )->withNoArgs()->once()->andReturn( [] );
		$settings->shouldReceive( 'init' )->withNoArgs()->once();
		$settings->shouldReceive( 'refresh_settings' )->withNoArgs()->once();
		$main->shouldReceive( 'settings' )->withNoArgs()->twice()->andReturn( $settings );

		WP_Mock::userFunction( 'hcaptcha' )->withNoArgs()->twice()->andReturn( $main );
		WP_Mock::userFunction( 'is_wp_error' )->with( null )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_current_blog_id' )->andReturn( 1 );
		WP_Mock::userFunction( 'get_current_network_id' )->andReturn( 1 );
		WP_Mock::userFunction( 'update_option' )
			->with( PluginSettingsBase::OPTION_NAME, $prepared_settings )->once()->andReturn( true );

		if ( $network_wide ) {
			WP_Mock::userFunction( 'get_site_option' )
				->with( PluginSettingsBase::OPTION_NAME, [] )->twice()->andReturn( $old_settings, $prepared_settings );
		}

		if ( $network_wide && ! $is_cli ) {
			WP_Mock::userFunction( 'current_user_can' )
				->with( 'manage_network_options' )->once()->andReturn( $network_admin );
		}

		FunctionMocker::replace( '\\' . Request::class . '::is_cli', $is_cli );
		FunctionMocker::replace( '\\HCaptcha\\Helpers\\HCaptcha::save_license_level' );

		$result = ( new SettingsTransfer() )->apply_import_payload( $payload );

		self::assertNull( $result );
	}

	/**
	 * Data provider for test_legitimate_imports_remain_available().
	 *
	 * @return array
	 */
	public function dp_test_legitimate_imports_remain_available(): array {
		return [
			'site admin, site settings'       => [ false, false, false ],
			'network admin, network settings' => [ true, false, true ],
			'WP-CLI, network settings'        => [ true, true, false ],
		];
	}

	/**
	 * Test that a failed network write is reported to WP-CLI without touching local settings.
	 */
	public function test_wp_cli_reports_network_write_failure(): void {
		$old_settings      = [
			'_network_wide' => [ 'on' ],
			'theme'         => 'light',
		];
		$imported_settings = [ 'theme' => 'dark' ];
		$new_settings      = [
			'_network_wide' => [ 'on' ],
			'theme'         => 'dark',
		];
		$payload           = $this->get_payload( $imported_settings );
		$general           = Mockery::mock( General::class )->makePartial();
		$general->shouldAllowMockingProtectedMethods();
		$settings = Mockery::mock( Settings::class );
		$main     = Mockery::mock( Main::class );

		$general->shouldReceive( 'get_network_wide' )->withNoArgs()->andReturn( [ 'on' ] );
		$general->shouldReceive( 'form_fields' )->withNoArgs()->twice()->andReturn( [ 'theme' => [ 'type' => 'text' ] ] );
		$general->shouldReceive( 'option_name' )
			->withNoArgs()->andReturn( PluginSettingsBase::OPTION_NAME );
		$settings->shouldReceive( 'get_plugin_name' )->withNoArgs()->once()->andReturn( 'hCaptcha for WP' );
		$settings->shouldReceive( 'get_tab' )->with( General::class )->once()->andReturn( $general );
		$settings->shouldReceive( 'get_raw_settings' )->withNoArgs()->once()->andReturn( $old_settings );
		$settings->shouldReceive( 'get_tabs' )->withNoArgs()->once()->andReturn( [] );
		$main->shouldReceive( 'settings' )->withNoArgs()->twice()->andReturn( $settings );

		WP_Mock::userFunction( 'hcaptcha' )->withNoArgs()->twice()->andReturn( $main );
		WP_Mock::userFunction( 'is_wp_error' )->with( null )->once()->andReturn( false );
		WP_Mock::userFunction( 'is_multisite' )->withNoArgs()->twice()->andReturn( true );
		WP_Mock::userFunction( 'current_user_can' )
			->with( 'manage_network_options' )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_site_option' )
			->with( PluginSettingsBase::OPTION_NAME, [] )->times( 4 )->andReturn( $old_settings );
		WP_Mock::userFunction( 'update_site_option' )
			->with( PluginSettingsBase::OPTION_NAME . '_network_wide', [ 'on' ] )->once();
		WP_Mock::userFunction( 'has_filter' )
			->with(
				'pre_update_site_option_' . PluginSettingsBase::OPTION_NAME,
				[ $general, 'pre_update_option_filter' ]
			)->once()->andReturn( 23 );
		WP_Mock::userFunction( 'remove_filter' )
			->with(
				'pre_update_site_option_' . PluginSettingsBase::OPTION_NAME,
				[ $general, 'pre_update_option_filter' ],
				23
			)->once();
		WP_Mock::expectFilterAdded(
			'pre_update_site_option_' . PluginSettingsBase::OPTION_NAME,
			[ $general, 'pre_update_option_filter' ],
			23,
			2
		);
		WP_Mock::userFunction( 'update_site_option' )
			->with( PluginSettingsBase::OPTION_NAME, $new_settings )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_current_blog_id' )->andReturn( 1 );
		WP_Mock::userFunction( 'get_current_network_id' )->andReturn( 1 );
		WP_Mock::userFunction( 'update_option' )->never();
		FunctionMocker::replace( '\\' . Request::class . '::is_cli', true );

		Mockery::mock( 'overload:WP_Error' );
		$result = ( new SettingsTransfer() )->apply_import_payload( $payload );

		self::assertInstanceOf( WP_Error::class, $result );
	}

	/** An identical network import needs no write. */
	public function test_unchanged_network_import(): void {
		$old_settings = [
			'_network_wide' => [ 'on' ],
			'theme'         => 'light',
		];
		$general      = Mockery::mock( General::class )->makePartial();
		$general->shouldReceive( 'is_network_wide' )->andReturn( true );
		$settings = Mockery::mock( Settings::class );
		$settings->shouldReceive( 'get_plugin_name' )->andReturn( 'hCaptcha for WP' );
		$settings->shouldReceive( 'get_tab' )->with( General::class )->andReturn( $general );
		$settings->shouldReceive( 'get_raw_settings' )->andReturn( $old_settings );
		$settings->shouldReceive( 'get_tabs' )->andReturn( [] );
		$main = Mockery::mock( Main::class );
		$main->shouldReceive( 'settings' )->andReturn( $settings );
		WP_Mock::userFunction( 'hcaptcha' )->andReturn( $main );
		WP_Mock::userFunction( 'is_wp_error' )->with( null )->andReturn( false );
		WP_Mock::userFunction( 'get_site_option' )->with( PluginSettingsBase::OPTION_NAME, [] )->andReturn( $old_settings );
		WP_Mock::userFunction( 'update_site_option' )->never();
		WP_Mock::userFunction( 'update_option' )->never();
		FunctionMocker::replace( '\\' . Request::class . '::is_cli', true );

		$result = ( new SettingsTransfer() )->apply_import_payload( $this->get_payload( [ 'theme' => 'light' ] ) );

		self::assertSame( 'Current and imported hCaptcha settings are the same.', $result );
	}

	/** A network write must synchronize MaxMind using the saved site option. */
	public function test_network_import_syncs_saved_maxmind_key(): void {
		$old_settings    = [
			'maxmind_key'   => 'old-key',
			'_network_wide' => [ 'on' ],
		];
		$new_settings    = [
			'maxmind_key'   => 'new-key',
			'_network_wide' => [ 'on' ],
		];
		$payload         = $this->get_payload( [] );
		$payload['keys'] = [ 'maxmind_key' => 'new-key' ];
		$general         = Mockery::mock( General::class );
		$general->shouldReceive( 'is_network_wide' )->once()->andReturn( true );
		$general->shouldReceive( 'pre_update_option_filter' )->with( $new_settings, $old_settings, true )
			->once()->andReturn( $old_settings );
		$anti_spam = Mockery::mock( AntiSpamPage::class );
		$anti_spam->shouldReceive( 'maybe_load_maxmind_db' )->with( $new_settings, $old_settings )->once();
		$settings = Mockery::mock( Settings::class );
		$settings->shouldReceive( 'get_plugin_name' )->once()->andReturn( 'hCaptcha for WP' );
		$settings->shouldReceive( 'get_tab' )->with( General::class )->once()->andReturn( $general );
		$settings->shouldReceive( 'get_tab' )->with( AntiSpamPage::class )->once()->andReturn( $anti_spam );
		$settings->shouldReceive( 'get_raw_settings' )->once()->andReturn( $old_settings );
		$settings->shouldReceive( 'get_tabs' )->once()->andReturn( [] );
		$settings->shouldReceive( 'init' )->once();
		$settings->shouldReceive( 'refresh_settings' )->once();
		$main = Mockery::mock( Main::class );
		$main->shouldReceive( 'settings' )->twice()->andReturn( $settings );
		$main->shouldReceive( 'get' )->with( MaxMindDb::class )->once()->andReturn( new \stdClass() );
		WP_Mock::userFunction( 'hcaptcha' )->times( 3 )->andReturn( $main );
		WP_Mock::userFunction( 'is_wp_error' )->with( null )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_site_option' )->with( PluginSettingsBase::OPTION_NAME, [] )
			->times( 3 )->andReturn( $old_settings, $new_settings, $new_settings );
		WP_Mock::userFunction( 'has_filter' )
			->with( 'pre_update_option_' . PluginSettingsBase::OPTION_NAME, [ $anti_spam, 'maybe_load_maxmind_db' ] )
			->once()->andReturn( false );
		WP_Mock::userFunction( 'update_option' )->never();
		FunctionMocker::replace( '\\' . Request::class . '::is_cli', true );
		FunctionMocker::replace( '\\HCaptcha\\Helpers\\HCaptcha::save_license_level' );

		self::assertNull( ( new SettingsTransfer() )->apply_import_payload( $payload, true ) );
	}

	/**
	 * Get a valid import payload.
	 *
	 * @param array $settings Settings.
	 *
	 * @return array
	 */
	private function get_payload( array $settings ): array {
		return [
			'meta'     => [
				'plugin'         => 'hCaptcha for WP',
				'schema_version' => SettingsTransfer::SCHEMA_VERSION,
			],
			'settings' => $settings,
		];
	}
}
