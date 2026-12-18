<?php
/**
 * Pre-authentication checks shared by the EDD checkout and login modules.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\EasyDigitalDownloads;

/** Require the active form's proof before EDD validates credentials. */
trait CheckoutLogin {
	/** Run before EDD's priority-ten handlers on both classic and AJAX checkout. */
	private function register_checkout_login_hooks(): void {
		add_action( 'wp_ajax_nopriv_edd_process_checkout_login', [ $this, 'verify_checkout_login' ], 9 );
		add_action( 'wp_ajax_edd_process_checkout_login', [ $this, 'verify_checkout_login' ], 9 );
		add_action( 'edd_purchase', [ $this, 'verify_checkout_login' ], 9 );
		add_action( 'wp_ajax_nopriv_edd_process_checkout', [ $this, 'verify_checkout_login' ], 9 );
		add_action( 'wp_ajax_edd_process_checkout', [ $this, 'verify_checkout_login' ], 9 );
	}

	/**
	 * Verify a checkout login before EDD authenticates the submitted user.
	 *
	 * @return void
	 * @noinspection ForgottenDebugOutputInspection
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function verify_checkout_login(): void {
		if ( ! $this->is_checkout_login_request() ) {
			return;
		}

		$error_message = $this->verify_proof();

		if ( null === $error_message ) {
			return;
		}

		$code = array_search( $error_message, hcap_get_error_messages(), true ) ?: 'fail';

		if ( function_exists( 'edd_set_error' ) ) {
			edd_set_error( $code, $error_message );
		}

		if ( function_exists( 'edd_redirect' ) && doing_action( 'edd_purchase' ) ) {
			edd_redirect( wp_get_referer() ?: edd_get_checkout_uri() );
		} elseif ( function_exists( 'edd_die' ) ) {
			do_action( 'edd_ajax_checkout_errors' );
			edd_die();
		}

		// Fall back when EDD is unavailable or its termination helper returns in tests.
		wp_die( esc_html( $error_message ), 'hCaptcha', [ 'response' => 403 ] );
	}

	/**
	 * Whether the current request can authenticate through checkout login.
	 *
	 * @return bool
	 */
	private function is_checkout_login_request(): bool {
		if ( ! $this->is_purchase_request() ) {
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- This marker only selects the native login path.
		$purchase_var = isset( $_POST['edd-purchase-var'] ) ? sanitize_text_field( wp_unslash( $_POST['edd-purchase-var'] ) ) : '';

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- This marker only selects the native login path.
		return isset( $_POST['edd_login_submit'] ) || 'needs-to-login' === $purchase_var;
	}

	/**
	 * Whether the current action is a purchase that can also process checkout login.
	 *
	 * @return bool
	 */
	private function is_purchase_request(): bool {
		return doing_action( 'edd_purchase' ) ||
			doing_action( 'wp_ajax_nopriv_edd_process_checkout' ) ||
			doing_action( 'wp_ajax_edd_process_checkout' );
	}
}
