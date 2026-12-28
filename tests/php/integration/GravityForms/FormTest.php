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

use DOMDocument;
use DOMXPath;
use GF_Field;
use GFAPI;
use GFFormDisplay;
use GFForms;
use GFFormsModel;
use GP_Field_Nested_Form;
use HCaptcha\GravityForms\Base;
use HCaptcha\GravityForms\Field;
use HCaptcha\GravityForms\Form;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use ReflectionClass;
use ReflectionException;
use WP_Block_Type_Registry;

/**
 * Test GravityForms Form class.
 *
 * @group gravityforms
 */
class FormTest extends HCaptchaPluginWPTestCase {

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
	 * Test rendering through the live Gravity Forms API and frontend renderer.
	 *
	 * @noinspection PhpUndefinedFunctionInspection*/
	public function test_live_form_render(): void {
		$api_file = wp_normalize_path( ( new ReflectionClass( GFAPI::class ) )->getFileName() );

		self::assertTrue( is_plugin_active( static::$plugin ) );
		self::assertStringStartsWith( wp_normalize_path( WP_PLUGIN_DIR . '/gravityforms/' ), $api_file );

		$form_id = GFAPI::add_form(
			[
				'title'  => 'hCaptcha integration form',
				'fields' => [
					[
						'id'         => 1,
						'type'       => 'text',
						'label'      => 'Name',
						'isRequired' => true,
					],
				],
				'button' => [
					'type' => 'text',
					'text' => 'Submit',
				],
			]
		);

		self::assertIsInt( $form_id );

		update_option( 'hcaptcha_settings', [ 'gravity_status' => [ 'form' ] ] );
		hcaptcha()->init_hooks();
		new Form();

		$html = gravity_form( $form_id, false, false, false, null, false, 0, false );

		self::assertStringContainsString( 'gform_wrapper', $html );
		self::assertStringContainsString( "name='input_1'", $html );
		self::assertStringContainsString( 'class="h-captcha"', $html );
		self::assertStringContainsString( 'gravity_forms_nonce', $html );
		self::assertStringNotContainsString( 'name="_wp_http_referer"', $html );
	}

	/**
	 * A literal shortcode example must not suppress the automatic widget.
	 *
	 * @param string $location Submit button location.
	 * @param string $content  HTML field content.
	 *
	 * @dataProvider dp_shortcode_example
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_shortcode_example( string $location, string $content ): void {
		update_option( 'hcaptcha_settings', [ 'gravity_status' => [ 'form' ] ] );
		hcaptcha()->init_hooks();
		new Form();

		add_shortcode( 'hcaptcha', static fn() => HCaptcha::form() );

		$form_id = GFAPI::add_form(
			[
				'title'  => 'Shortcode example',
				'fields' => [
					[
						'id'      => 1,
						'type'    => 'html',
						'content' => $content,
					],
				],
				'button' => [
					'type'     => 'text',
					'location' => $location,
					'text'     => 'Submit',
				],
			]
		);

		self::assertIsInt( $form_id );

		$html = gravity_form( $form_id, false, false, false, null, false, 0, false );

		self::assertStringContainsString( '[hcaptcha]', $html );
		self::assertSame( 1, substr_count( $html, 'class="h-captcha"' ) );
	}

	/**
	 * Literal examples with and without a working shortcode in the same field.
	 *
	 * @return array
	 */
	public function dp_shortcode_example(): array {
		return [
			[ 'inline', '<code>[[hcaptcha]]</code>' ],
			[ 'bottom', '<code>[[hcaptcha]]</code>' ],
			[ 'bottom', '[[hcaptcha]] [hcaptcha size="compact"]' ],
		];
	}

	/**
	 * Embedded hCaptcha verification controls whether Gravity Forms saves a regular entry.
	 *
	 * @param string    $token   Widget response.
	 * @param bool|null $success Expected siteverify outcome, or null for a local rejection.
	 *
	 * @dataProvider dp_embedded_field_submission
	 */
	public function test_embedded_field_submission( string $token, ?bool $success ): void {
		wp_set_current_user( 0 );
		update_option( 'hcaptcha_settings', [ 'gravity_status' => [ 'embed' ] ] );
		hcaptcha()->init_hooks();
		new Form();
		new Field();

		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'gravityforms/form' ) ) {
			GFForms::init();
		}

		$form    = $this->create_verification_form();
		$form_id = (int) $form['id'];
		$html    = do_blocks( '<!-- wp:gravityforms/form {"formId":"' . $form_id . '","ajax":false} /-->' );
		self::assertSame( 1, preg_match( '/name="hcaptcha-widget-id"\s+value="([^"]+)"/', $html, $widget ) );
		self::assertSame( 1, preg_match( '/name="gravity_forms_nonce" value="([^"]+)"/', $html, $nonce ) );

		$this->prepare_verify_request( $token, $success );
		$_POST[ Base::NONCE ]                  = $nonce[1];
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $widget[1];

		$messages = [];
		add_action(
			'gform_pre_log_message',
			static function ( $plugin, $message ) use ( &$messages ) {
				if ( 'gravityforms' === $plugin && 0 === strpos( $message, 'hCaptcha:' ) ) {
					$messages[] = $message;
				}
			},
			10,
			2
		);

		$result = GFAPI::submit_form( $form_id, [ 'input_4' => 'visitor@example.org' ], [], 0, 1, GFFormDisplay::SUBMISSION_INITIATED_BY_WEBFORM );

		self::assertIsArray( $result );
		self::assertSame( true === $success, $result['is_valid'] );
		self::assertSame( $success, API::get_siteverify_response()['success'] ?? null );
		self::assertSame( true === $success ? 1 : 0, (int) GFAPI::count_entries( $form_id, [ 'status' => 'active' ] ) );
		self::assertContains(
			sprintf( 'hCaptcha: form %d, validation=%s, siteverify.success=%s', $form_id, $success ? 'passed' : 'failed', wp_json_encode( $success ) ),
			$messages
		);
	}

	/**
	 * Widget responses and their server-side outcomes.
	 *
	 * @return array
	 */
	public function dp_embedded_field_submission(): array {
		return [
			'empty response'    => [ '', null ],
			'rejected response' => [ 'test-response', false ],
			'verified response' => [ 'test-response', true ],
		];
	}

	/**
	 * Tear down the test.
	 */
	public function tearDown(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		unset(
			$GLOBALS['current_screen'],
			$_POST['input_3_3'],
			$_POST['input_3_6'],
			$_POST['input_4'],
			$_POST['input_5'],
			$_POST['gform_save'],
			$_POST['gform_submit'],
			$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ]
		);

		parent::tearDown();
	}

	/**
	 * Test constructor and init hooks.
	 *
	 * @param bool $mode_auto Auto mode.
	 *
	 * @dataProvider dp_test_constructor_and_init_hooks
	 */
	public function test_constructor_and_init_hooks( bool $mode_auto ): void {
		if ( $mode_auto ) {
			update_option( 'hcaptcha_settings', [ 'gravity_status' => [ 'form' ] ] );
		} else {
			update_option( 'hcaptcha_settings', [ 'gravity_status' => [] ] );
		}

		hcaptcha()->init_hooks();

		$subject = new Form();

		if ( $mode_auto ) {
			self::assertSame( 20, has_filter( 'gform_submit_button', [ $subject, 'add_hcaptcha' ] ) );
		} else {
			self::assertFalse( has_filter( 'gform_submit_button', [ $subject, 'add_hcaptcha' ] ) );
		}

		self::assertSame( 10, has_filter( 'gform_validation', [ $subject, 'verify' ] ) );
		self::assertSame( 10, has_filter( 'gform_form_validation_errors', [ $subject, 'form_validation_errors' ] ) );
		self::assertSame(
			10,
			has_filter( 'gform_form_validation_errors_markup', [ $subject, 'form_validation_errors_markup' ] )
		);
		self::assertSame( 20, has_action( 'wp_head', [ $subject, 'print_inline_styles' ] ) );
		self::assertSame( 9, has_action( 'wp_print_footer_scripts', [ $subject, 'enqueue_scripts' ] ) );
	}

	/**
	 * Gravity Forms removes native CAPTCHA fields only from hCaptcha-protected forms.
	 */
	public function test_remove_native_captcha_fields(): void {
		$subject = new Form();
		$native  = $this->get_gf_field( [ 'type' => 'captcha' ] );
		$text    = $this->get_gf_field( [ 'type' => 'text' ] );
		$ours    = $this->get_gf_field( [ 'type' => 'hcaptcha' ] );
		$form    = [ 'fields' => [ $native, $text ] ];

		self::assertSame( $form, $subject->remove_native_captcha_fields( $form ) );

		$this->set_protected_property( $subject, 'mode_auto', true );

		self::assertSame( [ $text ], $subject->remove_native_captcha_fields( $form )['fields'] );

		$this->set_protected_property( $subject, 'mode_auto', false );
		$this->set_protected_property( $subject, 'mode_embed', true );

		self::assertSame( $form, $subject->remove_native_captcha_fields( $form ) );
		self::assertSame( [ $text, $ours ], $subject->remove_native_captcha_fields( [ 'fields' => [ $native, $text, $ours ] ] )['fields'] );
	}

	/**
	 * Data provider for test_constructor_and_init_hooks().
	 *
	 * @return array
	 */
	public function dp_test_constructor_and_init_hooks(): array {
		return [
			'auto mode'   => [ true ],
			'manual mode' => [ false ],
		];
	}

	/**
	 * Test add_captcha().
	 *
	 * @param bool $is_admin Admin mode.
	 *
	 * @dataProvider dp_test_add_hcaptcha
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_add_hcaptcha( bool $is_admin ): void {
		$form_id = 23;
		$form    = [
			'id' => $form_id,
		];

		if ( $is_admin ) {
			$expected = '';
			set_current_screen( 'edit-post' );
		} else {
			$expected = $this->get_hcap_form(
				[
					'action'        => Base::ACTION,
					'name'          => Base::NONCE,
					'nonce_referer' => false,
					'id'            => [
						'source'  => [ 'gravityforms/gravityforms.php' ],
						'form_id' => $form_id,
					],
				]
			);
		}

		$subject = new Form();

		$this->set_protected_property( $subject, 'form_id', $form_id );

		add_filter( 'hcap_form_args', [ $subject, 'hcap_form_args' ] );

		self::assertSame( $expected, $subject->add_hcaptcha( '', $form ) );
	}

	/** Frontend validation renders the form again through admin-ajax.php. */
	public function test_add_hcaptcha_on_ajax_validation(): void {
		set_current_screen( 'edit-post' );
		add_filter( 'wp_doing_ajax', '__return_true' );
		$form    = [ 'id' => 23 ];
		$subject = new Form();
		$subject->gform_open( '', $form );
		$html = $subject->add_hcaptcha( '<button type="submit">Send</button>', $form );
		$subject->gform_close( '', $form );
		self::assertStringContainsString( 'name="hcaptcha-widget-id"', $html );
	}

	/**
	 * Data provider for test_add_captcha().
	 *
	 * @return array
	 */
	public function dp_test_add_hcaptcha(): array {
		return [
			'admin'     => [ true ],
			'not admin' => [ false ],
		];
	}

	/** Auto-Add substitutes hCaptcha for a saved native reCAPTCHA field. */
	public function test_auto_add_replaces_native_captcha_with_embed_enabled(): void {
		hcaptcha()->settings()->set( 'gravity_status', [ 'form', 'embed' ] );
		$subject = new Form();
		$form    = $this->create_gravity_form(
			[
				$this->get_gf_field(
					[
						'id'   => 1,
						'type' => 'captcha',
					]
				),
			]
		);

		$rendered = $subject->remove_native_captcha_fields( $form );
		self::assertEmpty( $rendered['fields'] );
		self::assertStringContainsString( 'h-captcha', $subject->add_hcaptcha( '', $rendered ) );
	}

	/**
	 * Test add_captcha() in embed mode.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_add_hcaptcha_in_embed_mode(): void {
		$button_input = '';

		update_option( 'hcaptcha_settings', [ 'gravity_status' => [ 'embed' ] ] );
		hcaptcha()->init_hooks();

		$subject = new Form();
		$form_id = 999999;
		$form    = [
			'id'     => $form_id,
			'fields' => [],
		];

		$this->set_protected_property( $subject, 'form_id', $form_id );
		add_filter( 'hcap_form_args', [ $subject, 'hcap_form_args' ] );

		// Form does not exist (strange case), add hCaptcha.
		self::assertSame( $this->get_gravity_hcaptcha( $form_id ), $subject->add_hcaptcha( $button_input, $form ) );

		// Does not have hCaptcha in the form, add hCaptcha.
		$form    = $this->create_gravity_form( [] );
		$form_id = (int) $form['id'];

		$this->set_protected_property( $subject, 'form_id', $form_id );

		self::assertSame( $this->get_gravity_hcaptcha( $form_id ), $subject->add_hcaptcha( $button_input, $form ) );

		// Has hCaptcha in the form, do not add hCaptcha.
		$form = $this->create_gravity_form(
			[
				$this->get_gf_field(
					[
						'id'    => 1,
						'type'  => 'hcaptcha',
						'label' => 'hCaptcha',
					]
				),
			]
		);

		self::assertSame( $button_input, $subject->add_hcaptcha( $button_input, $form ) );
	}

	/**
	 * Test gform_open().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_gform_open(): void {
		$markup  = '<div>Some markup</div>';
		$form_id = 23;
		$form    = [
			'id' => $form_id,
		];

		$subject = new Form();

		self::assertSame( $markup, $subject->gform_open( $markup, $form ) );
		self::assertSame( 10, has_filter( 'hcap_form_args', [ $subject, 'hcap_form_args' ] ) );
		self::assertSame( $form_id, $this->get_protected_property( $subject, 'form_id' ) );
	}

	/** Save and Continue ends with a separate confirmation filter. */
	public function test_gform_save_confirmation(): void {
		$subject = new Form();
		$form    = [ 'id' => 42 ];
		$subject->gform_open( '', $form );
		self::assertSame( 10, has_filter( 'hcap_form_args', [ $subject, 'hcap_form_args' ] ) );
		self::assertSame( 'Saved', apply_filters( 'gform_get_form_save_confirmation_filter', 'Saved', $form ) );
		self::assertFalse( has_filter( 'hcap_form_args', [ $subject, 'hcap_form_args' ] ) );
	}

	/**
	 * Test gform_close().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_gform_close(): void {
		$form_string = '<div>Some form string</div>';

		$subject = new Form();

		add_filter( 'hcap_form_args', [ $subject, 'hcap_form_args' ] );

		self::assertSame( $form_string, $subject->gform_close( $form_string, [] ) );
		self::assertFalse( has_filter( 'hcap_form_args', [ $subject, 'hcap_form_args' ] ) );
		self::assertSame( 0, $this->get_protected_property( $subject, 'form_id' ) );
	}

	/**
	 * Test verify().
	 *
	 * @param string $mode Mode.
	 *
	 * @return void
	 * @dataProvider dp_test_verify
	 */
	public function test_verify( string $mode ): void {
		$form              = $this->create_verification_form();
		$form_id           = (int) $form['id'];
		$validation_result = [
			'is_valid'               => true,
			'form'                   => $form,
			'failed_validation_page' => 0,
		];
		$context           = 'form-submit';

		$_POST['input_3_3']    = 'John';
		$_POST['input_3_6']    = 'Doe';
		$_POST['input_4']      = 'foo@bar.com';
		$_POST['gform_submit'] = $form_id;

		update_option( 'hcaptcha_settings', [ 'gravity_status' => [ $mode ] ] );

		$this->prepare_verify_post( Base::NONCE, Base::ACTION );
		$this->prepare_widget_id( $form_id );

		hcaptcha()->init_hooks();

		$subject = new Form();

		self::assertSame( $validation_result, $subject->verify( $validation_result, $context ) );
	}

	/**
	 * A later optional email cannot mask a blocked native email field.
	 *
	 * @param string $first   First email value.
	 * @param string $second  Optional second email value.
	 * @param bool   $blocked Whether the form is rejected.
	 * @dataProvider dp_sec060_email_policy
	 */
	public function test_sec060_email_policy( string $first, string $second, bool $blocked ): void {
		$form             = $this->create_verification_form();
		$form_id          = (int) $form['id'];
		$form['fields'][] = $this->get_gf_field(
			[
				'id'         => 5,
				'type'       => 'email',
				'label'      => 'Optional email',
				'isRequired' => false,
			]
		);
		GFAPI::update_form( $form );
		$form                  = GFAPI::get_form( $form_id );
		$_POST['input_3_3']    = 'John';
		$_POST['input_3_6']    = 'Doe';
		$_POST['input_4']      = $first;
		$_POST['input_5']      = $second;
		$_POST['gform_submit'] = $form_id;
		$_POST[ "gform_target_page_number_$form_id" ] = 0;
		$_POST[ "gform_source_page_number_$form_id" ] = 0;
		$this->prepare_verify_post( Base::NONCE, Base::ACTION );
		$this->prepare_widget_id( $form_id );
		hcaptcha()->init_hooks();
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		hcaptcha()->settings()->set( 'gravity_status', [ 'form' ] );
		self::assertTrue( hcaptcha()->settings()->is( 'gravity_status', 'form' ) );
		set_transient( 'hcaptcha_disposable_email_blocklist', [ 'sec060-disposable.test' => true ] );

		$subject = new Form();
		self::assertTrue( $this->get_protected_property( $subject, 'mode_auto' ) );
		self::assertTrue( $this->set_method_accessibility( $subject, 'should_verify' )->invoke( $subject, $form_id ) );
		$entry = $this->set_method_accessibility( $subject, 'get_entry' )->invoke( $subject, $form['fields'], $form_id );
		self::assertSame( $first, $entry['data']['email'] );
		self::assertTrue( HCaptcha::is_protection_enabled( $entry['expected_id'] ) );

		$result = $subject->verify(
			[
				'is_valid'               => true,
				'form'                   => $form,
				'failed_validation_page' => 0,
			],
			'form-submit'
		);
		self::assertSame( ! $blocked, $result['is_valid'] );
	}

	/**
	 * First, later and empty-email controls.
	 *
	 * @return array
	 */
	public function dp_sec060_email_policy(): array {
		return [
			'blocked first, allowed later' => [ 'reader@sec060-disposable.test', 'reader@example.com', true ],
			'blocked first, empty later'   => [ 'reader@sec060-disposable.test', '', true ],
			'permanent first'              => [ 'reader@example.com', '', false ],
		];
	}

	/**
	 * Test verify() when not verified.
	 *
	 * @param string $mode Mode.
	 *
	 * @return void
	 * @dataProvider dp_test_verify
	 */
	public function test_verify_not_verified( string $mode ): void {
		$form              = $this->create_verification_form();
		$form_id           = (int) $form['id'];
		$validation_result = [
			'is_valid'               => true,
			'form'                   => $form,
			'failed_validation_page' => 0,
		];
		$expected          = [
			'is_valid'               => false,
			'form'                   => array_merge( $form, [ 'validationSummary' => '1' ] ),
			'failed_validation_page' => 0,
		];
		$context           = 'form-submit';

		$_POST['input_3_3']    = 'John';
		$_POST['input_3_6']    = 'Doe';
		$_POST['input_4']      = 'foo@bar.com';
		$_POST['gform_submit'] = $form_id;

		$this->prepare_verify_post( Base::NONCE, Base::ACTION, false );
		$this->prepare_widget_id( $form_id );

		update_option( 'hcaptcha_settings', [ 'gravity_status' => [ $mode ] ] );
		hcaptcha()->init_hooks();

		$subject = new Form();

		self::assertSame( $expected, $subject->verify( $validation_result, $context ) );
	}

	/**
	 * Test verify() when widget id is missing.
	 *
	 * @return void
	 */
	public function test_verify_missing_widget_id(): void {
		$form              = $this->create_verification_form( false );
		$form_id           = (int) $form['id'];
		$validation_result = [
			'is_valid'               => true,
			'form'                   => $form,
			'failed_validation_page' => 0,
		];
		$expected          = [
			'is_valid'               => false,
			'form'                   => array_merge( $form, [ 'validationSummary' => '1' ] ),
			'failed_validation_page' => 0,
		];
		$context           = 'form-submit';

		$_POST['input_3_3']    = 'John';
		$_POST['input_3_6']    = 'Doe';
		$_POST['input_4']      = 'foo@bar.com';
		$_POST['gform_submit'] = $form_id;

		$this->prepare_verify_post( Base::NONCE, Base::ACTION );

		update_option( 'hcaptcha_settings', [ 'gravity_status' => [ 'form' ] ] );
		hcaptcha()->init_hooks();

		$subject = new Form();

		self::assertSame( $expected, $subject->verify( $validation_result, $context ) );
		self::assertSame(
			[
				[
					'field_selector' => '',
					'field_label'    => 'hCaptcha',
					'message'        => 'Bad hCaptcha signature!',
				],
			],
			$subject->form_validation_errors( [], $form )
		);
	}

	/**
	 * Test get_value() with an array value.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_get_value_with_array(): void {
		$field = $this->get_gf_field(
			[
				'id'     => 5,
				'type'   => 'multiselect',
				'label'  => 'Choices',
				'inputs' => null,
			]
		);

		$_POST['input_5'] = [ 'First', '', 'Second' ];

		$subject   = new Form();
		$get_value = $this->set_method_accessibility( $subject, 'get_value' );

		self::assertSame( 'First Second', $get_value->invoke( $subject, $field ) );
	}

	/**
	 * Data provider for test_verify().
	 *
	 * @return array
	 */
	public function dp_test_verify(): array {
		return [
			[ 'form' ],
			[ 'embed' ],
		];
	}

	/**
	 * Test verify() when should not be verified.
	 *
	 * @return void
	 */
	public function test_verify_when_should_not_be_verified(): void {
		$form              = $this->create_gravity_form(
			[
				[
					'id'         => 1,
					'type'       => 'page',
					'pageNumber' => 2,
				],
			],
			[
				'pagination' => [
					'pages' => [
						[ 'name' => 'First page' ],
						[ 'name' => 'Second page' ],
					],
				],
			]
		);
		$form_id           = (int) $form['id'];
		$source_page_name  = "gform_source_page_number_$form_id";
		$target_page_name  = "gform_target_page_number_$form_id";
		$validation_result = [
			'is_valid'               => true,
			'form'                   => $form,
			'failed_validation_page' => 0,
		];
		$context           = 'form-submit';

		update_option( 'hcaptcha_settings', [ 'gravity_status' => [ 'form' ] ] );
		hcaptcha()->init_hooks();

		$subject = new Form();

		// The POST 'gform_submit' not set.
		self::assertSame( $validation_result, $subject->verify( $validation_result, $context ) );

		// Multipage form.
		$_POST['gform_submit'] = $form_id;

		// Switching pages does not verify hCaptcha.
		$_POST[ $source_page_name ] = 1;
		$_POST[ $target_page_name ] = 2;

		self::assertSame( $validation_result, $subject->verify( $validation_result, $context ) );

		// Gravity Forms can resolve the same posted transition to a final submission.
		add_filter( "gform_target_page_$form_id", '__return_zero' );
		try {
			self::assertFalse( $subject->verify( $validation_result, $context )['is_valid'] );
		} finally {
			remove_filter( "gform_target_page_$form_id", '__return_zero' );
		}

		// Submitting the last page verifies hCaptcha through the live form metadata.
		$_POST[ $source_page_name ] = 2;
		$_POST[ $target_page_name ] = 0;
		$this->prepare_verify_post( Base::NONCE, Base::ACTION );
		$this->prepare_widget_id( $form_id );

		self::assertSame( $validation_result, $subject->verify( $validation_result, $context ) );

		// An unset target page is also a final submission.
		unset( $_POST[ $target_page_name ] );

		self::assertSame( $validation_result, $subject->verify( $validation_result, $context ) );
	}

	/** A negative submitted ID must not select different page fields from the validated form. */
	public function test_verify_negative_submitted_form_id_cannot_skip_hcaptcha(): void {
		$form        = $this->create_gravity_form(
			[],
			[
				'pagination' => [
					'pages' => [
						[ 'name' => 'First page' ],
						[ 'name' => 'Second page' ],
					],
				],
			]
		);
		$form_id     = (int) $form['id'];
		$negative_id = -$form_id;
		$result      = [
			'is_valid'               => true,
			'form'                   => $form,
			'failed_validation_page' => 0,
		];

		update_option( 'hcaptcha_settings', [ 'gravity_status' => [ 'form' ] ] );
		hcaptcha()->init_hooks();
		$this->prepare_verify_post( Base::NONCE, Base::ACTION, false );
		$this->prepare_widget_id( $form_id );

		$_POST['gform_submit']                            = (string) $negative_id;
		$_POST[ "gform_source_page_number_$negative_id" ] = '1';
		$_POST[ "gform_target_page_number_$negative_id" ] = '2';
		$_POST[ "gform_source_page_number_$form_id" ]     = '2';
		$_POST[ "gform_target_page_number_$form_id" ]     = '0';

		try {
			$subject = new Form();
			$actual  = $subject->verify( $result, 'form-submit' );

			self::assertFalse( $actual['is_valid'] );
			self::assertSame( '1', $actual['form']['validationSummary'] );
		} finally {
			unset(
				$_POST[ "gform_source_page_number_$negative_id" ],
				$_POST[ "gform_target_page_number_$negative_id" ],
				$_POST[ "gform_source_page_number_$form_id" ],
				$_POST[ "gform_target_page_number_$form_id" ]
			);
		}
	}

	/**
	 * Embed mode leaves a form without a CAPTCHA field unverified.
	 */
	public function test_should_verify_returns_false_without_captcha_field(): void {
		$form = $this->create_gravity_form(
			[
				[
					'type'  => 'text',
					'label' => 'Name',
				],
			]
		);
		update_option( 'hcaptcha_settings', [ 'gravity_status' => [ 'embed' ] ] );
		hcaptcha()->init_hooks();
		$_POST['gform_submit'] = (int) $form['id'];

		$subject = new Form();
		$method  = $this->set_method_accessibility( $subject, 'should_verify' );
		self::assertFalse( $method->invoke( $subject, (int) $form['id'] ) );
	}

	/**
	 * A missing native form has no embedded hCaptcha field.
	 */
	public function test_has_hcaptcha_field_returns_false_for_missing_form(): void {
		$subject = new Form();
		$method  = $this->set_method_accessibility( $subject, 'has_hcaptcha_field' );
		self::assertFalse( $method->invoke( $subject, 9999999 ) );
	}

	/**
	 * A linked nested form must supply its own proof before payment validation.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @group process-isolation-php74
	 * @noinspection PhpMissingFieldTypeInspection
	 * @noinspection PhpUnused
	 */
	public function test_should_verify_nested_form(): void {
		if ( ! class_exists( 'GP_Field_Nested_Form', false ) ) {
			$native_field = new class() {
				// phpcs:disable WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase -- Native nested form property.
				/**
				 * Child form ID.
				 *
				 * @var int
				 */
				public $gpnfForm;
				// phpcs:enable WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase
			};
			class_alias( get_class( $native_field ), 'GP_Field_Nested_Form' );
		}

		$parent = $this->create_gravity_form( [] );
		$child  = $this->create_gravity_form( [] );
		$field  = new GP_Field_Nested_Form();
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native nested form property.
		$field->gpnfForm = (int) $child['id'];
		$parent_id       = (int) $parent['id'];
		$filter          = static function ( array $form ) use ( $field, $parent_id ): array {
			if ( (int) $form['id'] === $parent_id ) {
				$form['fields'][] = $field;
			}

			return $form;
		};
		add_filter( 'gform_form_post_get_meta', $filter, PHP_INT_MAX );
		GFFormsModel::flush_current_forms();
		$_POST['gform_submit']        = (int) $child['id'];
		$_POST['gpnf_parent_form_id'] = $parent_id;

		try {
			hcaptcha()->settings()->set( 'gravity_status', [ 'form' ] );
			$subject = new Form();
			$result  = [
				'is_valid' => true,
				'form'     => $child,
			];
			self::assertFalse( $subject->verify( $result, 'form-submit' )['is_valid'] );
			$this->prepare_verify_post( Base::NONCE, Base::ACTION );
			$this->prepare_widget_id( (int) $child['id'] );
			self::assertTrue( $subject->verify( $result, 'form-submit' )['is_valid'] );
		} finally {
			remove_filter( 'gform_form_post_get_meta', $filter, PHP_INT_MAX );
		}
	}

	/**
	 * Test form_validation_errors().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_form_validation_errors(): void {
		$errors        = [];
		$form          = [];
		$error_message = 'Some hCaptcha error.';
		$expected      = [
			[
				'field_selector' => '',
				'field_label'    => 'hCaptcha',
				'message'        => $error_message,
			],
		];

		$subject = new Form();

		self::assertSame( $errors, $subject->form_validation_errors( $errors, $form ) );

		$this->set_protected_property( $subject, 'error_message', $error_message );

		self::assertSame( $expected, $subject->form_validation_errors( $errors, $form ) );
	}

	/**
	 * Test form_validation_errors_markup().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_form_validation_errors_markup(): void {
		$error_message            = 'Some hCaptcha error.';
		$before                   = '<li><a href="#name">Name: Missing</a></li><li><a href="#email">Email: Invalid</a></li><li>';
		$after                    = '</li><li><a href="#phone">Phone: Missing</a></li>';
		$validation_errors_markup = $before . '<a class="gform_validation_error_link" href="">hCaptcha: Error</a>' . $after;
		$expected                 = $before . "<div>$error_message</div>" . $after;
		$form                     = [];

		$subject = new Form();

		self::assertSame( $validation_errors_markup, $subject->form_validation_errors_markup( $validation_errors_markup, $form ) );

		$this->set_protected_property( $subject, 'error_message', $error_message );

		self::assertSame( $expected, $subject->form_validation_errors_markup( $validation_errors_markup, $form ) );
	}

	/**
	 * A field named hCaptcha must keep its own validation link and message.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_validation_summary_preserves_field_named_hcaptcha(): void {
		$subject = new Form();
		$field   = $this->get_gf_field(
			[
				'id'                 => 1,
				'formId'             => 42,
				'type'               => 'text',
				'label'              => 'hCaptcha',
				'failed_validation'  => true,
				'validation_message' => 'This field is required.',
			]
		);
		$form    = [
			'id'     => 42,
			'fields' => [ $field ],
		];

		$this->set_protected_property( $subject, 'error_message', 'Please complete the hCaptcha.' );

		$markup = GFFormDisplay::get_validation_errors_markup( $form, [], true );

		self::assertStringContainsString( 'href="#field_42_1"', $markup );
		self::assertStringContainsString( 'hCaptcha: This field is required.</a>', $markup );
		self::assertStringContainsString( '<div>Please complete the hCaptcha.</div>', $markup );
		self::assertSame( 1, substr_count( $markup, 'Please complete the hCaptcha.' ) );
	}

	/**
	 * Test print_inline_styles().
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	public function test_print_inline_styles(): void {
		$subject = new Form();

		ob_start();

		$subject->print_inline_styles();

		$output = ob_get_clean();

		self::assertStringStartsWith( '<style>', $output );
		self::assertStringContainsString( '.gform_previous_button', $output );
		self::assertStringContainsString( '.gform_wrapper.gravity-theme', $output );
		self::assertStringEndsWith( "</style>\n", $output );
	}

	/**
	 * Test enqueue_scripts().
	 *
	 * @return void
	 */
	public function test_enqueue_scripts(): void {
		self::assertFalse( wp_script_is( Form::HANDLE ) );

		$subject = new Form();

		$subject->enqueue_scripts();

		self::assertFalse( wp_script_is( Form::HANDLE ) );

		hcaptcha()->form_shown = true;

		$subject->enqueue_scripts();

		self::assertTrue( wp_script_is( Form::HANDLE ) );
		self::assertContains( 'wp-hooks', wp_scripts()->registered[ Form::HANDLE ]->deps );
	}

	/**
	 * Prepare hCaptcha widget id.
	 *
	 * @param int   $form_id Form id.
	 * @param array $id      Widget id.
	 *
	 * @return void
	 * @noinspection PhpSameParameterValueInspection
	 */
	private function prepare_widget_id( int $form_id, array $id = [] ): void {
		$id = array_merge(
			[
				'source'  => [ 'gravityforms/gravityforms.php' ],
				'form_id' => $form_id,
			],
			$id
		);

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $id );
	}

	/**
	 * Create and reload a form through the live Gravity Forms API.
	 *
	 * @param array $fields     Form fields.
	 * @param array $properties Additional form properties.
	 *
	 * @return array
	 */
	private function create_gravity_form( array $fields, array $properties = [] ): array {
		$form_id = GFAPI::add_form(
			array_merge(
				[
					'title'  => 'hCaptcha integration form',
					'fields' => $fields,
				],
				$properties
			)
		);

		self::assertIsInt( $form_id );

		$form = GFAPI::get_form( $form_id );

		self::assertIsArray( $form );

		return $form;
	}

	/**
	 * Get the expected Gravity Forms hCaptcha markup.
	 *
	 * @param int $form_id Form ID.
	 *
	 * @return string
	 */
	private function get_gravity_hcaptcha( int $form_id ): string {
		return $this->get_hcap_form(
			[
				'action'        => Base::ACTION,
				'name'          => Base::NONCE,
				'nonce_referer' => false,
				'id'            => [
					'source'  => [ 'gravityforms/gravityforms.php' ],
					'form_id' => $form_id,
				],
			]
		);
	}

	/**
	 * Create a Gravity Forms form used by verification tests.
	 *
	 * @param bool $with_hcaptcha Whether to add an embedded hCaptcha field.
	 *
	 * @return array
	 */
	private function create_verification_form( bool $with_hcaptcha = true ): array {
		$fields = [
			$this->get_gf_field(
				[
					'id'     => 3,
					'type'   => 'name',
					'label'  => 'Name',
					'inputs' => [
						[ 'id' => '3.2' ],
						[ 'id' => '3.3' ],
						[ 'id' => '3.4' ],
						[ 'id' => '3.6' ],
						[ 'id' => '3.8' ],
					],
				]
			),
			$this->get_gf_field(
				[
					'id'     => 4,
					'type'   => 'email',
					'label'  => 'Email',
					'inputs' => null,
				]
			),
		];

		if ( $with_hcaptcha ) {
			$fields[] = $this->get_gf_field(
				[
					'id'     => 2,
					'type'   => 'hcaptcha',
					'label'  => 'hCaptcha',
					'inputs' => null,
				]
			);
		}

		return $this->create_gravity_form( $fields );
	}

	/**
	 * Get GF_Field object.
	 *
	 * @param array $data Field data.
	 *
	 * @return GF_Field
	 */
	private function get_gf_field( array $data ): GF_Field {
		$field = new GF_Field();

		foreach ( $data as $key => $value ) {
			$field->$key = $value;
		}

		return $field;
	}

	/**
	 * A required upload and Save and Continue must work before the last page is visible.
	 *
	 * @param string $mode   Integration mode.
	 * @param bool   $save   Enable Save and Continue.
	 * @param bool   $upload Include an early upload.
	 * @dataProvider multipage_actions
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_multipage_actions( string $mode, bool $save, bool $upload ): void {
		update_option( 'hcaptcha_settings', [ 'gravity_status' => [ 'shortcode' === $mode ? 'embed' : $mode ] ] );
		hcaptcha()->init_hooks();
		$subject = new Form();
		$type    = 'text';
		if ( 'embed' === $mode ) {
			new Field();
			$type = 'hcaptcha';
		} elseif ( 'shortcode' === $mode ) {
			add_shortcode( 'hcaptcha', static fn( $args ) => HCaptcha::form( (array) $args ) );
			$type = 'html';
		}

		$form = $this->create_gravity_form(
			[
				[
					'id'            => 1,
					'type'          => $upload ? 'fileupload' : 'text',
					'label'         => 'Required field',
					'pageNumber'    => 1,
					'multipleFiles' => $upload,
					'isRequired'    => true,
				],
				[
					'id'             => 2,
					'type'           => 'page',
					'pageNumber'     => 2,
					'nextButton'     => [
						'type' => 'text',
						'text' => 'Next',
					],
					'previousButton' => [
						'type' => 'text',
						'text' => 'Previous',
					],
				],
				[
					'id'         => 3,
					'type'       => $type,
					'content'    => 'html' === $type ? '[[hcaptcha]] [hcaptcha size="compact"]' : '',
					'label'      => 'Last page field',
					'pageNumber' => 2,
				],
			],
			[
				'pagination'     => [
					'type'  => 'steps',
					'pages' => [ 'First', 'Last' ],
				],
				'button'         => [
					'type' => 'text',
					'text' => 'Submit',
				],
				'lastPageButton' => [
					'type' => 'text',
					'text' => 'Previous',
				],
				'save'           => [
					'enabled' => $save,
					'button'  => [
						'type' => 'link',
						'text' => 'Save and Continue Later',
					],
				],
			]
		);
		$id   = $form['id'];
		$html = gravity_form( $id, false, false, false, null, false, 0, false );
		$doc  = new DOMDocument();
		$doc->loadHTML( $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$xpath = new DOMXPath( $doc );
		$root  = "//form[@id='gform_$id']";
		$first = "//*[@id='gform_page_{$id}_1']";
		$last  = "//*[@id='gform_page_{$id}_2']";
		self::assertStringContainsString( 'display:none', $xpath->evaluate( "string($last/@style)" ) );
		self::assertSame( 1, $xpath->query( "$root//h-captcha" )->length );
		self::assertSame( 1, $xpath->query( "$root/h-captcha" )->length );
		self::assertSame( 1, $xpath->query( "$root//input[@name='hcaptcha-widget-id']" )->length );
		if ( 'shortcode' === $mode ) {
			self::assertStringContainsString( '[hcaptcha]', $xpath->evaluate( "string($last)" ) );
			self::assertSame( 'compact', $xpath->evaluate( "string($root/h-captcha/@data-size)" ) );
		}

		$_POST[ Base::NONCE ]                  = $xpath->evaluate( "string($root//input[@name='gravity_forms_nonce']/@value)" );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $xpath->evaluate( "string($root//input[@name='hcaptcha-widget-id']/@value)" );
		if ( $upload ) {
			self::assertSame( 1, $xpath->query( "$first//*[@id='field_{$id}_1']" )->length );
			self::assertTrue( wp_script_is( 'hcaptcha-form-upload' ) );
			$this->prepare_verify_request( 'upload-token' );
			self::assertSame( $form['fields'][0], $subject->verify_upload( $form['fields'][0], $form ) );
		}

		if ( $save ) {
			self::assertSame( 1, $xpath->query( "$first//*[contains(@class,'gform_save_link')]" )->length );
			$_POST['gform_save'] = '1';
			unset( $_POST['h-captcha-response'] );
			$this->prepare_verify_request( 'draft-token' );
			self::assertSame( $form, $subject->verify_draft( $form ) );
		}
	}

	/** Exercise both intermediate actions independently and together. */
	public static function multipage_actions(): array {
		return [
			'auto save'       => [ 'form', true, false ],
			'auto upload'     => [ 'form', false, true ],
			'embedded widget' => [ 'embed', true, true ],
			'shortcode'       => [ 'shortcode', true, true ],
		];
	}

	/**
	 * Every field that receives a file needs the widget from the first page.
	 *
	 * @param array $field Field settings.
	 * @dataProvider dp_early_file
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_early_file( array $field ): void {
		update_option( 'hcaptcha_settings', [ 'gravity_status' => [ 'form' ] ] );
		hcaptcha()->init_hooks();
		new Form();

		$form = $this->create_gravity_form(
			[
				array_merge(
					[
						'id'         => 1,
						'label'      => 'File',
						'pageNumber' => 1,
					],
					$field
				),
				[
					'id'         => 2,
					'type'       => 'page',
					'pageNumber' => 2,
					'nextButton' => [
						'type' => 'text',
						'text' => 'Next',
					],
				],
				[
					'id'         => 3,
					'type'       => 'text',
					'label'      => 'Text',
					'pageNumber' => 2,
				],
			],
			[
				'pagination'     => [
					'type'  => 'steps',
					'pages' => [ 'First', 'Last' ],
				],
				'button'         => [ 'type' => 'text' ],
				'lastPageButton' => [ 'type' => 'text' ],
			]
		);

		$html = gravity_form( $form['id'], false, false, false, null, false, 0, false );

		// The widget stands before the pages, so the visitor can use it on each of them.
		self::assertSame( 1, substr_count( $html, 'class="h-captcha"' ) );
		self::assertLessThan( strpos( $html, "id='gform_page_{$form['id']}_1'" ), strpos( $html, 'class="h-captcha"' ) );
	}

	/** Fields of Gravity Forms that receive a file. */
	public static function dp_early_file(): array {
		return [
			'file upload'       => [ [ 'type' => 'fileupload' ] ],
			'post image'        => [ [ 'type' => 'post_image' ] ],
			'post custom field' => [
				[
					'type'                => 'post_custom_field',
					'inputType'           => 'fileupload',
					'postCustomFieldName' => 'file',
				],
			],
		];
	}

	/** The upload filter uses the resolved Gravity Forms form and honors embed-only settings. */
	public function test_multifile_upload_guard(): void {
		$field = (object) [ 'type' => 'fileupload' ];
		$form  = [
			'id'     => 42,
			'fields' => [ $field ],
		];
		hcaptcha()->settings()->set( 'gravity_status', [ 'embed' ] );
		$subject = new Form();
		self::assertSame( $field, $subject->verify_upload( $field, $form ) );
		hcaptcha()->settings()->set( 'gravity_status', [ 'form' ] );
		$subject = new Form();
		self::assertSame( 10, has_filter( 'gform_multifile_upload_field', [ $subject, 'verify_upload' ] ) );
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function () {};
			}
		);
		ob_start();
		$subject->verify_upload( $field, $form );
		$response = json_decode( (string) ob_get_clean(), true );
		self::assertSame( 403, $response['error']['code'] );
	}

	/** Staff can add files on the entry screen, which has no widget. */
	public function test_staff_upload(): void {
		$field = (object) [ 'type' => 'fileupload' ];
		$form  = [
			'id'     => 42,
			'fields' => [ $field ],
		];
		hcaptcha()->settings()->set( 'gravity_status', [ 'form' ] );
		$subject = new Form();
		$user    = self::factory()->user->create_and_get( [ 'role' => 'editor' ] );
		$user->add_cap( 'gravityforms_edit_entries' );
		wp_set_current_user( $user->ID );

		self::assertSame( $field, $subject->verify_upload( $field, $form ) );
	}

	/**
	 * Gravity Forms processes its own form when another callback returns nothing.
	 *
	 * @param bool $save Whether the visitor saves a draft.
	 * @dataProvider dp_lost_form
	 */
	public function test_lost_form( bool $save ): void {
		wp_set_current_user( 0 );
		update_option( 'hcaptcha_settings', [ 'gravity_status' => [ 'embed' ] ] );
		hcaptcha()->init_hooks();
		new Form();
		new Field();
		add_filter( 'gform_pre_process', '__return_null', 5 );

		$form_id = (int) $this->create_verification_form()['id'];

		if ( $save ) {
			$_POST['gform_save'] = '1';
		}

		$result = GFAPI::submit_form( $form_id, [ 'input_4' => 'visitor@example.org' ], [], 0, 1, GFFormDisplay::SUBMISSION_INITIATED_BY_WEBFORM );

		if ( $save ) {
			// The saved form tells that a draft needs a proof.
			self::assertWPError( $result );
			self::assertStringContainsString( 'Bad hCaptcha signature!', $result->get_error_message() );
		} else {
			self::assertIsArray( $result );
			self::assertFalse( $result['is_valid'] );
		}

		self::assertSame( 0, (int) GFAPI::count_entries( $form_id ) );
	}

	/** Submit the form or save a draft. */
	public static function dp_lost_form(): array {
		return [
			'submission' => [ false ],
			'draft'      => [ true ],
		];
	}

	/**
	 * A callback that returns nothing must not break the page with the form.
	 *
	 * @param string $hook Gravity Forms filter.
	 * @dataProvider dp_lost_markup
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_lost_markup( string $hook ): void {
		hcaptcha()->settings()->set( 'gravity_status', [ 'form' ] );
		new Form();
		add_filter( $hook, '__return_null', 5 );

		$form_id = (int) $this->create_verification_form( false )['id'];

		self::assertIsString( gravity_form( $form_id, false, false, false, null, false, 0, false ) );
	}

	/** Filters whose value can be lost before our callbacks. */
	public static function dp_lost_markup(): array {
		return [
			[ 'gform_pre_render' ],
			[ 'gform_form_tag' ],
		];
	}

	/** Require proof before saving a protected draft, including on intermediate pages. */
	public function test_save_draft_guard(): void {
		$form = [
			'id'     => 42,
			'fields' => [],
		];
		hcaptcha()->settings()->set( 'gravity_status', [ 'form' ] );
		$subject = new Form();
		self::assertSame( 10, has_filter( 'gform_pre_process', [ $subject, 'verify_draft' ] ) );
		self::assertSame( $form, $subject->verify_draft( $form ) );

		$_POST['gform_save'] = '1';
		hcaptcha()->settings()->set( 'gravity_status', [ 'embed' ] );
		self::assertSame( $form, ( new Form() )->verify_draft( $form ) );

		$this->expectException( \WPDieException::class );
		$subject->verify_draft( $form );
	}

	/** A rejected submission must not save or preview a new single-file upload. */
	public function test_single_upload_denial(): void {
		$form                  = $this->create_verification_form();
		$id                    = (int) $form['id'];
		$_POST['gform_submit'] = $id;
		update_option( 'hcaptcha_settings', [ 'gravity_status' => [ 'form' ] ] );
		$this->prepare_verify_post( Base::NONCE, Base::ACTION, false );
		$this->prepare_widget_id( $id );
		hcaptcha()->init_hooks();

		$field    = new \GF_Field_FileUpload(
			[
				'id'     => 6,
				'formId' => $id,
				'type'   => 'fileupload',
			]
		);
		$existing = [ [ 'temp_filename' => 'previous.txt' ] ];
		$field->set_submission_files(
			[
				'new'      => [ [ 'name' => 'test.txt' ] ],
				'existing' => $existing,
			]
		);
		$form['fields'][]                        = $field;
		$form['pagination']['pages']             = [ 'First', 'Second' ];
		$_POST[ "gform_source_page_number_$id" ] = 1;
		$_POST[ "gform_target_page_number_$id" ] = 2;

		try {
			$result = ( new Form() )->verify(
				[
					'form'     => $form,
					'is_valid' => true,
				],
				'form-submit'
			);

			self::assertFalse( $result['is_valid'] );
			self::assertTrue( $field->failed_validation );
			self::assertSame( [], $field->get_submission_files()['new'] );
			self::assertSame( $existing, $field->get_submission_files()['existing'] );
			self::assertSame( [], $field->upload_submission_tmp_files() );
			self::assertEmpty( $field->get_submission_files()['new'] );
		} finally {
			$field->set_submission_files(
				[
					'new'      => [],
					'existing' => [],
				]
			);
		}
	}
}
