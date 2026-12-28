<?php
/**
 * The Login class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MemberPress;

use HCaptcha\Abstracts\LoginBase;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\Request;
use WP_Error;

/**
 * Class Login
 */
class Login extends LoginBase {
	/**
	 * Nonce action.
	 */
	protected const ACTION = 'hcaptcha_memberpress_login';

	/**
	 * Nonce name.
	 */
	protected const NONCE = 'hcaptcha_memberpress_login_nonce';

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	protected function init_hooks(): void {
		parent::init_hooks();

		add_action( 'mepr-login-form-before-submit', [ $this, 'add_captcha' ] );
		// MeprAppCtrl dispatches on init at 10 and checks the password before mepr-validate-login.
		add_action( 'init', [ $this, 'verify' ], 9 );
	}

	/**
	 * Verify the challenge before MemberPress inspects the credentials.
	 */
	public function verify(): void {
		// The login nonce is checked by API::verify_post_html().
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST['mepr_process_login_form'] ) || ! $this->is_login_limit_exceeded() ) {
			return;
		}

		$error_message = API::verify_post_html( self::NONCE, self::ACTION, $this->get_expected_id() );

		if ( null === $error_message ) {
			return;
		}

		$login = Request::filter_input( INPUT_POST, 'log' );

		// MemberPress can post to wp-login.php. Stop both dispatchers but keep the template marker.
		unset( $_POST['mepr_process_login_form'], $_POST['log'], $_POST['pwd'], $_REQUEST['pwd'] );
		$_REQUEST['errors'] = [ $error_message ];

		add_filter(
			'wp_login_errors',
			static function ( $errors ) use ( $error_message ) {
				$errors->add( 'invalid_hcaptcha', $error_message );

				return $errors;
			}
		);

		/** This action is documented in wp-includes/pluggable.php. */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core action.
		do_action( 'wp_login_failed', is_string( $login ) ? $login : '', new WP_Error( 'invalid_hcaptcha', $error_message, 400 ) );
	}
}
