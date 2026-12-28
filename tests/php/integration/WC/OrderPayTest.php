<?php
/**
 * WooCommerce pay for order tests.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
/** @noinspection PhpUndefinedFunctionInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\WC;

use Automattic\WooCommerce\StoreApi\Routes\V1\CheckoutOrder;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\WC\Checkout;
use HCaptcha\WC\OrderPay;
use Mockery;
use RuntimeException;
use tad\FunctionMocker\FunctionMocker;
use WC_Order;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use function Patchwork\relay;

/**
 * Test the payment form and the dedicated Store API handler for existing orders.
 *
 * @group wc
 */
class OrderPayTest extends WooCommerceTestCase {

	/** Stripe must not create a payment session before hCaptcha is solved on the order payment page. */
	public function test_adaptive_pricing_is_off(): void {
		self::assertTrue( apply_filters( 'wc_stripe_adaptive_pricing_is_available', true, null, new WC_Order() ) );

		new OrderPay();

		self::assertFalse( apply_filters( 'wc_stripe_adaptive_pricing_is_available', true, null, new WC_Order() ) );
	}

	/** Stripe initialization and express payment share the only widget in the native payment form. */
	public function test_stripe_checkout_and_order_payment(): void {
		FunctionMocker::replace( 'class_exists', static fn( $name ) => 'WC_Stripe' === $name || relay() );
		wp_set_current_user( 0 );
		$initial = $this->get_protected_property( hcaptcha(), 'loaded_classes' );
		new Checkout();
		$order_pay = new OrderPay();
		$order_pay->register_stripe_script();
		$this->set_protected_property( hcaptcha(), 'loaded_classes', array_merge( $initial, [ OrderPay::class => $order_pay ] ) );

		try {
			$html = wc_get_template_html(
				'checkout/form-pay.php',
				[
					'order'              => new WC_Order(),
					'available_gateways' => [],
					'order_button_text'  => 'Pay for order',
				]
			);
			self::assertSame( 1, substr_count( $html, '<h-captcha' ) );
			self::assertSame( 1, substr_count( $html, 'name="hcaptcha-widget-id"' ) );
			self::assertStringNotContainsString( Checkout::NONCE, $html );
			self::assertStringContainsString( 'hcaptcha_wc_order_pay_nonce', $html );
			self::assertTrue( wp_script_is( 'hcaptcha-wc-stripe-request' ) );
			self::assertTrue( wp_script_is( 'hcaptcha-wc-order-pay' ) );

			self::assertSame( 1, preg_match( '/name="hcaptcha-widget-id"\s+value="([^"]+)"/', $html, $matches ) );
			$this->prepare_verify_post( 'hcaptcha_wc_order_pay_nonce', 'hcaptcha_wc_order_pay' );
			$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $matches[1];
			$_POST['stripe_order_id']              = '42';
			add_filter( 'wp_doing_ajax', '__return_true' );
			add_filter( 'wp_die_ajax_handler', static fn() => static function () {} );
			ob_start();
			do_action( 'wc_ajax_wc_stripe_create_payment_intent' );
			self::assertSame( '', ob_get_clean() );

			// A cart-only endpoint must reject the order widget, even with a posted order ID.
			ob_start();
			do_action( 'wc_ajax_wc_stripe_create_checkout_session' );
			self::assertFalse( json_decode( (string) ob_get_clean(), true )['success'] );

			$request = new WP_REST_Request( 'POST', '/wc/store/v1/checkout/42' );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_url_params( [ 'id' => '42' ] );
			unset( $_POST['stripe_order_id'] );
			$request->set_body( wp_json_encode( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$_POST   = [];
			$handler = [ 'callback' => [ Mockery::mock( CheckoutOrder::class ), 'get_response' ] ];
			self::assertNull( $order_pay->verify_store_api( null, $request, '', $handler ) );
		} finally {
			$this->set_protected_property( hcaptcha(), 'loaded_classes', $initial );
			wp_dequeue_script( 'hcaptcha-wc-stripe-request' );
			wp_dequeue_script( 'hcaptcha-wc-order-pay' );
		}
	}

	/** Render the installed WooCommerce template and verify the posted form fields. */
	public function test_native_payment_form(): void {
		$subject = new OrderPay();
		$order   = new WC_Order();

		$subject->register_stripe_script();
		$html = wc_get_template_html(
			'checkout/form-pay.php',
			[
				'order'              => $order,
				'available_gateways' => [],
				'order_button_text'  => 'Pay for order',
			]
		);

		self::assertSame( 1, substr_count( $html, '<h-captcha' ) );
		self::assertMatchesRegularExpression( '~<form id="order_review".*?name="hcaptcha_wc_order_pay_nonce".*?<button[^>]+id="place_order".*?</form>~s', $html );

		// Express payments through the Store API get the widget fields from this script.
		self::assertTrue( wp_script_is( 'hcaptcha-wc-order-pay' ) );
		self::assertStringContainsString( 'hcaptcha_wc_order_pay_nonce', wp_scripts()->registered['hcaptcha-wc-order-pay']->extra['data'] );

		wp_dequeue_script( 'hcaptcha-wc-order-pay' );

		$this->prepare_payment_fields();
		do_action( 'woocommerce_before_pay_action', $order );
		self::assertTrue( hcaptcha()->has_result );
	}

	/** A failed challenge returns the customer to the same payment form with a notice. */
	public function test_failed_payment_returns_to_order(): void {
		new OrderPay();
		$order = Mockery::mock( WC_Order::class );
		$order->shouldReceive( 'get_id' )->andReturn( 42 );
		$order->shouldReceive( 'get_order_key' )->andReturn( 'wc_order_test' );
		$order->shouldReceive( 'get_checkout_payment_url' )->once()->andReturn( home_url( '/checkout/order-pay/42/' ) );
		WC()->initialize_session();
		wc_clear_notices();
		$this->prepare_payment_fields( false );

		$redirect = static function ( $url, $status ) {
			self::assertSame( home_url( '/checkout/order-pay/42/' ), $url );
			self::assertSame( 303, $status );
			self::assertSame( 'The hCaptcha is invalid.', wc_get_notices( 'error' )[0]['notice'] );
			throw new RuntimeException( 'Returned to the payment form.' );
		};
		add_filter( 'wp_redirect', $redirect, 10, 2 );

		try {
			$this->expectException( RuntimeException::class );
			$this->expectExceptionMessage( 'Returned to the payment form.' );
			do_action( 'woocommerce_before_pay_action', $order );
		} finally {
			remove_filter( 'wp_redirect', $redirect );
			wc_clear_notices();
		}
	}

	/** Check the Store API payment body independently of the classic form POST. */
	public function test_store_api_payment(): void {
		$subject = new OrderPay();
		$handler = [ 'callback' => [ Mockery::mock( CheckoutOrder::class ), 'get_response' ] ];
		$request = new WP_REST_Request( 'POST', '/wc/store/v1/checkout/42' );
		$request->set_url_params( [ 'id' => '42' ] );
		$request->set_header( 'Content-Type', 'application/json' );

		$prior = new WP_Error( 'previous_result' );
		self::assertSame( $prior, $subject->verify_store_api( $prior, $request, '', $handler ) );
		self::assertNull( $subject->verify_store_api( null, $request, '', [] ) );
		$request->set_method( 'GET' );
		self::assertNull( $subject->verify_store_api( null, $request, '', $handler ) );
		$request->set_method( 'POST' );

		$_POST = [];
		$error = $subject->verify_store_api( null, $request, '', $handler );
		self::assertInstanceOf( WP_Error::class, $error );
		self::assertSame( 'bad-signature', $error->get_error_code() );
		self::assertSame( 400, $error->get_error_data()['status'] );

		$this->prepare_payment_fields();
		$request->set_body( wp_json_encode( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$_POST = [];
		self::assertNull( $subject->verify_store_api( null, $request, '', $handler ) );

		// The provider rejects reuse of a token on another batch child.
		add_filter(
			'pre_http_request',
			static function ( $result, $args, $url ) {
				return hcaptcha()->get_verify_url() === $url ? [ 'body' => wp_json_encode( [ 'success' => false ] ) ] : $result;
			},
			PHP_INT_MAX,
			3
		);

		$second = clone $request;
		$second->set_url_params( [ 'id' => '43' ] );
		self::assertWPError( $subject->verify_store_api( null, $second, '', $handler ) );
	}

	/**
	 * Payment Plugins for Stripe's REST payment is verified, and its native follow-up redeems the proof once.
	 */
	public function test_stripe_order_pay_route(): void {
		$subject = new OrderPay();
		$order   = wc_create_order();

		// WooCommerce registers its post types once per process; a real request has done it before REST dispatch.
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp_actions']['woocommerce_after_register_post_type'] = max( 1, did_action( 'woocommerce_after_register_post_type' ) );

		$route   = '/wc-stripe/v1/order/pay';
		$request = new WP_REST_Request( 'POST', $route );
		$request->set_header( 'Content-Type', 'application/json' );

		$calls = 0;
		add_filter(
			'pre_http_request',
			static function ( $result, $args, $url ) use ( &$calls ) {
				if ( hcaptcha()->get_verify_url() !== $url ) {
					return $result;
				}

				++$calls;

				// The token is single-use: siteverify accepts it only the first time.
				return [
					'response' => [ 'code' => 200 ],
					'body'     => wp_json_encode( [ 'success' => 1 === $calls ] ),
				];
			},
			PHP_INT_MAX,
			3
		);

		// Another order key is left to the gateway, which rejects it.
		$request->set_body(
			wp_json_encode(
				[
					'order_id'  => $order->get_id(),
					'order_key' => 'wc_order_other',
				]
			)
		);
		self::assertNull( $subject->verify_store_api( null, $request, $route, [] ) );

		// A payment without the widget fields is stopped before the gateway charges the card.
		$request->set_body(
			wp_json_encode(
				[
					'order_id'  => $order->get_id(),
					'order_key' => $order->get_order_key(),
				]
			)
		);
		$error = $subject->verify_store_api( null, $request, $route, [] );
		self::assertInstanceOf( WP_Error::class, $error );
		self::assertSame( 400, $error->get_error_data()['status'] );

		// The gateway posts every field of the payment form.
		$this->prepare_payment_fields();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$fields = $_POST;
		$request->set_body(
			wp_json_encode(
				array_merge(
					$fields,
					[
						'order_id'  => $order->get_id(),
						'order_key' => $order->get_order_key(),
					]
				)
			)
		);
		$_POST = [];

		self::assertNull( $subject->verify_store_api( null, $request, $route, [] ) );
		self::assertSame( 1, $calls );

		$_POST  = $fields;
		$redeem = $this->set_method_accessibility( $subject, 'redeem_gateway_grant' );
		self::assertNull( $redeem->invoke( $subject, $order ) );
		$response = new WP_REST_Response(
			(object) [
				'complete' => false,
				'redirect' => '#confirm',
			]
		);
		self::assertSame( $response, $subject->after_payment( $response, [], $request ) );

		// The native submission after the REST payment redeems the proof instead of the spent token.
		$_POST                 = $fields;
		hcaptcha()->has_result = false;
		do_action( 'woocommerce_before_pay_action', $order );
		self::assertSame( 1, $calls );

		// A replayed submission cannot redeem the proof again.
		$redirect = static function () {
			throw new RuntimeException( 'Returned to the payment form.' );
		};
		add_filter( 'wp_redirect', $redirect );
		WC()->initialize_session();
		hcaptcha()->has_result = false;

		try {
			$this->expectException( RuntimeException::class );
			do_action( 'woocommerce_before_pay_action', $order );
		} finally {
			remove_filter( 'wp_redirect', $redirect );
			wc_clear_notices();
			self::assertSame( 2, $calls );
		}
	}

	/**
	 * The widget reset script loads with Stripe's controllers, even without the main hCaptcha script.
	 */
	public function test_stripe_reset_script(): void {
		$subject = new OrderPay();
		$subject->register_stripe_script();

		self::assertTrue( wp_script_is( 'hcaptcha-wc-order-pay', 'registered' ) );
		self::assertSame( [ 'jquery', 'wp-api-fetch', 'wp-hooks' ], wp_scripts()->registered['hcaptcha-wc-order-pay']->deps );
		self::assertSame( [ 'jquery', 'hcaptcha-wc-order-pay' ], $subject->add_stripe_script_dependency( [ 'jquery' ], 'wc-stripe-controllers' ) );
		self::assertSame(
			[ 'jquery', 'hcaptcha-wc-order-pay' ],
			$subject->add_stripe_script_dependency( [ 'jquery', 'hcaptcha-wc-order-pay' ], 'wc-stripe-controllers' )
		);
		self::assertSame( [ 'jquery' ], $subject->add_stripe_script_dependency( [ 'jquery' ], 'wc-stripe-other' ) );
		self::assertSame( [ 'hcaptcha-wc-order-pay' ], $subject->add_stripe_script_dependency( null, 'wc-stripe-controllers' ) );

		wp_register_script(
			'wc-stripe-controllers',
			'https://example.com/controllers.js',
			$subject->add_stripe_script_dependency( [ 'jquery' ], 'wc-stripe-controllers' ),
			'1.0',
			true
		);

		$scripts = wp_scripts();

		// Pages without a widget do not register the main hCaptcha script.
		$main = $scripts->registered['hcaptcha'] ?? null;

		wp_deregister_script( 'hcaptcha' );

		try {
			$scripts->all_deps( [ 'wc-stripe-controllers' ] );

			self::assertContains( 'hcaptcha-wc-order-pay', $scripts->to_do );
			self::assertContains( 'wc-stripe-controllers', $scripts->to_do );
		} finally {
			$scripts->to_do = [];

			if ( $main ) {
				$scripts->registered['hcaptcha'] = $main;
			}

			wp_deregister_script( 'wc-stripe-controllers' );
		}
	}

	/**
	 * Prepare the signed payment widget and a controlled siteverify response.
	 *
	 * @param bool $valid Whether siteverify accepts the response.
	 */
	private function prepare_payment_fields( bool $valid = true ): void {
		$this->prepare_verify_post( 'hcaptcha_wc_order_pay_nonce', 'hcaptcha_wc_order_pay', $valid );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ static::$plugin ],
				'form_id' => 'order_pay',
			]
		);
	}

	/**
	 * Stripe creates an intent from the payment form without the order ID, and the form is sent with the same response.
	 *
	 * @param string $action Request of the gateway.
	 *
	 * @return void
	 * @dataProvider dp_test_intent_without_order_id
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_intent_without_order_id( string $action ): void {
		$subject = new OrderPay();
		$order   = wc_create_order();
		$initial = $this->get_protected_property( hcaptcha(), 'loaded_classes' );
		$calls   = 0;

		$this->set_protected_property( hcaptcha(), 'loaded_classes', array_merge( $initial, [ OrderPay::class => $subject ] ) );
		$this->prepare_payment_fields();

		$_POST['stripe_order_id']     = '';
		$_POST['payment_method_type'] = 'blik';
		$_POST['payment_method']      = 'stripe_blik';

		new Checkout();
		add_filter(
			'pre_http_request',
			static function ( $result, $args, $url ) use ( &$calls ) {
				if ( hcaptcha()->get_verify_url() !== $url ) {
					return $result;
				}

				++$calls;

				return [
					'response' => [ 'code' => 200 ],
					'body'     => wp_json_encode( [ 'success' => 1 === $calls ] ),
				];
			},
			PHP_INT_MAX,
			3
		);

		try {
			do_action( $action );
			self::assertSame( 1, $calls );

			hcaptcha()->has_result = false;
			$subject->verify( $order );
			self::assertSame( 1, $calls );
			self::assertTrue( hcaptcha()->has_result );
		} finally {
			$this->set_protected_property( hcaptcha(), 'loaded_classes', $initial );
		}
	}

	/**
	 * Data provider for test_intent_without_order_id().
	 *
	 * @return array
	 */
	public function dp_test_intent_without_order_id(): array {
		return [
			'payment intent' => [ 'wc_ajax_wc_stripe_create_payment_intent' ],
			'setup intent'   => [ 'wc_ajax_wc_stripe_init_setup_intent' ],
		];
	}

	/**
	 * A successful setup can authorize one subsequent order payment.
	 */
	public function test_order_setup(): void {
		$subject = new OrderPay();
		$order   = wc_create_order();
		$GLOBALS['wp_actions']['woocommerce_after_register_post_type'] = max( 1, did_action( 'woocommerce_after_register_post_type' ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$route   = '/wc-stripe/v1/setup-intent';
		$request = new WP_REST_Request( 'POST', $route );
		$context = [
			'context'   => 'order_pay',
			'order_id'  => $order->get_id(),
			'order_key' => $order->get_order_key(),
		];
		$request->set_body_params( $context );
		self::assertWPError( $subject->verify_store_api( null, $request, $route, [] ) );

		$this->prepare_payment_fields();
		$request->set_body_params( $context + $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::assertNull( $subject->verify_store_api( null, $request, $route, [] ) );
		$response = new WP_REST_Response(
			[
				'type' => 'setup_intent',
				'id'   => 'seti_test',
			]
		);
		$subject->after_payment( $response, [], $request );

		$redeem = $this->set_method_accessibility( $subject, 'redeem_gateway_grant' );
		self::assertNotNull( $redeem->invoke( $subject, $order ) );
		self::assertNull( $redeem->invoke( $subject, $order ) );
	}

	/**
	 * Payment Plugins for Stripe can save a new card of a subscription.
	 */
	public function test_payment_method_change(): void {
		$subject = new OrderPay();
		$render  = static function () {
			ob_start();
			do_action( 'woocommerce_subscriptions_change_payment_before_submit' );

			return (string) ob_get_clean();
		};

		// Nothing verifies this form with other gateways.
		self::assertSame( '', $render() );

		wp_register_script( 'wc-stripe-controllers', 'https://example.com/controllers.js', [], '1.0', true );

		try {
			$html = $render();
		} finally {
			wp_deregister_script( 'wc-stripe-controllers' );
			wp_dequeue_script( 'hcaptcha-wc-order-pay' );
		}

		self::assertSame( 1, substr_count( $html, '<h-captcha' ) );
		self::assertSame( 1, preg_match( '/name="hcaptcha-widget-id"\s+value="([^"]+)"/', $html, $matches ) );

		// The gateway sends the fields of this widget with the new card.
		$this->prepare_verify_post( 'hcaptcha_wc_order_pay_nonce', 'hcaptcha_wc_order_pay' );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $matches[1];

		// A subscription is a WC_Order with its own key.
		$GLOBALS['wp_actions']['woocommerce_after_register_post_type'] = max( 1, did_action( 'woocommerce_after_register_post_type' ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$subscription = wc_create_order();
		$route        = '/wc-stripe/v1/setup-intent';
		$request      = new WP_REST_Request( 'POST', $route );
		$request->set_body_params(
			[
				'context'   => 'order_pay',
				'order_id'  => $subscription->get_id(),
				'order_key' => $subscription->get_order_key(),
			] + $_POST // phpcs:ignore WordPress.Security.NonceVerification.Missing
		);

		self::assertNull( $subject->verify_store_api( null, $request, $route, [] ) );
		self::assertTrue( hcaptcha()->has_result );
	}
}
