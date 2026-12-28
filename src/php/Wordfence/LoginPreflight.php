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
	 * @param string|mixed $username Submitted login.
	 * @param string|mixed $password Submitted password.
	 *
	 * @noinspection PhpUnreachableStatementInspection
	 */
	public function verify( $username, $password ): void {
		$username = (string) $username;
		$password = (string) $password;

		// The dispatched AJAX hook proves the endpoint; admin-ajax also takes the action from the query string.
		if ( ! $this->is_preflight() ) {
			return;
		}

		$login = $this->get_login();

		if ( ! $login ) {
			$this->reject_unsigned_protected_login();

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
	 * @param bool|mixed $required Whether Wordfence requires CAPTCHA.
	 */
	public function require_captcha( $required ): bool {
		$required = (bool) $required;

		return $required && ! ( doing_filter( 'authenticate' ) && $this->is_preflight() );
	}

	/**
	 * Redeem on the actual login path before the standard verifier checks local policy.
	 *
	 * @param array|null|mixed $proof Earlier verification proof.
	 * @param LoginBase        $login Active form verifier.
	 *
	 * @return array|null
	 */
	public function redeem( $proof, LoginBase $login ): ?array {
		$proof = is_array( $proof ) ? $proof : null;

		if ( null !== $proof || $this->is_preflight() ) {
			return $proof;
		}

		$native = $login instanceof Login && $login->will_verify_native_login();
		$woo    = $login instanceof WCLogin && doing_filter( 'woocommerce_process_login_errors' );
		$other  = ! ( $login instanceof Login || $login instanceof WCLogin ) &&
			false !== has_filter( 'wp_authenticate_user', [ $login, 'check_signature' ] );
		if ( ! ( $native || $woo || $other ) || $login !== $this->get_login() ) {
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

	/**
	 * Stop a password check that skips the widget of a login form hCaptcha protects.
	 *
	 * Wordfence answers this endpoint with the credential result, so it must not
	 * accept a protected login without the form's signed widget.
	 *
	 * @return void
	 */
	private function reject_unsigned_protected_login(): void {
		$login = $this->get_credential_owner();

		if ( ! $login || ! $login->will_show_hcaptcha() ) {
			return;
		}

		$code = '' === (string) Request::filter_input( INPUT_POST, 'h-captcha-response' ) ? 'empty' : 'fail';

		wp_send_json( [ 'error' => esc_html( hcap_get_error_messages()[ $code ] ) ] );
	}

	/**
	 * Find the signed widget of another enabled login form.
	 *
	 * Wordfence also checks passwords for wp_login_form(), Avada, Divi and Elementor.
	 * Their challenge must be verified before Wordfence reports whether the password
	 * is correct; a signed widget alone is public and does not prove a solved challenge.
	 *
	 * @param array|null $source Signed widget source, or null to detect any login that protects the submitted form.
	 * @return LoginBase|null
	 */
	private function get_other_login( ?array $source ): ?LoginBase {
		foreach ( hcaptcha()->modules as $module ) {
			foreach ( (array) $module[2] as $class_name ) {
				$form = hcaptcha()->get( $class_name );

				if (
					! $form instanceof LoginBase ||
					in_array( get_class( $form ), [ Login::class, WCLogin::class ], true ) ||
					false === has_filter( 'wp_authenticate_user', [ $form, 'check_signature' ] ) ||
					! $form->will_show_hcaptcha()
				) {
					continue;
				}

				$owned = null === $source ?
					! $form->is_signed_for_unprotected_page() :
					HCaptcha::get_class_source( $class_name ) === $source && null === HCaptcha::check_signature( $class_name );

				if ( $owned ) {
					return $form;
				}
			}
		}

		return null;
	}

	/**
	 * Select the protected verifier for the submitted credential pair.
	 *
	 * Wordfence prefers the core credential pair if both pairs are present.
	 *
	 * @return LoginBase|null
	 */
	private function get_credential_owner(): ?LoginBase {
		$settings = hcaptcha()->settings();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Only the presence of the credential fields selects a form.
		$core = $this->has_core_credentials();
		$woo  = is_string( $_POST['username'] ?? null ) && is_string( $_POST['password'] ?? null );
		if ( ! $core && ! $woo ) {
			return null;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		// Wordfence accepts either pair for the same credential check, regardless of
		// which form the visitor used. An unsigned request must honor any active guard.
		$native_login = $settings->is( 'wp_status', 'login' ) ? hcaptcha()->get( Login::class ) : null;
		$woo_login    = $settings->is( 'woocommerce_status', 'login' ) ? hcaptcha()->get( WCLogin::class ) : null;
		$login        = $core ? ( $native_login ?: $woo_login ) : ( $woo_login ?: $native_login );

		// Other login forms cannot demand their widget from the WooCommerce form, which is not protected here.
		if ( ! $login && ! $this->is_woocommerce_form() ) {
			$login = $this->get_other_login( null );
		}

		return $login;
	}

	/** Whether the Wordfence password endpoint is being dispatched. */
	private function is_preflight(): bool {
		return doing_action( 'wp_ajax_nopriv_wordfence_ls_authenticate' ) || doing_action( 'wp_ajax_wordfence_ls_authenticate' );
	}

	/** Select the server-enabled verifier for the signed login form. */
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
			if ( $owned && $login->will_show_hcaptcha() ) {
				return $login;
			}
		}

		if ( HCaptcha::get_class_source( WCLogin::class ) === $source ) {
			$login = hcaptcha()->get( WCLogin::class );
			$owned = $login && $this->is_woocommerce_form() &&
				false !== has_filter( 'woocommerce_process_login_errors', [ $login, 'verify' ] );
			if ( $owned && $login->will_show_hcaptcha() ) {
				return $login;
			}
		}

		return $this->get_other_login( $source );
	}

	/**
	 * Match Wordfence's selection of the core credential pair.
	 *
	 * @return bool
	 */
	private function has_core_credentials(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only checking the field types.
		return is_string( $_POST['log'] ?? null ) && is_string( $_POST['pwd'] ?? null );
	}

	/**
	 * Whether Wordfence takes the credentials from the WooCommerce login form.
	 *
	 * Wordfence prefers the core credential pair if both pairs are present.
	 *
	 * @return bool
	 */
	private function is_woocommerce_form(): bool {
		$nonce = Request::filter_input( INPUT_POST, 'woocommerce-login-nonce' );

		return ! $this->has_core_credentials() && is_string( $nonce ) && wp_verify_nonce( $nonce, 'woocommerce-login' );
	}

	/**
	 * Bind the remote proof to the credentials, rendered widget and timing policy.
	 *
	 * @param LoginBase $login Active form verifier.
	 */
	private function binding( LoginBase $login ): array {
		// Match the credential pair selected by Wordfence, including alternate forms.
		$core     = $this->has_core_credentials();
		$field    = $core ? 'pwd' : 'password';
		$username = Request::filter_input( INPUT_POST, $core ? 'log' : 'username' );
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
