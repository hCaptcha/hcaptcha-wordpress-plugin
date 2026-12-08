<?php
/**
 * WooCommerce pay for order form.
 *
 * @package hcaptcha-wp
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\WC;

use Automattic\WooCommerce\StoreApi\Routes\V1\CheckoutOrder;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\HCaptcha;
use WC_Order;
use WP_Error;
use WP_REST_Request;

/**
 * Protect payment of an existing WooCommerce order.
 */
class OrderPay {

	/** Nonce action. */
	private const ACTION = 'hcaptcha_wc_order_pay';

	/** Nonce field name. */
	private const NONCE = 'hcaptcha_wc_order_pay_nonce';

	/** Register the native payment form and Store API hooks. */
	public function __construct() {
		add_action( 'woocommerce_pay_order_before_submit', [ $this, 'display' ] );
		add_action( 'woocommerce_before_pay_action', [ $this, 'verify' ], 0 );
		add_filter( 'rest_dispatch_request', [ $this, 'verify_store_api' ], 10, 4 );
	}

	/** Display the widget inside the order payment form. */
	public function display(): void {
		HCaptcha::form_display(
			[
				'action' => self::ACTION,
				'name'   => self::NONCE,
				'id'     => $this->get_expected_id(),
			]
		);
	}

	/**
	 * Verify after WooCommerce authorizes the order and before it updates the customer or calls the gateway.
	 *
	 * @param WC_Order $order Order being paid for.
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function verify( WC_Order $order ): void {
		$error = API::verify_post( self::NONCE, self::ACTION, $this->get_expected_id(), [ 'data' => [ 'order_id' => $order->get_id() ] ] );

		if ( null === $error ) {
			return;
		}

		wc_add_notice( $error, 'error' );
		wp_safe_redirect( $order->get_checkout_payment_url(), 303 );
		exit;
	}

	/**
	 * Verify the authorized Store API request before the native payment callback.
	 *
	 * @param mixed           $result  Prior dispatch result.
	 * @param WP_REST_Request $request REST request.
	 * @param string          $route   Matched route pattern.
	 * @param array           $handler Selected route handler.
	 *
	 * @return mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function verify_store_api( $result, WP_REST_Request $request, string $route, array $handler ) {
		$callback = $handler['callback'] ?? null;

		if ( null !== $result || ! is_array( $callback ) || ! ( ( $callback[0] ?? null ) instanceof CheckoutOrder ) ||
			'get_response' !== ( $callback[1] ?? null ) || 'POST' !== $request->get_method() ) {
			return $result;
		}

		$body  = $request->get_json_params() ?? $request->get_body_params();
		$error = API::verify_post_data(
			self::NONCE,
			self::ACTION,
			is_array( $body ) ? $body : [],
			$this->get_expected_id(),
			[ 'data' => [ 'order_id' => absint( $request['id'] ) ] ]
		);

		if ( null === $error ) {
			return null;
		}

		$code = array_search( $error, hcap_get_error_messages(), true ) ?: 'fail';

		return new WP_Error( $code, $error, [ 'status' => 400 ] );
	}

	/**
	 * Get the identity shared by the order payment form and its server-side checks.
	 *
	 * @return array
	 */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( self::class ),
			'form_id' => 'order_pay',
		];
	}
}
