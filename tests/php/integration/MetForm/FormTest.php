<?php
/**
 * FormTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedConstantInspection */
/** @noinspection PhpUndefinedClassInspection */
/** @noinspection PhpUndefinedNamespaceInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\MetForm;

use Elementor\Core\Kits\Manager as KitsManager;
use Elementor\MetForm_Input_Button;
use Elementor\Plugin as ElementorPlugin;
use Elementor\Widget_Base;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\MetForm\Form;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use MetForm\Core\Entries\Action as EntriesAction;
use MetForm\Plugin as MetFormPlugin;
use MetForm\Utils\Form_Template;
use MetForm\Widgets\Manifest as WidgetsManifest;
use Mockery;
use ReflectionClass;
use ReflectionException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Test Form class.
 *
 * @group metform
 */
class FormTest extends HCaptchaPluginWPTestCase {
	/** Extract a native header mailbox before text sanitization removes angle brackets. */
	public function test_policy_header_mailbox_projection(): void {
		$subject = new Form();
		$method  = $this->set_method_accessibility( $subject, 'add_recipients' );
		$emails  = [];
		$args    = [ &$emails, 'Reader <person@disposable.test>, ordinary@example.com' ];
		$method->invokeArgs( $subject, $args );
		self::assertSame( [ 'person@disposable.test', 'ordinary@example.com' ], $emails );
	}

	/** A native settings read followed by a sibling update must not erase saved keys. */
	public function test_policy_native_key_writeback(): void {
		$keys = [
			'mf_recaptcha_site_key'   => 'native-site',
			'mf_recaptcha_secret_key' => 'native-secret',
		];
		update_option( 'metform_option__settings', $keys + [ 'unrelated' => 'before' ] );
		$subject = new Form();
		$value   = get_option( 'metform_option__settings' );
		self::assertSame( '', $value['mf_recaptcha_secret_key'] );
		$value['unrelated'] = 'after';
		update_option( 'metform_option__settings', $value );
		remove_filter( 'option_metform_option__settings', [ $subject, 'mask_other_captcha_settings' ] );
		$stored = get_option( 'metform_option__settings' );
		self::assertSame( 'native-secret', $stored['mf_recaptcha_secret_key'] );
		self::assertSame( 'after', $stored['unrelated'] );
	}

	/**
	 * Accept MetForm's bundled MCP Adapter deprecation when it is emitted.
	 *
	 * @return void
	 * @noinspection ReturnTypeCanBeDeclaredInspection
	 */
	public function assert_post_conditions() {
		$adapter = 'WP\\MCP\\Core\\McpAdapter';

		if ( isset( $this->caught_deprecated[ $adapter ] ) ) {
			$this->setExpectedDeprecated( $adapter );
		}

		parent::assert_post_conditions();
	}

	/**
	 * Plugin relative paths.
	 *
	 * @var string[]
	 */
	protected static $plugin = [
		'elementor/elementor.php',
		'metform/metform.php',
	];

	/**
	 * Hooks to replay after loading the plugin.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [
		'plugins_loaded',
		'init',
	];

	/**
	 * Restore the Elementor default kit rolled back by the WP test transaction.
	 */
	public function setUp(): void {
		parent::setUp();

		$elementor = ElementorPlugin::instance();

		// A later plugin lifecycle can replace the manager after its register action ran.
		$elementor->documents->register_default_types();
		$elementor->kits_manager->register_document( $elementor->documents );

		// Rolled-back posts can leave stale document objects under reused IDs.
		$this->set_protected_property( $elementor->documents, 'documents', [] );

		$kit_id = (int) get_option( KitsManager::OPTION_ACTIVE );

		if ( $kit_id && get_post( $kit_id ) ) {
			return;
		}

		delete_option( KitsManager::OPTION_ACTIVE );
		KitsManager::create_default_kit();
	}

	/**
	 * Test that live Elementor and MetForm plugins are loaded.
	 *
	 * @return void
	 */
	public function test_live_plugins_are_loaded(): void {
		$elementor_file = wp_normalize_path( ( new ReflectionClass( ElementorPlugin::class ) )->getFileName() );
		$metform_file   = wp_normalize_path( ( new ReflectionClass( MetFormPlugin::class ) )->getFileName() );

		self::assertTrue( is_plugin_active( 'elementor/elementor.php' ) );
		self::assertTrue( is_plugin_active( 'metform/metform.php' ) );
		self::assertStringStartsWith( wp_normalize_path( WP_PLUGIN_DIR . '/elementor/' ), $elementor_file );
		self::assertStringStartsWith( wp_normalize_path( WP_PLUGIN_DIR . '/metform/' ), $metform_file );
	}

	/**
	 * Test rendering a live MetForm widget in an Elementor document.
	 */
	public function test_live_form_render(): void {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'metform-form',
				'post_status' => 'publish',
				'post_title'  => 'hCaptcha integration form',
			]
		);

		self::assertIsInt( $form_id );

		update_post_meta( $form_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $form_id, '_elementor_template_type', 'wp-post' );
		update_post_meta( $form_id, '_elementor_version', ELEMENTOR_VERSION );

		WidgetsManifest::instance()->register_widgets();
		new Form();

		$elementor = ElementorPlugin::instance();
		$document  = $elementor->documents->get( $form_id, false );
		$widget    = new MetForm_Input_Button(
			[
				'id'         => 'metform-submit',
				'elType'     => 'widget',
				'widgetType' => 'mf-button',
				'settings'   => [
					'mf_btn_text'       => 'Submit',
					'mf_btn_icon_align' => '',
					'mf_btn_class'      => '',
					'mf_btn_id'         => '',
					'mf_btn_icon'       => [
						'value'   => '',
						'library' => '',
					],
				],
				'elements'   => [],
			],
			[]
		);

		self::assertNotFalse( $document );
		self::assertStringStartsWith(
			wp_normalize_path( WP_PLUGIN_DIR . '/metform/' ),
			wp_normalize_path( ( new ReflectionClass( $widget ) )->getFileName() )
		);

		$elementor->documents->switch_to_document( $document );
		// MetForm 4.4.1+ hides field widgets outside the current form post.
		$elementor->db->switch_to_post( $form_id );
		$level = ob_get_level();

		try {
			ob_start();
			$widget->render_content();
			$html = (string) ob_get_clean();
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}

			$elementor->db->restore_current_post();
			$elementor->documents->restore_document();
		}

		self::assertStringContainsString( 'metform-submit-btn', $html );
		self::assertStringContainsString( 'hcaptcha-metform-placeholder', $html );
		self::assertStringNotContainsString( 'data-hcaptcha-html', $html );
		self::assertStringContainsString( 'hcaptcha_metform_nonce', $html );
		self::assertStringContainsString(
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding a public widget identifier.
			base64_encode(
				wp_json_encode(
					[
						'source'  => [ 'metform/metform.php' ],
						'form_id' => $form_id,
					]
				)
			),
			$html
		);
	}

	/**
	 * The server-rendered widget survives MetForm's JavaScript template compiler.
	 */
	public function test_live_template_render(): void {
		$form_id = wp_insert_post(
			[
				'post_type'   => 'metform-form',
				'post_status' => 'publish',
				'post_title'  => 'hCaptcha template form',
			]
		);

		self::assertIsInt( $form_id );

		update_post_meta( $form_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $form_id, '_elementor_template_type', 'wp-post' );
		update_post_meta( $form_id, '_elementor_version', ELEMENTOR_VERSION );
		update_post_meta(
			$form_id,
			'_elementor_data',
			wp_slash(
				wp_json_encode(
					[
						[
							'id'       => 'container',
							'elType'   => 'container',
							'elements' => [
								[
									'id'         => 'submit',
									'elType'     => 'widget',
									'widgetType' => 'mf-button',
									'settings'   => [ 'mf_btn_text' => 'Submit' ],
									'elements'   => [],
								],
							],
						],
					]
				)
			)
		);

		WidgetsManifest::instance()->register_widgets();
		new Form();

		$enable_honeypot = static function ( array $args ): array {
			$args['honeypot'] = true;

			return $args;
		};

		add_filter( 'hcap_form_args', $enable_honeypot );

		try {
			$template = ( new Form_Template() )->render( $form_id );
		} finally {
			remove_filter( 'hcap_form_args', $enable_honeypot );
		}

		self::assertStringContainsString( '<h-captcha', $template );
		self::assertStringContainsString( 'hcaptcha_metform_nonce', $template );
		self::assertStringNotContainsString( 'data-hcaptcha-html', $template );
		self::assertDoesNotMatchRegularExpression( '~<input\b[^>]*(?<!/)>~i', $template );
		self::assertStringContainsString( 'readOnly inputMode="none" autoComplete="new-password" tabIndex="-1"', $template );
	}

	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		unset( $_POST );

		wp_dequeue_script( 'hcaptcha-metform' );
		wp_deregister_script( 'hcaptcha-metform' );

		hcaptcha()->form_shown = false;

		parent::tearDown();
	}

	/**
	 * Test hooks.
	 *
	 * @return void
	 */
	public function test_hooks(): void {
		$subject = new Form();

		self::assertSame( 10, has_filter( 'elementor/widget/render_content', [ $subject, 'add_hcaptcha' ] ) );
		self::assertSame( 10, has_filter( 'rest_request_before_callbacks', [ $subject, 'capture_form_id' ] ) );
		self::assertSame( 10, has_filter( 'mf_after_validation_check', [ $subject, 'verify' ] ) );
		self::assertSame( 9, has_action( 'wp_print_footer_scripts', [ $subject, 'enqueue_scripts' ] ) );
	}

	/**
	 * Native reCAPTCHA widget markup is replaced with the empty response field MetForm requires.
	 */
	public function test_hide_other_captcha_widget(): void {
		$widget = Mockery::mock( Widget_Base::class );
		$widget->shouldReceive( 'get_name' )->once()->andReturn( 'mf-recaptcha' );

		self::assertSame(
			'<input type="hidden" name="g-recaptcha-response" value="" />',
			( new Form() )->add_hcaptcha( '<div class="g-recaptcha"></div>', $widget )
		);
	}

	/**
	 * Native keys are masked at runtime so MetForm skips its own validation.
	 */
	public function test_mask_other_captcha_settings(): void {
		$settings = [
			'mf_recaptcha_site_key'      => 'site',
			'mf_recaptcha_secret_key'    => 'secret',
			'mf_recaptcha_site_key_v3'   => 'site-v3',
			'mf_recaptcha_secret_key_v3' => 'secret-v3',
		];
		$masked   = ( new Form() )->mask_other_captcha_settings( $settings );

		self::assertSame( '', $masked['mf_recaptcha_site_key'] );
		self::assertSame( '', $masked['mf_recaptcha_secret_key'] );
		self::assertSame( '', $masked['mf_recaptcha_site_key_v3'] );
		self::assertSame( '', $masked['mf_recaptcha_secret_key_v3'] );
	}

	/**
	 * Each embedded native form receives one widget for its own form ID.
	 */
	public function test_builder_shortcode(): void {
		$subject = new Form();
		$html    = '<div data-metform-form="21"><form><button type="submit" class="mfb-button"></button></form></div>';
		$output  = $subject->builder_shortcode( $html, 'metform' );
		self::assertStringContainsString( 'hcaptcha_metform_nonce', $output );
		self::assertSame( $output, $subject->builder_shortcode( $output, 'metform' ) );
	}

	/**
	 * Test adding hCaptcha.
	 *
	 * @return void
	 */
	public function test_add_hcaptcha(): void {
		$form_id   = 123;
		$content   = '<div class="mf-btn-wraper"><button type="submit">Submit</button></div>';
		$args      = [
			'action' => 'hcaptcha_metform',
			'name'   => 'hcaptcha_metform_nonce',
			'id'     => [
				'source'  => [ 'metform/metform.php' ],
				'form_id' => $form_id,
			],
		];
		$hcap_form = str_replace(
			'readonly inputmode="none" autocomplete="new-password" tabindex="-1"',
			'readOnly inputMode="none" autoComplete="new-password" tabIndex="-1"',
			$this->get_hcap_form( $args )
		);
		$expected  = sprintf(
			'<div class="hcaptcha-metform-placeholder">%1$s</div>' . "\n" . '%2$s',
			substr_replace( $hcap_form, ' /', strpos( $hcap_form, '>' ), 0 ),
			$content
		);

		$other_widget  = $this->get_elementor_widget( 'heading' );
		$button_widget = $this->get_elementor_widget( 'mf-button' );

		$subject = Mockery::mock( Form::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_form_id' )->once()->andReturn( $form_id );

		self::assertSame( $content, $subject->add_hcaptcha( $content, $other_widget ) );
		self::assertSame( $expected, $subject->add_hcaptcha( $content, $button_widget ) );
	}

	/**
	 * Escape template literal metacharacters in server-rendered widget markup.
	 */
	public function test_add_hcaptcha_escapes_metform_template_chars(): void {
		$filter  = static function ( array $params ): array {
			$params['sitekey'] = 'A\\B`C${D}';

			return $params;
		};
		$widget  = $this->get_elementor_widget( 'mf-button' );
		$subject = new Form();

		add_filter( 'hcap_widget_params', $filter );

		try {
			$html = $subject->add_hcaptcha( '<button>Submit</button>', $widget );
		} finally {
			remove_filter( 'hcap_widget_params', $filter );
		}

		self::assertStringContainsString( 'data-sitekey="A&#92;B&#96;C&#36;{D}"', $html );
		self::assertStringNotContainsString( 'data-hcaptcha-html', $html );
	}

	/**
	 * Test capturing the MetForm ID.
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_capture_form_id(): void {
		$response = 'response';
		$subject  = new Form();
		$request  = new WP_REST_Request( 'POST', '/some/v1/route/123' );

		self::assertSame( $response, $subject->capture_form_id( $response, [], $request ) );
		self::assertSame( 0, $this->get_protected_property( $subject, 'form_id' ) );

		$request = new WP_REST_Request( 'POST', '/metform/v1/entries/insert/456' );
		$request->set_url_params(
			[
				'action' => 'insert',
				'id'     => '456',
			]
		);

		self::assertSame( $response, $subject->capture_form_id( $response, [], $request ) );
		self::assertSame( 456, $this->get_protected_property( $subject, 'form_id' ) );
	}

	/**
	 * Ignore other actions and reject a non-scalar native form ID.
	 */
	public function test_capture_form_id_with_invalid_action_and_id_type(): void {
		$subject = new Form();
		$request = new WP_REST_Request( 'POST', '/metform/v1/entries/insert/456' );
		$request->set_url_params(
			[
				'action' => 'other',
				'id'     => '456',
			]
		);

		self::assertSame( 'response', $subject->capture_form_id( 'response', [], $request ) );

		$request->set_url_params(
			[
				'action' => 'insert',
				'id'     => [],
			]
		);
		self::assertSame(
			'hcaptcha_metform_invalid_form_id',
			$subject->capture_form_id( 'response', [], $request )->get_error_code()
		);
	}

	/**
	 * Omit values that are absent from the native submission.
	 */
	public function test_get_field_value_without_submission_key(): void {
		$subject = new Form();
		$method  = $this->set_method_accessibility( $subject, 'get_field_value' );

		self::assertNull( $method->invoke( $subject, [], 'missing', [] ) );
	}

	/**
	 * A document is unavailable before Elementor initializes its document manager.
	 */
	public function test_get_form_id_without_document_manager(): void {
		$elementor = ElementorPlugin::instance();
		$documents = $elementor->documents;
		$subject   = new Form();
		$method    = $this->set_method_accessibility( $subject, 'get_form_id' );

		$elementor->documents = null;

		try {
			self::assertSame( 0, $method->invoke( $subject ) );
		} finally {
			$elementor->documents = $documents;
		}
	}

	/**
	 * Test matching body and query IDs used by MetForm.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_capture_form_id_with_matching_overrides(): void {
		$subject = new Form();
		$request = new WP_REST_Request( 'POST', '/metform/v1/entries/insert/456' );
		$request->set_url_params(
			[
				'action' => 'insert',
				'id'     => '456',
			]
		);
		$request->set_query_params( [ 'id' => '456' ] );
		$request->set_body_params( [ 'id' => '456' ] );

		self::assertNull( $subject->capture_form_id( null, [], $request ) );
		self::assertSame( 456, $this->get_protected_property( $subject, 'form_id' ) );

		$request = new WP_REST_Request( 'POST', '/METFORM/v1/entries/INSERT/456' );
		$request->set_url_params(
			[
				'action' => 'INSERT',
				'id'     => '456',
			]
		);

		self::assertNull( $subject->capture_form_id( null, [], $request ) );
		self::assertSame( 456, $this->get_protected_property( $subject, 'form_id' ) );
	}

	/**
	 * Test rejecting IDs and actions that would make MetForm submit another form.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_capture_form_id_rejects_overrides(): void {
		$requests = [
			'body ID'      => [
				'/metform/v1/entries/insert/456',
				[
					'action' => 'insert',
					'id'     => '456',
				],
				[],
				[ 'id' => '789' ],
			],
			'query ID'     => [
				'/metform/v1/entries/insert/456',
				[
					'action' => 'insert',
					'id'     => '456',
				],
				[ 'id' => '789' ],
				[],
			],
			'action alias' => [
				'/metform/v1/entries/other/456',
				[
					'action' => 'other',
					'id'     => '456',
				],
				[],
				[ 'action' => 'insert' ],
			],
			'ID alias'     => [
				'/metform/v1/entries/insert/other',
				[
					'action' => 'insert',
					'id'     => 'other',
				],
				[],
				[ 'id' => '456' ],
			],
			'invalid ID'   => [
				'/metform/v1/entries/insert/456',
				[
					'action' => 'insert',
					'id'     => '456',
				],
				[],
				[ 'id' => '456suffix' ],
			],
			'cased alias'  => [
				'/METFORM/v1/entries/other/456',
				[
					'action' => 'other',
					'id'     => '456',
				],
				[],
				[ 'action' => 'INSERT' ],
			],
		];

		foreach ( $requests as $case => [ $route, $url_params, $query_params, $body_params ] ) {
			$subject = new Form();
			$request = new WP_REST_Request( 'POST', $route );
			$request->set_url_params( $url_params );
			$request->set_query_params( $query_params );
			$request->set_body_params( $body_params );

			$response = $subject->capture_form_id( null, [], $request );

			self::assertInstanceOf( WP_Error::class, $response, $case );
			self::assertSame( 'hcaptcha_metform_invalid_form_id', $response->get_error_code(), $case );
			self::assertSame( 400, $response->get_error_data()['status'], $case );
			self::assertSame( 0, $this->get_protected_property( $subject, 'form_id' ), $case );
		}
	}

	/**
	 * Test form ID and action binding through the live MetForm REST route.
	 */
	public function test_rest_route_rejects_overridden_form_id(): void {
		$subject    = new Form();
		$dispatched = 0;
		$intercept  = static function () use ( &$dispatched ): WP_REST_Response {
			++$dispatched;

			return new WP_REST_Response( [ 'dispatched' => true ], 202 );
		};
		add_filter( 'rest_dispatch_request', $intercept );
		// Elementor's default MCP server relies on the shared abilities' registry.
		add_filter( 'mcp_adapter_create_default_server', '__return_false' );

		$previous_server = $GLOBALS['wp_rest_server'] ?? null;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Register routes after MetForm has loaded.
		$GLOBALS['wp_rest_server'] = null;

		try {
			$requests = [
				'body ID'      => new WP_REST_Request( 'POST', '/metform/v1/entries/insert/456' ),
				'query ID'     => new WP_REST_Request( 'POST', '/metform/v1/entries/insert/456' ),
				'JSON ID'      => new WP_REST_Request( 'POST', '/metform/v1/entries/insert/456' ),
				'action alias' => new WP_REST_Request( 'POST', '/metform/v1/entries/other/456' ),
			];
			$requests['body ID']->set_body_params( [ 'id' => '789' ] );
			$requests['query ID']->set_query_params( [ 'id' => '789' ] );
			$requests['JSON ID']->set_header( 'Content-Type', 'application/json' );
			$requests['JSON ID']->set_body( wp_json_encode( [ 'id' => 789 ] ) );
			$requests['action alias']->set_body_params( [ 'action' => 'insert' ] );

			foreach ( $requests as $case => $request ) {
				$response = rest_do_request( $request );

				self::assertSame( 400, $response->get_status(), $case );
				self::assertSame( 'hcaptcha_metform_invalid_form_id', $response->get_data()['code'], $case );
				self::assertSame( 0, $dispatched, $case );
			}

			$response = rest_do_request( new WP_REST_Request( 'POST', '/metform/v1/entries/insert/456' ) );

			self::assertSame( 202, $response->get_status() );
			self::assertSame( [ 'dispatched' => true ], $response->get_data() );
			self::assertSame( 1, $dispatched );
		} finally {
			remove_filter( 'rest_request_before_callbacks', [ $subject, 'capture_form_id' ] );
			remove_filter( 'rest_dispatch_request', $intercept );
			remove_filter( 'mcp_adapter_create_default_server', '__return_false' );
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the previous REST server.
			$GLOBALS['wp_rest_server'] = $previous_server;
		}
	}

	/**
	 * Test successful verification.
	 *
	 * @return void
	 */
	public function test_verify(): void {
		$form_id           = wp_insert_post(
			[
				'post_type'   => 'metform-form',
				'post_status' => 'publish',
				'post_title'  => 'Test MetForm',
			]
		);
		$hcaptcha_response = 'some response';
		$form_data         = [
			'h-captcha-response'     => $hcaptcha_response,
			'hcaptcha-widget-id'     => HCaptcha::widget_id_value(
				[
					'source'  => [ 'metform/metform.php' ],
					'form_id' => $form_id,
				]
			),
			'hcaptcha_metform_nonce' => wp_create_nonce( 'hcaptcha_metform' ),
			'email'                  => 'person@example.com',
		];
		$validation        = [
			'is_valid'  => true,
			'form_data' => $form_data,
			'file_data' => [],
		];
		$request           = new WP_REST_Request( 'POST', '/metform/v1/entries/insert/' . $form_id );
		$request->set_url_params(
			[
				'action' => 'insert',
				'id'     => (string) $form_id,
			]
		);

		$this->prepare_verify_request( $hcaptcha_response );

		$subject = Mockery::mock( Form::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_fields' )->once()->andReturn(
			[
				'email' => (object) [
					'mf_input_label' => 'Email',
					'mf_input_name'  => 'email',
					'widgetType'     => 'mf-email',
				],
			]
		);
		$subject->capture_form_id( null, [], $request );

		self::assertSame( $validation, $subject->verify( $validation ) );
	}

	/**
	 * Test failed verification.
	 *
	 * @return void
	 */
	public function test_verify_failed(): void {
		$form_id    = 123;
		$form_data  = [
			'h-captcha-response'     => 'some response',
			'hcaptcha-widget-id'     => HCaptcha::widget_id_value(
				[
					'source'  => [ 'WordPress' ],
					'form_id' => $form_id,
				]
			),
			'hcaptcha_metform_nonce' => wp_create_nonce( 'hcaptcha_metform' ),
		];
		$validation = [
			'is_valid'  => true,
			'form_data' => $form_data,
		];
		$request    = new WP_REST_Request( 'POST', '/metform/v1/entries/insert/' . $form_id );
		$request->set_url_params(
			[
				'action' => 'insert',
				'id'     => (string) $form_id,
			]
		);
		$subject = Mockery::mock( Form::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_fields' )->once()->andReturn( [] );
		$subject->capture_form_id( null, [], $request );

		$actual = $subject->verify( $validation );

		self::assertFalse( $actual['is_valid'] );
		self::assertSame( 'Bad hCaptcha signature!', $actual['message'] );
	}

	/**
	 * Test preserving an existing validation failure.
	 *
	 * @return void
	 */
	public function test_verify_existing_failure(): void {
		$validation = [
			'is_valid' => false,
			'message'  => 'MetForm validation failed.',
		];
		$subject    = new Form();

		self::assertSame( $validation, $subject->verify( $validation ) );
	}

	/**
	 * Test get_entry() and get_data().
	 *
	 * @return void
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_get_entry_and_get_data(): void {
		$form_id   = wp_insert_post(
			[
				'post_type'   => 'metform-form',
				'post_status' => 'publish',
				'post_title'  => 'Entry processing test',
			]
		);
		$fields    = [
			'first-name'       => (object) [
				'mf_input_label' => 'First name',
				'mf_input_name'  => 'first-name',
				'widgetType'     => 'mf-listing-fname',
			],
			'last-name'        => (object) [
				'mf_input_label' => 'Last name',
				'mf_input_name'  => 'last-name',
				'widgetType'     => 'mf-listing-lname',
			],
			'email'            => (object) [
				'mf_input_label' => 'Email address',
				'mf_input_name'  => 'email',
				'widgetType'     => 'mf-email',
			],
			'other-email'      => (object) [
				'mf_input_label' => 'Secondary email',
				'mf_input_name'  => 'other-email',
				'widgetType'     => 'mf-email',
			],
			'safe-label-email' => (object) [
				'mf_input_label' => 'Security email',
				'mf_input_name'  => 'safe-label-email',
				'widgetType'     => 'mf-email',
			],
			'message'          => (object) [
				'mf_input_label' => 'Message',
				'mf_input_name'  => 'message',
				'widgetType'     => 'mf-textarea',
			],
			'choice'           => (object) [
				'mf_input_label' => '',
				'mf_input_name'  => 'choice',
				'widgetType'     => 'mf-checkbox',
			],
			'empty'            => (object) [
				'mf_input_label' => 'Empty',
				'mf_input_name'  => 'empty',
				'widgetType'     => 'mf-text',
			],
		];
		$form_data = [
			'first-name'             => 'John',
			'last-name'              => 'Doe',
			'email'                  => 'john@sec060-disposable.test',
			'other-email'            => 'john@example.com',
			'safe-label-email'       => 'extra@sec060-disposable.test',
			'message'                => 'Hello world',
			'choice'                 => [ 'One', 'Two' ],
			'empty'                  => '',
			'form_nonce'             => 'metform-nonce',
			'hcaptcha_metform_nonce' => 'hcaptcha-nonce',
			'h-captcha-response'     => 'captcha-response',
		];

		$elements = [];

		foreach ( $fields as $field_name => $field ) {
			$elements[] = [
				'id'         => $field_name,
				'elType'     => 'widget',
				// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				'widgetType' => $field->widgetType,
				'elements'   => [],
				'settings'   => [
					'mf_input_label' => $field->mf_input_label,
					'mf_input_name'  => $field->mf_input_name,
				],
			];
		}

		update_post_meta(
			$form_id,
			'_elementor_data',
			wp_slash(
				wp_json_encode(
					[
						[
							'id'       => 'container',
							'elType'   => 'container',
							'elements' => $elements,
						],
					]
				)
			)
		);

		self::assertEquals( $fields, EntriesAction::instance()->get_fields( $form_id ) );

		$subject = new Form();
		$request = new WP_REST_Request( 'POST', '/metform/v1/entries/insert/' . $form_id );
		$request->set_url_params(
			[
				'action' => 'insert',
				'id'     => (string) $form_id,
			]
		);

		$subject->capture_form_id( null, [], $request );

		$method = $this->set_method_accessibility( $subject, 'get_entry' );
		$entry  = $method->invoke( $subject, $form_data );

		self::assertSame( 'hcaptcha_metform_nonce', $entry['nonce_name'] );
		self::assertSame( 'hcaptcha_metform', $entry['nonce_action'] );
		self::assertSame( 'captcha-response', $entry['h-captcha-response'] );
		self::assertSame( get_post( $form_id )->post_modified_gmt, $entry['form_date_gmt'] );
		self::assertSame( $form_data, $entry['post_data'] );
		self::assertSame(
			[
				'First name'      => 'John',
				'Last name'       => 'Doe',
				'Email address'   => 'john@sec060-disposable.test',
				'Secondary email' => 'john@example.com',
				'Message'         => 'Hello world',
				'choice'          => [ 'One', 'Two' ],
				'name'            => 'John Doe',
				'email'           => 'john@sec060-disposable.test',
			],
			$entry['data']
		);
		self::assertSame( [ 'john@sec060-disposable.test', 'john@example.com', 'extra@sec060-disposable.test' ], $entry['email_addresses'] );
		self::assertArrayNotHasKey( 'Security email', $entry['data'] );
		self::assertSame(
			[
				'source'  => [ 'metform/metform.php' ],
				'form_id' => $form_id,
			],
			$entry['expected_id']
		);
	}

	/**
	 * Test script enqueueing.
	 *
	 * @return void
	 */
	public function test_enqueue_scripts(): void {
		$subject = new Form();

		$subject->enqueue_scripts();
		self::assertFalse( wp_script_is( 'hcaptcha-metform' ) );

		hcaptcha()->form_shown = true;

		$subject->enqueue_scripts();
		self::assertTrue( wp_script_is( 'hcaptcha-metform' ) );
		self::assertStringEndsWith(
			'/assets/js/hcaptcha-metform.min.js',
			wp_scripts()->registered['hcaptcha-metform']->src
		);
	}

	/**
	 * Get a widget registered by the live Elementor instance.
	 *
	 * @param string $widget_name Widget name.
	 *
	 * @return Widget_Base
	 */
	private function get_elementor_widget( string $widget_name ): Widget_Base {
		$widgets_manager = ElementorPlugin::instance()->widgets_manager;
		$widget          = $widgets_manager->get_widget_types( $widget_name );

		if ( 'mf-button' === $widget_name && ! $widget ) {
			WidgetsManifest::instance()->register_widgets();
			$widget = $widgets_manager->get_widget_types( $widget_name );
		}

		self::assertInstanceOf( Widget_Base::class, $widget );

		return $widget;
	}
}
