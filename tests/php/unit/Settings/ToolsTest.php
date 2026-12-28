<?php
/**
 * ToolsTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedFunctionInspection */
/** @noinspection PhpUndefinedNamespaceInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Unit\Settings;

use HCaptcha\Main;
use HCaptcha\MigrationWizard\MigrationWizard;
use HCaptcha\Settings\Settings;
use HCaptcha\Settings\SettingsTransfer;
use HCaptcha\Settings\Tools;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use Mockery;
use ReflectionClass;
use RuntimeException;
use tad\FunctionMocker\FunctionMocker;
use WP_Mock;
use function Patchwork\redefine;

/**
 * Class ToolsTest
 *
 * @group settings
 * @group settings-tools
 */
class ToolsTest extends HCaptchaTestCase {

	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		$_POST  = [];
		$_FILES = [];

		parent::tearDown();
	}

	/**
	 * Test page_title().
	 */
	public function test_page_title(): void {
		$subject = Mockery::mock( Tools::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		self::assertSame( 'Tools', $subject->page_title() );
	}

	/**
	 * Test menu_title().
	 */
	public function test_menu_title(): void {
		$subject = Mockery::mock( Tools::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		self::assertSame( 'hCaptcha', $subject->menu_title() );
	}

	/**
	 * Test section_title().
	 */
	public function test_section_title(): void {
		$subject = Mockery::mock( Tools::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		self::assertSame( 'tools', $subject->section_title() );
	}

	/**
	 * Test command_palette_form_fields().
	 */
	public function test_command_palette_form_fields(): void {
		$subject = Mockery::mock( Tools::class )->makePartial();

		self::assertSame(
			[
				'hcaptcha-migration-wizard' => [
					'label' => 'Migration Wizard',
				],
				'hcaptcha-section-export'   => [
					'label' => 'Export Options',
				],
				'hcaptcha-section-import'   => [
					'label' => 'Import Options',
				],
			],
			$subject->command_palette_form_fields()
		);
	}

	/**
	 * Set migration wizard mock on the subject.
	 *
	 * @param Tools|Mockery\MockInterface $subject Subject.
	 *
	 * @return MigrationWizard|Mockery\MockInterface
	 */
	private function set_migration_wizard( $subject ) {
		if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
			define( 'HOUR_IN_SECONDS', 3600 );
		}

		$wizard = Mockery::mock( MigrationWizard::class );

		$ref  = new ReflectionClass( Tools::class );
		$prop = $ref->getProperty( 'migration_wizard' );
		$prop->setAccessible( true );
		$prop->setValue( $subject, $wizard );

		return $wizard;
	}

	/**
	 * Test init_hooks().
	 */
	public function test_init_hooks(): void {
		if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
			define( 'HOUR_IN_SECONDS', 3600 );
		}

		$subject = Mockery::mock( Tools::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		// Avoid running real logic inside is_tab_active() that depends on WP env.
		$subject->shouldReceive( 'is_tab_active' )->with( $subject )->andReturn( false );

		// Expect registration of AJAX hooks for export and import actions.
		WP_Mock::expectActionAdded( 'wp_ajax_' . Tools::EXPORT_ACTION, [ $subject, 'ajax_handle_export' ] );
		WP_Mock::expectActionAdded( 'wp_ajax_' . Tools::IMPORT_ACTION, [ $subject, 'ajax_handle_import' ] );

		// Migration wizard init registers its own AJAX hooks.
		WP_Mock::userFunction( 'add_action' )->withAnyArgs();

		$subject->shouldAllowMockingProtectedMethods();

		$subject->init_hooks();
	}

	/**
	 * Register migration actions when no tab matches the AJAX request.
	 */
	public function test_ajax_without_referer(): void {
		if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
			define( 'HOUR_IN_SECONDS', 3600 );
		}

		$subject = Mockery::mock( Tools::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'form_fields' )->andReturn( [] );
		$subject->shouldReceive( 'init_settings' )->once();
		$subject->shouldReceive( 'is_main_menu_page' )->andReturn( false );
		$subject->shouldReceive( 'is_tab_active' )->andReturn( false );
		WP_Mock::userFunction( 'is_admin' )->andReturn( true );
		WP_Mock::userFunction( 'wp_doing_ajax' )->andReturn( true );
		WP_Mock::expectActionAdded( 'wp_ajax_' . Tools::EXPORT_ACTION, [ $subject, 'ajax_handle_export' ] );
		WP_Mock::userFunction( 'add_action' )->withAnyArgs();

		$subject->init();

		$property = ( new ReflectionClass( Tools::class ) )->getProperty( 'migration_wizard' );
		$property->setAccessible( true );
		self::assertInstanceOf( MigrationWizard::class, $property->getValue( $subject ) );
	}

	/**
	 * Test admin_enqueue_scripts().
	 */
	public function test_admin_enqueue_scripts(): void {
		$plugin_url     = 'http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin';
		$plugin_version = '1.0.0';
		$min            = '.min';
		$ajax_url       = 'https://test.test/wp-admin/admin-ajax.php';
		$nonce          = 'some_nonce';

		$subject = Mockery::mock( Tools::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		WP_Mock::userFunction( 'hcap_min_suffix' )->andReturn( $min );

		FunctionMocker::replace(
			'constant',
			static function ( $name ) use ( $plugin_url, $plugin_version ) {
				if ( 'HCAPTCHA_URL' === $name ) {
					return $plugin_url;
				}

				if ( 'HCAPTCHA_VERSION' === $name ) {
					return $plugin_version;
				}

				return '';
			}
		);

		WP_Mock::userFunction( 'wp_enqueue_script' )
			->with(
				Tools::HANDLE,
				$plugin_url . "/assets/js/tools$min.js",
				[ 'jquery' ],
				$plugin_version,
				true
			)
			->once();

		WP_Mock::userFunction( 'wp_enqueue_style' )
			->with(
				Tools::HANDLE,
				$plugin_url . "/assets/css/tools$min.css",
				[],
				$plugin_version
			)
			->once();

		WP_Mock::userFunction( 'admin_url' )
			->with( 'admin-ajax.php' )
			->andReturn( $ajax_url )
			->once();

		WP_Mock::userFunction( 'wp_create_nonce' )
			->with( Tools::EXPORT_ACTION )
			->andReturn( $nonce )
			->once();

		WP_Mock::userFunction( 'wp_create_nonce' )
			->with( Tools::IMPORT_ACTION )
			->andReturn( $nonce )
			->once();

		WP_Mock::userFunction( 'wp_localize_script' )
			->with(
				Tools::HANDLE,
				Tools::OBJECT,
				[
					'ajaxUrl'        => $ajax_url,
					'exportAction'   => Tools::EXPORT_ACTION,
					'exportNonce'    => $nonce,
					'importAction'   => Tools::IMPORT_ACTION,
					'importNonce'    => $nonce,
					'exportFailed'   => 'Export failed.',
					'importFailed'   => 'Import failed.',
					'selectJsonFile' => 'Please select a JSON file.',
				]
			)
			->once();

		$wizard = $this->set_migration_wizard( $subject );
		$wizard->shouldReceive( 'admin_enqueue_scripts' )->once();

		$subject->admin_enqueue_scripts();
	}

	/**
	 * Test ajax_handle_export().
	 *
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 */
	public function test_ajax_handle_export(): void {
		$subject = Mockery::mock( Tools::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'run_checks' )->with( Tools::EXPORT_ACTION )->once();

		$include_keys = true;

		FunctionMocker::replace(
			'HCaptcha\Helpers\Request::filter_input',
			static function ( $type, $name ) use ( $include_keys ) {
				if ( INPUT_POST === $type && 'include_keys' === $name ) {
					return $include_keys ? 'on' : 'off';
				}

				return null;
			}
		);

		$export_data = [ 'some' => 'data' ];

		// Replace the method even when another test has already loaded SettingsTransfer.
		$transfer = Mockery::mock( SettingsTransfer::class );

		$transfer->shouldReceive( 'build_export_payload' )
			->with( $include_keys )
			->once()
			->andReturn( $export_data );

		redefine( SettingsTransfer::class . '::build_export_payload', [ $transfer, 'build_export_payload' ] );

		WP_Mock::userFunction( 'wp_send_json' )
			->with( $export_data )
			->once();

		$subject->ajax_handle_export();
	}

	/**
	 * Test that a valid export nonce does not bypass network settings permissions.
	 *
	 * @param string $include_keys Include keys request value.
	 *
	 * @dataProvider dp_test_ajax_handle_export_denies_network_settings
	 */
	public function test_ajax_handle_export_denies_network_settings( string $include_keys ): void {
		$_POST['include_keys'] = $include_keys;

		$subject = Mockery::mock( Tools::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_network_wide' )->once()->andReturn( true );

		WP_Mock::userFunction( 'check_ajax_referer' )
			->with( Tools::EXPORT_ACTION, 'nonce', false )->once()->andReturn( true );
		WP_Mock::userFunction( 'current_user_can' )
			->with( 'manage_network_options' )->once()->andReturn( false );
		WP_Mock::userFunction( 'wp_send_json_error' )
			->with( 'You are not allowed to perform this action.' )->once()
			->andThrow( new RuntimeException( 'Export denied.' ) );
		WP_Mock::userFunction( 'wp_send_json' )->never();

		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Export denied.' );

		$subject->ajax_handle_export();
	}

	/**
	 * Data provider for test_ajax_handle_export_denies_network_settings().
	 *
	 * @return array
	 */
	public function dp_test_ajax_handle_export_denies_network_settings(): array {
		return [
			'without keys' => [ 'off' ],
			'with keys'    => [ 'on' ],
		];
	}

	/**
	 * Test ajax_handle_import() success.
	 *
	 * @param bool   $has_skipped_hosts Whether the user may not import Enterprise hosts of the file.
	 * @param string $message           Expected message.
	 *
	 * @dataProvider dp_test_ajax_handle_import_success
	 */
	public function test_ajax_handle_import_success( bool $has_skipped_hosts, string $message ): void {
		$subject = Mockery::mock( Tools::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'run_checks' )->with( Tools::IMPORT_ACTION )->once();

		$tmp_name     = tempnam( sys_get_temp_dir(), 'hcap_import' );
		$json_content = '{"key":"value"}';
		$decoded_data = [ 'key' => 'value' ];

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $tmp_name, $json_content );

		$_FILES['import_file'] = [
			'tmp_name' => $tmp_name,
			'error'    => UPLOAD_ERR_OK,
		];

		FunctionMocker::replace( 'is_uploaded_file', true );

		$transfer = Mockery::mock( SettingsTransfer::class );
		$transfer->shouldReceive( 'apply_import_payload' )
			->with( $decoded_data, false )
			->once()
			->andReturn( null );

		$transfer->shouldReceive( 'has_skipped_hosts' )
			->with( $decoded_data, false )
			->once()
			->andReturn( $has_skipped_hosts );

		redefine( SettingsTransfer::class . '::apply_import_payload', [ $transfer, 'apply_import_payload' ] );
		redefine( SettingsTransfer::class . '::has_skipped_hosts', [ $transfer, 'has_skipped_hosts' ] );

		WP_Mock::userFunction( 'is_wp_error' )->andReturn( false );

		$tools = Mockery::mock( Tools::class )->makePartial();
		$this->set_protected_property( $tools, 'admin_mode', Tools::MODE_TABS );
		$tools->shouldReceive( 'tab_url' )->with( $tools )->once()->andReturn( 'options-general.php?page=hcaptcha&tab=tools' );
		$settings = Mockery::mock( Settings::class );
		$settings->shouldReceive( 'get_tab' )->with( Tools::class )->andReturn( $tools );
		$main = Mockery::mock( Main::class );
		$main->shouldReceive( 'settings' )->andReturn( $settings );
		WP_Mock::userFunction( 'hcaptcha' )->andReturn( $main );

		WP_Mock::userFunction( 'wp_send_json_success' )
			->with(
				[
					'message'  => $message,
					'redirect' => 'options-general.php?page=hcaptcha&tab=tools',
				]
			)
			->once();

		$subject->ajax_handle_import();

		if ( file_exists( $tmp_name ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			unlink( $tmp_name );
		}
	}

	/**
	 * Data provider for test_ajax_handle_import_success().
	 *
	 * @return array
	 */
	public function dp_test_ajax_handle_import_success(): array {
		return [
			'all settings'  => [ false, 'hCaptcha settings were successfully imported.' ],
			'without hosts' => [
				true,
				'hCaptcha settings were successfully imported. Enterprise hosts were not imported, because you are not allowed to change them.',
			],
		];
	}

	/**
	 * Test ajax_handle_import() failure.
	 */
	public function test_ajax_handle_import_failure(): void {
		$subject = Mockery::mock( Tools::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'run_checks' )->with( Tools::IMPORT_ACTION )->once();

		$tmp_name     = tempnam( sys_get_temp_dir(), 'hcap_import' );
		$json_content = '{"error":"payload"}';
		$decoded_data = [ 'error' => 'payload' ];

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $tmp_name, $json_content );

		$_FILES['import_file'] = [
			'tmp_name' => $tmp_name,
			'error'    => UPLOAD_ERR_OK,
		];

		FunctionMocker::replace( 'is_uploaded_file', true );

		$error_message = 'Import failed reason';
		$error         = Mockery::mock( 'overload:WP_Error' );

		$error->shouldReceive( 'get_error_message' )->andReturn( $error_message );

		$transfer = Mockery::mock( SettingsTransfer::class );

		$transfer->shouldReceive( 'apply_import_payload' )
			->with( $decoded_data, false )
			->andReturn( $error );

		redefine( SettingsTransfer::class . '::apply_import_payload', [ $transfer, 'apply_import_payload' ] );

		WP_Mock::userFunction( 'is_wp_error' )->with( $error )->andReturn( true );

		WP_Mock::userFunction( 'wp_send_json_error' )
			->with( [ 'message' => $error_message ] )
			->once();

		$subject->ajax_handle_import();

		if ( file_exists( $tmp_name ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			unlink( $tmp_name );
		}
	}

	/**
	 * Test ajax_handle_import() rejects a non-uploaded file.
	 */
	public function test_ajax_handle_import_rejects_non_uploaded_file(): void {
		$subject = Mockery::mock( Tools::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'run_checks' )->with( Tools::IMPORT_ACTION )->once();

		$_FILES['import_file'] = [
			'tmp_name' => 'not-uploaded.json',
			'error'    => UPLOAD_ERR_OK,
		];

		FunctionMocker::replace( 'is_uploaded_file', false );

		WP_Mock::userFunction( 'wp_send_json_error' )
			->with( [ 'message' => 'Import failed.' ] )
			->once();

		$subject->ajax_handle_import();
	}

	/**
	 * Test import failure when the uploaded file cannot be read.
	 */
	public function test_ajax_handle_import_rejects_unreadable_file(): void {
		$subject = Mockery::mock( Tools::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'run_checks' )->with( Tools::IMPORT_ACTION )->once();

		$_FILES['import_file'] = [
			'tmp_name' => 'unreadable.json',
			'error'    => UPLOAD_ERR_OK,
		];

		FunctionMocker::replace( 'is_uploaded_file', true );

		WP_Mock::userFunction( 'wp_send_json_error' )
			->with( [ 'message' => 'Import failed.' ] )
			->once();

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Unreadable test file intentionally warns.
		set_error_handler(
			static function () {
				return true;
			}
		);

		try {
			$subject->ajax_handle_import();
		} finally {
			restore_error_handler();
		}
	}

	/**
	 * Test section_callback() default (sections are open).
	 */
	public function test_section_callback(): void {
		$subject = Mockery::mock( Tools::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$user = (object) [ 'ID' => 1 ];

		$wizard = $this->set_migration_wizard( $subject );
		$wizard->shouldReceive( 'render_section' )->once();
		$subject->shouldReceive( 'get_enabled_integrations' )->once()->andReturn( [ 'cf7_status' => 'Contact Form 7' ] );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );

		WP_Mock::userFunction( 'wp_get_current_user' )->with()->andReturn( $user );
		WP_Mock::userFunction( 'get_user_meta' )->with( $user->ID, Tools::USER_SETTINGS_META, true )->andReturn( [] );
		WP_Mock::expectAction( 'kagg_settings_header' );

		WP_Mock::userFunction( 'esc_html_e' )->andReturnUsing(
			static function ( $text ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo $text;
			}
		);
		WP_Mock::userFunction( 'esc_attr_e' )->andReturnUsing(
			static function ( $text ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo $text;
			}
		);

		ob_start();
		$subject->section_callback( [] );
		$output = ob_get_clean();

		self::assertStringContainsString( '<div class="hcaptcha-header-bar">', $output );
		self::assertStringContainsString( '<h3 class="hcaptcha-section-migration-wizard">', $output );
		self::assertStringContainsString( '<div id="hcaptcha-message"></div>', $output );
		self::assertStringContainsString( '<h3 class="hcaptcha-section-export">', $output );
		self::assertStringContainsString( '<div id="hcaptcha-section-export">', $output );
		self::assertStringContainsString( '<h3 class="hcaptcha-section-import">', $output );
		self::assertStringContainsString( '<div id="hcaptcha-section-import" class="hcaptcha-section-import">', $output );
		self::assertStringContainsString( 'Manage migration wizard, export and import of hCaptcha plugin settings.', $output );
		self::assertStringContainsString( 'Export your hCaptcha settings to a JSON file.', $output );
		self::assertStringContainsString( 'Import your hCaptcha settings from a JSON file.', $output );
		self::assertStringContainsString( 'Missing settings keep their current values.', $output );
		self::assertStringContainsString( 'Contact Form 7', $output );
	}

	/**
	 * Test section_callback() with closed sections from user meta.
	 */
	public function test_section_callback_closed_sections(): void {
		$subject = Mockery::mock( Tools::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$user = (object) [ 'ID' => 1 ];

		$wizard = $this->set_migration_wizard( $subject );
		$wizard->shouldReceive( 'render_section' )->once();
		$subject->shouldReceive( 'get_enabled_integrations' )->once()->andReturn( [ 'cf7_status' => 'Contact Form 7' ] );
		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing( 'json_encode' );

		WP_Mock::userFunction( 'wp_get_current_user' )->with()->andReturn( $user );
		WP_Mock::userFunction( 'get_user_meta' )->with( $user->ID, Tools::USER_SETTINGS_META, true )
			->andReturn(
				[
					'sections' =>
						[
							'export' => false,
							'import' => false,
						],
				]
			);
		WP_Mock::expectAction( 'kagg_settings_header' );

		WP_Mock::userFunction( 'esc_html_e' )->andReturnUsing(
			static function ( $text ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo $text;
			}
		);
		WP_Mock::userFunction( 'esc_attr_e' )->andReturnUsing(
			static function ( $text ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo $text;
			}
		);

		ob_start();
		$subject->section_callback( [] );
		$output = ob_get_clean();

		self::assertStringContainsString( '<h3 class="hcaptcha-section-export closed">', $output );
		self::assertStringContainsString( '<h3 class="hcaptcha-section-import closed">', $output );
	}
}
