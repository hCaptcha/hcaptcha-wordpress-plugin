<?php
/**
 * ButtonRenderingTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\WooCommercePayPalPayments;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\WC\WooCommerceTestCase;
use HCaptcha\WC\Checkout;
use HCaptcha\WooCommercePayPalPayments\Button;
use WC_Gateway_BACS;

/**
 * Test classic and block PayPal challenge placement and script loading.
 *
 * @group wc
 * @group paypal-payments
 */
class ButtonRenderingTest extends WooCommerceTestCase {
	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		$handles = [
			'hcaptcha-woocommerce-paypal-payments',
			'ppcp-add-payment-method',
			'wc-ppcp-sdk-v6-add-payment-method',
		];

		wp_dequeue_script( $handles );
		array_map( 'wp_deregister_script', $handles );

		parent::tearDown();
	}

	/**
	 * Classic buttons render one mandatory challenge and preserve checkout reCAPTCHA.
	 */
	public function test_classic_button_challenge(): void {
		$subject = new Button();

		$settings = [ 'enabled' => 'yes' ];
		self::assertSame( $settings, $subject->disable_recaptcha( $settings ) );
		self::assertNull( $subject->disable_recaptcha( null ) );
		ob_start();
		$subject->add_captcha();
		$output = (string) ob_get_clean();

		self::assertStringContainsString( 'name="hcaptcha_woocommerce_paypal_payments_nonce"', $output );
		self::assertStringContainsString( 'hcaptcha-woocommerce-paypal-payments', $output );
		self::assertSame( 'original', $subject->add_block_captcha( 'original' ) );
	}

	/**
	 * Block buttons render once; a protected checkout block uses its shared widget.
	 */
	public function test_block_challenge_and_shared_checkout(): void {
		$subject = new Button();
		$output  = $subject->add_checkout_block_captcha( 'block' );

		self::assertStringContainsString( 'name="hcaptcha_woocommerce_paypal_payments_nonce"', $output );
		self::assertSame( 'block', $subject->add_block_captcha( 'block' ) );
		hcaptcha()->settings()->set( 'woocommerce_status', [ 'checkout' ] );
		$shared = new Button();

		self::assertSame( 'block', $shared->add_checkout_block_captcha( 'block' ) );
		self::assertSame( 'block', $shared->add_block_captcha( 'block' ) );
		self::assertSame( [ 'id' => [] ], $shared->require_checkout_challenge( [ 'id' => [] ] ) );
		self::assertSame(
			[
				'id'        => [
					'source'  => HCaptcha::get_class_source( Checkout::class ),
					'form_id' => 'checkout',
				],
				'mandatory' => true,
			],
			$shared->require_checkout_challenge(
				[
					'id' => [
						'source'  => HCaptcha::get_class_source( Checkout::class ),
						'form_id' => 'checkout',
					],
				]
			)
		);
	}

	/**
	 * SDK v6 renders directly into these mount points without the v5 actions.
	 */
	public function test_sdk_six_surfaces(): void {
		$subject = new Button();
		$button  = '<div class="ppc-button-wrapper"><div id="ppc-button-ppcp-gateway-v6"></div></div>';
		$mini    = '<p class="woocommerce-mini-cart__buttons buttons"><span id="ppc-button-minicart-v6"></span></p>';
		$nonce   = 'name="hcaptcha_woocommerce_paypal_payments_nonce"';

		$surfaces = [
			'single_product'             => $button,
			'proceed_to_checkout_button' => $button,
			'mini_cart_button'           => $mini,
		];

		foreach ( $surfaces as $key => $markup ) {
			$hook = apply_filters( 'woocommerce_paypal_payments_' . $key . '_renderer_hook', 'test_' . $key );
			add_action(
				$hook,
				static function () use ( $markup ): void {
					echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SDK fixture.
				}
			);
			ob_start();
			do_action( $hook );
			self::assertSame( 1, substr_count( ob_get_clean(), $nonce ) );
		}

		$hook  = 'render_block_woocommerce-paypal-payments/mini-cart-smart-buttons';
		$block = apply_filters( $hook, $mini );
		self::assertSame( 1, substr_count( $block, $nonce ) );
		self::assertSame( $block, $subject->sdk_buttons( $block ) );
		self::assertSame( '', $subject->sdk_buttons( '' ) );
		self::assertSame( '', $subject->sdk_buttons( null ) );
		self::assertSame( '', $subject->watch_button_hook( null ) );
		self::assertSame( '<div id="ppc-button"></div>', $subject->sdk_buttons( '<div id="ppc-button"></div>' ) );
	}

	/**
	 * With SDK v6, PayPal at the classic checkout needs its own challenge when the checkout is not protected.
	 *
	 * @param string $content  Output of PayPal Payments.
	 * @param bool   $cards    PayPal accepts cards.
	 * @param bool   $checkout The checkout is protected.
	 * @param int    $expected Expected number of PayPal widgets.
	 *
	 * @dataProvider dp_test_sdk_six_checkout
	 */
	public function test_sdk_six_checkout( string $content, bool $cards, bool $checkout, int $expected ): void {
		$nonce = 'name="hcaptcha_woocommerce_paypal_payments_nonce"';

		add_filter( 'woocommerce_is_checkout', '__return_true' );
		add_filter(
			'woocommerce_available_payment_gateways',
			static function () use ( $cards ): array {
				return $cards ? [ 'ppcp-credit-card-gateway' => new WC_Gateway_BACS() ] : [];
			}
		);
		hcaptcha()->settings()->set( 'woocommerce_status', $checkout ? [ 'checkout' ] : [] );

		new Button();

		// SDK v6 asks for the hook twice.
		foreach ( [ 1, 2 ] as $ignored ) {
			$hook = apply_filters( 'woocommerce_paypal_payments_checkout_button_renderer_hook', 'test_checkout' );
		}

		add_action(
			$hook,
			static function () use ( $content ): void {
				if ( false !== strpos( $content, 'id="ppc-button-ppcp-gateway"' ) ) {
					do_action( 'ppcp_start_button_wrapper_ppcp_gateway' );
				}

				echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SDK fixture.
			}
		);

		ob_start();
		do_action( $hook );
		$output = (string) ob_get_clean();

		self::assertSame( $expected, substr_count( $output, $nonce ) );

		if ( '' === $content ) {
			return;
		}

		// The widget is above the button.
		$button = strpos( $output, 'id="ppc-button-ppcp-gateway' );

		self::assertIsInt( $button );
		self::assertLessThan( $button, (int) strpos( $output, $nonce ) );
	}

	/**
	 * Data provider for test_sdk_six_checkout().
	 *
	 * @return array
	 */
	public function dp_test_sdk_six_checkout(): array {
		$v5 = '<div id="ppc-button-ppcp-gateway"></div>';
		$v6 = '<div class="ppc-button-wrapper"><div id="ppc-button-ppcp-gateway-v6"></div></div>';

		return [
			'SDK v6 button'                       => [ $v6, false, false, 1 ],
			'SDK v6 button and cards'             => [ $v6, true, false, 1 ],
			'SDK v6 cards'                        => [ '', true, false, 1 ],
			'No PayPal method'                    => [ '', false, false, 0 ],
			'SDK v5 button and cards'             => [ $v5, true, false, 1 ],
			'SDK v6 button at protected checkout' => [ $v6, true, true, 0 ],
			'SDK v6 cards at protected checkout'  => [ '', true, true, 0 ],
		];
	}

	/**
	 * A form that saves a payment method has one challenge for the request of PayPal.
	 *
	 * @param string $hook     Hook of the form.
	 * @param string $script   Script of PayPal Payments.
	 * @param bool   $cards    PayPal accepts cards.
	 * @param array  $status   Protected WooCommerce forms.
	 * @param int    $expected Expected number of PayPal widgets.
	 *
	 * @dataProvider dp_test_saving_forms
	 */
	public function test_saving_forms( string $hook, string $script, bool $cards, array $status, int $expected ): void {
		$is_saving = '' !== $script;

		if ( $is_saving ) {
			wp_register_script( $script, '/paypal.js', [], '1', true );
			wp_enqueue_script( $script );
		}

		add_filter(
			'woocommerce_available_payment_gateways',
			static function () use ( $cards ): array {
				return $cards ? [ 'ppcp-credit-card-gateway' => new WC_Gateway_BACS() ] : [];
			}
		);
		hcaptcha()->settings()->set( 'woocommerce_status', $status );

		$subject = new Button();

		ob_start();
		do_action( $hook );
		$output = (string) ob_get_clean();

		self::assertSame( $expected, substr_count( $output, 'name="hcaptcha_woocommerce_paypal_payments_nonce"' ) );

		// The script passes the fields of any widget to PayPal, and it depends on the main script.
		self::assertSame( $is_saving, $subject->print_hcaptcha_scripts( false ) );
		$subject->enqueue_scripts();
		self::assertSame( $is_saving, wp_script_is( 'hcaptcha-woocommerce-paypal-payments' ) );
	}

	/**
	 * Data provider for test_saving_forms().
	 *
	 * @return array
	 */
	public function dp_test_saving_forms(): array {
		$account      = 'woocommerce_add_payment_method_form_bottom';
		$subscription = 'woocommerce_subscriptions_change_payment_before_submit';
		$v5           = 'ppcp-add-payment-method';
		$v6           = 'wc-ppcp-sdk-v6-add-payment-method';

		return [
			'Account, SDK v5'                       => [ $account, $v5, false, [], 1 ],
			'Account, SDK v6'                       => [ $account, $v6, true, [ 'checkout' ], 1 ],
			'Account with the widget of the form'   => [ $account, $v6, true, [ 'add_payment_method' ], 0 ],
			'Account, PayPal saves nothing'         => [ $account, '', true, [], 0 ],
			'Subscription, SDK v5'                  => [ $subscription, $v5, true, [], 1 ],
			'Subscription, SDK v6'                  => [ $subscription, $v6, true, [ 'add_payment_method' ], 1 ],
			'Subscription, PayPal accepts no cards' => [ $subscription, $v6, false, [], 0 ],
			'Subscription, PayPal saves nothing'    => [ $subscription, '', true, [], 0 ],
		];
	}

	/**
	 * Classic checkout uses the shared checkout challenge instead of another button widget.
	 */
	public function test_classic_checkout_reuses_shared_challenge(): void {
		add_filter( 'woocommerce_is_checkout', '__return_true' );
		hcaptcha()->settings()->set( 'woocommerce_status', [ 'checkout' ] );
		$subject = new Button();

		ob_start();
		$subject->add_captcha();
		self::assertSame( '', ob_get_clean() );
		self::assertSame( 'block', $subject->add_block_captcha( 'block' ) );
	}

	/**
	 * Queue the early helper and the module only when PayPal or its challenge is present.
	 *
	 * @noinspection HtmlUnknownTarget
	 */
	public function test_scripts_and_styles(): void {
		$subject = new Button();
		$subject->enqueue_scripts();
		self::assertFalse( wp_script_is( 'hcaptcha-woocommerce-paypal-payments' ) );
		$subject->enqueue_early_scripts();
		self::assertTrue( wp_script_is( 'hcaptcha-woocommerce-paypal-payments-early' ) );
		self::assertFalse( $subject->print_hcaptcha_scripts( false ) );
		wp_register_script( 'ppcp-smart-button', '/paypal-button.js', [], '1', true );
		wp_enqueue_script( 'ppcp-smart-button' );
		self::assertTrue( $subject->print_hcaptcha_scripts( false ) );
		$subject->enqueue_scripts();
		self::assertTrue( wp_script_is( 'hcaptcha-woocommerce-paypal-payments' ) );
		self::assertContains( 'ppcp-smart-button', wp_scripts()->registered['hcaptcha-woocommerce-paypal-payments']->deps );
		self::assertContains( 'hcaptcha', wp_scripts()->registered['hcaptcha-woocommerce-paypal-payments']->deps );
		// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Test fixture.
		$tag = '<script src="paypal.js"></script>';
		self::assertSame( $tag, $subject->add_type_module( $tag, 'other', 'paypal.js' ) );
		self::assertStringContainsString( 'type="module"', $subject->add_type_module( $tag, 'hcaptcha-woocommerce-paypal-payments', 'paypal.js' ) );
		ob_start();
		$subject->print_inline_styles();
		self::assertStringContainsString( '.hcaptcha-woocommerce-paypal-payments .h-captcha', ob_get_clean() );
	}

	/**
	 * Checkout requests use the shared verifier; disabled protection claims no request.
	 */
	public function test_verification_context_selection(): void {
		$subject = new Button();
		hcaptcha()->settings()->set( 'paypal_payments_status', [] );
		hcaptcha()->settings()->set( 'woocommerce_status', [] );
		$method = $this->set_method_accessibility( $subject, 'get_verification_entry' );

		self::assertSame( [], $method->invoke( $subject, [ 'context' => 'checkout' ] ) );
		ob_start();
		$subject->verify();
		self::assertSame( '', ob_get_clean() );

		hcaptcha()->settings()->set( 'woocommerce_status', [ 'checkout' ] );
		self::assertSame(
			[
				'nonce'  => Checkout::NONCE,
				'action' => Checkout::ACTION,
			],
			$method->invoke( $subject, [ 'context' => 'checkout' ] )
		);
	}
}
