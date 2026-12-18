<?php
/**
 * LoginTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\MemberPress;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\MemberPress\Login;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use WP_Error;
use WP_User;

/**
 * Test the MemberPress login integration.
 *
 * @group memberpress
 */
class LoginTest extends HCaptchaWPTestCase {

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		wp_set_current_user( 0 );
		unset( $_REQUEST['errors'] );
		hcaptcha()->settings()->set( 'honeypot', 'on' );
		hcaptcha()->settings()->set( 'set_min_submit_time', 'on' );
		hcaptcha()->settings()->set( 'memberpress_status', [ 'login', 'register' ] );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
	}

	/**
	 * Only a completed challenge may reach the password-dependent part of MemberPress login.
	 *
	 * @dataProvider dp_login_challenge
	 *
	 * @param bool $valid_password Whether the test account's password matches.
	 * @param bool $solved         Whether hCaptcha was solved.
	 */
	public function test_challenge_precedes_password_check( bool $valid_password, bool $solved ): void {
		$user = $this->factory()->user->create_and_get( [ 'user_pass' => 'test-password' ] );
		$this->prepare_login();
		$_POST['log'] = $user->user_login;
		$_POST['pwd'] = $valid_password ? 'test-password' : 'different-password';
		if ( ! $solved ) {
			unset( $_POST['h-captcha-response'] );
		}

		$attempts = 0;
		$result   = null;
		$init     = $GLOBALS['wp_filter']['init'];
		unset( $GLOBALS['wp_filter']['init'] );

		try {
			hcaptcha()->settings()->set( 'login_limit', 1 );
			$login = new Login();
			$login->login_failed( $user->user_login );
			self::assertTrue( $login->will_show_hcaptcha() );

			// Mirror MeprAppCtrl's init dispatch and MeprUser's password check before mepr-validate-login.
			add_action(
				'init',
				static function () use ( $user, &$attempts, &$result ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Missing
					if ( ! isset( $_POST['mepr_process_login_form'] ) ) {
						return;
					}

					++$attempts;
					// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
					$password = $_POST['pwd'];
					$errors   = self::validate_login( $user, $password );
					// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores
					$errors = apply_filters( 'mepr-validate-login', $errors );
					$result = $errors ?: wp_authenticate( $user->user_login, $password );
				},
				10
			);
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			do_action( 'init' );
		} finally {
			$GLOBALS['wp_filter']['init'] = $init; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		if ( ! $solved ) {
			self::assertSame( 0, $attempts );
			self::assertNull( $result );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput
			self::assertSame( [ '<strong>hCaptcha error:</strong> Please complete the hCaptcha.' ], $_REQUEST['errors'] ?? [] );
			return;
		}

		self::assertSame( 1, $attempts );
		if ( $valid_password ) {
			self::assertInstanceOf( WP_User::class, $result );
			self::assertSame( $user->ID, $result->ID );
		} else {
			self::assertIsArray( $result );
			self::assertNotEmpty( $result );
			self::assertStringNotContainsString( 'hCaptcha', $result[0] );
		}
	}

	/**
	 * Use the installed MemberPress validator, with the same core check on CI without the paid plugin.
	 *
	 * @param WP_User $user     Test account.
	 * @param string  $password Submitted password.
	 *
	 * @return array
	 * @noinspection PhpUndefinedClassInspection
	 */
	private static function validate_login( WP_User $user, string $password ): array {
		$app = WP_PLUGIN_DIR . '/memberpress/app';
		if ( ! is_readable( $app . '/models/MeprUser.php' ) ) {
			return wp_check_password( $password, $user->user_pass, $user->ID ) ? [] : [ 'Incorrect password' ];
		}

		require_once $app . '/lib/MeprBaseModel.php';
		require_once $app . '/lib/MeprUtils.php';
		require_once $app . '/models/MeprUser.php';

		return \MeprUser::validate_login(
			[
				'log' => $user->user_login,
				'pwd' => $password,
			],
			[]
		);
	}

	/**
	 * Password and challenge combinations.
	 *
	 * @return array
	 */
	public function dp_login_challenge(): array {
		return [
			'missing challenge, valid password'   => [ true, false ],
			'missing challenge, invalid password' => [ false, false ],
			'valid challenge, valid password'     => [ true, true ],
			'valid challenge, invalid password'   => [ false, true ],
		];
	}

	/**
	 * MemberPress posts to wp-login.php when it has no configured login page.
	 */
	public function test_failed_challenge_stops_native_login_fallback(): void {
		$_SERVER['REQUEST_URI'] = '/wp-login.php';
		$_POST                  = [
			'mepr_process_login_form' => 'true',
			'log'                     => 'member',
			'pwd'                     => 'test-password',
		];
		$_REQUEST               = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		( new Login() )->verify();

		// phpcs:disable WordPress.Security.NonceVerification
		self::assertArrayNotHasKey( 'pwd', $_POST );
		self::assertArrayNotHasKey( 'log', $_POST );
		self::assertArrayNotHasKey( 'pwd', $_REQUEST );
		self::assertArrayHasKey( 'mepr_process_login_form', $_REQUEST );
		// phpcs:enable WordPress.Security.NonceVerification
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$errors = apply_filters( 'wp_login_errors', new WP_Error(), '' );
		self::assertSame( '<strong>hCaptcha error:</strong> Bad hCaptcha signature!', $errors->get_error_message() );
	}

	/**
	 * Test that the rendered login form contains honeypot fields.
	 *
	 * @return void
	 */
	public function test_form_contains_honeypot(): void {
		ob_start();
		( new Login() )->add_captcha();
		$output = (string) ob_get_clean();

		self::assertStringContainsString( 'name="hcaptcha-widget-id"', $output );
		self::assertStringContainsString( 'name="hcap_hp_test"', $output );
		self::assertStringContainsString( 'name="hcap_hp_sig"', $output );
	}

	/**
	 * Prepare a signed MemberPress login and a successful siteverify response.
	 */
	private function prepare_login(): void {
		$_POST['mepr_process_login_form']    = 'true';
		$_REQUEST['mepr_process_login_form'] = 'true';
		$this->prepare_verify_post(
			'hcaptcha_memberpress_login_nonce',
			'hcaptcha_memberpress_login'
		);
		hcaptcha()->settings()->set( 'memberpress_status', [ 'login' ] );

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'memberpress/memberpress.php' ],
				'form_id' => 'login',
			]
		);
	}

	/**
	 * Test that a filled honeypot blocks login.
	 */
	public function test_filled_honeypot_is_rejected(): void {
		$this->prepare_login();
		$_POST['hcap_hp_test'] = 'bot';
		( new Login() )->verify();

		// phpcs:disable WordPress.Security.NonceVerification
		self::assertArrayNotHasKey( 'mepr_process_login_form', $_POST );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		self::assertSame( [ '<strong>hCaptcha error:</strong> Anti-spam check failed.' ], $_REQUEST['errors'] ?? [] );
		// phpcs:enable WordPress.Security.NonceVerification
	}

	/**
	 * Skip verification outside MemberPress and before the login limit.
	 */
	public function test_verify_skips_other_logins_and_unlimited_attempts(): void {
		$subject = new Login();
		$subject->verify();
		self::assertArrayNotHasKey( 'errors', $_REQUEST ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		hcaptcha()->settings()->set( 'login_limit', 1 );
		add_filter( 'hcap_login_limit_exceeded', '__return_false' );
		$_POST['mepr_process_login_form'] = 'true';

		try {
			$subject->verify();
			self::assertArrayHasKey( 'mepr_process_login_form', $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		} finally {
			remove_filter( 'hcap_login_limit_exceeded', '__return_false' );
		}
	}
}
