<?php
/**
 * RegisterTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpLanguageLevelInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\BuddyPress;

use BP_REST_Signup_Endpoint;
use HCaptcha\BuddyPress\Register;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use WP_Error;
use WP_REST_Request;

/**
 * Test Register.
 *
 * @group bp
 */
class RegisterTest extends HCaptchaPluginWPTestCase {

	/**
	 * Plugin relative path.
	 *
	 * @var string
	 */
	protected static $plugin = 'buddypress/bp-loader.php';

	/**
	 * Hooks to replay after loading BuddyPress.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [
		'plugins_loaded',
		'setup_theme',
		'after_setup_theme',
		'init',
	];

	/**
	 * Initialize BuddyPress after the WordPress test bootstrap.
	 *
	 * @var bool
	 */
	protected static bool $force_plugin_load_hooks = true;

	/**
	 * Enable the BuddyPress components used by these tests.
	 *
	 * @return void
	 */
	protected function before_load_test_plugins(): void {
		add_filter(
			'bp_active_components',
			static function ( $components ) {
				$components['groups'] = '1';

				return $components;
			}
		);
	}

	/**
	 * Tear down the test.
	 */
	public function tearDown(): void {
		global $bp;

		unset( $bp->signup, $GLOBALS['wp_rest_application_password_uuid'] );

		parent::tearDown();
	}

	/**
	 * Test init hooks.
	 *
	 * @return void
	 */
	public function test_init_hooks(): void {
		$subject = new Register();

		self::assertSame( 10, has_action( 'bp_before_registration_submit_buttons', [ $subject, 'add_captcha' ] ) );
		self::assertSame( 10, has_action( 'bp_signup_validate', [ $subject, 'verify' ] ) );
		self::assertSame( 10, has_filter( 'bp_rest_signup_create_item_permissions_check', [ $subject, 'verify_rest' ] ) );
		self::assertSame( 20, has_action( 'wp_head', [ $subject, 'print_inline_styles' ] ) );
	}

	/**
	 * The REST signup permission check rejects a request without hCaptcha proof.
	 */
	public function test_rest_signup_requires_hcaptcha(): void {
		new Register();
		$request = new WP_REST_Request( 'POST', '/buddypress/v1/signup' );
		$request->set_body_params(
			[
				'user_login' => 'testuser',
				'user_email' => 'user@example.com',
				'password'   => 'Password123!',
			]
		);

		$result = ( new BP_REST_Signup_Endpoint() )->create_item_permissions_check( $request );

		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 400, $result->get_error_data()['status'] );
	}

	/**
	 * The REST signup accepts a valid proof sent in the request body.
	 *
	 * @param string $transport Request transport.
	 * @dataProvider dp_rest_transport
	 */
	public function test_rest_signup_accepts_valid_hcaptcha( string $transport ): void {
		$this->prepare_verify_post( 'hcaptcha_bp_register_nonce', 'hcaptcha_bp_register' );
		$this->prepare_widget_id();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Capture the test proof before moving it into the REST request.
		$proof = $_POST;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Prove REST request parameters supply the proof.
		$_POST = [];

		$params  = array_merge(
			[
				'user_login' => 'testuser',
				'user_email' => 'user@example.com',
				'password'   => 'Password123!',
			],
			$proof
		);
		$request = new WP_REST_Request( 'POST', '/buddypress/v1/signup' );
		if ( 'json' === $transport ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $params ) );
		} else {
			$request->set_body_params( $params );
		}

		new Register();

		self::assertTrue( ( new BP_REST_Signup_Endpoint() )->create_item_permissions_check( $request ) );
	}

	/**
	 * REST request transports.
	 *
	 * @return array
	 */
	public function dp_rest_transport(): array {
		return [
			'form body' => [ 'body' ],
			'JSON body' => [ 'json' ],
		];
	}

	/**
	 * A proof signed for another BuddyPress form cannot authorize a signup.
	 */
	public function test_rest_signup_rejects_other_form_proof(): void {
		$this->prepare_verify_post( 'hcaptcha_bp_register_nonce', 'hcaptcha_bp_register' );
		$this->prepare_widget_id();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Build a forged REST proof from test data.
		$proof = $_POST;
		$proof = array_replace(
			$proof,
			[
				HCaptcha::HCAPTCHA_WIDGET_ID => HCaptcha::widget_id_value(
					[
						'source'  => [ 'buddypress/bp-loader.php' ],
						'form_id' => 'create_group',
					]
				),
			]
		);
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The REST proof must come from the request body.
		$_POST = [];

		$request = new WP_REST_Request( 'POST', '/buddypress/v1/signup' );
		$request->set_body_params(
			array_merge(
				[
					'user_login' => 'testuser',
					'user_email' => 'user@example.com',
				],
				$proof
			)
		);
		new Register();

		self::assertInstanceOf( WP_Error::class, ( new BP_REST_Signup_Endpoint() )->create_item_permissions_check( $request ) );
	}

	/**
	 * REST signup checks the native email instead of a spoofed generic email.
	 */
	public function test_rest_signup_uses_native_email_policy(): void {
		add_filter(
			'hcap_disposable_email_domains',
			static function (): array {
				return [ 'disposable.example' => true ];
			}
		);
		$this->prepare_verify_post( 'hcaptcha_bp_register_nonce', 'hcaptcha_bp_register' );
		$this->prepare_widget_id();
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		hcaptcha()->settings()->set( 'bp_status', [ 'registration' ] );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Move the test proof into the REST request.
		$proof = $_POST;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The REST proof must come from the request body.
		$_POST = [];

		$request = new WP_REST_Request( 'POST', '/buddypress/v1/signup' );
		$request->set_body_params(
			array_merge(
				[
					'user_login' => 'testuser',
					'user_email' => 'user@disposable.example',
					'email'      => 'safe@example.com',
				],
				$proof
			)
		);
		new Register();

		$result = ( new BP_REST_Signup_Endpoint() )->create_item_permissions_check( $request );

		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( hcap_get_error_messages()['disposable-email'], $result->get_error_message() );
	}

	/**
	 * An application password does not replace hCaptcha.
	 *
	 * @param string $capability   User capability.
	 * @param bool   $is_protected Whether the form is protected.
	 * @param bool   $expected     Whether the signup is allowed.
	 *
	 * @dataProvider dp_test_rest_signup_of_application
	 */
	public function test_rest_signup_of_application( string $capability, bool $is_protected, bool $expected ): void {
		wp_set_current_user( $this->factory()->user->create() );
		wp_get_current_user()->add_cap( $capability );
		$GLOBALS['wp_rest_application_password_uuid'] = wp_generate_uuid4();

		add_filter(
			'hcap_protect_form',
			static function ( $value, $source, $form_id ) use ( $is_protected ) {
				return [ 'buddypress/bp-loader.php' ] === $source && 'register' === $form_id ? $is_protected : $value;
			},
			10,
			3
		);

		new Register();

		$request = new WP_REST_Request( 'POST', '/buddypress/v1/signup' );
		$request->set_body_params(
			[
				'user_login' => 'testuser',
				'user_email' => 'user@example.com',
				'password'   => 'Password123!',
			]
		);

		$result = ( new BP_REST_Signup_Endpoint() )->create_item_permissions_check( $request );

		self::assertSame( $expected ? true : 'hcaptcha_bp_rest_signup', is_wp_error( $result ) ? $result->get_error_code() : $result );
	}

	/**
	 * Data provider for test_rest_signup_of_application().
	 *
	 * @return array
	 */
	public function dp_test_rest_signup_of_application(): array {
		return [
			'member'                    => [ 'read', true, false ],
			'moderator'                 => [ 'bp_moderate', true, true ],
			'allowed by the site owner' => [ 'read', false, true ],
		];
	}

	/**
	 * An earlier permission denial is preserved.
	 */
	public function test_rest_signup_preserves_permission_denial(): void {
		$request = new WP_REST_Request( 'POST', '/buddypress/v1/signup' );
		$subject = new Register();

		self::assertFalse( $subject->verify_rest( false, $request ) );
	}

	/**
	 * Test add_captcha().
	 */
	public function test_add_captcha(): void {
		$args     = [
			'action' => 'hcaptcha_bp_register',
			'name'   => 'hcaptcha_bp_register_nonce',
			'id'     => [
				'source'  => [ 'buddypress/bp-loader.php' ],
				'form_id' => 'register',
			],
		];
		$expected =
			'<div class="hcap_buddypress_register_form">' .
			$this->get_hcap_form( $args ) .
			'</div>';

		$subject = new Register();

		ob_start();

		$subject->add_captcha();

		self::assertSame( $expected, ob_get_clean() );
	}

	/**
	 * Test hCaptcha in the live BuddyPress registration template.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_live_registration_template(): void {
		$bp         = buddypress();
		$bp->signup = (object) [
			'step'   => 'request-details',
			'errors' => [],
		];
		$subject    = new Register();
		$template   = bp_locate_template( 'members/register.php' );
		$html       = bp_buffer_template_part( 'members/register', null, false );

		self::assertTrue( is_plugin_active( static::$plugin ) );
		self::assertStringStartsWith(
			wp_normalize_path( WP_PLUGIN_DIR . '/buddypress/' ),
			wp_normalize_path( (string) $template )
		);
		self::assertStringContainsString( 'name="signup_form"', $html );
		self::assertStringContainsString( 'name="signup_email"', $html );
		self::assertStringContainsString( 'class="hcap_buddypress_register_form"', $html );
		self::assertStringContainsString( 'name="hcaptcha_bp_register_nonce"', $html );
		self::assertSame( 10, has_action( 'bp_before_registration_submit_buttons', [ $subject, 'add_captcha' ] ) );
	}

	/**
	 * Test add_captcha() with an error.
	 */
	public function test_register_error(): void {
		global $bp;

		$args                     = [
			'action' => 'hcaptcha_bp_register',
			'name'   => 'hcaptcha_bp_register_nonce',
			'id'     => [
				'source'  => [ 'buddypress/bp-loader.php' ],
				'form_id' => 'register',
			],
		];
		$hcaptcha_response_verify = 'some response';

		$bp->signup = (object) [
			'errors' => [
				'hcaptcha_response_verify' => $hcaptcha_response_verify,
			],
		];

		$expected =
			'<div class="hcap_buddypress_register_form">' .
			'<div class="error">' .
			$hcaptcha_response_verify .
			'</div>' .
			$this->get_hcap_form( $args ) .
			'</div>';
		$subject  = new Register();

		ob_start();

		$subject->add_captcha();

		self::assertSame( $expected, ob_get_clean() );
	}

	/**
	 * Test verify().
	 */
	public function test_verify(): void {
		$this->prepare_verify_post( 'hcaptcha_bp_register_nonce', 'hcaptcha_bp_register' );
		$this->prepare_widget_id();

		$subject = new Register();

		self::assertTrue( $subject->verify() );
	}

	/**
	 * Test verify() not verified.
	 */
	public function test_verify_not_verified(): void {
		global $bp;

		$bp->signup = (object) [
			'errors' => [],
		];
		$expected   = (object) [
			'errors' => [
				'hcaptcha_response_verify' => 'Please complete the hCaptcha.',
			],
		];
		$subject    = new Register();

		$this->prepare_verify_post( 'hcaptcha_bp_register_nonce', 'hcaptcha_bp_register', null );
		$this->prepare_widget_id();

		self::assertFalse( $subject->verify() );

		self::assertEquals( $expected, $bp->signup );
	}

	/**
	 * Test print_inline_styles().
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	public function test_print_inline_styles(): void {
		$subject = new Register();

		ob_start();

		$subject->print_inline_styles();
		$css = (string) ob_get_clean();

		self::assertStringContainsString( '<style>', $css );
		self::assertStringContainsString( '.hcap_buddypress_register_form', $css );
		self::assertStringContainsString( 'margin-inline-start', $css );
		self::assertStringContainsString( '@media', $css );
	}

	/**
	 * Prepare hCaptcha widget id.
	 *
	 * @return void
	 */
	private function prepare_widget_id(): void {
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'buddypress/bp-loader.php' ],
				'form_id' => 'register',
			]
		);
	}

	/**
	 * Check the native signup email instead of a generic submitted alias.
	 *
	 * @dataProvider dp_test_native_email_policy
	 *
	 * @param string $email   Native email.
	 * @param bool   $blocked Whether disposal policy rejects it.
	 */
	public function test_native_email_policy( string $email, bool $blocked ): void {
		global $bp;

		add_filter(
			'hcap_disposable_email_domains',
			static function (): array {
				return [ 'disposable.example' => true ];
			}
		);
		$bp->signup            = (object) [
			'errors' => [],
			'email'  => $email,
		];
		$_POST['signup_email'] = $email;
		$_POST['email']        = 'safe@example.com';
		$this->prepare_widget_id();
		$this->prepare_verify_post( 'hcaptcha_bp_register_nonce', 'hcaptcha_bp_register' );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		hcaptcha()->settings()->set( 'bp_status', [ 'registration' ] );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
		self::assertTrue( hcaptcha()->settings()->is_on( 'disposable_email' ) );

		self::assertSame( ! $blocked, ( new Register() )->verify() );
		self::assertSame( $blocked ? hcap_get_error_messages()['disposable-email'] : '', $bp->signup->errors['hcaptcha_response_verify'] ?? '' );
	}

	/**
	 * Native email policy controls.
	 *
	 * @return array
	 */
	public function dp_test_native_email_policy(): array {
		return [
			'disposable email'  => [ 'user@disposable.example', true ],
			'permanent email'   => [ 'safe@example.com', false ],
			'normalized domain' => [ 'user@dispo!sable.example', true ],
			'email-free data'   => [ '', false ],
		];
	}
}
