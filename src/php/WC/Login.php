<?php
/**
 * The Login class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\WC;

use HCaptcha\Abstracts\LoginBase;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use WP_Error;

/**
 * Class Login
 */
class Login extends LoginBase {

	/**
	 * Whether this request passed the WooCommerce login challenge.
	 *
	 * @var bool
	 */
	private bool $verified = false;

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	protected function init_hooks(): void {
		parent::init_hooks();

		add_action( 'woocommerce_login_form', [ $this, 'add_captcha' ] );
		add_filter( 'woocommerce_process_login_errors', [ $this, 'verify' ] );
		add_action( 'wp_head', [ $this, 'print_inline_styles' ], 20 );
	}

	/**
	 * Verify the login form.
	 *
	 * @param WP_Error|mixed $validation_error Validation error.
	 *
	 * @return WP_Error|mixed
	 */
	public function verify( $validation_error ) {
		if ( ! doing_filter( 'woocommerce_process_login_errors' ) ) {
			return $validation_error;
		}

		$this->verified = false;
		if ( ! $this->is_login_limit_exceeded() ) {
			return $validation_error;
		}

		$error_message  = $this->verify_login_challenge();
		$this->verified = null === $error_message && true === ( API::get_siteverify_response()['success'] ?? false );

		if ( null === $error_message ) {
			return $validation_error;
		}

		if ( ! is_wp_error( $validation_error ) ) {
			$validation_error = new WP_Error();
		}

		$validation_error->add( 'hcaptcha_error', $error_message );

		return $validation_error;
	}

	/** Whether the WooCommerce form handler already verified this login. */
	public function has_verified_login(): bool {
		return $this->verified;
	}

	/** Build the same verification data for preflight and final WooCommerce login. */
	protected function get_login_entry(): array {
		return [
			'nonce_name'   => self::NONCE,
			'nonce_action' => self::ACTION,
			'data'         => EntryData::from_post( [ 'username' => 'username' ] ),
			'expected_id'  => $this->get_expected_id(),
		];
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
	.woocommerce-form-login .h-captcha {
		margin-top: 2rem;
	}
';

		HCaptcha::css_display( $css );
	}
}
