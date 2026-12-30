<?php
/**
 * The Login class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tutor;

use HCaptcha\Abstracts\LoginBase;
use WP_Error;
use WP_User;

/**
 * Class Login.
 */
class Login extends LoginBase {

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	protected function init_hooks(): void {
		parent::init_hooks();

		add_action( 'tutor_login_form_middle', [ $this, 'add_captcha' ] );
		add_filter( 'wp_authenticate_user', [ $this, 'verify' ], 10, 2 );
		add_filter( 'tutor_process_login_errors', [ $this, 'verify_before_membership' ] );
	}

	/**
	 * Check before Tutor adds an existing network account to the current site.
	 *
	 * @param WP_Error $errors Native validation errors after its nonce check.
	 * @return WP_Error
	 */
	public function verify_before_membership( WP_Error $errors ): WP_Error {
		if ( ! is_multisite() || $errors->has_errors() || ! $this->is_login_limit_exceeded() ) {
			return $errors;
		}

		$error = $this->verify_login_challenge();
		if ( null !== $error ) {
			$errors->add( 'invalid_hcaptcha', $error );
		}

		return $errors;
	}

	/**
	 * Verify a login form.
	 *
	 * @param WP_User|WP_Error $user     WP_User or WP_Error object
	 *                                   if a previous callback failed authentication.
	 * @param string           $password Password to check against the user.
	 *
	 * @return WP_User|WP_Error
	 */
	public function verify( $user, string $password ) {
		if ( ! $this->is_tutor_login_form() ) {
			return $user;
		}

		return $this->login_base_verify( $user, $password );
	}

	/**
	 * Whether we process the Tutor login form.
	 *
	 * @return bool
	 */
	private function is_tutor_login_form(): bool {
		return did_filter( 'tutor_login_credentials' );
	}

	/**
	 * Include the submitted login name in anti-spam checks.
	 *
	 * @return array
	 */
	protected function get_login_entry(): array {
		$entry         = parent::get_login_entry();
		$entry['data'] = EntryData::login();

		return $entry;
	}
}
