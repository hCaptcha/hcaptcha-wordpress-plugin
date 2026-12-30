<?php
/**
 * The Checkout class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\WC;

use Automattic\WooCommerce\StoreApi\Routes\V1\Checkout as StoreApiCheckout;
use Exception;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use WP_Error;
use WP_HTTP_Response;
use WP_REST_Request;
use WP_REST_Response;
use WP_Block;

/**
 * Class Checkout
 */
class Checkout {

	/**
	 * Nonce action.
	 */
	public const ACTION = 'hcaptcha_wc_checkout';

	/**
	 * Nonce name.
	 */
	public const NONCE = 'hcaptcha_wc_checkout_nonce';

	/**
	 * Script handle.
	 */
	private const HANDLE = 'hcaptcha-wc-checkout';

	/**
	 * Block script handle.
	 */
	private const BLOCK_HANDLE = 'hcaptcha-wc-block-checkout';

	/**
	 * Stripe express checkout script handle.
	 */
	private const STRIPE_EXPRESS_HANDLE = 'hcaptcha-wc-stripe-express';

	/** Stripe checkout initialization script. */
	private const STRIPE_REQUEST_HANDLE = 'hcaptcha-wc-stripe-request';

	/**
	 * Grant for the checkout that follows saving of a PayPal payment method.
	 */
	private const PAYPAL_GRANT = 'checkout-paypal:';

	/**
	 * Grant for the order that follows an intent, which Stripe needs to show some payment methods.
	 */
	private const STRIPE_GRANT = 'checkout-stripe:';

	/**
	 * Marks a checkout form that already contains the stable Stripe banner challenge.
	 */
	private const STRIPE_BANNER_MARKER = 'hcaptcha_wc_stripe_banner_present';

	/**
	 * The hCaptcha was added.
	 *
	 * @var bool
	 */
	private bool $captcha_added = false;

	/**
	 * The block hCaptcha was added.
	 *
	 * @var bool
	 */
	private bool $block_captcha_added = false;

	/**
	 * Proofs consumed by separate Store API checkouts in the current request.
	 *
	 * @var array<string, bool>
	 */
	private array $checkout_proofs = [];

	/**
	 * Whether Stripe rendered product express buttons in the current form.
	 *
	 * @var bool
	 */
	private bool $stripe_product_buttons_rendered = false;

	/**
	 * Whether Stripe rendered mini-cart express buttons in the current cart.
	 *
	 * @var bool
	 */
	private bool $stripe_minicart_buttons_rendered = false;

	/**
	 * Whether Stripe rendered the checkout express banner in this request.
	 *
	 * @var bool
	 */
	private bool $stripe_checkout_banner_rendered = false;

	/**
	 * Whether the stable checkout banner challenge was added.
	 *
	 * @var bool
	 */
	private bool $stripe_checkout_banner_captcha_added = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->init_hooks();
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		add_action( 'woocommerce_review_order_before_submit', [ $this, 'add_captcha' ] );
		add_action( 'woocommerce_checkout_before_customer_details', [ $this, 'add_stripe_checkout_banner_captcha' ], 20 );
		add_filter( 'render_block', [ $this, 'add_block_captcha' ], 10, 3 );
		add_action( 'woocommerce_checkout_process', [ $this, 'verify' ] );
		add_action( 'woocommerce_pay_order_before_submit', [ $this, 'add_order_payment_captcha' ] );
		add_action( 'wc_ajax_wc_stripe_create_checkout_session', [ $this, 'verify_stripe_creation' ], 0 );
		add_action( 'wc_ajax_wc_stripe_create_payment_intent', [ $this, 'verify_stripe_creation' ], 0 );
		add_action( 'wc_ajax_wc_stripe_init_setup_intent', [ $this, 'verify_stripe_creation' ], 0 );
		add_action( 'wc_stripe_rest_process_checkout', [ $this, 'verify_stripe_rest_checkout' ], 0 );

		// With Adaptive Pricing, Stripe gives the secret of a payment session to the browser before hCaptcha is solved.
		add_filter( 'wc_stripe_is_adaptive_pricing_supported', '__return_false' );
		add_filter( 'wc_stripe_adaptive_pricing_is_available', '__return_false' );

		add_action( 'wc_stripe_product_before_payment_methods', [ $this, 'mark_stripe_product_buttons' ] );
		add_action( 'woocommerce_after_add_to_cart_form', [ $this, 'add_stripe_product_captcha' ] );
		add_action( 'wc_stripe_cart_before_payment_methods', [ $this, 'add_stripe_cart_captcha' ] );
		add_action( 'woocommerce_proceed_to_checkout', [ $this, 'add_stripe_gateway_cart_captcha' ], 40 );
		add_action( 'wc_stripe_minicart_before_payment_methods', [ $this, 'mark_stripe_minicart_buttons' ] );
		add_action( 'woocommerce_widget_shopping_cart_after_buttons', [ $this, 'add_stripe_minicart_captcha' ] );
		add_filter( 'render_block_woocommerce/mini-cart-footer-block', [ $this, 'stripe_minicart_block' ], 101 );
		add_filter( 'wc_stripe_express_checkout_skeleton', [ $this, 'mark_stripe_checkout_banner' ], 10, 2 );
		add_filter( 'wc_stripe_script_dependencies', [ $this, 'add_stripe_script_dependency' ], 10, 2 );
		add_filter( 'hcap_print_hcaptcha_scripts', [ $this, 'needs_stripe_minicart_scripts' ], 0 );
		add_action( 'init', [ $this, 'register_stripe_express_script' ], 0 );
		add_filter( 'rest_request_before_callbacks', [ $this, 'verify_block' ], 10, 3 );
		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
		add_filter( 'script_loader_tag', [ $this, 'add_type_module' ], 10, 3 );
	}

	/**
	 * Add captcha.
	 *
	 * @return void
	 */
	public function add_captcha(): void {
		if ( $this->stripe_checkout_banner_captcha_added || $this->has_stripe_banner_on_checkout_fragment() ) {
			return;
		}

		$this->display_checkout_captcha( false );
	}

	/**
	 * Place the single visible banner challenge outside AJAX-replaced fragments.
	 *
	 * @return void
	 */
	public function add_stripe_checkout_banner_captcha(): void {
		$gateway = $this->enqueue_stripe_gateway_bridge();

		if ( $this->stripe_checkout_banner_captcha_added || ( ! $gateway && ! $this->stripe_checkout_banner_rendered ) ) {
			return;
		}

		$this->stripe_checkout_banner_captcha_added = true;
		$this->display_checkout_captcha( true );
	}

	/**
	 * Render the checkout widget once at its selected form location.
	 *
	 * @param bool $visible Force a normal visible challenge for express buttons.
	 *
	 * @return void
	 */
	private function display_checkout_captcha( bool $visible ): void {
		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_expected_id(),
		];

		if ( $visible ) {
			$args['size']  = 'normal';
			$args['force'] = false;
		}

		echo '<div class="hcaptcha-wc-checkout-proof">';
		HCaptcha::form_display( $args );

		if ( $visible ) {
			printf( '<input type="hidden" name="%s" value="1">', esc_attr( self::STRIPE_BANNER_MARKER ) );
		}

		echo '</div>';

		$this->captcha_added = true;
	}

	/**
	 * Observe the native Stripe banner render without changing its skeleton setting.
	 *
	 * Stripe applies this filter only after finding available express gateways.
	 *
	 * @param bool|mixed $enabled Whether Stripe's skeleton is enabled.
	 * @param string     $context Stripe express surface.
	 *
	 * @return bool
	 */
	public function mark_stripe_checkout_banner( $enabled, string $context = '' ): bool {
		$enabled = (bool) $enabled;

		if ( 'express_checkout' === $context ) {
			$this->stripe_checkout_banner_rendered = true;
		}

		return $enabled;
	}

	/**
	 * Detect the stable banner challenge during a WooCommerce payment refresh.
	 *
	 * The refresh renders only the payment fragment. Its serialized checkout form
	 * includes the marker only when the banner widget was actually rendered.
	 *
	 * @return bool
	 */
	private function has_stripe_banner_on_checkout_fragment(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WooCommerce verifies the refresh nonce; this marker only selects the widget's display location.
		$serialized_post_data = wp_unslash( $_POST['post_data'] ?? null );

		if (
			! is_string( $serialized_post_data ) ||
			! wp_doing_ajax() ||
			! did_action( 'woocommerce_checkout_update_order_review' )
		) {
			return false;
		}

		wp_parse_str( $serialized_post_data, $post_data );

		return is_array( $post_data ) &&
			'1' === ( $post_data[ self::STRIPE_BANNER_MARKER ] ?? null );
	}

	/**
	 * Record that the native Stripe product template rendered express buttons.
	 *
	 * @return void
	 */
	public function mark_stripe_product_buttons(): void {
		$this->stripe_product_buttons_rendered = true;
	}

	/**
	 * Render a visible challenge after the product add-to-cart form.
	 *
	 * @return void
	 */
	public function add_stripe_product_captcha(): void {
		$gateway = $this->enqueue_stripe_gateway_bridge();

		if ( ! $gateway && ! $this->stripe_product_buttons_rendered ) {
			return;
		}

		$this->display_stripe_express_captcha( 'product', ! $this->stripe_product_buttons_rendered );
		$this->stripe_product_buttons_rendered = false;
	}

	/**
	 * Render a visible challenge before native Stripe cart express buttons.
	 *
	 * @return void
	 */
	public function add_stripe_cart_captcha(): void {
		$this->display_stripe_express_captcha( 'cart' );
	}

	/**
	 * WooCommerce Stripe Gateway uses the classic cart hook instead of the Payment Plugins template.
	 *
	 * @return void
	 */
	public function add_stripe_gateway_cart_captcha(): void {
		if ( $this->enqueue_stripe_gateway_bridge() && ! did_action( 'wc_stripe_cart_before_payment_methods' ) ) {
			$this->display_stripe_express_captcha( 'cart', true );
		}
	}

	/**
	 * Load the shared bridge when WooCommerce Stripe Gateway loads its Express Checkout Element.
	 *
	 * @return bool
	 */
	private function enqueue_stripe_gateway_bridge(): bool {
		if ( ! wp_script_is( 'wc_stripe_express_checkout' ) ) {
			return false;
		}

		wp_enqueue_script( self::STRIPE_EXPRESS_HANDLE );

		return true;
	}

	/**
	 * Record that the native Stripe mini-cart template rendered express buttons.
	 *
	 * @return void
	 */
	public function mark_stripe_minicart_buttons(): void {
		$this->stripe_minicart_buttons_rendered = true;
	}

	/**
	 * Render a visible challenge after the mini-cart button paragraph.
	 *
	 * @return void
	 */
	public function add_stripe_minicart_captcha(): void {
		if ( ! $this->stripe_minicart_buttons_rendered ) {
			return;
		}

		$this->stripe_minicart_buttons_rendered = false;
		$this->display_stripe_express_captcha( 'minicart' );
	}

	/**
	 * Stripe inserts the wallet container at priority 100.
	 *
	 * @param mixed $content Mini-cart footer HTML.
	 *
	 * @return string
	 */
	public function stripe_minicart_block( $content ): string {
		$content = (string) $content;
		$start   = strpos( $content, 'class="wc-stripe-mini-cart-express"' );
		if ( false === $start || false !== strpos( $content, 'hcaptcha-wc-stripe-express-proof' ) ) {
			return $content;
		}

		$end = strpos( $content, '</div>', $start );
		if ( false === $end ) {
			return $content;
		}

		ob_start();
		$this->display_stripe_express_captcha( 'minicart' );

		return substr_replace( $content, (string) ob_get_clean(), $end + 6, 0 );
	}

	/**
	 * Render the checkout-identity widget for a native Stripe express surface.
	 *
	 * @param string $context Product, cart, or mini-cart.
	 * @param bool   $hidden  Wait for Stripe to find an available wallet.
	 *
	 * @return void
	 */
	private function display_stripe_express_captcha( string $context, bool $hidden = false ): void {
		$callbacks = [
			'product'  => [ 'onProductSolved', 'onProductExpired' ],
			'cart'     => [ 'onCartSolved', 'onCartExpired' ],
			'minicart' => [ 'onMinicartSolved', 'onMinicartExpired' ],
		];
		$callback  = $callbacks[ $context ];
		$args      = [
			'action'        => self::ACTION,
			'name'          => self::NONCE,
			'id'            => $this->get_expected_id(),
			'size'          => 'normal',
			'force'         => false,
			'widget_params' => [
				'callback'         => 'hCaptchaWCStripeExpress.' . $callback[0],
				'expired-callback' => 'hCaptchaWCStripeExpress.' . $callback[1],
				'error-callback'   => 'hCaptchaWCStripeExpress.' . $callback[1],
			],
		];

		printf( '<div class="hcaptcha-wc-stripe-express-proof" data-context="%s"%s>', esc_attr( $context ), $hidden ? ' hidden' : '' );
		HCaptcha::form_display( $args );
		echo '</div>';
	}

	/**
	 * The first mini-cart form can arrive in a WooCommerce cart fragment.
	 *
	 * @param bool|mixed $shown Whether an initial form already needs the runtime.
	 *
	 * @return bool
	 */
	public function needs_stripe_minicart_scripts( $shown ): bool {
		return $shown || wp_script_is( 'wc-stripe-googlepay-minicart' )
			|| wp_script_is( 'wc-stripe-applepay-minicart' )
			|| wp_script_is( 'wc-stripe-link-minicart' );
	}

	/**
	 * Load the hCaptcha bridge before Stripe initializes its express controllers.
	 *
	 * @param array|mixed $dependencies Native Stripe script dependencies.
	 * @param string      $handle       Native Stripe script handle.
	 *
	 * @return array
	 */
	public function add_stripe_script_dependency( $dependencies, string $handle = '' ): array {
		$dependencies = (array) $dependencies;

		if ( 'wc-stripe-controllers' === $handle && ! in_array( self::STRIPE_EXPRESS_HANDLE, $dependencies, true ) ) {
			$dependencies[] = self::STRIPE_EXPRESS_HANDLE;
		}

		return $dependencies;
	}

	/**
	 * Payment Plugins loads wc-stripe-actions before the bridge through its controller
	 * dependencies. WooCommerce Stripe Gateway does not register that handle.
	 *
	 * The bridge must not depend on the main hCaptcha script. That script is registered only
	 * when a page shows a widget, and WordPress drops every script with an unregistered
	 * dependency, including Stripe's own controllers on pages without hCaptcha.
	 *
	 * @return void
	 */
	public function register_stripe_express_script(): void {
		$min = hcap_min_suffix();

		wp_register_script(
			self::STRIPE_EXPRESS_HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-wc-stripe-express$min.js",
			[ 'wp-hooks', 'wp-api-fetch' ],
			HCAPTCHA_VERSION,
			true
		);
		wp_localize_script(
			self::STRIPE_EXPRESS_HANDLE,
			'HCaptchaWCStripeExpressObject',
			[
				'nonceName'           => self::NONCE,
				'missingProofMessage' => hcap_get_error_messages()['empty'],
			]
		);
	}

	/**
	 * Add captcha to the checkout block.
	 *
	 * @param string|mixed $block_content The block content.
	 * @param array        $block         The full block, including name and attributes.
	 * @param WP_Block     $instance      The block instance.
	 *
	 * @return string
	 *
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_block_captcha( $block_content, array $block, WP_Block $instance ): string {
		$block_content = (string) $block_content;

		if ( 'woocommerce/checkout' !== $block['blockName'] ) {
			return (string) $block_content;
		}

		$search = '~<div(?=[^>]*\bdata-block-name="woocommerce/checkout-actions-block")(?=[^>]*\bclass="[^"]*\bwp-block-woocommerce-checkout-actions-block\b[^"]*")[^>]*></div>~';

		if ( ! preg_match( $search, $block_content ) ) {
			return $block_content;
		}

		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_expected_id(),
		];

		$this->block_captcha_added = true;

		return HCaptcha::insert_before( $search, HCaptcha::form( $args ), $block_content, 1 );
	}

	/** Stripe also creates payment intents from the order payment page. */
	public function add_order_payment_captcha(): void {
		if ( ! class_exists( 'WC_Stripe' ) ) {
			return;
		}

		// OrderPay renders its own widget on this hook. Stripe and the Store API must share it.
		if ( hcaptcha()->get( OrderPay::class ) ) {
			$this->enqueue_stripe_request();
			return;
		}

		$this->display_checkout_captcha( true );
	}

	/** Require a fresh checkout proof before Stripe creates a remote resource. */
	public function verify_stripe_creation(): void {
		// The same Stripe action initializes saved methods on a separate account form.
		if ( AddPaymentMethod::is_stripe_setup_request() ) {
			return;
		}

		// The gateway does not always send the order ID from the Pay for Order page. Sessions always use the cart.
		$order_pay = hcaptcha()->get( OrderPay::class );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified below.
		$is_order = isset( $_POST[ OrderPay::NONCE ] ) && 'wc_ajax_wc_stripe_create_checkout_session' !== current_action();
		$error    = $order_pay instanceof OrderPay && $is_order
			? $order_pay->verify_post()
			: API::verify_post( self::NONCE, self::ACTION, $this->get_expected_id() );

		if ( null === $error ) {
			self::keep_proof( self::get_posted_fields(), self::STRIPE_GRANT );

			return;
		}

		wp_send_json_error( [ 'error' => [ 'message' => $error ] ] );
	}

	/**
	 * Keep the proof of a verified request of a gateway for the checkout that follows it.
	 *
	 * For a free trial, PayPal Payments saves the payment method before it submits the checkout with the same response.
	 *
	 * @param array  $fields Fields of the verified request.
	 * @param string $prefix Grant of the gateway.
	 *
	 * @return void
	 */
	public static function keep_proof( array $fields, string $prefix = self::PAYPAL_GRANT ): void {
		OrderPayGrant::issue(
			$prefix . self::get_field( $fields, 'h-captcha-response' ),
			self::get_grant_binding( $fields ),
			API::get_siteverify_response()
		);
	}

	/**
	 * Take the proof of a request of a gateway once.
	 *
	 * @param array $fields Fields of the checkout.
	 *
	 * @return array|null Siteverify response, or null without a matching grant.
	 */
	public static function redeem_proof( array $fields ): ?array {
		$token = self::get_field( $fields, 'h-captcha-response' );

		if ( '' === $token ) {
			return null;
		}

		$binding = self::get_grant_binding( $fields );
		$proof   = 0 === strpos( self::get_field( $fields, 'payment_method' ), 'ppcp-' )
			? OrderPayGrant::redeem( self::PAYPAL_GRANT . $token, $binding )
			: null;

		// The customer can choose another payment method after Stripe has created an intent.
		return $proof ?? OrderPayGrant::redeem( self::STRIPE_GRANT . $token, $binding );
	}

	/**
	 * Get the submitted fields that identify a proof.
	 *
	 * @return array
	 */
	private static function get_posted_fields(): array {
		return [
			'h-captcha-response'         => Request::filter_input( INPUT_POST, 'h-captcha-response' ),
			HCaptcha::HCAPTCHA_WIDGET_ID => Request::filter_input( INPUT_POST, HCaptcha::HCAPTCHA_WIDGET_ID ),
			'payment_method'             => Request::filter_input( INPUT_POST, 'payment_method' ),
		];
	}

	/**
	 * Bind the proof to the customer, the signed widget, and the site key.
	 *
	 * @param array $fields Submitted fields.
	 *
	 * @return array
	 */
	private static function get_grant_binding( array $fields ): array {
		return [
			'form'     => self::class,
			'user'     => get_current_user_id(),
			'widget'   => self::get_field( $fields, HCaptcha::HCAPTCHA_WIDGET_ID ),
			'site_key' => hcaptcha()->settings()->get_site_key(),
		];
	}

	/**
	 * Read a text field.
	 *
	 * @param array  $fields Submitted fields.
	 * @param string $name   Field name.
	 *
	 * @return string
	 */
	private static function get_field( array $fields, string $name ): string {
		return is_string( $fields[ $name ] ?? null ) ? sanitize_text_field( $fields[ $name ] ) : '';
	}

	/**
	 * Verify the checkout form.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function verify(): void {
		$proof         = self::redeem_proof( self::get_posted_fields() );
		$entry         = $this->get_entry();
		$error_message = $proof ? API::verify_preverified( $entry, $proof ) : API::verify( $entry );

		if ( null !== $error_message ) {
			wc_add_notice( $error_message, 'error' );
		}
	}

	/**
	 * Verify Stripe express checkout before it can create a customer account.
	 *
	 * The Stripe REST route has already copied its JSON fields into $_POST here.
	 * WooCommerce's checkout_process hook runs after account creation, so it
	 * cannot protect that earlier side effect.
	 *
	 * @return void
	 * @throws Exception When hCaptcha verification fails.
	 * @noinspection ThrowRawExceptionInspection
	 */
	public function verify_stripe_rest_checkout(): void {
		$error_message = API::verify( $this->get_entry() );

		if ( null !== $error_message ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Convert the already-escaped verifier result to plain REST text.
			throw new Exception( wp_strip_all_tags( wp_specialchars_decode( $error_message, ENT_QUOTES ) ) );
		}
	}

	/**
	 * Verify the checkout block.
	 *
	 * @param WP_REST_Response|WP_HTTP_Response|WP_Error|mixed $response Result to send to the client.
	 *                                                                   Usually a WP_REST_Response or WP_Error.
	 * @param array                                            $handler  Route handler used for the request.
	 * @param WP_REST_Request                                  $request  Request used to generate the response.
	 *
	 * @return WP_REST_Response|WP_HTTP_Response|WP_Error|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function verify_block( $response, array $handler, WP_REST_Request $request ) {
		if ( ! $this->is_checkout_request( $handler, $request ) ) {
			return $response;
		}

		$method = $request->get_method();

		if ( 'POST' !== $method ) {
			return $response;
		}

		$params = $request->get_params();
		// Never inherit the enclosing batch's response. Match the verifier's unslashing.
		$params['h-captcha-response'] = is_string( $params['h-captcha-response'] ?? null ) ? $params['h-captcha-response'] : '';
		$proof                        = wp_unslash( $params['h-captcha-response'] );
		$key                          = hash( 'sha256', $proof );
		if ( isset( $this->checkout_proofs[ $key ] ) ) {
			return new WP_Error( 'already-seen-response', hcap_get_error_messages()['already-seen-response'], [ 'status' => 400 ] );
		}

		$error_message = $this->verify_block_params( $params );

		if ( null === $error_message ) {
			if ( '' !== $proof ) {
				$this->checkout_proofs[ $key ] = true;
			}

			return $response;
		}

		$code = array_search( $error_message, hcap_get_error_messages(), true ) ?: 'fail';

		return new WP_Error( $code, $error_message, [ 'status' => 400 ] );
	}

	/**
	 * Verify the fields of the checkout block.
	 *
	 * @param array $params Request parameters.
	 *
	 * @return string|null Null on success, error message on failure.
	 */
	private function verify_block_params( array $params ): ?string {
		$entry = $this->get_block_entry( $params );
		$proof = self::redeem_proof( $params );

		if ( ! $proof ) {
			return API::verify( $entry );
		}

		// The proof is compared with the posted fields.
		$original = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$_POST    = wp_slash( $params );

		try {
			return API::verify_preverified( $entry, $proof );
		} finally {
			$_POST = $original;
		}
	}

	/**
	 * Recognize the selected native checkout callback and legacy route aliases.
	 *
	 * @param array           $handler Native handler selected by WordPress.
	 * @param WP_REST_Request $request REST request.
	 *
	 * @return bool
	 */
	private function is_checkout_request( array $handler, WP_REST_Request $request ): bool {
		$callback = $handler['callback'] ?? null;

		if (
			is_array( $callback ) &&
			( $callback[0] ?? null ) instanceof StoreApiCheckout &&
			'get_response' === ( $callback[1] ?? null )
		) {
			return true;
		}

		// Preserve older Store API namespaces and direct calls without handler metadata.
		return 1 === preg_match( '~^/wc/store(?:/v1)?/checkout$~iD', $request->get_route() );
	}

	/**
	 * Get hCaptcha verification entry.
	 *
	 * @return array
	 */
	private function get_entry(): array {
		$entry = [
			'nonce_name'   => self::NONCE,
			'nonce_action' => self::ACTION,
			'data'         => EntryData::from_post(
				[
					'email'      => 'billing_email',
					'first_name' => 'billing_first_name',
					'last_name'  => 'billing_last_name',
				]
			),
			'expected_id'  => $this->get_expected_id(),
		];

		// Nonce is checked by API::verify(). Select only WooCommerce's native email field.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$email = isset( $_POST['billing_email'] ) && is_string( $_POST['billing_email'] ) ? sanitize_email( wp_unslash( $_POST['billing_email'] ) ) : '';

		return EntryData::with_emails( $entry, [ $email ] );
	}

	/**
	 * Get hCaptcha block verification entry.
	 *
	 * @param array $post_data Request parameters.
	 *
	 * @return array
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function get_block_entry( array $post_data ): array {
		$billing_address = (array) ( $post_data['billing_address'] ?? [] );
		$email           = '';

		if ( array_key_exists( 'email', $billing_address ) ) {
			$email = is_string( $billing_address['email'] ) ? sanitize_email( $billing_address['email'] ) : '';
		} elseif ( WC()->customer ) {
			$email = WC()->customer->get_billing_email();
		}

		$data = EntryData::from_array(
			$billing_address,
			[
				'email'      => 'email',
				'first_name' => 'first_name',
				'last_name'  => 'last_name',
			]
		);

		foreach ( [ 'shipping_address', 'additional_fields' ] as $field_group ) {
			$fields = EntryData::from_array( (array) ( $post_data[ $field_group ] ?? [] ), [] );

			if ( $fields ) {
				$data[ $field_group ] = $fields;
			}
		}

		if ( isset( $post_data['customer_note'] ) && is_scalar( $post_data['customer_note'] ) ) {
			$data['customer_note'] = sanitize_text_field( (string) $post_data['customer_note'] );
		}

		return EntryData::with_emails(
			[
				'expected_id' => $this->get_expected_id(),
				'post_data'   => $post_data,
				'data'        => $data,
			],
			[ $email ]
		);
	}

	/**
	 * Get expected hCaptcha widget id.
	 *
	 * @return array
	 */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'checkout',
		];
	}

	/** Collect a fresh challenge before the Stripe gateway initializes payment. */
	public static function enqueue_stripe_request(): void {
		wp_enqueue_script(
			self::STRIPE_REQUEST_HANDLE,
			HCAPTCHA_URL . '/assets/js/hcaptcha-wc-stripe-request' . hcap_min_suffix() . '.js',
			[ 'jquery' ],
			HCAPTCHA_VERSION,
			true
		);
	}

	/**
	 * Enqueue scripts.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		$min = hcap_min_suffix();

		$account_setup = is_account_page() && is_wc_endpoint_url( 'add-payment-method' );

		if ( ( $this->captcha_added || $this->block_captcha_added || $account_setup ) && class_exists( 'WC_Stripe' ) ) {
			$this->enqueue_stripe_request();
		}

		if ( $this->captcha_added ) {
			wp_enqueue_script(
				self::HANDLE,
				HCAPTCHA_URL . "/assets/js/hcaptcha-wc-checkout$min.js",
				[ 'jquery', 'hcaptcha' ],
				HCAPTCHA_VERSION,
				true
			);
		}

		if ( $this->block_captcha_added ) {
			wp_enqueue_script(
				self::BLOCK_HANDLE,
				HCAPTCHA_URL . "/assets/js/hcaptcha-wc-block-checkout$min.js",
				[ 'hcaptcha' ],
				HCAPTCHA_VERSION,
				true
			);
		}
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

		if ( ! in_array( $handle, [ self::BLOCK_HANDLE, self::STRIPE_REQUEST_HANDLE ], true ) ) {
			return $tag;
		}

		return HCaptcha::add_type_module( $tag );
	}
}
