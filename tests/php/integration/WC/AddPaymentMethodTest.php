<?php
/**
 * AddPaymentMethodTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */
/** @noinspection PhpUndefinedFunctionInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\WC;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\WC\AddPaymentMethod;
use HCaptcha\WC\Checkout;
use tad\FunctionMocker\FunctionMocker;
use WC_Payment_Gateway;

/**
 * Test AddPaymentMethod class.
 *
 * @group wc
 * @group wc-add-payment-method
 */
class AddPaymentMethodTest extends WooCommerceTestCase {

	/**
	 * Test constructor and init hooks.
	 */
	public function test_constructor_and_init_hooks(): void {
		$subject = new AddPaymentMethod();

		self::assertSame(
			10,
			has_action( 'woocommerce_before_template_part', [ $subject, 'before_template_part' ] )
		);
		self::assertSame(
			10,
			has_action( 'woocommerce_after_template_part', [ $subject, 'after_template_part' ] )
		);
		self::assertSame(
			10,
			has_action( 'wp_enqueue_scripts', [ $subject, 'enqueue_styles' ] )
		);
		self::assertSame(
			10,
			has_filter( 'woocommerce_add_payment_method_form_is_valid', [ $subject, 'verify' ] )
		);
		self::assertSame(
			0,
			has_action( 'wp_ajax_create_setup_intent', [ $subject, 'verify_woopayments' ] )
		);
	}

	/**
	 * Test hCaptcha insertion into the Add Payment Method template.
	 *
	 * @noinspection PhpUndefinedClassInspection
	 */
	public function test_template_part_injection(): void {
		$hcaptcha = $this->get_hcap_form(
			[
				'action' => 'hcaptcha_wc_add_payment_method',
				'name'   => 'hcaptcha_wc_add_payment_method_nonce',
				'id'     => [
					'source'  => [ 'woocommerce/woocommerce.php' ],
					'form_id' => 'add_payment_method',
				],
			]
		);

		$gateway = new class() extends WC_Payment_Gateway {
			/**
			 * Constructor.
			 *
			 * @noinspection PhpDynamicFieldDeclarationInspection
			 */
			public function __construct() {
				$this->id      = 'test_gateway';
				$this->enabled = 'yes';
				$this->title   = 'Test gateway';
			}

			/**
			 * Whether the gateway is available.
			 *
			 * @return bool
			 * @noinspection PhpUnused
			 */
			public function is_available(): bool {
				return true;
			}
		};

		add_filter(
			'woocommerce_available_payment_gateways',
			static function ( array $gateways ) use ( $gateway ): array {
				$gateways[ $gateway->id ] = $gateway;

				return $gateways;
			}
		);

		WC()->init();
		new AddPaymentMethod();

		ob_start();

		wc_get_template( 'myaccount/form-add-payment-method.php' );

		$output = ob_get_clean();

		self::assertStringContainsString( 'id="add_payment_method"', $output );
		self::assertStringContainsString( 'Test gateway', $output );
		self::assertSame( 1, substr_count( $output, $hcaptcha ) );
		self::assertLessThan( strpos( $output, 'id="place_order"' ), strpos( $output, $hcaptcha ) );
	}

	/**
	 * An empty payment template must not request the hCaptcha API.
	 */
	public function test_no_gateway_does_not_load_captcha(): void {
		add_filter( 'woocommerce_available_payment_gateways', '__return_empty_array' );
		WC()->init();
		new AddPaymentMethod();
		hcaptcha()->form_shown = false;

		ob_start();
		wc_get_template( 'myaccount/form-add-payment-method.php' );
		$output = ob_get_clean();

		self::assertStringNotContainsString( 'id="place_order"', $output );
		self::assertStringNotContainsString( 'hcaptcha_wc_add_payment_method_nonce', $output );
		self::assertFalse( hcaptcha()->form_shown );
	}

	/**
	 * Test no injection for other templates.
	 */
	public function test_no_injection_for_other_template(): void {
		$template_name = 'myaccount/form-login.php';
		$located       = '/path/to/woocommerce/templates/myaccount/form-login.php';
		$row           = '<div class="form-row"><button type="submit" class="button">Submit</button></div>';

		$subject = new AddPaymentMethod();

		ob_start();
		$subject->before_template_part( $template_name, '', $located, [] );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $row;

		$subject->after_template_part( $template_name, '', $located, [] );

		self::assertSame( $row, ob_get_clean() );
	}

	/**
	 * Test enqueue_styles().
	 */
	public function test_enqueue_styles(): void {
		$subject = new AddPaymentMethod();

		FunctionMocker::replace( 'HCaptcha\WC\is_account_page', false );
		FunctionMocker::replace( 'HCaptcha\WC\is_wc_endpoint_url', true );

		$subject->enqueue_styles();

		self::assertFalse( wp_style_is( 'hcaptcha-wc-add-payment-method' ) );

		FunctionMocker::replace( 'HCaptcha\WC\is_account_page', true );
		FunctionMocker::replace( 'HCaptcha\WC\is_wc_endpoint_url', false );

		$subject->enqueue_styles();

		self::assertFalse( wp_style_is( 'hcaptcha-wc-add-payment-method' ) );

		FunctionMocker::replace( 'HCaptcha\WC\is_account_page', true );
		FunctionMocker::replace( 'HCaptcha\WC\is_wc_endpoint_url', true );

		$subject->enqueue_styles();

		self::assertTrue( wp_style_is( 'hcaptcha-wc-add-payment-method' ) );
		self::assertTrue( wp_script_is( 'hcaptcha-wc-order-pay' ) );
		self::assertSame( [ 'jquery', 'wp-api-fetch', 'wp-hooks' ], wp_scripts()->registered['hcaptcha-wc-order-pay']->deps );
		self::assertStringContainsString( '"formId":"add_payment_method"', wp_scripts()->registered['hcaptcha-wc-order-pay']->extra['data'] );
	}

	/**
	 * Test verify().
	 */
	public function test_verify(): void {
		$this->prepare_verify_post( 'hcaptcha_wc_add_payment_method_nonce', 'hcaptcha_wc_add_payment_method' );
		$this->prepare_widget_id();

		$subject = new AddPaymentMethod();

		WC()->init();
		wc_clear_notices();

		self::assertTrue( $subject->verify( true ) );
		self::assertSame( [], wc_get_notices() );
	}

	/**
	 * Test verify() with an already invalid form.
	 */
	public function test_verify_when_already_invalid(): void {
		$subject = new AddPaymentMethod();

		self::assertFalse( $subject->verify( false ) );
	}

	/**
	 * Test verify() not verified.
	 */
	public function test_verify_not_verified(): void {
		$expected = [
			'error' => [
				[
					'notice' => 'The hCaptcha is invalid.',
					'data'   => [],
				],
			],
		];

		$this->prepare_verify_post( 'hcaptcha_wc_add_payment_method_nonce', 'hcaptcha_wc_add_payment_method', false );
		$this->prepare_widget_id();

		$subject = new AddPaymentMethod();

		WC()->init();
		wc_clear_notices();

		self::assertFalse( $subject->verify( true ) );
		self::assertSame( $expected, wc_get_notices() );
	}

	/**
	 * Test verify() when widget id is bad.
	 */
	public function test_verify_bad_widget_id(): void {
		$expected = [
			'error' => [
				[
					'notice' => 'Bad hCaptcha signature!',
					'data'   => [],
				],
			],
		];

		$this->prepare_verify_post( 'hcaptcha_wc_add_payment_method_nonce', 'hcaptcha_wc_add_payment_method' );
		$this->prepare_widget_id(
			[
				'source'  => [ 'WordPress' ],
				'form_id' => 'add_payment_method',
			]
		);

		$subject = new AddPaymentMethod();

		WC()->init();
		wc_clear_notices();

		self::assertFalse( $subject->verify( true ) );
		self::assertSame( $expected, wc_get_notices() );
	}

	/**
	 * Prepare widget id.
	 *
	 * @param array $id The hCaptcha widget id.
	 */
	private function prepare_widget_id( array $id = [] ): void {
		$id = $id ?: [
			'source'  => [ 'woocommerce/woocommerce.php' ],
			'form_id' => 'add_payment_method',
		];

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $id );
	}

	/**
	 * The legacy checkout of WooCommerce Stripe can save a new card of a subscription.
	 */
	public function test_payment_method_change(): void {
		wp_set_current_user( self::factory()->user->create() );
		new AddPaymentMethod();

		$run = static function ( string $action ) {
			ob_start();
			do_action( $action );

			return (string) ob_get_clean();
		};

		// Nothing verifies this form with other gateways.
		self::assertSame( '', $run( 'woocommerce_subscriptions_change_payment_before_submit' ) );

		wp_deregister_script( 'hcaptcha-wc-order-pay' );
		wp_enqueue_script( 'woocommerce_stripe', 'https://example.com/stripe.js', [], '1.0', true );

		try {
			$html = $run( 'woocommerce_subscriptions_change_payment_before_submit' );

			self::assertTrue( wp_script_is( 'hcaptcha-wc-order-pay' ) );
			self::assertStringContainsString( '"formId":"order_review"', wp_scripts()->registered['hcaptcha-wc-order-pay']->extra['data'] );
		} finally {
			wp_dequeue_script( 'woocommerce_stripe' );
			wp_deregister_script( 'woocommerce_stripe' );
			wp_dequeue_script( 'hcaptcha-wc-order-pay' );
			wp_deregister_script( 'hcaptcha-wc-order-pay' );
		}

		self::assertSame( 1, substr_count( $html, '<h-captcha' ) );
		self::assertSame( 1, preg_match( '/name="hcaptcha-widget-id"\s+value="([^"]+)"/', $html, $matches ) );

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', static fn() => static function () {} );

		// The gateway does not get a card without the challenge.
		$_POST['nonce'] = wp_create_nonce( 'wc_stripe_create_si' );

		self::assertSame( 'error', json_decode( $run( 'wc_ajax_wc_stripe_create_setup_intent' ), true )['status'] );

		// The script adds the fields of this widget to the new card.
		$this->prepare_verify_post( 'hcaptcha_wc_add_payment_method_nonce', 'hcaptcha_wc_add_payment_method' );

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $matches[1];
		hcaptcha()->has_result                 = false;

		self::assertSame( '', $run( 'wc_ajax_wc_stripe_create_setup_intent' ) );
		self::assertTrue( hcaptcha()->has_result );
	}

	/** Do not let an anonymous REST request initialize an account payment method. */
	public function test_setup_intent_requires_an_account(): void {
		$subject = new AddPaymentMethod();
		$request = new \WP_REST_Request( 'POST', '/wc-stripe/v1/setup-intent/' );
		$request->set_param( 'context', 'order_pay' );
		self::assertNull( $subject->protect_setup_intent( null, [], $request ) );
		$request->set_param( 'context', 'add_payment_method' );
		$error = $subject->protect_setup_intent( null, [], $request );
		self::assertWPError( $error );
		self::assertSame( 401, $error->get_error_data()['status'] );
		wp_set_current_user( self::factory()->user->create() );
		self::assertWPError( $subject->protect_setup_intent( null, [], $request ) );
	}

	/** Authenticated setup spends one remote proof and leaves one native form submission. */
	public function test_setup_intent_proof(): void {
		wp_set_current_user( self::factory()->user->create() );
		$this->prepare_verify_post( 'hcaptcha_wc_add_payment_method_nonce', 'hcaptcha_wc_add_payment_method' );
		$this->prepare_widget_id();
		$_POST['payment_method'] = 'stripe_cc';
		$subject                 = new AddPaymentMethod();
		$request                 = new \WP_REST_Request( 'POST', '/wc-stripe/v1/setup-intent' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Test fixture.
		$request->set_body_params( $_POST + [ 'context' => 'add_payment_method' ] );
		self::assertNull( $subject->protect_setup_intent( null, [], $request ) );
		self::assertWPError( $subject->protect_setup_intent( null, [], $request ) );
		hcaptcha()->has_result = false;
		add_filter(
			'pre_http_request',
			static function () {
				return new \WP_Error( 'unexpected_remote_request' );
			},
			PHP_INT_MAX
		);
		self::assertTrue( $subject->verify( true ) );
	}

	/** All spellings matched by the REST server must receive the same preflight. */
	public function test_setup_intent_route_matching(): void {
		wp_set_current_user( self::factory()->user->create() );
		$subject = new AddPaymentMethod();
		$request = new \WP_REST_Request( 'POST', "/WC-Stripe/v1/setup-intent\n" );
		$request->set_param( 'context', 'add_payment_method' );
		$prior = new \WP_Error( 'prior' );
		self::assertSame( $prior, $subject->protect_setup_intent( $prior, [], $request ) );
		self::assertWPError( $subject->protect_setup_intent( null, [], $request ) );
		$request->set_param( 'context', 'order_pay' );
		self::assertNull( $subject->protect_setup_intent( null, [], $request ) );
		$request->set_param( 'context', 'add_payment_method' );
		$request->set_route( '/wc-stripe/v1/setup-intent/other' );
		self::assertNull( $subject->protect_setup_intent( null, [], $request ) );
	}

	/**
	 * The official Stripe filter preserves other failures and grants one account submission.
	 */
	public function test_official_stripe_confirmation(): void {
		wp_set_current_user( self::factory()->user->create() );
		$subject = new AddPaymentMethod();
		self::assertFalse( $subject->verify_stripe_confirmation( true ) );

		$this->prepare_verify_post( 'hcaptcha_wc_add_payment_method_nonce', 'hcaptcha_wc_add_payment_method' );
		$this->prepare_widget_id();
		$_POST['payment_method'] = 'stripe';

		self::assertFalse( $subject->verify_stripe_confirmation( false ) );
		self::assertTrue( $subject->verify_stripe_confirmation( true ) );
		self::assertFalse( $subject->verify_stripe_confirmation( true ) );

		hcaptcha()->has_result = false;
		add_filter(
			'pre_http_request',
			static function () {
				return new \WP_Error( 'unexpected_remote_request' );
			},
			PHP_INT_MAX
		);

		self::assertTrue( $subject->verify( true ) );
	}

	/**
	 * A non-deferred account method uses its own widget and carries one proof to the native form.
	 */
	public function test_stripe_initialization_uses_account_proof(): void {
		wp_set_current_user( self::factory()->user->create() );
		new Checkout();
		$subject = new AddPaymentMethod();
		$this->accept_response_once();
		$this->prepare_verify_post( AddPaymentMethod::NONCE, AddPaymentMethod::ACTION );
		$this->prepare_widget_id();
		$_POST['payment_method']                       = 'stripe_acss_debit';
		$_POST['woocommerce-add-payment-method-nonce'] = wp_create_nonce( 'woocommerce-add-payment-method' );
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', static fn() => static function () {} );

		ob_start();
		do_action( 'wc_ajax_wc_stripe_init_setup_intent' );
		self::assertSame( '', (string) ob_get_clean() );
		self::assertSame( 1, $this->siteverify );

		hcaptcha()->has_result = false;
		self::assertTrue( $subject->verify( true ) );
		self::assertSame( 1, $this->siteverify );
		hcaptcha()->has_result = false;
		self::assertFalse( $subject->verify( true ) );
	}

	/**
	 * The native account nonce does not make a checkout widget valid for the account form.
	 */
	public function test_stripe_initialization_rejects_checkout_identity(): void {
		wp_set_current_user( self::factory()->user->create() );
		new Checkout();
		new AddPaymentMethod();
		$this->prepare_verify_post( AddPaymentMethod::NONCE, AddPaymentMethod::ACTION );
		$this->prepare_widget_id(
			[
				'source'  => [ 'woocommerce/woocommerce.php' ],
				'form_id' => 'checkout',
			]
		);
		$_POST['woocommerce-add-payment-method-nonce'] = wp_create_nonce( 'woocommerce-add-payment-method' );
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', static fn() => static function () {} );

		ob_start();
		do_action( 'wc_ajax_wc_stripe_init_setup_intent' );
		$result = json_decode( (string) ob_get_clean(), true );
		self::assertFalse( $result['success'] );
		self::assertNotEmpty( $result['data']['error']['message'] );
	}

	/**
	 * WooPayments confirms the card with one proof, which is also good for the following form submission.
	 */
	public function test_woopayments_confirmation(): void {
		wp_set_current_user( self::factory()->user->create() );
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', static fn() => static function () {} );

		$subject = new AddPaymentMethod();
		$run     = static function () {
			ob_start();
			do_action( 'wp_ajax_create_setup_intent' );

			return json_decode( (string) ob_get_clean(), true );
		};

		// WooPayments rejects a request without its nonce.
		self::assertNull( $run() );

		$_REQUEST['_ajax_nonce'] = wp_create_nonce( 'wcpay_create_setup_intent_nonce' );
		$error                   = static function ( string $message ): array {
			return [
				'success' => false,
				'data'    => [ 'error' => [ 'message' => $message ] ],
			];
		};

		self::assertSame( $error( hcap_get_error_messages()['bad-signature'] ), $run() );

		$this->accept_response_once();
		$this->prepare_verify_post( 'hcaptcha_wc_add_payment_method_nonce', 'hcaptcha_wc_add_payment_method' );
		$this->prepare_widget_id();
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );

		hcaptcha()->has_result = false;

		self::assertNull( $run() );
		self::assertSame( 1, $this->siteverify );

		// The next card needs a new response.
		hcaptcha()->has_result = false;

		self::assertFalse( $run()['success'] );
		self::assertSame( 1, $this->siteverify );

		// Then the browser submits the form.
		$_POST['payment_method'] = 'woocommerce_payments';
		hcaptcha()->has_result   = false;

		self::assertTrue( $subject->verify( true ) );
		self::assertSame( 1, $this->siteverify );

		unset( $_REQUEST['_ajax_nonce'] );
	}
}
