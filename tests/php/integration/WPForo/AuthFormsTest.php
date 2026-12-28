<?php
/**
 * AuthFormsTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpLanguageLevelInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\WPForo;

use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use HCaptcha\WPForo\Login;
use HCaptcha\WPForo\LostPassword;
use HCaptcha\WPForo\Register;
use Mockery;
use tad\FunctionMocker\FunctionMocker;
use WP_Error;
use WP_User;

/**
 * Test the wpForo login, registration, and lost password boundaries.
 *
 * WpForo dispatches wpfaction from POST and GET, so these tests drive the
 * same wpforo_action_* hooks that wpForo fires.
 *
 * @group wpforo
 */
class AuthFormsTest extends HCaptchaWPTestCase {

	/**
	 * Number of hCaptcha checks.
	 *
	 * @var int
	 */
	private $verifications = 0;

	/** Standard WordPress hooks must not add another widget on a forum page. */
	public function test_auth_form_widget_placement(): void {
		new \HCaptcha\WP\Login();
		new \HCaptcha\WP\Register();
		new \HCaptcha\WP\LostPassword();
		new Login();
		new Register();
		new LostPassword();

		foreach ( [
			'login'        => 'login',
			'register'     => 'register',
			'lostpassword' => 'lostpass',
		] as $wp => $forum ) {
			ob_start();
			do_action( $wp . '_form' );
			do_action( 'wpforo_' . $forum . '_form_end' );
			$html = ob_get_clean();

			self::assertSame( 1, substr_count( $html, '<h-captcha' ) );
			self::assertStringContainsString( 'class="hcaptcha-wpforo-auth"', $html );
			self::assertTrue( wp_script_is( 'hcaptcha-wpforo-auth' ) );
		}
	}

	/**
	 * Set up test.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->verifications = 0;

		FunctionMocker::replace(
			'\HCaptcha\Helpers\API::verify_post',
			function () {
				++$this->verifications;

				return 'The hCaptcha is invalid.';
			}
		);
	}

	/**
	 * Tear down test.
	 */
	public function tearDown(): void {
		remove_all_actions( 'wpforo_action_registration' );
		remove_all_actions( 'wpforo_action_lostpassword' );
		remove_all_actions( 'wpforo_action_login' );
		remove_all_actions( 'wpforo_action_profile_update' );

		parent::tearDown();
	}

	/** Block file preparation before the registration callback. */
	public function test_register_filters_unverified_files(): void {
		new Register();
		$_POST['wpfreg'] = [ 'user_login' => 'visitor' ];
		$_FILES['data']  = [ 'name' => [ 'avatar' => 'visitor.jpg' ] ];

		add_action(
			'wpforo_action_registration',
			static function () {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Inspect the test fixture after the guard.
				self::assertArrayNotHasKey( 'data', $_FILES );
			}
		);
		do_action( 'wpforo_action_registration' );
		self::assertSame( 1, $this->verifications );
	}

	/**
	 * Registration dispatched by wpForo is verified whatever the request carried.
	 *
	 * @return void
	 */
	public function test_register_verifies_dispatched_registration(): void {
		$subject = new Register();
		$errors  = null;

		add_action(
			'wpforo_action_registration',
			static function () use ( &$errors, $subject ) {
				$errors = $subject->verify( new WP_Error(), 'bot1', 'bot1@example.com' );
			}
		);

		do_action( 'wpforo_action_registration' );

		self::assertSame( 1, $this->verifications );
		self::assertInstanceOf( WP_Error::class, $errors );
		self::assertSame( [ 'The hCaptcha is invalid.' ], $errors->get_error_messages() );
	}

	/**
	 * Registration outside wpForo's registration action is left to other verifiers.
	 *
	 * @return void
	 */
	public function test_register_ignores_other_requests(): void {
		$_POST['wpfaction'] = 'registration';

		$subject = new Register();
		$errors  = new WP_Error();

		self::assertSame( $errors, $subject->verify( $errors, 'bot1', 'bot1@example.com' ) );
		self::assertSame( 0, $this->verifications );
	}

	/**
	 * Password recovery dispatched by wpForo is verified.
	 *
	 * @return void
	 */
	public function test_lost_password_verifies_dispatched_recovery(): void {
		$subject = new LostPassword();
		$errors  = new WP_Error();

		add_action(
			'wpforo_action_lostpassword',
			static function () use ( $errors, $subject ) {
				$subject->verify( $errors );
			}
		);

		do_action( 'wpforo_action_lostpassword' );

		self::assertSame( 1, $this->verifications );
		self::assertSame( [ 'The hCaptcha is invalid.' ], $errors->get_error_messages() );
	}

	/**
	 * Password recovery outside wpForo's recovery action is left to other verifiers.
	 *
	 * @return void
	 */
	public function test_lost_password_ignores_other_requests(): void {
		$_POST['wpfaction'] = 'lostpassword';

		$subject = new LostPassword();
		$errors  = new WP_Error();

		$subject->verify( $errors );

		self::assertSame( 0, $this->verifications );
		self::assertFalse( $errors->has_errors() );
	}

	/**
	 * Login dispatched by wpForo is verified.
	 *
	 * @return void
	 */
	public function test_login_verifies_dispatched_login(): void {
		$user    = new WP_User( 1 );
		$error   = new WP_Error( 'fail', 'The hCaptcha is invalid.' );
		$subject = Mockery::mock( Login::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'login_base_verify' )->once()->with( $user, 'pass' )->andReturn( $error );
		$result = null;

		add_action(
			'wpforo_action_login',
			static function () use ( &$result, $subject, $user ) {
				$result = $subject->verify( $user, 'pass' );
			}
		);

		do_action( 'wpforo_action_login' );

		self::assertSame( $error, $result );
	}

	/**
	 * Login outside wpForo's login action is left to other verifiers.
	 *
	 * @return void
	 */
	public function test_login_ignores_other_requests(): void {
		$_POST['wpfaction'] = 'login';

		$user    = new WP_User( 1 );
		$subject = Mockery::mock( Login::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldNotReceive( 'login_base_verify' );
		$result = null;

		add_action(
			'wpforo_action_profile_update',
			static function () use ( &$result, $subject, $user ) {
				$result = $subject->verify( $user, 'pass' );
			}
		);

		do_action( 'wpforo_action_profile_update' );

		self::assertSame( $user, $result );
	}
}
