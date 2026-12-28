<?php
/**
 * LostPasswordTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\LearnDash;

use HCaptcha\AutoVerify\AutoVerify;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\LearnDash\LostPassword;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;

/**
 * Test LostPassword class.
 *
 * @group learn-dash
 * @group learn-dash-lost-password
 */
class LostPasswordTest extends HCaptchaWPTestCase {

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		hcaptcha()->settings()->set( 'honeypot', 'on' );
		hcaptcha()->settings()->set( 'set_min_submit_time', 'on' );
		hcaptcha()->settings()->set( 'learn_dash_status', 'lost_pass' );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
	}

	/**
	 * Test hCaptcha output contains honeypot fields.
	 *
	 * @return void
	 */
	public function test_add_captcha(): void {
		// The page address in the referer field must stay as WordPress escaped it.
		$_SERVER['REQUEST_URI'] = '/reset-password/$1/';

		$nonce   = 'learndash-reset-password-form-nonce';
		$submit  = "<input\n\ttype=\"submit\" value=\"Reset\">";
		$subject = new LostPassword();
		$output  = $subject->add_captcha(
			'<form>' . wp_nonce_field( $nonce, $nonce, true, false ) . $submit . '</form>',
			'ld_reset_password',
			[],
			[]
		);
		$id      = [
			'source'  => [ 'sfwd-lms/sfwd_lms.php' ],
			'form_id' => 'lost_password',
		];

		self::assertSame( 1, substr_count( $output, '<h-captcha' ) );
		self::assertGreaterThan( strpos( $output, '<h-captcha' ), strpos( $output, $submit ) );
		self::assertStringContainsString( HCaptcha::widget_id_value( $id ), $output );
		self::assertStringContainsString( 'name="hcap_hp_test"', $output );
		self::assertStringContainsString( 'name="hcap_hp_sig"', $output );
		self::assertSame( 2, substr_count( $output, wp_referer_field( false ) ) );
	}

	/**
	 * After a password change, the shortcode prints the WordPress login form. It must not claim wp-login.php.
	 *
	 * @param string $form Form printed by the shortcode instead of the email request.
	 *
	 * @dataProvider dp_test_add_captcha_ignores_other_forms
	 */
	public function test_add_captcha_ignores_other_forms( string $form ): void {
		( new AutoVerify() )->init();

		$_SERVER['REQUEST_URI'] = '/reset-password/?password_reset=true';

		self::assertSame( $form, ( new LostPassword() )->add_captcha( $form, 'ld_reset_password', [], [] ) );

		foreach ( [ '/wp-login.php', '/reset-password' ] as $path ) {
			self::assertFalse( get_option( 'hcaptcha_auto_verify_form_' . hash( 'sha256', $path ) ) );
		}
	}

	/**
	 * Data provider for test_add_captcha_ignores_other_forms().
	 *
	 * @return array
	 */
	public function dp_test_add_captcha_ignores_other_forms(): array {
		return [
			'login'        => [
				'<form name="loginform" action="http://test.test/wp-login.php" method="post">' .
				'<input type="text" name="log"><input type="password" name="pwd">' .
				'<input type="submit" name="wp-submit" value="Log In"></form>',
			],
			'new password' => [
				'<form action="" method="POST"><input type="password" name="reset_password">' .
				'<input type="hidden" name="learndash-reset-password-form-post-nonce" value="nonce">' .
				'<input type="submit" value="Reset Password"></form>',
			],
		];
	}

	/**
	 * Leave other shortcodes unchanged.
	 */
	public function test_add_captcha_ignores_other_shortcodes(): void {
		$output = '<form><input type="submit"></form>';

		self::assertSame( $output, ( new LostPassword() )->add_captcha( $output, 'other', [], [] ) );
	}

	/** Enforce the recovery identity independently of the AutoVerify registration cache. */
	public function test_verify_recovery(): void {
		$subject = new LostPassword();
		$nonce   = 'learndash-reset-password-form-nonce';
		$errors  = [];
		self::assertSame( 0, has_action( 'init', [ $subject, 'verify_recovery' ] ) );
		add_filter(
			'wp_die_handler',
			static function () use ( &$errors ) {
				return static function ( $message ) use ( &$errors ) {
					$errors[] = $message;
				};
			}
		);

		$_POST['user_login'] = 'reader';
		$subject->verify_recovery();
		self::assertSame( [], $errors );

		// LearnDash sends the email whenever it reads this field as empty.
		foreach ( [ null, '0', "\xff" ] as $index => $reset_password ) {
			$_POST['reset_password'] = $reset_password;
			$_POST[ $nonce ]         = wp_create_nonce( $nonce );
			$subject->verify_recovery();
			self::assertCount( $index + 1, $errors );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Inspect the rejected test submission.
			self::assertArrayNotHasKey( $nonce, $_POST );
		}

		$errors = [];

		$this->prepare_verify_post( HCAPTCHA_NONCE, HCAPTCHA_ACTION );
		$id = [
			'source'  => [ 'sfwd-lms/sfwd_lms.php' ],
			'form_id' => 'other',
		];

		$_POST[ $nonce ]                       = wp_create_nonce( $nonce );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $id );
		add_filter( 'hcap_protect_form', '__return_false' );
		self::assertNull( \HCaptcha\Helpers\API::verify_post( HCAPTCHA_NONCE, HCAPTCHA_ACTION, $id ) );
		$subject->verify_recovery();
		self::assertCount( 1, $errors );
		remove_filter( 'hcap_protect_form', '__return_false' );

		$id['form_id']                         = 'lost_password';
		$_POST[ $nonce ]                       = wp_create_nonce( $nonce );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $id );
		$subject->verify_recovery();
		self::assertCount( 1, $errors );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Inspect the verified test submission.
		self::assertArrayHasKey( $nonce, $_POST );
	}
}
