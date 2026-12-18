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
use HCaptcha\Helpers\Request;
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

	/** Payment Plugins for Stripe pays an existing order through this REST route. */
	private const STRIPE_ORDER_PAY_ROUTE = '/wc-stripe/v1/order/pay';

	/** Script that passes the widget to gateway REST payments and resets it after a failure. */
	private const SCRIPT_HANDLE = 'hcaptcha-wc-order-pay';

	/** Register the native payment form and Store API hooks. */
	public function __construct() {
		add_action( 'woocommerce_pay_order_before_submit', [ $this, 'display' ] );
		add_action( 'woocommerce_before_pay_action', [ $this, 'verify' ], 0 );
		add_filter( 'rest_dispatch_request', [ $this, 'verify_store_api' ], 10, 4 );
		add_action( 'init', [ $this, 'register_stripe_script' ], 0 );
		add_filter( 'wc_stripe_script_dependencies', [ $this, 'add_stripe_script_dependency' ], 10, 2 );
	}

	/**
	 * Register the script for gateway REST payments of the order.
	 *
	 * Express payments of WooPayments and WooCommerce Stripe pay the order through the
	 * Store API without the form fields, so the script adds the widget fields to them.
	 * It also resets the widget after a failed payment.
	 *
	 * The script must not depend on the main hCaptcha script, which is registered only when
	 * a page shows a widget: WordPress would then drop Stripe's controllers with it.
	 *
	 * @return void
	 */
	public function register_stripe_script(): void {
		wp_register_script(
			self::SCRIPT_HANDLE,
			HCAPTCHA_URL . '/assets/js/hcaptcha-wc-order-pay' . hcap_min_suffix() . '.js',
			[ 'wp-api-fetch', 'wp-hooks' ],
			HCAPTCHA_VERSION,
			true
		);
		wp_localize_script(
			self::SCRIPT_HANDLE,
			'HCaptchaWCOrderPayObject',
			[
				'nonceName' => self::NONCE,
				'retry'     => __( 'Please complete the hCaptcha challenge and try again.', 'hcaptcha-for-forms-and-more' ),
			]
		);
	}

	/**
	 * Load the reset script with Stripe's controllers.
	 *
	 * Stripe registers its scripts on init, before WordPress parses the request, so the
	 * order payment page cannot be detected here. The script acts only on the order
	 * payment route and only when that page shows a widget.
	 *
	 * @param array|mixed $dependencies Native Stripe script dependencies.
	 * @param string      $handle       Native Stripe script handle.
	 *
	 * @return array
	 */
	public function add_stripe_script_dependency( $dependencies, string $handle = '' ): array {
		$dependencies = (array) $dependencies;

		if ( 'wc-stripe-controllers' === $handle && ! in_array( self::SCRIPT_HANDLE, $dependencies, true ) ) {
			$dependencies[] = self::SCRIPT_HANDLE;
		}

		return $dependencies;
	}

	/** Display the widget inside the order payment form. */
	public function display(): void {
		wp_enqueue_script( self::SCRIPT_HANDLE );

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
		$entry = [ 'data' => [ 'order_id' => $order->get_id() ] ];
		$proof = $this->redeem_gateway_grant( $order );
		$error = null === $proof
			? API::verify_post( self::NONCE, self::ACTION, $this->get_expected_id(), $entry )
			: API::verify_preverified(
				array_merge(
					$entry,
					[
						'nonce_name'         => self::NONCE,
						'nonce_action'       => self::ACTION,
						'h-captcha-response' => Request::filter_input( INPUT_POST, 'h-captcha-response' ),
						'expected_id'        => $this->get_expected_id(),
					]
				),
				$proof
			);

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
		if ( null !== $result || 'POST' !== $request->get_method() ) {
			return $result;
		}

		if ( self::STRIPE_ORDER_PAY_ROUTE === $route ) {
			return $this->verify_stripe_order_pay( $request );
		}

		if ( ! $this->is_store_api_order_payment( $handler ) ) {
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
	 * Whether the route handler pays an existing order through the Store API.
	 *
	 * @param array $handler Selected route handler.
	 *
	 * @return bool
	 */
	private function is_store_api_order_payment( array $handler ): bool {
		$callback = $handler['callback'] ?? null;

		return is_array( $callback ) && ( $callback[0] ?? null ) instanceof CheckoutOrder && 'get_response' === ( $callback[1] ?? null );
	}

	/**
	 * Verify Payment Plugins for Stripe's order payment before it charges the card.
	 *
	 * The gateway sends all fields of the order payment form to its REST route,
	 * charges the order, and then submits the same form natively. A grant carries
	 * the verified response to that submission, where the token is already spent.
	 *
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return WP_Error|null
	 */
	private function verify_stripe_order_pay( WP_REST_Request $request ): ?WP_Error {
		$order = wc_get_order( absint( $request->get_param( 'order_id' ) ) );
		$key   = $request->get_param( 'order_key' );

		// The gateway rejects an unknown order or key itself.
		if ( ! $order instanceof WC_Order || ! is_string( $key ) || ! $order->key_is_valid( $key ) ) {
			return null;
		}

		$fields = $request->get_json_params() ?? $request->get_body_params();
		$fields = is_array( $fields ) ? $fields : [];
		$error  = API::verify_post_data(
			self::NONCE,
			self::ACTION,
			$fields,
			$this->get_expected_id(),
			[ 'data' => [ 'order_id' => $order->get_id() ] ]
		);

		if ( null === $error ) {
			$siteverify = API::get_siteverify_response();

			// An exempt form has no remote proof. Its native submission is not verified either.
			if ( true !== ( $siteverify['success'] ?? false ) ) {
				return null;
			}

			$response = $this->get_field( $fields, 'h-captcha-response' );

			if ( OrderPayGrant::issue( $response, $this->get_grant_binding( $order, $this->get_field( $fields, HCaptcha::HCAPTCHA_WIDGET_ID ) ), $siteverify ) ) {
				return null;
			}

			$error = hcap_get_error_messages()['fail'];
		}

		$code = array_search( $error, hcap_get_error_messages(), true ) ?: 'fail';

		return new WP_Error( $code, $error, [ 'status' => 400 ] );
	}

	/**
	 * Redeem the proof of a gateway REST payment for this order once.
	 *
	 * @param WC_Order $order Order being paid for.
	 *
	 * @return array|null Siteverify response, or null without a matching grant.
	 */
	private function redeem_gateway_grant( WC_Order $order ): ?array {
		$response = Request::filter_input( INPUT_POST, 'h-captcha-response' );
		$widget   = Request::filter_input( INPUT_POST, HCaptcha::HCAPTCHA_WIDGET_ID );

		if ( ! is_string( $response ) || '' === $response || ! is_string( $widget ) || '' === $widget ) {
			return null;
		}

		return OrderPayGrant::redeem( $response, $this->get_grant_binding( $order, $widget ) );
	}

	/**
	 * Bind a verified response to the order, its key, the rendered widget, and the site key.
	 *
	 * @param WC_Order $order  Order being paid for.
	 * @param string   $widget Signed widget ID.
	 *
	 * @return array
	 */
	private function get_grant_binding( WC_Order $order, string $widget ): array {
		return [
			'form'      => self::class,
			'order_id'  => $order->get_id(),
			'order_key' => $order->get_order_key(),
			'widget'    => $widget,
			'site_key'  => hcaptcha()->settings()->get_site_key(),
		];
	}

	/**
	 * Read a text field from REST parameters.
	 *
	 * @param array  $fields Request fields.
	 * @param string $name   Field name.
	 *
	 * @return string
	 */
	private function get_field( array $fields, string $name ): string {
		return isset( $fields[ $name ] ) && is_string( $fields[ $name ] ) ? sanitize_text_field( $fields[ $name ] ) : '';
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
