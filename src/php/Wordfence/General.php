<?php
/**
 * General class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Wordfence;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use HCaptcha\WC\Login as WCLogin;
use HCaptcha\WP\Login;
use HCaptcha\WP\Register;

/**
 * Class General
 */
class General {

	/**
	 * Admin script handle.
	 */
	private const ADMIN_HANDLE = 'admin-wordfence';

	/**
	 * Script localization object.
	 */
	private const OBJECT = 'HCaptchaWordfenceObject';

	/**
	 * Class constructor.
	 */
	public function __construct() {
		$this->init_hooks();
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	protected function init_hooks(): void {
		if (
			hcaptcha()->settings()->is( 'wordfence_status', 'login' ) ||
			hcaptcha()->settings()->is( 'wp_status', 'login' )
		) {
			// Wordfence login script uses grecaptcha when its own CAPTCHA is enabled.
			hcaptcha()->settings()->set( 'recaptcha_compat_off', [ 'on' ] );
		}

		if ( hcaptcha()->settings()->is( 'wordfence_status', 'login' ) ) {
			new LoginPreflight();
			new WooCommerce();
			add_action( 'login_enqueue_scripts', [ $this, 'remove_wordfence_recaptcha_script' ], 20 );
			add_filter( 'wordfence_ls_require_captcha', [ $this, 'block_wordfence_recaptcha' ] );

			if ( $this->has_native_hcaptcha_support() ) {
				add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
			}
		}

		add_action( 'login_head', [ $this, 'print_inline_styles' ], 20 );
	}

	/**
	 * Remove Wordfence CAPTCHA scripts from protected native registration.
	 *
	 * @return void
	 */
	public function remove_wordfence_recaptcha_script(): void {
		$login = hcaptcha()->get( Login::class );

		if ( $login instanceof Login && $login->is_wp_login_form() && $login->will_show_hcaptcha() && $this->protects_native_form( 'login' ) ) {
			self::use_login_widget();

			return;
		}

		if ( ! $this->is_native_registration_protected() ) {
			return;
		}

		$handles = [
			'wordfence-ls-recaptcha',
			'wordfence-ls-hcaptcha',
			'wordfence-ls-login',
		];

		foreach ( $handles as $handle ) {
			wp_dequeue_script( $handle );
			wp_deregister_script( $handle );
		}
	}

	/** Use the rendered hCaptcha while keeping Wordfence's password, TOTP and passkey handlers. */
	public static function use_login_widget(): void {
		foreach ( [ 'wordfence-ls-recaptcha', 'wordfence-ls-hcaptcha' ] as $handle ) {
			wp_dequeue_script( $handle );
			wp_deregister_script( $handle );
		}

		wp_add_inline_script( 'wordfence-ls-login', 'WFLSVars.useCAPTCHA = false; WFLSVars.recaptchasitekey = "";', 'before' );
	}

	/**
	 * Require Wordfence CAPTCHA unless the current operation has an hCaptcha verifier.
	 *
	 * @param bool|mixed $required Whether Wordfence requires CAPTCHA.
	 *
	 * @return bool
	 */
	public function block_wordfence_recaptcha( $required ): bool {
		$required = (bool) $required;

		if ( ! $required || ! hcaptcha()->settings()->is( 'wordfence_status', 'login' ) ) {
			return $required;
		}

		if ( doing_action( 'register_post' ) && $this->is_native_registration_protected() ) {
			return false;
		}

		$wc_login = hcaptcha()->get( WCLogin::class );
		if ( $wc_login instanceof WCLogin && $wc_login->has_verified_login() &&
			doing_action( 'wp_loaded' ) && did_filter( 'woocommerce_login_credentials' ) && doing_filter( 'authenticate' ) ) {
			return false;
		}

		$login = hcaptcha()->get( Login::class );

		return ! (
			$login instanceof Login &&
			$login->will_show_hcaptcha() &&
			$login->will_verify_native_login() &&
			$this->has_login_widget_id() &&
			$this->protects_native_form( 'login' )
		);
	}

	/**
	 * Respect the same form-specific protection filter used to render the native widget.
	 *
	 * @param string $form_id Native form identifier.
	 */
	private function protects_native_form( string $form_id ): bool {
		$source = HCaptcha::get_class_source( 'login' === $form_id ? Login::class : Register::class );

		return (bool) apply_filters( 'hcap_protect_form', true, $source, $form_id );
	}

	/**
	 * Confirm that this request came from our protected WordPress login form.
	 */
	private function has_login_widget_id(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The login verifier checks the nonce and token.
		if ( ! isset( $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] ) ) {
			return false;
		}

		$id_info = HCaptcha::decode_id_info();

		return $id_info['valid'] &&
			'login' === ( $id_info['id']['form_id'] ?? '' ) &&
			HCaptcha::get_class_source( Login::class ) === ( $id_info['id']['source'] ?? [] );
	}

	/**
	 * Whether the native WordPress registration request has its hCaptcha verifier.
	 *
	 * @return bool
	 */
	private function is_native_registration_protected(): bool {
		$register = hcaptcha()->get( Register::class );
		// The registration verifier checks the action and its nonce before accepting the form.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$input_type = isset( $_POST['action'] ) ? INPUT_POST : INPUT_GET;

		if (
			! $register instanceof Register ||
			false === has_filter( 'registration_errors', [ $register, 'verify' ] ) ||
			! did_action( 'login_init' ) ||
			! did_action( 'login_form_register' ) ||
			! did_filter( 'login_link_separator' ) ||
			'register' !== Request::filter_input( $input_type, 'action' ) ||
			! hcaptcha()->settings()->is( 'wp_status', 'register' ) ||
			! $this->protects_native_form( 'register' )
		) {
			return false;
		}

		$id_info = HCaptcha::decode_id_info();

		if ( ! $id_info['valid'] ) {
			return true;
		}

		$owner = (string) apply_filters( 'hcap_registration_request_owner', '', $id_info['id'] );

		return ! $owner || Register::class === $owner;
	}

	/**
	 * Enqueue the Wordfence admin script.
	 *
	 * @param string $hook_suffix The current admin page hook suffix.
	 *
	 * @return void
	 */
	public function admin_enqueue_scripts( string $hook_suffix ): void {
		if ( ! $this->has_native_hcaptcha_support() ) {
			return;
		}

		$wordfence_pages = [
			'toplevel_page_WFLS',
			'wordfence_page_WFLS',
		];

		if ( ! in_array( $hook_suffix, $wordfence_pages, true ) ) {
			return;
		}

		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::ADMIN_HANDLE,
			constant( 'HCAPTCHA_URL' ) . "/assets/js/admin-wordfence$min.js",
			[ 'jquery' ],
			constant( 'HCAPTCHA_VERSION' ),
			true
		);

		wp_localize_script(
			self::ADMIN_HANDLE,
			self::OBJECT,
			[
				'noticeLabel'       => __( 'hCaptcha integration is active', 'hcaptcha-for-forms-and-more' ),
				'noticeDescription' => __( 'Wordfence CAPTCHA settings still apply to forms without hCaptcha protection.', 'hcaptcha-for-forms-and-more' ),
			]
		);
	}

	/**
	 * Print inline styles.
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	public function print_inline_styles(): void {
		/* language=CSS */
		$css = '
	#loginform[style="position: relative;"] > .h-captcha {
	    visibility: hidden !important;
	}
';

		HCaptcha::css_display( $css );
	}

	/**
	 * Determine whether Wordfence has native hCaptcha support.
	 *
	 * @return bool
	 */
	private function has_native_hcaptcha_support(): bool {
		return defined( 'WordfenceLS\\Controller_CAPTCHA::PROVIDER_HCAPTCHA' ) &&
			defined( 'WordfenceLS\\Controller_Settings::OPTION_ENABLE_HCAPTCHA' ) &&
			defined( 'WordfenceLS\\Controller_Settings::OPTION_HCAPTCHA_SITE_KEY' ) &&
			defined( 'WordfenceLS\\Controller_Settings::OPTION_HCAPTCHA_SECRET' );
	}
}
