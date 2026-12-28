<?php
/**
 * The Checkout class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\EasyDigitalDownloads;

use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;

/**
 * Class Checkout.
 */
class Checkout {
	use CheckoutLogin;

	/**
	 * Script handle.
	 */
	private const HANDLE = 'hcaptcha-easy-digital-downloads';

	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_easy_digital_downloads_register';

	/**
	 * Nonce name.
	 */
	private const NONCE = 'hcaptcha_easy_digital_downloads_register_nonce';

	/**
	 * Constructor.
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
		Gateway::init();
		add_action( 'edd_purchase_form_before_submit', [ $this, 'add_captcha' ] );
		add_action( 'edd_checkout_form_bottom', [ $this, 'prepare_ajax_checkout' ] );
		add_filter( 'edd_purchase_link_args', [ $this, 'prepare_buy_now' ], 20 );
		add_filter( 'edd_checkout_button_purchase', [ $this, 'add_buy_now_captcha' ] );
		add_filter( 'edds_prb_purchase_link_enabled', [ $this, 'add_wallet_captcha' ], PHP_INT_MAX );
		add_action( 'edd_purchase_link_top', [ $this, 'add_direct_purchase_captcha' ], 30, 2 );
		add_filter( 'edd_errors', [ $this, 'verify' ] );
		$this->register_checkout_login_hooks();
		add_action( 'wp_head', [ $this, 'print_inline_styles' ], 20 );
	}

	/**
	 * Load scripts on any checkout page, as the gateway selection gets the purchase fields later via AJAX.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function prepare_ajax_checkout(): void {
		if ( edd_is_ajax_disabled() ) {
			return;
		}

		hcaptcha()->form_shown = true;
		$this->enqueue_scripts();
	}

	/**
	 * Load scripts on any page with the Stripe Buy Now button, as its modal gets the purchase form later via AJAX.
	 *
	 * @param array|mixed $args Purchase link arguments.
	 *
	 * @return array|mixed
	 */
	public function prepare_buy_now( $args ) {
		if ( ! empty( $args['stripe-checkout'] ) ) {
			hcaptcha()->form_shown = true;
			$this->enqueue_scripts();
		}

		return $args;
	}

	/**
	 * Add captcha to the Stripe Buy Now modal, which does not fire actions of the checkout form.
	 *
	 * @param string|mixed $button Purchase button.
	 *
	 * @return string|mixed
	 */
	public function add_buy_now_captcha( $button ) {
		if ( ! doing_action( 'wp_ajax_edds_add_to_cart' ) && ! doing_action( 'wp_ajax_nopriv_edds_add_to_cart' ) ) {
			return $button;
		}

		ob_start();
		$this->add_captcha();

		return ob_get_clean() . $button;
	}

	/**
	 * Add captcha above the Apple Pay or Google Pay button, which EDD prints in the purchase link after this filter.
	 *
	 * @param bool|mixed $enabled Whether the button is enabled.
	 *
	 * @return bool|mixed
	 */
	public function add_wallet_captcha( $enabled ) {
		if ( true === $enabled && doing_action( 'edd_purchase_link_top' ) ) {
			echo '<div class="hcaptcha-edd-wallet">';
			$this->display_captcha( true );
			echo '</div>';
		}

		return $enabled;
	}

	/**
	 * Add captcha to the purchase link which EDD sends right to the gateway, for example, with the PayPal button.
	 *
	 * Stripe opens its own purchase form instead, and a free download is added to the cart.
	 *
	 * @param int|mixed   $download_id Download ID.
	 * @param array|mixed $args        Purchase link arguments.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function add_direct_purchase_captcha( $download_id, $args ): void {
		if (
			empty( $args['direct'] ) ||
			array_key_exists( 'stripe', edd_get_enabled_payment_gateways() ) ||
			edd_is_free_download( $download_id, $args['price_id'] ?? false )
		) {
			return;
		}

		$this->display_captcha( true );
	}

	/**
	 * Add captcha.
	 *
	 * @return void
	 */
	public function add_captcha(): void {
		$this->display_captcha( $this->has_wallet_buttons() );
	}

	/**
	 * Whether Express Checkout or PayPal replaces the purchase button with its own buttons.
	 *
	 * @return bool
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function has_wallet_buttons(): bool {
		if ( has_filter( 'edd_checkout_button_purchase', 'edds_prb_checkout_button_purchase' ) ) {
			return edds_prb_is_enabled( 'checkout' );
		}

		return function_exists( 'edd_get_chosen_gateway' ) &&
			'paypal_commerce' === edd_get_chosen_gateway() &&
			edd_get_cart_total() > 0;
	}

	/**
	 * Display captcha.
	 *
	 * A click on a wallet or PayPal button cannot start the challenge, so its widget is always visible.
	 *
	 * @param bool $wallet Whether the captcha is for wallet or PayPal buttons.
	 *
	 * @return void
	 */
	private function display_captcha( bool $wallet = false ): void {
		$this->enqueue_scripts();

		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_expected_id(),
		];

		if ( $wallet ) {
			$size = hcaptcha()->settings()->get( 'size' );

			$args['size']          = 'invisible' === $size ? 'normal' : $size;
			$args['force']         = false;
			$args['widget_params'] = [ 'expired-callback' => 'hCaptchaEasyDigitalDownloads.syncWallets' ];
		}

		HCaptcha::form_display( $args );
	}

	/**
	 * Print inline styles.
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	public function print_inline_styles(): void {
		// EDD marks the form only when the browser supports the wallet.
		/* language=CSS */
		$css = '
	.edd_download_purchase_form:not(.edd-prb--is-active) .hcaptcha-edd-wallet {
		display: none;
	}
';

		HCaptcha::css_display( $css );
	}

	/**
	 * Enqueue Easy Digital Downloads script.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-easy-digital-downloads$min.js",
			[ 'jquery', 'wp-hooks' ],
			HCAPTCHA_VERSION,
			true
		);
	}

	/**
	 * Verify the checkout form.
	 *
	 * @param array|mixed $errors Errors.
	 *
	 * @return array|mixed
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function verify( $errors ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$post_value = isset( $_POST['action'] ) ?
			sanitize_text_field( wp_unslash( $_POST['action'] ) ) :
			'';

		// Native purchase and AJAX dispatch can both omit a POST action field.
		if (
			'edd_process_checkout' !== $post_value &&
			! doing_action( 'edd_purchase' ) &&
			! doing_action( 'wp_ajax_edd_process_checkout' ) &&
			! doing_action( 'wp_ajax_nopriv_edd_process_checkout' )
		) {
			return $errors;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$error_message = $this->verify_proof();

		if ( null === $error_message ) {
			return $errors;
		}

		$code = array_search( $error_message, hcap_get_error_messages(), true ) ?: 'fail';

		$errors          = $errors ? (array) $errors : [];
		$errors[ $code ] = $error_message;

		// EDD renders checkout notices from its stored messages, not this filtered array.
		if ( function_exists( 'edd_set_error' ) ) {
			edd_set_error( $code, $error_message );
		}

		return $errors;
	}

	/** Use the same checkout identity and email policy before and after authentication. */
	private function verify_proof(): ?string {
		// Match the native slashed checkout field and its logged-in fallback.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$email = $_POST['edd_email'] ?? wp_get_current_user()->user_email;
		$email = is_scalar( $email ) ? sanitize_email( (string) $email ) : '';

		return $this->verify_entry(
			EntryData::with_emails(
				[
					'nonce_name'   => self::NONCE,
					'nonce_action' => self::ACTION,
					'expected_id'  => $this->get_expected_id(),
				],
				[ $email ]
			)
		);
	}

	/**
	 * Get the expected form identity.
	 *
	 * @return array
	 */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'checkout',
		];
	}
}
