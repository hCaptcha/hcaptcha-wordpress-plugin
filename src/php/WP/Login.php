<?php
/**
 * The Login class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\WP;

use HCaptcha\Abstracts\LoginBase;
use WP_Error;
use WP_User;

/**
 * Class Login
 */
class Login extends LoginBase {
	/**
	 * Let the active Avada login verifier handle Avada wp-login.php submission.
	 *
	 * @param WP_User|WP_Error $user     User or error.
	 * @param string           $password Password.
	 *
	 * @return WP_User|WP_Error
	 */
	public function check_signature( $user, string $password ) {
		if ( $this->is_avada_login_request() ) {
			return $user;
		}

		return parent::check_signature( $user, $password );
	}

	/**
	 * Whether the native login verifier will handle this request.
	 *
	 * @return bool
	 */
	public function will_verify_native_login(): bool {
		return $this->is_wp_login_form() &&
			hcaptcha()->settings()->is( 'wp_status', 'login' ) &&
			false !== has_filter( 'wp_authenticate_user', [ $this, 'check_signature' ] ) &&
			! $this->is_avada_login_request();
	}

	/**
	 * Whether Avada owns this login request.
	 *
	 * @return bool
	 */
	private function is_avada_login_request(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Avada verifies its own login form.
		return isset( $_POST['fusion_login_box'] ) &&
			'Avada' === get_template() &&
			hcaptcha()->settings()->is( 'avada_status', 'login' );
	}

	/**
	 * Whether a valid signature can skip login verification.
	 *
	 * Re-evaluate the server-side login threshold instead of trusting the
	 * hcaptcha_shown claim from a previously rendered page.
	 *
	 * @return bool
	 */
	protected function can_skip_login_verification(): bool {
		$can_skip = ! $this->is_login_limit_exceeded();

		/**
		 * Filters whether native WordPress login verification can be skipped.
		 *
		 * Another login integration may take responsibility for verifying the
		 * same request when it submits to wp-login.php.
		 *
		 * @param bool $can_skip Whether native WordPress login verification can be skipped.
		 */
		return (bool) apply_filters( 'hcap_wp_login_can_skip_verification', $can_skip );
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	protected function init_hooks(): void {
		parent::init_hooks();

		add_action( 'login_form', [ $this, 'add_captcha' ] );
		add_action( 'login_enqueue_scripts', [ $this, 'add_otp_spacing' ] );
	}

	/**
	 * Add spacing when AIOS inserts its OTP submit button before hCaptcha.
	 *
	 * @return void
	 */
	public function add_otp_spacing(): void {
		wp_add_inline_style(
			'login',
			'#loginform #tfa_login_btn { margin-bottom: 16px; }'
		);
	}

	/**
	 * Add captcha.
	 *
	 * @return void
	 */
	public function add_captcha(): void {
		if ( ! $this->is_wp_login_form() ) {
			return;
		}

		parent::add_captcha();
	}
}
