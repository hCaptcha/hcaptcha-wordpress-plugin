<?php
/**
 * FormTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\Forminator;

use Forminator_Front_Action;
use Forminator_API;
use HCaptcha\Forminator\Form;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use Mockery;
use ReflectionClass;
use ReflectionException;

/**
 * Test Forminator Form.
 *
 * @group forminator
 */
class FormTest extends HCaptchaPluginWPTestCase {
	/** The client validation hint must not authorize payment-resource initialization. */
	public function test_stripe_initialization_requires_proof(): void {
		$subject = new Form();
		$this->stop_payment_json();
		Forminator_Front_Action::$module_id = 5;
		$GLOBALS['wp_current_filter'][]     = 'wp_ajax_nopriv_forminator_update_payment_amount'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reproduce the native dispatcher.
		ob_start();
		try {
			$subject->remove_other_captcha_fields( [ 'stripe_validate_submission' => false ], null );
			self::fail( 'An unverified payment preflight passed the native preparation filter.' );
		} catch ( \RuntimeException $error ) {
			self::assertSame( 'payment-response', $error->getMessage() );
		} finally {
			ob_end_clean();
			array_pop( $GLOBALS['wp_current_filter'] );
		}

		$this->prepare_verify_post( 'hcaptcha_forminator_nonce', 'hcaptcha_forminator' );
		$this->prepare_widget_id( 5 );
		$data                               = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Reuse the native prepared fields.
		$data['stripe_validate_submission'] = false;
		$GLOBALS['wp_current_filter'][]     = 'wp_ajax_forminator_update_payment_amount'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Authenticated dispatcher control.
		try {
			self::assertSame( $data, $subject->remove_other_captcha_fields( $data, null ) );
			self::assertTrue( hcaptcha()->has_result );
		} finally {
			array_pop( $GLOBALS['wp_current_filter'] );
		}
	}

	/**
	 * Native visibility preparation must not upload a protected post image on a payment preflight.
	 *
	 * @param bool $exempt    Whether this saved form is explicitly exempt.
	 * @param bool $signed_in Whether to use the authenticated native dispatcher.
	 * @param bool $borrow    Whether the signed exemption belongs to another form.
	 *
	 * @dataProvider dp_native_payment_preflight_post_image
	 */
	public function test_native_payment_preflight_stops_post_image( bool $exempt, bool $signed_in, bool $borrow ): void {
		if ( $signed_in ) {
			wp_set_current_user(
				self::factory()->user->create(
					[
						'user_login' => wp_generate_password( 12, false ),
						'user_email' => wp_generate_password( 12, false ) . '@example.com',
					]
				)
			);
		}
		$form_id = Forminator_API::add_form( 'Payment upload boundary' );
		if ( $exempt ) {
			add_filter(
				'hcap_protect_form',
				static function ( $protect, $source, $id ) use ( $form_id, $borrow ) {
					return HCaptcha::get_class_source( Form::class ) === $source && $id === $form_id + ( $borrow ? 1 : 0 ) ? false : $protect;
				},
				10,
				3
			);
		}
		$field_id = Forminator_API::add_form_field(
			$form_id,
			'postdata',
			[
				'field_label' => 'Post',
				'post_image'  => true,
			]
		);
		self::assertIsString( $field_id );
		$uploads = 0;
		$objects = new \ReflectionProperty( \Forminator_Core::class, 'field_objects' );
		$objects->setAccessible( true );
		$original = $objects->getValue();
		$fields   = $original;
		$field    = Mockery::mock( $fields['postdata'] )->makePartial();
		$field->shouldReceive( 'upload_post_image' )->andReturnUsing(
			static function () use ( &$uploads ): array {
				++$uploads;

				return [
					'attachment_id' => 0,
					'uploaded_file' => 0,
				];
			}
		);
		$fields['postdata'] = $field;
		$objects->setValue( null, $fields );
		new Form();
		$this->stop_payment_json();
		$_POST                               = [
			'action'                     => 'forminator_update_payment_amount',
			'form_id'                    => $form_id,
			'forminator_nonce'           => wp_create_nonce( 'forminator_submit_form' . $form_id ),
			'stripe_validate_submission' => false,
			HCaptcha::HCAPTCHA_WIDGET_ID => HCaptcha::widget_id_value(
				[
					'source'  => HCaptcha::get_class_source( Form::class ),
					'form_id' => $form_id + ( $borrow ? 1 : 0 ),
				]
			),
		];
		$_FILES[ $field_id . '-post-image' ] = [
			'name'     => 'example.jpg',
			'tmp_name' => 'native-upload-fixture',
			'error'    => UPLOAD_ERR_OK,
			'size'     => 12,
		];
		\Forminator_CForm_Front_Action::$is_fields_visibility_checked = false;
		ob_start();
		try {
			do_action( 'wp_ajax_' . ( $signed_in ? '' : 'nopriv_' ) . 'forminator_update_payment_amount' );
		} catch ( \RuntimeException $error ) {
			self::assertSame( 'payment-response', $error->getMessage() );
		} finally {
			ob_end_clean();
			unset( $_FILES[ $field_id . '-post-image' ] );
			$objects->setValue( null, $original );
			wp_set_current_user( 0 );
		}
		self::assertSame( $exempt && ! $borrow ? 1 : 0, $uploads );
	}

	/**
	 * Protected and explicitly exempt forms use both current native authentication paths.
	 *
	 * @return array
	 */
	public function dp_native_payment_preflight_post_image(): array {
		return [
			'protected visitor'  => [ false, false, false ],
			'protected member'   => [ false, true, false ],
			'exempt visitor'     => [ true, false, false ],
			'exempt member'      => [ true, true, false ],
			'borrowed exemption' => [ true, false, true ],
		];
	}

	/** Preserve native AJAX response semantics while stopping execution in the test. */
	private function stop_payment_json(): void {
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function (): void {
					throw new \RuntimeException( 'payment-response' );
				};
			}
		);
	}

	/** Empty file controls remain valid on all payment preflight actions and authentication states. */
	public function test_payment_preflights_accept_empty_file_controls(): void {
		$subject                         = new Form();
		$_FILES['postdata-1-post-image'] = [
			'name'  => '',
			'error' => UPLOAD_ERR_NO_FILE,
		];
		try {
			$subject->reject_payment_uploads();
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Inspect the native empty-file fixture.
			self::assertSame( UPLOAD_ERR_NO_FILE, $_FILES['postdata-1-post-image']['error'] );
		} finally {
			unset( $_FILES['postdata-1-post-image'] );
		}
		foreach ( [ 'forminator_pp_create_order', 'forminator_update_payment_amount', 'forminator_check_stripe_checkout_session_status' ] as $action ) {
			self::assertSame( 0, has_action( 'wp_ajax_' . $action, [ $subject, 'reject_payment_uploads' ] ) );
			self::assertSame( 0, has_action( 'wp_ajax_nopriv_' . $action, [ $subject, 'reject_payment_uploads' ] ) );
		}
	}

	/** Stripe's independent initialization proof must leave the form timing token for final submission. */
	public function test_stripe_initialization_preserves_form_timing_token(): void {
		$subject = new Form();
		$this->prepare_verify_post( 'hcaptcha_forminator_nonce', 'hcaptcha_forminator' );
		$this->prepare_widget_id( 5 );
		remove_all_filters( 'hcap_verify_fst_token' );
		$payload = [
			'post_id'   => 123,
			'issued_at' => time() - 10,
			'ttl'       => 600,
			'token_id'  => str_repeat( 'a', 32 ),
		];
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Native legacy timing-token fixture.
		$data                    = base64_encode( wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		$sig                     = wp_hash( $data );
		$_POST['hcap_fst_token'] = $data . '-' . $sig;
		set_transient( 'hcap_fst_nonce_' . $sig, $payload, 600 );
		Forminator_Front_Action::$module_id = 5;
		$GLOBALS['wp_current_filter'][]     = 'wp_ajax_nopriv_forminator_update_payment_amount'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Native dispatcher fixture.
		try {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Reuse the native prepared fields.
			$subject->remove_other_captcha_fields( $_POST, null );
			self::assertSame( $payload, get_transient( 'hcap_fst_nonce_' . $sig ) );
			$_POST['hcap_fst_token'] = $data . '-' . $sig;
			self::assertTrue( ( new \HCaptcha\Helpers\FormSubmitTime() )->verify_token( 0 ) );
		} finally {
			array_pop( $GLOBALS['wp_current_filter'] );
		}
	}

	/**
	 * Plugin relative path.
	 *
	 * @var string
	 */
	protected static $plugin = 'forminator/forminator.php';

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
	 * Test rendering through the live Forminator API and frontend renderer.
	 *
	 * @noinspection PhpUndefinedFunctionInspection*/
	public function test_live_form_render(): void {
		$api_file = wp_normalize_path( ( new ReflectionClass( Forminator_API::class ) )->getFileName() );

		self::assertTrue( is_plugin_active( static::$plugin ) );
		self::assertStringStartsWith( wp_normalize_path( WP_PLUGIN_DIR . '/forminator/' ), $api_file );

		$form_id = Forminator_API::add_form( 'hCaptcha integration form' );

		self::assertIsInt( $form_id );

		$field_id = Forminator_API::add_form_field(
			$form_id,
			'text',
			[
				'field_label' => 'Name',
				'placeholder' => 'Name',
			]
		);

		self::assertIsString( $field_id );

		new Form();

		$html = forminator_form( $form_id );

		self::assertStringContainsString( 'forminator-custom-form-' . $form_id, $html );
		self::assertStringContainsString( 'name="text-1"', $html );
		self::assertStringContainsString( 'class="h-captcha"', $html );
		self::assertStringContainsString( 'hcaptcha_forminator_nonce', $html );
	}

	/**
	 * Poll and quiz answers use the same render filters as custom form fields.
	 *
	 * @param string $type Module type.
	 * @dataProvider dp_non_form_modules
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_non_form_modules( string $type ): void {
		$answers = [
			[
				'element_id' => 'answer-1',
				'title'      => 'Red',
				'value'      => 'red',
				'correct'    => true,
			],
			[
				'element_id' => 'answer-2',
				'title'      => 'Blue',
				'value'      => 'blue',
				'correct'    => false,
			],
		];
		$config  = [
			'formName'      => 'Colours',
			'poll-question' => 'Colour?',
			'enable-ajax'   => false,
			'use_ajax_load' => false,
			'form-type'     => 'knowledge',
		];

		if ( 'poll' === $type ) {
			$id = Forminator_API::add_poll( 'Colours', $answers, $config );
		} else {
			$question = [
				'title'   => 'Colour?',
				'slug'    => 'one',
				'type'    => 'knowledge',
				'answers' => $answers,
			];
			$id       = Forminator_API::add_quiz( 'Colours', 'knowledge', [ $question ], [], $config );
		}

		self::assertIsInt( $id );
		new Form();

		$html = 'poll' === $type ? forminator_poll( $id ) : forminator_quiz( $id );

		self::assertStringContainsString( 'Red', $html );
		self::assertStringContainsString( 'Blue', $html );
		self::assertStringNotContainsString( '<h-captcha', $html );
	}

	/**
	 * Modules that have no contact form fields.
	 *
	 * @return array
	 */
	public function dp_non_form_modules(): array {
		return [
			'poll' => [ 'poll' ],
			'quiz' => [ 'quiz' ],
		];
	}

	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		unset( $GLOBALS['current_screen'] );

		parent::tearDown();
	}

	/**
	 * Test constructor and init hooks.
	 */
	public function test_constructor_and_init_hooks(): void {
		$subject = new Form();

		self::assertSame( 10, has_action( 'forminator_before_form_render', [ $subject, 'before_form_render' ] ) );
		self::assertSame( 10, has_filter( 'forminator_render_button_markup', [ $subject, 'add_hcaptcha' ] ) );
		self::assertSame( 10, has_filter( 'forminator_cform_form_is_submittable', [ $subject, 'verify' ] ) );

		self::assertSame( 0, has_filter( 'hcap_print_hcaptcha_scripts', [ $subject, 'print_hcaptcha_scripts' ] ) );

		self::assertSame( 9, has_action( 'wp_print_footer_scripts', [ $subject, 'enqueue_scripts' ] ) );
		self::assertSame( 10, has_action( 'admin_enqueue_scripts', [ $subject, 'admin_enqueue_scripts' ] ) );

		self::assertSame( 10, has_filter( 'forminator_field_markup', [ $subject, 'replace_hcaptcha_field' ] ) );
		self::assertSame( 10, has_filter( 'forminator_prepared_data', [ $subject, 'remove_other_captcha_fields' ] ) );
	}

	/**
	 * Test before_form_render().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_before_form_render(): void {
		$id            = 5;
		$form_type     = 'custom-form';
		$post_id       = 123;
		$form_fields   = [
			[
				'type' => 'some',
			],
			[
				'type'             => 'captcha',
				'captcha_provider' => 'hcaptcha',
			],
		];
		$form_settings = [ 'some form settings' ];

		$subject = new Form();

		$subject->before_form_render( $id, $form_type, $post_id, $form_fields, $form_settings );

		self::assertTrue( $this->get_protected_property( $subject, 'has_hcaptcha_field' ) );
		self::assertSame( $id, $this->get_protected_property( $subject, 'form_id' ) );

		$subject->before_form_render( $id, $form_type, $post_id, [], $form_settings );

		self::assertFalse( $this->get_protected_property( $subject, 'has_hcaptcha_field' ) );
		self::assertSame( $id, $this->get_protected_property( $subject, 'form_id' ) );
	}

	/**
	 * Test add_hcaptcha().
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_add_hcaptcha(): void {
		$form_id   = 5;
		$hcap_form = $this->get_hcap_form(
			[
				'action' => 'hcaptcha_forminator',
				'name'   => 'hcaptcha_forminator_nonce',
				'id'     => [
					'source'  => [ 'forminator/forminator.php' ],
					'form_id' => $form_id,
				],
			]
		);
		$html      = '<form>Some content<button>Submit</button></form>';
		$expected  = str_replace( '<button ', $hcap_form . '<button ', $html );

		$subject = new Form();

		$this->set_protected_property( $subject, 'form_id', $form_id );

		self::assertSame( $html, $subject->add_hcaptcha( $html ) );

		$this->set_protected_property( $subject, 'has_hcaptcha_field', true );

		self::assertSame( $expected, $subject->add_hcaptcha( $html ) );
	}

	/** PayPal hides the regular submit row, including its descendants. */
	public function test_add_hcaptcha_for_paypal(): void {
		$subject = new Form();
		$subject->before_form_render( 5, 'custom-form', 1, [], [] );
		$submit = '<div class="forminator-row forminator-row-last"><button class="forminator-button-submit">Send</button></div>';
		$paypal = '<div class="forminator-row forminator-paypal-row"><div id="paypal-button-container"></div></div>';
		$html   = $subject->add_hcaptcha( $submit ) . $subject->add_hcaptcha( $paypal );
		self::assertStringEndsWith( $submit . $paypal, $html );
		self::assertSame( 1, substr_count( $html, 'name="hcaptcha-widget-id"' ) );
	}

	/**
	 * Test verify() with a bad response.
	 *
	 * @return void
	 */
	public function test_verify_no_success(): void {
		$id            = 5;
		$form_settings = [ 'some form settings' ];
		$error_message = 'The hCaptcha is invalid.';
		$module_object = (object) [
			'fields' => [
				(object) [
					'raw' => [
						'captcha_provider' => 'hcaptcha',
					],
				],
			],
		];
		$expected      = [
			'can_submit' => false,
			'error'      => $error_message,
		];

		$this->prepare_verify_post(
			'hcaptcha_forminator_nonce',
			'hcaptcha_forminator',
			false
		);
		$this->prepare_widget_id( $id );

		Forminator_Front_Action::$module_object = $module_object;

		$subject = new Form();

		self::assertSame( $expected, $subject->verify( true, $id, $form_settings ) );
		self::assertEquals( (object) [ 'fields' => [] ], $module_object );
	}

	/**
	 * Test verify().
	 *
	 * @return void
	 */
	public function test_verify(): void {
		$id            = 5;
		$form_settings = [ 'some form settings' ];
		$module_object = (object) [
			'fields' => [
				(object) [
					'raw' => [
						'element_id'  => 'name-1',
						'type'        => 'name',
						'field_label' => 'First Name',
					],
				],
				(object) [
					'raw' => [
						'element_id'  => 'email-1',
						'type'        => 'email',
						'field_label' => 'Email Address',
					],
				],
				(object) [
					'raw' => [
						'element_id'  => 'textarea-1',
						'type'        => 'textarea',
						'field_label' => 'Message',
					],
				],
				(object) [
					'raw' => [
						'element_id'  => 'hidden-1',
						'type'        => 'hidden',
						'field_label' => 'Hidden',
					],
				],
				(object) [
					'raw' => [
						'element_id'       => 'captcha-1',
						'type'             => 'captcha',
						'captcha_provider' => 'hcaptcha',
					],
				],
			],
		];

		$expected_fields = $module_object->fields;

		array_pop( $expected_fields );

		$this->prepare_verify_post(
			'hcaptcha_forminator_nonce',
			'hcaptcha_forminator'
		);
		$this->prepare_widget_id( $id );

		Forminator_Front_Action::$module_object = $module_object;

		$subject = new Form();

		self::assertTrue( $subject->verify( true, $id, $form_settings ) );
		self::assertEquals( (object) [ 'fields' => $expected_fields ], $module_object );
	}

	/**
	 * Print the spacing rule for paginated forms.
	 */
	public function test_print_inline_styles(): void {
		ob_start();
		( new Form() )->print_inline_styles();

		self::assertStringContainsString( '.forminator-pagination--content~h-captcha', ob_get_clean() );
	}

	/**
	 * Every accepted native email must pass the disposable-email policy.
	 *
	 * @param string $first   First email value.
	 * @param string $second  Second email value.
	 * @param bool   $blocked Whether the submission is rejected.
	 * @dataProvider dp_sec060_email_policy
	 */
	public function test_sec060_email_policy( string $first, string $second, bool $blocked ): void {
		$form_id                                = 5;
		Forminator_Front_Action::$module_object = (object) [
			'fields' => [
				(object) [
					'raw' => [
						'element_id'  => 'email-1',
						'type'        => 'email',
						'field_label' => 'Registration email',
					],
				],
				(object) [
					'raw' => [
						'element_id'  => 'email-2',
						'type'        => 'email',
						'field_label' => 'Alternate email',
					],
				],
			],
		];
		$_POST['email-1']                       = $first;
		$_POST['email-2']                       = $second;
		$this->prepare_verify_post( 'hcaptcha_forminator_nonce', 'hcaptcha_forminator' );
		$this->prepare_widget_id( $form_id );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		set_transient( 'hcaptcha_disposable_email_blocklist', [ 'sec060-disposable.test' => true ] );

		$expected = $blocked
			? [
				'can_submit' => false,
				'error'      => 'Please use a permanent email address.',
			]
			: true;

		self::assertSame( $expected, ( new Form() )->verify( true, $form_id, [] ) );
	}

	/**
	 * Native registration and secondary email controls.
	 *
	 * @return array
	 */
	public function dp_sec060_email_policy(): array {
		return [
			'blocked registration email' => [ 'reader@sec060-disposable.test', 'reader@example.com', true ],
			'blocked secondary email'    => [ 'reader@example.com', 'reader@sec060-disposable.test', true ],
			'permanent emails'           => [ 'reader@example.com', 'other@example.com', false ],
		];
	}

	/**
	 * Test verify() when widget id is missing.
	 *
	 * @return void
	 */
	public function test_verify_missing_widget_id(): void {
		$id            = 5;
		$form_settings = [ 'some form settings' ];
		$error_message = 'Bad hCaptcha signature!';
		$module_object = (object) [
			'fields' => [],
		];
		$expected      = [
			'can_submit' => false,
			'error'      => $error_message,
		];

		$this->prepare_verify_post(
			'hcaptcha_forminator_nonce',
			'hcaptcha_forminator'
		);

		unset( $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] );

		Forminator_Front_Action::$module_object = $module_object;

		$subject = new Form();

		self::assertSame( $expected, $subject->verify( true, $id, $form_settings ) );
	}

	/**
	 * Test print_hcaptcha_scripts().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_print_hcaptcha_scripts(): void {
		wp_enqueue_script(
			'forminator-hcaptcha',
			'forminator-hcaptcha.js',
			[],
			'1.0.0',
			true
		);

		self::assertTrue( wp_script_is( 'forminator-hcaptcha' ) );
		self::assertTrue( wp_script_is( 'forminator-hcaptcha', 'registered' ) );

		$subject = new Form();

		$this->set_protected_property( $subject, 'has_hcaptcha_field', true );

		self::assertTrue( $subject->print_hcaptcha_scripts( false ) );

		self::assertFalse( wp_script_is( 'forminator-hcaptcha' ) );
		self::assertFalse( wp_script_is( 'forminator-hcaptcha', 'registered' ) );

		$this->set_protected_property( $subject, 'has_hcaptcha_field', false );

		self::assertFalse( $subject->print_hcaptcha_scripts( false ) );

		set_current_screen( 'forminator_page_forminator-cform' );

		self::assertTrue( $subject->print_hcaptcha_scripts( false ) );
	}

	/**
	 * Test enqueue_scripts().
	 *
	 * @return void
	 */
	public function test_enqueue_scripts(): void {
		$handle = 'hcaptcha-forminator';

		$subject = new Form();

		self::assertFalse( wp_script_is( $handle ) );

		$subject->enqueue_scripts();

		self::assertFalse( wp_script_is( $handle ) );

		hcaptcha()->form_shown = true;

		$subject->enqueue_scripts();

		self::assertTrue( wp_script_is( $handle ) );
	}

	/**
	 * Test admin_enqueue_scripts().
	 *
	 * @return void
	 * @noinspection JsonEncodingApiUsageInspection
	 */
	public function test_admin_enqueue_scripts(): void {
		$admin_handle   = 'admin-forminator';
		$notice         = HCaptcha::get_hcaptcha_plugin_notice();
		$params         = [
			'noticeLabel'       => $notice['label'],
			'noticeDescription' => html_entity_decode( $notice['description'] ),
		];
		$expected_extra = [
			'group' => 1,
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			'data'  => 'var HCaptchaForminatorObject = ' . json_encode( $params, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ';',
		];

		$subject = Mockery::mock( Form::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_forminator_admin_page' )->andReturn( true );

		self::assertFalse( wp_script_is( $admin_handle ) );

		$subject->admin_enqueue_scripts();

		self::assertTrue( wp_script_is( $admin_handle ) );

		$script = wp_scripts()->registered[ $admin_handle ];

		self::assertSame( HCAPTCHA_URL . '/assets/js/admin-forminator.min.js', $script->src );
		self::assertSame( [ 'jquery' ], $script->deps );
		self::assertSame( HCAPTCHA_VERSION, $script->ver );
		self::assertSame( $expected_extra, $script->extra );

		self::assertTrue( wp_style_is( $admin_handle ) );

		$style = wp_styles()->registered[ $admin_handle ];

		self::assertSame( HCAPTCHA_URL . '/assets/css/admin-forminator.min.css', $style->src );
		self::assertSame( [], $style->deps );
		self::assertSame( HCAPTCHA_VERSION, $style->ver );
	}

	/**
	 * Test admin_enqueue_scripts() when not on the Forminator page.
	 *
	 * @return void
	 */
	public function test_admin_enqueue_scripts_not_on_forminator_page(): void {
		$admin_handle = 'admin-forminator';

		wp_dequeue_script( $admin_handle );
		wp_deregister_script( $admin_handle );

		$subject = Mockery::mock( Form::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_forminator_admin_page' )->andReturn( false );

		self::assertFalse( wp_script_is( $admin_handle ) );

		$subject->admin_enqueue_scripts();

		self::assertFalse( wp_script_is( $admin_handle ) );
	}

	/**
	 * Test replace_hcaptcha_field().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_replace_hcaptcha_field(): void {
		$form_id        = 5;
		$hcap_form      = $this->get_hcap_form(
			[
				'action' => 'hcaptcha_forminator',
				'name'   => 'hcaptcha_forminator_nonce',
				'id'     => [
					'source'  => [ 'forminator/forminator.php' ],
					'form_id' => $form_id,
				],
			]
		);
		$html           = 'some html';
		$some_field     = [
			'type' => 'some',
		];
		$hcaptcha_field = [
			'type'             => 'captcha',
			'captcha_provider' => 'hcaptcha',
		];
		$front_instance = Mockery::mock( 'Forminator_CForm_Front' );

		$subject = Mockery::mock( Form::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$this->set_protected_property( $subject, 'form_id', $form_id );

		self::assertSame( $html, $subject->replace_hcaptcha_field( $html, $some_field, $front_instance ) );
		self::assertSame( $hcap_form, $subject->replace_hcaptcha_field( $html, $hcaptcha_field, $front_instance ) );
	}

	/**
	 * Payment preparation checks the submitted widget before removing native protection.
	 */
	public function test_payment_preparation(): void {
		$subject = new Form();
		$verify  = $this->set_method_accessibility( $subject, 'verify_payment' );
		self::assertNotNull( $verify->invoke( $subject, [], 5 ) );

		$this->prepare_verify_post( 'hcaptcha_forminator_nonce', 'hcaptcha_forminator' );
		$this->prepare_widget_id( 5 );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Reuse the simulated form fields as JSON payment data.
		$data = $_POST;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp_current_filter'][]                    = 'wp_ajax_nopriv_forminator_pp_create_order';
		Forminator_Front_Action::$module_id                = 5;
		Forminator_Front_Action::$info['captcha_settings'] = [ 'type' => 'captcha' ];

		try {
			self::assertSame( $data, $subject->remove_other_captcha_fields( $data, null ) );
			self::assertSame( [], Forminator_Front_Action::$info['captcha_settings'] );
		} finally {
			array_pop( $GLOBALS['wp_current_filter'] );
		}

		$_POST                                  = $data;
		Forminator_Front_Action::$module_object = (object) [ 'fields' => [] ];
		self::assertTrue( $subject->verify( true, 5, [] ) );
		$binding = $this->set_method_accessibility( $subject, 'payment_binding' )->invoke( $subject, 5 );
		self::assertNull( \HCaptcha\Forminator\PaymentGrant::redeem( $data['h-captcha-response'], $binding ) );
	}

	/**
	 * Competing fields are absent from both markup and submission validation.
	 */
	public function test_other_captcha_fields_are_removed(): void {
		$subject        = new Form();
		$front_instance = Mockery::mock( 'Forminator_CForm_Front' );
		$recaptcha      = [
			'type'             => 'captcha',
			'captcha_provider' => 'recaptcha',
		];
		$turnstile      = [
			'type'             => 'captcha',
			'captcha_provider' => 'turnstile',
		];
		$hcaptcha       = [
			'type'             => 'captcha',
			'captcha_provider' => 'hcaptcha',
		];
		$module         = (object) [
			'fields' => [
				(object) [ 'raw' => $recaptcha ],
				(object) [ 'raw' => $turnstile ],
				(object) [ 'raw' => $hcaptcha ],
			],
		];

		$text     = [ 'type' => 'text' ];
		$wrappers = [
			[ 'fields' => [ $recaptcha, $text ] ],
			[ 'fields' => [ $turnstile ] ],
			[ 'fields' => [ $hcaptcha ] ],
		];

		self::assertSame(
			[
				[ 'fields' => [ $text ] ],
				[ 'fields' => [ $hcaptcha ] ],
			],
			array_values( apply_filters( 'forminator_cform_render_fields', $wrappers, 5 ) )
		);
		self::assertSame( '', $subject->replace_hcaptcha_field( 'native widget', $recaptcha, $front_instance ) );
		self::assertSame( '', $subject->replace_hcaptcha_field( 'native widget', $turnstile, $front_instance ) );
		self::assertSame( [], $subject->remove_other_captcha_fields( [], $module ) );
		self::assertCount( 1, $module->fields );
		self::assertSame( $hcaptcha, end( $module->fields )->raw );
	}

	/**
	 * Forminator does not check the token of a competing CAPTCHA that hCaptcha replaced.
	 *
	 * @param string $provider Native CAPTCHA provider.
	 * @param bool   $cleared  Whether the native CAPTCHA check is skipped.
	 *
	 * @dataProvider dp_test_clear_other_captcha_settings
	 */
	public function test_clear_other_captcha_settings( string $provider, bool $cleared ): void {
		$subject  = new Form();
		$settings = [
			'type'             => 'captcha',
			'element_id'       => 'captcha-1',
			'captcha_provider' => $provider,
		];
		$previous = Forminator_Front_Action::$info['captcha_settings'] ?? [];

		Forminator_Front_Action::$info['captcha_settings'] = $settings;

		try {
			self::assertSame( [ 'data' ], $subject->remove_other_captcha_fields( [ 'data' ], null ) );
			self::assertSame( $cleared ? [] : $settings, Forminator_Front_Action::$info['captcha_settings'] );
		} finally {
			Forminator_Front_Action::$info['captcha_settings'] = $previous;
		}
	}

	/**
	 * Data provider for test_clear_other_captcha_settings().
	 *
	 * @return array
	 */
	public function dp_test_clear_other_captcha_settings(): array {
		return [
			'recaptcha' => [ 'recaptcha', true ],
			'turnstile' => [ 'turnstile', true ],
			'hcaptcha'  => [ 'hcaptcha', false ],
		];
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
		$id = $id ?: [
			'source'  => [ 'forminator/forminator.php' ],
			'form_id' => $form_id,
		];

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $id );
	}

	/**
	 * Values lost in callbacks of other plugins must not stop a form.
	 *
	 * @return void
	 */
	public function test_lost_filter_values(): void {
		$subject = new Form();

		// Forminator's own callbacks of these filters need more than this.
		self::assertSame( [], $subject->filter_editor_data( null ) );
		self::assertSame( [], $subject->filter_captcha_wrappers( null ) );
		self::assertSame( [], apply_filters( 'forminator_custom_form_submit_errors', null, '1', null ) );
	}

	/**
	 * Only the form builder uses the plugin-managed hCaptcha configuration.
	 */
	public function test_editor_uses_plugin_settings(): void {
		new Form();

		$data = [
			'hasHCaptcha'  => false,
			'hasTurnstile' => false,
		];

		foreach ( [ 'cform', 'cform-wizard', 'settings', 'other' ] as $screen ) {
			set_current_screen( 'forminator_page_forminator-' . $screen );

			$result = apply_filters( 'forminator_data', $data );

			self::assertSame( in_array( $screen, [ 'cform', 'cform-wizard' ], true ), $result['hasHCaptcha'] );
			self::assertFalse( $result['hasTurnstile'] );
		}
	}

	/**
	 * Test is_forminator_admin_page().
	 *
	 * @return void
	 * @noinspection DisconnectedForeachInstructionInspection
	 */
	public function test_is_forminator_admin_page(): void {
		$forminator_admin_pages = [
			'forminator_page_forminator-cform',
			'forminator_page_forminator-cform-wizard',
			'forminator_page_forminator-settings',
		];

		$subject = Mockery::mock( Form::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		self::assertFalse( $subject->is_forminator_admin_page() );

		set_current_screen( 'some' );

		self::assertFalse( $subject->is_forminator_admin_page() );

		foreach ( $forminator_admin_pages as $page ) {
			set_current_screen( $page );

			self::assertTrue( $subject->is_forminator_admin_page() );
		}
	}

	/** Verify that unverified uploads stop before native handlers. */
	public function test_forminator_temporary_upload(): void {
		$subject          = new Form();
		$_POST['form_id'] = '5';
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function () {};
			}
		);
		self::assertSame( 0, has_action( 'wp_ajax_nopriv_forminator_multiple_file_upload', [ $subject, 'verify_upload' ] ) );

		ob_start();
		$subject->verify_upload();
		$response = json_decode( (string) ob_get_clean(), true );

		self::assertFalse( $response['success'] );
	}
}
