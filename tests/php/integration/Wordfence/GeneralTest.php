<?php
/**
 * GeneralTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpLanguageLevelInspection */
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
/** @noinspection PhpUndefinedFunctionInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\Wordfence;

use HCaptcha\Avada\Login as AvadaLogin;
use HCaptcha\BBPress\Login as BBPressLogin;
use HCaptcha\ElementorPro\Login as ElementorProLogin;
use HCaptcha\Helpers\FormSubmitTime;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use HCaptcha\Wordfence\General;
use HCaptcha\Wordfence\LoginPreflight;
use HCaptcha\WP\Login;
use HCaptcha\WP\LoginOut;
use HCaptcha\WP\Register;
use ReflectionClass;
use RuntimeException;
use tad\FunctionMocker\FunctionMocker;
use WordfenceLS\Controller_AJAX;
use WordfenceLS\Controller_CAPTCHA as WordfenceCaptcha;
use WordfenceLS\Controller_Settings as WordfenceSettings;
use WordfenceLS\Controller_WordfenceLS;
use WordfenceLS\Model_View as WordfenceView;
use WordfenceLS\ViewNotFoundException;
use WP_Error;
use WP_User;

/**
 * Test General class.
 *
 * @group wordfence
 */
class GeneralTest extends HCaptchaPluginWPTestCase {
	/**
	 * Register the admin notice when the installed Wordfence API exposes native hCaptcha settings.
	 */
	public function test_admin_script_with_native_hcaptcha_capability(): void {
		$this->skip_unsupported_hcaptcha_provider( 'hcaptcha' );
		hcaptcha()->settings()->set( 'wordfence_status', [ 'login' ] );
		$subject = new General();

		self::assertSame( 10, has_action( 'admin_enqueue_scripts', [ $subject, 'admin_enqueue_scripts' ] ) );
		$subject->admin_enqueue_scripts( 'other' );
		self::assertFalse( wp_script_is( 'admin-wordfence' ) );
		$subject->admin_enqueue_scripts( 'toplevel_page_WFLS' );
		self::assertTrue( wp_script_is( 'admin-wordfence' ) );
		self::assertStringContainsString( 'HCaptchaWordfenceObject', wp_scripts()->get_data( 'admin-wordfence', 'data' ) );
	}

	/**
	 * Disabling the Wordfence integration leaves native WordPress login protected.
	 */
	public function test_disabled_wordfence_integration_keeps_native_login_protected(): void {
		update_option(
			'hcaptcha_settings',
			[
				'wordfence_status' => [],
				'wp_status'        => [ 'login' ],
				'login_limit'      => 0,
			]
		);
		hcaptcha()->init_hooks();
		$wp_login = new Login();
		new General();
		$this->mark_native_login_context();
		self::assertTrue( is_plugin_active( static::$plugin ) );
		self::assertStringContainsString( 'recaptchacompat=off', hcaptcha()->get_api_src() );

		ob_start();
		do_action( 'login_form' );
		$form = (string) ob_get_clean();
		$user = new WP_User( 1 );

		self::assertStringContainsString( 'class="h-captcha', $form );
		self::assertSame( 10, has_action( 'login_form', [ $wp_login, 'add_captcha' ] ) );
		self::assertSame( PHP_INT_MAX, has_filter( 'wp_authenticate_user', [ $wp_login, 'check_signature' ] ) );
		$result = apply_filters( 'wp_authenticate_user', $user, 'password' );
		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 'bad-signature', $result->get_error_code() );
	}

	/**
	 * An unintegrated Wordfence CAPTCHA remains available alongside native hCaptcha.
	 */
	public function test_disabled_wordfence_integration_preserves_wordfence_captcha(): void {
		$this->configure_wordfence_captcha( 'recaptcha' );
		update_option(
			'hcaptcha_settings',
			[
				'wordfence_status' => [],
				'wp_status'        => [ 'login' ],
			]
		);
		hcaptcha()->init_hooks();
		new General();
		$this->mark_native_login_context();

		do_action( 'login_enqueue_scripts' );

		self::assertTrue( wp_script_is( 'wordfence-ls-recaptcha' ) );
		self::assertTrue( $this->wordfence_captcha_required_during_authentication() );
		self::assertStringContainsString( 'recaptchacompat=off', hcaptcha()->get_api_src() );
		$result = apply_filters( 'authenticate', null, 'nonexistent-wordfence-user', 'invalid-password' );
		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 'wfls_captcha_verify', $result->get_error_code() );
	}

	/**
	 * An unsigned native registration still belongs to the active hCaptcha verifier.
	 */
	public function test_unsigned_native_registration_keeps_hcaptcha_owner(): void {
		$subject = $this->enable_wordfence_integration( [ 'register' ] );
		$this->mark_native_registration_context();
		FunctionMocker::replace(
			'\\HCaptcha\\Helpers\\HCaptcha::decode_id_info',
			[
				'valid' => false,
				'id'    => [],
			]
		);

		self::assertTrue( $this->set_method_accessibility( $subject, 'is_native_registration_protected' )->invoke( $subject ) );
	}


	/**
	 * HCaptcha modules loaded before each test.
	 *
	 * @var array<string, object>
	 */
	private array $original_loaded_classes = [];

	/**
	 * Plugin relative path.
	 *
	 * @var string
	 */
	protected static $plugin = 'wordfence/wordfence.php';

	/**
	 * Wordfence can expose recoverable duplicate-column migration errors on Windows MySQL.
	 *
	 * @var array<string, string[]>
	 */
	protected static array $plugin_allowed_activation_errors = [
		'wordfence/wordfence.php' => [ 'unexpected_output' ],
	];

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		$this->original_loaded_classes = $this->get_protected_property( hcaptcha(), 'loaded_classes' );

		// Restore the live plugin hooks reset by WordPress test isolation.
		Controller_WordfenceLS::shared()->init();
	}

	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		$settings = WordfenceSettings::shared();

		foreach ( $this->get_wordfence_captcha_setting_keys() as $setting_key ) {
			$settings->remove( $setting_key );
		}

		wp_dequeue_script( 'wordfence-ls-recaptcha' );
		wp_deregister_script( 'wordfence-ls-recaptcha' );
		wp_dequeue_script( 'wordfence-ls-hcaptcha' );
		wp_deregister_script( 'wordfence-ls-hcaptcha' );
		wp_dequeue_script( 'wordfence-ls-login' );
		wp_deregister_script( 'wordfence-ls-login' );
		wp_dequeue_script( 'admin-wordfence' );
		wp_deregister_script( 'admin-wordfence' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		unset( $_GET['action'] );
		$this->set_protected_property( hcaptcha(), 'loaded_classes', $this->original_loaded_classes );

		parent::tearDown();
	}

	/**
	 * Test that the live Wordfence Login Security plugin is loaded.
	 *
	 * @return void
	 */
	public function test_live_plugin_is_loaded(): void {
		$plugin_dir  = realpath( WP_PLUGIN_DIR . '/wordfence' );
		$plugin_file = wp_normalize_path( ( new ReflectionClass( Controller_WordfenceLS::class ) )->getFileName() );

		self::assertTrue( is_plugin_active( 'wordfence/wordfence.php' ) );
		self::assertNotFalse( $plugin_dir );
		self::assertStringStartsWith(
			trailingslashit( wp_normalize_path( $plugin_dir ) ),
			$plugin_file
		);
		self::assertTrue( version_compare( constant( 'WORDFENCE_LS_VERSION' ), '1.1.16', '>=' ) );
	}

	/**
	 * Test init_hooks().
	 *
	 * @param string $wordfence_status Wordfence status.
	 * @dataProvider dp_test_init_hooks
	 */
	public function test_init_hooks( string $wordfence_status ): void {
		if ( 'login' === $wordfence_status ) {
			update_option(
				'hcaptcha_settings',
				[
					'wordfence_status' => [ 'login' ],
				]
			);
		}

		hcaptcha()->init_hooks();

		$subject = new General();

		self::assertTrue( apply_filters( 'hcap_wp_login_protection_enabled', true ) );

		if ( 'login' === $wordfence_status ) {
			self::assertSame( [ 'on' ], hcaptcha()->settings()->get( 'recaptcha_compat_off' ) );
			self::assertSame( 20, has_action( 'login_enqueue_scripts', [ $subject, 'remove_wordfence_recaptcha_script' ] ) );
			self::assertSame( 10, has_filter( 'wordfence_ls_require_captcha', [ $subject, 'block_wordfence_recaptcha' ] ) );
			self::assertSame(
				self::has_native_hcaptcha_support() ? 10 : false,
				has_action( 'admin_enqueue_scripts', [ $subject, 'admin_enqueue_scripts' ] )
			);
		}
	}

	/**
	 * Data provider for test_init_hooks().
	 *
	 * @return array
	 */
	public function dp_test_init_hooks(): array {
		return [
			'not active' => [ '' ],
			'active'     => [ 'login' ],
		];
	}

	/**
	 * Test that the live Wordfence CAPTCHA script is removed.
	 *
	 * @param string $provider      CAPTCHA provider.
	 * @param string $script_handle Wordfence script handle.
	 *
	 * @return void
	 * @dataProvider dp_test_remove_wordfence_captcha_script
	 */
	public function test_remove_wordfence_captcha_script( string $provider, string $script_handle ): void {
		$this->skip_unsupported_hcaptcha_provider( $provider );
		$this->configure_wordfence_captcha( $provider );
		$this->enable_wordfence_integration( [ 'register' ] );
		$this->mark_native_registration_context();

		$wordfence_enqueued_script = false;

		add_action(
			'login_enqueue_scripts',
			static function () use ( &$wordfence_enqueued_script, $script_handle ) {
				$wordfence_enqueued_script = wp_script_is( $script_handle );
			},
			15
		);

		self::assertTrue( WordfenceCaptcha::shared()->enabled() );
		self::assertFalse( wp_script_is( $script_handle, 'registered' ) );

		do_action( 'login_enqueue_scripts' );

		self::assertTrue( $wordfence_enqueued_script );
		self::assertFalse( wp_script_is( $script_handle ) );
		self::assertFalse( wp_script_is( $script_handle, 'registered' ) );
		self::assertFalse( wp_script_is( 'wordfence-ls-login' ) );
		self::assertFalse( wp_script_is( 'wordfence-ls-login', 'registered' ) );
	}

	/**
	 * Keep Wordfence CAPTCHA script when no hCaptcha verifier owns the page.
	 *
	 * @param string   $action    WordPress login action.
	 * @param string[] $wp_status Enabled native hCaptcha forms.
	 * @dataProvider dp_test_preserve_wordfence_captcha_script
	 */
	public function test_preserve_wordfence_captcha_script( string $action, array $wp_status ): void {
		$this->configure_wordfence_captcha( 'recaptcha' );
		$this->enable_wordfence_integration( $wp_status );

		if ( 'register' === $action ) {
			$this->mark_native_registration_context();
		} else {
			$this->mark_native_login_context();
		}

		do_action( 'login_enqueue_scripts' );

		self::assertTrue( wp_script_is( 'wordfence-ls-recaptcha' ) );
		self::assertTrue( wp_script_is( 'wordfence-ls-login' ) );
		self::assertStringContainsString( 'recaptchacompat=off', hcaptcha()->get_api_src() );
	}

	/**
	 * Protected native login omits Wordfence CAPTCHA while retaining its 2FA script.
	 *
	 * @param string $action Action that shows the native login form.
	 *
	 * @dataProvider dp_test_protected_login_removes_wordfence_captcha_script
	 */
	public function test_protected_login_removes_wordfence_captcha_script( string $action ): void {
		$this->configure_wordfence_captcha( 'recaptcha' );
		$this->enable_wordfence_integration( [ 'login' ] );
		$this->mark_native_login_context( $action );

		do_action( 'login_enqueue_scripts' );

		self::assertFalse( wp_script_is( 'wordfence-ls-recaptcha' ) );
		self::assertTrue( wp_script_is( 'wordfence-ls-login' ) );
		self::assertStringContainsString(
			'WFLSVars.useCAPTCHA = false',
			implode( "\n", wp_scripts()->get_data( 'wordfence-ls-login', 'before' ) )
		);
	}

	/**
	 * Data provider for test_protected_login_removes_wordfence_captcha_script().
	 *
	 * @return array
	 */
	public function dp_test_protected_login_removes_wordfence_captcha_script(): array {
		return [
			'login'                    => [ 'login' ],
			'entered recovery mode'    => [ 'entered_recovery_mode' ],
			'action of another plugin' => [ 'some-plugin-action' ],
		];
	}

	/** A per-form exemption leaves the native Wordfence provider available. */
	public function test_native_login_with_form_exemption_keeps_wordfence(): void {
		$this->configure_wordfence_captcha( 'recaptcha' );
		$this->enable_wordfence_integration( [ 'login' ] );
		$this->mark_native_login_context();
		add_filter( 'hcap_protect_form', '__return_false' );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => HCaptcha::get_class_source( Login::class ),
				'form_id' => 'login',
			]
		);

		do_action( 'login_enqueue_scripts' );

		self::assertTrue( wp_script_is( 'wordfence-ls-recaptcha' ) );
		self::assertTrue( $this->wordfence_captcha_required_during_authentication() );
	}

	/**
	 * Data provider for native pages that remain owned by Wordfence.
	 *
	 * @return array
	 */
	public function dp_test_preserve_wordfence_captcha_script(): array {
		return [
			'login hCaptcha off'        => [ 'login', [] ],
			'registration hCaptcha off' => [ 'register', [ 'login' ] ],
		];
	}

	/**
	 * Data provider for test_remove_wordfence_captcha_script().
	 *
	 * @return array
	 */
	public function dp_test_remove_wordfence_captcha_script(): array {
		return [
			'reCAPTCHA' => [ 'recaptcha', 'wordfence-ls-recaptcha' ],
			'hCaptcha'  => [ 'hcaptcha', 'wordfence-ls-hcaptcha' ],
		];
	}

	/**
	 * Test block_wordfence_recaptcha().
	 *
	 * @param string $provider CAPTCHA provider.
	 *
	 * @return void
	 * @dataProvider dp_test_captcha_provider
	 */
	public function test_block_wordfence_recaptcha( string $provider ): void {
		$this->skip_unsupported_hcaptcha_provider( $provider );
		$this->configure_wordfence_captcha( $provider );

		self::assertTrue( WordfenceCaptcha::shared()->is_captcha_required() );

		$subject = $this->enable_wordfence_integration( [ 'login' ] );
		$this->mark_native_login_context();

		self::assertTrue( $subject->block_wordfence_recaptcha( true ) );
		self::assertFalse( $subject->block_wordfence_recaptcha( false ) );
		self::assertTrue( $this->wordfence_captcha_required_during_authentication() );
	}

	/**
	 * Wordfence must still verify login when its hCaptcha replacement is disabled.
	 */
	public function test_native_wordfence_login_without_hcaptcha_replacement(): void {
		$this->configure_wordfence_captcha( 'recaptcha' );
		$this->enable_wordfence_integration();
		$this->mark_native_login_context();

		self::assertTrue( $this->wordfence_captcha_required_during_authentication() );
	}

	/**
	 * A widget identity alone cannot replace CAPTCHA during authentication.
	 */
	public function test_native_wordfence_login_preflight_with_hcaptcha_replacement(): void {
		$this->configure_wordfence_captcha( 'recaptcha' );
		$this->enable_wordfence_integration( [ 'login' ] );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => HCaptcha::get_class_source( Login::class ),
				'form_id' => 'login',
			]
		);

		self::assertTrue( $this->wordfence_captcha_required_during_authentication() );
		$result = apply_filters( 'authenticate', null, 'nonexistent-wordfence-user', 'invalid-password' );
		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 'wfls_captcha_verify', $result->get_error_code() );

		$this->mark_native_login_context();
		self::assertFalse( $this->wordfence_captcha_required_during_authentication() );

		$login = hcaptcha()->get( Login::class );
		remove_filter( 'wp_authenticate_user', [ $login, 'check_signature' ], PHP_INT_MAX );
		self::assertTrue( $this->wordfence_captcha_required_during_authentication() );
	}

	/**
	 * A Wordfence password check and the final native login share one remote verification.
	 */
	public function test_wordfence_preflight_redeems_once_for_the_same_login(): void {
		$this->configure_wordfence_captcha( 'recaptcha' );
		$this->enable_wordfence_integration( [ 'login' ] );
		$this->prepare_verify_post( 'hcaptcha_login_nonce', 'hcaptcha_login' );
		$source = HCaptcha::get_class_source( Login::class );
		$login  = hcaptcha()->get( Login::class );

		hcaptcha()->settings()->set( 'set_min_submit_time', [ 'on' ] );
		hcaptcha()->settings()->set( 'min_submit_time', 1 );
		remove_filter( 'hcap_verify_fst_token', '__return_true' );
		$preflight_fst = $this->create_timing_token();

		$_POST['hcap_fst_token'] = $preflight_fst;
		$_POST['action']         = 'wordfence_ls_authenticate';
		$_POST['log']            = 'wordfence-grant-user';
		$_POST['pwd']            = 'wordfence-test-password';
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$name = HCaptcha::HCAPTCHA_SIGNATURE . '-' . base64_encode( Login::class );

		$_POST[ $name ]                        = $this->get_encoded_signature( Login::class, $source, 'wp-login', true );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => $source,
				'form_id' => 'login',
			]
		);

		$user_id = $this->factory()->user->create(
			[
				'user_login' => 'wordfence-grant-user',
				'user_pass'  => 'wordfence-test-password',
			]
		);

		$calls = 0;
		add_filter(
			'pre_http_request',
			static function ( $result, $args, $url ) use ( &$calls ) {
				if ( hcaptcha()->get_verify_url() === $url ) {
					++$calls;
					return [
						'response' => [ 'code' => 200 ],
						'body'     => wp_json_encode( [ 'success' => 1 === $calls ] ),
					];
				}
				return $result;
			},
			PHP_INT_MAX,
			3
		);

		// Run the installed credential verifier without the AJAX controller's terminal wp_send_json().
		$hook = 'wp_ajax_nopriv_wordfence_ls_authenticate';
		remove_action( $hook, [ Controller_AJAX::shared(), '_ajax_handler' ] );
		add_action(
			$hook,
			static function () use ( $user_id ) {
				$username = 'wordfence-grant-user';
				$password = 'wordfence-test-password';
				do_action_ref_array( 'wp_authenticate', [ &$username, &$password ] );
				$result = Controller_WordfenceLS::shared()->authenticate_preflight( $username, $password );
				self::assertInstanceOf( WP_User::class, $result['user'] );
				self::assertSame( $user_id, $result['user']->ID );
			}
		);
		do_action( $hook );
		self::assertSame( 1, $calls );

		unset( $_POST['action'] );
		$this->mark_native_login_context();
		$_POST['log'] = 'different-user';
		self::assertNull( apply_filters( 'hcap_login_verified_response', null, $login ) );
		$_POST['log'] = 'wordfence-grant-user';
		$_POST['pwd'] = 'different-password';
		self::assertNull( apply_filters( 'hcap_login_verified_response', null, $login ) );
		$_POST['pwd'] = 'wordfence-test-password';

		// The live timing token is refreshed while the visitor enters a second factor.
		$_POST['hcap_fst_token'] = $this->create_timing_token();
		self::assertNull( apply_filters( 'hcap_login_verified_response', null, $login ) );
		$_POST['hcap_wordfence_fst_token'] = $preflight_fst;

		hcaptcha()->has_result = false;
		self::assertNull( $login->verify_login_challenge() );
		self::assertSame( 1, $calls );

		hcaptcha()->has_result = false;
		self::assertNotNull( $login->verify_login_challenge() );
		self::assertSame( 2, $calls );
	}

	/**
	 * A Wordfence password check without the signed widget of a protected login is rejected.
	 *
	 * @param array  $fields   Credential fields.
	 * @param string $expected Expected error message.
	 *
	 * @dataProvider dp_test_wordfence_preflight_rejects_unsigned_protected_login
	 */
	public function test_wordfence_preflight_rejects_unsigned_protected_login( array $fields, string $expected ): void {
		$this->enable_wordfence_integration( [ 'login' ] );
		hcaptcha()->settings()->set( 'login_limit', 0 );

		$_POST = array_merge( [ 'action' => 'wordfence_ls_authenticate' ], $fields );

		self::assertSame( [ 'error' => $expected ], $this->run_wordfence_preflight() );
	}

	/**
	 * Data provider for test_wordfence_preflight_rejects_unsigned_protected_login().
	 *
	 * @return array
	 */
	public function dp_test_wordfence_preflight_rejects_unsigned_protected_login(): array {
		return [
			'no widget'               => [
				[
					'log' => 'admin',
					'pwd' => 'guess',
				],
				'Please complete the hCaptcha.',
			],
			'alt pair without widget' => [
				[
					'username' => 'admin',
					'password' => 'guess',
				],
				'Please complete the hCaptcha.',
			],
			'foreign widget'          => [
				[
					'log'                        => 'admin',
					'pwd'                        => 'guess',
					'h-captcha-response'         => 'token',
					HCaptcha::HCAPTCHA_WIDGET_ID => HCaptcha::widget_id_value(
						[
							'source'  => [ 'other-plugin/other-plugin.php' ],
							'form_id' => 'login',
						]
					),
				],
				'The hCaptcha is invalid.',
			],
		];
	}

	/** Third-party login protection must also cover unsigned credential checks. */
	public function test_unsigned_avada_preflight(): void {
		$this->enable_wordfence_integration();
		hcaptcha()->settings()->set( 'avada_status', [ 'login' ] );
		hcaptcha()->settings()->set( 'login_limit', 0 );
		$this->load_login_class( AvadaLogin::class );

		$_POST = [
			'action' => 'wordfence_ls_authenticate',
			'log'    => 'visitor',
			'pwd'    => 'test',
		];
		self::assertSame( [ 'error' => 'Please complete the hCaptcha.' ], $this->run_wordfence_preflight() );
	}

	/**
	 * A class loaded for its plugin does not protect any form while its login setting is off.
	 *
	 * @param string $class_name Login class, which is loaded regardless of its setting.
	 * @param string $setting    Setting name.
	 *
	 * @dataProvider dp_test_wordfence_preflight_with_disabled_login_class
	 */
	public function test_wordfence_preflight_with_disabled_login_class( string $class_name, string $setting ): void {
		$this->enable_wordfence_integration();
		hcaptcha()->settings()->set( 'login_limit', 0 );
		$this->load_login_class( $class_name );

		$_POST = [
			'action' => 'wordfence_ls_authenticate',
			'log'    => 'visitor',
			'pwd'    => 'test',
		];

		self::assertNull( $this->run_wordfence_preflight() );

		hcaptcha()->settings()->set( $setting, [ 'login' ] );

		self::assertSame( [ 'error' => 'Please complete the hCaptcha.' ], $this->run_wordfence_preflight() );
	}

	/**
	 * Data provider for test_wordfence_preflight_with_disabled_login_class().
	 *
	 * @return array
	 */
	public function dp_test_wordfence_preflight_with_disabled_login_class(): array {
		return [
			'bbPress'       => [ BBPressLogin::class, 'bbp_status' ],
			'Elementor Pro' => [ ElementorProLogin::class, 'elementor_pro_status' ],
		];
	}

	/**
	 * Protection of another login form does not block wp-login.php, which shows no hCaptcha.
	 */
	public function test_wordfence_preflight_on_unprotected_wp_login_page(): void {
		$this->enable_wordfence_integration();
		hcaptcha()->settings()->set( 'avada_status', [ 'login' ] );
		hcaptcha()->settings()->set( 'login_limit', 0 );
		$this->load_login_class( AvadaLogin::class );
		$this->mark_native_login_context();

		ob_start();
		do_action( 'login_form' );
		$form = (string) ob_get_clean();

		self::assertStringNotContainsString( '<h-captcha', $form );
		self::assertSame( 1, preg_match( '/name="(hcaptcha-signature-[^"]+)"\s+value="([^"]+)"/', $form, $matches ) );

		$_POST = [
			'action'    => 'wordfence_ls_authenticate',
			'log'       => 'visitor',
			'pwd'       => 'test',
			$matches[1] => html_entity_decode( $matches[2] ),
		];

		self::assertNull( $this->run_wordfence_preflight() );

		// The final login accepts the same signature.
		$user = new WP_User( 1 );

		self::assertSame( $user, hcaptcha()->get( AvadaLogin::class )->check_signature( $user, 'test' ) );

		// The signature gives nothing on a protected page.
		hcaptcha()->settings()->set( 'wp_status', [ 'login' ] );

		self::assertSame( [ 'error' => 'Please complete the hCaptcha.' ], $this->run_wordfence_preflight() );
	}

	/**
	 * Protection of another login form does not block the WooCommerce form, which shows no hCaptcha.
	 */
	public function test_wordfence_preflight_on_unprotected_woocommerce_form(): void {
		$this->enable_wordfence_integration();
		hcaptcha()->settings()->set( 'avada_status', [ 'login' ] );
		hcaptcha()->settings()->set( 'login_limit', 0 );
		$this->load_login_class( AvadaLogin::class );

		$_POST = [
			'action'                  => 'wordfence_ls_authenticate',
			'username'                => 'visitor',
			'password'                => 'test',
			'woocommerce-login-nonce' => wp_create_nonce( 'woocommerce-login' ),
		];

		self::assertNull( $this->run_wordfence_preflight() );

		$_POST['woocommerce-login-nonce'] = 'some nonce';

		self::assertSame( [ 'error' => 'Please complete the hCaptcha.' ], $this->run_wordfence_preflight() );
	}

	/**
	 * The password check is rejected when admin-ajax takes the action from the query string.
	 */
	public function test_wordfence_preflight_rejects_query_string_action(): void {
		$this->enable_wordfence_integration( [ 'login' ] );
		hcaptcha()->settings()->set( 'login_limit', 0 );

		$_GET['action'] = 'wordfence_ls_authenticate';
		$_POST          = [
			'log' => 'admin',
			'pwd' => 'guess',
		];

		self::assertSame( [ 'error' => 'Please complete the hCaptcha.' ], $this->run_wordfence_preflight() );
	}

	/**
	 * A null password, which wp_signon() passes on when a caller omits it, still needs hCaptcha.
	 */
	public function test_wordfence_preflight_accepts_missing_password(): void {
		$this->enable_wordfence_integration( [ 'login' ] );
		hcaptcha()->settings()->set( 'login_limit', 0 );

		$_POST = [
			'action' => 'wordfence_ls_authenticate',
			'log'    => 'admin',
			'pwd'    => 'guess',
		];

		self::assertSame( [ 'error' => 'Please complete the hCaptcha.' ], $this->run_wordfence_preflight( 'admin', null ) );
	}

	/**
	 * A CAPTCHA flag or proof returned as a loose value by another filter passes through.
	 */
	public function test_wordfence_preflight_filters_accept_loose_values(): void {
		$subject = new LoginPreflight();

		self::assertFalse( $subject->require_captcha( null ) );
		self::assertTrue( $subject->require_captcha( 1 ) );
		self::assertNull( $subject->redeem( false, new Login() ) );
	}

	/**
	 * Another login form must solve its signed challenge before Wordfence checks the password.
	 */
	public function test_wordfence_preflight_keeps_other_signed_login_form(): void {
		$this->enable_wordfence_integration( [ 'login' ] );
		hcaptcha()->settings()->set( 'login_limit', 0 );
		$this->prepare_verify_post( 'hcaptcha_login_nonce', 'hcaptcha_login' );

		$loaded_classes                    = $this->get_protected_property( hcaptcha(), 'loaded_classes' );
		$loaded_classes[ LoginOut::class ] = new LoginOut();

		$this->set_protected_property( hcaptcha(), 'loaded_classes', $loaded_classes );

		ob_start();
		HCaptcha::display_signature( LoginOut::class, 'login', true );
		$signature = (string) ob_get_clean();

		self::assertSame( 1, preg_match( '/name="([^"]+)"\s+value="([^"]+)"/', $signature, $matches ) );

		$_POST['action']                       = 'wordfence_ls_authenticate';
		$_POST['log']                          = 'admin';
		$_POST['pwd']                          = 'guess';
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => HCaptcha::get_class_source( LoginOut::class ),
				'form_id' => 'login',
			]
		);
		$_POST[ $matches[1] ]                  = html_entity_decode( $matches[2] );

		unset( $_POST['h-captcha-response'] );
		self::assertSame( [ 'error' => 'Please complete the hCaptcha.' ], $this->run_wordfence_preflight() );
		hcaptcha()->has_result       = false;
		$_POST['h-captcha-response'] = 'some response';
		self::assertNull( $this->run_wordfence_preflight() );

		// Without the other form's signature, the copied core identity is still rejected.
		unset( $_POST[ $matches[1] ] );
		hcaptcha()->has_result = false;

		self::assertSame( [ 'error' => 'The hCaptcha is invalid.' ], $this->run_wordfence_preflight() );
	}

	/**
	 * Below the login threshold, Wordfence checks the password without hCaptcha.
	 */
	public function test_wordfence_preflight_allows_unsigned_login_below_threshold(): void {
		$this->enable_wordfence_integration( [ 'login' ] );
		hcaptcha()->settings()->set( 'login_limit', 5 );

		$_POST = [
			'action' => 'wordfence_ls_authenticate',
			'log'    => 'admin',
			'pwd'    => 'guess',
		];

		self::assertNull( $this->run_wordfence_preflight() );
	}

	/**
	 * Run the hCaptcha preflight inside Wordfence's password endpoint.
	 *
	 * @param mixed $username Login passed by wp_authenticate.
	 * @param mixed $password Password passed by wp_authenticate.
	 *
	 * @return array|null JSON response, or null when the endpoint continues to Wordfence.
	 */
	private function run_wordfence_preflight( $username = 'admin', $password = 'guess' ): ?array {
		$hook    = 'wp_ajax_nopriv_wordfence_ls_authenticate';
		$subject = new LoginPreflight();

		remove_all_actions( $hook );
		add_action(
			$hook,
			static function () use ( $subject, $username, $password ) {
				$subject->verify( $username, $password );
			}
		);
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function () {
					throw new RuntimeException( 'wp_die' );
				};
			}
		);

		ob_start();

		try {
			do_action( $hook );
		} catch ( RuntimeException $e ) {
			self::assertSame( 'wp_die', $e->getMessage() );
		} finally {
			$output = (string) ob_get_clean();
		}

		return '' === $output ? null : json_decode( $output, true );
	}

	/**
	 * Load a login class as Main::load_modules() does.
	 *
	 * @param string $class_name Class name.
	 */
	private function load_login_class( string $class_name ): void {
		$classes                = $this->get_protected_property( hcaptcha(), 'loaded_classes' );
		$classes[ $class_name ] = new $class_name();

		$this->set_protected_property( hcaptcha(), 'loaded_classes', $classes );
	}

	/** Create a timing token old enough to pass the real minimum-time check. */
	private function create_timing_token(): string {
		$fst = hcaptcha()->get( FormSubmitTime::class );

		return $this->set_method_accessibility( $fst, 'allocate_token' )->invoke(
			$fst,
			[
				'post_id'   => 0,
				'issued_at' => time() - 10,
				'ttl'       => FormSubmitTime::DEFAULT_TOKEN_TTL,
				'token_id'  => wp_generate_password( 32, false ),
			],
			hash_hmac( 'sha256', hcap_get_user_ip( false ), wp_salt( 'nonce' ) )
		);
	}

	/**
	 * Wordfence must still verify registration when its hCaptcha replacement is disabled.
	 *
	 * @param string[] $wp_status       Enabled native hCaptcha forms.
	 * @param bool     $native_context Whether this is the native WP registration action.
	 * @param bool     $expected       Whether Wordfence should require its own token.
	 * @dataProvider dp_test_native_wordfence_registration
	 */
	public function test_native_wordfence_registration( array $wp_status, bool $native_context, bool $expected ): void {
		$this->configure_wordfence_captcha( 'recaptcha' );
		$this->enable_wordfence_integration( $wp_status );

		if ( $native_context ) {
			$this->mark_native_registration_context();
		} else {
			$_GET['action'] = 'register';
		}

		$errors = new WP_Error();

		do_action( 'register_post', 'wordfence-user', 'wordfence@example.test', $errors );

		self::assertSame( $expected, $errors->has_errors() );
		self::assertSame( $expected ? 'wfls_captcha_required' : '', $errors->get_error_code() );
	}

	/**
	 * Data provider for Wordfence registration coverage.
	 *
	 * @return array
	 */
	public function dp_test_native_wordfence_registration(): array {
		return [
			'no replacement'       => [ [], true, true ],
			'login only'           => [ [ 'login' ], true, true ],
			'registration enabled' => [ [ 'register' ], true, false ],
			'alternate route'      => [ [ 'register' ], false, true ],
		];
	}

	/**
	 * An earlier registration error callback cannot skip the active hCaptcha verifier.
	 */
	public function test_registration_error_filter_keeps_hcaptcha_verifier(): void {
		$this->enable_wordfence_integration( [ 'register' ] );
		$this->mark_native_registration_context();

		add_filter(
			'registration_errors',
			static function () {
				return new WP_Error( 'earlier', 'Earlier registration error.' );
			},
			1
		);

		$errors = apply_filters( 'registration_errors', new WP_Error(), 'wordfence-user', 'wordfence@example.test' );

		self::assertContains( 'earlier', $errors->get_error_codes() );
		self::assertContains( 'bad-signature', $errors->get_error_codes() );
	}

	/**
	 * Removing the replacement verifier restores the native Wordfence requirement.
	 */
	public function test_native_registration_without_active_hcaptcha_callback(): void {
		$this->configure_wordfence_captcha( 'recaptcha' );
		$this->enable_wordfence_integration( [ 'register' ] );
		$this->mark_native_registration_context();

		$register = hcaptcha()->get( Register::class );
		remove_filter( 'registration_errors', [ $register, 'verify' ] );

		$errors = new WP_Error();
		do_action( 'register_post', 'wordfence-user', 'wordfence@example.test', $errors );

		self::assertSame( 'wfls_captcha_required', $errors->get_error_code() );
	}

	/**
	 * Keep Wordfence when another hCaptcha registration verifier owns the request.
	 */
	public function test_native_registration_with_foreign_hcaptcha_owner(): void {
		$this->configure_wordfence_captcha( 'recaptcha' );
		$this->enable_wordfence_integration( [ 'register' ] );
		$this->mark_native_registration_context();

		FunctionMocker::replace(
			'\\HCaptcha\\Helpers\\HCaptcha::decode_id_info',
			[
				'valid' => true,
				'id'    => [
					'source'  => [ 'ForeignRegistration' ],
					'form_id' => 'register',
				],
			]
		);
		add_filter(
			'hcap_registration_request_owner',
			static function () {
				return 'ForeignRegistration';
			},
			1
		);

		$errors = new WP_Error();
		do_action( 'register_post', 'wordfence-user', 'wordfence@example.test', $errors );

		self::assertSame( 'wfls_captcha_required', $errors->get_error_code() );

		do_action( 'login_enqueue_scripts' );

		self::assertTrue( wp_script_is( 'wordfence-ls-recaptcha' ) );
		self::assertTrue( wp_script_is( 'wordfence-ls-login' ) );
	}

	/**
	 * The native registration verifier owns its signed widget request.
	 */
	public function test_native_registration_with_own_hcaptcha_widget(): void {
		$this->configure_wordfence_captcha( 'recaptcha' );
		$this->enable_wordfence_integration( [ 'register' ] );
		$this->mark_native_registration_context();

		FunctionMocker::replace(
			'\\HCaptcha\\Helpers\\HCaptcha::decode_id_info',
			[
				'valid' => true,
				'id'    => [
					'source'  => HCaptcha::get_class_source( Register::class ),
					'form_id' => 'register',
				],
			]
		);

		$errors = new WP_Error();
		do_action( 'register_post', 'wordfence-user', 'wordfence@example.test', $errors );

		self::assertFalse( $errors->has_errors() );

		$errors = apply_filters( 'registration_errors', $errors, 'wordfence-user', 'wordfence@example.test' );

		self::assertTrue( $errors->has_errors() );
		self::assertNotContains( 'wfls_captcha_required', $errors->get_error_codes() );
	}

	/**
	 * Test that the admin selectors target the live Wordfence hCaptcha UI.
	 *
	 * @return void
	 * @throws ViewNotFoundException ViewNotFoundException.
	 */
	public function test_live_wordfence_hcaptcha_admin_ui(): void {
		$this->skip_unsupported_hcaptcha_provider( 'hcaptcha' );

		$html = WordfenceView::create( 'settings/hcaptcha-ui' )->render();

		self::assertStringContainsString( 'id="wfls-hcaptcha-settings"', $html );
		self::assertStringContainsString( 'id="wfls-enable-hcaptcha"', $html );
		self::assertStringContainsString( 'id="input-hcaptchaSiteKey"', $html );
		self::assertStringContainsString( 'id="input-hcaptchaSecret"', $html );
	}

	/**
	 * Test admin_enqueue_scripts().
	 *
	 * @param string $hook_suffix Wordfence admin page hook suffix.
	 *
	 * @return void
	 * @dataProvider dp_test_admin_enqueue_scripts
	 * @noinspection JsonEncodingApiUsageInspection
	 */
	public function test_admin_enqueue_scripts( string $hook_suffix ): void {
		$subject = $this->enable_wordfence_integration();

		$subject->admin_enqueue_scripts( 'some_page' );

		self::assertFalse( wp_script_is( 'admin-wordfence' ) );

		$subject->admin_enqueue_scripts( $hook_suffix );

		if ( ! self::has_native_hcaptcha_support() ) {
			self::assertFalse( wp_script_is( 'admin-wordfence' ) );

			return;
		}

		self::assertTrue( wp_script_is( 'admin-wordfence' ) );

		$script = wp_scripts()->registered['admin-wordfence'];
		$data   = wp_scripts()->get_data( 'admin-wordfence', 'data' );
		$prefix = 'var HCaptchaWordfenceObject = ';
		$json   = substr( $data, strlen( $prefix ), -1 );

		self::assertSame( [ 'jquery' ], $script->deps );
		self::assertStringEndsWith( '/assets/js/admin-wordfence.min.js', $script->src );
		self::assertStringStartsWith( $prefix, $data );
		self::assertSame(
			[
				'noticeLabel'       => 'hCaptcha integration is active',
				'noticeDescription' => 'Wordfence CAPTCHA settings still apply to forms without hCaptcha protection.',
			],
			json_decode( $json, true )
		);
	}

	/**
	 * Data provider for test_admin_enqueue_scripts().
	 *
	 * @return array
	 */
	public function dp_test_admin_enqueue_scripts(): array {
		return [
			'standalone plugin' => [ 'toplevel_page_WFLS' ],
			'Wordfence plugin'  => [ 'wordfence_page_WFLS' ],
		];
	}

	/**
	 * Test that Wordfence verifies a native login when hCaptcha login is enabled.
	 *
	 * @return void
	 */
	public function test_live_wordfence_authentication(): void {
		$this->configure_wordfence_captcha( 'recaptcha' );
		$this->enable_wordfence_integration( [ 'login' ] );
		$this->mark_native_login_context();
		$_POST['wfls-captcha-token'] = 'wordfence-test-token';

		$user_id  = $this->factory()->user->create(
			[
				'user_login' => 'wordfence-user',
				'user_pass'  => 'wordfence-password',
			]
		);
		$user     = get_user_by( 'id', $user_id );
		$requests = 0;

		add_filter(
			'pre_http_request',
			static function () use ( &$requests ) {
				++$requests;

				return [
					'headers'  => [],
					'body'     => '{"success":true,"score":0.9,"action":"login"}',
					'response' => [
						'code'    => 200,
						'message' => 'OK',
					],
				];
			}
		);

		$result = apply_filters(
			'authenticate',
			$user,
			'wordfence-user',
			'wordfence-password'
		);

		self::assertSame( $user, $result );
		self::assertSame( 1, $requests );
	}

	/**
	 * A login attempt without Wordfence token must not proceed to authentication.
	 */
	public function test_live_wordfence_authentication_without_token(): void {
		$this->configure_wordfence_captcha( 'recaptcha' );
		$this->enable_wordfence_integration( [ 'login' ] );
		$this->mark_native_login_context();

		$result = apply_filters( 'authenticate', null, 'nonexistent-wordfence-user', 'invalid-password' );

		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 'wfls_captcha_verify', $result->get_error_code() );
	}

	/**
	 * Data provider for live Wordfence CAPTCHA tests.
	 *
	 * @return array
	 */
	public function dp_test_captcha_provider(): array {
		return [
			'reCAPTCHA' => [ 'recaptcha' ],
			'hCaptcha'  => [ 'hcaptcha' ],
		];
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
	#loginform[style="position: relative;"] > .h-captcha {
	    visibility: hidden !important;
	}
CSS;
		$expected = "<style>\n$expected\n</style>\n";

		$subject = new General();

		ob_start();

		$subject->print_inline_styles();

		self::assertSame( $expected, ob_get_clean() );
	}

	/**
	 * Configure the live Wordfence CAPTCHA provider.
	 *
	 * @param string $provider CAPTCHA provider.
	 *
	 * @return void
	 */
	private function configure_wordfence_captcha( string $provider ): void {
		$is_hcaptcha = 'hcaptcha' === $provider;
		$settings    = WordfenceSettings::shared();
		$values      = [
			WordfenceSettings::OPTION_ENABLE_AUTH_CAPTCHA => ! $is_hcaptcha,
			WordfenceSettings::OPTION_RECAPTCHA_SITE_KEY  => 'wordfence-recaptcha-site-key',
			WordfenceSettings::OPTION_RECAPTCHA_SECRET    => 'wordfence-recaptcha-secret',
		];

		if ( $is_hcaptcha ) {
			$values[ WordfenceSettings::OPTION_ENABLE_HCAPTCHA ]   = true;
			$values[ WordfenceSettings::OPTION_HCAPTCHA_SITE_KEY ] = 'wordfence-hcaptcha-site-key';
			$values[ WordfenceSettings::OPTION_HCAPTCHA_SECRET ]   = 'wordfence-hcaptcha-secret';
		}

		if ( defined( WordfenceSettings::class . '::VALIDATION_SKIP_RECAPTCHA' ) ) {
			$settings->set_multiple( $values, true, [ WordfenceSettings::VALIDATION_SKIP_RECAPTCHA => true ] );
		} else {
			$settings->set_multiple( $values, true );
		}
	}

	/**
	 * Enable the hCaptcha integration for Wordfence.
	 *
	 * @param string[] $wp_status Enabled native hCaptcha forms.
	 *
	 * @return General
	 */
	private function enable_wordfence_integration( array $wp_status = [] ): General {
		update_option(
			'hcaptcha_settings',
			[
				'wordfence_status' => [ 'login' ],
				'wp_status'        => $wp_status,
			]
		);

		hcaptcha()->init_hooks();
		$loaded_classes = $this->get_protected_property( hcaptcha(), 'loaded_classes' );

		foreach (
			[
				'login'    => Login::class,
				'register' => Register::class,
			] as $setting => $class_name
		) {
			if ( in_array( $setting, $wp_status, true ) ) {
				$loaded_classes[ $class_name ] = new $class_name();
			} else {
				unset( $loaded_classes[ $class_name ] );
			}
		}

		$this->set_protected_property( hcaptcha(), 'loaded_classes', $loaded_classes );

		return new General();
	}

	/**
	 * Mark the native WordPress login action as dispatched by wp-login.php.
	 *
	 * @param string $action Action that shows the native login form.
	 */
	private function mark_native_login_context( string $action = 'login' ): void {
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp_actions']['login_init']              = 1;
		$GLOBALS['wp_actions'][ 'login_form_' . $action ] = 1;
		$GLOBALS['wp_filters']['login_link_separator']    = 1;
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Mark the native WordPress registration action as dispatched by wp-login.php.
	 */
	private function mark_native_registration_context(): void {
		$_SERVER['REQUEST_URI'] = '/wp-login.php?action=register';
		$_GET['action']         = 'register';

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp_actions']['login_init']           = 1;
		$GLOBALS['wp_actions']['login_form_register']  = 1;
		$GLOBALS['wp_filters']['login_link_separator'] = 1;
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Read the actual Wordfence requirement from its authentication filter chain.
	 *
	 * @return bool
	 */
	private function wordfence_captcha_required_during_authentication(): bool {
		$required = false;
		$check    = static function ( $user ) use ( &$required ) {
			$required = WordfenceCaptcha::shared()->is_captcha_required();

			return $user;
		};

		add_filter( 'authenticate', $check, 0 );
		apply_filters( 'authenticate', null, '', '' );
		remove_filter( 'authenticate', $check, 0 );

		return $required;
	}

	/**
	 * Get Wordfence CAPTCHA setting keys used by the tests.
	 *
	 * @return string[]
	 */
	private function get_wordfence_captcha_setting_keys(): array {
		$setting_keys = [
			WordfenceSettings::OPTION_ENABLE_AUTH_CAPTCHA,
			WordfenceSettings::OPTION_RECAPTCHA_SITE_KEY,
			WordfenceSettings::OPTION_RECAPTCHA_SECRET,
		];

		if ( self::has_native_hcaptcha_support() ) {
			$setting_keys[] = WordfenceSettings::OPTION_ENABLE_HCAPTCHA;
			$setting_keys[] = WordfenceSettings::OPTION_HCAPTCHA_SITE_KEY;
			$setting_keys[] = WordfenceSettings::OPTION_HCAPTCHA_SECRET;
		}

		return $setting_keys;
	}

	/**
	 * Skip a native hCaptcha test when Wordfence does not support the provider.
	 *
	 * @param string $provider CAPTCHA provider.
	 *
	 * @return void
	 */
	private function skip_unsupported_hcaptcha_provider( string $provider ): void {
		if ( 'hcaptcha' === $provider && ! self::has_native_hcaptcha_support() ) {
			self::markTestSkipped( 'Wordfence does not have native hCaptcha support.' );
		}
	}

	/**
	 * Determine whether Wordfence has native hCaptcha support.
	 *
	 * @return bool
	 */
	private static function has_native_hcaptcha_support(): bool {
		return defined( 'WordfenceLS\\Controller_CAPTCHA::PROVIDER_HCAPTCHA' ) &&
			defined( 'WordfenceLS\\Controller_Settings::OPTION_ENABLE_HCAPTCHA' ) &&
			defined( 'WordfenceLS\\Controller_Settings::OPTION_HCAPTCHA_SITE_KEY' ) &&
			defined( 'WordfenceLS\\Controller_Settings::OPTION_HCAPTCHA_SECRET' );
	}
}
