<?php
/**
 * WPForo login class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\WPForo;

use HCaptcha\Abstracts\LoginBase;
use WP_Error;
use WP_User;

/** Protects the wpForo frontend login form. */
class Login extends LoginBase {
	/** Nonce action. */
	protected const ACTION = 'hcaptcha_wpforo_login';

	/** Nonce name. */
	protected const NONCE = 'hcaptcha_wpforo_login_nonce';

	/** Register hooks. */
	protected function init_hooks(): void {
		parent::init_hooks();
		add_action( 'wpforo_login_form_end', [ $this, 'add_captcha' ] );
		add_filter( 'wp_authenticate_user', [ $this, 'verify' ], 10, 2 );
	}

	/**
	 * Verify the forum login before WordPress accepts it.
	 *
	 * @param WP_User|WP_Error $user     User or error.
	 * @param string           $password Password.
	 *
	 * @return WP_User|WP_Error
	 */
	public function verify( $user, string $password ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$action = isset( $_POST['wpfaction'] ) ? sanitize_key( wp_unslash( $_POST['wpfaction'] ) ) : '';

		return 'login' === $action ? $this->login_base_verify( $user, $password ) : $user;
	}
}
