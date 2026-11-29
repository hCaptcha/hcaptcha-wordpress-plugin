<?php
/**
 * Wordfence Login Security password preflight.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Wordfence;

use HCaptcha\Abstracts\LoginBase;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use HCaptcha\WC\Login as WCLogin;
use HCaptcha\WP\Login;
use WP_Error;
use WP_User;

/**
 * Verify before Wordfence checks credentials, then redeem once on the matching form.
 */
class LoginPreflight {
	/** Hook the credential check that Wordfence dispatches inside its password endpoint. */
	public function __construct() {
		add_action( 'wp_authenticate', [ $this, 'verify' ], 1, 2 );
		add_filter( 'hcap_login_verified_response', [ $this, 'redeem' ], 10, 2 );
		add_action( LoginGrant::CLEANUP_HOOK, [ LoginGrant::class, 'cleanup' ] );
		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_retry_script' ], 5 );
	}

	/** Refresh consumed tokens when Wordfence keeps the visitor on the same form. */
	public function enqueue_retry_script(): void {
		if ( wp_script_is( 'wordfence-ls-login' ) ) {
			wp_enqueue_script( 'hcaptcha-wordfence', HCAPTCHA_URL . '/assets/js/hcaptcha-wordfence' . hcap_min_suffix() . '.js', [ 'jquery' ], HCAPTCHA_VERSION, true );
		}
	}

	/**
	 * Verify before Wordfence evaluates credentials, after its AJAX dispatcher accepts the request.
	 *
	 * @param string $username Submitted login.
	 * @param string $password Submitted password.
	 *
	 * @noinspection PhpUnreachableStatementInspection
	 */
	public function verify( string $username, string $password ): void {
		if ( ! $this->is_preflight() || 'wordfence_ls_authenticate' !== Request::filter_input( INPUT_POST, 'action' ) ) {
			return;
		}

		$login = $this->get_login();

		if ( ! $login ) {
			return;
		}

		$error = $login->verify_login_challenge();
		$proof = API::get_siteverify_response();

		if ( null !== $error ) {
			wp_send_json( [ 'error' => esc_html( $error ) ] );

			return; // For testing purposes.
		}

		// A local exemption has no transferable proof and cannot replace Wordfence CAPTCHA.
		if ( true !== ( $proof['success'] ?? false ) ) {
			return;
		}

		$binding = $this->binding( $login );
		$token   = Request::filter_input( INPUT_POST, 'h-captcha-response' );
		if ( ! $binding || ! is_string( $token ) || '' === $token ) {
			wp_send_json( [ 'error' => esc_html( hcap_get_error_messages()['fail'] ) ] );

			return; // For testing purposes.
		}

		// Wordfence also uses authenticate recursively when checking a combined password and OTP.
		// Issue only for the outer credential check that produces the preflight response.
		add_filter( 'wordfence_ls_require_captcha', [ $this, 'require_captcha' ] );
		add_filter(
			'authenticate',
			function ( $user, $checked_username, $checked_password ) use ( $token, $binding, $proof, $username, $password ) {
				if (
					! $user instanceof WP_User ||
					! $this->is_preflight() ||
					trim( $password ) !== $checked_password ||
					sanitize_user( $username ) !== $checked_username
				) {
					return $user;
				}

				return LoginGrant::issue( $token, $binding, $proof ) ? $user : new WP_Error( 'hcaptcha_error', hcap_get_error_messages()['fail'] );
			},
			PHP_INT_MAX,
			3
		);
	}

	/**
	 * Waive the secondary CAPTCHA only in this verified Wordfence authentication.
	 *
	 * @param bool $required Whether Wordfence requires CAPTCHA.
	 */
	public function require_captcha( bool $required ): bool {
		return $required && ! ( doing_filter( 'authenticate' ) && $this->is_preflight() );
	}

	/**
	 * Redeem on the actual login path before the standard verifier checks local policy.
	 *
	 * @param array|null $proof Earlier verification proof.
	 * @param LoginBase  $login Active form verifier.
	 *
	 * @return array|null
	 */
	public function redeem( ?array $proof, LoginBase $login ): ?array {
		if ( null !== $proof || $this->is_preflight() ) {
			return $proof;
		}

		$native = $login instanceof Login && $login->will_verify_native_login();
		$woo    = $login instanceof WCLogin && doing_filter( 'woocommerce_process_login_errors' );
		if ( ! ( $native || $woo ) || $login !== $this->get_login() ) {
			return null;
		}

		$binding = $this->binding( $login );
		$token   = Request::filter_input( INPUT_POST, 'h-captcha-response' );

		if ( ! $binding || ! is_string( $token ) ) {
			return null;
		}

		// Match the timing token already checked during preflight. A fresh login still verifies the live field.
		$preflight_fst = Request::filter_input( INPUT_POST, 'hcap_wordfence_fst_token' );
		if ( is_string( $preflight_fst ) && '' !== $preflight_fst ) {
			$binding['fst'] = $preflight_fst;
		}

		return LoginGrant::redeem( $token, $binding );
	}

	/** Whether the Wordfence password endpoint is being dispatched. */
	private function is_preflight(): bool {
		return doing_action( 'wp_ajax_nopriv_wordfence_ls_authenticate' ) || doing_action( 'wp_ajax_wordfence_ls_authenticate' );
	}

	/** Select the server-enabled verifier for the signed WordPress or WooCommerce form. */
	private function get_login(): ?LoginBase {
		$id = HCaptcha::decode_id_info();
		if ( ! $id['valid'] || 'login' !== ( $id['id']['form_id'] ?? '' ) ) {
			return null;
		}

		$source = $id['id']['source'] ?? [];
		if ( HCaptcha::get_class_source( Login::class ) === $source ) {
			$login = hcaptcha()->get( Login::class );
			$owned = $login && hcaptcha()->settings()->is( 'wp_status', 'login' ) &&
				null === HCaptcha::check_signature( Login::class, 'wp-login' ) &&
				false !== has_filter( 'wp_authenticate_user', [ $login, 'check_signature' ] );
		} elseif ( HCaptcha::get_class_source( WCLogin::class ) === $source ) {
			$login = hcaptcha()->get( WCLogin::class );
			$nonce = Request::filter_input( INPUT_POST, 'woocommerce-login-nonce' );
			// Wordfence prefers the core credential pair if both pairs are present.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The native nonce is verified here.
			$owned = $login && ! isset( $_POST['log'], $_POST['pwd'] ) && is_string( $nonce ) && wp_verify_nonce( $nonce, 'woocommerce-login' ) &&
				false !== has_filter( 'woocommerce_process_login_errors', [ $login, 'verify' ] );
		} else {
			return null;
		}

		return $owned && $login->will_show_hcaptcha() ? $login : null;
	}

	/**
	 * Bind the remote proof to the credentials, rendered widget and timing policy.
	 *
	 * @param LoginBase $login Active form verifier.
	 */
	private function binding( LoginBase $login ): array {
		$woo      = $login instanceof WCLogin;
		$field    = $woo ? 'password' : 'pwd';
		$username = Request::filter_input( INPUT_POST, $woo ? 'username' : 'log' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Passwords must remain opaque. Only a keyed digest participates in the binding.
		$password = $_POST[ $field ] ?? null;
		if ( ! is_string( $username ) || '' === $username || ! is_string( $password ) || '' === $password ) {
			return [];
		}

		$settings = hcaptcha()->settings();

		return [
			'form'        => get_class( $login ),
			'username'    => $username,
			'credential'  => hash_hmac( 'sha256', $password, wp_salt() ),
			'widget'      => Request::filter_input( INPUT_POST, HCaptcha::HCAPTCHA_WIDGET_ID ),
			'site_key'    => $settings->get_site_key(),
			'fst'         => Request::filter_input( INPUT_POST, 'hcap_fst_token' ),
			'fst_enabled' => $settings->is_on( 'set_min_submit_time' ),
			'fst_min'     => $settings->get( 'min_submit_time' ),
		];
	}
}
