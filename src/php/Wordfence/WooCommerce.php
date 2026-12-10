<?php
/**
 * Wordfence Login Security on WooCommerce account and classic checkout forms.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Wordfence;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use HCaptcha\WC\Register;
use WordfenceLS\Controller_WordfenceLS;

/**
 * Coordinate the page-wide Wordfence script with the forms WooCommerce rendered.
 */
class WooCommerce {
	/**
	 * WooCommerce forms that rendered an hCaptcha challenge in this request.
	 *
	 * @var array
	 */
	private array $forms = [];

	/** Register the WooCommerce integration hooks. */
	public function __construct() {
		add_filter( 'hcap_widget_params', [ $this, 'record_widget' ], 10, 2 );
		add_action( 'wp_print_scripts', [ $this, 'configure_scripts' ], 1 );
		add_action( 'wp_print_footer_scripts', [ $this, 'configure_scripts' ], 1 );
		add_action( 'wp_loaded', [ $this, 'delegate_registration' ], 9 );
	}

	/**
	 * Record challenges inside the actual WooCommerce template hooks.
	 *
	 * @param array|mixed $params Widget parameters.
	 * @param array       $args   Render arguments.
	 */
	public function record_widget( $params, array $args ): array {
		$params = (array) $params;
		$form   = $args['id']['form_id'];
		if ( in_array( $form, [ 'login', 'register' ], true ) && doing_action( 'woocommerce_' . $form . '_form' ) &&
			[ 'woocommerce/woocommerce.php' ] === $args['id']['source'] ) {
			$this->forms[ $form ] = true;
		}

		return $params;
	}

	/** Keep the provider available whenever a second form on My Account still needs it. */
	public function configure_scripts(): void {
		if ( ! wp_script_is( 'wordfence-ls-login' ) || wp_script_is( 'wordfence-ls-login', 'done' ) || empty( $this->forms['login'] ) ) {
			return;
		}

		$account = did_action( 'woocommerce_before_customer_login_form' );
		if ( ! $account && ! did_action( 'woocommerce_before_checkout_form' ) ) {
			return;
		}

		$register = $account && 'yes' === get_option( 'woocommerce_enable_myaccount_registration' );
		if ( ! $register || ! empty( $this->forms['register'] ) ) {
			General::use_login_widget();
		}
	}

	/** Delegate only the native registration handler that WooCommerce will validate at priority 20. */
	public function delegate_registration(): void {
		$register = hcaptcha()->get( Register::class );
		if ( ! $register || ! class_exists( Controller_WordfenceLS::class ) ||
			false === has_filter( 'woocommerce_process_registration_errors', [ $register, 'verify' ] ) ||
			false === has_action( 'wp_loaded', [ 'WC_Form_Handler', 'process_registration' ] ) ) {
			return;
		}

		$nonce    = Request::filter_input( INPUT_POST, 'woocommerce-register-nonce' );
		$id       = HCaptcha::decode_id_info();
		$expected = [
			'source'  => HCaptcha::get_class_source( Register::class ),
			'form_id' => 'register',
		];
		$form     = $id['id'];
		unset( $form['honeypot'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The WooCommerce nonce is verified below.
		if ( isset( $_POST['register'], $_POST['email'] ) && is_string( $nonce ) && wp_verify_nonce( $nonce, 'woocommerce-register' ) &&
			$id['valid'] && $expected === $form && HCaptcha::is_protection_enabled( $expected ) ) {
			remove_action( 'wp_loaded', [ Controller_WordfenceLS::shared(), '_handle_woocommerce_registration' ] );
		}
	}
}
