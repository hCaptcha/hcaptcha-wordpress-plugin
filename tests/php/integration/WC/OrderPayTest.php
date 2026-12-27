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
use HCaptcha\WC\OrderPay;
use Mockery;
use RuntimeException;
use WC_Order;
use WP_Error;
use WP_REST_Request;

/**
 * Test the payment form and the dedicated Store API handler for existing orders.
 *
 * @group wc
 */
class OrderPayTest extends WooCommerceTestCase {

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
		self::assertSame( [ 'wp-api-fetch', 'wp-hooks' ], wp_scripts()->registered['hcaptcha-wc-order-pay']->deps );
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
}
