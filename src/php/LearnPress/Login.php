<?php
/**
 * The Login class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\LearnPress;

use HCaptcha\Abstracts\LoginBase;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\Request;
use LP_Request;
use WP_Error;
use WP_REST_Request;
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

		add_action( 'login_form', [ $this, 'add_captcha' ] );
		add_filter( 'wp_authenticate_user', [ $this, 'verify' ], 10, 2 );
		add_filter( 'rest_request_before_callbacks', [ $this, 'verify_token_request' ], 10, 3 );
		add_action( 'wp_loaded', [ $this, 'verify_before_membership' ], 9 );
	}

	/** Check before LearnPress adds an existing network account to the current site. */
	public function verify_before_membership(): void {
		// Match the native dispatcher before touching its submitted credentials.
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Type check only; LearnPress normalizes and verifies its native nonce below.
		$nonce = $_REQUEST['learn-press-login-nonce'] ?? '';
		if ( ! is_multisite() || ! class_exists( LP_Request::class ) || ! is_string( $nonce ) ||
			! isset( $_POST['username'], $_POST['password'] ) ||
			! LP_Request::verify_nonce( 'learn-press-login' ) || ! $this->is_login_limit_exceeded() ) {
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended

		$error = $this->verify_login_challenge();
		if ( null === $error ) {
			return;
		}

		$username = Request::filter_input( INPUT_POST, 'username' );
		$this->login_failed( is_string( $username ) ? $username : '' );
		unset( $_POST['password'] );
		learn_press_set_message(
			[
				'status'  => 'error',
				'content' => $error,
			]
		);
	}

	/**
	 * Check the login challenge before LearnPress authenticates JWT credentials.
	 *
	 * @param mixed           $response Earlier REST response.
	 * @param array           $handler  Matched route handler.
	 * @param WP_REST_Request $request  REST request.
	 *
	 * @return mixed
	 */
	public function verify_token_request( $response, array $handler, WP_REST_Request $request ) {
		$id = $this->get_expected_id();

		if (
			null !== $response ||
			'POST' !== $request->get_method() ||
			! preg_match( '@^/(?:learnpress/v1|lp/v2/auth)/token$@i', $request->get_route() ) ||
			! $this->is_login_limit_exceeded() ||
			/** This filter is documented in src/php/Helpers/HCaptcha.php. */
			! apply_filters( 'hcap_protect_form', true, $id['source'], $id['form_id'] )
		) {
			return $response;
		}

		// Isolate the proof from any enclosing form or REST batch.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Restored immediately after verification.
		$original = $_POST;
		$_POST    = wp_slash( $request->get_params() );

		try {
			$error = API::verify( $this->get_login_entry() );
		} finally {
			$_POST = $original;
		}

		return null === $error ? $response : new WP_Error( 'invalid_hcaptcha', $error, [ 'status' => 400 ] );
	}

	/**
	 * Add hCaptcha.
	 *
	 * @return void
	 */
	public function add_captcha(): void {
		if ( ! did_action( 'learn-press/after-form-login-fields' ) ) {
			return;
		}

		parent::add_captcha();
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
		if ( ! $this->is_learn_press_form() ) {
			return $user;
		}

		return $this->login_base_verify( $user, $password );
	}

	/**
	 * Whether we process the Learn Press login form.
	 *
	 * @return bool
	 */
	private function is_learn_press_form(): bool {
		return did_filter( 'learnpress_login_credentials' );
	}
}
