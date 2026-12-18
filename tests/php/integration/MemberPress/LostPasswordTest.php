<?php
/**
 * LostPasswordTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\MemberPress;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\MemberPress\LostPassword;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;

/** Test MemberPress password recovery protection. */
class LostPasswordTest extends HCaptchaWPTestCase {
	/** Ensure the widget and verifier use the native form hooks. */
	public function test_hooks_and_widget(): void {
		$subject = new LostPassword();

		self::assertSame( 10, has_action( 'mepr-forgot-password-form', [ $subject, 'add_captcha' ] ) );
		self::assertSame( 10, has_filter( 'mepr-validate-forgot-password', [ $subject, 'verify' ] ) );

		ob_start();
		$subject->add_captcha();
		$output = (string) ob_get_clean();

		self::assertStringContainsString( 'hcaptcha_memberpress_lost_password_nonce', $output );
	}

	/** Missing CAPTCHA must prevent a reset email.
	 *
	 * @noinspection PhpArrayWriteIsNotUsedInspection
	 */
	public function test_missing_captcha_adds_error(): void {
		$_POST = [ 'mepr_user_or_email' => 'reader@example.com' ];

		$errors = ( new LostPassword() )->verify( [] );

		self::assertNotEmpty( $errors );
	}

	/** A solved challenge may proceed. */
	public function test_valid_captcha_keeps_errors(): void {
		$this->prepare_verify_post( 'hcaptcha_memberpress_lost_password_nonce', 'hcaptcha_memberpress_lost_password' );

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'memberpress/memberpress.php' ],
				'form_id' => 'lost_password',
			]
		);

		self::assertSame( [], ( new LostPassword() )->verify( [] ) );
	}
}
