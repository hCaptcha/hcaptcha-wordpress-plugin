<?php
/**
 * IntegrationsTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedMethodInspection */
/** @noinspection PhpIllegalPsrClassPathInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Unit\Settings;

use HCaptcha\ACFE\Form;
use HCaptcha\CF7\Admin;
use HCaptcha\CF7\CF7;
use HCaptcha\CF7\ReallySimpleCaptcha;
use HCaptcha\Dependencies\PluginDependencyManager;
use HCaptcha\Helpers\Utils;
use HCaptcha\Main;
use HCaptcha\Settings\Integrations;
use HCaptcha\Settings\PluginSettingsBase;
use HCaptcha\Settings\Settings;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use HCaptcha\Tests\Unit\Stubs\Settings\IntegrationsTestSubject;
use HCaptcha\Tutor\Login;
use KAGG\Settings\Abstracts\SettingsBase;
use Mockery;
use ReflectionException;
use ReflectionMethod;
use tad\FunctionMocker\FunctionMocker;
use WP_Mock;

/**
 * Class IntegrationsTest
 *
 * @group settings
 * @group settings-integrations
 */
class IntegrationsTest extends HCaptchaTestCase {

	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		unset(
			$GLOBALS['wp_filter'],
			$GLOBALS['wp_filesystem'],
			$_POST['action'],
			$_POST['entity'],
			$_POST['status'],
			$_POST['manageDependencies'],
			$_POST['deactivateAll'],
			$_POST['dependencies']
		);

		parent::tearDown();
	}

	/**
	 * Test page_title().
	 */
	public function test_page_title(): void {
		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$method = 'page_title';
		self::assertSame( 'Integrations', $subject->$method() );
	}

	/**
	 * Test section_title().
	 */
	public function test_section_title(): void {
		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$method = 'section_title';
		self::assertSame( 'integrations', $subject->$method() );
	}

	/**
	 * Test init().
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_init(): void {
		$plugins = [ 'some plugins' ];
		$themes  = [ 'some themes' ];

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'form_fields' )->once();
		$subject->shouldReceive( 'init_settings' )->once();
		$subject->shouldReceive( 'is_main_menu_page' )->once()->andReturn( false );
		$subject->shouldReceive( 'is_tab_active' )->with( $subject )->once()->andReturn( false );
		$this->set_protected_property( $subject, 'plugins', $plugins );
		$this->set_protected_property( $subject, 'themes', $themes );

		// Instantiating OnboardingWizard should execute its constructor path without class overloading.
		WP_Mock::userFunction( 'wp_doing_ajax' )->once()->with()->andReturn( false );

		FunctionMocker::replace(
			'function_exists',
			static function ( $function_name ) {
				return 'get_plugins' === $function_name;
			}
		);

		WP_Mock::userFunction( 'get_plugins' )->andReturn( $plugins );
		WP_Mock::userFunction( 'wp_get_themes' )->andReturn( $themes );
		WP_Mock::userFunction( 'is_admin' )->andReturn( true );

		$subject->init();

		self::assertSame( $plugins, $this->get_protected_property( $subject, 'plugins' ) );
		self::assertSame( $themes, $this->get_protected_property( $subject, 'themes' ) );
	}

	/**
	 * Test init_hooks().
	 *
	 * @return void
	 */
	public function test_init_hooks(): void {
		$plugin_base_name = 'hcaptcha-wordpress-plugin/hcaptcha.php';

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'plugin_basename' )->andReturn( $plugin_base_name );
		$subject->shouldReceive( 'is_tab_active' )->with( $subject )->andReturn( false );

		WP_Mock::expectActionAdded( 'kagg_settings_header', [ $subject, 'search_box' ] );
		WP_Mock::expectActionAdded( 'wp_ajax_' . Integrations::ACTIVATE_ACTION, [ $subject, 'activate' ] );
		WP_Mock::expectActionAdded(
			'wp_ajax_' . Integrations::ACTIVATION_PLAN_ACTION,
			[ $subject, 'activation_plan' ]
		);
		WP_Mock::expectActionAdded(
			'wp_ajax_' . Integrations::DEACTIVATION_PLAN_ACTION,
			[ $subject, 'deactivation_plan' ]
		);
		WP_Mock::expectActionAdded( 'after_switch_theme', [ $subject, 'after_switch_theme_action' ], 0 );

		$method = 'init_hooks';

		$subject->$method();
	}

	/**
	 * Test after_switch_theme_action().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_after_switch_theme_action(): void {
		$_POST['action'] = Integrations::ACTIVATE_ACTION;

		$utils = Mockery::mock( Utils::class )->makePartial();

		$utils->shouldAllowMockingProtectedMethods();
		$this->set_protected_property( $utils, 'instance', $utils );
		$utils->shouldReceive( 'remove_action_regex' )->once()->with( '/^Avada/', 'after_switch_theme' );

		$subject = Mockery::mock( Integrations::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		$subject->shouldReceive( 'run_checks' )->once()->with( $subject::ACTIVATE_ACTION );

		WP_Mock::userFunction( 'wp_doing_ajax' )->once()->with()->andReturn( true );
		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::passthruFunction( 'sanitize_text_field' );
		WP_Mock::userFunction( 'remove_action' )->once()
			->with( 'after_switch_theme', 'et_onboarding_trigger_redirect' );
		WP_Mock::userFunction( 'remove_action' )->once()->with( 'after_switch_theme', 'avada_compat_switch_theme' );

		$subject->after_switch_theme_action();
	}

	/**
	 * Test after_switch_theme_action() when not ajax.
	 *
	 * @return void
	 */
	public function test_after_switch_theme_action_when_not_ajax(): void {
		$subject = Mockery::mock( Integrations::class )->makePartial();

		WP_Mock::userFunction( 'wp_doing_ajax' )->once()->with()->andReturn( false );

		$subject->after_switch_theme_action();
	}

	/**
	 * Test filter_activate_plugins() when no Companion plugins are in dependency.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_filter_activate_plugins_no_dependant_companions(): void {
		$input    = [ 'some/other.php' ];
		$expected = $input;
		$main     = Mockery::mock( Main::class )->makePartial();
		$main->shouldReceive( 'is_plugin_active' )->never();

		WP_Mock::userFunction( 'hcaptcha' )->with()->andReturn( $main );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$this->set_protected_property( $subject, 'plugins', [] );

		self::assertSame( $expected, $subject->filter_activate_plugins( $input ) );
	}

	/**
	 * Test filter_activate_plugins() when a Companion plugin is already active.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_filter_activate_plugins_when_companion_already_active(): void {
		$companion_pro  = 'blocksy-companion-pro/blocksy-companion.php';
		$companion_free = 'blocksy-companion/blocksy-companion.php';
		$input          = [ $companion_pro, 'some/other.php', $companion_free ];
		$expected       = [ 1 => 'some/other.php' ];
		$main           = Mockery::mock( Main::class )->makePartial();
		$main->shouldReceive( 'is_plugin_active' )->once()->with( $companion_pro )->andReturn( true );

		WP_Mock::userFunction( 'hcaptcha' )->with()->andReturn( $main );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$this->set_protected_property( $subject, 'plugins', [] );

		self::assertSame( $expected, $subject->filter_activate_plugins( $input ) );
	}

	/**
	 * Test filter_activate_plugins() when none is active but one Companion plugin is installed.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_filter_activate_plugins_when_companion_installed_but_not_active(): void {
		$companion_pro  = 'blocksy-companion-pro/blocksy-companion.php';
		$companion_free = 'blocksy-companion/blocksy-companion.php';
		$input          = [ 'some/other.php', 'another.php', $companion_pro ];
		$expected       = [ 'some/other.php', 'another.php', $companion_free ];
		$main           = Mockery::mock( Main::class )->makePartial();
		$main->shouldReceive( 'is_plugin_active' )->once()->with( $companion_pro )->andReturn( false );
		$main->shouldReceive( 'is_plugin_active' )->once()->with( $companion_free )->andReturn( false );

		WP_Mock::userFunction( 'hcaptcha' )->with()->andReturn( $main );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		// Only a free companion is installed.
		$this->set_protected_property( $subject, 'plugins', [ $companion_free => [] ] );

		self::assertSame( $expected, $subject->filter_activate_plugins( $input ) );
	}

	/**
	 * Test filter_activate_plugins() when no Companion plugin is active or installed.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_filter_activate_plugins_when_no_companion_installed_or_active(): void {
		$companion_pro  = 'blocksy-companion-pro/blocksy-companion.php';
		$companion_free = 'blocksy-companion/blocksy-companion.php';
		$input          = [ 'x.php', $companion_pro, $companion_free ];
		$expected       = $input; // Should return an original list.
		$main           = Mockery::mock( Main::class )->makePartial();
		$main->shouldReceive( 'is_plugin_active' )->once()->with( $companion_pro )->andReturn( false );
		$main->shouldReceive( 'is_plugin_active' )->once()->with( $companion_free )->andReturn( false );

		WP_Mock::userFunction( 'hcaptcha' )->with()->andReturn( $main );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$this->set_protected_property( $subject, 'plugins', [] );

		self::assertSame( $expected, $subject->filter_activate_plugins( $input ) );
	}

	/**
	 * Test init_form_fields().
	 *
	 * @param bool $is_multisite Whether it is a multisite installation.
	 *
	 * @dataProvider dp_test_init_form_fields
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_init_form_fields( bool $is_multisite ): void {
		$expected = $this->get_test_integrations_form_fields();

		if ( $is_multisite ) {
			$expected['wp_status']['options']['signup']             = 'Signup Form';
			$expected['theme_my_login_status']['options']['signup'] = 'Signup Form';
			unset( $expected['theme_my_login_status']['options']['register'] );
		}

		$mock = Mockery::mock( Integrations::class )->makePartial();
		$mock->shouldAllowMockingProtectedMethods();

		WP_Mock::userFunction( 'is_multisite' )->once()->andReturn( $is_multisite );

		$mock->init_form_fields();

		self::assertSame( $expected, $this->get_protected_property( $mock, 'form_fields' ) );
	}

	/**
	 * Data provider for test_init_form_fields().
	 *
	 * @return array
	 */
	public function dp_test_init_form_fields(): array {
		return [
			'not multisite' => [ false ],
			'multisite'     => [ true ],
		];
	}

	/**
	 * Test get_form_fields().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_get_form_fields(): void {
		$form_fields = $this->get_test_integrations_form_fields();

		$subject = Mockery::mock( Integrations::class )->makePartial();

		$this->set_protected_property( $subject, 'form_fields', $form_fields );

		self::assertSame( $form_fields, $subject->get_form_fields() );
	}

	/**
	 * Test setup_fields().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_setup_fields(): void {
		$plugin_url  = 'http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin';
		$form_fields = $this->get_test_form_fields();

		foreach ( $form_fields as &$form_field ) {
			$form_field['disabled'] = true;
		}

		unset( $form_field );

		$form_fields['wp_status']['disabled']          = false;
		$form_fields['woocommerce_status']['disabled'] = false;
		$main = Mockery::mock( Main::class )->makePartial();
		$main->shouldAllowMockingProtectedMethods();

		$main->modules = [
			'WooCommerce Register'  => [
				[ 'woocommerce_status', 'register' ],
				'woocommerce/woocommerce.php',
				'wc_register_class',
			],
			'WooCommerce Wishlists' => [
				[ 'woocommerce_wishlists_status', 'create_list' ],
				'woocommerce-wishlists/woocommerce-wishlists.php',
				'create_class',
			],
		];

		$settings = Mockery::mock( Settings::class )->makePartial();

		$this->set_protected_property( $main, 'settings', $settings );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_options_screen' )->andReturn( true );
		$subject->shouldReceive( 'get' )->with( 'paypal_payments_status' )->andReturn( [] );
		$subject->shouldReceive( 'plugin_or_theme_installed' )
			->with( 'woocommerce/woocommerce.php' )->andReturn( true );
		$subject->shouldReceive( 'plugin_or_theme_installed' )
			->with( 'woocommerce-wishlists/woocommerce-wishlists.php' )->andReturn( false );

		$this->set_protected_property( $subject, 'form_fields', $form_fields );

		WP_Mock::userFunction( 'hcaptcha' )->andReturn( $main );
		WP_Mock::passthruFunction( 'register_setting' );
		$titles = [];
		WP_Mock::userFunction( 'add_settings_field' )->andReturnUsing(
			static function ( $key, $title ) use ( &$titles ): void {
				$titles[ $key ] = $title;
			}
		);
		WP_Mock::passthruFunction( 'sanitize_file_name' );

		FunctionMocker::replace(
			'constant',
			static function ( $name ) use ( $plugin_url ) {
				if ( 'HCAPTCHA_URL' === $name ) {
					return $plugin_url;
				}

				return '';
			}
		);

		$subject->setup_fields();

		$form_fields = $this->get_protected_property( $subject, 'form_fields' );

		self::assertArrayNotHasKey( 'show_antispam_coverage', $form_fields );

		foreach ( $form_fields as $key => $form_field ) {
			if ( Integrations::SECTION_HEADER === ( $form_field['section'] ?? '' ) ) {
				continue;
			}

			$section = ( ! $form_field['installed'] ) || $form_field['disabled']
				? Integrations::SECTION_DISABLED
				: Integrations::SECTION_ENABLED;

			self::assertStringNotContainsString( '<img', $form_field['label'] );
			self::assertStringContainsString( '<img src="' . $plugin_url . '/assets/images/', $titles[ $key ] );
			self::assertStringContainsString( 'data-label="' . $form_field['label'] . '"', $titles[ $key ] );
			self::assertArrayHasKey( 'class', $form_field );
			self::assertSame( $section, $form_field['section'] );
		}
	}

	/**
	 * Test setup_fields() not on the option screen.
	 *
	 * @return void
	 */
	public function test_setup_fields_not_on_options_screen(): void {
		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_options_screen' )->andReturn( false );

		$subject->setup_fields();
		$subject->setup_sections();
	}

	/**
	 * Test the header is registered before the integration sections without a header field.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_setup_sections(): void {
		$page     = 'hcaptcha-integrations';
		$sections = [];
		$subject  = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_options_screen' )->andReturn( true );
		$subject->shouldReceive( 'get_active_tab' )->andReturn( $subject );
		$subject->shouldReceive( 'option_page' )->andReturn( $page );
		$this->set_protected_property(
			$subject,
			'form_fields',
			[
				'wp_status'   => [
					'section' => Integrations::SECTION_ENABLED,
					'title'   => '',
				],
				'acfe_status' => [
					'section' => Integrations::SECTION_DISABLED,
					'title'   => '',
				],
			]
		);

		WP_Mock::userFunction( 'add_settings_section' )
			->with( Mockery::type( 'string' ), '', [ $subject, 'section_callback' ], $page )
			->times( 3 )
			->andReturnUsing(
				static function ( string $id ) use ( &$sections ): void {
					$sections[] = $id;
				}
			);

		$subject->setup_sections();

		self::assertSame(
			[ Integrations::SECTION_HEADER, Integrations::SECTION_ENABLED, Integrations::SECTION_DISABLED ],
			$sections
		);
	}

	/**
	 * Test plugin_or_theme_installed().
	 *
	 * @return void
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_plugin_or_theme_installed(): void {
		$plugins = [
			'woocommerce/woocommerce.php' => [ 'some plugin data' ],
		];
		$themes  = [
			'twentytwentyone' => [ 'some theme data' ],
		];

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$method = 'plugin_or_theme_installed';
		$this->set_protected_property( $subject, 'plugins', $plugins );
		$this->set_protected_property( $subject, 'themes', $themes );

		self::assertTrue( $subject->$method( '' ) );

		self::assertFalse( $subject->$method( 'contact-form-7/wp-contact-form-7.php' ) );
		self::assertTrue( $subject->$method( 'woocommerce/woocommerce.php' ) );

		self::assertFalse( $subject->$method( 'Divi' ) );
		self::assertTrue( $subject->$method( 'twentytwentyone' ) );
	}

	/**
	 * Test search_box().
	 */
	public function test_search_box(): void {
		$subject  = Mockery::mock( Integrations::class )->makePartial();
		$expected = '		<div id="hcaptcha-integrations-search-wrap">
			<label for="hcaptcha-integrations-search"></label>
			<input
					type="search" id="hcaptcha-integrations-search"
					placeholder="Search integrations...">
		</div>
		';

		ob_start();
		$subject->search_box();
		$output = ob_get_clean();

		self::assertSame( $expected, $output );
	}

	/**
	 * Test settings_page() does not add an antispam indicator notice.
	 */
	public function test_settings_page_without_antispam_notice(): void {
		global $wp_settings_sections;

		$page = 'hcaptcha-integrations';

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$wp_settings_sections = [
			$page => [
				Integrations::SECTION_HEADER => [],
			],
		];

		$settings = Mockery::mock( Settings::class )->makePartial();
		$settings->shouldReceive( 'is_on' )->with( 'honeypot' )->andReturn( false );
		$settings->shouldReceive( 'is_on' )->with( 'set_min_submit_time' )->andReturn( false );
		$main = Mockery::mock( Main::class )->makePartial();
		$main->shouldReceive( 'settings' )->andReturn( $settings );

		WP_Mock::userFunction( 'hcaptcha' )->with()->andReturn( $main );
		WP_Mock::passthruFunction( 'esc_attr' );
		WP_Mock::passthruFunction( 'esc_url' );
		WP_Mock::userFunction( 'admin_url' )->with( 'options.php' )->andReturn( 'options.php' );
		WP_Mock::userFunction( 'do_settings_sections' )->with( $page )->once();
		WP_Mock::userFunction( 'settings_fields' )->with( 'hcaptcha' )->once();

		FunctionMocker::replace(
			'constant',
			static function ( string $name ): string {
				return 'HCAPTCHA_URL' === $name
					? 'https://test.test/wp-content/plugins/hcaptcha-wordpress-plugin'
					: '';
			}
		);

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_active_tab' )->with()->andReturn( $subject );
		$subject->shouldReceive( 'option_page' )->with()->andReturn( $page );
		$subject->shouldReceive( 'option_group' )->with()->andReturn( 'hcaptcha' );
		$subject->shouldReceive( 'section_title' )->with()->andReturn( 'integrations' );
		$subject->shouldReceive( 'get_savable_form_fields' )->with()->andReturn( [] );

		ob_start();
		$subject->settings_page();
		ob_get_clean();

		self::assertSame(
			[],
			$wp_settings_sections[ $page ][ Integrations::SECTION_HEADER ]
		);
	}

	/**
	 * Test section_callback()
	 *
	 * @param string $id       Section id.
	 * @param string $expected Expected value.
	 *
	 * @dataProvider dp_test_section_callback
	 */
	public function test_section_callback( string $id, string $expected ): void {
		WP_Mock::passthruFunction( 'wp_kses_post' );
		WP_Mock::userFunction( 'submit_button' );

		$settings = Mockery::mock( Settings::class )->makePartial();
		$settings->shouldReceive( 'is_on' )->with( 'honeypot' )->andReturn( false );
		$settings->shouldReceive( 'is_on' )->with( 'set_min_submit_time' )->andReturn( false );
		$main = Mockery::mock( Main::class )->makePartial();
		$main->shouldReceive( 'settings' )->andReturn( $settings );

		WP_Mock::userFunction( 'hcaptcha' )->with()->andReturn( $main );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		ob_start();
		$subject->section_callback( [ 'id' => $id ] );
		self::assertSame( $expected, ob_get_clean() );
	}

	/**
	 * Test section_callback() ignores the saved antispam coverage setting.
	 */
	public function test_section_callback_enabled_without_antispam_legend(): void {
		WP_Mock::passthruFunction( 'esc_attr' );
		WP_Mock::passthruFunction( 'wp_kses_post' );

		$settings = Mockery::mock( Settings::class )->makePartial();
		$settings->shouldReceive( 'is_on' )->with( 'honeypot' )->andReturn( true );
		$settings->shouldReceive( 'is_on' )->with( 'show_antispam_coverage' )->andReturn( true );
		$main = Mockery::mock( Main::class )->makePartial();
		$main->shouldReceive( 'settings' )->andReturn( $settings );

		WP_Mock::userFunction( 'hcaptcha' )->with()->andReturn( $main );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		ob_start();
		$subject->section_callback( [ 'id' => Integrations::SECTION_ENABLED ] );
		$output = ob_get_clean();

		self::assertStringNotContainsString( 'hcaptcha-antispam-legend', $output );
		self::assertStringNotContainsString( 'antispam-honeypot', $output );
	}

	/**
	 * Data provider for test_section_callback().
	 *
	 * @return array
	 */
	public function dp_test_section_callback(): array {
		return [
			'header'   => [
				Integrations::SECTION_HEADER,
				'		<div class="hcaptcha-header-bar">
			<div class="hcaptcha-header">
				<h2>
					Integrations				</h2>
			</div>
					</div>

		<div id="hcaptcha-admin-notices">
					</div>
		<div id="hcaptcha-message"></div>
						<p>
					Manage integrations with popular plugins and themes such as Contact Form 7, Elementor Pro, WPForms, and more.				</p>
				<p>
					You can activate and deactivate a plugin or theme by clicking on its logo.				</p>
				<p>
					Don\'t see your plugin or theme here? Use the `[hcaptcha]` <a href="https://wordpress.org/plugins/hcaptcha-for-forms-and-more/#does%20the%20%5Bhcaptcha%5D%20shortcode%20have%20arguments%3F" target="_blank">shortcode</a> or <a href="https://github.com/hCaptcha/hcaptcha-wordpress-plugin/issues" target="_blank">request an integration</a>.				</p>
				',
			],
			'enabled'  => [
				Integrations::SECTION_ENABLED,
				'				<hr class="hcaptcha-enabled-section">
				<h3>Active plugins and themes</h3>
				',
			],
			'disabled' => [
				Integrations::SECTION_DISABLED,
				'				<hr class="hcaptcha-disabled-section">
				<h3>Inactive plugins and themes</h3>
				',
			],
			'default'  => [
				'',
				'',
			],
		];
	}

	/**
	 * Test admin_enqueue_scripts().
	 *
	 * @param bool   $activated  Plugin activated status.
	 * @param string $min_suffix Asset suffix.
	 *
	 * @throws ReflectionException ReflectionException.
	 * @dataProvider dp_test_admin_enqueue_scripts
	 */
	public function test_admin_enqueue_scripts( bool $activated, string $min_suffix ): void {
		$plugin_url     = 'http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin';
		$plugin_version = '1.0.0';
		$ajax_url       = 'https://test.test/wp-admin/admin-ajax.php';
		$nonce          = 'some_nonce';
		$cf7_status     = 'cf7_status';
		$cf7            = 'contact-form-7/wp-contact-form-7.php';

		$theme         = Mockery::mock( 'WP_Theme' );
		$default_theme = Mockery::mock( 'WP_Theme' );

		$_GET['nonce']            = $nonce;
		$_GET['suggest_activate'] = $cf7_status;

		$main = Mockery::mock( Main::class )->makePartial();
		$main->shouldReceive( 'plugin_or_theme_active' )->once()->with( [ $cf7 ] )->andReturn( $activated );

		$main->modules = [
			'Contact Form 7' => [
				[ $cf7_status, null ],
				$cf7,
				[ CF7::class, Admin::class, ReallySimpleCaptcha::class ],
			],
		];

		WP_Mock::userFunction( 'hcaptcha' )->with()->andReturn( $main );

		FunctionMocker::replace(
			'\WP_Theme::get_core_default_theme',
			static function () use ( $default_theme ) {
				return $default_theme;
			}
		);

		$theme->shouldReceive( 'get_stylesheet' )->andReturn( 'Divi' );
		$theme->shouldReceive( 'get' )->with( 'Name' )->andReturn( 'Divi' );
		$default_theme->shouldReceive( 'get_stylesheet' )->andReturn( 'twentytwentyone' );
		$default_theme->shouldReceive( 'get' )->andReturn( 'Twenty Twenty-One' );

		$themes = [
			'Divi'            => $theme,
			'twentytwentyone' => $default_theme,
		];

		$subject = IntegrationsTestSubject::make();
		$this->set_protected_property( $subject, 'min_suffix', $min_suffix );
		$this->set_protected_property( $subject, 'themes', $themes );

		FunctionMocker::replace(
			'constant',
			static function ( $name ) use ( $plugin_url, $plugin_version ) {
				if ( 'HCAPTCHA_URL' === $name ) {
					return $plugin_url;
				}

				if ( 'HCAPTCHA_VERSION' === $name ) {
					return $plugin_version;
				}

				if ( 'HCAPTCHA_PATH' === $name ) {
					return HCAPTCHA_TEST_PATH;
				}

				return '';
			}
		);

		WP_Mock::userFunction( 'wp_enqueue_script' )
			->with(
				Integrations::DIALOG_HANDLE,
				$plugin_url . "/assets/js/kagg-dialog$min_suffix.js",
				[],
				$plugin_version,
				true
			)
			->once();

		WP_Mock::userFunction( 'wp_enqueue_style' )
			->with(
				Integrations::DIALOG_HANDLE,
				$plugin_url . "/assets/css/kagg-dialog$min_suffix.css",
				[],
				$plugin_version
			)
			->once();

		WP_Mock::userFunction( 'wp_enqueue_script' )
			->with(
				Integrations::HANDLE,
				$plugin_url . "/assets/js/integrations$min_suffix.js",
				[ 'jquery', Integrations::DIALOG_HANDLE ],
				$plugin_version,
				true
			)
			->once();

		WP_Mock::userFunction( 'wp_get_theme' )->with()->andReturn( $theme )->once();

		WP_Mock::userFunction( 'admin_url' )
			->with( 'admin-ajax.php' )
			->andReturn( $ajax_url )
			->once();

		WP_Mock::userFunction( 'wp_create_nonce' )
			->with( Integrations::ACTIVATE_ACTION )
			->andReturn( $nonce )
			->once();
		WP_Mock::userFunction( 'wp_create_nonce' )
			->with( Integrations::ACTIVATION_PLAN_ACTION )
			->andReturn( $nonce )
			->once();
		WP_Mock::userFunction( 'wp_create_nonce' )
			->with( Integrations::DEACTIVATION_PLAN_ACTION )
			->andReturn( $nonce )
			->once();

		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::passthruFunction( 'sanitize_text_field' );

		WP_Mock::userFunction( 'wp_verify_nonce' )
			->with( $nonce, Integrations::ACTIVATE_ACTION )
			->andReturn( true )
			->once();

		WP_Mock::userFunction( 'wp_localize_script' )
			->with(
				Integrations::HANDLE,
				Integrations::OBJECT,
				[
					'ajaxUrl'              => $ajax_url,
					'action'               => Integrations::ACTIVATE_ACTION,
					'nonce'                => $nonce,
					'activationPlanAction' => Integrations::ACTIVATION_PLAN_ACTION,
					'activationPlanNonce'  => $nonce,
					'planAction'           => Integrations::DEACTIVATION_PLAN_ACTION,
					'planNonce'            => $nonce,
					'installPluginMsg'     => 'Install and activate %s plugin?',
					'installThemeMsg'      => 'Install and activate %s theme?',
					'activatePluginMsg'    => 'Activate %s plugin?',
					'deactivatePluginMsg'  => 'Deactivate %s plugin?',
					'activateThemeMsg'     => 'Activate %s theme?',
					'deactivateThemeMsg'   => 'Deactivate %s theme?',
					'selectThemeMsg'       => 'Select theme to activate:',
					'onlyOneThemeMsg'      => 'Cannot deactivate the only theme on the site.',
					'dependenciesMsg'      => 'Also deactivate dependencies:',
					'deactivateAllMsg'     => 'Deactivate all',
					'loadingDepsMsg'       => 'Checking dependencies…',
					'suggestActivate'      => $activated ? '' : $cf7_status,
					'suggestActivateMsg'   => 'Activate plugin or theme by clicking on its logo.',
					'unexpectedErrorMsg'   => 'Unexpected error.',
					'OKBtnText'            => 'OK',
					'CancelBtnText'        => 'Cancel',
					'themes'               => [ 'twentytwentyone' => 'Twenty Twenty-One' ],
					'defaultTheme'         => 'twentytwentyone',
				]
			)
			->once();

		$style_version = $plugin_version . ( '' === $min_suffix ? '-' . filemtime( HCAPTCHA_TEST_PATH . '/assets/css/integrations.css' ) : '' );

		WP_Mock::userFunction( 'wp_enqueue_style' )
			->with(
				Integrations::HANDLE,
				$plugin_url . "/assets/css/integrations$min_suffix.css",
				[ PluginSettingsBase::PREFIX . '-' . SettingsBase::HANDLE, Integrations::DIALOG_HANDLE ],
				$style_version
			)
			->once();

		$subject->admin_enqueue_scripts();
	}

	/**
	 * Data provider for test_admin_enqueue_scripts().
	 *
	 * @return array
	 */
	public function dp_test_admin_enqueue_scripts(): array {
		return [
			[ true, '.min' ],
			[ false, '.min' ],
			[ false, '' ],
		];
	}

	/**
	 * Test saving integrations preserves the retired option value.
	 */
	public function test_save_preserves_antispam_coverage(): void {
		$form_fields = $this->get_test_form_fields();
		self::assertArrayNotHasKey( 'show_antispam_coverage', $form_fields );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'form_fields' )->andReturn( $form_fields );
		$subject->shouldReceive( 'get_network_wide' )->andReturn( [] );
		$subject->shouldReceive( 'is_network_wide' )->andReturn( false );

		WP_Mock::userFunction( 'current_user_can' )->with( 'manage_network_options' )->andReturn( true );

		$old_value = [ 'show_antispam_coverage' => [ 'on' ] ];
		$value     = [ 'wp_status' => [ 'comment' ] ];
		$result    = $subject->pre_update_option_filter( $value, $old_value );

		self::assertSame( [ 'on' ], $result['show_antispam_coverage'] );
		self::assertSame( [ 'comment' ], $result['wp_status'] );
	}

	/**
	 * Test activation dependency notice.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_activation_plan(): void {
		$status      = 'elementor_pro_status';
		$entity_name = 'Elementor Pro';
		$plan        = [
			'items' => [
				[
					'plugin' => 'elementor/elementor.php',
					'name'   => 'Elementor',
					'depth'  => 0,
				],
			],
		];
		$subject     = Mockery::mock( Integrations::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'run_checks' )->with( Integrations::ACTIVATION_PLAN_ACTION )->once();
		$subject->shouldReceive( 'get_activation_error' )
			->with( true, $entity_name, '' )->once()->andReturn( null );
		$subject->shouldReceive( 'build_activation_plan' )
			->with( $status, $entity_name )->once()->andReturn( $plan );

		$this->set_protected_property(
			$subject,
			'form_fields',
			[ $status => [ 'label' => $entity_name ] ]
		);

		$_POST['entity'] = 'plugin';
		$_POST['status'] = $status;

		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::passthruFunction( 'sanitize_text_field' );
		WP_Mock::passthruFunction( 'esc_html' );
		WP_Mock::userFunction( 'wp_send_json_success' )
			->with( [ 'notice' => 'Elementor will also be activated.' ] )->once();

		$subject->activation_plan();
	}

	/**
	 * Test Tutor LMS activation targets Pro before Lite.
	 *
	 * @return void
	 */
	public function test_tutor_status_plugins_prefer_pro(): void {
		$main          = Mockery::mock( Main::class )->makePartial();
		$main->modules = [
			'Tutor Login' => [
				[ 'tutor_status', 'login' ],
				[ 'tutor-pro/tutor-pro.php', 'tutor/tutor.php' ],
				Login::class,
			],
		];

		WP_Mock::userFunction( 'hcaptcha' )->with()->andReturn( $main );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		self::assertSame(
			[ 'tutor-pro/tutor-pro.php', 'tutor/tutor.php' ],
			$subject->get_status_plugins( 'tutor_status' )
		);
	}

	/**
	 * Test Tutor LMS Lite is a child dependency even when it is not installed.
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_tutor_pro_activation_orders_dependency_first(): void {
		$pro     = 'tutor-pro/tutor-pro.php';
		$lite    = 'tutor/tutor.php';
		$plugins = [
			$pro => [
				'Name'            => 'Tutor LMS Pro',
				'RequiresPlugins' => 'tutor',
			],
		];

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$this->set_protected_property( $subject, 'plugins', $plugins );
		$subject->shouldReceive( 'get_plugin_data' )->andReturnUsing(
			static function ( string $plugin ) use ( $plugins ): array {
				return $plugins[ $plugin ] ?? [];
			}
		);
		$subject->shouldAllowMockingProtectedMethods();
		$tree = $subject->build_plugins_tree( $pro );

		self::assertSame( $pro, $tree['plugin'] );
		self::assertSame( $lite, $tree['children'][0]['plugin'] );
		self::assertSame( [], $tree['children'][0]['children'] );
	}

	/**
	 * Test activate() for the plugin.
	 *
	 * @throws ReflectionException ReflectionException.
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 * @noinspection PhpVariableIsUsedOnlyInClosureInspection
	 */
	public function test_activate_for_plugin(): void {
		$activate    = true;
		$entity      = 'plugin';
		$new_theme   = '';
		$status      = 'acfe_status';
		$form_fields = $this->get_test_form_fields();
		$entity_name = $form_fields[ $status ]['label'];

		$main    = Mockery::mock( Main::class )->makePartial();
		$form    = Mockery::mock( Form::class )->makePartial();
		$subject = Mockery::mock( Integrations::class )->makePartial();

		$modules  = [
			'ACF Extended Form' => [
				[ $status, 'form' ],
				[ 'acf-extended-pro/acf-extended.php', 'acf-extended/acf-extended.php' ],
				$form,
			],
		];
		$entities = $modules['ACF Extended Form'][1];

		$main->modules = $modules;

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'run_checks' )->with( Integrations::ACTIVATE_ACTION )->once();
		$subject->shouldReceive( 'get_plugin_activation_error' )->with()->once()->andReturn( null );
		$subject->shouldReceive( 'process_plugins' )->with( $activate, $entities, $entity_name )->once();

		$this->set_protected_property( $subject, 'form_fields', $form_fields );

		FunctionMocker::replace(
			'filter_input',
			static function ( $type, $var_name, $filter ) use ( $activate, $entity, $new_theme, $status ) {
				if ( INPUT_POST === $type && 'activate' === $var_name && FILTER_VALIDATE_BOOLEAN === $filter ) {
					return $activate;
				}

				if ( INPUT_POST === $type && 'entity' === $var_name && FILTER_SANITIZE_FULL_SPECIAL_CHARS === $filter ) {
					return $entity;
				}

				if ( INPUT_POST === $type && 'newTheme' === $var_name && FILTER_SANITIZE_FULL_SPECIAL_CHARS === $filter ) {
					return $new_theme;
				}

				if ( INPUT_POST === $type && 'status' === $var_name && FILTER_SANITIZE_FULL_SPECIAL_CHARS === $filter ) {
					return $status;
				}

				return null;
			}
		);

		$header_remove      = FunctionMocker::replace( 'header_remove' );
		$http_response_code = FunctionMocker::replace( 'http_response_code' );

		WP_Mock::userFunction( 'hcaptcha' )->with()->once()->andReturn( $main );

		$subject->activate();

		$header_remove->wasCalledWithOnce( [ 'Location' ] );
		$http_response_code->wasCalledWithOnce( [ 200 ] );
	}

	/**
	 * Test activate() for a plugin without the required capability.
	 *
	 * @throws ReflectionException ReflectionException.
	 * @noinspection PhpVariableIsUsedOnlyInClosureInspection
	 */
	public function test_activate_for_plugin_without_capability(): void {
		$activate    = false;
		$entity      = 'plugin';
		$new_theme   = '';
		$status      = 'acfe_status';
		$form_fields = $this->get_test_form_fields();

		$subject = Mockery::mock( Integrations::class )->makePartial();

		$permission_error = Mockery::mock( 'overload:WP_Error' );
		$permission_error->shouldReceive( 'get_error_message' )
			->with()->once()
			->andReturn( 'You are not allowed to activate or deactivate plugins on this site.' );

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'run_checks' )->with( Integrations::ACTIVATE_ACTION )->once();
		$subject->shouldReceive( 'get_plugin_activation_error' )->with()->once()->andReturn( $permission_error );
		$subject->shouldReceive( 'process_plugins' )->never();

		$this->set_protected_property( $subject, 'form_fields', $form_fields );

		FunctionMocker::replace(
			'filter_input',
			static function ( $type, $var_name, $filter ) use ( $activate, $entity, $new_theme, $status ) {
				if ( INPUT_POST === $type && 'activate' === $var_name && FILTER_VALIDATE_BOOLEAN === $filter ) {
					return $activate;
				}

				if ( INPUT_POST === $type && 'entity' === $var_name && FILTER_SANITIZE_FULL_SPECIAL_CHARS === $filter ) {
					return $entity;
				}

				if ( INPUT_POST === $type && 'newTheme' === $var_name && FILTER_SANITIZE_FULL_SPECIAL_CHARS === $filter ) {
					return $new_theme;
				}

				if ( INPUT_POST === $type && 'status' === $var_name && FILTER_SANITIZE_FULL_SPECIAL_CHARS === $filter ) {
					return $status;
				}

				return null;
			}
		);

		WP_Mock::passthruFunction( 'esc_html' );
		WP_Mock::userFunction( 'wp_send_json_error' )
			->with( 'You are not allowed to activate or deactivate plugins on this site.' )
			->once();

		$subject->activate();
	}

	/**
	 * Test activate() for theme.
	 *
	 * @throws ReflectionException ReflectionException.
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 * @noinspection PhpVariableIsUsedOnlyInClosureInspection
	 */
	public function test_activate_for_theme(): void {
		$activate    = false; // Deactivate the theme.
		$entity      = 'theme';
		$new_theme   = 'twentytwentyfour';
		$status      = 'divi_status';
		$form_fields = $this->get_test_form_fields();

		$subject = Mockery::mock( Integrations::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'run_checks' )->with( Integrations::ACTIVATE_ACTION )->once();
		$subject->shouldReceive( 'get_theme_switch_error' )->with()->once()->andReturn( null );
		$subject->shouldReceive( 'process_theme' )->with( $new_theme )->once();

		$this->set_protected_property( $subject, 'form_fields', $form_fields );

		FunctionMocker::replace(
			'filter_input',
			static function ( $type, $var_name, $filter ) use ( $activate, $entity, $new_theme, $status ) {
				if ( INPUT_POST === $type && 'activate' === $var_name && FILTER_VALIDATE_BOOLEAN === $filter ) {
					return $activate;
				}

				if ( INPUT_POST === $type && 'entity' === $var_name && FILTER_SANITIZE_FULL_SPECIAL_CHARS === $filter ) {
					return $entity;
				}

				if ( INPUT_POST === $type && 'newTheme' === $var_name && FILTER_SANITIZE_FULL_SPECIAL_CHARS === $filter ) {
					return $new_theme;
				}

				if ( INPUT_POST === $type && 'status' === $var_name && FILTER_SANITIZE_FULL_SPECIAL_CHARS === $filter ) {
					return $status;
				}

				return null;
			}
		);

		$header_remove      = FunctionMocker::replace( 'header_remove' );
		$http_response_code = FunctionMocker::replace( 'http_response_code' );

		$subject->activate();

		$header_remove->wasCalledWithOnce( [ 'Location' ] );
		$http_response_code->wasCalledWithOnce( [ 200 ] );
	}

	/**
	 * Test Ctrl+Click theme deactivation uses the default replacement theme for dependency safety.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_activate_for_theme_with_default_replacement_and_dependencies(): void {
		$entity        = 'theme';
		$status        = 'avada_status';
		$form_fields   = $this->get_test_form_fields();
		$entity_name   = $form_fields[ $status ]['label'];
		$default_theme = 'twentytwentyfour';
		$plan          = [
			'roots'         => [],
			'items'         => [],
			'rootBlockedBy' => [],
		];
		$consumer      = [ 'Twenty Twenty-Four' => [ 'shared/shared.php' ] ];
		$plugins       = [ 'fusion-builder/fusion-builder.php' ];
		$subject       = Mockery::mock( Integrations::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'run_checks' )->with( Integrations::ACTIVATE_ACTION )->once();
		$subject->shouldReceive( 'get_activation_error' )->with( false, $entity_name, '' )->once()->andReturn( null );
		$subject->shouldReceive( 'get_replacement_theme' )->with( '' )->once()->andReturn( $default_theme );
		$subject->shouldReceive( 'build_deactivation_plan' )
			->with( [], $entity_name, '' )->once()->andReturn( $plan );
		$subject->shouldReceive( 'get_theme_consumer' )->with( $default_theme )->once()->andReturn( $consumer );
		$subject->shouldReceive( 'get_deactivation_plugins' )
			->with( $plan, [ '' ], true, $consumer )->once()->andReturn( $plugins );
		$subject->shouldReceive( 'process_theme' )->with( '', $plugins )->once();

		$this->set_protected_property( $subject, 'form_fields', $form_fields );
		$this->mock_activate_request( false, $entity, '', $status );

		$_POST['manageDependencies'] = '1';
		$_POST['deactivateAll']      = '1';

		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::passthruFunction( 'sanitize_text_field' );

		$header_remove      = FunctionMocker::replace( 'header_remove' );
		$http_response_code = FunctionMocker::replace( 'http_response_code' );

		$subject->activate();

		$header_remove->wasCalledWithOnce( [ 'Location' ] );
		$http_response_code->wasCalledWithOnce( [ 200 ] );
	}

	/**
	 * Test activate() for a theme without the theme switching capability.
	 */
	public function test_activate_for_theme_without_switch_themes_capability(): void {
		$message          = 'You are not allowed to switch themes on this site.';
		$permission_error = Mockery::mock( 'overload:WP_Error' );
		$subject          = Mockery::mock( Integrations::class )->makePartial();

		$permission_error->shouldReceive( 'get_error_message' )->with()->once()->andReturn( $message );
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'run_checks' )->with( Integrations::ACTIVATE_ACTION )->once();
		$subject->shouldReceive( 'get_theme_switch_error' )->with()->once()->andReturn( $permission_error );
		$subject->shouldReceive( 'get_plugin_activation_error' )->never();
		$subject->shouldReceive( 'process_plugins' )->never();
		$subject->shouldReceive( 'process_theme' )->never();

		$this->set_protected_property( $subject, 'form_fields', $this->get_test_form_fields() );
		$this->mock_activate_request( false, 'theme', 'twentytwentyfour', 'divi_status' );

		WP_Mock::passthruFunction( 'esc_html' );
		WP_Mock::userFunction( 'wp_send_json_error' )->with( $message )->once();

		$subject->activate();
	}

	/**
	 * Test activate() for a theme dependency without the plugin activation capability.
	 */
	public function test_activate_for_theme_without_activate_plugins_capability(): void {
		$message          = 'You are not allowed to activate or deactivate plugins on this site.';
		$permission_error = Mockery::mock( 'overload:WP_Error' );
		$subject          = Mockery::mock( Integrations::class )->makePartial();

		$permission_error->shouldReceive( 'get_error_message' )->with()->once()->andReturn( $message );
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'run_checks' )->with( Integrations::ACTIVATE_ACTION )->once();
		$subject->shouldReceive( 'get_theme_switch_error' )->with()->once()->andReturn( null );
		$subject->shouldReceive( 'get_plugin_activation_error' )->with()->once()->andReturn( $permission_error );
		$subject->shouldReceive( 'process_plugins' )->never();
		$subject->shouldReceive( 'process_theme' )->never();

		$this->set_protected_property( $subject, 'form_fields', $this->get_test_form_fields() );
		$this->mock_activate_request( true, 'theme', '', 'avada_status' );

		WP_Mock::passthruFunction( 'esc_html' );
		WP_Mock::userFunction( 'wp_send_json_error' )->with( $message )->once();

		$subject->activate();
	}

	/**
	 * Test activate() for network-wide theme dependencies without network plugin authorization.
	 */
	public function test_activate_for_network_wide_theme_without_manage_network_plugins_capability(): void {
		$message          = 'You are not allowed to manage plugins for this network.';
		$permission_error = Mockery::mock( 'overload:WP_Error' );
		$subject          = Mockery::mock( Integrations::class )->makePartial();

		$permission_error->shouldReceive( 'get_error_message' )->with()->once()->andReturn( $message );
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'run_checks' )->with( Integrations::ACTIVATE_ACTION )->once();
		$subject->shouldReceive( 'get_theme_switch_error' )->with()->once()->andReturn( null );
		$subject->shouldReceive( 'get_plugin_activation_error' )->with()->once()->andReturn( $permission_error );
		$subject->shouldReceive( 'process_plugins' )->never();
		$subject->shouldReceive( 'process_theme' )->never();

		$this->set_protected_property( $subject, 'form_fields', $this->get_test_form_fields() );
		$this->mock_activate_request( true, 'theme', '', 'avada_status' );

		WP_Mock::passthruFunction( 'esc_html' );
		WP_Mock::userFunction( 'wp_send_json_error' )->with( $message )->once();

		$subject->activate();
	}

	/**
	 * Test activate() with an unsupported entity.
	 */
	public function test_activate_with_unsupported_entity(): void {
		$message = 'Unsupported integration entity.';
		$subject = Mockery::mock( Integrations::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'run_checks' )->with( Integrations::ACTIVATE_ACTION )->once();
		$subject->shouldReceive( 'get_theme_switch_error' )->never();
		$subject->shouldReceive( 'get_plugin_activation_error' )->never();
		$subject->shouldReceive( 'process_plugins' )->never();
		$subject->shouldReceive( 'process_theme' )->never();

		$this->set_protected_property( $subject, 'form_fields', $this->get_test_form_fields() );
		$this->mock_activate_request( true, 'unsupported', '', 'avada_status' );

		WP_Mock::passthruFunction( 'esc_html__' );
		WP_Mock::userFunction( 'wp_send_json_error' )->with( $message )->once();

		$subject->activate();
	}

	/**
	 * Test process_plugins() with activation when success.
	 *
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_process_activate_plugins_success(): void {
		$activate         = true;
		$plugins          = [ 'acf-extended-pro/acf-extended.php', 'acf-extended/acf-extended.php' ];
		$plugin_name      = 'ACF Extended';
		$plugin_trees     = [
			'acf-extended-pro/acf-extended.php' => [
				'plugin'   => 'acf-extended-pro/acf-extended.php',
				'children' => [],
				'result'   => null,
			],
		];
		$activation_stati = [];
		$result           = null;
		$status           = 'acfe_status';

		$form = Mockery::mock( Form::class )->makePartial();

		$modules = [
			'ACF Extended Form' => [
				[ $status, 'form' ],
				[ 'acf-extended-pro/acf-extended.php', 'acf-extended/acf-extended.php' ],
				$form,
			],
		];
		$main    = Mockery::mock( Main::class )->makePartial();

		$main->modules = $modules;

		WP_Mock::userFunction( 'hcaptcha' )->andReturn( $main );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$this->set_protected_property( $subject, 'plugin_trees', $plugin_trees );
		$this->set_protected_property( $subject, 'entity', 'plugin' );

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'activate_plugins' )->with( $plugins )->once()->andReturn( $result );
		$subject->shouldReceive( 'plugin_names_from_trees' )
			->with()->once()->andReturn( [ $plugin_name ] );
		$subject->shouldReceive( 'get_activation_stati' )->with()->andReturn( $activation_stati );

		WP_Mock::userFunction( 'is_wp_error' )->with( $result )->andReturn( false );
		WP_Mock::userFunction( 'wp_send_json_success' )
			->with(
				[
					'message' => 'ACF Extended plugin is activated.',
					'stati'   => $activation_stati,
				]
			)
			->once();

		$subject->process_plugins( $activate, $plugins, $plugin_name );
	}

	/**
	 * Test process_plugins() with installation activation when success.
	 *
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_process_install_plugins_success(): void {
		$activate         = true;
		$plugins          = [ 'acf-extended-pro/acf-extended.php', 'acf-extended/acf-extended.php' ];
		$plugin_name      = 'ACF Extended';
		$activation_stati = [];
		$result           = null;

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$this->set_protected_property( $subject, 'entity', 'plugin' );
		$this->set_protected_property( $subject, 'install', true );

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'activate_plugins' )->with( $plugins )->once()->andReturn( $result );
		$subject->shouldReceive( 'plugin_names_from_trees' )
			->with()->once()->andReturn( [ $plugin_name ] );
		$subject->shouldReceive( 'get_activation_stati' )->with()->andReturn( $activation_stati );

		WP_Mock::userFunction( 'is_wp_error' )->with( $result )->andReturn( false );
		WP_Mock::userFunction( 'wp_send_json_success' )
			->with(
				[
					'message' => 'ACF Extended plugin is installed and activated.',
					'stati'   => $activation_stati,
				]
			)
			->once();

		$subject->process_plugins( $activate, $plugins, $plugin_name );
	}

	/**
	 * Test process_plugins() with installation activation when error.
	 *
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_process_install_plugins_error(): void {
		$activate         = true;
		$plugins          = [ 'acf-extended-pro/acf-extended.php', 'acf-extended/acf-extended.php' ];
		$plugin_name      = 'ACF Extended';
		$activation_stati = [];
		$error_message    = 'some error message';
		$result           = Mockery::mock();

		$result->shouldReceive( 'get_error_message' )->andReturn( $error_message );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$this->set_protected_property( $subject, 'entity', 'plugin' );
		$this->set_protected_property( $subject, 'install', true );

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'activate_plugins' )->with( $plugins )->once()->andReturn( $result );
		$subject->shouldReceive( 'get_activation_stati' )->with()->andReturn( $activation_stati );

		WP_Mock::userFunction( 'is_wp_error' )->with( $result )->andReturn( true );
		WP_Mock::userFunction( 'wp_send_json_error' )
			->with(
				[
					'message' => "Error installing and activating $plugin_name plugin: $error_message.",
					'stati'   => $activation_stati,
				]
			)
			->once();

		$subject->process_plugins( $activate, $plugins, $plugin_name );
	}

	/**
	 * Test process_plugins() with activation when already activated.
	 *
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_process_activate_plugins_already_activated(): void {
		$activate         = true;
		$plugins          = [ 'acf-extended-pro/acf-extended.php', 'acf-extended/acf-extended.php' ];
		$plugin_name      = 'ACF Extended';
		$plugin_trees     = [
			'plugin'   => 'acf-extended-pro/acf-extended.php',
			'children' => [],
		];
		$activation_stati = [];
		$result           = true;

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$this->set_protected_property( $subject, 'plugin_trees', $plugin_trees );
		$this->set_protected_property( $subject, 'entity', 'plugin' );

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'activate_plugins' )->with( $plugins )->once()->andReturn( $result );
		$subject->shouldReceive( 'plugin_names_from_trees' )
			->with()->once()->andReturn( [] );
		$subject->shouldReceive( 'get_activation_stati' )->with()->andReturn( $activation_stati );

		WP_Mock::userFunction( 'is_wp_error' )->with( $result )->andReturn( false );
		WP_Mock::userFunction( 'wp_send_json_error' )
			->with(
				[
					'message' => 'Error activating ACF Extended plugin.',
					'stati'   => $activation_stati,
				]
			)
			->once();

		$subject->process_plugins( $activate, $plugins, $plugin_name );
	}

	/**
	 * Test process_plugins() with activation when error.
	 *
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_process_activate_plugins_error(): void {
		$activate         = true;
		$plugins          = [ 'acf-extended-pro/acf-extended.php', 'acf-extended/acf-extended.php' ];
		$plugin_name      = 'ACF Extended';
		$plugin_trees     = [
			'plugin'   => 'acf-extended-pro/acf-extended.php',
			'children' => [],
			'result'   => 'some error',
		];
		$activation_stati = [];
		$error_message    = $plugin_trees['result'];

		$result = Mockery::mock( 'overload:WP_Error' );
		$result->shouldReceive( 'get_error_message' )->andReturn( $error_message );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$this->set_protected_property( $subject, 'plugin_trees', $plugin_trees );
		$this->set_protected_property( $subject, 'entity', 'plugin' );

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'activate_plugins' )->with( $plugins )->once()->andReturn( $result );
		$subject->shouldReceive( 'get_activation_stati' )->with()->andReturn( $activation_stati );

		WP_Mock::userFunction( 'is_wp_error' )->with( $result )->andReturn( true );
		WP_Mock::userFunction( 'wp_send_json_error' )
			->with(
				[
					'message' => "Error activating $plugin_name plugin: $error_message.",
					'stati'   => $activation_stati,
				]
			)->once();

		$subject->process_plugins( $activate, $plugins, $plugin_name );
	}

	/**
	 * Test get_activation_stati().
	 *
	 * @return void
	 */
	public function test_get_activation_stati(): void {
		$main = Mockery::mock( Main::class )->makePartial();
		$main->shouldReceive( 'plugin_or_theme_active' )
			->with( 'woocommerce/woocommerce.php' )->andReturn( true );
		$main->shouldReceive( 'plugin_or_theme_active' )
			->with( 'woocommerce-wishlists/woocommerce-wishlists.php' )->andReturn( false );
		$expected = [
			'woocommerce_status'           => true,
			'woocommerce_wishlists_status' => false,
		];

		$main->modules = [
			'WooCommerce Register'  => [
				[ 'woocommerce_status', 'register' ],
				'woocommerce/woocommerce.php',
				'wc_register_class',
			],
			'WooCommerce Wishlists' => [
				[ 'woocommerce_wishlists_status', 'create_list' ],
				'woocommerce-wishlists/woocommerce-wishlists.php',
				'create_class',
			],
		];

		WP_Mock::userFunction( 'hcaptcha' )->andReturn( $main );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$method  = 'get_activation_stati';

		self::assertSame( $expected, $subject->$method() );
	}

	/**
	 * Test process_plugins() with deactivation.
	 *
	 * @param bool $is_multisite    It is multisite.
	 * @param bool $is_network_wide It is network wide.
	 *
	 * @return void
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 * @dataProvider dp_test_process_deactivate_plugins
	 */
	public function test_process_deactivate_plugins( bool $is_multisite, bool $is_network_wide ): void {
		$activate             = false;
		$plugins              = [ 'acf-extended-pro/acf-extended.php', 'acf-extended/acf-extended.php' ];
		$plugin_name          = 'ACF Extended';
		$deactivation_message = 'ACF Extended Pro, ACF Extended plugins are deactivated.';
		$stati                = [
			'wp_status'   => true,
			'acfe_status' => false,
		];

		$subject = Mockery::mock( Integrations::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_network_wide' )->with()->andReturn( $is_network_wide );
		$subject->shouldReceive( 'get_plugins_deactivated_message' )
			->with( $plugins, $plugin_name )->once()->andReturn( $deactivation_message );
		$subject->shouldReceive( 'get_activation_stati' )->with()->once()->andReturn( $stati );

		$network_wide = $is_multisite && $is_network_wide;

		WP_Mock::userFunction( 'is_multisite' )->with()->once()->andReturn( $is_multisite );
		WP_Mock::userFunction( 'is_plugin_active_for_network' )->andReturn( $network_wide );
		WP_Mock::userFunction( 'is_plugin_active' )->andReturn( true, true, false, false );
		WP_Mock::userFunction( 'deactivate_plugins' )->with( $plugins, false, $network_wide )->once()->andReturnUsing(
			static function () {
				echo 'Output of a deactivation hook.';
			}
		);
		WP_Mock::expectFilterAdded( 'wp_redirect', '__return_false' );
		WP_Mock::userFunction( 'wp_send_json_success' )->with(
			[
				'message' => $deactivation_message,
				'stati'   => $stati,
			]
		)->once();

		$this->expectOutputString( '' );

		$subject->process_plugins( $activate, $plugins, $plugin_name );
	}

	/**
	 * Test deactivation message lists every affected plugin.
	 */
	public function test_get_plugins_deactivated_message(): void {
		$plugins = [ 'elementor-pro/elementor-pro.php', 'elementor/elementor.php' ];
		$manager = Mockery::mock( PluginDependencyManager::class );
		$subject = Mockery::mock( Integrations::class )->makePartial();

		$manager->shouldReceive( 'get_plugin_name' )
			->with( $plugins[0] )->once()->andReturn( 'Elementor Pro' );
		$manager->shouldReceive( 'get_plugin_name' )
			->with( $plugins[1] )->once()->andReturn( 'Elementor' );

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_dependency_manager' )->with()->once()->andReturn( $manager );

		self::assertSame(
			'Elementor Pro, Elementor plugins are deactivated.',
			$subject->get_plugins_deactivated_message( $plugins )
		);
	}

	/**
	 * Data provider for test_process_deactivate_plugins().
	 *
	 * @return array
	 */
	public function dp_test_process_deactivate_plugins(): array {
		return [
			'not multisite, not network wide' => [ false, false ],
			'multisite, not network wide'     => [ true, false ],
			'not multisite, network wide'     => [ false, true ],
			'multisite, network wide'         => [ true, true ],
		];
	}

	/**
	 * Test process_theme().
	 *
	 * There is a unique issue with _n() and lower phpunit versions.
	 *
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_process_theme(): void {
		$theme              = 'Avada';
		$plugin_tree        = [ 'some plugin tree' ];
		$plugin_names       = [ 'Avada Builder', 'Avada Core' ];
		$deactivate_plugins = [ 'old-theme-addon/old-theme-addon.php' ];
		$stati              = [
			'wp_status' => true,
			'Avada'     => true,
		];
		$themes             = [
			'twentytwentyone' => 'Twenty Twenty-One',
		];
		$default_theme      = 'twentytwentyfour';
		$success_arr        = [
			'message'      =>
				'Avada theme is activated. The dependent plugins ' .
				implode( ', ', $plugin_names ) .
				' are also activated. Old Theme Addon plugin is deactivated.',
			'stati'        => $stati,
			'themes'       => $themes,
			'defaultTheme' => $default_theme,
		];

		$theme_obj = Mockery::mock( 'WP_Theme' );

		$theme_obj->shouldReceive( 'get' )->with( 'Name' )->andReturn( $theme );

		WP_Mock::userFunction( 'wp_get_theme' )->with()->andReturn( $theme_obj );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$method  = 'process_theme';

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_theme_switch_error' )->with()->once()->andReturn( null );
		$subject->shouldReceive( 'get_plugin_activation_error' )->with()->once()->andReturn( null );
		$subject->shouldReceive( 'get_default_theme' )->with()->once()->andReturn( $default_theme );
		$subject->shouldReceive( 'activate_plugins' )
			->with( [ 'fusion-builder/fusion-builder.php', 'fusion-core/fusion-core.php' ], false )
			->once()->andReturn( true );
		$subject->shouldReceive( 'plugin_names_from_trees' )->with()->andReturn( $plugin_names );
		$subject->shouldReceive( 'activate_theme' )->with( $theme )->once()->andReturn( null );
		WP_Mock::userFunction( 'is_wp_error' )->with( true )->andReturn( false );
		$subject->shouldReceive( 'deactivate_plugins' )->with( $deactivate_plugins )->once()->andReturn( $deactivate_plugins );
		$subject->shouldReceive( 'get_plugins_deactivated_message' )
			->with( $deactivate_plugins )->once()->andReturn( 'Old Theme Addon plugin is deactivated.' );
		$subject->shouldReceive( 'get_activation_stati' )->with()->once()->andReturn( $stati );
		$subject->shouldReceive( 'get_themes' )->with()->once()->andReturn( $themes );
		$this->set_protected_property( $subject, 'entity', 'theme' );
		$this->set_protected_property( $subject, 'plugin_trees', $plugin_tree );

		WP_Mock::userFunction( 'wp_send_json_success' )->with( $success_arr )->once();

		$subject->$method( $theme, $deactivate_plugins );
	}

	/**
	 * Preview only the Companion edition that theme activation will select.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_blocksy_activation_plan(): void {
		$pro     = 'blocksy-companion-pro/blocksy-companion.php';
		$free    = 'blocksy-companion/blocksy-companion.php';
		$plugins = [
			$pro  => [ 'Name' => 'Companion Pro' ],
			$free => [ 'Name' => 'Companion' ],
		];
		$main    = Mockery::mock( Main::class )->makePartial();
		$active  = false;
		$main->shouldReceive( 'is_plugin_active' )->with( $pro )->andReturnUsing(
			static function () use ( &$active ) {
				return $active;
			}
		);
		$main->shouldReceive( 'is_plugin_active' )->with( $free )->andReturn( false );
		WP_Mock::userFunction( 'hcaptcha' )->andReturn( $main );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$this->set_protected_property( $subject, 'entity', 'theme' );
		$this->set_protected_property( $subject, 'plugins', $plugins );

		$subject->shouldReceive( 'get_plugin_data' )->andReturn( [] );
		$plan = $subject->build_activation_plan( 'blocksy_status', 'blocksy' );

		self::assertSame( [ $pro ], array_column( $plan['items'], 'plugin' ) );

		$active = true;

		self::assertSame( [], $subject->build_activation_plan( 'blocksy_status', 'blocksy' )['items'] );
	}

	/**
	 * Child themes inherit Companion activation from the Blocksy template.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_activate_theme_dependencies_for_child(): void {
		$theme = Mockery::mock( 'WP_Theme' );
		$theme->shouldReceive( 'get_stylesheet' )->andReturn( 'blocksy-child' );
		$theme->shouldReceive( 'get_template' )->andReturn( 'blocksy' );
		$theme->shouldReceive( 'get' )->with( 'Name' )->andReturn( 'Blocksy Child' );
		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$this->set_protected_property( $subject, 'themes', [ 'blocksy-child' => $theme ] );
		WP_Mock::userFunction( 'validate_theme_requirements' )->with( 'blocksy-child' )->andReturn( true );
		$subject->shouldReceive( 'get_plugin_activation_error' )->andReturnNull();
		$subject->shouldReceive( 'activate_plugins' )->once()->with(
			[ 'blocksy-companion-pro/blocksy-companion.php', 'blocksy-companion/blocksy-companion.php' ],
			false
		)->andReturn( true );
		WP_Mock::userFunction( 'is_wp_error' )->andReturn( false );

		self::assertNull( $subject->activate_theme_dependencies( 'blocksy-child' ) );
	}

	/**
	 * An incompatible theme cannot leave newly activated companion plugins.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_process_theme_incompatible(): void {
		$error   = Mockery::mock( 'overload:WP_Error' );
		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$this->set_protected_property( $subject, 'themes', [ 'blocksy' => Mockery::mock( 'WP_Theme' ) ] );
		$subject->shouldReceive( 'activate_plugins' )->never();
		WP_Mock::userFunction( 'validate_theme_requirements' )->with( 'blocksy' )->andReturn( $error );
		WP_Mock::userFunction( 'is_wp_error' )->with( $error )->andReturn( true );

		self::assertSame( $error, $subject->activate_theme_dependencies( 'blocksy' ) );
	}

	/**
	 * Test process_theme() when a dependency cannot be activated.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_process_theme_when_dependency_activation_fails(): void {
		$theme         = 'Avada';
		$error_message = 'Dependency activation failed.';
		$stati         = [ 'Avada' => false ];
		$themes        = [ 'twentytwentyone' => 'Twenty Twenty-One' ];
		$default_theme = 'twentytwentyfour';
		$error_arr     = [
			'message'      => "Error activating dependencies for $theme theme: $error_message",
			'stati'        => $stati,
			'themes'       => $themes,
			'defaultTheme' => $default_theme,
		];

		$wp_error = Mockery::mock();
		$wp_error->shouldReceive( 'has_errors' )->with()->once()->andReturn( true );
		$wp_error->shouldReceive( 'get_error_message' )->with()->once()->andReturn( $error_message );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_theme_switch_error' )->with()->once()->andReturn( null );
		$subject->shouldReceive( 'get_plugin_activation_error' )->with()->once()->andReturn( null );
		$subject->shouldReceive( 'activate_plugins' )
			->with( [ 'fusion-builder/fusion-builder.php', 'fusion-core/fusion-core.php' ], false )
			->once()
			->andReturn( $wp_error );
		$subject->shouldReceive( 'activate_theme' )->never();
		$subject->shouldReceive( 'get_activation_stati' )->with()->once()->andReturn( $stati );
		$subject->shouldReceive( 'get_themes' )->with()->once()->andReturn( $themes );
		$subject->shouldReceive( 'get_default_theme' )->with()->once()->andReturn( $default_theme );
		$this->set_protected_property( $subject, 'entity', 'theme' );

		WP_Mock::userFunction( 'is_wp_error' )->with( $wp_error )->once()->andReturn( true );
		WP_Mock::passthruFunction( '__' );
		WP_Mock::passthruFunction( 'esc_html' );
		WP_Mock::userFunction( 'wp_send_json_error' )->with( $error_arr )->once();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->process_theme( $theme );
	}

	/**
	 * Test process_theme() without the theme switching capability.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_process_theme_without_switch_themes_capability(): void {
		$theme         = 'Avada';
		$message       = 'You are not allowed to switch themes on this site.';
		$stati         = [ 'Avada' => false ];
		$themes        = [ 'twentytwentyone' => 'Twenty Twenty-One' ];
		$default_theme = 'twentytwentyfour';
		$error_arr     = [
			'message'      => $message,
			'stati'        => $stati,
			'themes'       => $themes,
			'defaultTheme' => $default_theme,
		];

		$permission_error = Mockery::mock( 'overload:WP_Error' );
		$permission_error->shouldReceive( 'get_error_message' )->with()->once()->andReturn( $message );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_theme_switch_error' )->with()->once()->andReturn( $permission_error );
		$subject->shouldReceive( 'activate_theme_dependencies' )->never();
		$subject->shouldReceive( 'activate_theme' )->never();
		$subject->shouldReceive( 'get_activation_stati' )->with()->once()->andReturn( $stati );
		$subject->shouldReceive( 'get_themes' )->with()->once()->andReturn( $themes );
		$subject->shouldReceive( 'get_default_theme' )->with()->once()->andReturn( $default_theme );
		$this->set_protected_property( $subject, 'entity', 'theme' );

		WP_Mock::passthruFunction( 'esc_html' );
		WP_Mock::userFunction( 'wp_send_json_error' )->with( $error_arr )->once();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->process_theme( $theme );
	}

	/**
	 * Test activate_theme_dependencies() without the plugin activation capability.
	 */
	public function test_activate_theme_dependencies_without_capability(): void {
		$permission_error = Mockery::mock( 'overload:WP_Error' );
		$subject          = Mockery::mock( Integrations::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_plugin_activation_error' )->with()->once()->andReturn( $permission_error );
		$subject->shouldReceive( 'activate_plugins' )->never();

		self::assertSame( $permission_error, $subject->activate_theme_dependencies( 'Avada' ) );
	}

	/**
	 * Test process_theme() with an empty theme.
	 *
	 * There is a unique issue with _n() and lower phpunit versions.
	 *
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_process_theme_with_empty_theme(): void {
		$theme         = '';
		$plugin_tree   = [];
		$stati         = [
			'wp_status' => true,
			'Avada'     => true,
		];
		$default_theme = 'twentytwentyfour';
		$themes        = [
			$default_theme => 'Twenty Twenty-Four',
		];
		$success_arr   = [
			'message'      =>
				"$default_theme theme is activated.",
			'stati'        => $stati,
			'themes'       => $themes,
			'defaultTheme' => $default_theme,
		];

		$theme_obj = Mockery::mock( 'WP_Theme' );

		$theme_obj->shouldReceive( 'get' )->with( 'Name' )->andReturn( $default_theme );

		WP_Mock::userFunction( 'wp_get_theme' )->with()->andReturn( $theme_obj );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$method  = 'process_theme';

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_theme_switch_error' )->with()->once()->andReturn( null );
		$subject->shouldReceive( 'get_default_theme' )->with()->twice()->andReturn( $default_theme );
		$subject->shouldReceive( 'activate_theme' )->with( $default_theme )->once()->andReturn( null );
		$subject->shouldReceive( 'get_activation_stati' )->with()->once()->andReturn( $stati );
		$subject->shouldReceive( 'get_themes' )->with()->once()->andReturn( $themes );
		$this->set_protected_property( $subject, 'entity', 'theme' );
		$this->set_protected_property( $subject, 'plugin_trees', $plugin_tree );

		WP_Mock::userFunction( 'wp_send_json_success' )->with( $success_arr )->once();

		$subject->$method( $theme );
	}

	/**
	 * Test process_theme() with an empty theme and no default theme.
	 *
	 * There is a unique issue with _n() and lower phpunit versions.
	 *
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_process_theme_with_empty_theme_and_no_default_theme(): void {
		$theme         = '';
		$stati         = [
			'wp_status' => true,
			'Avada'     => true,
		];
		$themes        = [
			'twentytwentyone' => 'Twenty Twenty-One',
		];
		$default_theme = '';
		$error_arr     = [
			'message'      =>
				'No default theme found.',
			'stati'        => $stati,
			'themes'       => $themes,
			'defaultTheme' => $default_theme,
		];

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$method  = 'process_theme';

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_theme_switch_error' )->with()->once()->andReturn( null );
		$subject->shouldReceive( 'get_default_theme' )->with()->twice()->andReturn( '' );
		$subject->shouldReceive( 'get_activation_stati' )->with()->once()->andReturn( $stati );
		$subject->shouldReceive( 'get_themes' )->with()->once()->andReturn( $themes );
		$this->set_protected_property( $subject, 'entity', 'theme' );

		WP_Mock::userFunction( 'wp_send_json_error' )->with( $error_arr )->once();

		$subject->$method( $theme );
	}

	/**
	 * Test process_theme() when cannot be activated.
	 *
	 * There is a unique issue with _n() and lower phpunit versions.
	 *
	 * @noinspection        PhpConditionAlreadyCheckedInspection
	 * @throws ReflectionException ReflectionException.
	 *
	 * @runTestsInSeparateProcesses
	 * @preserveGlobalState disabled
	 */
	public function test_process_theme_when_cannot_be_activated(): void {
		$theme         = 'Avada';
		$plugin_tree   = [ 'some plugin tree' ];
		$stati         = [
			'wp_status' => true,
			'Avada'     => true,
		];
		$themes        = [
			'twentytwentyone' => 'Twenty Twenty-One',
		];
		$plugin_names  = [ 'Avada Builder', 'Avada Core' ];
		$default_theme = 'twentytwentyfour';
		$error_code    = 'some error code';
		$error_message = 'some error message';
		$error_arr     = [
			'message'      => "Error activating $theme theme: $error_message",
			'stati'        => $stati,
			'themes'       => $themes,
			'defaultTheme' => $default_theme,
		];

		$wp_error = Mockery::mock( 'overload:WP_Error' );

		$wp_error->shouldReceive( 'get_error_code' )->andReturn( $error_code );
		$wp_error->shouldReceive( 'get_error_message' )->andReturn( $error_message );
		$wp_error->shouldReceive( 'add' )->with( $error_code, $error_message );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$method  = 'process_theme';

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_theme_switch_error' )->with()->once()->andReturn( null );
		$subject->shouldReceive( 'get_plugin_activation_error' )->with()->once()->andReturn( null );
		$subject->shouldReceive( 'get_default_theme' )->with()->once()->andReturn( $default_theme );
		$subject->shouldReceive( 'activate_plugins' )
			->with( [ 'fusion-builder/fusion-builder.php', 'fusion-core/fusion-core.php' ], false )->once()
			->andReturn( true );
		$subject->shouldReceive( 'plugin_names_from_tree' )
			->with( $plugin_tree )->andReturn( $plugin_names );
		$subject->shouldReceive( 'activate_theme' )->with( $theme )->once()->andReturn( $wp_error );
		$subject->shouldReceive( 'get_activation_stati' )->with()->once()->andReturn( $stati );
		$subject->shouldReceive( 'get_themes' )->with()->once()->andReturn( $themes );
		$this->set_protected_property( $subject, 'entity', 'theme' );
		$this->set_protected_property( $subject, 'plugin_trees', $plugin_tree );

		WP_Mock::userFunction( 'is_wp_error' )->andReturnUsing(
			static function ( $thing ) {
				return is_a( $thing, 'WP_Error', true );
			}
		);
		WP_Mock::userFunction( 'wp_send_json_error' )->with( $error_arr )->once();

		$subject->$method( $theme );
	}

	/**
	 * Test process_theme() with installation activation when cannot be activated.
	 *
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_process_theme_when_install_activation_fails(): void {
		$theme         = 'Avada';
		$plugin_tree   = [ 'some plugin tree' ];
		$stati         = [
			'wp_status' => true,
			'Avada'     => true,
		];
		$themes        = [
			'twentytwentyone' => 'Twenty Twenty-One',
		];
		$default_theme = 'twentytwentyfour';
		$error_message = 'some error message';
		$error_arr     = [
			'message'      => "Error installing and activating $theme theme: $error_message",
			'stati'        => $stati,
			'themes'       => $themes,
			'defaultTheme' => $default_theme,
		];
		$wp_error      = Mockery::mock();

		$wp_error->shouldReceive( 'get_error_message' )->andReturn( $error_message );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$method  = 'process_theme';

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_theme_switch_error' )->with()->once()->andReturn( null );
		$subject->shouldReceive( 'get_plugin_activation_error' )->with()->once()->andReturn( null );
		$subject->shouldReceive( 'get_default_theme' )->with()->once()->andReturn( $default_theme );
		$subject->shouldReceive( 'activate_plugins' )
			->with( [ 'fusion-builder/fusion-builder.php', 'fusion-core/fusion-core.php' ], false )->once()
			->andReturn( true );
		$subject->shouldReceive( 'activate_theme' )->with( $theme )->once()->andReturn( $wp_error );
		$subject->shouldReceive( 'get_activation_stati' )->with()->once()->andReturn( $stati );
		$subject->shouldReceive( 'get_themes' )->with()->once()->andReturn( $themes );
		$this->set_protected_property( $subject, 'entity', 'theme' );
		$this->set_protected_property( $subject, 'install', true );
		$this->set_protected_property( $subject, 'plugin_trees', $plugin_tree );

		WP_Mock::userFunction( 'is_wp_error' )->andReturnUsing(
			static function ( $thing ) use ( $wp_error ) {
				return $thing === $wp_error;
			}
		);
		WP_Mock::userFunction( 'wp_send_json_error' )->with( $error_arr )->once();

		$subject->$method( $theme );
	}

	/**
	 * Falling back to the free edition must still require ACF Pro.
	 */
	public function test_acf_extended_dependencies(): void {
		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$manager = $subject->get_dependency_manager();

		foreach ( [ 'acf-extended-pro', 'acf-extended' ] as $edition ) {
			self::assertSame( [ 'advanced-custom-fields-pro/acf.php' ], $manager->get_additional_dependencies( $edition . '/acf-extended.php' ) );
		}
	}

	/**
	 * Test activate_plugins().
	 *
	 * @runTestsInSeparateProcesses
	 * @preserveGlobalState disabled
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_activate_plugins(): void {
		$plugins       = [
			'acf-extended-pro/acf-extended.php',
			'acf-extended/acf-extended.php',
		];
		$plugin_trees  = [
			$plugins[0] => [],
			$plugins[1] => [],
		];
		$error_code    = 'some error code';
		$error_message = 'some error message';

		$wp_error = Mockery::mock( 'overload:WP_Error' );

		$wp_error->shouldReceive( 'get_error_code' )->andReturn( $error_code );
		$wp_error->shouldReceive( 'get_error_message' )->andReturn( $error_message );
		$wp_error->shouldReceive( 'add' )->with( $error_code, $error_message );

		WP_Mock::userFunction( 'is_wp_error' )->andReturnUsing(
			static function ( $thing ) {
				return is_a( $thing, 'WP_Error', true );
			}
		);

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$method  = 'activate_plugins';

		$subject->shouldAllowMockingProtectedMethods();

		$this->set_protected_property( $subject, 'plugin_trees', $plugin_trees );

		$subject->shouldReceive( 'build_plugins_tree' )
			->with( $plugins[0] )->once()->andReturn( $plugin_trees[ $plugins[0] ] );
		$subject->shouldReceive( 'build_plugins_tree' )
			->with( $plugins[1] )->once()->andReturn( $plugin_trees[ $plugins[1] ] );

		$subject->shouldReceive( 'activate_plugin_tree' )
			->with( $plugin_trees[ $plugins[0] ] )->once()->andReturn( $wp_error );
		$subject->shouldReceive( 'activate_plugin_tree' )
			->with( $plugin_trees[ $plugins[1] ] )->once()->andReturn( null );

		self::assertNull( $subject->$method( $plugins ) );
	}

	/**
	 * Test activate_plugins() when no such plugins.
	 *
	 * @runTestsInSeparateProcesses
	 * @preserveGlobalState disabled
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_activate_plugins_when_no_such_plugins(): void {
		$plugins       = [
			'acf-extended-pro/acf-extended.php',
			'acf-extended/acf-extended.php',
		];
		$plugin_trees  = [
			$plugins[0] => [],
			$plugins[1] => [],
		];
		$error_code    = 'some error code';
		$error_message = 'some error message';

		$wp_error = Mockery::mock( 'overload:WP_Error' );

		$wp_error->shouldReceive( 'get_error_code' )->andReturn( $error_code );
		$wp_error->shouldReceive( 'get_error_message' )->andReturn( $error_message );
		$wp_error->shouldReceive( 'add' )->with( $error_code, $error_message );

		WP_Mock::userFunction( 'is_wp_error' )->andReturnUsing(
			static function ( $thing ) {
				return is_a( $thing, 'WP_Error', true );
			}
		);

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$method  = 'activate_plugins';

		$subject->shouldAllowMockingProtectedMethods();

		$this->set_protected_property( $subject, 'plugin_trees', $plugin_trees );

		$subject->shouldReceive( 'build_plugins_tree' )
			->with( $plugins[0] )->once()->andReturn( $plugin_trees[ $plugins[0] ] );
		$subject->shouldReceive( 'build_plugins_tree' )
			->with( $plugins[1] )->once()->andReturn( $plugin_trees[ $plugins[1] ] );

		$subject->shouldReceive( 'activate_plugin_tree' )
			->with( $plugin_trees[ $plugins[0] ] )->once()->andReturn( $wp_error );
		$subject->shouldReceive( 'activate_plugin_tree' )
			->with( $plugin_trees[ $plugins[1] ] )->once()->andReturn( $wp_error );

		$results = $subject->$method( $plugins );

		self::assertEquals( $error_code, $results->get_error_code() );
		self::assertEquals( $error_message, $results->get_error_message() );
	}

	/**
	 * Test activate_plugins() with plugins' tree.
	 *
	 * @param false|null $wish_result Result of activation Wishlist plugin.
	 * @param false|null $woo_result  Result of activation WooCommerce plugin.
	 * @param bool       $expected    Expected.
	 *
	 * @return void
	 * @dataProvider        dp_test_activate_plugins_with_plugins_tree
	 * @noinspection        PhpMissingParamTypeInspection
	 *
	 * @runTestsInSeparateProcesses
	 * @preserveGlobalState disabled
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_activate_plugins_with_plugins_tree( $wish_result, $woo_result, bool $expected ): void {
		$wish_slug     = 'woocommerce-wishlists/woocommerce-wishlists.php';
		$woo_slug      = 'woocommerce/woocommerce.php';
		$plugin_trees  = [
			$wish_slug => [
				'plugin'   => $wish_slug,
				'children' => [
					[
						'plugin'   => $woo_slug,
						'children' => [],
					],
				],
			],
		];
		$error_code    = 'some error code';
		$error_message = 'some error message';

		$wp_error = Mockery::mock( 'overload:WP_Error' );

		$wp_error->shouldReceive( 'get_error_code' )->andReturn( $error_code );
		$wp_error->shouldReceive( 'get_error_message' )->andReturn( $error_message );
		$wp_error->shouldReceive( 'add' )->with( $error_code, $error_message );

		WP_Mock::userFunction( 'is_wp_error' )->andReturnUsing(
			static function ( $thing ) {
				return is_a( $thing, 'WP_Error', true );
			}
		);

		$wish_result = false === $wish_result ? $wp_error : $wish_result;
		$woo_result  = false === $woo_result ? $wp_error : $woo_result;
		$subject     = Mockery::mock( Integrations::class )->makePartial();

		$this->set_protected_property( $subject, 'plugin_trees', $plugin_trees );

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'build_plugins_tree' )
			->with( $wish_slug )->once()->andReturn( $plugin_trees );
		$subject->shouldReceive( 'maybe_activate_plugin' )->with( $wish_slug )->andReturn( $wish_result );
		$subject->shouldReceive( 'maybe_activate_plugin' )->with( $woo_slug )->andReturn( $woo_result );

		$results = $subject->activate_plugins( [ $wish_slug ] );

		if ( $expected ) {
			self::assertNull( $results );
		} else {
			self::assertEquals( $error_code, $results->get_error_code() );
			self::assertEquals( $error_message, $results->get_error_message() );
		}
	}

	/**
	 * Data provider for test_activate_plugins_with_plugins_tree().
	 *
	 * @return array
	 */
	public function dp_test_activate_plugins_with_plugins_tree(): array {
		return [
			'Wishlist activated, WooCommerce not activated' => [ null, false, false ],
			'Wishlist not activated, WooCommerce activated' => [ false, null, false ],
			// phpcs:ignore WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned
			'Wishlist and WooCommerce activated'            => [ null, null, true ],
		];
	}

	/**
	 * Test activate_plugin() when the plugin is already active.
	 */
	public function test_activate_plugin_when_already_active(): void {
		$plugin = 'example-plugin/example-plugin.php';
		$main   = Mockery::mock( Main::class )->makePartial();
		$main->shouldReceive( 'is_plugin_active' )->with( $plugin )->once()->andReturn( true );

		WP_Mock::userFunction( 'hcaptcha' )->with()->andReturn( $main );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		self::assertTrue( $subject->activate_plugin( $plugin ) );
	}

	/**
	 * Test activate_plugin() for network-wide activation without network plugin authorization.
	 *
	 * @runTestsInSeparateProcesses
	 * @preserveGlobalState disabled
	 */
	public function test_activate_plugin_network_wide_without_capability(): void {
		$plugin = 'example-plugin/example-plugin.php';
		$main   = Mockery::mock( Main::class )->makePartial();

		$main->shouldReceive( 'is_plugin_active' )->with( $plugin )->once()->andReturn( false );

		$wp_error = Mockery::mock( 'overload:WP_Error' );
		$wp_error->shouldReceive( '__construct' )
			->once()
			->with( 'not_allowed', 'You are not allowed to manage plugins for this network.' );

		$subject = Mockery::mock( Integrations::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_network_wide' )->with()->once()->andReturn( true );

		WP_Mock::userFunction( 'hcaptcha' )->with()->once()->andReturn( $main );
		WP_Mock::userFunction( 'current_user_can' )->with( 'activate_plugins' )->once()->andReturn( true );
		WP_Mock::userFunction( 'current_user_can' )->with( 'manage_network_plugins' )->once()->andReturn( false );
		WP_Mock::userFunction( 'is_multisite' )->with()->once()->andReturn( true );
		WP_Mock::passthruFunction( '__' );
		WP_Mock::userFunction( 'activate_plugin' )->never();

		self::assertInstanceOf( 'WP_Error', $subject->activate_plugin( $plugin ) );
	}

	/**
	 * Test maybe_activate_plugin().
	 *
	 * @return void
	 */
	public function test_maybe_activate_plugin(): void {
		$plugin = 'some-plugin/some-plugin.php';

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$this->set_protected_property( $subject, 'install', true );

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'install_plugin' )->with( $plugin )->andReturn( null );
		$subject->shouldReceive( 'activate_plugin' )->with( $plugin )->once()->andReturn( null );

		WP_Mock::userFunction( 'current_user_can' )->with( 'activate_plugins' )->once()->andReturn( true );
		WP_Mock::userFunction( 'is_multisite' )->with()->once()->andReturn( false );

		self::assertNull( $subject->maybe_activate_plugin( $plugin ) );
	}

	/**
	 * Test maybe_activate_plugin() when cannot be installed.
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_maybe_activate_plugin_when_cannot_be_installed(): void {
		$plugin = 'some-plugin/some-plugin.php';
		$result = Mockery::mock( 'overload:WP_Error' );

		WP_Mock::userFunction( 'is_wp_error' )->with( $result )->once()->andReturn( true );

		$subject = Mockery::mock( Integrations::class )->makePartial();

		$this->set_protected_property( $subject, 'install', true );

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_plugin_activation_error' )->with()->once()->andReturn( null );
		$subject->shouldReceive( 'install_plugin' )->with( $plugin )->once()->andReturn( $result );
		$subject->shouldReceive( 'activate_plugin' )->never();

		self::assertSame( $result, $subject->maybe_activate_plugin( $plugin ) );
	}

	/**
	 * Test maybe_activate_plugin() without the plugin activation capability.
	 *
	 * @runTestsInSeparateProcesses
	 * @preserveGlobalState disabled
	 */
	public function test_maybe_activate_plugin_without_capability(): void {
		$plugin = 'some-plugin/some-plugin.php';

		$wp_error = Mockery::mock( 'overload:WP_Error' );
		$wp_error->shouldReceive( '__construct' )
			->once()
			->with(
				'not_allowed',
				'You are not allowed to activate or deactivate plugins on this site.'
			);

		$subject = Mockery::mock( Integrations::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'install_plugin' )->never();
		$subject->shouldReceive( 'activate_plugin' )->never();

		WP_Mock::userFunction( 'current_user_can' )->with( 'activate_plugins' )->once()->andReturn( false );
		WP_Mock::passthruFunction( '__' );

		self::assertInstanceOf( 'WP_Error', $subject->maybe_activate_plugin( $plugin ) );
	}

	/**
	 * Test install_plugin().
	 *
	 * @return void
	 */
	public function test_install_plugin(): void {
		$wp_plugin_dir = '/path/to/plugins';
		$plugin_dir    = 'example-plugin';
		$plugin_file   = 'example-plugin.php';
		$plugin        = $plugin_dir . '/' . $plugin_file;

		FunctionMocker::replace(
			'constant',
			static function ( $name ) use ( $wp_plugin_dir ) {
				return 'WP_PLUGIN_DIR' === $name ? $wp_plugin_dir : '';
			}
		);
		FunctionMocker::replace(
			'file_exists',
			static function ( $filename ) use ( $wp_plugin_dir, $plugin ) {
				return $filename !== $wp_plugin_dir . '/' . $plugin;
			}
		);

		WP_Mock::userFunction( 'current_user_can' )
			->with( 'install_plugins' )
			->andReturn( true );

		$download_link = 'https://example.com/download';
		$api           = (object) [ 'download_link' => $download_link ];

		WP_Mock::userFunction( 'plugins_api' )
			->with(
				'plugin_information',
				[
					'slug'   => $plugin_dir,
					'fields' => [ 'sections' => false ],
				]
			)
			->andReturn( $api );

		WP_Mock::userFunction( 'is_wp_error' )->with( $api )->andReturn( false );

		Mockery::mock( 'overload:WP_Ajax_Upgrader_Skin' );
		Mockery::mock( 'overload:Plugin_Upgrader' );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'install_entity' )->once()->andReturn( null );

		$this->assertNull( $subject->install_plugin( $plugin ) );
	}

	/**
	 * Test install_plugin() when the plugin is already installed.
	 *
	 * @return void
	 */
	public function test_install_plugin_when_already_installed(): void {
		$wp_plugin_dir = '/path/to/plugins';
		$plugin        = 'example-plugin/example-plugin.php';

		FunctionMocker::replace(
			'constant',
			static function ( $name ) use ( $wp_plugin_dir ) {
				return 'WP_PLUGIN_DIR' === $name ? $wp_plugin_dir : '';
			}
		);
		FunctionMocker::replace(
			'file_exists',
			static function ( $filename ) use ( $wp_plugin_dir, $plugin ) {
				return $wp_plugin_dir . '/' . $plugin === $filename;
			}
		);

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$this->assertNull( $subject->install_plugin( $plugin ) );
	}

	/**
	 * Test install_plugin() when the plugin dir is empty.
	 *
	 * @return void
	 */
	public function test_install_plugin_with_empty_plugin_dir(): void {
		$wp_plugin_dir = '/path/to/plugins';
		$plugin_dir    = '';
		$plugin_file   = 'example-plugin.php';
		$plugin        = $plugin_dir . '/' . $plugin_file;

		FunctionMocker::replace(
			'constant',
			static function ( $name ) use ( $wp_plugin_dir ) {
				return 'WP_PLUGIN_DIR' === $name ? $wp_plugin_dir : '';
			}
		);
		FunctionMocker::replace(
			'file_exists',
			static function ( $filename ) use ( $wp_plugin_dir, $plugin ) {
				return $filename !== $wp_plugin_dir . '/' . $plugin;
			}
		);

		$wp_error = Mockery::mock( 'overload:WP_Error' );
		$wp_error->shouldReceive( '__construct' )
			->once()
			->with( 'no_plugin_specified', 'No plugin specified.' );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$this->assertInstanceOf( 'WP_Error', $subject->install_plugin( $plugin ) );
	}

	/**
	 * Test install_plugin() when not allowed.
	 *
	 * @return void
	 */
	public function test_install_plugin_when_not_allowed(): void {
		$wp_plugin_dir = '/path/to/plugins';
		$plugin_dir    = 'example-plugin';
		$plugin_file   = 'example-plugin.php';
		$plugin        = $plugin_dir . '/' . $plugin_file;

		FunctionMocker::replace(
			'constant',
			static function ( $name ) use ( $wp_plugin_dir ) {
				return 'WP_PLUGIN_DIR' === $name ? $wp_plugin_dir : '';
			}
		);
		FunctionMocker::replace(
			'file_exists',
			static function ( $filename ) use ( $wp_plugin_dir, $plugin ) {
				return $filename !== $wp_plugin_dir . '/' . $plugin;
			}
		);

		$wp_error = Mockery::mock( 'overload:WP_Error' );
		$wp_error->shouldReceive( '__construct' )
			->once()
			->with( 'not_allowed', 'Sorry, you are not allowed to install plugins on this site.' );

		WP_Mock::userFunction( 'current_user_can' )
			->with( 'install_plugins' )
			->andReturn( false );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$this->assertInstanceOf( 'WP_Error', $subject->install_plugin( $plugin ) );
	}

	/**
	 * Test install_plugin() when the API returns an error.
	 *
	 * @return void
	 */
	public function test_install_plugin_when_api_error(): void {
		$wp_plugin_dir = '/path/to/plugins';
		$plugin_dir    = 'example-plugin';
		$plugin_file   = 'example-plugin.php';
		$plugin        = $plugin_dir . '/' . $plugin_file;

		FunctionMocker::replace(
			'constant',
			static function ( $name ) use ( $wp_plugin_dir ) {
				return 'WP_PLUGIN_DIR' === $name ? $wp_plugin_dir : '';
			}
		);
		FunctionMocker::replace(
			'file_exists',
			static function ( $filename ) use ( $wp_plugin_dir, $plugin ) {
				return $filename !== $wp_plugin_dir . '/' . $plugin;
			}
		);

		$wp_error = Mockery::mock( 'overload:WP_Error' );

		WP_Mock::userFunction( 'current_user_can' )
			->with( 'install_plugins' )
			->andReturn( true );

		WP_Mock::userFunction( 'plugins_api' )
			->with(
				'plugin_information',
				[
					'slug'   => $plugin_dir,
					'fields' => [ 'sections' => false ],
				]
			)
			->andReturn( $wp_error );

		WP_Mock::userFunction( 'is_wp_error' )->with( $wp_error )->andReturn( true );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$this->assertInstanceOf( 'WP_Error', $subject->install_plugin( $plugin ) );
	}

	/**
	 * Test build_plugins_tree().
	 *
	 * @return void
	 */
	public function test_build_plugins_tree(): void {
		$wish_req_slug = 'some-requiring-wishlist/some-requiring-wishlist.php';
		$wish          = 'woocommerce-wishlists';
		$wish_slug     = "$wish/$wish.php";
		$woo_slug      = 'woocommerce/woocommerce.php';
		$plugin_trees  = [
			'plugin'   => $wish_req_slug,
			'children' => [
				[
					'plugin'   => $wish_slug,
					'children' => [
						[
							'plugin'   => $woo_slug,
							'children' => [],
						],
					],
				],
			],
		];

		$subject = Mockery::mock( Integrations::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$this->set_protected_property(
			$subject,
			'plugins',
			[
				$wish_req_slug => [],
				$wish_slug     => [],
				$woo_slug      => [],
			]
		);
		$subject->shouldReceive( 'get_plugin_data' )->andReturnUsing(
			static function ( $plugin ) use ( $wish, $wish_req_slug ) {
				if ( $plugin === $wish_req_slug ) {
					return [ 'RequiresPlugins' => $wish ];
				}

				return [];
			}
		);

		$subject->shouldAllowMockingProtectedMethods();
		self::assertSame( $plugin_trees, $subject->build_plugins_tree( $wish_req_slug ) );

		// Test caching of $this->plugin_trees.
		self::assertSame( $plugin_trees, $subject->build_plugins_tree( $wish_req_slug ) );
	}

	/**
	 * Test build_plugins_tree() with an explicit dependency.
	 *
	 * @return void
	 */
	public function test_build_plugins_tree_with_explicit_dependency(): void {
		$metform_slug   = 'metform/metform.php';
		$elementor_slug = 'elementor/elementor.php';
		$plugin_tree    = [
			'plugin'   => $metform_slug,
			'children' => [
				[
					'plugin'   => $elementor_slug,
					'children' => [],
				],
			],
		];

		$subject = Mockery::mock( Integrations::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_plugin_data' )->twice()->andReturn( [] );

		self::assertSame( $plugin_tree, $subject->build_plugins_tree( $metform_slug ) );
	}

	/**
	 * Test plugin_names_from_trees() flatten and deduplication.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_plugin_names_from_trees_basic(): void {
		$plugin_a = 'plugin-a/plugin-a.php';
		$plugin_b = 'woocommerce/woocommerce.php';
		$plugin_c = 'plugin-c/plugin-c.php';

		$node_a = [
			'plugin'   => $plugin_a,
			'children' => [
				[
					'plugin'   => $plugin_b,
					'children' => [],
					'result'   => null,
				],
			],
			'result'   => null,
		];

		$node_c = [
			'plugin'   => $plugin_c,
			'children' => [
				[
					'plugin'   => $plugin_b,
					'children' => [],
					'result'   => null,
				],
			],
			'result'   => null,
		];

		$main          = Mockery::mock( Main::class )->makePartial();
		$main->modules = [
			'WooCommerce' => [
				[ 'woocommerce_status', 'register' ],
				$plugin_b,
				'wc_register_class',
			],
		];
		WP_Mock::userFunction( 'hcaptcha' )->andReturn( $main );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->init_form_fields();

		// Provide names for A and C via plugin headers.
		$subject->shouldReceive( 'get_plugin_data' )->andReturnUsing(
			static function ( $plugin ) use ( $plugin_a, $plugin_c ) {
				if ( $plugin === $plugin_a ) {
					return [ 'Name' => 'Plugin A' ];
				}

				if ( $plugin === $plugin_c ) {
					return [ 'Name' => 'Plugin C' ];
				}

				return [];
			}
		);

		$this->set_protected_property( $subject, 'plugin_trees', [ $node_a, $node_c ] );

		$expected = [ 'Plugin A', 'WooCommerce', 'Plugin C' ];
		$method   = 'plugin_names_from_trees';

		self::assertSame( $expected, $subject->$method() );
	}

	/**
	 * Test plugin_names_from_trees() when one root has a result (error), so its own name is omitted.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_plugin_names_from_trees_with_result_on_root(): void {
		$plugin_a = 'plugin-a/plugin-a.php';
		$plugin_b = 'woocommerce/woocommerce.php';
		$plugin_c = 'plugin-c/plugin-c.php';

		$wp_error = Mockery::mock( 'overload:WP_Error' );

		$node_a = [
			'plugin'   => $plugin_a,
			'children' => [
				[
					'plugin'   => $plugin_b,
					'children' => [],
					'result'   => null,
				],
			],
			'result'   => $wp_error, // Root result means omit its own name.
		];

		$node_c = [
			'plugin'   => $plugin_c,
			'children' => [],
			'result'   => null,
		];

		$main          = Mockery::mock( Main::class )->makePartial();
		$main->modules = [
			'WooCommerce' => [
				[ 'woocommerce_status', 'register' ],
				$plugin_b,
				'wc_register_class',
			],
		];
		WP_Mock::userFunction( 'hcaptcha' )->andReturn( $main );
		WP_Mock::userFunction( 'is_wp_error' )->with( $wp_error )->andReturn( true );
		WP_Mock::userFunction( 'is_wp_error' )->with( null )->andReturn( false );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->init_form_fields();

		$subject->shouldReceive( 'get_plugin_data' )->andReturnUsing(
			static function ( $plugin ) use ( $plugin_a, $plugin_c ) {
				if ( $plugin === $plugin_a ) {
					return [ 'Name' => 'Plugin A' ];
				}

				if ( $plugin === $plugin_c ) {
					return [ 'Name' => 'Plugin C' ];
				}

				return [];
			}
		);

		$this->set_protected_property( $subject, 'plugin_trees', [ $node_a, $node_c ] );

		$expected = [ 'WooCommerce', 'Plugin C' ];
		$method   = 'plugin_names_from_trees';

		self::assertSame( $expected, $subject->$method() );
	}

	/**
	 * Test plugin_names_from_tree().
	 *
	 * @return void
	 * @noinspection        PhpVariableIsUsedOnlyInClosureInspection
	 *
	 * @runTestsInSeparateProcesses
	 * @preserveGlobalState disabled
	 */
	public function test_plugin_names_from_tree(): void {
		$plugin_dir    = '/path/to/plugins';
		$wish_req_slug = 'some-requiring-wishlist/some-requiring-wishlist.php';
		$wish_req_name = 'Some Plugin Requiring Wishlist';
		$wish          = 'woocommerce-wishlists';
		$wish_slug     = "$wish/$wish.php";
		$woo_slug      = 'woocommerce/woocommerce.php';
		$plugin_trees  = [
			'plugin'   => $wish_req_slug,
			'children' => [
				[
					'plugin'   => $wish_slug,
					'children' => [
						[
							'plugin'   => $woo_slug,
							'children' => [],
							'result'   => null,
						],
					],
					'result'   => null,
				],
			],
			'result'   => null,
		];
		$expected      = [ 'Some Plugin Requiring Wishlist', 'WooCommerce Wishlists', 'WooCommerce' ];
		$main          = Mockery::mock( Main::class )->makePartial();

		$main->modules = [
			'WooCommerce Register'  => [
				[ 'woocommerce_status', 'register' ],
				'woocommerce/woocommerce.php',
				'wc_register_class',
			],
			'WooCommerce Wishlists' => [
				[ 'woocommerce_wishlists_status', 'create_list' ],
				'woocommerce-wishlists/woocommerce-wishlists.php',
				'create_class',
			],
		];

		$subject = Mockery::mock( Integrations::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_plugin_data' )->andReturnUsing(
			static function ( $plugin ) use ( $wish_req_name, $wish_req_slug ) {
				if ( $plugin === $wish_req_slug ) {
					return [ 'Name' => $wish_req_name ];
				}

				return [];
			}
		);

		FunctionMocker::replace(
			'constant',
			static function ( $name ) use ( $plugin_dir ) {
				return 'WP_PLUGIN_DIR' === $name ? $plugin_dir : '';
			}
		);

		WP_Mock::userFunction( 'hcaptcha' )->andReturn( $main );

		$subject->init_form_fields();

		// All plugins are successfully activated.
		self::assertSame( $expected, $subject->plugin_names_from_tree( $plugin_trees ) );

		// One plugin was not activated.
		$wp_error = Mockery::mock( 'overload:WP_Error' );

		WP_Mock::userFunction( 'is_wp_error' )->with( $wp_error )->andReturn( true );
		WP_Mock::userFunction( 'is_wp_error' )->with( null )->andReturn( false );

		$plugin_trees['result'] = $wp_error;

		unset( $expected[0] );

		$expected = array_values( $expected );

		self::assertSame( $expected, $subject->plugin_names_from_tree( $plugin_trees ) );

		unset( $plugin_trees['result'] );
		$plugin_trees['children'][0]['result'] = $wp_error;
		self::assertSame( [ 'WooCommerce' ], $subject->plugin_names_from_tree( $plugin_trees ) );
	}

	/**
	 * A site administrator cannot select a theme disabled for the multisite.
	 *
	 * @runTestsInSeparateProcesses
	 * @preserveGlobalState disabled
	 */
	public function test_disallowed_multisite_theme_is_rejected_before_dependencies(): void {
		$theme   = 'Divi';
		$current = Mockery::mock( 'WP_Theme' );
		$target  = Mockery::mock( 'WP_Theme' );
		$error   = Mockery::mock( 'overload:WP_Error' );
		$subject = Mockery::mock( Integrations::class )->makePartial();

		$current->shouldReceive( 'get_stylesheet' )->andReturn( 'twentytwentyfive' );
		$target->shouldReceive( 'is_allowed' )->andReturn( false );
		$error->shouldReceive( '__construct' )->with( 'not_allowed', 'This theme is not allowed on this site.' )->once();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_theme_switch_error' )->with()->andReturn( null );
		$subject->shouldReceive( 'get_dependency_manager' )->never();
		$this->set_protected_property( $subject, 'entity', 'theme' );

		WP_Mock::userFunction( 'is_multisite' )->andReturn( true );
		WP_Mock::userFunction( 'current_user_can' )->with( 'manage_network_themes' )->andReturn( false );
		WP_Mock::userFunction( 'wp_get_theme' )->andReturnUsing(
			static function ( $stylesheet = '' ) use ( $theme, $current, $target ) {
				return $theme === $stylesheet ? $target : $current;
			}
		);
		WP_Mock::passthruFunction( '__' );

		$subject->shouldAllowMockingProtectedMethods();

		self::assertInstanceOf( 'WP_Error', $subject->get_activation_error( true, $theme, '' ) );
	}

	/** A theme allowed on the site may be activated in multisite. */
	public function test_allowed_multisite_theme_passes_activation_check(): void {
		$theme   = 'Divi';
		$current = Mockery::mock( 'WP_Theme' );
		$target  = Mockery::mock( 'WP_Theme' );
		$manager = Mockery::mock( PluginDependencyManager::class );
		$subject = Mockery::mock( Integrations::class )->makePartial();

		$current->shouldReceive( 'get_stylesheet' )->andReturn( 'twentytwentyfive' );
		$target->shouldReceive( 'is_allowed' )->andReturn( true );
		$manager->shouldReceive( 'get_additional_dependencies' )->with( $theme )->andReturn( [] );
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_theme_switch_error' )->with()->andReturn( null );
		$subject->shouldReceive( 'get_dependency_manager' )->with()->andReturn( $manager );
		$this->set_protected_property( $subject, 'entity', 'theme' );

		WP_Mock::userFunction( 'is_multisite' )->andReturn( true );
		WP_Mock::userFunction( 'current_user_can' )->with( 'manage_network_themes' )->andReturn( false );
		WP_Mock::userFunction( 'wp_get_theme' )->andReturnUsing(
			static function ( $stylesheet = '' ) use ( $theme, $current, $target ) {
				return $theme === $stylesheet ? $target : $current;
			}
		);

		$subject->shouldAllowMockingProtectedMethods();

		self::assertNull( $subject->get_activation_error( true, $theme, '' ) );
	}

	/** Network theme managers may select a theme disabled for regular site administrators. */
	public function test_network_theme_manager_passes_activation_check(): void {
		$theme   = 'Divi';
		$manager = Mockery::mock( PluginDependencyManager::class );
		$subject = Mockery::mock( Integrations::class )->makePartial();

		$manager->shouldReceive( 'get_additional_dependencies' )->with( $theme )->andReturn( [] );
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_theme_switch_error' )->with()->andReturn( null );
		$subject->shouldReceive( 'get_dependency_manager' )->with()->andReturn( $manager );
		$this->set_protected_property( $subject, 'entity', 'theme' );

		WP_Mock::userFunction( 'is_multisite' )->andReturn( true );
		WP_Mock::userFunction( 'current_user_can' )->with( 'manage_network_themes' )->andReturn( true );
		WP_Mock::userFunction( 'wp_get_theme' )->never();

		$subject->shouldAllowMockingProtectedMethods();

		self::assertNull( $subject->get_activation_error( true, $theme, '' ) );
	}

	/**
	 * Test activate_theme().
	 */
	public function test_activate_theme(): void {
		$theme = 'Divi';

		$wp_theme = Mockery::mock( 'WP_Theme' );
		$subject  = Mockery::mock( Integrations::class )->makePartial();

		$wp_theme->shouldReceive( 'get_stylesheet' )->andReturn( 'twentytwentyfive' );
		$subject->shouldAllowMockingProtectedMethods();

		WP_Mock::userFunction( 'current_user_can' )->with( 'switch_themes' )->once()->andReturn( true );
		WP_Mock::userFunction( 'wp_get_theme' )->with()->once()->andReturn( $wp_theme );
		WP_Mock::userFunction( 'switch_theme' )->with( $theme )->once();

		self::assertNull( $subject->activate_theme( $theme ) );
	}

	/**
	 * Test activate_theme() when it is already activated.
	 */
	public function test_activate_theme_already_activated(): void {
		$theme = 'Divi';

		$wp_theme = Mockery::mock( 'WP_Theme' );
		$subject  = Mockery::mock( Integrations::class )->makePartial();

		$wp_theme->shouldReceive( 'get_stylesheet' )->andReturn( $theme );
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_theme_switch_error' )->with()->once()->andReturn( null );

		WP_Mock::userFunction( 'wp_get_theme' )->with()->once()->andReturn( $wp_theme );

		self::assertTrue( $subject->activate_theme( $theme ) );
	}

	/**
	 * Test activate_theme() without the theme switching capability.
	 *
	 * @runTestsInSeparateProcesses
	 * @preserveGlobalState disabled
	 */
	public function test_activate_theme_without_capability(): void {
		$theme = 'Divi';

		$wp_error = Mockery::mock( 'overload:WP_Error' );
		$wp_error->shouldReceive( '__construct' )
			->once()
			->with( 'not_allowed', 'You are not allowed to switch themes on this site.' );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'install_theme' )->never();

		WP_Mock::userFunction( 'current_user_can' )->with( 'switch_themes' )->once()->andReturn( false );
		WP_Mock::passthruFunction( '__' );
		WP_Mock::userFunction( 'wp_get_theme' )->never();
		WP_Mock::userFunction( 'switch_theme' )->never();

		self::assertInstanceOf( 'WP_Error', $subject->activate_theme( $theme ) );
	}

	/**
	 * Test activate_theme() when can be installed.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_activate_theme_when_can_be_installed(): void {
		$theme = 'Divi';

		$wp_theme = Mockery::mock( 'WP_Theme' );
		$subject  = Mockery::mock( Integrations::class )->makePartial();

		$wp_theme->shouldReceive( 'get_stylesheet' )->andReturn( 'twentytwentyfive' );
		$this->set_protected_property( $subject, 'install', true );
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_theme_switch_error' )->with()->once()->andReturn( null );
		$subject->shouldReceive( 'install_theme' )->with( $theme )->once()->andReturn( null );

		WP_Mock::userFunction( 'wp_get_theme' )->with()->once()->andReturn( $wp_theme );
		WP_Mock::userFunction( 'switch_theme' )->with( $theme )->once();

		self::assertNull( $subject->activate_theme( $theme ) );
	}

	/**
	 * Test activate_theme() when cannot be installed.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_activate_theme_when_cannot_be_installed(): void {
		$theme  = 'Divi';
		$result = Mockery::mock( 'overload:WP_Error' );

		$wp_theme = Mockery::mock( 'WP_Theme' );
		$subject  = Mockery::mock( Integrations::class )->makePartial();

		$wp_theme->shouldReceive( 'get_stylesheet' )->andReturn( 'twentytwentyfive' );
		$this->set_protected_property( $subject, 'install', true );
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_theme_switch_error' )->with()->once()->andReturn( null );
		$subject->shouldReceive( 'install_theme' )->with( $theme )->once()->andReturn( $result );

		WP_Mock::userFunction( 'wp_get_theme' )->with()->once()->andReturn( $wp_theme );
		WP_Mock::userFunction( 'is_wp_error' )->with( $result )->once()->andReturn( true );

		self::assertSame( $result, $subject->activate_theme( $theme ) );
	}

	/**
	 * Test install_theme().
	 *
	 * @return void
	 */
	public function test_install_theme(): void {
		$theme = 'example-theme';

		WP_Mock::userFunction( 'current_user_can' )
			->with( 'install_themes' )
			->andReturn( true );

		$download_link = 'https://example.com/download';
		$api           = (object) [ 'download_link' => $download_link ];

		WP_Mock::userFunction( 'themes_api' )
			->with(
				'theme_information',
				[
					'slug'   => $theme,
					'fields' => [ 'sections' => false ],
				]
			)
			->andReturn( $api );

		WP_Mock::userFunction( 'is_wp_error' )->with( $api )->andReturn( false );

		Mockery::mock( 'overload:WP_Ajax_Upgrader_Skin' );
		Mockery::mock( 'overload:Theme_Upgrader' );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'install_entity' )->once()->andReturn( null );

		$this->assertNull( $subject->install_theme( $theme ) );
	}

	/**
	 * Test install_theme() when the theme name is empty.
	 *
	 * @return void
	 */
	public function test_install_theme_with_empty_theme(): void {
		$theme = '';

		$wp_error = Mockery::mock( 'overload:WP_Error' );
		$wp_error->shouldReceive( '__construct' )
			->once()
			->with( 'no_theme_specified', 'No theme specified.' );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$this->assertInstanceOf( 'WP_Error', $subject->install_theme( $theme ) );
	}

	/**
	 * Test install_theme() when not allowed.
	 *
	 * @return void
	 */
	public function test_install_theme_when_not_allowed(): void {
		$theme = 'example-theme';

		$wp_error = Mockery::mock( 'overload:WP_Error' );
		$wp_error->shouldReceive( '__construct' )
			->once()
			->with( 'not_allowed', 'Sorry, you are not allowed to install themes on this site.' );

		WP_Mock::userFunction( 'current_user_can' )
			->with( 'install_themes' )
			->andReturn( false );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$this->assertInstanceOf( 'WP_Error', $subject->install_theme( $theme ) );
	}

	/**
	 * Test install_theme() when the API returns an error.
	 *
	 * @return void
	 */
	public function test_install_theme_when_api_error(): void {
		$theme = 'example-theme';

		$wp_error = Mockery::mock( 'overload:WP_Error' );

		WP_Mock::userFunction( 'current_user_can' )
			->with( 'install_themes' )
			->andReturn( true );

		WP_Mock::userFunction( 'themes_api' )
			->with(
				'theme_information',
				[
					'slug'   => $theme,
					'fields' => [ 'sections' => false ],
				]
			)
			->andReturn( $wp_error );

		WP_Mock::userFunction( 'is_wp_error' )->with( $wp_error )->andReturn( true );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$this->assertInstanceOf( 'WP_Error', $subject->install_theme( $theme ) );
	}

	/**
	 * Test json_data().
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_json_data(): void {
		$message       = 'Test message';
		$stati         = [
			'wp_status'   => true,
			'acfe_status' => false,
		];
		$expected      = [
			'message' => $message,
			'stati'   => $stati,
		];
		$themes        = [
			'twentytwentyone' => 'Twenty Twenty-One',
		];
		$default_theme = 'twentytwentyfour';

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$method  = 'json_data';

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_activation_stati' )->with()->twice()->andReturn( $stati );
		$subject->shouldReceive( 'get_themes' )->with()->once()->andReturn( $themes );
		$subject->shouldReceive( 'get_default_theme' )->with()->once()->andReturn( $default_theme );

		// Plugin.
		self::assertSame( $expected, $subject->$method( $message ) );

		// Theme.
		$this->set_protected_property( $subject, 'entity', 'theme' );

		$expected['themes']       = $themes;
		$expected['defaultTheme'] = $default_theme;

		self::assertSame( $expected, $subject->$method( $message ) );
	}

	/**
	 * Test install_entity().
	 *
	 * @return void
	 */
	public function test_install_entity(): void {
		$download_link = 'https://example.com/download';

		$upgrader = Mockery::mock( 'overload:WP_Upgrader' );
		$upgrader->shouldReceive( 'install' )->with( $download_link )->andReturn( true );

		$skin         = Mockery::mock( 'overload:WP_Ajax_Upgrader_Skin' );
		$skin->result = true;
		$skin->shouldReceive( 'get_errors' )->andReturn( null );

		WP_Mock::userFunction( 'is_wp_error' )->with( true )->andReturn( false );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		self::assertNull( $subject->install_entity( $upgrader, $skin, $download_link ) );
	}

	/**
	 * Test install_entity() with upgrader error.
	 *
	 * @return void
	 */
	public function test_install_entity_with_upgrader_error(): void {
		$download_link = 'https://example.com/download';
		$wp_error      = Mockery::mock( 'overload:WP_Error' );

		$upgrader = Mockery::mock( 'overload:WP_Upgrader' );
		$upgrader->shouldReceive( 'install' )->with( $download_link )->andReturn( $wp_error );

		$skin = Mockery::mock( 'overload:WP_Ajax_Upgrader_Skin' );

		WP_Mock::userFunction( 'is_wp_error' )->with( $wp_error )->andReturn( true );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		self::assertInstanceOf( 'WP_Error', $subject->install_entity( $upgrader, $skin, $download_link ) );
	}

	/**
	 * Test install_entity() with a skin error.
	 *
	 * @return void
	 */
	public function test_install_entity_with_skin_error(): void {
		$download_link = 'https://example.com/download';
		$wp_error      = Mockery::mock( 'overload:WP_Error' );

		$upgrader = Mockery::mock( 'overload:WP_Upgrader' );
		$upgrader->shouldReceive( 'install' )->with( $download_link )->andReturn( true );

		$skin         = Mockery::mock( 'overload:WP_Ajax_Upgrader_Skin' );
		$skin->result = $wp_error;

		WP_Mock::userFunction( 'is_wp_error' )->once()->with( true )->andReturn( false );
		WP_Mock::userFunction( 'is_wp_error' )->once()->with( $wp_error )->andReturn( true );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		self::assertInstanceOf( 'WP_Error', $subject->install_entity( $upgrader, $skin, $download_link ) );
	}

	/**
	 * Test install_entity() with skin errors.
	 *
	 * @return void
	 */
	public function test_install_entity_with_skin_errors(): void {
		$download_link = 'https://example.com/download';

		$upgrader = Mockery::mock( 'overload:WP_Upgrader' );
		$upgrader->shouldReceive( 'install' )->with( $download_link )->andReturn( true );

		$skin_errors = Mockery::mock( 'overload:WP_Error' );
		$skin_errors->shouldReceive( 'has_errors' )->andReturn( true );

		$skin         = Mockery::mock( 'overload:WP_Ajax_Upgrader_Skin' );
		$skin->result = true;
		$skin->shouldReceive( 'get_errors' )->andReturn( $skin_errors );

		WP_Mock::userFunction( 'is_wp_error' )->with( true )->andReturn( false );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		self::assertInstanceOf( 'WP_Error', $subject->install_entity( $upgrader, $skin, $download_link ) );
	}

	/**
	 * Test install_entity() with filesystem no connection error.
	 *
	 * @return void
	 */
	public function test_install_entity_with_filesystem_no_connection_error(): void {
		$download_link = 'https://example.com/download';

		$upgrader = Mockery::mock( 'overload:WP_Upgrader' );
		$upgrader->shouldReceive( 'install' )->with( $download_link )->andReturn( null );

		$skin         = Mockery::mock( 'overload:WP_Ajax_Upgrader_Skin' );
		$skin->result = null;
		$skin->shouldReceive( 'get_errors' )->andReturn( null );

		WP_Mock::userFunction( 'is_wp_error' )->with( null )->andReturn( false );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$status['errorCode']    = 'unable_to_connect_to_filesystem';
		$status['errorMessage'] = 'Unable to connect to the filesystem. Please confirm your credentials.';

		// No connection case.
		$no_connect = Mockery::mock( 'overload:WP_Error' );
		$no_connect->shouldReceive( '__construct' )
			->once()
			->with( $status['errorCode'], $status['errorMessage'] );

		self::assertInstanceOf( 'WP_Error', $subject->install_entity( $upgrader, $skin, $download_link ) );
	}

	/**
	 * Test install_entity() with a filesystem error.
	 *
	 * @return void
	 */
	public function test_install_entity_with_filesystem_error(): void {
		$download_link = 'https://example.com/download';

		$upgrader = Mockery::mock( 'overload:WP_Upgrader' );
		$upgrader->shouldReceive( 'install' )->with( $download_link )->andReturn( null );

		$skin         = Mockery::mock( 'overload:WP_Ajax_Upgrader_Skin' );
		$skin->result = null;
		$skin->shouldReceive( 'get_errors' )->andReturn( null );

		WP_Mock::userFunction( 'is_wp_error' )->with( null )->andReturn( false );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		global $wp_filesystem;

		$status['errorCode'] = 'unable_to_connect_to_filesystem';

		// Filesystem error case.
		$filesystem_error_message = 'Some filesystem error.';

		$wp_filesystem_errors = Mockery::mock( 'overload:WP_Error' );
		$wp_filesystem_errors->shouldReceive( 'has_errors' )->andReturn( true );
		$wp_filesystem_errors->shouldReceive( 'get_error_message' )->andReturn( $filesystem_error_message );

		WP_Mock::userFunction( 'is_wp_error' )->once()->with( $wp_filesystem_errors )->andReturn( true );

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$wp_filesystem         = Mockery::mock( 'WP_Filesystem_Base' );
		$wp_filesystem->errors = $wp_filesystem_errors;

		$filesystem_error = Mockery::mock( 'overload:WP_Error' );
		$filesystem_error->shouldReceive( '__construct' )
			->once()
			->with( $status['errorCode'], $filesystem_error_message );

		self::assertInstanceOf( 'WP_Error', $subject->install_entity( $upgrader, $skin, $download_link ) );
	}

	/**
	 * Test get_plugin_data() when the plugin is not installed.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_get_plugin_data_when_plugin_is_not_installed(): void {
		$plugin_dir = '/path/to/plugins';
		$slug       = 'my-plugin/my-plugin.php';

		FunctionMocker::replace(
			'constant',
			static function ( string $name ) use ( $plugin_dir ): bool {
				return 'WP_PLUGIN_DIR' === $name ? $plugin_dir : '';
			}
		);
		FunctionMocker::replace( 'file_exists', false );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		// Ensure global get_plugin_data() is not called.
		WP_Mock::userFunction( 'get_plugin_data' )->never();

		$method = 'get_plugin_data';

		self::assertSame( [], $subject->$method( $slug ) );
	}

	/**
	 * Test get_plugin_data() checks whether the WP function exists.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_get_plugin_data_checks_function_exists(): void {
		$slug        = 'my-plugin/my-plugin.php';
		$plugin_file = 'C:/plugins/my-plugin/my-plugin.php';

		FunctionMocker::replace(
			'function_exists',
			static function ( string $function_name ): bool {
				return 'get_plugin_data' === $function_name;
			}
		);
		FunctionMocker::replace( 'file_exists', false );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_plugin_file' )->with( $slug )->once()->andReturn( $plugin_file );

		WP_Mock::userFunction( 'get_plugin_data' )->never();

		$method = 'get_plugin_data';

		self::assertSame( [], $subject->$method( $slug ) );
	}

	/**
	 * Test get_plugin_data() through the original class method.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_get_plugin_data_checks_function_exists_with_test_subject(): void {
		$slug        = 'my-plugin/my-plugin.php';
		$plugin_file = 'C:/plugins/my-plugin/my-plugin.php';

		FunctionMocker::replace(
			'function_exists',
			static function ( string $function_name ): bool {
				return 'get_plugin_data' === $function_name;
			}
		);
		FunctionMocker::replace( 'file_exists', false );

		$subject = IntegrationsTestSubject::make();
		$subject->set_plugin_file( $plugin_file );

		WP_Mock::userFunction( 'get_plugin_data' )->never();

		self::assertSame( [], $subject->call_get_plugin_data( $slug ) );
	}

	/**
	 * Test get_plugin_data() when the plugin is installed:
	 * delegates to WP get_plugin_data with a correct path and flags.
	 *
	 * @throws ReflectionException ReflectionException.
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 */
	public function test_get_plugin_data_when_installed_calls_wp_and_uses_path_and_flags(): void {
		$slug        = 'my-plugin/my-plugin.php';
		$plugins_dir = 'C:/laragon/www/test/wp-content/plugins';
		$expected    = [
			'Name'    => 'My Plugin',
			'Version' => '1.2.3',
		];
		$markup      = false;
		$translate   = false;
		$plugin_file = $plugins_dir . '/' . $slug;

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$this->set_protected_property( $subject, 'plugins', [ $slug => [] ] );
		$this->set_protected_property( $subject, 'themes', [] );

		// Mock get_plugin_file() to avoid touching constants.
		$subject->shouldReceive( 'get_plugin_file' )
			->with( $slug )
			->andReturn( $plugin_file )
			->once();

		FunctionMocker::replace( 'file_exists', true );

		WP_Mock::userFunction( 'get_plugin_data' )
			->with( $plugin_file, $markup, $translate )
			->andReturn( $expected )
			->once();

		$method = 'get_plugin_data';

		self::assertSame( $expected, $subject->$method( $slug, $markup, $translate ) );
	}

	/**
	 * Test setup_paypal_payments_dependency_notice() without PayPal buttons.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_setup_paypal_payments_dependency_notice_returns_without_button(): void {
		$form_fields = [
			'paypal_payments_status' => [],
		];

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get' )->with( 'paypal_payments_status' )->andReturn( [] );
		$subject->shouldReceive( 'get' )->with( 'woocommerce_status' )->never();
		$this->set_protected_property( $subject, 'form_fields', $form_fields );

		$method = new ReflectionMethod( Integrations::class, 'setup_paypal_payments_dependency_notice' );
		$method->setAccessible( true );
		$method->invoke( $subject );
		$method->setAccessible( false );

		$form_fields = $this->get_protected_property( $subject, 'form_fields' );

		self::assertArrayNotHasKey( 'supplemental', $form_fields['paypal_payments_status'] );
	}

	/**
	 * Test setup_paypal_payments_dependency_notice() without a checkout option id.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_setup_paypal_payments_dependency_notice_returns_without_checkout_id(): void {
		$form_fields = [
			'paypal_payments_status' => [],
			'woocommerce_status'     => [
				'options' => [
					'login' => 'Login Form',
				],
			],
		];

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get' )->with( 'paypal_payments_status' )->andReturn( [ 'button' ] );
		$subject->shouldReceive( 'get' )->with( 'woocommerce_status' )->andReturn( [] );
		$this->set_protected_property( $subject, 'form_fields', $form_fields );

		$method = new ReflectionMethod( Integrations::class, 'setup_paypal_payments_dependency_notice' );
		$method->setAccessible( true );
		$method->invoke( $subject );
		$method->setAccessible( false );

		$form_fields = $this->get_protected_property( $subject, 'form_fields' );

		self::assertArrayNotHasKey( 'supplemental', $form_fields['paypal_payments_status'] );
	}

	/**
	 * Test setup_paypal_payments_dependency_notice().
	 *
	 * @throws ReflectionException ReflectionException.
	 * @noinspection HtmlUnknownAnchorTarget
	 */
	public function test_setup_paypal_payments_dependency_notice(): void {
		$form_fields = [
			'paypal_payments_status' => [],
			'woocommerce_status'     => [
				'options' => [
					'login'    => 'Login Form',
					'checkout' => 'Checkout Form',
				],
			],
		];
		$expected    = 'PayPal buttons on the checkout page have their own hCaptcha. If you enable ' .
			'<a href="#woocommerce_status_2">WooCommerce Checkout</a>, the buttons share the checkout widget.';

		WP_Mock::passthruFunction( 'esc_attr' );
		WP_Mock::passthruFunction( 'esc_html__' );
		WP_Mock::passthruFunction( '__' );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get' )->with( 'paypal_payments_status' )->andReturn( [ 'button' ] );
		$subject->shouldReceive( 'get' )->with( 'woocommerce_status' )->andReturn( [] );
		$this->set_protected_property( $subject, 'form_fields', $form_fields );

		$method = new ReflectionMethod( Integrations::class, 'setup_paypal_payments_dependency_notice' );
		$method->setAccessible( true );
		$method->invoke( $subject );
		$method->setAccessible( false );

		$form_fields = $this->get_protected_property( $subject, 'form_fields' );

		self::assertSame( $expected, $form_fields['paypal_payments_status']['supplemental'] );
	}

	/**
	 * Test get_checkbox_option_id().
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_get_checkbox_option_id(): void {
		$form_fields = [
			'paypal_payments_status' => [
				'disabled' => false,
				'section'  => Integrations::SECTION_DISABLED,
			],
			'woocommerce_status'     => [
				'disabled' => false,
				'section'  => Integrations::SECTION_DISABLED,
				'options'  => [
					'login'    => 'Login Form',
					'checkout' => 'Checkout Form',
				],
			],
		];

		$subject = IntegrationsTestSubject::make();
		$subject->set_test_settings(
			[
				'paypal_payments_status' => [ 'button' ],
				'woocommerce_status'     => [],
			]
		);
		$this->set_protected_property( $subject, 'form_fields', $form_fields );

		WP_Mock::passthruFunction( 'esc_attr' );
		WP_Mock::passthruFunction( 'esc_html__' );
		WP_Mock::passthruFunction( '__' );

		$subject->call_setup_field_data( [ 'woocommerce_status', 'paypal_payments_status' ] );

		$form_fields = $this->get_protected_property( $subject, 'form_fields' );

		self::assertStringContainsString(
			'#woocommerce_status_2',
			$form_fields['paypal_payments_status']['supplemental']
		);
	}

	/**
	 * Keep section headers ahead of their integration fields.
	 */
	public function test_sort_fields_places_section_header_first(): void {
		$fields = [
			'plugin' => [
				'label'   => 'Plugin',
				'section' => Integrations::SECTION_ENABLED,
			],
			'header' => [
				'label'   => 'Header',
				'section' => Integrations::SECTION_HEADER,
			],
		];

		$subject = IntegrationsTestSubject::make();
		self::assertSame( [ 'header', 'plugin' ], array_keys( $subject->sort_fields( $fields ) ) );
	}

	/**
	 * Return the one-based option index for a registered checkbox.
	 */
	public function test_get_checkbox_option_id_for_existing_option(): void {
		$subject = IntegrationsTestSubject::make();
		$this->set_protected_property(
			$subject,
			'form_fields',
			[
				'woocommerce_status' => [
					'options' => [
						'login'    => 'Login',
						'checkout' => 'Checkout',
					],
				],
			]
		);

		$method = $this->set_method_accessibility( $subject, 'get_checkbox_option_id' );
		self::assertSame( 'woocommerce_status_2', $method->invoke( $subject, 'woocommerce_status', 'checkout' ) );
	}

	/**
	 * Test prepare_antispam_data() with native and hcaptcha entries where hcaptcha is enabled.
	 */
	public function test_prepare_antispam_data_with_native_and_hcaptcha_enabled(): void {
		$status     = 'kadence_status';
		$form_field = [];

		// Mock AntiSpam::get_protected_forms to a custom map containing both native and hcaptcha entries for our status.
		$protected_forms = [
			'native'   => [ $status => [ 'form' ] ],
			'hcaptcha' => [ $status => [ 'advanced_form' ] ],
		];

		FunctionMocker::replace( '\HCaptcha\AntiSpam\AntiSpam::get_protected_forms', $protected_forms );

		// Mock hcaptcha()->settings()->is to return true for the hcaptcha form.
		$settings = Mockery::mock( Settings::class )->makePartial();
		$settings->shouldReceive( 'is' )->with( $status, 'advanced_form' )->andReturn( true );
		$main = Mockery::mock( Main::class )->makePartial();
		$main->shouldReceive( 'settings' )->andReturn( $settings );
		WP_Mock::userFunction( 'hcaptcha' )->andReturn( $main );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$result = $subject->prepare_antispam_data( $status, $form_field );

		self::assertArrayHasKey( 'data', $result );
		self::assertArrayHasKey( 'helpers', $result );
		self::assertSame( '', $result['data']['form']['antispam-native'] );
		self::assertStringContainsString( 'native antispam service', $result['helpers']['form'] );
		self::assertSame( '', $result['data']['advanced_form']['antispam-hcaptcha'] );
		self::assertStringContainsString( 'hCaptcha antispam service', $result['helpers']['advanced_form'] );
	}

	/**
	 * Test prepare_antispam_data() when hcaptcha entry exists, but settings->is() is false.
	 */
	public function test_prepare_antispam_data_hcaptcha_disabled(): void {
		$status     = 'kadence_status';
		$form_field = [];

		// Mock AntiSpam::get_protected_forms to a custom map containing both native and hcaptcha entries for our status.
		$protected_forms = [
			'native'   => [ $status => [ 'form' ] ],
			'hcaptcha' => [ $status => [ 'advanced_form' ] ],
		];

		FunctionMocker::replace( '\HCaptcha\AntiSpam\AntiSpam::get_protected_forms', $protected_forms );

		// Reuse the cached protected forms from the first test to avoid static cache conflicts.
		$settings = Mockery::mock( Settings::class )->makePartial();
		$settings->shouldReceive( 'is' )->with( $status, 'advanced_form' )->andReturn( false );
		$main = Mockery::mock( Main::class )->makePartial();
		$main->shouldReceive( 'settings' )->andReturn( $settings );
		WP_Mock::userFunction( 'hcaptcha' )->andReturn( $main );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$result = $subject->prepare_antispam_data( $status, $form_field );

		self::assertArrayHasKey( 'data', $result );
		self::assertArrayHasKey( 'helpers', $result );
		// Native present.
		self::assertSame( '', $result['data']['form']['antispam-native'] );
		// Hcaptcha should not be set when settings->is() is false.
		self::assertArrayNotHasKey( 'advanced_form', $result['data'] );
	}

	/**
	 * Test prepare_antispam_data() when AntiSpam::get_protected_forms() returns no entries for the status.
	 */
	public function test_prepare_antispam_data_with_no_entries(): void {
		$status     = 'unknown_status';
		$form_field = [ 'some' => 'value' ];

		// Use default behavior (likely cached) and ensure no entries; no need to mock alias to avoid cache conflicts.
		$main     = Mockery::mock( Main::class )->makePartial();
		$settings = Mockery::mock( Settings::class )->makePartial();
		$main->shouldReceive( 'settings' )->andReturn( $settings );
		WP_Mock::userFunction( 'hcaptcha' )->andReturn( $main );

		$subject = Mockery::mock( Integrations::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$result = $subject->prepare_antispam_data( $status, $form_field );

		self::assertSame( $form_field, $result );
	}

	/**
	 * Mock an Integrations activation request.
	 *
	 * @param bool   $activate  Whether to activate the entity.
	 * @param string $entity    Entity type.
	 * @param string $new_theme New theme slug.
	 * @param string $status    Integration status.
	 *
	 * @return void
	 */
	private function mock_activate_request( bool $activate, string $entity, string $new_theme, string $status ): void {
		FunctionMocker::replace(
			'filter_input',
			static function ( $type, $var_name, $filter ) use ( $activate, $entity, $new_theme, $status ) {
				if ( INPUT_POST === $type && 'activate' === $var_name && FILTER_VALIDATE_BOOLEAN === $filter ) {
					return $activate;
				}

				if ( INPUT_POST === $type && 'entity' === $var_name && FILTER_SANITIZE_FULL_SPECIAL_CHARS === $filter ) {
					return $entity;
				}

				if ( INPUT_POST === $type && 'newTheme' === $var_name && FILTER_SANITIZE_FULL_SPECIAL_CHARS === $filter ) {
					return $new_theme;
				}

				if ( INPUT_POST === $type && 'status' === $var_name && FILTER_SANITIZE_FULL_SPECIAL_CHARS === $filter ) {
					return $status;
				}

				return null;
			}
		);
	}
}
