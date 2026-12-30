<?php
/**
 * FormTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\Tests\Integration\Mailchimp;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Mailchimp\Form;
use HCaptcha\NativeCaptcha\MailchimpProcaptcha;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use MC4WP_Form;
use MC4WP_Procaptcha;

/**
 * Test Form class.
 *
 * @group mailchimp
 */
class FormTest extends HCaptchaPluginWPTestCase {

	/**
	 * Mailchimp for WordPress plugin entry file.
	 *
	 * @var string
	 */
	protected static $plugin = 'mailchimp-for-wp/mailchimp-for-wp.php';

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
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		unset( $_REQUEST['action'], $_REQUEST['nonce'], $_GET['mc4wp_preview_form'], $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] );
		MC4WP_Form::$instances = [];

		parent::tearDown();
	}

	/**
	 * Test init and init hooks.
	 */
	public function test_init_and_init_hooks(): void {
		$subject = new Form();

		self::assertTrue( is_plugin_active( static::$plugin ) );
		self::assertTrue( function_exists( 'mc4wp_get_form' ) );
		self::assertTrue( class_exists( MC4WP_Form::class ) );
		self::assertTrue( shortcode_exists( 'mc4wp_form' ) );
		self::assertSame( 10, has_filter( 'mc4wp_form_messages', [ $subject, 'add_hcap_error_messages' ] ) );
		self::assertSame( 20, has_filter( 'mc4wp_form_content', [ $subject, 'add_hcaptcha' ] ) );
		self::assertSame( 10, has_filter( 'mc4wp_form_errors', [ $subject, 'verify' ] ) );
		self::assertSame( 9, has_action( 'wp_print_footer_scripts', [ $subject, 'preview_scripts' ] ) );
	}

	/**
	 * Procaptcha validation and script hooks are removed from protected forms.
	 */
	public function test_disable_procaptcha(): void {
		hcaptcha()->settings()->set( 'mailchimp_status', [ 'form' ] );
		$procaptcha = MC4WP_Procaptcha::get_instance();
		add_filter( 'mc4wp_form_errors', [ $procaptcha, 'validate_form' ] );
		add_action( 'wp_print_footer_scripts', [ $procaptcha, 'maybe_enqueue_captcha_js' ], 9 );

		( new MailchimpProcaptcha() )->disable_other_captcha();

		self::assertFalse( has_filter( 'mc4wp_form_errors', [ $procaptcha, 'validate_form' ] ) );
		self::assertFalse( has_action( 'wp_print_footer_scripts', [ $procaptcha, 'maybe_enqueue_captcha_js' ] ) );
	}

	/**
	 * Test add_hcap_error_messages().
	 */
	public function test_add_hcap_error_messages(): void {
		$form = $this->create_form();

		$messages = [
			'foo' => [
				'type' => 'notice',
				'text' => 'bar',
			],
		];

		$hcap_errors = [
			'first-error'  => 'First error.',
			'second-error' => 'Second error.',
		];
		$expected    = array_merge(
			$messages,
			[
				'first-error'  => [
					'type' => 'error',
					'text' => 'First error.',
				],
				'second-error' => [
					'type' => 'error',
					'text' => 'Second error.',
				],
			]
		);
		$filter      = static function () use ( $hcap_errors ): array {
			return $hcap_errors;
		};
		$subject     = new Form();

		add_filter( 'hcap_error_messages', $filter );

		try {
			self::assertSame( $expected, $subject->add_hcap_error_messages( $messages, $form ) );
		} finally {
			remove_filter( 'hcap_error_messages', $filter );
		}
	}

	/**
	 * Test add_hcaptcha().
	 */
	public function test_add_hcaptcha(): void {
		$this->open_page_with_references();

		$content               = '<input type="submit">';
		$content_with_hcaptcha = 'Some content with hCaptcha <h-captcha ... >...</h-captcha>';
		$mc4wp_form            = $this->create_form( $content );
		$form_id               = $mc4wp_form->ID;
		$args                  = [
			'action' => 'hcaptcha_mailchimp',
			'name'   => 'hcaptcha_mailchimp_nonce',
			'id'     => [
				'source'  => [ 'mailchimp-for-wp/mailchimp-for-wp.php' ],
				'form_id' => $form_id,
			],
		];
		$expected              = $this->get_hcap_form( $args ) . $content;
		$element               = $mc4wp_form->get_element();

		$subject = new Form();

		self::assertSame( $content_with_hcaptcha, $subject->add_hcaptcha( $content_with_hcaptcha, $mc4wp_form, $element ) );
		self::assertSame( $expected, $subject->add_hcaptcha( $content, $mc4wp_form, $element ) );
	}

	/** Manual placement must leave labels, email fields and radio values untouched. */
	public function test_add_hcaptcha_shortcode_fields(): void {
		$fields  = '<label for="news">Email</label><input id="news" name="EMAIL" type="email" required>';
		$fields .= '<input type="radio" id="plan" name="PLAN" value="annual"><input type="submit" value="Sign up">';
		$form    = $this->create_form( $fields );
		$html    = do_shortcode( '[hcaptcha]' ) . $fields;
		$result  = ( new Form() )->add_hcaptcha( $html, $form, $form->get_element() );

		self::assertStringEndsWith( $fields, $result );
		self::assertSame( 1, substr_count( $result, 'name="hcaptcha_mailchimp_nonce"' ) );
		self::assertSame( 1, substr_count( $result, 'name="hcaptcha-widget-id"' ) );
	}

	/** Submit controls can share a line with other fields. */
	public function test_add_hcaptcha_submit_controls(): void {
		$fields = '<input name="EMAIL" type="email"><button type="button">Preview</button>';
		$form   = $this->create_form( $fields );
		foreach ( [ '<input type="submit">', '<button type="submit">Send</button>', '<button>Send</button>' ] as $submit ) {
			$html = ( new Form() )->add_hcaptcha( $fields . $submit, $form, $form->get_element() );
			self::assertStringStartsWith( $fields, $html );
			self::assertStringEndsWith( $submit, $html );
			self::assertSame( 1, substr_count( $html, 'name="hcaptcha-widget-id"' ) );
		}
	}

	/**
	 * Test hCaptcha in a form rendered by the live Mailchimp plugin.
	 *
	 * @return void
	 */
	public function test_live_mailchimp_form(): void {
		$content = '<p><label>Email <input type="email" name="EMAIL" required></label></p>' .
			'<p><input type="submit" value="Subscribe"></p>';
		$form    = $this->create_form( $content );

		update_option( 'mc4wp', [ 'api_key' => 'test-us1' ] );

		new Form();

		$output = do_shortcode( sprintf( '[mc4wp_form id="%d"]', $form->ID ) );

		self::assertStringContainsString( 'class="mc4wp-form mc4wp-form-' . $form->ID, $output );
		self::assertStringContainsString( 'name="EMAIL"', $output );
		self::assertStringContainsString( 'name="_mc4wp_form_id" value="' . $form->ID . '"', $output );
		self::assertStringContainsString( '<h-captcha', $output );
		self::assertStringContainsString( 'name="hcaptcha_mailchimp_nonce"', $output );
		self::assertLessThan( strpos( $output, 'type="submit"' ), strpos( $output, '<h-captcha' ) );
	}

	/**
	 * Test add_hcaptcha() with built-in form interaction.
	 *
	 * @return void
	 */
	public function test_add_hcaptcha_with_form_interaction(): void {
		$content    = '<input type="submit">';
		$mc4wp_form = $this->create_form( $content );
		$element    = $mc4wp_form->get_element();
		$subject    = new Form();

		add_filter( 'hcap_delay_api_event', '__return_true' );

		try {
			$actual = $subject->add_hcaptcha( $content, $mc4wp_form, $element );
		} finally {
			remove_filter( 'hcap_delay_api_event', '__return_true' );
		}

		self::assertStringContainsString( 'class="h-captcha hcaptcha-api-delayed"', $actual );
	}

	/**
	 * Test verify().
	 */
	public function test_verify(): void {
		$mc4wp_form = $this->create_form();
		$form_id    = $mc4wp_form->ID;

		$this->prepare_verify_post( 'hcaptcha_mailchimp_nonce', 'hcaptcha_mailchimp' );
		$this->prepare_widget_id( $form_id );

		$subject = new Form();

		self::assertSame( [], $subject->verify( [], $mc4wp_form ) );
	}

	/**
	 * Test verify() with a shortcode.
	 */
	public function test_verify_with_shortcode(): void {
		$name       = 'some_nonce';
		$action     = 'some';
		$content    = sprintf( '[hcaptcha name="%s" action="%s"]', $name, $action );
		$mc4wp_form = $this->create_form( $content );
		$form_id    = $mc4wp_form->ID;

		$this->prepare_verify_post( 'hcaptcha_mailchimp_nonce', 'hcaptcha_mailchimp' );
		$this->prepare_widget_id( $form_id );

		$subject = new Form();

		self::assertSame( [], $subject->verify( [], $mc4wp_form ) );
	}

	/**
	 * Test verify() not verified.
	 */
	public function test_verify_not_verified(): void {
		$mc4wp_form = $this->create_form();
		$form_id    = $mc4wp_form->ID;

		$this->prepare_verify_post( 'hcaptcha_mailchimp_nonce', 'hcaptcha_mailchimp', false );
		$this->prepare_widget_id( $form_id );

		$subject = new Form();

		self::assertSame( [ 'fail' ], $subject->verify( [], $mc4wp_form ) );
	}

	/**
	 * Test verify() with a bad widget id.
	 */
	public function test_verify_bad_widget_id(): void {
		$mc4wp_form = $this->create_form();
		$form_id    = $mc4wp_form->ID;

		$this->prepare_verify_post( 'hcaptcha_mailchimp_nonce', 'hcaptcha_mailchimp' );
		$this->prepare_widget_id(
			$form_id,
			[
				'source'  => [ 'WordPress' ],
				'form_id' => $form_id,
			]
		);

		$subject = new Form();

		self::assertSame( [ 'bad-signature' ], $subject->verify( [], $mc4wp_form ) );
	}

	/**
	 * Test preview_scripts().
	 *
	 * @return void
	 * @noinspection JsonEncodingApiUsageInspection
	 */
	public function test_preview_scripts(): void {
		$form_id        = 123;
		$action         = 'hcaptcha_mailchimp';
		$name           = 'hcaptcha_mailchimp_nonce';
		$admin_handle   = 'admin-mailchimp';
		$id             = [
			'source'  => [ 'mailchimp-for-wp/mailchimp-for-wp.php' ],
			'form_id' => $form_id,
		];
		$params         = [
			'action'     => $action,
			'name'       => $name,
			'nonceField' => wp_nonce_field( $action, $name, false, false ),
			'widget'     => HCaptcha::get_widget( $id ),
		];
		$expected_extra = [
			'group' => 1,
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			'data'  => 'var HCaptchaMailchimpObject = ' . json_encode( $params, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ';',
		];

		$subject = new Form();

		self::assertFalse( wp_script_is( $admin_handle ) );

		$subject->preview_scripts();

		self::assertFalse( wp_script_is( $admin_handle ) );

		$_GET['mc4wp_preview_form'] = $form_id;

		$subject->preview_scripts();

		self::assertTrue( wp_script_is( $admin_handle ) );

		$script = wp_scripts()->registered[ $admin_handle ];

		self::assertSame( HCAPTCHA_URL . '/assets/js/admin-mailchimp.min.js', $script->src );
		self::assertSame( [], $script->deps );
		self::assertSame( HCAPTCHA_VERSION, $script->ver );
		self::assertSame( $expected_extra, $script->extra );
	}

	/**
	 * Create a form through the live Mailchimp plugin model.
	 *
	 * @param string $content Form HTML.
	 *
	 * @return MC4WP_Form
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function create_form( string $content = '<input type="submit">' ): MC4WP_Form {
		$current_user_id = get_current_user_id();
		$admin_user_id   = $this->factory()->user->create( [ 'role' => 'administrator' ] );
		$post_data       = [
			'post_title'   => 'Mailchimp Test Form',
			'post_content' => $content,
			'post_status'  => 'publish',
			'post_type'    => 'mc4wp-form',
		];

		wp_set_current_user( $admin_user_id );

		try {
			$form_id = $this->factory()->post->create( $post_data );
		} finally {
			wp_set_current_user( $current_user_id );
		}

		unset( MC4WP_Form::$instances[ $form_id ] );

		return mc4wp_get_form( $form_id );
	}

	/**
	 * Prepare widget id.
	 *
	 * @param int   $form_id Form id.
	 * @param array $id      Widget id.
	 *
	 * @return void
	 */
	private function prepare_widget_id( int $form_id, array $id = [] ): void {
		$id = $id ?: [
			'source'  => [ 'mailchimp-for-wp/mailchimp-for-wp.php' ],
			'form_id' => $form_id,
		];

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $id );
	}
}
