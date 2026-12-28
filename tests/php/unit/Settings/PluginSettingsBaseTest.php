<?php
/**
 * PluginSettingsBaseTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedMethodInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Unit\Settings;

use HCaptcha\Main;
use HCaptcha\Settings\PluginSettingsBase;
use HCaptcha\Settings\Settings;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use KAGG\Settings\Abstracts\SettingsBase;
use Mockery;
use ReflectionClass;
use ReflectionException;
use tad\FunctionMocker\FunctionMocker;
use WP_Mock;

/**
 * Class PluginSettingsBaseTest
 *
 * @group settings
 * @group plugin-settings-base
 */
class PluginSettingsBaseTest extends HCaptchaTestCase {
	/**
	 * Test command palette accessors use the page's data.
	 */
	public function test_command_palette_accessors(): void {
		$subject = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$fields = [ 'field' => [ 'type' => 'checkbox' ] ];

		$subject->shouldReceive( 'page_title' )->once()->andReturn( 'Test page' );
		$subject->shouldReceive( 'form_fields' )->once()->andReturn( $fields );

		self::assertSame( 'Test page', $subject->command_palette_page_title() );
		self::assertSame( $fields, $subject->command_palette_form_fields() );
	}


	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		$_POST = [];

		parent::tearDown();
	}

	/**
	 * Test constructor.
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_constructor(): void {
		$classname = PluginSettingsBase::class;

		$subject = Mockery::mock( $classname )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'process_args' )->once()->with( [] );
		$subject->shouldReceive( 'is_tab' )->once()->with()->andReturn( true );
		$subject->shouldReceive( 'init' )->once()->with();
		$this->set_protected_property( $subject, 'admin_mode', SettingsBase::MODE_TABS );

		WP_Mock::expectFilterAdded( 'admin_footer_text', [ $subject, 'admin_footer_text' ] );
		WP_Mock::expectFilterAdded( 'update_footer', [ $subject, 'update_footer' ], 1000 );

		WP_Mock::userFunction( 'wp_parse_args' )->andReturnUsing(
			function ( $args, $defaults ) {
				return array_merge( $defaults, $args );
			}
		);

		$constructor = ( new ReflectionClass( $classname ) )->getConstructor();

		self::assertNotNull( $constructor );

		$constructor->invoke( $subject );
	}

	/**
	 * Test menu_title() in tabs mode.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_menu_title_in_tabs_mode(): void {
		$menu_title = 'hCaptcha';
		$icon       = '<span class="kagg-settings-menu-image" aria-hidden="true"></span>';
		$subject    = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$this->set_protected_property( $subject, 'admin_mode', SettingsBase::MODE_TABS );

		$method = 'menu_title';
		self::assertSame( $icon . '<span class="kagg-settings-menu-title">' . $menu_title . '</span>', $subject->$method() );
	}

	/**
	 * Test menu_title() in pages mode.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_menu_title_in_pages_mode(): void {
		$menu_title = 'hCaptcha';
		$subject    = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$this->set_protected_property( $subject, 'admin_mode', SettingsBase::MODE_PAGES );

		$method = 'menu_title';
		self::assertSame( $menu_title, $subject->$method() );
	}

	/**
	 * Test option_group().
	 */
	public function test_option_group(): void {
		$subject = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$method = 'option_group';

		self::assertSame( 'hcaptcha_group', $subject->$method() );
	}

	/**
	 * Test option_page().
	 *
	 * @param string $admin_mode        Mode.
	 * @param bool   $is_main_menu_page Whether it is the main menu page.
	 * @param string $expected          Expected.
	 *
	 * @dataProvider dp_test_option_page
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_option_page( string $admin_mode, bool $is_main_menu_page, string $expected ): void {
		$tab_name = 'integrations';

		$subject = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$this->set_protected_property( $subject, 'admin_mode', $admin_mode );
		$subject->shouldReceive( 'is_main_menu_page' )->with()->andReturn( $is_main_menu_page );
		$subject->shouldReceive( 'tab_name' )->with()->andReturn( $tab_name );

		$method = 'option_page';

		self::assertSame( $expected, $subject->$method() );
	}

	/**
	 * Data provider for test_option_page().
	 *
	 * @return array
	 */
	public function dp_test_option_page(): array {
		return [
			'Tabs mode'            => [ SettingsBase::MODE_TABS, false, 'hcaptcha' ],
			'Pages mode, not main' => [ SettingsBase::MODE_PAGES, false, 'hcaptcha-integrations' ],
			'Pages mode, main'     => [ SettingsBase::MODE_PAGES, true, 'hcaptcha' ],
		];
	}

	/**
	 * Test option_name().
	 */
	public function test_option_name(): void {
		$subject = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$method = 'option_name';

		self::assertSame( 'hcaptcha_settings', $subject->$method() );
	}

	/**
	 * Test plugin_basename().
	 */
	public function test_plugin_basename(): void {
		$plugin_file      = '/var/www/wp-content/plugins/hcaptcha-wordpress-plugin/hcaptcha.php';
		$plugin_base_name = 'hcaptcha-wordpress-plugin/hcaptcha.php';

		$subject = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$constant = FunctionMocker::replace( 'constant', $plugin_file );

		WP_Mock::userFunction( 'plugin_basename' )->with( $plugin_file )->once()->andReturn( $plugin_base_name );

		$method = 'plugin_basename';
		self::assertSame( $plugin_base_name, $subject->$method() );
		$constant->wasCalledWithOnce( [ 'HCAPTCHA_FILE' ] );
	}

	/**
	 * Test plugin_url().
	 */
	public function test_plugin_url(): void {
		$plugin_url = 'http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin';
		$subject    = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$constant = FunctionMocker::replace( 'constant', $plugin_url );

		$method = 'plugin_url';
		self::assertSame( $plugin_url, $subject->$method() );
		$constant->wasCalledWithOnce( [ 'HCAPTCHA_URL' ] );
	}

	/**
	 * Test plugin_version().
	 */
	public function test_plugin_version(): void {
		$plugin_version = '1.0.0';

		$subject = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$constant = FunctionMocker::replace( 'constant', $plugin_version );

		$method = 'plugin_version';
		self::assertSame( $plugin_version, $subject->$method() );
		$constant->wasCalledWithOnce( [ 'HCAPTCHA_VERSION' ] );
	}

	/**
	 * Test settings_link_label().
	 */
	public function test_settings_link_label(): void {
		$subject = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$method = 'settings_link_label';
		self::assertSame( 'hCaptcha Settings', $subject->$method() );
	}

	/**
	 * Test settings_link_text().
	 */
	public function test_settings_link_text(): void {
		$subject = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$method = 'settings_link_text';

		self::assertSame( 'Settings', $subject->$method() );
	}

	/**
	 * Test text_domain().
	 */
	public function test_text_domain(): void {
		$subject = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$method = 'text_domain';

		self::assertSame( 'hcaptcha-for-forms-and-more', $subject->$method() );
	}

	/**
	 * Test setup_fields().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_setup_fields(): void {
		$subject       = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$method        = 'setup_fields';
		$option_page   = 'hcaptcha';
		$section_title = 'some_section_title';
		$prefix        = $option_page . '-' . $section_title . '-';
		$form_fields   = $this->get_test_form_fields();

		$this->set_protected_property( $subject, 'form_fields', $form_fields );

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'section_title' )->with()->once()->andReturn( $section_title );
		$subject->shouldReceive( 'is_options_screen' )->with( 'options' )->once()->andReturn( false );

		$subject->$method();

		$form_fields = $this->get_protected_property( $subject, 'form_fields' );

		foreach ( $form_fields as $key => $form_field ) {
			self::assertSame( str_replace( '_', '-', $prefix . $key ), $form_field['class'] );
		}
	}

	/**
	 * Test settings_page().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_settings_page(): void {
		$plugin_url  = 'http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin';
		$title       = 'some-section-title';
		$option_page = 'hcaptcha';
		$submit      = '<input type="submit" name="submit" id="submit" class="button button-primary" value="Save Changes">';
		$subject     = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$method      = 'settings_page';
		$constant    = FunctionMocker::replace( 'constant', $plugin_url );
		$expected    = "		<img
				src=\"$plugin_url/assets/images/hcaptcha-logo.svg\"
				alt=\"hCaptcha Logo\"
				class=\"hcaptcha-logo\"
		/>

		<form
				id=\"hcaptcha-options\"
				class=\"hcaptcha-$title\"
				action=\"options.php\"
				method=\"post\">
			$submit		</form>
		";

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'section_title' )->with()->once()->andReturn( $title );
		$subject->shouldReceive( 'option_page' )->with()->once()->andReturn( $option_page );

		$this->set_protected_property( $subject, 'form_fields', [ 'some' ] );

		WP_Mock::passthruFunction( 'admin_url' );
		WP_Mock::userFunction( 'do_settings_sections' )->with( $option_page )->once();
		WP_Mock::userFunction( 'settings_fields' )->with( 'hcaptcha_group' )->once();
		WP_Mock::userFunction( 'submit_button' )->with()->once()->andReturnUsing(
			function () use ( $submit ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo $submit;
			}
		);

		ob_start();
		$subject->$method();

		self::assertSame( $expected, ob_get_clean() );
		$constant->wasCalledWithOnce( [ 'HCAPTCHA_URL' ] );
	}

	/**
	 * Test submit_button().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_submit_button(): void {
		$subject = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$method  = 'submit_button';
		$submit  = '<input type="submit" name="submit" id="submit" class="button button-primary" value="Save Changes">';

		$this->set_protected_property( $subject, 'submit_shown', false );

		WP_Mock::userFunction( 'submit_button' )->with()->once()->andReturnUsing(
			function () use ( $submit ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo $submit;
			}
		);

		ob_start();
		$subject->$method();
		self::assertSame( $submit, ob_get_clean() );

		ob_start();
		$subject->$method();
		self::assertSame( '', ob_get_clean() );
	}

	/**
	 * Test admin_footer_text().
	 */
	public function test_admin_footer_text(): void {
		$settings = Mockery::mock( Settings::class )->makePartial();
		$settings->shouldReceive( 'get_plugin_name' )->with()->andReturn( 'hCaptcha for WP' );

		$hcaptcha = Mockery::mock( Main::class )->makePartial();
		$hcaptcha->shouldReceive( 'settings' )->with()->andReturn( $settings );

		WP_Mock::userFunction( 'hcaptcha' )->andReturn( $hcaptcha );

		$subject  = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$method   = 'admin_footer_text';
		$text     = 'Some text';
		$expected = 'Please rate <strong>hCaptcha for WP</strong> <a href="https://wordpress.org/support/plugin/hcaptcha-for-forms-and-more/reviews/#new-post" target="_blank" rel="noopener noreferrer">★★★★★</a> on <a href="https://wordpress.org/support/plugin/hcaptcha-for-forms-and-more/reviews/#new-post" target="_blank" rel="noopener noreferrer">WordPress.org</a>. Thank you!';

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_options_screen' )->with( [] )->andReturn( true );

		WP_Mock::passthruFunction( 'wp_kses' );

		self::assertSame( $expected, $subject->$method( $text ) );
	}

	/**
	 * Test admin_footer_text() on not options' screen.
	 */
	public function test_admin_footer_text_on_not_options_screen(): void {
		$subject = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$method  = 'admin_footer_text';
		$text    = 'Some text';

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_options_screen' )->with( [] )->andReturn( false );

		self::assertSame( $text, $subject->$method( $text ) );
	}

	/**
	 * Test update_footer().
	 */
	public function test_update_footer(): void {
		$plugin_version = '1.0.0';
		$constant       = FunctionMocker::replace( 'constant', $plugin_version );
		$subject        = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$method         = 'update_footer';
		$content        = 'Some content';
		$expected       = 'Version ' . $plugin_version;

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_options_screen' )->withNoArgs()->andReturn( true );

		self::assertSame( $expected, $subject->$method( $content ) );
		$constant->wasCalledWithOnce( [ 'HCAPTCHA_VERSION' ] );
	}

	/**
	 * Test update_footer() not on the options' screen.
	 */
	public function test_update_footer_not_on_options_screen(): void {
		$subject = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$method  = 'update_footer';
		$content = 'Some content';

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_options_screen' )->withNoArgs()->andReturn( false );

		self::assertSame( $content, $subject->$method( $content ) );
	}

	/**
	 * Test run_checks().
	 *
	 * @param bool   $referer            Referer.
	 * @param bool   $network_wide       Whether network-wide settings are active.
	 * @param bool   $user_can           User can.
	 * @param string $expected_capability Expected capability.
	 * @param string $expected           Expected check.
	 *
	 * @return void
	 *
	 * @dataProvider dp_test_run_checks
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_run_checks(
		bool $referer,
		bool $network_wide,
		bool $user_can,
		string $expected_capability,
		string $expected
	): void {
		$action  = 'some-action';
		$subject = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$method  = 'run_checks';

		$this->set_method_accessibility( $subject, 'run_checks' );
		$subject->shouldReceive( 'is_network_wide' )->once()->andReturn( $network_wide );

		WP_Mock::userFunction( 'check_ajax_referer' )->with( $action, 'nonce', false )->once()->andReturn( $referer );
		WP_Mock::userFunction( 'current_user_can' )->with( $expected_capability )->once()->andReturn( $user_can );

		if ( $expected ) {
			WP_Mock::userFunction( 'wp_send_json_error' )->with( $expected )->once();
		}

		$subject->$method( $action );
	}

	/**
	 * Data provider for test_run_checks().
	 *
	 * @return array
	 */
	public function dp_test_run_checks(): array {
		return [
			'Site settings allowed'    => [ true, false, true, 'manage_options', '' ],
			'Network settings allowed' => [ true, true, true, 'manage_network_options', '' ],
			'Bad referer'              => [ false, false, true, 'manage_options', 'Your session has expired. Please reload the page.' ],
			'Site settings denied'     => [ true, false, false, 'manage_options', 'You are not allowed to perform this action.' ],
			'Network settings denied'  => [ true, true, false, 'manage_network_options', 'You are not allowed to perform this action.' ],
		];
	}

	/**
	 * Test init_hooks().
	 */
	public function test_init_hooks(): void {
		$subject = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_tab_active' )->with( $subject )->andReturn( false );

		WP_Mock::expectActionAdded( 'wp_ajax_' . PluginSettingsBase::TOGGLE_SECTION_ACTION, [ $subject, 'toggle_section' ] );
		WP_Mock::expectActionAdded( 'admin_enqueue_scripts', [ $subject, 'localize_settings_base_script' ] );

		$method = 'init_hooks';
		$subject->$method();
	}

	/**
	 * Test toggle_section().
	 *
	 * @param string|null $status Status.
	 *
	 * @dataProvider dp_test_toggle_section
	 */
	public function test_toggle_section( ?string $status ): void {
		$section                = 'some-section';
		$user_id                = 1;
		$user                   = (object) [ 'ID' => $user_id ];
		$hcaptcha_user_settings = [
			'sections' => [
				$section => 'true' === $status,
			],
		];
		$subject                = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$subject->shouldReceive( 'can_manage_settings' )->once()->andReturn( true );

		$_POST['section'] = $section;

		if ( null !== $status ) {
			$_POST['status'] = $status;
		}

		FunctionMocker::replace(
			'filter_input',
			static function ( $type, $var_name, $filter ) use ( $status ) {
				return (
					'true' === $status &&
					INPUT_POST === $type &&
					'status' === $var_name &&
					FILTER_VALIDATE_BOOLEAN === $filter
				);
			}
		);

		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::passthruFunction( 'sanitize_text_field' );
		WP_Mock::userFunction( 'check_ajax_referer' )->with( PluginSettingsBase::TOGGLE_SECTION_ACTION, 'nonce', false )->once()
			->andReturn( true );
		WP_Mock::userFunction( 'wp_get_current_user' )->with()->once()->andReturn( $user );
		WP_Mock::userFunction( 'get_user_meta' )->with( $user_id, PluginSettingsBase::USER_SETTINGS_META, true )->once()
			->andReturn( false );
		WP_Mock::userFunction( 'update_user_meta' )->with( $user_id, PluginSettingsBase::USER_SETTINGS_META, $hcaptcha_user_settings )->once()->andReturn( null === $status );

		if ( null === $status ) {
			WP_Mock::userFunction( 'wp_send_json_success' )->with()->once();
		} else {
			$saved = 'true' === $status ? $hcaptcha_user_settings : [ 'sections' => [ $section => true ] ];
			WP_Mock::userFunction( 'get_user_meta' )->with( $user_id, PluginSettingsBase::USER_SETTINGS_META, true )->once()->andReturn( $saved );

			if ( 'true' === $status ) {
				WP_Mock::userFunction( 'wp_send_json_success' )->with()->once();
			} else {
				WP_Mock::userFunction( 'wp_send_json_error' )->with( 'Cannot save section status.' )->once();
			}
		}

		$subject->toggle_section();
	}

	/**
	 * Data provider for test_toggle_section().
	 *
	 * @return array
	 */
	public function dp_test_toggle_section(): array {
		return [
			'No status' => [ null ],
			'True'      => [ 'true' ],
			'False'     => [ 'false' ],
		];
	}

	/**
	 * Test localize_settings_base_script().
	 *
	 * @param bool $is_options_screen Whether on options screen.
	 *
	 * @dataProvider dp_test_localize_settings_base_script
	 */
	public function test_localize_settings_base_script( bool $is_options_screen ): void {
		$ajax_url = 'https://test.test/wp-admin/admin-ajax.php';
		$nonce    = 'some_nonce';
		$subject  = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_options_screen' )->with()->andReturn( $is_options_screen );

		if ( $is_options_screen ) {
			WP_Mock::userFunction( 'admin_url' )->with( 'admin-ajax.php' )->once()->andReturn( $ajax_url );
			WP_Mock::userFunction( 'wp_create_nonce' )->with( PluginSettingsBase::TOGGLE_SECTION_ACTION )->once()->andReturn( $nonce );
			WP_Mock::userFunction( 'wp_localize_script' )
				->with(
					PluginSettingsBase::PREFIX . '-' . SettingsBase::HANDLE,
					PluginSettingsBase::OBJECT,
					[
						'ajaxUrl'             => $ajax_url,
						'toggleSectionAction' => PluginSettingsBase::TOGGLE_SECTION_ACTION,
						'toggleSectionNonce'  => $nonce,
					]
				)
				->once();
		}

		$subject->localize_settings_base_script();
	}

	/**
	 * Data provider for test_localize_settings_base_script().
	 *
	 * @return array
	 */
	public function dp_test_localize_settings_base_script(): array {
		return [
			'On options screen'     => [ true ],
			'Not on options screen' => [ false ],
		];
	}

	/**
	 * Test toggle_section() without a user.
	 */
	public function test_toggle_section_without_a_user(): void {
		$section = 'some-section';
		$status  = '1';
		$subject = Mockery::mock( PluginSettingsBase::class )->makePartial();
		$subject->shouldReceive( 'can_manage_settings' )->once()->andReturn( true );

		$_POST['section'] = $section;
		$_POST['status']  = $status;

		FunctionMocker::replace(
			'filter_input',
			static function ( $type, $var_name, $filter ) {
				return (
					INPUT_POST === $type &&
					'status' === $var_name &&
					FILTER_VALIDATE_BOOLEAN === $filter
				);
			}
		);

		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::passthruFunction( 'sanitize_text_field' );
		WP_Mock::userFunction( 'check_ajax_referer' )->with( PluginSettingsBase::TOGGLE_SECTION_ACTION, 'nonce', false )->once()
			->andReturn( true );
		WP_Mock::userFunction( 'wp_get_current_user' )->with()->once()->andReturn( null );
		WP_Mock::userFunction( 'wp_send_json_error' )->with( 'Cannot save section status.' )->once();

		$subject->toggle_section();
	}
}
