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

namespace HCaptcha\Tests\Integration\Formidable;

use FrmAppController;
use FrmAppHelper;
use FrmField;
use FrmFieldsHelper;
use FrmForm;
use FrmSettings;
use HCaptcha\AntiSpam\DisposableEmail;
use HCaptcha\FormidableForms\Form;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Settings\General;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use Mockery;
use ReflectionClass;
use ReflectionException;
use stdClass;
use tad\FunctionMocker\FunctionMocker;

/**
 * Test Formidable Forms.
 *
 * @group formidable
 */
class FormTest extends HCaptchaPluginWPTestCase {
	/** Updating native settings siblings must not persist the runtime CAPTCHA substitution. */
	public function test_policy_native_key_writeback(): void {
		$native                   = new FrmSettings();
		$native->active_captcha   = 'hcaptcha';
		$native->hcaptcha_pubkey  = 'native-site';
		$native->hcaptcha_privkey = 'native-secret';
		update_option( 'frm_options', $native );
		$subject = new Form();
		$value   = get_option( 'frm_options' );
		self::assertSame( '', $value->hcaptcha_privkey );
		$value->submit_value = 'New submit label';
		update_option( 'frm_options', $value );
		remove_filter( 'option_frm_options', [ $subject, 'get_option' ] );
		$stored = get_option( 'frm_options' );
		self::assertSame( 'native-secret', $stored->hcaptcha_privkey );
		self::assertSame( 'New submit label', $stored->submit_value );
	}


	/**
	 * Plugin relative path.
	 *
	 * @var string
	 */
	protected static $plugin = 'formidable/formidable.php';

	/**
	 * Hooks to replay after loading Formidable Forms.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [
		'plugins_loaded',
		'init',
	];

	/**
	 * Force lifecycle hook replay after WPTestCase resets action counters.
	 *
	 * @var bool
	 */
	protected static bool $force_plugin_load_hooks = true;

	/**
	 * Test a form created and rendered by the live Formidable Forms plugin.
	 *
	 * @param bool $logged_in Render the form for a subscriber.
	 * @dataProvider dropzone_users
	 */
	public function test_live_form_render( bool $logged_in ): void {
		global $frm_settings, $wpdb;

		wp_set_current_user( $logged_in ? self::factory()->user->create( [ 'role' => 'subscriber' ] ) : 0 );
		$settings                 = FrmAppHelper::get_settings();
		$settings->active_captcha = 'hcaptcha';
		$settings->store();

		$integration  = new Form();
		$frm_settings = null;

		$form_id = $this->create_formidable_form();

		$name_field         = FrmFieldsHelper::setup_new_vars( 'text', $form_id );
		$name_field['name'] = 'Name';

		self::assertIsInt( FrmField::create( $name_field ), $wpdb->last_error );

		$captcha_field         = FrmFieldsHelper::setup_new_vars( 'captcha', $form_id );
		$captcha_field['name'] = 'Captcha';

		self::assertIsInt( FrmField::create( $captcha_field ), $wpdb->last_error );

		$model_file = wp_normalize_path( ( new ReflectionClass( FrmForm::class ) )->getFileName() );
		$html       = do_shortcode( '[formidable id="' . $form_id . '"]' );

		self::assertTrue( is_plugin_active( static::$plugin ) );
		self::assertStringStartsWith( wp_normalize_path( WP_PLUGIN_DIR . '/formidable/' ), $model_file );
		self::assertTrue( shortcode_exists( 'formidable' ) );
		self::assertSame( 10, has_filter( 'frm_replace_shortcodes', [ $integration, 'add_hcaptcha' ] ) );
		self::assertStringContainsString( 'class="frm-show-form', $html );
		self::assertStringContainsString( 'type="text"', $html );
		self::assertStringContainsString( 'class="h-captcha"', $html );
		self::assertStringContainsString( 'hcaptcha_formidable_forms_nonce', $html );
		self::assertTrue( wp_script_is( 'hcaptcha-form-upload' ) );
	}

	/**
	 * A saved Google CAPTCHA field renders only our hCaptcha when integration is on.
	 */
	public function test_live_recaptcha_form_render(): void {
		global $frm_settings, $wpdb;

		$settings                 = FrmAppHelper::get_settings();
		$settings->active_captcha = 'recaptcha';
		$settings->store();
		hcaptcha()->settings()->set( 'formidable_forms_status', [ 'form' ] );
		new Form();
		$frm_settings  = null;
		$form_id       = $this->create_formidable_form();
		$field         = FrmFieldsHelper::setup_new_vars( 'captcha', $form_id );
		$field['name'] = 'Captcha';

		self::assertIsInt( FrmField::create( $field ), $wpdb->last_error );

		$html = do_shortcode( '[formidable id="' . $form_id . '"]' );

		self::assertStringContainsString( 'hcaptcha_formidable_forms_nonce', $html );
		self::assertStringNotContainsString( 'class="g-recaptcha"', $html );
	}

	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		$GLOBALS['frm_settings'] = null;
		wp_dequeue_script( 'hcaptcha-form-upload' );

		unset( $GLOBALS['current_screen'] );

		parent::tearDown();
	}

	/**
	 * Test constructor and init hooks.
	 */
	public function test_constructor_and_init_hooks(): void {
		$subject = new Form();

		self::assertSame( 10, has_filter( 'option_frm_options', [ $subject, 'get_option' ] ) );
		self::assertSame( 10, has_filter( 'frm_replace_shortcodes', [ $subject, 'add_hcaptcha' ] ) );
		self::assertSame( 20, has_filter( 'frm_is_field_hidden', [ $subject, 'prevent_native_validation' ] ) );
		self::assertSame( 10, has_filter( 'frm_validate_entry', [ $subject, 'verify' ] ) );
		self::assertSame( 9, has_action( 'wp_print_footer_scripts', [ $subject, 'enqueue_scripts' ] ) );
		self::assertSame( 10, has_action( 'admin_enqueue_scripts', [ $subject, 'admin_enqueue_scripts' ] ) );
	}

	/**
	 * Test get_option().
	 */
	public function test_get_option(): void {
		$option                     = 'frm_options';
		$public_key                 = 'some public key';
		$private_key                = 'some secret key';
		$expected                   = new FrmSettings();
		$expected->active_captcha   = 'hcaptcha';
		$expected->hcaptcha_pubkey  = $public_key;
		$expected->hcaptcha_privkey = '';

		$subject = new Form();

		$value = null;

		self::assertSame( $value, $subject->get_option( $value, $option ) );

		$value = new stdClass();

		self::assertSame( $value, $subject->get_option( $value, $option ) );

		$value                 = new FrmSettings();
		$value->active_captcha = 'recaptcha';

		self::assertSame( $value, $subject->get_option( $value, $option ) );

		$value->active_captcha   = 'hcaptcha';
		$value->hcaptcha_privkey = 'original-private-key';

		add_filter(
			'hcap_site_key',
			static function () use ( $public_key ) {
				return $public_key;
			}
		);
		add_filter(
			'hcap_secret_key',
			static function () use ( $private_key ) {
				return $private_key;
			}
		);

		self::assertEquals( $expected, $subject->get_option( $value, $option ) );
		self::assertSame( 'original-private-key', $value->hcaptcha_privkey );
	}

	/**
	 * Delegated Formidable settings access must not expose the site secret in HTML or JSON.
	 */
	public function test_delegated_settings_manager_cannot_read_site_secret(): void {
		global $frm_settings;

		$settings = hcaptcha()->settings();
		$settings->set( 'formidable_forms_status', [ 'form' ] );
		$settings->set( 'mode', General::MODE_LIVE );
		$settings->set( 'site_key', 'public-site-key' );
		$settings->set( 'secret_key', 'private-site-key' );
		$native                 = new FrmSettings();
		$native->active_captcha = 'hcaptcha';
		$native->store();
		new Form();

		$user = wp_set_current_user( $this->factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$user->add_cap( 'frm_view_forms' );
		$user->add_cap( 'frm_change_settings' );
		self::assertTrue( $user->has_cap( 'frm_change_settings' ) );
		self::assertFalse( current_user_can( 'manage_options' ) );
		set_current_screen( 'formidable_page_formidable-settings' );

		try {
			$frm_settings = null;
			$captcha      = 'hcaptcha';
			ob_start();
			require FrmAppHelper::plugin_path() . '/classes/views/frm-settings/captcha/captcha_keys.php';
			$html = (string) ob_get_clean();

			self::assertStringContainsString( 'frm_hcaptcha_privkey', $html );
			self::assertStringContainsString( 'public-site-key', $html );
			self::assertStringNotContainsString( 'private-site-key', $html );
			add_filter( 'wp_doing_ajax', '__return_true' );
			self::assertStringNotContainsString( 'private-site-key', wp_json_encode( get_option( 'frm_options' ) ) );
		} finally {
			remove_filter( 'wp_doing_ajax', '__return_true' );
			unset( $GLOBALS['current_screen'] );
			$frm_settings = null;
		}

		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'administrator' ] ) );
		self::assertTrue( current_user_can( 'manage_options' ) );
		self::assertSame( 'private-site-key', hcaptcha()->settings()->get_secret_key() );
	}

	/**
	 * Competing Formidable CAPTCHA providers are replaced on protected forms only.
	 */
	public function test_get_option_replaces_other_provider_at_runtime(): void {
		hcaptcha()->settings()->set( 'formidable_forms_status', [ 'form' ] );
		$subject                = new Form();
		$native                 = new FrmSettings();
		$native->active_captcha = 'recaptcha';
		$filtered               = $subject->get_option( $native, 'frm_options' );

		self::assertSame( 'hcaptcha', $filtered->active_captcha );
		self::assertSame( 'recaptcha', $native->active_captcha );

		set_current_screen( 'settings_page_formidable' );

		try {
			self::assertSame( $native, $subject->get_option( $native, 'frm_options' ) );
		} finally {
			unset( $GLOBALS['current_screen'] );
		}
	}

	/**
	 * Test add_hcaptcha().
	 */
	public function test_add_hcaptcha(): void {
		$form_id                      = 5;
		$hcap_form                    = $this->get_hcap_form(
			[
				'action' => 'hcaptcha_formidable_forms',
				'name'   => 'hcaptcha_formidable_forms_nonce',
				'id'     => [
					'source'  => [ 'formidable/formidable.php' ],
					'form_id' => $form_id,
				],
			]
		);
		$class                        = 'class="h-captcha"';
		$div_id                       = 'some_id';
		$hcap_form                    = str_replace( $class, 'id="' . $div_id . '"' . $class, $hcap_form );
		$hcaptcha_div                 = '<div id="' . $div_id . '" class="h-captcha" data-sitekey="some_site_key"></div>';
		$html_with_hcaptcha           = <<<HTML
<form>
	Some content
	$hcaptcha_div
	<button>Submit</button>
</form>
HTML;
		$html                         = str_replace( $hcaptcha_div, '', $html_with_hcaptcha );
		$field                        = [ 'type' => 'some' ];
		$atts                         = [ 'form' => (object) [ 'id' => $form_id ] ];
		$frm_settings                 = FrmAppHelper::get_settings();
		$frm_settings->active_captcha = 'recaptcha';
		$expected                     = str_replace( $hcaptcha_div, $hcap_form, $html_with_hcaptcha );

		$subject = new Form();

		// Field type is not captcha.
		self::assertSame( $html, $subject->add_hcaptcha( $html, $field, $atts ) );

		// Active captcha is not hCaptcha.
		$field['type'] = 'captcha';

		self::assertSame( $html, $subject->add_hcaptcha( $html, $field, $atts ) );

		// No hCaptcha div in $html.
		$frm_settings->active_captcha = 'hcaptcha';

		self::assertSame( $html, $subject->add_hcaptcha( $html, $field, $atts ) );

		// Success path.
		self::assertSame( $expected, $subject->add_hcaptcha( $html_with_hcaptcha, $field, $atts ) );

		// A label set to "None" leaves the field container and widget on the same line.
		$container_start = '<div id="frm_field_88_container" class="frm_form_field form-field">';
		$inline_html     = $container_start . $hcaptcha_div . '</div>';
		$inline_expected = $container_start . $hcap_form . '</div>';

		self::assertSame( $inline_expected, $subject->add_hcaptcha( $inline_html, $field, $atts ) );

		$field['captcha_size']  = 'compact';
		$field['captcha_theme'] = 'dark';
		$rendered               = $subject->add_hcaptcha( $inline_html, $field, $atts );

		self::assertStringContainsString( 'data-size="compact"', $rendered );
		self::assertStringContainsString( 'data-theme="dark"', $rendered );

		$field['captcha_size']  = 'default';
		$field['captcha_theme'] = 'unsupported';

		self::assertSame( $inline_expected, $subject->add_hcaptcha( $inline_html, $field, $atts ) );
	}

	/**
	 * The saved defaults of a field must not replace the size and the theme of the plugin settings.
	 *
	 * @param array  $settings Size and theme of the plugin settings.
	 * @param array  $field    Size and theme of the field.
	 * @param string $size     Expected size.
	 * @param string $theme    Expected theme.
	 *
	 * @return void
	 * @dataProvider dp_test_size_and_theme
	 */
	public function test_size_and_theme( array $settings, array $field, string $size, string $theme ): void {
		$frm_settings                 = FrmAppHelper::get_settings();
		$active_captcha               = $frm_settings->active_captcha;
		$frm_settings->active_captcha = 'hcaptcha';

		$field = [
			'type'          => 'captcha',
			'captcha_size'  => $field[0],
			'captcha_theme' => $field[1],
		];

		hcaptcha()->settings()->set( 'size', $settings[0] );
		hcaptcha()->settings()->set( 'theme', $settings[1] );

		try {
			$html = ( new Form() )->add_hcaptcha(
				'<div id="field_captcha" class="h-captcha"></div>',
				$field,
				[ 'form' => (object) [ 'id' => 5 ] ]
			);
		} finally {
			$frm_settings->active_captcha = $active_captcha;
		}

		self::assertStringContainsString( 'data-size="' . $size . '"', $html );
		self::assertStringContainsString( 'data-theme="' . $theme . '"', $html );
	}

	/**
	 * Data provider for test_size_and_theme().
	 *
	 * @return array
	 */
	public function dp_test_size_and_theme(): array {
		return [
			'default field, invisible and dark' => [ [ 'invisible', 'dark' ], [ 'normal', 'light' ], 'invisible', 'dark' ],
			'default field, compact and auto'   => [ [ 'compact', 'auto' ], [ 'normal', 'light' ], 'compact', 'auto' ],
			'compact and dark field'            => [ [ 'normal', 'light' ], [ 'compact', 'dark' ], 'compact', 'dark' ],
			'compact field, invisible'          => [ [ 'invisible', 'light' ], [ 'compact', 'light' ], 'invisible', 'light' ],
		];
	}

	/**
	 * Test prevent_native_validation().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_prevent_native_validation(): void {
		$field_id                     = 5;
		$field                        = (object) [
			'id'   => $field_id,
			'type' => 'some',
		];
		$post                         = [ 'some past data' ];
		$frm_settings                 = FrmAppHelper::get_settings();
		$frm_settings->active_captcha = 'recaptcha';

		$subject = Mockery::mock( Form::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		self::assertFalse( $subject->prevent_native_validation( false, $field, $post ) );

		$field->type = 'captcha';

		self::assertFalse( $subject->prevent_native_validation( false, $field, $post ) );

		$frm_settings->active_captcha = 'hcaptcha';

		self::assertTrue( $subject->prevent_native_validation( false, $field, $post ) );
		self::assertSame( $field_id, $this->get_protected_property( $subject, 'hcaptcha_field_id' ) );
	}

	/**
	 * Test verify() with a bad response.
	 *
	 * @return void
	 * @noinspection PhpArrayWriteIsNotUsedInspection
	 */
	public function test_verify_no_success(): void {
		$form_id       = $this->create_formidable_form();
		$errors        = [ 'some error' => 'some message' ];
		$values        = [
			'h-captcha-response' => 'some-token',
			'form_id'            => $form_id,
			'item_meta'          => [
				10 => 'John',
				11 => 'Doe',
				12 => 'john@doe.com',
				13 => 'Hello world',
			],
		];
		$validate_args = [];
		$error_message = 'hCaptcha error message';
		$expected      = array_merge( $errors, [ 'field1' => $error_message ] );

		$entry = [
			'nonce_name'    => 'hcaptcha_formidable_forms_nonce',
			'nonce_action'  => 'hcaptcha_formidable_forms',
			'form_date_gmt' => '2023-01-01 10:00:00',
		];

		$_POST[ $entry['nonce_name'] ] = wp_create_nonce( $entry['nonce_action'] );

		FunctionMocker::replace( 'HCaptcha\Helpers\API::verify', $error_message );

		$subject = new Form();

		self::assertSame( $expected, $subject->verify( $errors, $values, $validate_args ) );
	}

	/**
	 * Test verify().
	 *
	 * @return void
	 */
	public function test_verify(): void {
		$form_id = $this->create_formidable_form();
		$errors  = [ 'some error' => 'some message' ];

		// Create field objects for posted_fields.
		$name_field       = new stdClass();
		$name_field->id   = 10;
		$name_field->type = 'name';
		$name_field->name = 'Full Name';

		$email_field       = new stdClass();
		$email_field->id   = 11;
		$email_field->type = 'email';
		$email_field->name = 'Email';

		$text_field       = new stdClass();
		$text_field->id   = 12;
		$text_field->type = 'text';
		$text_field->name = 'Message';

		// Field with an empty value.
		$empty_field       = new stdClass();
		$empty_field->id   = 13;
		$empty_field->type = 'text';
		$empty_field->name = 'Phone';

		$sensitive_field       = new stdClass();
		$sensitive_field->id   = 14;
		$sensitive_field->type = 'password';
		$sensitive_field->name = 'Password';

		$values = [
			'h-captcha-response' => 'some response',
			'form_id'            => $form_id,
			'item_meta'          => [
				10 => [ 'John', 'Doe' ],
				11 => 'john@doe.com',
				12 => 'Hello World',
				13 => '',
				14 => 'secret',
			],
		];

		$validate_args = [
			'posted_fields' => [ $name_field, $email_field, $text_field, $empty_field, $sensitive_field ],
		];

		$this->prepare_verify_post(
			'hcaptcha_formidable_forms_nonce',
			'hcaptcha_formidable_forms'
		);
		hcaptcha()->settings()->set( 'formidable_forms_status', [ 'form' ] );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ static::$plugin ],
				'form_id' => $form_id,
			]
		);

		$secret = null;
		add_filter(
			'pre_http_request',
			static function ( $preempt, $args, $url ) use ( &$secret ) {
				if ( 'https://api.hcaptcha.com/siteverify' === $url ) {
					$secret = $args['body']['secret'] ?? null;
				}

				return $preempt;
			},
			12,
			3
		);
		$subject = new Form();
		self::assertSame( $errors, $subject->verify( $errors, $values, $validate_args ) );
		self::assertSame( General::MODE_TEST_SECRET_KEY, $secret );
	}

	/**
	 * The canonical email matches the value accepted by native field validation.
	 *
	 * @dataProvider dp_test_email_normalization_policy
	 *
	 * @param mixed  $submitted Submitted email value.
	 * @param string $expected  Native normalized address.
	 * @param bool   $blocked   Whether the domain is disposable.
	 */
	public function test_email_normalization_policy( $submitted, string $expected, bool $blocked ): void {
		$field   = (object) [
			'id'   => 11,
			'type' => 'email',
			'name' => 'Email',
		];
		$subject = new Form();
		$entry   = $this->set_method_accessibility( $subject, 'get_entry_data' )->invoke(
			$subject,
			[ $field ],
			[ 'item_meta' => [ 11 => $submitted ] ]
		);

		add_filter(
			'hcap_disposable_email_domains',
			static function (): array {
				return [ 'disposable.example' => true ];
			}
		);
		add_filter( 'pre_transient_hcaptcha_disposable_email_blocklist', '__return_empty_array' );

		self::assertSame( [ $expected ], $entry['email_addresses'] );
		self::assertSame( $expected, $entry['data']['email'] );
		self::assertSame( $expected, $entry['data']['Email'] );
		self::assertSame( $blocked, ! ( new DisposableEmail() )->verify( $entry ) );
	}

	/**
	 * A later email field cannot replace an earlier address for policy checks.
	 */
	public function test_all_native_email_fields_are_checked(): void {
		$field     = (object) [
			'id'   => 11,
			'type' => 'email',
			'name' => 'Email',
		];
		$other     = clone $field;
		$other->id = 12;

		add_filter( 'pre_transient_hcaptcha_disposable_email_blocklist', '__return_empty_array' );
		add_filter(
			'hcap_disposable_email_domains',
			static function (): array {
				return [ 'disposable.example' => true ];
			}
		);

		$subject = new Form();
		$method  = $this->set_method_accessibility( $subject, 'get_entry_data' );
		$policy  = new DisposableEmail();
		$first   = 'first@example.com';
		$second  = 'second@example.com';
		$blocked = 'user@disposable.example';

		foreach ( [ [ $blocked, $second ], [ $first, $blocked ], [ $first, $second ] ] as $emails ) {
			$entry = $method->invoke(
				$subject,
				[ $field, $other ],
				[
					'item_meta' => [
						11 => [ $emails[0] ],
						12 => $emails[1],
					],
				]
			);

			self::assertSame( $emails, $entry['email_addresses'] );
			self::assertSame( $emails[0], $entry['data']['email'] );
			self::assertSame( ! in_array( $blocked, $emails, true ), (bool) $policy->verify( $entry ) );
		}
	}

	/**
	 * Email inputs accepted by the native Formidable field validator.
	 *
	 * @return array
	 */
	public function dp_test_email_normalization_policy(): array {
		return [
			'plain blocked'               => [ 'user@disposable.example', 'user@disposable.example', true ],
			'outer spaces'                => [ ' user@disposable.example ', 'user@disposable.example', true ],
			'singleton array with spaces' => [ [ ' user@disposable.example ' ], 'user@disposable.example', true ],
			'allowed address'             => [ ' safe@example.com ', 'safe@example.com', false ],
		];
	}

	/**
	 * Test verify() when widget id is missing.
	 *
	 * @return void
	 */
	public function test_verify_missing_widget_id(): void {
		$form_id       = $this->create_formidable_form();
		$errors        = [];
		$values        = [
			'h-captcha-response' => 'some response',
			'form_id'            => $form_id,
		];
		$validate_args = [];
		$expected      = [
			'field1' => 'Bad hCaptcha signature!',
		];

		$this->prepare_verify_post(
			'hcaptcha_formidable_forms_nonce',
			'hcaptcha_formidable_forms'
		);

		unset( $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] );

		$subject = new Form();

		self::assertSame( $expected, $subject->verify( $errors, $values, $validate_args ) );
	}
	/**
	 * Test enqueue_scripts().
	 *
	 * @return void
	 */
	public function test_enqueue_scripts(): void {
		$handle = 'captcha-api';

		wp_enqueue_script( $handle, 'some url', [], '1.0', true );

		$subject = new Form();

		self::assertTrue( wp_script_is( $handle ) );

		$subject->enqueue_scripts();

		self::assertFalse( wp_script_is( $handle ) );
	}

	/**
	 * Test admin_enqueue_scripts().
	 *
	 * @return void
	 * @noinspection JsonEncodingApiUsageInspection
	 */
	public function test_admin_enqueue_scripts(): void {
		$admin_handle   = 'admin-formidable-forms';
		$notice         = HCaptcha::get_hcaptcha_plugin_notice();
		$params         = [
			'noticeLabel'       => $notice['label'],
			'noticeDescription' => html_entity_decode( $notice['description'] ),
		];
		$expected_extra = [
			'group' => 1,
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			'data'  => 'var HCaptchaFormidableFormsObject = ' . json_encode( $params, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ';',
		];

		$subject = Mockery::mock( Form::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_formidable_forms_admin_page' )->andReturn( true );

		self::assertFalse( wp_script_is( $admin_handle ) );

		$subject->admin_enqueue_scripts();

		self::assertTrue( wp_script_is( $admin_handle ) );

		$script = wp_scripts()->registered[ $admin_handle ];

		self::assertSame( HCAPTCHA_URL . '/assets/js/admin-formidable-forms.min.js', $script->src );
		self::assertSame( [ 'jquery' ], $script->deps );
		self::assertSame( HCAPTCHA_VERSION, $script->ver );
		self::assertSame( $expected_extra, $script->extra );
	}

	/**
	 * Test admin_enqueue_scripts() when not on the Formidable Forms page.
	 *
	 * @return void
	 */
	public function test_admin_enqueue_scripts_not_on_formidable_forms_page(): void {
		$admin_handle = 'admin-formidable-forms';

		wp_dequeue_script( $admin_handle );
		wp_deregister_script( $admin_handle );

		$subject = Mockery::mock( Form::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_formidable_forms_admin_page' )->andReturn( false );

		self::assertFalse( wp_script_is( $admin_handle ) );

		$subject->admin_enqueue_scripts();

		self::assertFalse( wp_script_is( $admin_handle ) );
	}

	/**
	 * Test is_formidable_forms_admin_page().
	 *
	 * @return void
	 * @noinspection DisconnectedForeachInstructionInspection
	 */
	public function test_is_formidable_forms_admin_page(): void {
		$formidable_admin_pages = [
			'formidable_page_formidable-settings',
			'forms_page_formidable-settings',
			'customer-feedback_page_formidable-settings',
		];

		$subject = Mockery::mock( Form::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		// Not admin page.
		self::assertFalse( $subject->is_formidable_forms_admin_page() );

		// Not Formidable admin page.
		set_current_screen( 'some' );

		self::assertFalse( $subject->is_formidable_forms_admin_page() );

		// Success path. Formidable admin pages.
		foreach ( $formidable_admin_pages as $page ) {
			set_current_screen( $page );

			self::assertTrue( $subject->is_formidable_forms_admin_page() );
		}
	}

	/**
	 * Create a form through the live Formidable Forms model.
	 *
	 * @param int $parent_id Saved repeater owner.
	 *
	 * @return int
	 * @noinspection PhpRedundantOptionalArgumentInspection
	 */
	private function create_formidable_form( int $parent_id = 0 ): int {
		static $schema_version = null;

		// WordPress rolls back the version option between tests, while the tables and indexes persist.
		if ( null === $schema_version ) {
			FrmAppController::install();
			$schema_version = get_option( 'frm_db_version' );
		} else {
			update_option( 'frm_db_version', $schema_version );
		}

		$form_id = FrmForm::create(
			[
				'parent_form_id' => $parent_id,
				'form_key'       => uniqid( 'hcaptcha-form-', false ),
				'name'           => 'hCaptcha integration form',
				'description'    => '',
			]
		);

		self::assertIsInt( $form_id );

		return $form_id;
	}

	/**
	 * Apply the Dropzone check to the saved field's owner for both AJAX actions.
	 *
	 * @param bool $logged_in Dispatch the authenticated action.
	 * @dataProvider dropzone_users
	 */
	public function test_dropzone_upload( bool $logged_in ): void {
		wp_set_current_user( $logged_in ? self::factory()->user->create( [ 'role' => 'subscriber' ] ) : 0 );
		$action   = $logged_in ? 'wp_ajax_frm_submit_dropzone' : 'wp_ajax_nopriv_frm_submit_dropzone';
		$subject  = new Form();
		$form_id  = $this->create_formidable_form();
		$owner_id = $logged_in ? $form_id : $this->create_formidable_form( $form_id );
		$file_id  = FrmField::create( FrmFieldsHelper::setup_new_vars( 'file', $owner_id ) );
		self::assertIsInt( $file_id );
		$field = FrmField::getOne( $file_id );

		$_POST['form_id'] = '999999';
		$errors           = null;
		add_action(
			$action,
			static function ( $native_errors ) use ( &$errors, $field ) {
				$errors = apply_filters( 'frm_validate_file', $native_errors, $field );
			}
		);
		do_action( $action, [] );
		self::assertSame( [], $errors );

		self::assertIsInt( FrmField::create( FrmFieldsHelper::setup_new_vars( 'captcha', $form_id ) ) );
		self::assertSame( [], $subject->verify_upload( [], $field ) );
		do_action( $action, [ 'Native validation error' ] );
		self::assertSame( [ 'Native validation error' ], $errors );
		do_action( $action, [] );
		self::assertSame( [ hcap_get_error_messages()['bad-signature'] ], $errors );

		$this->prepare_verify_post( 'hcaptcha_formidable_forms_nonce', 'hcaptcha_formidable_forms', false );
		$id = [
			'source'  => [ static::$plugin ],
			'form_id' => 999999,
		];

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $id );
		do_action( $action, [] );
		self::assertSame( [ hcap_get_error_messages()['bad-signature'] ], $errors );

		$id['form_id']                         = $form_id;
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $id );
		do_action( $action, [] );
		self::assertSame( [ hcap_get_error_messages()['fail'] ], $errors );

		unset( $_POST['h-captcha-response'] );
		$this->prepare_verify_request( 'valid-upload-token' );
		do_action( $action, [] );
		self::assertSame( [], $errors );

		if ( $logged_in ) {
			unset( $_POST['hcaptcha_formidable_forms_nonce'] );
			do_action( $action, [] );
			self::assertSame( [ hcap_get_error_messages()['bad-nonce'] ], $errors );
		}

		unset( $_POST['h-captcha-response'] );
		add_filter( 'hcap_protect_form', '__return_false' );
		do_action( $action, [] );
		self::assertSame( [], $errors );
	}

	/**
	 * Staff can add files on the entry screens, which have no widget.
	 *
	 * @param string $capability Formidable capability.
	 * @dataProvider dp_staff_dropzone_upload
	 */
	public function test_staff_dropzone_upload( string $capability ): void {
		$user = self::factory()->user->create_and_get( [ 'role' => 'editor' ] );
		$user->add_cap( $capability );
		wp_set_current_user( $user->ID );

		new Form();
		$form_id = $this->create_formidable_form();
		$field   = FrmField::getOne( FrmField::create( FrmFieldsHelper::setup_new_vars( 'file', $form_id ) ) );
		self::assertIsInt( FrmField::create( FrmFieldsHelper::setup_new_vars( 'captcha', $form_id ) ) );

		$errors = null;
		add_action(
			'wp_ajax_frm_submit_dropzone',
			static function () use ( &$errors, $field ) {
				$errors = apply_filters( 'frm_validate_file', [], $field );
			}
		);
		do_action( 'wp_ajax_frm_submit_dropzone' );

		self::assertSame( [], $errors );
	}

	/** Capabilities to edit and to add entries in the admin. */
	public static function dp_staff_dropzone_upload(): array {
		return [
			[ 'frm_edit_entries' ],
			[ 'frm_create_entries' ],
		];
	}

	/** Both variants of the public Dropzone form. */
	public static function dropzone_users(): array {
		return [
			'guest'      => [ false ],
			'subscriber' => [ true ],
		];
	}
}
