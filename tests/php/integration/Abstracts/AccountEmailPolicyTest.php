<?php
/**
 * AccountEmailPolicyTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\Abstracts;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use ReflectionException;
use WP_Error;
use WP_User;

/**
 * Test that the email policy does not stop the owner of an account in password recovery forms.
 *
 * @group helpers-email-policy
 */
class AccountEmailPolicyTest extends HCaptchaWPTestCase {

	/**
	 * Tear down the test.
	 */
	public function tearDown(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		unset( $_GET['action'], $GLOBALS['pagenow'] );

		parent::tearDown();
	}

	/**
	 * Recovery needs a solved challenge, but not a permanent email address of the account.
	 *
	 * @param string $class_name Integration class name.
	 * @param string $prefix     Name of the nonce action, or the nonce field name without the suffix.
	 * @param string $form_id    Form ID.
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 * @dataProvider dp_test_recovery_without_email_policy
	 */
	public function test_recovery_without_email_policy( string $class_name, string $prefix, string $form_id ): void {
		$user = get_userdata( $this->factory()->user->create( [ 'user_email' => 'recipient@blocked.test' ] ) );
		$fail = hcap_get_error_messages()['invalid-input-response'];

		wp_set_current_user( 0 );
		add_filter(
			'hcap_disposable_email_domains',
			static function (): array {
				return [ 'blocked.test' => true ];
			}
		);

		$subject = new $class_name();

		foreach ( [ false, true ] as $solved ) {
			$this->prepare_verify_post(
				$prefix ? $prefix . '_nonce' : HCAPTCHA_NONCE,
				$prefix ?: HCAPTCHA_ACTION,
				$solved ?: [
					'success'     => false,
					'error-codes' => [ 'invalid-input-response' ],
				]
			);
			hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
			hcaptcha()->has_result = false;

			$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
				[
					'source'  => HCaptcha::get_class_source( $class_name ),
					'form_id' => $form_id,
				]
			);

			$error = $this->recover( $subject, $user );

			if ( $solved ) {
				self::assertSame( '', $error );
			} else {
				self::assertStringContainsString( $fail, $error );
			}
		}
	}

	/**
	 * Data provider for test_recovery_without_email_policy().
	 *
	 * @return array
	 */
	public function dp_test_recovery_without_email_policy(): array {
		return [
			'bbPress'          => [ \HCaptcha\BBPress\LostPassword::class, '', 'lost_password' ],
			'Essential Addons' => [ \HCaptcha\EssentialAddons\LostPassword::class, 'hcaptcha_essential_addons_lost_password', 'lost_password' ],
			'LearnDash'        => [ \HCaptcha\LearnDash\LostPassword::class, '', 'lost_password' ],
			'MemberPress'      => [ \HCaptcha\MemberPress\LostPassword::class, 'hcaptcha_memberpress_lost_password', 'lost_password' ],
			'Profile Builder'  => [ \HCaptcha\ProfileBuilder\LostPassword::class, 'hcaptcha_profile_builder_lost_password', 'lost_password' ],
			'UsersWP'          => [ \HCaptcha\UsersWP\ForgotPassword::class, 'hcaptcha_users_wp_forgot_password', 'forgot' ],
			'WooCommerce'      => [ \HCaptcha\WC\LostPassword::class, 'hcaptcha_wc_lost_password', 'lost_password' ],
			'wpForo'           => [ \HCaptcha\WPForo\LostPassword::class, 'hcaptcha_wpforo_lost_password', 'lost_password' ],
		];
	}

	/**
	 * Run the verifier of the recovery form as its plugin does.
	 *
	 * @param object  $subject Integration.
	 * @param WP_User $user    Account to recover.
	 *
	 * @return string Error message.
	 * @throws ReflectionException ReflectionException.
	 */
	private function recover( object $subject, WP_User $user ): string {
		$errors = new WP_Error();

		switch ( get_class( $subject ) ) {
			case \HCaptcha\BBPress\LostPassword::class:
				$GLOBALS['pagenow'] = 'wp-login.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				$_GET['action']     = 'lostpassword';
				do_action( 'lostpassword_post', $errors, $user );

				return $errors->get_error_message();
			case \HCaptcha\EssentialAddons\LostPassword::class:
				$_POST['eael-user-lostpassword'] = $user->user_login;

				return $this->get_die_message( [ $subject, 'verify' ] );
			case \HCaptcha\LearnDash\LostPassword::class:
				$_POST['user_login']                          = $user->user_login;
				$_POST['learndash-reset-password-form-nonce'] = wp_create_nonce( 'learndash-reset-password-form-nonce' );

				return $this->get_die_message( [ $subject, 'verify_recovery' ] );
			case \HCaptcha\MemberPress\LostPassword::class:
				$_POST['mepr_user_or_email'] = $user->user_email;

				return implode( ' ', $subject->verify( [] ) );
			case \HCaptcha\ProfileBuilder\LostPassword::class:
				$_POST['username_email'] = $user->user_email;

				$message = apply_filters( 'wppb_recover_password_sent_message1', 'sent', $user->user_email );
				$error   = (string) $this->get_protected_property( $subject, 'error_message' );

				self::assertSame( $error ? 'wppb_captcha_error' : 'sent', $message );

				return $error;
			case \HCaptcha\UsersWP\ForgotPassword::class:
				return $subject->verify( $errors, 'forgot', [ 'email' => $user->user_email ] )->get_error_message();
			case \HCaptcha\WPForo\LostPassword::class:
				$verify = static function () use ( $errors, $user ) {
					do_action( 'lostpassword_post', $errors, $user );
				};
				add_action( 'wpforo_action_lostpassword', $verify );
				do_action( 'wpforo_action_lostpassword' );
				remove_action( 'wpforo_action_lostpassword', $verify );

				return $errors->get_error_message();
			default:
				$_POST['wc_reset_password'] = 'true';
				$_POST['user_login']        = $user->user_email;
				do_action( 'lostpassword_post', $errors, $user );

				return $errors->get_error_message();
		}
	}

	/**
	 * Get the message with which the callback ends the request.
	 *
	 * @param callable $callback Callback.
	 *
	 * @return string
	 */
	private function get_die_message( callable $callback ): string {
		$died    = '';
		$handler = static function () use ( &$died ) {
			return static function ( $message ) use ( &$died ) {
				$died = (string) $message;
			};
		};

		add_filter( 'wp_die_handler', $handler );
		$callback();
		remove_filter( 'wp_die_handler', $handler );

		return $died;
	}
}
