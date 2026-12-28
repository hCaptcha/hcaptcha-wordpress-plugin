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
use WP_REST_Response;

/**
 * Protect payment of an existing WooCommerce order.
 */
class OrderPay {

	/** Nonce action. */
	private const ACTION = 'hcaptcha_wc_order_pay';

	/** Nonce field name. */
	public const NONCE = 'hcaptcha_wc_order_pay_nonce';

	/** Payment Plugins for Stripe pays an existing order through this REST route. */
	private const STRIPE_ORDER_PAY_ROUTE = '/wc-stripe/v1/order/pay';

	/** Script that Payment Plugins for Stripe registers on every page. */
	private const STRIPE_CONTROLLERS_HANDLE = 'wc-stripe-controllers';

	/** Script that passes the widget to gateway REST payments and resets it after a failure. */
	public const SCRIPT_HANDLE = 'hcaptcha-wc-order-pay';

	/**
	 * Verified challenges awaiting the gateway result.
	 *
	 * @var array
	 */
	private array $pending = [];

	/** Register the native payment form and Store API hooks. */
	public function __construct() {
		add_action( 'woocommerce_pay_order_before_submit', [ $this, 'display' ] );
		add_action( 'woocommerce_subscriptions_change_payment_before_submit', [ $this, 'display_payment_method_change' ] );
		add_action( 'woocommerce_before_pay_action', [ $this, 'verify' ], 0 );
		add_filter( 'rest_dispatch_request', [ $this, 'verify_store_api' ], 10, 4 );
		add_filter( 'rest_request_after_callbacks', [ $this, 'after_payment' ], 10, 3 );
		add_action( 'init', [ $this, 'register_stripe_script' ], 0 );
		add_filter( 'wc_stripe_script_dependencies', [ $this, 'add_stripe_script_dependency' ], 10, 2 );

		// With Adaptive Pricing, Stripe gives the secret of a payment session to the browser before hCaptcha is solved.
		add_filter( 'wc_stripe_adaptive_pricing_is_available', '__return_false' );
	}

	/**
	 * Register the script shared by order payments and payment method setup.
	 *
	 * WordPress keeps the first registration. Stripe setup requires jQuery for its AJAX prefilter.
	 */
	public static function register_payment_script(): void {
		wp_register_script(
			self::SCRIPT_HANDLE,
			HCAPTCHA_URL . '/assets/js/hcaptcha-wc-order-pay' . hcap_min_suffix() . '.js',
			[ 'jquery', 'wp-api-fetch', 'wp-hooks' ],
			HCAPTCHA_VERSION,
			true
		);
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
		self::register_payment_script();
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

		if ( self::STRIPE_CONTROLLERS_HANDLE === $handle && ! in_array( self::SCRIPT_HANDLE, $dependencies, true ) ) {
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
	 * Display the widget in the form that changes the payment method of a subscription.
	 *
	 * Payment Plugins for Stripe sends the new card of a subscription to the same REST routes
	 * as the payment of an order. Other gateways are not verified in this form, so they do
	 * not need the widget.
	 *
	 * @return void
	 */
	public function display_payment_method_change(): void {
		if ( wp_script_is( self::STRIPE_CONTROLLERS_HANDLE, 'registered' ) ) {
			$this->display();
		}
	}

	/**
	 * Verify a fresh challenge for payment initialization or the final order payment.
	 *
	 * @param array $entry Order details, when available.
	 */
	public function verify_post( array $entry = [] ): ?string {
		return API::verify_post( self::NONCE, self::ACTION, $this->get_expected_id(), $entry );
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
			? $this->verify_post( $entry )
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

		if ( '/wc-stripe/v1/setup-intent' === rtrim( $route, '/' ) && 'order_pay' === $request['context'] ) {
			return $this->verify_stripe_order_pay( $request, true );
		}

		if ( self::STRIPE_ORDER_PAY_ROUTE === $route ) {
			return $this->verify_stripe_order_pay( $request );
		}

		if ( ! $this->is_store_api_order_payment( $handler ) ) {
			return $result;
		}

		// A batch dispatches independent payment operations in one PHP request.
		hcaptcha()->has_result = false;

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
	 * @param bool            $setup   Whether Stripe is creating a setup intent.
	 *
	 * @return WP_Error|null
	 */
	private function verify_stripe_order_pay( WP_REST_Request $request, bool $setup = false ): ?WP_Error {
		$order = wc_get_order( absint( $request->get_param( 'order_id' ) ) );
		$key   = $request->get_param( 'order_key' );

		// The gateway rejects an unknown order or key itself.
		if ( ! $order instanceof WC_Order || ! is_string( $key ) || ! $order->key_is_valid( $key ) ) {
			return null;
		}

		$fields  = $request->get_json_params() ?? $request->get_body_params();
		$fields  = is_array( $fields ) ? $fields : [];
		$token   = $this->get_field( $fields, 'h-captcha-response' );
		$binding = $this->get_grant_binding( $order, $this->get_field( $fields, HCaptcha::HCAPTCHA_WIDGET_ID ) );
		$proof   = $setup || '' === $token ? null : OrderPayGrant::redeem( 'order-setup:' . $token, $binding );
		$entry   = [
			'nonce_name'   => self::NONCE,
			'nonce_action' => self::ACTION,
			'expected_id'  => $this->get_expected_id(),
			'data'         => [ 'order_id' => $order->get_id() ],
		];

		// Isolate these fields from the enclosing REST transport.
		$original = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$_POST    = wp_slash( $fields );

		try {
			hcaptcha()->has_result = false;
			$error                 = $proof ? API::verify_preverified( $entry, $proof ) : API::verify( $entry );
		} finally {
			$_POST = $original;
		}

		if ( null === $error ) {
			$siteverify = API::get_siteverify_response();

			// An exempt form has no remote proof. Its native submission is not verified either.
			if ( true !== ( $siteverify['success'] ?? false ) ) {
				return null;
			}

			$this->pending[ spl_object_id( $request ) ] = [
				$request,
				$token,
				$binding,
				$siteverify,
				$setup,
			];

			return null;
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

		$binding = $this->get_grant_binding( $order, $widget );

		return OrderPayGrant::redeem( $response, $binding ) ??
			OrderPayGrant::redeem( 'order-setup:' . $response, $binding ) ??
			Checkout::redeem_proof(
				[
					'h-captcha-response'         => $response,
					HCaptcha::HCAPTCHA_WIDGET_ID => $widget,
				]
			);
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

	/**
	 * Permit the native follow-up only after a successful Stripe REST response.
	 *
	 * @param mixed           $response Gateway result.
	 * @param array           $handler  Route handler.
	 * @param WP_REST_Request $request  REST request.
	 *
	 * @return mixed
	 */
	public function after_payment( $response, $handler, WP_REST_Request $request ) {
		$key = spl_object_id( $request );

		if ( ! isset( $this->pending[ $key ] ) ) {
			return $response;
		}

		[ , $token, $binding, $siteverify, $setup ] = $this->pending[ $key ];
		unset( $this->pending[ $key ] );

		if ( ! $response instanceof WP_REST_Response || 200 !== $response->get_status() ) {
			return $response;
		}

		// The gateway returns complete=false for a successful handoff to 3D Secure.
		$data = (array) $response->get_data();
		if ( $setup ) {
			if ( 'setup_intent' === ( $data['type'] ?? '' ) && ! empty( $data['id'] ) && empty( $data['error'] ) ) {
				OrderPayGrant::issue( 'order-setup:' . $token, $binding, $siteverify );
			}

			return $response;
		}

		if ( is_bool( $data['complete'] ?? null ) && is_string( $data['redirect'] ?? null ) && empty( $data['error'] ) ) {
			OrderPayGrant::issue( $token, $binding, $siteverify );
		}

		return $response;
	}
}
