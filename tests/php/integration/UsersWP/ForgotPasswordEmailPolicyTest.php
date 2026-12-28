<?php
/**
 * ForgotPasswordEmailPolicyTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\UsersWP;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use HCaptcha\UsersWP\ForgotPassword;

/**
 * Test the email policy in UsersWP recovery.
 *
 * @group users-wp
 */
class ForgotPasswordEmailPolicyTest extends HCaptchaWPTestCase {
	/**
	 * The email policy does not stop the owner of an account with a disposable address.
	 *
	 * @param string $field User field to submit.
	 *
	 * @return void
	 * @dataProvider dp_test_recovery_without_email_policy
	 */
	public function test_recovery_without_email_policy( string $field ): void {
		$user = get_userdata( $this->factory()->user->create( [ 'user_email' => 'recipient@blocked.test' ] ) );
		$this->prepare_verify_post( 'hcaptcha_users_wp_forgot_password_nonce', 'hcaptcha_users_wp_forgot_password' );
		hcaptcha()->settings()->set( 'users_wp_status', [ 'forgot' ] );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'userswp/userswp.php' ],
				'form_id' => 'forgot',
			]
		);
		$_POST['email']                        = $user->$field;
		$_POST['user_email']                   = $user->user_email;
		add_filter( 'hcap_is_disposable_email', '__return_true' );
		$native = [ 'native_validation' => true ];

		self::assertSame( $native, ( new ForgotPassword() )->verify( $native, 'forgot', [ 'email' => $user->$field ] ) );
	}

	/**
	 * Data provider for test_recovery_without_email_policy().
	 *
	 * @return array
	 */
	public function dp_test_recovery_without_email_policy(): array {
		return [
			'by username' => [ 'user_login' ],
			'by email'    => [ 'user_email' ],
		];
	}
}
