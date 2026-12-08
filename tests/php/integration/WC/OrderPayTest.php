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
		new OrderPay();
		$order = new WC_Order();
		$html  = wc_get_template_html(
			'checkout/form-pay.php',
			[
				'order'              => $order,
				'available_gateways' => [],
				'order_button_text'  => 'Pay for order',
			]
		);

		self::assertSame( 1, substr_count( $html, '<h-captcha' ) );
		self::assertMatchesRegularExpression( '~<form id="order_review".*?name="hcaptcha_wc_order_pay_nonce".*?<button[^>]+id="place_order".*?</form>~s', $html );

		$this->prepare_payment_fields();
		do_action( 'woocommerce_before_pay_action', $order );
		self::assertTrue( hcaptcha()->has_result );
	}

	/** A failed challenge returns the customer to the same payment form with a notice. */
	public function test_failed_payment_returns_to_order(): void {
		new OrderPay();
		$order = Mockery::mock( WC_Order::class );
		$order->shouldReceive( 'get_id' )->andReturn( 42 );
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
