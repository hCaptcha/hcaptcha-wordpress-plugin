<?php
/**
 * The Button class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\WooCommercePayPalPayments;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Utils;
use HCaptcha\WC\AddPaymentMethod;
use HCaptcha\WC\Checkout;
use WC_Order;

/**
 * Class Button.
 */
class Button {

	/**
	 * Script handle.
	 */
	private const HANDLE = 'hcaptcha-woocommerce-paypal-payments';

	/**
	 * Early script handle.
	 */
	private const EARLY_HANDLE = 'hcaptcha-woocommerce-paypal-payments-early';

	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_woocommerce_paypal_payments';

	/**
	 * Nonce name.
	 */
	private const NONCE = 'hcaptcha_woocommerce_paypal_payments_nonce';

	/**
	 * Gateway of the card fields.
	 */
	private const CARD_GATEWAY = 'ppcp-credit-card-gateway';

	/**
	 * Scripts that save a payment method to the account or to a subscription.
	 */
	private const SAVING_HANDLES = [ 'ppcp-add-payment-method', 'wc-ppcp-sdk-v6-add-payment-method' ];

	/**
	 * The hCaptcha was added.
	 *
	 * @var bool
	 */
	private bool $captcha_added = false;

	/**
	 * Whether the current create-order request passed hCaptcha.
	 *
	 * @var bool
	 */
	private bool $order_verified = false;

	/**
	 * Button constructor.
	 */
	public function __construct() {
		$this->init_hooks();
	}

	/**
	 * Add hooks.
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		add_action( 'ppcp_start_button_wrapper_ppcp_gateway', [ $this, 'add_captcha' ] );
		add_action( 'woocommerce_paypal_payments_minicart_button_render', [ $this, 'add_captcha' ] );
		add_filter( 'woocommerce_paypal_payments_single_product_renderer_hook', [ $this, 'watch_button_hook' ], PHP_INT_MAX );
		add_filter( 'woocommerce_paypal_payments_proceed_to_checkout_button_renderer_hook', [ $this, 'watch_button_hook' ], PHP_INT_MAX );
		add_filter( 'woocommerce_paypal_payments_mini_cart_button_renderer_hook', [ $this, 'watch_button_hook' ], PHP_INT_MAX );
		add_filter( 'woocommerce_paypal_payments_checkout_button_renderer_hook', [ $this, 'watch_checkout_hook' ], PHP_INT_MAX );
		add_filter( 'render_block_woocommerce-paypal-payments/mini-cart-smart-buttons', [ $this, 'sdk_buttons' ] );
		add_filter( 'render_block_woocommerce/cart-express-payment-block', [ $this, 'add_block_captcha' ] );
		add_filter( 'render_block_woocommerce/checkout-express-payment-block', [ $this, 'add_checkout_block_captcha' ] );
		add_filter( 'render_block_woocommerce/cart', [ $this, 'restored_express_block' ] );
		add_filter( 'render_block_woocommerce/checkout', [ $this, 'restored_express_block' ] );
		add_filter( 'hcap_form_args', [ $this, 'require_checkout_challenge' ] );
		add_action( 'woocommerce_add_payment_method_form_bottom', [ $this, 'add_account_captcha' ], 9 );
		add_action( 'woocommerce_subscriptions_change_payment_before_submit', [ $this, 'add_subscription_captcha' ] );

		add_action( 'wc_ajax_ppc-create-order', [ $this, 'verify' ], 0 );
		add_action( 'wc_ajax_ppc-create-setup-token', [ $this, 'verify_saving' ], 0 );

		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_early_scripts' ], 0 );
		add_action( 'wp_head', [ $this, 'print_inline_styles' ], 20 );
		add_filter( 'hcap_print_hcaptcha_scripts', [ $this, 'print_hcaptcha_scripts' ], 0 );
		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
		add_filter( 'script_loader_tag', [ $this, 'add_type_module' ], 10, 3 );
	}

	/**
	 * SDK v6 prints its containers directly on the merchant's configured hooks.
	 *
	 * @param string|mixed $hook WooCommerce action selected by PayPal Payments.
	 *
	 * @return string
	 */
	public function watch_button_hook( $hook ): string {
		$hook = (string) $hook;

		if ( '' !== $hook ) {
			add_action( $hook, [ $this, 'start_buttons' ], 0 );
			add_action( $hook, [ $this, 'end_buttons' ], PHP_INT_MAX );
		}

		return $hook;
	}

	/**
	 * Watch the button hook of the classic checkout.
	 *
	 * @param string|mixed $hook WooCommerce action selected by PayPal Payments.
	 *
	 * @return string
	 */
	public function watch_checkout_hook( $hook ): string {
		$hook = $this->watch_button_hook( (string) $hook );

		if ( '' !== $hook ) {
			add_action( $hook, [ $this, 'add_card_captcha' ], PHP_INT_MAX );
		}

		return $hook;
	}

	/**
	 * SDK v6 prints no button area at the checkout when PayPal accepts only cards there.
	 *
	 * @return void
	 */
	public function add_card_captcha(): void {
		if ( ! $this->captcha_added && $this->has_card_gateway() ) {
			$this->add_captcha();
		}
	}

	/**
	 * Whether the current form offers the card fields of PayPal.
	 *
	 * @return bool
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function has_card_gateway(): bool {
		return isset( WC()->payment_gateways()->get_available_payment_gateways()[ self::CARD_GATEWAY ] );
	}

	/** Capture the configured button area. */
	public function start_buttons(): void {
		ob_start();
	}

	/** Preserve the original output when the cart is empty or the button is ineligible. */
	public function end_buttons(): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Native template and generated widget.
		echo $this->sdk_buttons( (string) ob_get_clean() );
	}

	/**
	 * Keep the field outside the mount point replaced by the SDK.
	 *
	 * @param string|mixed $content Button markup.
	 *
	 * @return string
	 */
	public function sdk_buttons( $content ): string {
		$content = (string) $content;
		$target  = strpos( $content, '<div id="ppc-button-ppcp-gateway-v6">' );
		if ( false === $target ) {
			$target = strpos( $content, '<span id="ppc-button-minicart-v6">' );
		}

		if ( false === $target || false !== strpos( $content, self::NONCE ) ) {
			return $content;
		}

		ob_start();
		$this->add_captcha();

		return substr_replace( $content, (string) ob_get_clean(), $target, 0 );
	}

	/**
	 * Add captcha.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function add_captcha(): void {
		$is_pay_now  = function_exists( 'is_checkout_pay_page' ) && is_checkout_pay_page();
		$is_checkout = ! $is_pay_now && function_exists( 'is_checkout' ) && is_checkout();

		if ( $is_checkout && hcaptcha()->settings()->is( 'woocommerce_status', 'checkout' ) ) {
			$this->captcha_added = true;

			return;
		}

		$args = [
			'mandatory' => true,
			'action'    => self::ACTION,
			'name'      => self::NONCE,
			'id'        => [
				'source'  => HCaptcha::get_class_source( __CLASS__ ),
				'form_id' => 'paypal_button',
			],
		];

		echo '<span class="hcaptcha-woocommerce-paypal-payments" style="display:block;">';
		HCaptcha::form_display( $args );
		echo '</span>';

		$this->captcha_added = true;
	}

	/**
	 * Add captcha to the form that adds a payment method to the account.
	 *
	 * @return void
	 */
	public function add_account_captcha(): void {
		// The Add Payment Method integration has its own widget in this form.
		if ( $this->is_saving_page() && ! hcaptcha()->settings()->is( 'woocommerce_status', 'add_payment_method' ) ) {
			$this->add_captcha();
		}
	}

	/**
	 * Add captcha to the form that changes the card of a subscription.
	 *
	 * @return void
	 */
	public function add_subscription_captcha(): void {
		if ( $this->is_saving_page() && $this->has_card_gateway() ) {
			$this->add_captcha();
		}
	}

	/**
	 * Whether PayPal saves a payment method on the current page without an order.
	 *
	 * @return bool
	 */
	private function is_saving_page(): bool {
		return (bool) array_filter( self::SAVING_HANDLES, 'wp_script_is' );
	}

	/**
	 * Suppress the native challenge only inside a verified create-order action.
	 *
	 * @param mixed $settings reCAPTCHA settings.
	 *
	 * @return mixed
	 */
	public function disable_recaptcha( $settings ) {
		if ( $this->order_verified && doing_action( 'wc_ajax_ppc-create-order' ) && is_array( $settings ) ) {
			$settings['enabled'] = 'no';
		}

		return $settings;
	}

	/**
	 * Old saved blocks have their empty children restored without render_block filters.
	 *
	 * @param mixed $content Cart or checkout HTML.
	 *
	 * @return string
	 */
	public function restored_express_block( $content ): string {
		$content = (string) $content;
		if ( $this->captcha_added ) {
			return $content;
		}

		return preg_replace_callback(
			'~<div\b[^>]*\sdata-block-name="woocommerce/(cart|checkout)-express-payment-block"[^>]*>\s*</div>~',
			function ( array $matches ): string {
				return 'checkout' === $matches[1]
					? $this->add_checkout_block_captcha( $matches[0] )
					: $this->add_block_captcha( $matches[0] );
			},
			$content,
			1
		) ?? $content;
	}

	/**
	 * Add captcha to a WooCommerce block page.
	 *
	 * @param string|mixed $block_content The block content.
	 *
	 * @return string
	 */
	public function add_block_captcha( $block_content ): string {
		$block_content = (string) $block_content;

		if ( $this->captcha_added ) {
			return $block_content;
		}

		$args = [
			'mandatory' => true,
			'action'    => self::ACTION,
			'name'      => self::NONCE,
			'id'        => [
				'source'  => HCaptcha::get_class_source( __CLASS__ ),
				'form_id' => 'express_payment_block',
			],
		];

		$this->captcha_added = true;
		$captcha             = sprintf(
			'<div class="hcaptcha-woocommerce-paypal-payments" style="display:none;">%s</div>',
			HCaptcha::form( $args )
		);

		return $block_content . $captcha;
	}

	/**
	 * Mark the WooCommerce checkout block page as needing the PayPal script.
	 *
	 * @param string|mixed $block_content The block content.
	 *
	 * @return string
	 */
	public function add_checkout_block_captcha( $block_content ): string {
		$block_content = (string) $block_content;

		if ( ! hcaptcha()->settings()->is( 'woocommerce_status', 'checkout' ) ) {
			return $this->add_block_captcha( $block_content );
		}

		$this->captcha_added = true;

		return $block_content;
	}

	/**
	 * Keep the shared checkout challenge available to the unbound PayPal handler.
	 *
	 * @param array|mixed $args Form arguments.
	 *
	 * @return array
	 */
	public function require_checkout_challenge( $args ): array {
		$args = (array) $args;

		$id = $args['id'] ?? [];

		if (
			'checkout' === ( $id['form_id'] ?? null ) &&
			HCaptcha::get_class_source( Checkout::class ) === ( $id['source'] ?? [] )
		) {
			$args['mandatory'] = true;
		}

		return $args;
	}

	/**
	 * Verify PayPal create order request.
	 *
	 * @return void
	 */
	public function verify(): void {
		$this->order_verified = false;

		$input = file_get_contents( 'php://input' );
		$data  = Utils::json_decode_arr( (string) $input );
		$entry = $this->get_verification_entry( $data );

		if ( [] === $entry ) {
			return;
		}

		$verification  = $this->get_email_entry( $data );
		$error_message = API::verify_post_data( $entry['nonce'], $entry['action'], $data, [], $verification );

		if ( null === $error_message ) {
			$this->order_verified = true;

			return;
		}

		wp_send_json_error( [ 'message' => $error_message ], 400 );
	}

	/**
	 * Verify the request that starts saving of a payment method.
	 *
	 * The browser then sends the card directly to PayPal, so this is the last request that can be verified here.
	 *
	 * @return void
	 */
	public function verify_saving(): void {
		$data = Utils::json_decode_arr( (string) file_get_contents( 'php://input' ) );

		[ $nonce, $action, $expected_id ] = $this->get_saving_form( $data );

		$error_message = API::verify_post_data( $nonce, $action, $data, $expected_id );

		if ( null === $error_message ) {
			if ( Checkout::NONCE === $nonce ) {
				Checkout::keep_proof( $data );
			}

			return;
		}

		wp_send_json_error( [ 'message' => $error_message ], 400 );
	}

	/**
	 * Select the form whose widget verifies saving of a payment method.
	 *
	 * The request does not name its page, so the script sends the nonce field of the form.
	 *
	 * @param array $data Native JSON request.
	 *
	 * @return array{0: string, 1: string, 2: array} Nonce name, nonce action, and expected widget id.
	 */
	private function get_saving_form( array $data ): array {
		$settings = hcaptcha()->settings();

		if ( isset( $data[ Checkout::NONCE ] ) && $settings->is( 'woocommerce_status', 'checkout' ) ) {
			return [ Checkout::NONCE, Checkout::ACTION, [] ];
		}

		if ( isset( $data[ AddPaymentMethod::NONCE ] ) && $settings->is( 'woocommerce_status', 'add_payment_method' ) ) {
			return [
				AddPaymentMethod::NONCE,
				AddPaymentMethod::ACTION,
				[
					'source'  => HCaptcha::get_class_source( AddPaymentMethod::class ),
					'form_id' => 'add_payment_method',
				],
			];
		}

		return [ self::NONCE, self::ACTION, [] ];
	}

	/**
	 * Select the payer email using the native create-order context.
	 *
	 * @param array $data Native JSON request.
	 *
	 * @return array
	 */
	private function get_email_entry( array $data ): array {
		if ( isset( $data['form_encoded'] ) && is_string( $data['form_encoded'] ) ) {
			parse_str( $data['form_encoded'], $data['form'] );
		}

		$data = $this->normalize_request_data( $data );
		$form = is_array( $data['form'] ?? null ) ? $data['form'] : [];

		if ( 'pay-now' === ( $data['context'] ?? '' ) ) {
			$email = $this->get_order_email( $data );
		} elseif ( ! empty( $data['payer'] ) && is_array( $data['payer'] ) ) {
			$email = $data['payer']['email_address'] ?? '';
		} else {
			$email = $form['billing_email'] ?? '';
		}

		$email = is_string( $email ) ? $email : '';

		return EntryData::with_emails( [ 'data' => EntryData::from_array( $form, [] ) ], [ $email ] );
	}

	/**
	 * Match the native RequestData sanitizer before selecting its canonical fields.
	 *
	 * @param array $data Decoded native JSON request.
	 *
	 * @return array
	 */
	private function normalize_request_data( array $data ): array {
		$normalized = [];

		foreach ( $data as $key => $value ) {
			if ( 'form_encoded' === $key ) {
				$normalized[ $key ] = $value;
				continue;
			}

			$normalized[ sanitize_text_field( (string) $key ) ] = is_array( $value )
				? $this->normalize_request_data( $value )
				: sanitize_text_field( (string) $value );
		}

		return $normalized;
	}

	/**
	 * Read an order's billing email only after the native pay-for-order checks.
	 *
	 * @param array $data Native JSON request.
	 *
	 * @return string
	 * @noinspection PhpUndefinedFunctionInspection
	 * @noinspection PhpUndefinedClassInspection
	 */
	private function get_order_email( array $data ): string {
		// The native request sanitizer retains arrays, and the endpoint casts this selector to int.
		$order_id  = (int) ( $data['order_id'] ?? 0 );
		$order_key = is_string( $data['order_key'] ?? null ) ? $data['order_key'] : '';
		$order     = $order_id && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;

		// WooCommerce maps this capability for both owned and guest orders.
		// phpcs:ignore WordPress.WP.Capabilities.Unknown
		if ( ! $order instanceof WC_Order || ! $order->key_is_valid( $order_key ) || ! current_user_can( 'pay_for_order', $order_id ) ) {
			return '';
		}

		return $order->get_billing_email();
	}

	/**
	 * Get verification entry.
	 *
	 * @param array $data Request data.
	 *
	 * @return array{nonce:string,action:string}|array{}
	 */
	private function get_verification_entry( array $data ): array {
		$context = (string) ( $data['context'] ?? '' );

		if (
			in_array( $context, [ 'checkout', 'checkout-block' ], true ) &&
			hcaptcha()->settings()->is( 'woocommerce_status', 'checkout' )
		) {
			return [
				'nonce'  => Checkout::NONCE,
				'action' => Checkout::ACTION,
			];
		}

		// The context is client-controlled, so it must not select an unverified path.
		// Fall back to the PayPal captcha when checkout protection is disabled.
		if ( ! hcaptcha()->settings()->is( 'paypal_payments_status', 'button' ) ) {
			return [];
		}

		return [
			'nonce'  => self::NONCE,
			'action' => self::ACTION,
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
	.hcaptcha-woocommerce-paypal-payments .h-captcha {
		margin-top: 0.7rem;
	}
';

		HCaptcha::css_display( $css );
	}

	/**
	 * Enqueue script.
	 *
	 * @return void
	 */
	public function enqueue_early_scripts(): void {
		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::EARLY_HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-woocommerce-paypal-payments-early$min.js",
			[],
			HCAPTCHA_VERSION,
			false
		);
	}

	/**
	 * Filter printed hCaptcha scripts status and return true if WC PayPal Payments script is already loaded.
	 *
	 * @param bool|mixed $status Print scripts status.
	 *
	 * @return bool
	 */
	public function print_hcaptcha_scripts( $status ): bool {
		return $status || wp_script_is( 'ppcp-smart-button' ) || wp_script_is( 'wc-ppcp-sdk-v6-boot' ) || $this->is_saving_page();
	}

	/**
	 * Enqueue script.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		if (
			! $this->captcha_added &&
			! wp_script_is( 'ppcp-smart-button' ) &&
			! wp_script_is( 'wc-ppcp-sdk-v6-boot' ) &&
			! wp_script_is( 'ppcp-checkout-block' ) &&
			! $this->is_saving_page()
		) {
			return;
		}

		$min          = hcap_min_suffix();
		$dependencies = [ 'hcaptcha' ];

		$handles = wp_script_is( 'wc-ppcp-sdk-v6-boot' ) ? [ 'wc-ppcp-sdk-v6-boot' ] : [ 'ppcp-smart-button', 'ppcp-checkout-block' ];

		foreach ( $handles as $handle ) {
			if ( wp_script_is( $handle, 'registered' ) || wp_script_is( $handle ) ) {
				$dependencies[] = $handle;
			}
		}

		wp_enqueue_script(
			self::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-woocommerce-paypal-payments$min.js",
			$dependencies,
			HCAPTCHA_VERSION,
			true
		);
	}

	/**
	 * Add the type="module" attribute to the script tag.
	 *
	 * @param string|mixed $tag    Script tag.
	 * @param string       $handle Script handle.
	 * @param string       $src    Script source.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_type_module( $tag, string $handle, string $src ): string {
		$tag = (string) $tag;

		if ( self::HANDLE !== $handle ) {
			return $tag;
		}

		return HCaptcha::add_type_module( $tag );
	}
}
