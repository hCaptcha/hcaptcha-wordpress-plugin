<?php
/**
 * HCaptchaHandlerTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\ElementorPro;

use ElementorPro\Modules\Forms\Classes\Ajax_Handler;
use ElementorPro\Modules\Forms\Classes\Form_Record;
use ElementorPro\Modules\Forms\Classes\HCaptcha_Handler;
use Elementor\Controls_Manager;
use Elementor\Controls_Stack;
use Elementor\Plugin;
use Elementor\Widget_Base;
use ElementorPro\Modules\Forms\Module as FormsModule;
use ElementorPro\Plugin as ElementorProPlugin;
use HCaptcha\ElementorPro\HCaptchaHandler;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Settings\General;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use Mockery;
use ReflectionClass;
use tad\FunctionMocker\FunctionMocker;
use Elementor\Settings;

/**
 * Class HCaptchaHandlerTest
 *
 * @group elementor-pro
 * @group elementor-pro-hcaptcha-handler
 */
class HCaptchaHandlerTest extends HCaptchaPluginWPTestCase {
	/**
	 * Test that Elementor password, hidden and payment fields are excluded.
	 *
	 * @return void
	 */
	public function test_get_entry_excludes_sensitive_fields(): void {
		$record = Mockery::mock( Form_Record::class );
		$record->shouldReceive( 'get' )->with( 'form_settings' )->once()->andReturn( [ 'id' => 'form-1' ] );
		$record->shouldReceive( 'get' )->with( 'sent_data' )->once()->andReturn(
			[
				'email'    => 'reader@example.com',
				'opinion'  => 'Very useful',
				'password' => 'private-password',
				'token'    => 'private-token',
				'card'     => 'private-card',
			]
		);
		$record->shouldReceive( 'get' )->with( 'fields' )->once()->andReturn(
			[
				[
					'id'   => 'email',
					'type' => 'email',
				],
				[
					'id'          => 'opinion',
					'type'        => 'select',
					'field_label' => 'Ваше мнение',
				],
				[
					'id'   => 'password',
					'type' => 'password',
				],
				[
					'id'   => 'token',
					'type' => 'hidden',
				],
				[
					'id'   => 'card',
					'type' => 'payment',
				],
			]
		);

		$subject = new HCaptchaHandler();
		$method  = $this->set_method_accessibility( $subject, 'get_entry' );
		$entry   = $method->invoke( $subject, $record );

		self::assertSame(
			[
				'opinion' => 'Very useful',
				'email'   => 'reader@example.com',
			],
			$entry['data']
		);
	}

	/**
	 * Plugin relative paths.
	 *
	 * @var string[]
	 */
	protected static $plugin = [
		'elementor/elementor.php',
		'elementor-pro/elementor-pro.php',
	];

	/**
	 * Hooks to replay after loading the plugins.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [
		'plugins_loaded',
		'init',
	];

	/**
	 * Test that live Elementor plugins are loaded.
	 *
	 * @return void
	 */
	public function test_live_plugins_are_loaded(): void {
		$elementor_file     = wp_normalize_path( ( new ReflectionClass( Plugin::class ) )->getFileName() );
		$elementor_pro_file = wp_normalize_path( ( new ReflectionClass( ElementorProPlugin::class ) )->getFileName() );

		self::assertStringStartsWith( wp_normalize_path( WP_PLUGIN_DIR . '/elementor/' ), $elementor_file );
		self::assertStringStartsWith( wp_normalize_path( WP_PLUGIN_DIR . '/elementor-pro/' ), $elementor_pro_file );
		self::assertNotEmpty( constant( 'ELEMENTOR_VERSION' ) );
		self::assertNotEmpty( constant( 'ELEMENTOR_PRO_VERSION' ) );
	}

	/**
	 * Tear down the test.
	 */
	public function tearDown(): void {
		unset( $_GET['elementor-preview'], $GLOBALS['current_screen'] );

		wp_dequeue_script( 'admin-elementor-pro' );
		wp_deregister_script( 'admin-elementor-pro' );

		wp_dequeue_script( 'hcaptcha-elementor-pro' );
		wp_deregister_script( 'hcaptcha-elementor-pro' );

		parent::tearDown();
	}

	/**
	 * Test constructor.
	 */
	public function test_constructor(): void {
		$subject = new HCaptchaHandler();

		self::assertSame(
			20,
			has_action( 'elementor/init', [ $subject, 'init' ] )
		);
		self::assertSame(
			10,
			has_filter( 'pre_option_elementor_pro_hcaptcha_site_key', '__return_empty_string' )
		);
		self::assertSame(
			10,
			has_filter( 'pre_option_elementor_pro_hcaptcha_secret_key', '__return_empty_string' )
		);
		self::assertSame(
			20,
			has_action( 'elementor/init', [ $subject, 'block_native_integration' ] )
		);
	}

	/**
	 * Test block_native_integration().
	 *
	 * @return void
	 */
	public function test_block_native_integration(): void {
		$is_native_loaded = class_exists( HCaptcha_Handler::class );
		$actions          = [
			'elementor_pro/forms/field_types',
			'elementor/element/form/section_form_fields/after_section_end',
			'elementor_pro/forms/render_field/hcaptcha',
			'elementor_pro/forms/render/item',
			'wp_head',
			'wp_print_footer_scripts',
			'elementor/preview/enqueue_scripts',
			'elementor/editor/after_enqueue_scripts',
		];

		foreach ( $actions as $action ) {
			add_action( $action, [ HCaptcha_Handler::class, $action . '_callback' ] );
		}

		wp_register_script( 'elementor-hcaptcha-api', '', [], HCAPTCHA_VERSION, true );
		wp_register_script( 'hcaptcha', '', [], HCAPTCHA_VERSION, true );

		$subject = Mockery::mock( HCaptchaHandler::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		$subject->block_native_integration();

		if ( $is_native_loaded ) {
			foreach ( $actions as $action ) {
				self::assertFalse( has_action( $action, [ HCaptcha_Handler::class, $action . '_callback' ] ) );
			}

			self::assertFalse( wp_script_is( 'elementor-hcaptcha-api', 'registered' ) );
			self::assertFalse( wp_script_is( 'hcaptcha', 'registered' ) );
		} else {
			foreach ( $actions as $action ) {
				self::assertSame( 10, has_action( $action, [ HCaptcha_Handler::class, $action . '_callback' ] ) );
			}

			self::assertTrue( wp_script_is( 'elementor-hcaptcha-api', 'registered' ) );
			self::assertTrue( wp_script_is( 'hcaptcha', 'registered' ) );
		}

		foreach ( $actions as $action ) {
			remove_action( $action, [ HCaptcha_Handler::class, $action . '_callback' ] );
		}

		wp_deregister_script( 'elementor-hcaptcha-api' );
		wp_deregister_script( 'hcaptcha' );
	}

	/**
	 * The native Elementor hCaptcha callbacks and scripts are removed when its handler is present.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @group process-isolation-php74
	 */
	public function test_block_native_integration_with_loaded_handler(): void {
		if ( ! class_exists( HCaptcha_Handler::class, false ) ) {
			class_alias( get_class( new class() {} ), HCaptcha_Handler::class );
		}

		$action   = 'elementor_pro/forms/field_types';
		$callback = [ HCaptcha_Handler::class, 'test_callback' ];
		add_action( $action, $callback );
		wp_register_script( 'elementor-hcaptcha-api', '', [], HCAPTCHA_VERSION, true );
		wp_register_script( 'hcaptcha', '', [], HCAPTCHA_VERSION, true );

		$subject = new HCaptchaHandler();
		$subject->block_native_integration();

		self::assertFalse( has_action( $action, $callback ) );
		self::assertFalse( wp_script_is( 'elementor-hcaptcha-api', 'registered' ) );
		self::assertFalse( wp_script_is( 'hcaptcha', 'registered' ) );
	}

	/**
	 * Test init().
	 *
	 * @param bool $is_enabled The field is enabled.
	 * @param bool $is_admin   Admin mode.
	 * @param bool $is_preview Elementor preview page.
	 *
	 * @dataProvider dp_test_init
	 */
	public function test_init( bool $is_enabled, bool $is_admin, bool $is_preview ): void {
		$this->prepare_test_init( $is_enabled, $is_admin, $is_preview );

		$subject               = new HCaptchaHandler();
		$editor_init_callbacks = $GLOBALS['wp_filter']['elementor/editor/init']->callbacks[10] ?? [];

		self::assertFalse( wp_script_is( 'elementor-hcaptcha-api', 'registered' ) );
		self::assertFalse( wp_script_is( 'hcaptcha', 'registered' ) );
		self::assertFalse( wp_script_is( 'hcaptcha-elementor-pro', 'registered' ) );

		$subject->init();

		self::assertSame( $subject, FormsModule::instance()->get_component( 'hcaptcha' ) );

		// Settings.
		if ( $is_admin ) {
			self::assertSame(
				20,
				has_filter( 'elementor_pro/editor/localize_settings', [ $subject, 'localize_settings' ] )
			);
		} else {
			self::assertFalse(
				has_filter( 'elementor_pro/editor/localize_settings', [ $subject, 'localize_settings' ] )
			);
		}

		// Render field.
		if ( $is_enabled || $is_admin ) {
			self::assertSame(
				10,
				has_filter( 'elementor_pro/forms/field_types', [ $subject, 'add_field_type' ] )
			);
			self::assertSame(
				10,
				has_action(
					'elementor/element/form/section_form_fields/after_section_end',
					[ $subject, 'modify_controls' ]
				)
			);
			self::assertSame(
				10,
				has_action( 'elementor_pro/forms/render_field/hcaptcha', [ $subject, 'render_field' ] )
			);
			self::assertSame(
				10,
				has_filter( 'elementor_pro/forms/render/item', [ $subject, 'filter_field_item' ] )
			);
		} else {
			self::assertFalse(
				has_filter( 'elementor_pro/forms/field_types', [ $subject, 'add_field_type' ] )
			);
			self::assertFalse(
				has_action(
					'elementor/element/form/section_form_fields/after_section_end',
					[ $subject, 'modify_controls' ]
				)
			);
			self::assertFalse(
				has_action( 'elementor_pro/forms/render_field/hcaptcha', [ $subject, 'render_field' ] )
			);
			self::assertFalse(
				has_filter( 'elementor_pro/forms/render/item', [ $subject, 'filter_field_item' ] )
			);
		}

		if ( $is_enabled ) {
			self::assertSame(
				10,
				has_filter( 'elementor/frontend/the_content', [ $subject, 'elementor_content' ] )
			);
		} else {
			self::assertFalse(
				has_filter( 'elementor/frontend/the_content', [ $subject, 'elementor_content' ] )
			);
		}

		// General hCaptcha scripts and styles.
		self::assertTrue( has_action( 'elementor/editor/init' ) );

		// Elementor preview page.
		if ( $is_preview ) {
			self::assertSame( 10, has_filter( 'hcap_print_hcaptcha_scripts', '__return_true' ) );
		} else {
			self::assertFalse( has_filter( 'hcap_print_hcaptcha_scripts', '__return_true' ) );
		}

		// Elementor-related scripts and styles.
		if ( $is_enabled || $is_admin ) {
			self::assertTrue( wp_script_is( 'hcaptcha-elementor-pro', 'registered' ) );

			$hcaptcha_elementor_pro_frontend = wp_scripts()->registered['hcaptcha-elementor-pro'];
			self::assertSame( HCAPTCHA_URL . '/assets/js/hcaptcha-elementor-pro.min.js', $hcaptcha_elementor_pro_frontend->src );
			self::assertSame( [ 'jquery', 'hcaptcha' ], $hcaptcha_elementor_pro_frontend->deps );
			self::assertSame( HCAPTCHA_VERSION, $hcaptcha_elementor_pro_frontend->ver );
			self::assertSame( [ 'group' => 1 ], $hcaptcha_elementor_pro_frontend->extra );

			self::assertSame(
				20,
				has_action( 'wp_head', [ $subject, 'print_inline_styles' ] )
			);
			self::assertSame(
				9,
				has_action( 'wp_print_footer_scripts', [ $subject, 'print_footer_scripts' ] )
			);
			self::assertSame(
				10,
				has_action( 'elementor/preview/enqueue_scripts', [ $subject, 'enqueue_preview_scripts' ] )
			);
		} else {
			self::assertFalse(
				has_action( 'wp_head', [ $subject, 'print_inline_styles' ] )
			);
			self::assertFalse(
				has_action( 'wp_print_footer_scripts', [ $subject, 'print_footer_scripts' ] )
			);
			self::assertFalse(
				has_action( 'elementor/preview/enqueue_scripts', [ $subject, 'enqueue_preview_scripts' ] )
			);
		}

		if ( $is_admin ) {
			self::assertSame(
				10,
				has_action( 'elementor/editor/after_enqueue_scripts', [ $subject, 'after_enqueue_scripts' ] )
			);
		} else {
			self::assertFalse(
				has_action( 'elementor/editor/after_enqueue_scripts', [ $subject, 'after_enqueue_scripts' ] )
			);
		}

		// Validation.
		if ( $is_enabled ) {
			self::assertSame(
				10,
				has_action( 'elementor_pro/forms/validation', [ $subject, 'validation' ] )
			);
		} else {
			self::assertFalse(
				has_action( 'elementor_pro/forms/validation', [ $subject, 'validation' ] )
			);
		}

		// Block general hCaptcha scripts and styles on Elementor editor page.
		self::assertFalse(
			has_filter( 'hcap_print_hcaptcha_scripts', '__return_false' )
		);

		$editor_init_callbacks = array_diff_key(
			$GLOBALS['wp_filter']['elementor/editor/init']->callbacks[10] ?? [],
			$editor_init_callbacks
		);

		self::assertCount( 1, $editor_init_callbacks );

		$editor_init_callback = current( $editor_init_callbacks )['function'];
		$editor_init_callback();

		self::assertSame(
			10,
			has_filter( 'hcap_print_hcaptcha_scripts', '__return_false' )
		);
	}

	/**
	 * Data provider for test_init().
	 *
	 * @return array
	 */
	public function dp_test_init(): array {
		return [
			'not enabled, not admin, not preview' => [ false, false, false ],
			'not enabled, admin, not preview'     => [ false, true, false ],
			'enabled, not admin, not preview'     => [ true, false, false ],
			'enabled, admin, not preview'         => [ true, true, false ],
			'not enabled, not admin, preview'     => [ false, false, true ],
			'not enabled, admin, preview'         => [ false, true, true ],
			'enabled, not admin, preview'         => [ true, false, true ],
			'enabled, admin, preview'             => [ true, true, true ],
		];
	}

	/**
	 * Test register_admin_fields().
	 *
	 * @return void
	 */
	public function test_register_admin_fields(): void {
		$settings = new Settings();
		$subject  = new HCaptchaHandler();

		$subject->register_admin_fields( $settings );

		$tabs     = $settings->get_tabs();
		$captured = $tabs[ Settings::TAB_INTEGRATIONS ]['sections']['hcaptcha']['callback'] ?? null;

		self::assertIsCallable( $captured );

		ob_start();
		$captured();
		$output = ob_get_clean();

		self::assertIsString( $output );
		self::assertStringContainsString( '<hr><h2>hCaptcha</h2>', $output );
		self::assertStringContainsString( '<a href="https://www.hcaptcha.com" target="_blank">hCaptcha</a>', $output );

		$notice = HCaptcha::get_hcaptcha_plugin_notice();

		self::assertStringContainsString( '<p><strong>' . $notice['label'] . '</strong></p>', $output );
		self::assertStringContainsString( '<p>' . $notice['description'] . '</p>', $output );
	}

	/**
	 * Test after_enqueue_scripts().
	 */
	public function test_after_enqueue_scripts(): void {
		self::assertFalse( wp_script_is( 'admin-elementor-pro' ) );

		$subject = new HCaptchaHandler();
		$subject->after_enqueue_scripts();

		self::assertTrue( wp_script_is( 'admin-elementor-pro' ) );

		$hcaptcha_elementor_pro = wp_scripts()->registered['admin-elementor-pro'];
		self::assertSame( HCAPTCHA_URL . '/assets/js/admin-elementor-pro.min.js', $hcaptcha_elementor_pro->src );
		self::assertSame( [ 'elementor-editor' ], $hcaptcha_elementor_pro->deps );
		self::assertSame( HCAPTCHA_VERSION, $hcaptcha_elementor_pro->ver );
		self::assertSame( [ 'group' => 1 ], $hcaptcha_elementor_pro->extra );
	}

	/**
	 * Test get_site_key().
	 */
	public function test_get_site_key(): void {
		$site_key = General::MODE_TEST_PUBLISHER_SITE_KEY;

		update_option( 'hcaptcha_settings', [ 'site_key' => $site_key ] );
		hcaptcha()->init_hooks();

		self::assertSame( $site_key, HCaptchaHandler::get_site_key() );
	}

	/**
	 * Test get_secret_key().
	 */
	public function test_get_secret_key(): void {
		// phpcs:ignore Generic.Strings.UnnecessaryStringConcat.Found
		$secret_key = General::MODE_TEST_SECRET_KEY;

		update_option( 'hcaptcha_settings', [ 'secret_key' => $secret_key ] );
		hcaptcha()->init_hooks();

		self::assertSame( $secret_key, HCaptchaHandler::get_secret_key() );
	}

	/**
	 * Test get_hcaptcha_theme().
	 */
	public function test_get_hcaptcha_theme(): void {
		$theme = 'some theme';

		update_option( 'hcaptcha_settings', [ 'theme' => $theme ] );
		hcaptcha()->init_hooks();

		self::assertSame( $theme, HCaptchaHandler::get_hcaptcha_theme() );
	}

	/**
	 * Test get_hcaptcha_size().
	 */
	public function test_get_hcaptcha_size(): void {
		$size = 'some size';

		update_option( 'hcaptcha_settings', [ 'size' => $size ] );
		hcaptcha()->init_hooks();

		self::assertSame( $size, HCaptchaHandler::get_hcaptcha_size() );
	}

	/**
	 * Test get_setup_message().
	 */
	public function test_get_setup_message(): void {
		self::assertSame(
			'To use hCaptcha, you need to add the Site and Secret keys.',
			HCaptchaHandler::get_setup_message()
		);
	}

	/**
	 * Test is_enabled().
	 *
	 * @param string|null $site_key   Site key.
	 * @param string|null $secret_key Secret key.
	 * @param bool        $expected   Expected.
	 *
	 * @dataProvider dp_test_is_enabled
	 * @noinspection PhpMissingParamTypeInspection
	 */
	public function test_is_enabled( $site_key, $secret_key, bool $expected ): void {
		add_filter(
			'hcap_site_key',
			static function () use ( $site_key ) {
				return $site_key;
			}
		);
		add_filter(
			'hcap_secret_key',
			static function () use ( $secret_key ) {
				return $secret_key;
			}
		);

		hcaptcha()->init_hooks();

		self::assertSame( $expected, HCaptchaHandler::is_enabled() );
	}

	/**
	 * Data provider for test_is_enabled().
	 *
	 * @return array
	 */
	public function dp_test_is_enabled(): array {
		return [
			[ null, null, false ],
			[ null, 'some secret key', false ],
			[ 'some site key', null, false ],
			[ 'some site key', 'some secret key', true ],
		];
	}

	/**
	 * Test localize_settings().
	 */
	public function test_localize_settings(): void {
		$settings = [
			'forms' => [
				'hcaptcha'  => [
					'enabled'  => false,
					'site_key' => '',
				],
				'recaptcha' => [
					'enabled'       => false,
					'site_key'      => 'recaptcha key',
					'setup_message' => 'recaptcha setup message',
				],
			],
		];

		$site_key   = General::MODE_TEST_PUBLISHER_SITE_KEY;
		$secret_key = 'some secret key';
		$theme      = 'some theme';
		$size       = 'some size';

		update_option(
			'hcaptcha_settings',
			[
				'site_key'   => $site_key,
				'secret_key' => $secret_key,
				'theme'      => $theme,
				'size'       => $size,
			]
		);

		hcaptcha()->init_hooks();

		$expected = [
			'forms' => [
				'hcaptcha'  => [
					'enabled'        => true,
					'site_key'       => $site_key,
					'hcaptcha_theme' => $theme,
					'hcaptcha_size'  => $size,
					'setup_message'  => 'To use hCaptcha, you need to add the Site and Secret keys.',
				],
				'recaptcha' => [
					'enabled'       => false,
					'site_key'      => 'recaptcha key',
					'setup_message' => 'recaptcha setup message',
				],
			],
		];

		$subject = new HCaptchaHandler();

		self::assertSame( $expected, $subject->localize_settings( $settings ) );
	}

	/**
	 * Test enqueue_preview_scripts().
	 */
	public function test_enqueue_preview_scripts(): void {
		self::assertFalse( wp_script_is( 'hcaptcha-elementor-pro' ) );

		$subject = new HCaptchaHandler();

		wp_register_script( 'hcaptcha-elementor-pro', '', [], HCAPTCHA_VERSION, true );

		$subject->enqueue_preview_scripts();

		self::assertTrue( wp_script_is( 'hcaptcha-elementor-pro' ) );
	}

	/**
	 * Test validation.
	 *
	 * @param array  $form_settings Form settings.
	 * @param string $form_id       Elementor form widget id.
	 *
	 * @dataProvider dp_test_validation
	 */
	public function test_validation( array $form_settings, string $form_id ): void {
		$fields    = [
			'name'          =>
				[
					'id'        => 'name',
					'type'      => 'text',
					'title'     => 'Name',
					'value'     => 'John Doe',
					'raw_value' => 'John Doe',
					'required'  => false,
				],
			'email'         =>
				[
					'id'        => 'email',
					'type'      => 'email',
					'title'     => 'Email',
					'value'     => 'foo@bar.com',
					'raw_value' => 'foo@bar.com',
					'required'  => false,
				],
			'message'       =>
				[
					'id'        => 'message',
					'type'      => 'textarea',
					'title'     => 'Message',
					'value'     => 'Some message',
					'raw_value' => 'Some message',
					'required'  => false,
				],
			'field_014ea7c' =>
				[
					'id'        => 'field_014ea7c',
					'type'      => 'hcaptcha',
					'title'     => '',
					'value'     => '',
					'raw_value' => '',
					'required'  => false,
				],
		];
		$field     = current( $fields );
		$sent_data = [
			'name'    => 'John Doe',
			'email'   => 'foo@bar.com',
			'message' => 'Some message',
		];

		$hcaptcha_response = 'some response';
		$this->prepare_verify_request( $hcaptcha_response );
		$this->prepare_widget_id( $form_id );

		$record = Mockery::mock( Form_Record::class );
		$record->shouldReceive( 'get' )->with( 'form_settings' )->once()->andReturn( $form_settings );
		$record->shouldReceive( 'get' )->with( 'sent_data' )->once()->andReturn( $sent_data );
		$record->shouldReceive( 'get' )->with( 'fields' )->once()->andReturn( $fields );
		$record->shouldReceive( 'get_field' )->with( [ 'type' => 'hcaptcha' ] )->once()->andReturn( $fields );
		$record->shouldReceive( 'remove_field' )->with( $field['id'] )->once();

		$ajax_handler = Mockery::mock( Ajax_Handler::class );

		$subject = new HCaptchaHandler();
		$subject->validation( $record, $ajax_handler );
	}

	/**
	 * Data provider for test_validation().
	 *
	 * @return array
	 */
	public function dp_test_validation(): array {
		$form_id = '687b087';

		return [
			'custom form id is ignored'        => [
				[
					'id'        => $form_id,
					'form_id'   => 'test_form',
					'form_name' => 'New Form',
				],
				$form_id,
			],
			'form name without custom form id' => [
				[
					'id'        => $form_id,
					'form_name' => 'New Form',
				],
				$form_id,
			],
		];
	}

	/**
	 * Test validation.
	 */
	public function test_validation_with_empty_fields(): void {
		$fields = [];

		$record = Mockery::mock( Form_Record::class );
		$record->shouldReceive( 'get_field' )->with( [ 'type' => 'hcaptcha' ] )->once()->andReturn( $fields );
		$record->shouldReceive( 'get' )->with( 'form_settings' )->once()->andReturn( [ 'id' => 'form-1' ] );

		$ajax_handler = Mockery::mock( Ajax_Handler::class );
		$record->shouldReceive( 'remove_field' )->never();

		$subject = new HCaptchaHandler();
		$subject->validation( $record, $ajax_handler );
	}

	/**
	 * A form without hCaptcha is accepted only when it is saved in a post which the visitor can see.
	 */
	public function test_validation_of_form_in_hidden_post(): void {
		$post_id     = self::factory()->post->create( [ 'post_type' => 'page' ] );
		$private_id  = self::factory()->post->create( [ 'post_status' => 'private' ] );
		$revision_id = self::factory()->post->create(
			[
				'post_type'   => 'revision',
				'post_status' => 'inherit',
				'post_parent' => $post_id,
			]
		);
		$editor_id   = self::factory()->user->create( [ 'role' => 'editor' ] );
		$message     = hcap_get_error_messages()['bad-signature'];
		$subject     = new HCaptchaHandler();

		foreach ( [ $post_id, $private_id, $revision_id ] as $id ) {
			foreach ( [ 0, $editor_id ] as $user_id ) {
				$errors = $user_id || $id === $post_id ? 0 : 1;
				$record = Mockery::mock( Form_Record::class );
				$record->shouldReceive( 'get_field' )->with( [ 'type' => 'hcaptcha' ] )->once()->andReturn( [] );
				$record->shouldReceive( 'get' )->with( 'form_settings' )->once()->andReturn( [ 'edit_post_id' => (string) $id ] );

				$ajax_handler = Mockery::mock( Ajax_Handler::class );
				$ajax_handler->shouldReceive( 'add_error' )->with( 'hcaptcha', $message )->times( $errors );
				$ajax_handler->shouldReceive( 'add_error_message' )->with( $message )->times( $errors );

				wp_set_current_user( $user_id );
				$subject->validation( $record, $ajax_handler );
			}
		}
	}

	/**
	 * Test validation with no hCaptcha response.
	 */
	public function test_validation_with_no_captcha(): void {
		$form_settings = [
			'id' => '23',
		];
		$fields        = [
			'name'          =>
				[
					'id'        => 'name',
					'type'      => 'text',
					'title'     => 'Name',
					'value'     => 'John Doe',
					'raw_value' => 'John Doe',
					'required'  => false,
				],
			'email'         =>
				[
					'id'        => 'email',
					'type'      => 'email',
					'title'     => 'Email',
					'value'     => 'foo@bar.com',
					'raw_value' => 'foo@bar.com',
					'required'  => false,
				],
			'message'       =>
				[
					'id'        => 'message',
					'type'      => 'textarea',
					'title'     => 'Message',
					'value'     => 'Some message',
					'raw_value' => 'Some message',
					'required'  => false,
				],
			'field_014ea7c' =>
				[
					'id'        => 'field_014ea7c',
					'type'      => 'hcaptcha',
					'title'     => '',
					'value'     => '',
					'raw_value' => '',
					'required'  => false,
				],
		];
		$field         = current( $fields );
		$sent_data     = [
			'name'    => 'John Doe',
			'email'   => 'foo@bar.com',
			'message' => 'Some message',
		];

		$record = Mockery::mock( Form_Record::class );
		$record->shouldReceive( 'get' )->with( 'form_settings' )->once()->andReturn( $form_settings );
		$record->shouldReceive( 'get' )->with( 'sent_data' )->once()->andReturn( $sent_data );
		$record->shouldReceive( 'get' )->with( 'fields' )->once()->andReturn( $fields );
		$record->shouldReceive( 'get_field' )->with( [ 'type' => 'hcaptcha' ] )->once()->andReturn( $fields );
		$record->shouldReceive( 'remove_field' )->never();

		$ajax_handler = Mockery::mock( Ajax_Handler::class );
		$ajax_handler->shouldReceive( 'add_error' )->with( $field['id'], 'Please complete the hCaptcha.' )->once();

		$this->prepare_verify_request( '', false );
		$this->prepare_widget_id( $form_settings['id'] );

		unset( $_POST['h-captcha-response'] );

		$subject = new HCaptchaHandler();
		$subject->validation( $record, $ajax_handler );
	}

	/**
	 * Test validation with failed hCaptcha.
	 */
	public function test_validation_with_failed_captcha(): void {
		$form_settings = [
			'id' => '23',
		];
		$fields        = [
			'name'          =>
				[
					'id'        => 'name',
					'type'      => 'text',
					'title'     => 'Name',
					'value'     => 'John Doe',
					'raw_value' => 'John Doe',
					'required'  => false,
				],
			'email'         =>
				[
					'id'        => 'email',
					'type'      => 'email',
					'title'     => 'Email',
					'value'     => 'foo@bar.com',
					'raw_value' => 'foo@bar.com',
					'required'  => false,
				],
			'message'       =>
				[
					'id'        => 'message',
					'type'      => 'textarea',
					'title'     => 'Message',
					'value'     => 'Some message',
					'raw_value' => 'Some message',
					'required'  => false,
				],
			'field_014ea7c' =>
				[
					'id'        => 'field_014ea7c',
					'type'      => 'hcaptcha',
					'title'     => '',
					'value'     => '',
					'raw_value' => '',
					'required'  => false,
				],
		];
		$field         = current( $fields );
		$sent_data     = [
			'name'    => 'John Doe',
			'email'   => 'foo@bar.com',
			'message' => 'Some message',
		];

		$hcaptcha_response = 'some response';
		$this->prepare_verify_request( $hcaptcha_response, false );
		$this->prepare_widget_id( $form_settings['id'] );

		$record = Mockery::mock( Form_Record::class );
		$record->shouldReceive( 'get' )->with( 'form_settings' )->once()->andReturn( $form_settings );
		$record->shouldReceive( 'get' )->with( 'sent_data' )->once()->andReturn( $sent_data );
		$record->shouldReceive( 'get' )->with( 'fields' )->once()->andReturn( $fields );
		$record->shouldReceive( 'get_field' )->with( [ 'type' => 'hcaptcha' ] )->once()->andReturn( $fields );
		$record->shouldReceive( 'remove_field' )->never();

		$ajax_handler = Mockery::mock( Ajax_Handler::class );
		$ajax_handler->shouldReceive( 'add_error' )->with( $field['id'], 'The hCaptcha is invalid.' )->once();

		$subject = new HCaptchaHandler();
		$subject->validation( $record, $ajax_handler );
	}

	/**
	 * Test validation with empty hCaptcha.
	 */
	public function test_validation_with_empty_captcha(): void {
		$form_settings = [
			'id' => '23',
		];
		$fields        = [
			'name'          =>
				[
					'id'        => 'name',
					'type'      => 'text',
					'title'     => 'Name',
					'value'     => 'John Doe',
					'raw_value' => 'John Doe',
					'required'  => false,
				],
			'email'         =>
				[
					'id'        => 'email',
					'type'      => 'email',
					'title'     => 'Email',
					'value'     => 'foo@bar.com',
					'raw_value' => 'foo@bar.com',
					'required'  => false,
				],
			'message'       =>
				[
					'id'        => 'message',
					'type'      => 'textarea',
					'title'     => 'Message',
					'value'     => 'Some message',
					'raw_value' => 'Some message',
					'required'  => false,
				],
			'field_014ea7c' =>
				[
					'id'        => 'field_014ea7c',
					'type'      => 'hcaptcha',
					'title'     => '',
					'value'     => '',
					'raw_value' => '',
					'required'  => false,
				],
		];
		$field         = current( $fields );
		$sent_data     = [
			'name'    => 'John Doe',
			'email'   => 'foo@bar.com',
			'message' => 'Some message',
		];

		$hcaptcha_response = 'some response';
		$this->prepare_verify_request( $hcaptcha_response, null );
		$this->prepare_widget_id( $form_settings['id'] );

		$record = Mockery::mock( Form_Record::class );
		$record->shouldReceive( 'get' )->with( 'form_settings' )->once()->andReturn( $form_settings );
		$record->shouldReceive( 'get' )->with( 'sent_data' )->once()->andReturn( $sent_data );
		$record->shouldReceive( 'get' )->with( 'fields' )->once()->andReturn( $fields );
		$record->shouldReceive( 'get_field' )->with( [ 'type' => 'hcaptcha' ] )->once()->andReturn( $fields );
		$record->shouldReceive( 'remove_field' )->never();

		$ajax_handler = Mockery::mock( Ajax_Handler::class );
		$ajax_handler->shouldReceive( 'add_error' )->with( $field['id'], 'The hCaptcha is invalid.' )->once();

		$subject = new HCaptchaHandler();
		$subject->validation( $record, $ajax_handler );
	}

	/**
	 * Test validation with bad hCaptcha widget id.
	 */
	public function test_validation_bad_widget_id(): void {
		$form_settings = [
			'id' => '23',
		];
		$fields        = [
			'name'          =>
				[
					'id'        => 'name',
					'type'      => 'text',
					'title'     => 'Name',
					'value'     => 'John Doe',
					'raw_value' => 'John Doe',
					'required'  => false,
				],
			'email'         =>
				[
					'id'        => 'email',
					'type'      => 'email',
					'title'     => 'Email',
					'value'     => 'foo@bar.com',
					'raw_value' => 'foo@bar.com',
					'required'  => false,
				],
			'message'       =>
				[
					'id'        => 'message',
					'type'      => 'textarea',
					'title'     => 'Message',
					'value'     => 'Some message',
					'raw_value' => 'Some message',
					'required'  => false,
				],
			'field_014ea7c' =>
				[
					'id'        => 'field_014ea7c',
					'type'      => 'hcaptcha',
					'title'     => '',
					'value'     => '',
					'raw_value' => '',
					'required'  => false,
				],
		];
		$field         = current( $fields );
		$sent_data     = [
			'name'    => 'John Doe',
			'email'   => 'foo@bar.com',
			'message' => 'Some message',
		];

		$hcaptcha_response = 'some response';
		$this->prepare_verify_request( $hcaptcha_response );
		$this->prepare_widget_id(
			$form_settings['id'],
			[
				'source'  => [ 'WordPress' ],
				'form_id' => $form_settings['id'],
			]
		);

		$record = Mockery::mock( Form_Record::class );
		$record->shouldReceive( 'get' )->with( 'form_settings' )->once()->andReturn( $form_settings );
		$record->shouldReceive( 'get' )->with( 'sent_data' )->once()->andReturn( $sent_data );
		$record->shouldReceive( 'get' )->with( 'fields' )->once()->andReturn( $fields );
		$record->shouldReceive( 'get_field' )->with( [ 'type' => 'hcaptcha' ] )->once()->andReturn( $fields );
		$record->shouldReceive( 'remove_field' )->never();

		$ajax_handler = Mockery::mock( Ajax_Handler::class );
		$ajax_handler->shouldReceive( 'add_error' )->with( $field['id'], 'Bad hCaptcha signature!' )->once();

		$subject = new HCaptchaHandler();
		$subject->validation( $record, $ajax_handler );
	}

	/**
	 * Test render_field.
	 *
	 * @param array $raw_data Widget raw data.
	 *
	 * @dataProvider dp_test_render_field
	 */
	public function test_render_field( array $raw_data ): void {
		$site_key = General::MODE_TEST_PUBLISHER_SITE_KEY;
		$theme    = 'some theme';
		$size     = 'some size';

		update_option(
			'hcaptcha_settings',
			[
				'site_key' => $site_key,
				'theme'    => $theme,
				'size'     => $size,
			]
		);

		hcaptcha()->init_hooks();

		$item['custom_id'] = '_014ea7c';
		$item_index        = 5;
		$render_attributes = [
			'hcaptcha' . $item_index => [
				'class'        => 'elementor-hcaptcha',
				'data-sitekey' => $site_key,
				'data-theme'   => $theme,
				'data-size'    => $size,
			],
		];
		$form_id           = '687b087';
		$args              = [
			'size'    => $size,
			'id'      => [
				'source'  => [ 'elementor-pro/elementor-pro.php' ],
				'form_id' => $form_id,
			],
			'sitekey' => $site_key,
			'theme'   => $theme,
		];
		$expected          =
			'<div class="elementor-field" id="form-field-_014ea7c"><div class="elementor-hcaptcha">' .
			$this->get_hcap_form( $args ) .
			'</div></div>';

		$widget = Mockery::mock( Widget_Base::class );
		$widget->shouldReceive( 'add_render_attribute' )->with( $render_attributes )->once();
		$widget->shouldReceive( 'get_raw_data' )->with()->andReturn( $raw_data );
		$widget->shouldReceive( 'get_id' )->with()->once()->andReturn( $form_id );

		$subject = new HCaptchaHandler();

		ob_start();
		$subject->render_field( $item, $item_index, $widget );
		self::assertSame( $expected, ob_get_clean() );
	}

	/**
	 * Test render_field() with built-in form interaction.
	 */
	public function test_render_field_with_form_interaction(): void {
		update_option(
			'hcaptcha_settings',
			[ 'site_key' => General::MODE_TEST_PUBLISHER_SITE_KEY ]
		);

		hcaptcha()->init_hooks();

		$item['custom_id'] = '_014ea7c';
		$item_index        = 5;
		$form_id           = '687b087';
		$widget            = Mockery::mock( Widget_Base::class );

		$widget->shouldReceive( 'add_render_attribute' )->once();
		$widget->shouldReceive( 'get_id' )->once()->andReturn( $form_id );

		$subject = new HCaptchaHandler();
		$level   = ob_get_level();

		add_filter( 'hcap_delay_api_event', '__return_true' );

		try {
			ob_start();
			$subject->render_field( $item, $item_index, $widget );
			$actual = (string) ob_get_clean();
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}

			remove_filter( 'hcap_delay_api_event', '__return_true' );
		}

		self::assertStringContainsString(
			'class="h-captcha hcaptcha-api-delayed"',
			$actual
		);
	}

	/**
	 * Data provider for test_render_field().
	 *
	 * @return array
	 */
	public function dp_test_render_field(): array {
		return [
			'custom form id is ignored'        => [
				[
					'settings' => [
						'form_id'   => 'test_form',
						'form_name' => 'New Form',
					],
				],
			],
			'form name without custom form id' => [
				[
					'settings' => [
						'form_name' => 'New Form',
					],
				],
			],
		];
	}

	/**
	 * Test add_field_type().
	 */
	public function test_add_field_type(): void {
		$field_types = [
			'text'      => 'text',
			'recaptcha' => 'reCaptcha',
		];
		$expected    = [
			'text'      => 'text',
			'hcaptcha'  => 'hCaptcha',
			'recaptcha' => 'reCaptcha',
		];

		$subject = new HCaptchaHandler();

		self::assertSame( $expected, $subject->add_field_type( $field_types ) );
	}

	/**
	 * Test modify_controls().
	 */
	public function test_modify_controls(): void {
		$args = [];

		$control_id  = 'form_fields';
		$unique_name = 'form';

		$control_data = [
			'type'        => 'form-fields-repeater',
			'tab'         => 'content',
			'section'     => 'section_form_fields',
			'fields'      =>
				[
					'_id'      =>
						[
							'type'    => 'hidden',
							'tab'     => 'content',
							'name'    => '_id',
							'default' => '',
						],
					'required' =>
						[
							'type'         => 'switcher',
							'tab'          => 'content',
							'label'        => 'Required',
							'return_value' => 'true',
							'default'      => '',
							'conditions'   =>
								[
									'terms' =>
										[
											[
												'name'     => 'field_type',
												'operator' => '!in',
												'value'    =>
													[
														'checkbox',
														'recaptcha',
														'recaptcha_v3',
														'hidden',
														'html',
														'step',
													],
											],
											[
												'name'     => 'field_type',
												'operator' => '!in',
												'value'    =>
													[ 'honeypot' ],
											],
										],
								],
							'tabs_wrapper' => 'form_fields_tabs',
							'inner_tab'    => 'form_fields_content_tab',
							'name'         => 'required',
						],
					'width'    =>
						[
							'type'          => 'select',
							'tab'           => 'content',
							'label'         => 'Column Width',
							'options'       =>
								[
									''  => 'Default',
									100 => '100%',
									80  => '80%',
									75  => '75%',
									70  => '70%',
									66  => '66%',
									60  => '60%',
									50  => '50%',
									40  => '40%',
									33  => '33%',
									30  => '30%',
									25  => '25%',
									20  => '20%',
								],
							'conditions'    =>
								[
									'terms' =>
										[
											[
												'name'     => 'field_type',
												'operator' => '!in',
												'value'    =>
													[ 'hidden', 'recaptcha', 'recaptcha_v3', 'step' ],
											],
											[
												'name'     => 'field_type',
												'operator' => '!in',
												'value'    =>
													[ 'honeypot' ],
											],
										],
								],
							'responsive'    => [],
							'is_responsive' => true,
							'parent'        => null,
							'default'       => '100',
							'tabs_wrapper'  => 'form_fields_tabs',
							'inner_tab'     => 'form_fields_content_tab',
							'name'          => 'width',
						],
				],
			'title_field' => '{{{ field_label }}}',
			'name'        => 'form_fields',
		];

		$expected = [
			'type'        => 'form-fields-repeater',
			'tab'         => 'content',
			'section'     => 'section_form_fields',
			'fields'      =>
				[
					'_id'      =>
						[
							'type'    => 'hidden',
							'tab'     => 'content',
							'name'    => '_id',
							'default' => '',
						],
					'required' =>
						[
							'type'         => 'switcher',
							'tab'          => 'content',
							'label'        => 'Required',
							'return_value' => 'true',
							'default'      => '',
							'conditions'   =>
								[
									'terms' =>
										[
											[
												'name'     => 'field_type',
												'operator' => '!in',
												'value'    =>
													[
														'checkbox',
														'recaptcha',
														'recaptcha_v3',
														'hidden',
														'html',
														'step',
													],
											],
											[
												'name'     => 'field_type',
												'operator' => '!in',
												'value'    =>
													[ 'honeypot' ],
											],
											[
												'name'     => 'field_type',
												'operator' => '!in',
												'value'    => [ 'hcaptcha' ],
											],
										],
								],
							'tabs_wrapper' => 'form_fields_tabs',
							'inner_tab'    => 'form_fields_content_tab',
							'name'         => 'required',
						],
					'width'    =>
						[
							'type'          => 'select',
							'tab'           => 'content',
							'label'         => 'Column Width',
							'options'       =>
								[
									''  => 'Default',
									100 => '100%',
									80  => '80%',
									75  => '75%',
									70  => '70%',
									66  => '66%',
									60  => '60%',
									50  => '50%',
									40  => '40%',
									33  => '33%',
									30  => '30%',
									25  => '25%',
									20  => '20%',
								],
							'conditions'    =>
								[
									'terms' =>
										[
											[
												'name'     => 'field_type',
												'operator' => '!in',
												'value'    =>
													[ 'hidden', 'recaptcha', 'recaptcha_v3', 'step' ],
											],
											[
												'name'     => 'field_type',
												'operator' => '!in',
												'value'    =>
													[ 'honeypot' ],
											],
											[
												'name'     => 'field_type',
												'operator' => '!in',
												'value'    => [ 'hcaptcha' ],
											],
										],
								],
							'responsive'    => [],
							'is_responsive' => true,
							'parent'        => null,
							'default'       => '100',
							'tabs_wrapper'  => 'form_fields_tabs',
							'inner_tab'     => 'form_fields_content_tab',
							'name'          => 'width',
						],
				],
			'title_field' => '{{{ field_label }}}',
			'name'        => 'form_fields',
		];

		$controls_stack = Mockery::mock( Controls_Stack::class );
		$controls_stack->shouldReceive( 'get_unique_name' )->andReturn( $unique_name )->once();

		$controls_manager = Mockery::mock( Controls_Manager::class );
		$controls_manager->shouldReceive( 'get_control_from_stack' )->with( $unique_name, $control_id )->once()
			->andReturn( $control_data );
		$controls_manager->shouldReceive( 'update_control_in_stack' )
			->with( $controls_stack, $control_id, $expected, [ 'recursive' => true ] )->once()
			->andReturn( $control_data );

		$plugin = Plugin::instance();

		$original_controls_manager = $plugin->controls_manager;
		$plugin::$instance         = $plugin;
		$plugin->controls_manager  = $controls_manager;

		try {
			$subject = new HCaptchaHandler();
			$subject->modify_controls( $controls_stack, $args );
		} finally {
			$plugin->controls_manager = $original_controls_manager;
		}
	}

	/**
	 * Test filter_field_item().
	 */
	public function test_filter_field_item(): void {
		$text_item = [
			'field_type'  => 'text',
			'field_label' => true,
		];

		$hcaptcha_item = [
			'field_type'  => 'hcaptcha',
			'field_label' => true,
		];

		$subject = new HCaptchaHandler();
		self::assertTrue( $subject->filter_field_item( $text_item )['field_label'] );
		self::assertFalse( $subject->filter_field_item( $hcaptcha_item )['field_label'] );
	}

	/**
	 * Test elementor_content().
	 *
	 * @return void
	 */
	public function test_elementor_content(): void {
		$subject = new HCaptchaHandler();

		// Some content.
		$subject->elementor_content( 'some content' );

		self::assertFalse( apply_filters( 'hcap_print_hcaptcha_scripts', false ) );

		// Content with hCaptcha.
		$subject->elementor_content( 'some content <h-captcha ...' );

		self::assertTrue( apply_filters( 'hcap_print_hcaptcha_scripts', false ) );
	}

	/**
	 * Test print_footer_scripts().
	 *
	 * @return void
	 */
	public function test_print_footer_scripts(): void {
		$subject = new HCaptchaHandler();

		wp_register_script( HCaptchaHandler::HANDLE, '', [], HCAPTCHA_VERSION, true );

		// form_shown is false by default, script should not be enqueued.
		$subject->print_footer_scripts();

		self::assertFalse( wp_script_is( HCaptchaHandler::HANDLE ) );

		// Set form_shown to true by processing content with hCaptcha.
		$subject->elementor_content( 'some content <h-captcha ...' );
		$subject->print_footer_scripts();

		self::assertTrue( wp_script_is( HCaptchaHandler::HANDLE ) );
	}

	/**
	 * Test print_inline_styles().
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	public function test_print_inline_styles(): void {
		FunctionMocker::replace(
			'defined',
			static function ( $constant_name ) {
				return 'SCRIPT_DEBUG' === $constant_name;
			}
		);

		FunctionMocker::replace(
			'constant',
			static function ( $name ) {
				return 'SCRIPT_DEBUG' === $name;
			}
		);

		$expected = <<<'CSS'
	.elementor-field-type-hcaptcha .elementor-field {
		background: transparent !important;
	}

	.elementor-field-type-hcaptcha .h-captcha,
	.hcaptcha-atomic-form .h-captcha {
		margin-bottom: unset;
	}
CSS;
		$expected = "<style>\n$expected\n</style>\n";

		$subject = new HCaptchaHandler();

		ob_start();

		$subject->print_inline_styles();

		self::assertSame( $expected, ob_get_clean() );
	}

	/**
	 * Prepare test_init().
	 *
	 * @param bool $is_enabled The field is enabled.
	 * @param bool $is_admin   Admin mode.
	 * @param bool $is_preview Elementor preview page.
	 *
	 * @return void
	 */
	protected function prepare_test_init( bool $is_enabled, bool $is_admin, bool $is_preview ): void {
		if ( $is_enabled ) {
			$site_key = General::MODE_TEST_PUBLISHER_SITE_KEY;

			// phpcs:ignore Generic.Strings.UnnecessaryStringConcat.Found
			$secret_key = General::MODE_TEST_SECRET_KEY;
		} else {
			$site_key   = '';
			$secret_key = '';
		}

		add_filter(
			'hcap_site_key',
			static function () use ( $site_key ) {
				return $site_key;
			}
		);
		add_filter(
			'hcap_secret_key',
			static function () use ( $secret_key ) {
				return $secret_key;
			}
		);

		if ( $is_admin ) {
			set_current_screen( 'some' );
		}

		if ( $is_preview ) {
			$_GET['elementor-preview'] = 123;
		}
	}

	/**
	 * Prepare hCaptcha widget id.
	 *
	 * @param string|int $form_id Form id.
	 * @param array      $id      Widget id.
	 *
	 * @return void
	 */
	private function prepare_widget_id( $form_id, array $id = [] ): void {
		$id = $id ?: [
			'source'  => [ 'elementor-pro/elementor-pro.php' ],
			'form_id' => $form_id,
		];

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $id );
	}
	/**
	 * Apply email policy to native sanitized custom email fields.
	 *
	 * @param bool $blocked Whether the trusted email is disposable.
	 * @dataProvider dp_sec063_email_policy
	 */
	public function test_sec063_typed_email_policy( bool $blocked ): void {
		$this->prepare_verify_request( 'sec063-challenge' );
		$this->prepare_widget_id( 'form-1' );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		set_transient( 'hcaptcha_disposable_email_blocklist', [ 'sec063-disposable.test' => true ] );
		$record = Mockery::mock( Form_Record::class );
		$record->shouldReceive( 'get' )->with( 'form_settings' )->andReturn( [ 'id' => 'form-1' ] );
		$record->shouldReceive( 'get' )->with( 'sent_data' )->andReturn(
			[
				'billing_address' => $blocked ? 'person@sec063-disposable.test' : 'person@example.com',
				'second_address'  => 'reader@example.com',
				'email'           => 'spoof@sec063-disposable.test',
			]
		);
		$record->shouldReceive( 'get' )->with( 'fields' )->andReturn(
			[
				[
					'id'          => 'billing_address',
					'type'        => 'email',
					'field_label' => 'Payment contact',
					'value'       => $blocked ? 'person@sec063-disposable.test' : 'person@example.com',
				],
				[
					'id'    => 'second_address',
					'type'  => 'email',
					'value' => 'reader@example.com',
				],
				[
					'id'    => 'email',
					'type'  => 'text',
					'value' => 'spoof@sec063-disposable.test',
				],
			]
		);
		$subject = new HCaptchaHandler();
		$entry   = $this->set_method_accessibility( $subject, 'get_entry' )->invoke( $subject, $record );

		self::assertSame( $blocked ? 'Please use a permanent email address.' : null, API::verify_request( null, $entry ) );
	}
	/**
	 * Exercise both policy rejection and permanent address acceptance.
	 *
	 * @return array
	 */
	public function dp_sec063_email_policy(): array {
		return [
			'disposable' => [ true ],
			'permanent'  => [ false ],
		];
	}

	/**
	 * Suppress a competing field only in a form with our hCaptcha field.
	 */
	public function test_hide_other_captcha_item(): void {
		$subject = new HCaptchaHandler();
		$item    = [
			'field_type'  => 'recaptcha',
			'field_label' => 'Captcha',
		];
		$widget  = Mockery::mock( Widget_Base::class );
		$widget->shouldReceive( 'get_settings_for_display' )->with( 'form_fields' )->twice()
			->andReturn( [ $item ], [ $item, [ 'field_type' => 'hcaptcha' ] ] );
		$widget->shouldReceive( 'add_render_attribute' )->once()->with( 'field-group3', 'style', 'display: none;' );

		self::assertSame( $item, $subject->hide_other_captcha_item( $item, 0, $widget ) );

		self::assertSame(
			[
				'field_type'  => 'hcap-disabled-native-captcha',
				'field_label' => false,
			],
			$subject->hide_other_captcha_item( $item, 3, $widget )
		);
	}

	/**
	 * Field settings returned as null by another filter pass through.
	 */
	public function test_hide_other_captcha_item_accepts_null(): void {
		self::assertSame( [], ( new HCaptchaHandler() )->hide_other_captcha_item( null, 0, null ) );
	}

	/**
	 * Native reCAPTCHA validation is removed from a submitted hCaptcha form.
	 */
	public function test_skip_other_captcha_validation(): void {
		$handler = FormsModule::instance()->get_component( 'recaptcha' );
		self::assertNotNull( $handler );
		add_action( 'elementor_pro/forms/validation', [ $handler, 'validation' ], 10, 2 );

		$record = Mockery::mock( Form_Record::class );
		$record->shouldReceive( 'get_field' )->with( [ 'type' => 'hcaptcha' ] )->andReturn( [ [ 'id' => 'captcha' ] ] );

		( new HCaptchaHandler() )->skip_other_captcha_validation( $record, null );

		self::assertFalse( has_action( 'elementor_pro/forms/validation', [ $handler, 'validation' ] ) );
	}
}
