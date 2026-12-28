<?php
/**
 * CheckoutRenderingTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\EasyDigitalDownloads;

use EDD\Blocks\Checkout\Elements\PurchaseForm;
use EDD\Elementor\Checkout\FormLayer;
use HCaptcha\EasyDigitalDownloads\Checkout;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use WPDieException;

/**
 * Test hCaptcha in the native EDD checkout forms.
 *
 * @group easy-digital-downloads
 * @group easy-digital-downloads-checkout
 */
class CheckoutRenderingTest extends HCaptchaPluginWPTestCase {

	/**
	 * Native plugin entry file.
	 *
	 * @var string
	 */
	protected static $plugin = 'easy-digital-downloads/easy-digital-downloads.php';

	/**
	 * Replay EDD's deferred bootstrap after test setup.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [ 'plugins_loaded' ];

	/**
	 * Restore plugin callbacks after WordPress resets test hooks.
	 *
	 * @var bool
	 */
	protected static bool $force_plugin_load_hooks = true;

	/**
	 * Tear down the test.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function tearDown(): void {
		edd_empty_cart();

		parent::tearDown();
	}

	/**
	 * The purchase fields and one widget are on the page when no gateway selection is needed.
	 *
	 * @param callable $render Form renderer.
	 *
	 * @dataProvider dp_test_checkout_forms
	 */
	public function test_one_gateway( callable $render ): void {
		add_filter( 'edd_show_gateways', '__return_false' );

		$output = $this->render_checkout( $render );

		self::assertSame( 1, substr_count( $output, '<h-captcha' ) );
		self::assertSame( 1, substr_count( $output, 'name="hcap_hp_sig"' ) );
		self::assertLessThan( strpos( $output, 'id="edd-purchase-button"' ), strpos( $output, '<h-captcha' ) );
	}

	/**
	 * The purchase fields with the widget come later via AJAX, but the page must have the scripts.
	 *
	 * @param callable $render Form renderer.
	 *
	 * @dataProvider dp_test_checkout_forms
	 */
	public function test_gateway_selection( callable $render ): void {
		add_filter( 'edd_show_gateways', '__return_true' );
		$this->set_edd_options( [ 'gateways' => [ 'manual' => 1 ] ] );

		self::assertStringNotContainsString( '<h-captcha', $this->render_checkout( $render ) );

		ob_start();
		do_action( 'edd_purchase_form' );

		self::assertSame( 1, substr_count( (string) ob_get_clean(), '<h-captcha' ) );
	}

	/**
	 * The Stripe Buy Now modal gets its purchase form via AJAX on any page with a purchase link.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_buy_now(): void {
		$download_id = $this->prepare_download();
		$output      = $this->render_checkout(
			static function () use ( $download_id ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo edd_get_purchase_link(
					[
						'download_id' => $download_id,
						'direct'      => true,
					]
				);
			}
		);

		self::assertStringContainsString( 'edds-buy-now', $output );
		self::assertStringNotContainsString( '<h-captcha', $output );

		$_POST = [
			'download_id' => $download_id,
			'quantity'    => 1,
			'nonce'       => wp_create_nonce( 'edd-add-to-cart-' . $download_id ),
		];

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return '__return_null';
			}
		);

		ob_start();
		do_action( 'wp_ajax_nopriv_edds_add_to_cart' );
		$form = json_decode( (string) ob_get_clean(), true )['data']['checkout'];

		self::assertStringContainsString( 'name="edds-gateway" value="buy-now"', $form );
		self::assertSame( 1, substr_count( $form, '<h-captcha' ) );
		self::assertSame( 1, substr_count( $form, 'name="hcap_hp_sig"' ) );
		self::assertLessThan( strpos( $form, 'id="edd-purchase-button"' ), strpos( $form, '<h-captcha' ) );
	}

	/**
	 * The Apple Pay and Google Pay button of a purchase link has its own widget, which the buyer can solve in advance.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_wallet_in_purchase_link(): void {
		$download_id = $this->prepare_download();

		hcaptcha()->settings()->set( 'size', 'invisible' );
		hcaptcha()->settings()->set( 'force', 'on' );
		$this->enable_wallets();

		$output = $this->render_checkout(
			static function () use ( $download_id ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo edd_get_purchase_link( [ 'download_id' => $download_id ] );
			}
		);

		self::assertSame( 1, substr_count( $output, 'edds-prb--download' ) );
		self::assertSame( 1, substr_count( $output, '<h-captcha' ) );
		self::assertSame( 1, substr_count( $output, 'name="hcap_hp_sig"' ) );
		self::assertStringContainsString( 'data-size="normal"', $output );
		self::assertStringContainsString( 'data-force="false"', $output );
		self::assertLessThan( strpos( $output, 'edds-prb--download' ), strpos( $output, '<h-captcha' ) );

		$output = edd_get_purchase_link(
			[
				'download_id'     => $download_id,
				'payment-request' => false,
			]
		);

		self::assertStringNotContainsString( 'edds-prb--download', $output );
		self::assertStringNotContainsString( '<h-captcha', $output );
	}

	/**
	 * A purchase link which sends the buyer right to the gateway has its own widget.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_direct_purchase_link(): void {
		$args = [
			'download_id' => $this->prepare_download(),
			'direct'      => true,
		];
		$link = static function () use ( $args ) {
			echo edd_get_purchase_link( $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		};

		hcaptcha()->settings()->set( 'size', 'invisible' );
		$this->set_edd_options( [ 'gateways' => [ 'paypal_commerce' => 1 ] ] );

		$output = $this->render_checkout( $link );

		self::assertStringContainsString( 'edd-paypal-checkout-buy-now', $output );
		self::assertStringContainsString( 'value="straight_to_gateway"', $output );
		self::assertSame( 1, substr_count( $output, '<h-captcha' ) );
		self::assertSame( 1, substr_count( $output, 'name="hcap_hp_sig"' ) );
		self::assertStringContainsString( 'data-size="normal"', $output );
		// The PayPal script replaces everything in this wrapper.
		self::assertLessThan( strpos( $output, 'edd_purchase_submit_wrapper' ), strpos( $output, '<h-captcha' ) );

		self::assertStringNotContainsString( '<h-captcha', edd_get_purchase_link( array_merge( $args, [ 'direct' => false ] ) ) );

		update_post_meta( $args['download_id'], 'edd_price', '0.00' );
		$output = edd_get_purchase_link( $args );

		self::assertStringContainsString( 'value="add_to_cart"', $output );
		self::assertStringNotContainsString( '<h-captcha', $output );
	}

	/**
	 * A click on a PayPal or wallet button cannot start the challenge, so the buyer has to see the widget.
	 *
	 * @param string $gateway     Payment gateway.
	 * @param bool   $free        Whether the cart is free.
	 * @param bool   $has_wallets Whether EDD replaces the purchase button.
	 *
	 * @dataProvider dp_test_widget_with_wallets
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_widget_with_wallets( string $gateway, bool $free, bool $has_wallets ): void {
		edd_add_to_cart( $this->prepare_download() );

		hcaptcha()->settings()->set( 'size', 'invisible' );
		hcaptcha()->settings()->set( 'force', 'on' );

		if ( 'stripe-prb' === $gateway ) {
			$this->enable_wallets();
		} else {
			$this->set_edd_options( [ 'gateways' => [ $gateway => 1 ] ] );
		}

		if ( $free ) {
			add_filter( 'edd_get_cart_total', '__return_zero' );
		}

		$output = $this->render_checkout(
			function () use ( $gateway ) {
				$this->load_gateway( $gateway );
			}
		);

		self::assertSame( $has_wallets ? 0 : 1, substr_count( $output, 'id="edd-purchase-button"' ) );
		self::assertSame( 1, substr_count( $output, '<h-captcha' ) );
		self::assertStringContainsString( $has_wallets ? 'data-size="normal"' : 'data-size="invisible"', $output );
		self::assertStringContainsString( $has_wallets ? 'data-force="false"' : 'data-force="true"', $output );
	}

	/**
	 * Data provider for test_widget_with_wallets().
	 *
	 * @return array
	 */
	public function dp_test_widget_with_wallets(): array {
		return [
			'card fields'               => [ 'stripe', false, false ],
			'PayPal'                    => [ 'paypal_commerce', false, true ],
			'PayPal with a full rebate' => [ 'paypal_commerce', true, false ],
			'Express Checkout'          => [ 'stripe-prb', false, true ],
		];
	}

	/**
	 * A purchase link that adds to the cart does not need the hCaptcha scripts.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_add_to_cart_link(): void {
		$download_id = $this->prepare_download();

		hcaptcha()->form_shown = false;

		new Checkout();

		self::assertStringNotContainsString( 'edds-buy-now', edd_get_purchase_link( [ 'download_id' => $download_id ] ) );
		self::assertFalse( hcaptcha()->form_shown );
	}

	/**
	 * Data provider for checkout forms.
	 *
	 * @return array
	 */
	public function dp_test_checkout_forms(): array {
		return [
			'classic'   => [
				static function () {
					// The classic form is not rendered with an empty cart.
					do_action( edd_show_gateways() ? 'edd_payment_mode_select' : 'edd_purchase_form' );
					do_action( 'edd_checkout_form_bottom' );
				},
			],
			'block'     => [
				static function () {
					PurchaseForm::render( [ 'show_discount_form' => true ] );
				},
			],
			'Elementor' => [
				static function () {
					if ( ! class_exists( FormLayer::class ) ) {
						self::markTestSkipped( 'EDD before 3.7 renders the block in the Elementor widget.' );
					}

					if ( ! edd_show_gateways() ) {
						do_action( 'edd_purchase_form' );
					}

					FormLayer::render_form_bottom();
				},
			],
		];
	}

	/**
	 * Create a download in a shop with the only Stripe gateway, which is the requirement of Buy Now.
	 *
	 * @return int
	 */
	private function prepare_download(): int {
		$this->set_edd_options(
			[
				'purchase_page' => self::factory()->post->create( [ 'post_type' => 'page' ] ),
				'gateways'      => [ 'stripe' => 1 ],
			]
		);

		$download_id = self::factory()->post->create( [ 'post_type' => 'download' ] );

		update_post_meta( $download_id, 'edd_price', '10.00' );

		return $download_id;
	}

	/**
	 * Enable Apple Pay and Google Pay of the Stripe gateway.
	 *
	 * @return void
	 */
	private function enable_wallets(): void {
		// EDD loads this module at start, and only with the card fields.
		require_once constant( 'EDDS_PLUGIN_DIR' ) . '/includes/payment-methods/payment-request/index.php';

		add_action( 'edd_purchase_link_top', 'edds_prb_purchase_link', 20, 2 );
		add_action( 'edd_purchase_form_before_submit', 'edds_prb_shim_active_gateways' );
		add_action( 'wp_ajax_nopriv_edd_load_gateway', 'edds_prb_load_gateway', 5 );

		$this->set_edd_options(
			[
				'stripe_elements_mode' => 'card-elements',
				'stripe_prb'           => [
					'single'   => 1,
					'archive'  => 1,
					'checkout' => 1,
				],
			]
		);
	}

	/**
	 * Load the purchase fields of a gateway as EDD does it via AJAX.
	 *
	 * @param string $gateway Payment gateway.
	 *
	 * @return void
	 */
	private function load_gateway( string $gateway ): void {
		$_POST = [
			'edd_payment_mode' => $gateway,
			'nonce'            => wp_create_nonce( 'edd-gateway-selected-' . $gateway ),
		];

		// EDD exits right after this action.
		add_action(
			'edd_purchase_form',
			static function () {
				throw new WPDieException();
			},
			PHP_INT_MAX
		);

		$actions = $GLOBALS['wp_current_filter'];

		try {
			do_action( 'wp_ajax_nopriv_edd_load_gateway' );
			self::fail( 'The purchase fields are not loaded.' );
		} catch ( WPDieException $e ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$GLOBALS['wp_current_filter'] = $actions;
		}
	}

	/**
	 * Set EDD options.
	 *
	 * @param array $options Options.
	 *
	 * @return void
	 */
	private function set_edd_options( array $options ): void {
		foreach ( $options as $name => $value ) {
			add_filter(
				'edd_get_option_' . $name,
				static function () use ( $value ) {
					return $value;
				}
			);
		}
	}

	/**
	 * Render the checkout form and check that its scripts are loaded.
	 *
	 * @param callable $render Form renderer.
	 *
	 * @return string
	 */
	private function render_checkout( callable $render ): string {
		hcaptcha()->settings()->set( 'honeypot', 'on' );
		hcaptcha()->form_shown = false;
		wp_dequeue_script( 'hcaptcha-easy-digital-downloads' );

		new Checkout();

		ob_start();
		$render();
		$output = (string) ob_get_clean();

		self::assertTrue( hcaptcha()->form_shown );
		self::assertTrue( wp_script_is( 'hcaptcha-easy-digital-downloads' ) );

		return $output;
	}
}
