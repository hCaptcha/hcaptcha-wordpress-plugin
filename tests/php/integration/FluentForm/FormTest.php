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

namespace HCaptcha\Tests\Integration\FluentForm;

use FluentForm\App\Models\Form as FluentForm;
use FluentForm\App\Models\FormMeta;
use FluentForm\App\Modules\Acl\Acl;
use FluentForm\App\Services\GlobalSettings\GlobalSettingsService;
use HCaptcha\FluentForm\Form;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\NativeCaptcha\OptionFilter;
use HCaptcha\Settings\General;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use Mockery;
use ReflectionClass;
use ReflectionException;
use stdClass;

/**
 * Test FluentForm.
 *
 * @group fluentform
 */
class FormTest extends HCaptchaPluginWPTestCase {

	/**
	 * Plugin relative path.
	 *
	 * @var string
	 */
	protected static $plugin = 'fluentform/fluentform.php';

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
	 * Test rendering through the live Fluent Forms model and shortcode.
	 *
	 * @noinspection PhpUndefinedFieldInspection
	 */
	public function test_live_form_render(): void {
		update_option( 'hcaptcha_settings', [ 'fluent_status' => [ 'form' ] ] );
		hcaptcha()->init_hooks();
		$integration = new Form();

		$model_file = wp_normalize_path( ( new ReflectionClass( FluentForm::class ) )->getFileName() );
		$form       = $this->create_fluent_form();

		self::assertTrue( is_plugin_active( static::$plugin ) );
		self::assertStringStartsWith( wp_normalize_path( WP_PLUGIN_DIR . '/fluentform/' ), $model_file );
		self::assertSame( 9, has_action( 'fluentform/render_item_submit_button', [ $integration, 'add_hcaptcha' ] ) );

		$html = do_shortcode( '[fluentform id="' . $form->id . '"]' );

		self::assertStringContainsString( 'frm-fluent-form', $html );
		self::assertStringContainsString( 'name="name"', $html );
		self::assertStringContainsString( 'class="h-captcha"', $html );
		self::assertStringContainsString( 'hcaptcha_fluentform_nonce', $html );
	}

	/**
	 * Test constructor and init hooks.
	 */
	public function test_constructor_and_init_hooks(): void {
		$subject = new Form();

		self::assertSame(
			10,
			has_filter( 'pre_option', [ $subject, 'pre_option' ] )
		);
		self::assertSame(
			10,
			has_action( 'fluentform/rendering_field_html_hcaptcha', [ $subject, 'render_field_hcaptcha' ] )
		);
		self::assertSame(
			9,
			has_action( 'fluentform/render_item_submit_button', [ $subject, 'add_hcaptcha' ] )
		);
		self::assertSame(
			10,
			has_action( 'fluentform/validation_errors', [ $subject, 'verify' ] )
		);
		self::assertSame(
			10,
			has_action( 'fluentform/submission_inserted', [ $subject, 'submission_inserted' ] )
		);
		self::assertSame(
			10,
			has_filter( 'fluentform/rendering_form', [ $subject, 'fluentform_rendering_form_filter' ] )
		);
		self::assertSame(
			10,
			has_filter( 'fluentform/has_hcaptcha', [ $subject, 'fluentform_has_hcaptcha' ] )
		);
		self::assertSame( 10, has_filter( 'fluentform/disable_captcha', [ $subject, 'disable_other_captcha' ] ) );
		self::assertSame( PHP_INT_MAX, has_filter( 'fluentform/rendering_field_data_recaptcha', [ $subject, 'select_native_captcha_form' ] ) );
		self::assertSame( PHP_INT_MAX, has_filter( 'fluentform/rendering_field_data_turnstile', [ $subject, 'select_native_captcha_form' ] ) );
		self::assertSame( 10, has_filter( 'hcap_mask_native_captcha', [ $subject, 'mask_native_captcha' ] ) );
		self::assertSame( 10, has_action( 'fluentform/after_form_render', [ $subject, 'reset_native_captcha_form' ] ) );
		self::assertSame(
			0,
			has_filter( 'hcap_print_hcaptcha_scripts', [ $subject, 'print_hcaptcha_scripts' ] )
		);
		self::assertSame(
			9,
			has_action( 'wp_print_footer_scripts', [ $subject, 'print_footer_scripts' ] )
		);
		self::assertSame(
			10,
			has_action( 'admin_enqueue_scripts', [ $subject, 'admin_enqueue_scripts' ] )
		);
		self::assertSame(
			20,
			has_action( 'wp_head', [ $subject, 'print_inline_styles' ] )
		);
	}

	/**
	 * Fluent Forms validates only our CAPTCHA on protected forms.
	 */
	public function test_disable_other_captcha(): void {
		$subject = new Form();
		$form    = (object) [ 'id' => 1 ];

		self::assertTrue( apply_filters( 'fluentform/disable_captcha', false, $form, 'recaptcha' ) ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Fluent Forms hook.
		self::assertTrue( apply_filters( 'fluentform/disable_captcha', false, $form, 'turnstile' ) ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Fluent Forms hook.
		self::assertTrue( $subject->disable_other_captcha( false, $form, 'hcaptcha' ) );
		self::assertTrue( $subject->mask_native_captcha( true, [ 'fluent_form' ] ) );
	}

	/**
	 * Forms that hCaptcha does not verify in this request keep the native reCAPTCHA or Turnstile.
	 *
	 * @param string $reason Why hCaptcha does not verify the form.
	 *
	 * @return void
	 * @dataProvider dp_test_unverified_form_keeps_native_captcha
	 */
	public function test_unverified_form_keeps_native_captcha( string $reason ): void {
		$form    = (object) [ 'id' => 7 ];
		$subject = Mockery::mock( Form::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_conversational_form' )->andReturn( false );

		if ( 'excluded form' === $reason ) {
			$subject->shouldReceive( 'is_login_form' )->andReturn( false );
			add_filter(
				'hcap_protect_form',
				static function ( $protect, $source, $form_id ) {
					return 7 === $form_id ? false : $protect;
				},
				10,
				3
			);
		} else {
			$subject->shouldReceive( 'is_login_form' )->andReturn( true );
			$subject->shouldReceive( 'is_login_limit_exceeded' )->andReturn( false );
		}

		// Validation: Fluent Forms checks its own provider and reads unmasked keys.
		self::assertFalse( $subject->disable_other_captcha( false, $form, 'recaptcha' ) );
		self::assertFalse( $subject->mask_native_captcha( true, [ 'fluent_form' ] ) );
		self::assertTrue( $subject->mask_native_captcha( true, [ 'otter_form' ] ) );
		self::assertTrue( $subject->disable_other_captcha( false, $form, 'hcaptcha' ) );

		// The keys are masked again once Fluent Forms has checked them; verify() resets the same way.
		$subject->reset_native_captcha_form();
		self::assertTrue( $subject->mask_native_captcha( true, [ 'fluent_form' ] ) );

		// Rendering: the native field gets the keys for this form only.
		self::assertSame( [ 'element' => 'turnstile' ], $subject->select_native_captcha_form( [ 'element' => 'turnstile' ], $form ) );
		self::assertFalse( $subject->mask_native_captcha( true, [ 'fluent_form' ] ) );

		$subject->reset_native_captcha_form();
		self::assertTrue( $subject->mask_native_captcha( true, [ 'fluent_form' ] ) );
	}

	/**
	 * A conversational form never renders the native field, so Fluent Forms does not check it.
	 *
	 * @return void
	 */
	public function test_conversational_form_does_not_keep_native_captcha(): void {
		$form    = (object) [ 'id' => 9 ];
		$subject = Mockery::mock( Form::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_conversational_form' )->with( 9 )->andReturn( true );
		$subject->shouldReceive( 'is_login_form' )->andReturn( true );
		$subject->shouldReceive( 'is_login_limit_exceeded' )->andReturn( false );

		self::assertTrue( $subject->disable_other_captcha( false, $form, 'recaptcha' ) );
		self::assertTrue( $subject->mask_native_captcha( true, [ 'fluent_form' ] ) );
	}

	/**
	 * Data provider for test_unverified_form_keeps_native_captcha().
	 *
	 * @return array
	 */
	public function dp_test_unverified_form_keeps_native_captcha(): array {
		return [
			'login below threshold' => [ 'login below threshold' ],
			'excluded form'         => [ 'excluded form' ],
		];
	}

	/**
	 * A login form above the threshold uses hCaptcha instead of the native provider.
	 *
	 * @return void
	 */
	public function test_login_form_above_threshold_replaces_native_captcha(): void {
		$form    = (object) [ 'id' => 8 ];
		$subject = Mockery::mock( Form::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_login_form' )->andReturn( true );
		$subject->shouldReceive( 'is_login_limit_exceeded' )->andReturn( true );

		self::assertTrue( $subject->disable_other_captcha( false, $form, 'turnstile' ) );
		self::assertTrue( $subject->mask_native_captcha( true, [ 'fluent_form' ] ) );
	}

	/**
	 * OptionFilter keeps Fluent Forms' native keys only while the selected form needs them.
	 *
	 * @return void
	 */
	public function test_native_keys_are_unmasked_for_selected_form(): void {
		update_option(
			'_fluentform_reCaptcha_details',
			[
				'siteKey'   => 'native-site',
				'secretKey' => 'native-secret',
			]
		);
		hcaptcha()->settings()->set( 'fluent_status', [ 'form' ] );
		new OptionFilter();

		$form    = (object) [ 'id' => 9 ];
		$subject = Mockery::mock( Form::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_login_form' )->andReturn( true );
		$subject->shouldReceive( 'is_login_limit_exceeded' )->andReturn( false );
		add_filter( 'hcap_mask_native_captcha', [ $subject, 'mask_native_captcha' ], 10, 2 );

		self::assertSame( [], get_option( '_fluentform_reCaptcha_details' ) );

		$subject->select_native_captcha_form( [], $form );

		self::assertSame( 'native-secret', get_option( '_fluentform_reCaptcha_details' )['secretKey'] );

		$subject->reset_native_captcha_form();

		self::assertSame( [], get_option( '_fluentform_reCaptcha_details' ) );
	}

	/**
	 * Test pre_option().
	 *
	 * @return void
	 */
	public function test_pre_option(): void {
		$pre_option    = 'some_pre_option_value';
		$default_value = 'some_default_value';
		$site_key      = General::MODE_TEST_PUBLISHER_SITE_KEY;

		// phpcs:ignore Generic.Strings.UnnecessaryStringConcat.Found
		$secret_key = General::MODE_TEST_SECRET_KEY;

		update_option(
			'hcaptcha_settings',
			[
				'site_key'   => $site_key,
				'secret_key' => $secret_key,
			]
		);
		hcaptcha()->init_hooks();

		$subject = new Form();

		// Some option.
		self::assertSame( $pre_option, $subject->pre_option( $pre_option, 'some_option', $default_value ) );

		$expected = [ 'siteKey' => $site_key ];

		// Details option.
		self::assertSame( $expected, $subject->pre_option( $pre_option, '_fluentform_hCaptcha_details', $default_value ) );

		// Status option.
		self::assertSame( '1', $subject->pre_option( $pre_option, '_fluentform_hCaptcha_keys_status', $default_value ) );
	}

	/**
	 * Both shapes of Fluent Forms' global settings response expose only the public key.
	 */
	public function test_delegated_settings_manager_receives_only_site_key(): void {
		$settings = hcaptcha()->settings();
		$settings->set( 'fluent_status', [ 'form' ] );
		$settings->set( 'mode', General::MODE_LIVE );
		$settings->set( 'site_key', 'public-site-key' );
		$settings->set( 'secret_key', 'private-site-key' );
		new Form();

		$user = wp_set_current_user( $this->factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$user->add_cap( 'fluentform_settings_manager' );
		self::assertTrue( Acl::hasPermission( 'fluentform_settings_manager' ) );
		self::assertFalse( current_user_can( 'manage_options' ) );

		$key     = '_fluentform_hCaptcha_details';
		$service = new GlobalSettingsService();
		foreach ( [ $key, [ $key ] ] as $query ) {
			$response = $service->get( [ 'key' => $query ] );
			self::assertSame( [ 'siteKey' => 'public-site-key' ], $response[ $key ] );
		}

		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'administrator' ] ) );
		self::assertTrue( current_user_can( 'manage_options' ) );
		self::assertSame( 'private-site-key', $settings->get_secret_key() );
	}

	/**
	 * Test render_field_hcaptcha().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 * @noinspection PhpUndefinedFieldInspection
	 */
	public function test_render_field_hcaptcha(): void {
		$live_form = $this->create_fluent_form();
		$form_id   = (int) $live_form->id;
		$form      = (object) [
			'id' => $form_id,
		];
		$site_key  = General::MODE_TEST_PUBLISHER_SITE_KEY;
		$hcap_form = $this->get_hcaptcha( $form_id );
		$html      = "<div class='ff-el-group'>
	<div class='ff-el-input--content'>
		<div data-fluent_id='3' name='h-captcha-response'>
			<div
					data-sitekey='$site_key'
					id='fluentform-hcaptcha-3-1'
					class='ff-el-hcaptcha h-captcha'>
			</div>
		</div>
	</div>
</div>";
		$expected  = "<div class='ff-el-group'>
	<div class='ff-el-input--content ff-el-input--hcaptcha'>
		<div data-fluent_id='3' >
			$hcap_form
		</div>
	</div>
</div>";

		$subject = new Form();

		self::assertSame( 0, $this->get_protected_property( $subject, 'form_id' ) );
		self::assertSame( $expected, $subject->render_field_hcaptcha( $html, [], $form ) );
		self::assertSame( $form_id, $this->get_protected_property( $subject, 'form_id' ) );
	}

	/**
	 * Test add_hcaptcha().
	 *
	 * @noinspection PhpUndefinedFieldInspection
	 */
	public function test_add_hcaptcha(): void {
		hcaptcha()->init_hooks();

		$live_form = $this->create_fluent_form();
		$form_id   = (int) $live_form->id;
		$form      = (object) [
			'id' => $form_id,
		];

		$mock = Mockery::mock( Form::class )->makePartial();
		$mock->shouldAllowMockingProtectedMethods();

		$mock->shouldReceive( 'has_own_hcaptcha' )->with( $form )->andReturn( false );

		$expected = $this->get_get_hcaptcha_wrapped( $form_id );

		ob_start();
		$mock->add_hcaptcha( [], $form );

		self::assertSame( $expected, ob_get_clean() );
	}

	/**
	 * Test add_captcha() with own captcha.
	 */
	public function test_add_captcha_with_own_captcha(): void {
		hcaptcha()->init_hooks();

		$form = (object) [];

		$mock = Mockery::mock( Form::class )->makePartial();
		$mock->shouldAllowMockingProtectedMethods();

		$mock->shouldReceive( 'has_own_hcaptcha' )->with( $form )->andReturn( true );

		ob_start();
		$mock->add_hcaptcha( [], $form );

		self::assertSame( '', ob_get_clean() );
	}

	/**
	 * Test verify().
	 *
	 * @return void
	 * @noinspection JsonEncodingApiUsageInspection
	 * @noinspection PhpArrayIndexImmediatelyRewrittenInspection
	 * @noinspection PhpArrayWriteIsNotUsedInspection
	 * @noinspection PhpUndefinedFieldInspection
	 */
	public function test_verify(): void {
		$errors     = [
			'some_error' => 'Some error description',
		];
		$response   = 'some response';
		$form_id    = 1;
		$widget_id  = $this->get_widget_id( $form_id );
		$data       = [
			'h-captcha-response' => $response,
			'hcaptcha-widget-id' => $widget_id,
		];
		$fields     = [];
		$attributes = [
			'id'          => $form_id,
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			'form_fields' => json_encode(
				[
					'fields'       => [
						// Leaf field with attributes.type set — covers resolve_field_type returning $type.
						[
							'element'    => 'input_email',
							'attributes' => [
								'name' => 'email',
								'type' => 'email',
							],
						],
						// Leaf field without attributes.type — covers resolve_field_type fallback to an element.
						[
							'element'    => 'textarea',
							'attributes' => [
								'name' => 'message',
							],
						],
						// Composite field with children — covers recursive walk_form_fields call.
						[
							'element'    => 'input_name',
							'attributes' => [
								'name' => 'names',
							],
							'fields'     => [
								[
									'element'    => 'input_text',
									'attributes' => [
										'name' => 'first_name',
										'type' => 'text',
									],
								],
								[
									'element'    => 'input_text',
									'attributes' => [
										'name' => 'last_name',
										'type' => 'text',
									],
								],
							],
						],
						// hcaptcha element — covers the continue branch.
						[
							'element'    => 'hcaptcha',
							'attributes' => [
								'name' => 'h-captcha-response',
							],
						],
						// Leaf field with an empty name — covers the empty name continue branch.
						[
							'element'    => 'input_hidden',
							'attributes' => [
								'name' => '',
							],
						],
						// Leaf field with no attributes at all — covers resolve_field_type fallback to 'text'.
						[
							'element'    => '',
							'attributes' => [],
						],
					],
					'submitButton' => [],
				]
			),
		];

		$form                       = $this->create_fluent_form( json_decode( $attributes['form_fields'], true )['fields'] );
		$form_id                    = (int) $form->id;
		$widget_id                  = $this->get_widget_id( $form_id );
		$data['hcaptcha-widget-id'] = $widget_id;

		$mock = Mockery::mock( Form::class )->makePartial();
		$mock->shouldAllowMockingProtectedMethods();

		$this->prepare_verify_request( $response );

		//phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$post_data = [
			'h-captcha-response' => $response,
			'hcaptcha-widget-id' => $widget_id,
			'email'              => 'test@example.com',
			'message'            => 'Hello',
			'namesfirst_name'    => 'John',
			'nameslast_name'     => 'Doe',
			'hcap_hp_sig'        => $_POST['hcap_hp_sig'],
			'hcap_fst_token'     => $_POST['hcap_fst_token'],
			'hcap_hp_test'       => $_POST['hcap_hp_test'],
		];
		//phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash

		$_POST['data'] = http_build_query( $post_data );

		self::assertSame( $errors, $mock->verify( $errors, $data, $form, $fields ) );
	}

	/**
	 * Test verify() when not verified.
	 *
	 * @return void
	 * @noinspection JsonEncodingApiUsageInspection
	 * @noinspection PhpArrayIndexImmediatelyRewrittenInspection
	 * @noinspection PhpArrayWriteIsNotUsedInspection
	 * @noinspection PhpUnusedLocalVariableInspection
	 * @noinspection PhpUndefinedFieldInspection
	 */
	public function test_verify_not_verified(): void {
		$errors     = [
			'some_error' => 'Some error description',
		];
		$response   = 'some response';
		$form_id    = 1;
		$widget_id  = $this->get_widget_id( $form_id );
		$data       = [
			'h-captcha-response' => $response,
			'hcaptcha-widget-id' => $widget_id,
		];
		$expected   = [
			'some_error'         => 'Some error description',
			'h-captcha-response' => [ 'The hCaptcha is invalid.' ],
		];
		$fields     = [];
		$attributes = [
			'id'          => $form_id,
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			'form_fields' => json_encode(
				[
					'fields'       => [],
					'submitButton' => [],
				]
			),
		];

		$form                       = $this->create_fluent_form();
		$form_id                    = (int) $form->id;
		$widget_id                  = $this->get_widget_id( $form_id );
		$data['hcaptcha-widget-id'] = $widget_id;

		$mock = Mockery::mock( Form::class )->makePartial();
		$mock->shouldAllowMockingProtectedMethods();

		$this->prepare_verify_request( $response, false );

		//phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$post_data = [
			'h-captcha-response' => $response,
			'hcaptcha-widget-id' => $widget_id,
			'hcap_hp_sig'        => $_POST['hcap_hp_sig'],
			'hcap_fst_token'     => $_POST['hcap_fst_token'],
			'hcap_hp_test'       => $_POST['hcap_hp_test'],
		];
		//phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash

		$_POST['data'] = http_build_query( $post_data );

		self::assertSame( $expected, $mock->verify( $errors, $data, $form, $fields ) );
	}

	/**
	 * Test verify() when widget id is missing.
	 *
	 * @return void
	 * @noinspection JsonEncodingApiUsageInspection
	 * @noinspection PhpArrayWriteIsNotUsedInspection
	 * @noinspection PhpUnusedLocalVariableInspection
	 * @noinspection PhpUndefinedFieldInspection
	 */
	public function test_verify_missing_widget_id(): void {
		$errors     = [
			'some_error' => 'Some error description',
		];
		$response   = 'some response';
		$form_id    = 1;
		$data       = [
			'h-captcha-response' => $response,
		];
		$expected   = [
			'some_error'         => 'Some error description',
			'h-captcha-response' => [ 'Bad hCaptcha signature!' ],
		];
		$fields     = [];
		$attributes = [
			'id'          => $form_id,
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			'form_fields' => json_encode(
				[
					'fields'       => [],
					'submitButton' => [],
				]
			),
		];

		$form    = $this->create_fluent_form();
		$form_id = (int) $form->id;

		$mock = Mockery::mock( Form::class )->makePartial();
		$mock->shouldAllowMockingProtectedMethods();

		$this->prepare_verify_request( $response );

		//phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$post_data = [
			'h-captcha-response' => $response,
			'hcap_hp_sig'        => $_POST['hcap_hp_sig'],
			'hcap_fst_token'     => $_POST['hcap_fst_token'],
			'hcap_hp_test'       => $_POST['hcap_hp_test'],
		];
		//phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash

		$_POST['data'] = http_build_query( $post_data );

		self::assertSame( $expected, $mock->verify( $errors, $data, $form, $fields ) );
	}
	/**
	 * Test verify() when a multistep form is not verified.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 * @noinspection JsonEncodingApiUsageInspection
	 * @noinspection PhpArrayIndexImmediatelyRewrittenInspection
	 * @noinspection PhpArrayWriteIsNotUsedInspection
	 * @noinspection PhpUnusedLocalVariableInspection
	 * @noinspection PhpUndefinedFieldInspection
	 */
	public function test_verify_multi_step_not_verified(): void {
		$errors    = [
			'some_error' => 'Some error description',
		];
		$response  = 'some response';
		$form_id   = 1;
		$widget_id = $this->get_widget_id( $form_id );
		$data      = [
			'h-captcha-response' => $response,
			'hcaptcha-widget-id' => $widget_id,
		];
		$expected  = [
			'some_error'         => 'Some error description',
			'h-captcha-response' => [ 'The hCaptcha is invalid.' ],
		];
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		$expected_json    = json_encode(
			[
				'success' => false,
				'data'    => $expected,
			]
		);
		$fields           = [];
		$die_arr          = [];
		$expected_die_arr = [
			'',
			'',
			[
				'response' => null,
			],
		];
		$attributes       = [
			'id'          => $form_id,
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			'form_fields' => json_encode(
				[
					'fields'       => [],
					'submitButton' => [],
					'stepsWrapper' => [],
				]
			),
		];

		$form                       = $this->create_fluent_form( [], true );
		$form_id                    = (int) $form->id;
		$widget_id                  = $this->get_widget_id( $form_id );
		$data['hcaptcha-widget-id'] = $widget_id;

		$mock = Mockery::mock( Form::class )->makePartial();
		$mock->shouldAllowMockingProtectedMethods();

		$this->prepare_verify_request( $response, false );

		//phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$post_data = [
			'h-captcha-response' => $response,
			'hcaptcha-widget-id' => $widget_id,
			'hcap_hp_sig'        => $_POST['hcap_hp_sig'],
			'hcap_fst_token'     => $_POST['hcap_fst_token'],
			'hcap_hp_test'       => $_POST['hcap_hp_test'],
		];
		//phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash

		$_POST['data'] = http_build_query( $post_data );

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function ( $name ) use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		ob_start();
		self::assertSame( $expected, $mock->verify( $errors, $data, $form, $fields ) );
		self::assertSame( $expected_json, ob_get_clean() );
		self::assertSame( $expected_die_arr, $die_arr );
	}

	/**
	 * Test verify() a login form.
	 *
	 * @param bool $password_ok             Password is OK.
	 * @param bool $is_login_limit_exceeded Whether the login limit is exceeded.
	 *
	 * @return void
	 * @dataProvider dp_test_verify_login_form
	 * @noinspection PhpUnusedParameterInspection
	 * @noinspection JsonEncodingApiUsageInspection
	 * @noinspection PhpUnusedLocalVariableInspection
	 * @noinspection PhpArrayWriteIsNotUsedInspection
	 * @noinspection PhpUndefinedFieldInspection
	 */
	public function test_verify_login_form( bool $password_ok, bool $is_login_limit_exceeded ): void {
		$errors     = [
			'some_error' => 'Some error description',
		];
		$response   = 'some response';
		$form_id    = 1;
		$widget_id  = $this->get_widget_id( $form_id );
		$user       = get_user_by( 'id', 1 );
		$email      = $user->user_email;
		$password   = 'some password';
		$data       = [
			'email'    => $email,
			'password' => $password,
		];
		$fields     = [];
		$attributes = [
			'id'          => $form_id,
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			'form_fields' => json_encode(
				[
					'fields'       => [],
					'submitButton' => [],
				]
			),
		];

		$form      = $this->create_fluent_form();
		$form_id   = (int) $form->id;
		$widget_id = $this->get_widget_id( $form_id );

		add_filter(
			'check_password',
			static function () use ( $password_ok ) {
				return $password_ok;
			}
		);
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function ( $name ) use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$mock = Mockery::mock( Form::class )->makePartial();

		$mock->shouldAllowMockingProtectedMethods();

		$mock->shouldReceive( 'is_login_form' )->with( $form )->andReturn( true );
		$mock->shouldReceive( 'is_login_limit_exceeded' )->with()->andReturn( $is_login_limit_exceeded );

		if ( $password_ok ) {
			// Successful credentials cannot reset failures while native validation still has errors.
			$mock->shouldReceive( 'login' )->never();
		} else {
			$mock->shouldReceive( 'login_failed' )->with( $email )->once();
		}

		$this->prepare_verify_request( $response );

		//phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$post_data = [
			'h-captcha-response' => $response,
			'hcaptcha-widget-id' => $widget_id,
			'hcap_hp_sig'        => $_POST['hcap_hp_sig'],
			'hcap_fst_token'     => $_POST['hcap_fst_token'],
			'hcap_hp_test'       => $_POST['hcap_hp_test'],
		];
		//phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash

		$_POST['data'] = http_build_query( $post_data );

		self::assertSame( $errors, $mock->verify( $errors, $data, $form, $fields ) );
	}

	/**
	 * Data provider for test_verify_login_form().
	 *
	 * @return array
	 */
	public function dp_test_verify_login_form(): array {
		return [
			[ false, true ],
			[ true, false ],
		];
	}

	/**
	 * Test print_hcaptcha_scripts().
	 *
	 * @return void
	 */
	public function test_print_hcaptcha_scripts(): void {
		wp_dequeue_script( 'hcaptcha-fst' );
		wp_deregister_script( 'hcaptcha-fst' );

		wp_dequeue_script( 'hcaptcha' );
		wp_deregister_script( 'hcaptcha' );

		// Register 'hcaptcha' with a src that does NOT contain 'api.js' — should not be removed.
		wp_register_script( 'hcaptcha', 'https://example.com/some-other-script.js', [], '1.0.0', true );
		wp_enqueue_script( 'hcaptcha' );

		$subject = new Form();

		self::assertFalse( $subject->print_hcaptcha_scripts( false ) );
		self::assertTrue( wp_script_is( 'hcaptcha' ) );
		self::assertTrue( wp_script_is( 'hcaptcha', 'registered' ) );

		// Now re-register with the real api.js src.
		wp_dequeue_script( 'hcaptcha' );
		wp_deregister_script( 'hcaptcha' );

		wp_register_script( 'hcaptcha', 'https://js.hcaptcha.com/1/api.js?onload=hCaptchaOnLoad&render=explicit', [], '1.0.0', true );
		wp_enqueue_script( 'hcaptcha' );

		self::assertTrue( wp_script_is( 'hcaptcha' ) );
		self::assertTrue( wp_script_is( 'hcaptcha', 'registered' ) );

		// Without conversational form script.
		self::assertFalse( $subject->print_hcaptcha_scripts( false ) );
		self::assertFalse( wp_script_is( 'hcaptcha' ) );
		self::assertFalse( wp_script_is( 'hcaptcha', 'registered' ) );

		// With conversational form script.
		wp_register_script( 'fluent_forms_conversational_form', 'https://example.com/some-fluent-form.js', [], '1.0.0', true );
		wp_enqueue_script( 'fluent_forms_conversational_form' );

		$this->set_protected_property( $subject, 'form_shown', true );

		self::assertTrue( $subject->print_hcaptcha_scripts( false ) );
		self::assertFalse( wp_script_is( 'hcaptcha' ) );
		self::assertFalse( wp_script_is( 'hcaptcha', 'registered' ) );

		wp_dequeue_script( 'fluent_forms_conversational_form' );
		wp_deregister_script( 'fluent_forms_conversational_form' );

		// Restore the proper status of our hcaptcha script.
		wp_register_script( 'hcaptcha', 'https://js.hcaptcha.com/1/api.js?onload=hCaptchaOnLoad&render=explicit', [], '1.0.0', true );
		wp_enqueue_script( 'hcaptcha' );
	}

	/**
	 * Test print_footer_scripts().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 * @noinspection ES6ConvertVarToLetConst
	 * @noinspection JsonEncodingApiUsageInspection
	 * @noinspection PhpUnusedLocalVariableInspection
	 * @noinspection PhpArrayWriteIsNotUsedInspection
	 * @noinspection PhpUndefinedFieldInspection
	 */
	public function test_print_footer_scripts(): void {
		global $wp_scripts;

		$handle = 'hcaptcha-fluentform';

		self::assertFalse( wp_script_is( $handle ) );

		$subject = new Form();

		$fluent_forms_conversational_source = 'https://example.com/script.js';
		$fluent_forms_conversational_script = 'fluent_forms_conversational_form';
		$fluent_forms_conversational_object = 'FluentFormsConversationalForm';
		$fluent_forms_conversational_params = [
			'some key' => 'some value',
		];
		$fluent_forms_conversational_json   = wp_json_encode( $fluent_forms_conversational_params );

		if ( version_compare( $GLOBALS['wp_version'], '7.0-RC1', '>=' ) ) {
			$expected_fluent_forms_extra = <<<HTML
<script>
var HCaptchaFluentFormObject = {"id":"fluent_forms_conversational_form","url":"https:\/\/example.com\/script.js"};
</script>
<script id="$fluent_forms_conversational_script-js-extra">
var $fluent_forms_conversational_object = $fluent_forms_conversational_json;
//# sourceURL=fluent_forms_conversational_form-js-extra
</script>
HTML;
		} else {
			$expected_fluent_forms_extra = <<<HTML
<script type="text/javascript">
/* <![CDATA[ */
var HCaptchaFluentFormObject = {"id":"fluent_forms_conversational_form","url":"https:\/\/example.com\/script.js"};
/* ]]> */
</script>
<script type="text/javascript" id="$fluent_forms_conversational_script-js-extra">
/* <![CDATA[ */
var $fluent_forms_conversational_object = $fluent_forms_conversational_json;
//# sourceURL=fluent_forms_conversational_form-js-extra
/* ]]> */
</script>
HTML;
		}

		wp_enqueue_script( $fluent_forms_conversational_script, $fluent_forms_conversational_source, [], '1.0.0', true );
		wp_localize_script(
			$fluent_forms_conversational_script,
			$fluent_forms_conversational_object,
			$fluent_forms_conversational_params
		);

		$form           = $this->create_fluent_form();
		$form_id        = (int) $form->id;
		$params         = [
			'id'  => $fluent_forms_conversational_script,
			'url' => $wp_scripts->registered[ $fluent_forms_conversational_script ]->src,
		];
		$expected_extra = [
			'group' => 1,
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			'type'  => 'module',
		];
		$args           = [
			'action' => 'hcaptcha_fluentform',
			'name'   => 'hcaptcha_fluentform_nonce',
			'id'     => [
				'source'  => [ 'fluentformpro/fluentformpro.php', 'fluentform/fluentform.php' ],
				'form_id' => $form_id,
			],
		];
		$hcap_form      = HCaptcha::form( $args );
		$hcap_form      = str_replace( 'class="h-captcha"', 'class=""', $hcap_form );
		$hcap_form      = '<div class="h-captcha-hidden" style="display: none;">' . "\n$hcap_form\n</div>";

		$this->set_protected_property( $subject, 'form_id', $form_id );
		$this->set_protected_property( $subject, 'form_shown', true );

		ob_start();
		$subject->print_footer_scripts();
		self::assertSame( $expected_fluent_forms_extra . "\n" . $hcap_form, ob_get_clean() );

		self::assertTrue( wp_script_is( $handle ) );
		$script = wp_scripts()->registered[ $handle ];
		self::assertSame( $expected_extra, $script->extra );

		self::assertFalse( wp_script_is( $fluent_forms_conversational_script ) );
		self::assertFalse( wp_script_is( $fluent_forms_conversational_script, 'registered' ) );
	}

	/**
	 * Print footer scripts only for a shown form, without conversational extras.
	 */
	public function test_print_footer_scripts_without_conversational_form(): void {
		$handle  = 'hcaptcha-fluentform';
		$subject = new Form();

		wp_dequeue_script( $handle );
		wp_deregister_script( $handle );

		$subject->print_footer_scripts();
		self::assertFalse( wp_script_is( $handle, 'registered' ) );

		$this->set_protected_property( $subject, 'form_shown', true );

		ob_start();
		$subject->print_footer_scripts();
		self::assertSame( '', ob_get_clean() );
		self::assertTrue( wp_script_is( $handle, 'registered' ) );
	}

	/**
	 * Test admin_enqueue_scripts().
	 *
	 * @return void
	 * @noinspection JsonEncodingApiUsageInspection
	 */
	public function test_admin_enqueue_scripts(): void {
		$admin_handle   = 'admin-fluentform';
		$notice         = HCaptcha::get_hcaptcha_plugin_notice();
		$params         = [
			'noticeLabel'       => $notice['label'],
			'noticeDescription' => html_entity_decode( $notice['description'] ),
		];
		$expected_extra = [
			'group' => 1,
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			'data'  => 'var HCaptchaFluentFormObject = ' . json_encode( $params, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ';',
		];

		$subject = Mockery::mock( Form::class )->makePartial();

		// Not on the fluent forms admin page.
		self::assertFalse( wp_script_is( $admin_handle ) );

		$subject->admin_enqueue_scripts();

		self::assertFalse( wp_script_is( $admin_handle ) );

		// On fluent forms admin page.
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_fluent_forms_admin_page' )->andReturn( true );

		$subject->admin_enqueue_scripts();

		self::assertTrue( wp_script_is( $admin_handle ) );

		$script = wp_scripts()->registered[ $admin_handle ];

		self::assertSame( HCAPTCHA_URL . '/assets/js/admin-fluentform.min.js', $script->src );
		self::assertSame( [ 'jquery' ], $script->deps );
		self::assertSame( HCAPTCHA_VERSION, $script->ver );
		self::assertSame( $expected_extra, $script->extra );

		$style = wp_styles()->registered[ $admin_handle ];

		self::assertSame( HCAPTCHA_URL . '/assets/css/admin-fluentform.min.css', $style->src );
		self::assertSame( [], $style->deps );
		self::assertSame( HCAPTCHA_VERSION, $style->ver );
	}

	/**
	 * Tests add_type_module().
	 *
	 * @return void
	 * @noinspection JSUnresolvedLibraryURL
	 */
	public function test_add_type_module(): void {
		// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript
		$tag      = '<script src="https://test.test/a.js">some</script>';
		$expected = '<script type="module" src="https://test.test/a.js">some</script>';
		// phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedScript

		$subject = Mockery::mock( Form::class )->makePartial();

		// Wrong tag.
		self::assertSame( $tag, $subject->add_type_module( $tag, 'some-handle', '' ) );

		// Proper tag.
		self::assertSame( $expected, $subject->add_type_module( $tag, 'hcaptcha-fluentform', '' ) );
	}

	/**
	 * Test is_fluent_forms_admin_page().
	 *
	 * @return void
	 * @noinspection DisconnectedForeachInstructionInspection
	 */
	public function test_is_fluent_forms_admin_page(): void {
		$fluent_forms_admin_pages = [
			'fluent-forms_page_fluent_forms_settings',
		];

		$subject = Mockery::mock( Form::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		// Not an admin page.
		self::assertFalse( $subject->is_fluent_forms_admin_page() );

		// Not a Fluent Forms admin page.
		set_current_screen( 'some' );

		self::assertFalse( $subject->is_fluent_forms_admin_page() );

		// Success path. Fluent Forms admin pages.
		foreach ( $fluent_forms_admin_pages as $page ) {
			set_current_screen( $page );

			self::assertTrue( $subject->is_fluent_forms_admin_page() );
		}
	}

	/**
	 * Test fluentform_rendering_form_filter().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_fluentform_rendering_form_filter(): void {
		$subject = new Form();

		// Not a form.
		$form = 'some value';

		self::assertSame( $form, $subject->fluentform_rendering_form_filter( $form ) );

		// Form with ID.
		$form     = new stdClass();
		$form->id = '123';

		self::assertSame( $form, $subject->fluentform_rendering_form_filter( $form ) );
		self::assertSame( (int) $form->id, $this->get_protected_property( $subject, 'form_id' ) );
	}

	/**
	 * Test fluentform_has_hcaptcha().
	 *
	 * @return void
	 */
	public function test_fluentform_has_hcaptcha(): void {
		$subject = new Form();

		self::assertFalse( has_filter( 'pre_http_request', [ $subject, 'pre_http_request' ] ) );

		self::assertFalse( $subject->fluentform_has_hcaptcha() );

		self::assertSame( 10, has_filter( 'pre_http_request', [ $subject, 'pre_http_request' ] ) );
	}

	/**
	 * Test pre_http_request().
	 *
	 * @return void
	 */
	public function test_pre_http_request(): void {
		$response    = [ 'some response' ];
		$parsed_args = [ 'some parsed args' ];
		$url         = 'https://example.com/some-url';

		$subject = new Form();

		// Wrong url.
		self::assertSame( $response, $subject->pre_http_request( $response, $parsed_args, $url ) );

		// Correct url.
		$url      = hcaptcha()->get_verify_url();
		$expected = [
			'body'     => '{"success":true}',
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
		];

		self::assertSame( $expected, $subject->pre_http_request( false, [], $url ) );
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
		$html = ob_get_clean();

		self::assertStringStartsWith( '<style>', $html );
		self::assertStringContainsString( '.frm-fluent-form .h-captcha', $html );
		self::assertStringContainsString( 'line-height:', $html );
		self::assertStringContainsString( '.fluentform-step.active .ff-el-input--hcaptcha', $html );
		self::assertStringContainsString( 'justify-self:', $html );
		self::assertStringEndsWith( "</style>\n", $html );
	}

	/**
	 * Test has_own_hcaptcha().
	 *
	 * @param bool $has Has own hCaptcha.
	 *
	 * @return void
	 * @dataProvider dp_has_own_hcaptcha
	 */
	public function test_has_own_hcaptcha( bool $has ): void {
		$fields = $has ? [ [ 'element' => 'hcaptcha' ] ] : [];
		$form   = $this->create_fluent_form( $fields );

		$subject = Mockery::mock( Form::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		self::assertSame( $has, $subject->has_own_hcaptcha( $form ) );
	}

	/**
	 * Data provider for test_has_own_hcaptcha().
	 *
	 * @return array
	 */
	public function dp_has_own_hcaptcha(): array {
		return [
			'has'           => [ true ],
			'does not have' => [ false ],
		];
	}

	/**
	 * Test get_hcaptcha().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 * @noinspection PhpUndefinedFieldInspection
	 */
	public function test_get_hcaptcha(): void {
		$form     = $this->create_fluent_form();
		$form_id  = (int) $form->id;
		$args     = [
			'action' => 'hcaptcha_fluentform',
			'name'   => 'hcaptcha_fluentform_nonce',
			'id'     => [
				'source'  => [ 'fluentformpro/fluentformpro.php', 'fluentform/fluentform.php' ],
				'form_id' => $form_id,
			],
		];
		$expected = $this->get_hcap_form( $args );

		$subject = Mockery::mock( Form::class )->makePartial();

		$this->set_protected_property( $subject, 'form_id', $form_id );

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_login_form' )->andReturn( false );

		self::assertSame( $expected, $subject->get_hcaptcha() );
	}

	/**
	 * Test get_hcaptcha() for login form.
	 *
	 * @return void
	 */
	public function test_get_hcaptcha_for_login_form(): void {
		$subject = Mockery::mock( Form::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_login_form' )->andReturn( true );
		$subject->shouldReceive( 'is_login_limit_exceeded' )->andReturn( false );

		self::assertSame( '', $subject->get_hcaptcha() );
	}

	/**
	 * Create a form through the live Fluent Forms ORM.
	 *
	 * @param array $fields     Form fields.
	 * @param bool  $multi_step Whether to make the form multi-step.
	 *
	 * @return FluentForm
	 * @noinspection PhpUndefinedMethodInspection
	 * @noinspection PhpIncompatibleReturnTypeInspection
	 */
	private function create_fluent_form( array $fields = [], bool $multi_step = false ): FluentForm {
		$fields      = $fields ?: [
			[
				'element'        => 'input_text',
				'attributes'     => [
					'type'        => 'text',
					'name'        => 'name',
					'value'       => '',
					'id'          => '',
					'class'       => '',
					'placeholder' => 'Name',
				],
				'settings'       => [
					'container_class'    => '',
					'label'              => 'Name',
					'label_placement'    => '',
					'help_message'       => '',
					'validation_rules'   => [
						'required' => [
							'value'   => false,
							'message' => 'This field is required',
						],
					],
					'conditional_logics' => [],
				],
				'editor_options' => [
					'title'    => 'Simple Text',
					'template' => 'inputText',
				],
			],
		];
		$form_fields = [
			'fields'       => $fields,
			'submitButton' => [
				'element'    => 'button',
				'attributes' => [
					'type'  => 'submit',
					'class' => '',
				],
				'settings'   => [
					'align'           => 'left',
					'button_style'    => 'default',
					'container_class' => '',
					'help_message'    => '',
					'button_size'     => 'md',
					'button_ui'       => [
						'type' => 'default',
						'text' => 'Submit',
					],
				],
			],
		];

		if ( $multi_step ) {
			$form_fields['stepsWrapper'] = [];
		}

		$form = FluentForm::create(
			FluentForm::prepare(
				[
					'title'       => 'hCaptcha integration form',
					'status'      => 'published',
					'form_fields' => wp_json_encode( $form_fields ),
					'type'        => 'form',
				]
			)
		);

		FormMeta::persist( $form->id, 'formSettings', FluentForm::getFormsDefaultSettings() );

		return FluentForm::find( $form->id );
	}

	/**
	 * Get hCaptcha form wrapped.
	 *
	 * @param int $form_id Form ID.
	 *
	 * @return string
	 */
	private function get_get_hcaptcha_wrapped( int $form_id ): string {
		$hcap_form = $this->get_hcaptcha( $form_id );

		ob_start();

		?>
		<div class="ff-el-group">
			<div class="ff-el-input--content ff-el-input--hcaptcha">
				<div data-fluent_id="1" name="h-captcha-response">
					<?php
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo $hcap_form;
					?>
				</div>
			</div>
		</div>
		<?php

		return ob_get_clean();
	}

	/**
	 * Get widget id.
	 *
	 * @param int   $form_id Form id.
	 * @param array $id      Widget id.
	 *
	 * @return string
	 * @noinspection PhpSameParameterValueInspection
	 */
	private function get_widget_id( int $form_id, array $id = [] ): string {
		$id = $id ?: [
			'source'  => [ 'fluentformpro/fluentformpro.php', 'fluentform/fluentform.php' ],
			'form_id' => $form_id,
		];

		return HCaptcha::widget_id_value( $id );
	}
	/**
	 * Get hCaptcha form.
	 *
	 * @param int $form_id Form ID.
	 *
	 * @return string
	 */
	private function get_hcaptcha( int $form_id ): string {
		$args = [
			'action' => 'hcaptcha_fluentform',
			'name'   => 'hcaptcha_fluentform_nonce',
			'id'     => [
				'source'  => [ 'fluentformpro/fluentformpro.php', 'fluentform/fluentform.php' ],
				'form_id' => $form_id,
			],
		];

		return HCaptcha::form( $args );
	}
	/**
	 * Apply email policy to trusted custom email inputs before native submission.
	 *
	 * @param bool $blocked Whether the trusted email is disposable.
	 *
	 * @dataProvider dp_sec063_email_policy
	 * @noinspection PhpUndefinedFieldInspection
	 */
	public function test_sec063_typed_email_policy( bool $blocked ): void {
		$this->prepare_verify_request( 'sec063-challenge' );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		set_transient( 'hcaptcha_disposable_email_blocklist', [ 'sec063-disposable.test' => true ] );
		$form                                  = $this->create_fluent_form(
			[
				[
					'element'    => 'input_email',
					'attributes' => [
						'name' => 'billing_address',
						'type' => 'email',
					],
				],
				[
					'element'    => 'input_email',
					'attributes' => [
						'name' => 'contact_address',
						'type' => 'email',
					],
				],
				[
					'element'    => 'input_text',
					'attributes' => [
						'name' => 'email',
						'type' => 'text',
					],
				],
			]
		);
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $this->get_widget_id( (int) $form->id );
		$data                                  = [
			'billing_address' => $blocked ? 'person@sec063-disposable.test' : 'person@example.com',
			'contact_address' => 'reader@example.com',
			'email'           => 'spoof@sec063-disposable.test',
		];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$_POST['data'] = http_build_query( array_merge( $_POST, $data ) );
		$subject       = new Form();

		self::assertSame(
			$blocked ? [ 'h-captcha-response' => [ 'Please use a permanent email address.' ] ] : [],
			$subject->verify( [], $data, $form, [] )
		);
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
	 * Apply email policy through native container and composite field accessors.
	 *
	 * @param string $shape   Native schema shape.
	 * @param bool   $blocked Whether the accepted address is disposable.
	 *
	 * @dataProvider dp_sec063_native_shapes
	 * @noinspection PhpUndefinedFieldInspection
	 */
	public function test_sec063_native_email_shapes( string $shape, bool $blocked ): void {
		$this->prepare_verify_request( 'sec063-challenge' );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		set_transient( 'hcaptcha_disposable_email_blocklist', [ 'sec063-disposable.test' => true ] );
		$email_field = [
			'element'    => 'input_email',
			'attributes' => [
				'name' => 'contact_address',
				'type' => 'email',
			],
		];
		$address     = $blocked ? 'person@sec063-disposable.test' : 'reader@example.com';
		$data        = [
			'contact_address' => $address,
			'email'           => 'spoof@sec063-disposable.test',
		];

		if ( 'container' === $shape ) {
			$fields = [
				[
					'element' => 'container',
					'columns' => [ [ 'fields' => [ $email_field ] ] ],
				],
			];
		} elseif ( 'composite' === $shape ) {
			$email_field['attributes']['name']  = 'address';
			$email_field['settings']['visible'] = true;
			$fields                             = [
				[
					'element'    => 'input_name',
					'attributes' => [ 'name' => 'contact' ],
					'fields'     => [ $email_field ],
				],
			];
			$data                               = [
				'contact' => [ 'address' => $address ],
				'email'   => 'spoof@sec063-disposable.test',
			];
		} else {
			$fields = [
				[
					'element'    => 'input_repeat',
					'attributes' => [ 'name' => 'recipients' ],
					'fields'     => [ $email_field ],
				],
			];
			$data   = [
				'recipients' => [ [ 'primary@example.com', $address ] ],
				'email'      => 'spoof@sec063-disposable.test',
			];
		}

		$fields[]                              = [
			'element'    => 'input_text',
			'attributes' => [
				'name' => 'email',
				'type' => 'text',
			],
		];
		$form                                  = $this->create_fluent_form( $fields );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $this->get_widget_id( (int) $form->id );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$_POST['data'] = http_build_query( array_merge( $_POST, $data ) );
		$subject       = new Form();

		self::assertSame(
			$blocked ? [ 'h-captcha-response' => [ 'Please use a permanent email address.' ] ] : [],
			$subject->verify( [], $data, $form, [] )
		);
	}

	/**
	 * Native field shapes and block/allow controls.
	 *
	 * @return array
	 */
	public function dp_sec063_native_shapes(): array {
		return [
			'container blocked' => [ 'container', true ],
			'container allowed' => [ 'container', false ],
			'composite blocked' => [ 'composite', true ],
			'composite allowed' => [ 'composite', false ],
			'repeat blocked'    => [ 'repeat', true ],
			'repeat allowed'    => [ 'repeat', false ],
		];
	}
}
