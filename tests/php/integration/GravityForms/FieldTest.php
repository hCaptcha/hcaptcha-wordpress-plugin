<?php
/**
 * FormTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpLanguageLevelInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\GravityForms;

use GF_Field;
use GFAPI;
use GFForms;
use HCaptcha\GravityForms\Field;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;

/**
 * Test GravityForms Field class.
 *
 * @group gravityforms
 */
class FieldTest extends HCaptchaPluginWPTestCase {

	/**
	 * Plugin relative path.
	 *
	 * @var string
	 */
	protected static $plugin = 'gravityforms/gravityforms.php';

	/**
	 * Hooks to replay after loading the plugin.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [
		'plugins_loaded',
	];

	/**
	 * Whether the live Gravity Forms schema was prepared.
	 *
	 * @var bool
	 */
	private static bool $schema_ready = false;

	/**
	 * Set up the live Gravity Forms database schema.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function setUp(): void {
		parent::setUp();

		// The WP test transaction rolls these options back after every test.
		update_option( 'gf_db_version', GFForms::$version, false );
		update_option( 'rg_form_version', GFForms::$version, false );

		if ( ! self::$schema_ready ) {
			gf_upgrade()->upgrade_schema();
			self::$schema_ready = true;
		}
	}

	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		unset( $_POST['action'], $_POST['field'], $_GET['id'], $_REQUEST['id'] );
		parent::tearDown();
	}

	/**
	 * Test constructor, init, and init_hooks.
	 *
	 * @param bool $mode_embed Embed mode.
	 *
	 * @dataProvider dp_test_constructor_init_and_init_hooks
	 */
	public function test_constructor_init_and_init_hooks( bool $mode_embed ): void {
		if ( $mode_embed ) {
			update_option( 'hcaptcha_settings', [ 'gravity_status' => [ 'embed' ] ] );
		} else {
			update_option( 'hcaptcha_settings', [ 'gravity_status' => [] ] );
		}

		hcaptcha()->init_hooks();

		$subject = new Field();

		if ( $mode_embed ) {
			self::assertSame( 10, has_filter( 'gform_field_groups_form_editor', [ $subject, 'add_to_field_groups' ] ) );
			self::assertSame( 10, has_filter( 'gform_duplicate_field_link', [ $subject, 'disable_duplication' ] ) );
			self::assertSame(
				10,
				has_action(
					'admin_print_footer_scripts-' . Field::EDITOR_SCREEN_ID,
					[ $subject, 'enqueue_admin_script' ]
				)
			);
			self::assertSame(
				9,
				has_action(
					'admin_print_footer_scripts',
					[ $subject, 'enqueue_settings_script' ]
				)
			);
			self::assertSame( 0, has_filter( 'hcap_print_hcaptcha_scripts', [ $subject, 'print_hcaptcha_scripts' ] ) );
		} else {
			self::assertFalse( has_filter( 'gform_field_groups_form_editor', [ $subject, 'add_to_field_groups' ] ) );
			self::assertFalse( has_filter( 'gform_duplicate_field_link', [ $subject, 'disable_duplication' ] ) );
			self::assertFalse(
				has_action(
					'admin_print_footer_scripts-' . Field::EDITOR_SCREEN_ID,
					[ $subject, 'enqueue_admin_script' ]
				)
			);
			self::assertFalse(
				has_action(
					'admin_print_footer_scripts',
					[ $subject, 'enqueue_settings_script' ]
				)
			);
			self::assertFalse( has_filter( 'hcap_print_hcaptcha_scripts', [ $subject, 'print_hcaptcha_scripts' ] ) );
		}
	}

	/**
	 * Data provider for test_constructor_init_and_init_hooks().
	 *
	 * @return array
	 */
	public function dp_test_constructor_init_and_init_hooks(): array {
		return [
			[ true ],
			[ false ],
		];
	}

	/**
	 * Test add_to_field_groups().
	 *
	 * @return void
	 */
	public function test_add_to_field_groups(): void {
		$field_groups = [
			'advanced_fields' => [
				'fields' => [
					[
						'data-type' => 'fileupload',
						'value'     => 'File Upload',
					],
					[
						'data-type' => 'captcha',
						'value'     => 'CAPTCHA',
					],
					[
						'data-type' => 'list',
						'value'     => 'List',
					],
				],
			],
		];
		$expected     = [
			'advanced_fields' => [
				'fields' => [
					[
						'data-type' => 'fileupload',
						'value'     => 'File Upload',
					],
					[
						'data-type' => 'hcaptcha',
						'value'     => 'hCaptcha',
					],
					[
						'data-type' => 'captcha',
						'value'     => 'CAPTCHA',
					],
					[
						'data-type' => 'list',
						'value'     => 'List',
					],
				],
			],
		];

		$subject = new Field();

		self::assertSame( [], $subject->add_to_field_groups( [] ) );
		self::assertSame( $expected, $subject->add_to_field_groups( $field_groups ) );
	}

	/**
	 * Test get_form_editor_field_title().
	 *
	 * @return void
	 */
	public function test_get_form_editor_field_title(): void {
		$subject = new Field();

		self::assertSame( 'hCaptcha', $subject->get_form_editor_field_title() );
	}

	/**
	 * Test get_form_editor_field_description().
	 *
	 * @return void
	 */
	public function test_get_form_editor_field_description(): void {
		$expected =
			'Adds a hCaptcha field to your form to help protect your website from spam and bot abuse.' .
			' ' .
			'hCaptcha settings must be modified on the hCaptcha plugin General settings page.';

		$subject = new Field();

		self::assertSame( $expected, $subject->get_form_editor_field_description() );
	}

	/**
	 * Test get_form_editor_field_icon().
	 *
	 * @return void
	 */
	public function test_get_form_editor_field_icon(): void {
		$expected = HCAPTCHA_URL . '/assets/images/hcaptcha-icon-black-and-white.svg';

		$subject = new Field();

		self::assertSame( $expected, $subject->get_form_editor_field_icon() );
	}

	/**
	 * Test get_form_editor_field_settings().
	 *
	 * @return void
	 */
	public function test_get_form_editor_field_settings(): void {
		$expected = [
			'label_placement_setting',
			'description_setting',
			'css_class_setting',
		];

		$subject = new Field();

		self::assertSame( $expected, $subject->get_form_editor_field_settings() );
	}

	/**
	 * Test get_field_input().
	 *
	 * @return void
	 */
	public function test_get_field_input(): void {
		$form_id = 23;
		$form    = [
			'id' => $form_id,
		];

		$subject = new Field();
		$output  = $subject->get_field_input( $form );

		self::assertStringContainsString( 'class="h-captcha"', $output );
		self::assertStringContainsString( 'id="input_' . $form_id . '_0"', $output );
		self::assertStringContainsString( 'data-tabindex="', $output );
		self::assertStringContainsString( 'gravity_forms_nonce', $output );
		self::assertStringNotContainsString( 'name="_wp_http_referer"', $output );
	}

	/**
	 * Explicit zero must override the default tab order.
	 */
	public function test_filtered_tabindex(): void {
		$filter = static fn( $params ) => array_merge( $params, [ 'tabindex' => 0 ] );
		add_filter( 'hcap_widget_params', $filter );

		try {
			$output = ( new Field() )->get_field_input( [ 'id' => 23 ] );

			self::assertSame( 1, substr_count( $output, 'data-tabindex=' ) );
			self::assertStringContainsString( 'data-tabindex="0"', $output );
		} finally {
			remove_filter( 'hcap_widget_params', $filter );
		}
	}

	/**
	 * Test disable_duplication().
	 *
	 * @return void
	 * @noinspection PhpDynamicFieldDeclarationInspection
	 */
	public function test_disable_duplication(): void {
		$duplicate_field_link = '#some-link';
		$field_id             = 55;

		$subject = new Field();

		// Wrong action, wrong link.
		self::assertSame( $duplicate_field_link, $subject->disable_duplication( $duplicate_field_link ) );

		// Action is rg_add_field, no field type.
		$_POST['action'] = 'rg_add_field';
		$_POST['field']  = '{}';

		self::assertSame( $duplicate_field_link, $subject->disable_duplication( $duplicate_field_link ) );

		// Invalid field JSON is treated as a field without a type.
		$_POST['field'] = '{invalid';
		self::assertSame( $duplicate_field_link, $subject->disable_duplication( $duplicate_field_link ) );

		// Action is rg_add_field, field type is hcaptcha.
		$_POST['action'] = 'rg_add_field';
		$_POST['field']  = '{"type":"hcaptcha"}';

		self::assertSame( '', $subject->disable_duplication( $duplicate_field_link ) );

		// Action is not rg_add_field, wrong link.
		$_POST['action'] = 'some';
		$_POST['field']  = '{}';

		self::assertSame( $duplicate_field_link, $subject->disable_duplication( $duplicate_field_link ) );

		// Action is not rg_add_field, proper link, no field type.
		$duplicate_field_link = "<a href='#' id='gfield_duplicate_$field_id'>some text</a>";
		$field                = new GF_Field();
		$field->id            = $field_id;
		$field->type          = 'text';
		$form_id              = GFAPI::add_form(
			[
				'title'  => 'Duplication test form',
				'fields' => [ $field ],
			]
		);

		self::assertIsInt( $form_id );

		$_GET['id']     = $form_id;
		$_REQUEST['id'] = $form_id;

		self::assertSame( $duplicate_field_link, $subject->disable_duplication( $duplicate_field_link ) );

		// Action is not rg_add_field, proper link, field type is hcaptcha.
		$hcaptcha_field     = new Field();
		$hcaptcha_field->id = $field_id;
		$form_id            = GFAPI::add_form(
			[
				'title'  => 'hCaptcha duplication test form',
				'fields' => [ $hcaptcha_field ],
			]
		);

		self::assertIsInt( $form_id );

		$_GET['id']     = $form_id;
		$_REQUEST['id'] = $form_id;

		self::assertSame( '', $subject->disable_duplication( $duplicate_field_link ) );
	}

	/**
	 * Test enqueue_admin_script().
	 *
	 * @return void
	 * @noinspection JsonEncodingApiUsageInspection
	 */
	public function test_enqueue_admin_script(): void {
		$params = [
			'onlyOne'           => 'Only one hCaptcha field can be added to the form.',
			'OKBtnText'         => 'OK',
			'noticeLabel'       => 'hCaptcha plugin is active',
			'noticeDescription' => 'When hCaptcha plugin is active and integration is on, hCaptcha settings must be modified on the <a href="http://test.test/wp-admin/options-general.php?page=hcaptcha&tab=general" target="_blank">General settings page</a>.',
		];

		$expected_extra = [
			'group' => 1,
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			'data'  => 'var HCaptchaGravityFormsObject = ' . json_encode( $params, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ';',
		];

		self::assertFalse( wp_script_is( Field::ADMIN_HANDLE ) );

		$subject = new Field();

		$subject->enqueue_admin_script();

		self::assertTrue( wp_script_is( Field::ADMIN_HANDLE ) );

		$script = wp_scripts()->registered[ Field::DIALOG_HANDLE ];
		self::assertSame( HCAPTCHA_URL . '/assets/js/kagg-dialog.min.js', $script->src );
		self::assertSame( [], $script->deps );
		self::assertSame( HCAPTCHA_VERSION, $script->ver );
		self::assertSame( [ 'group' => 1 ], $script->extra );

		$style = wp_styles()->registered[ Field::DIALOG_HANDLE ];
		self::assertSame( HCAPTCHA_URL . '/assets/css/kagg-dialog.min.css', $style->src );
		self::assertSame( [], $style->deps );
		self::assertSame( HCAPTCHA_VERSION, $style->ver );

		$script = wp_scripts()->registered[ Field::ADMIN_HANDLE ];
		self::assertSame( HCAPTCHA_URL . '/assets/js/admin-gravity-forms.min.js', $script->src );
		self::assertSame( [ 'jquery', 'hcaptcha', Field::DIALOG_HANDLE ], $script->deps );
		self::assertSame( HCAPTCHA_VERSION, $script->ver );
		self::assertSame( $expected_extra, $script->extra );

		$style = wp_styles()->registered[ Field::ADMIN_HANDLE ];
		self::assertSame( HCAPTCHA_URL . '/assets/css/admin-gravity-forms.min.css', $style->src );
		self::assertSame( [], $style->deps );
		self::assertSame( HCAPTCHA_VERSION, $style->ver );
	}

	/**
	 * Gravity Forms settings must work without the frontend hCaptcha script.
	 */
	public function test_settings_without_widget(): void {
		set_current_screen( 'formulare_page_gf_settings' );
		wp_dequeue_script( Field::ADMIN_HANDLE );
		wp_deregister_script( Field::ADMIN_HANDLE );
		wp_deregister_script( 'hcaptcha' );
		( new Field() )->enqueue_settings_script();

		$scripts = wp_scripts();
		self::assertSame( [ 'jquery', Field::DIALOG_HANDLE ], $scripts->registered[ Field::ADMIN_HANDLE ]->deps );
		$scripts->all_deps( [ Field::ADMIN_HANDLE ] );
		self::assertContains( Field::ADMIN_HANDLE, $scripts->to_do );
	}

	/**
	 * Test print_hcaptcha_scripts().
	 *
	 * @return void
	 */
	public function test_print_hcaptcha_scripts(): void {
		$subject = new Field();

		self::assertFalse( $subject->print_hcaptcha_scripts( false ) );
		self::assertTrue( $subject->print_hcaptcha_scripts( true ) );

		set_current_screen( Field::EDITOR_SCREEN_ID );

		self::assertTrue( $subject->print_hcaptcha_scripts( false ) );
		self::assertTrue( $subject->print_hcaptcha_scripts( true ) );
	}
}
