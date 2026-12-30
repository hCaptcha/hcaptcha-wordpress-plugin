<?php
/**
 * The AddPaymentMethod class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\WC;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use WP_Error;
use WP_REST_Request;

/**
 * Class AddPaymentMethod
 */
class AddPaymentMethod {
	/**
	 * Nonce action.
	 */
	public const ACTION = 'hcaptcha_wc_add_payment_method';

	/**
	 * Nonce name.
	 */
	public const NONCE = 'hcaptcha_wc_add_payment_method_nonce';

	/**
	 * Style handle.
	 */
	private const STYLE_HANDLE = 'hcaptcha-wc-add-payment-method';

	/**
	 * Target template name.
	 */
	private const TEMPLATE_NAME = 'myaccount/form-add-payment-method.php';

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
		add_action( 'woocommerce_before_template_part', [ $this, 'before_template_part' ], 10, 4 );
		add_action( 'woocommerce_after_template_part', [ $this, 'after_template_part' ], 10, 4 );
		add_action( 'woocommerce_subscriptions_change_payment_before_submit', [ $this, 'display_payment_method_change' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_styles' ] );
		add_filter( 'woocommerce_add_payment_method_form_is_valid', [ $this, 'verify' ] );
		add_filter( 'wc_stripe_is_valid_create_and_confirm_setup_intent_captcha', [ $this, 'verify_stripe_confirmation' ] );
		add_action( 'wc_ajax_wc_stripe_create_setup_intent', [ $this, 'verify_legacy_stripe' ], 0 );
		add_action( 'wc_ajax_wc_stripe_init_setup_intent', [ $this, 'verify_stripe_initialization' ], 0 );
		add_filter( 'script_loader_tag', [ $this, 'add_type_module' ], 10, 2 );
		add_action( 'wp_ajax_create_setup_intent', [ $this, 'verify_woopayments' ], 0 );
		add_filter( 'rest_request_before_callbacks', [ $this, 'protect_setup_intent' ], 10, 3 );
	}

	/**
	 * Verify the Add Payment Method form before Stripe creates its setup intent.
	 * The order payment route uses its own order key instead.
	 *
	 * @param mixed           $response Previous REST result.
	 * @param array           $handler  REST handler.
	 * @param WP_REST_Request $request  Incoming request.
	 * @return mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function protect_setup_intent( $response, array $handler, WP_REST_Request $request ) {
		if (
			null !== $response ||
			'POST' !== $request->get_method() ||
			// Match the case-insensitive WordPress REST route, including its final anchor.
			! preg_match( '@^/wc-stripe/v1/setup-intent/?$@i', $request->get_route() ) ||
			'add_payment_method' !== $request->get_param( 'context' )
		) {
			return $response;
		}

		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Please log in to add a payment method.', 'hcaptcha-for-forms-and-more' ), [ 'status' => 401 ] );
		}

		$fields = $request->get_params();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Isolate the REST request.
		$original = $_POST;
		$_POST    = [];

		try {
			$error = API::verify_post_data( self::NONCE, self::ACTION, $fields, $this->get_expected_id() );
		} finally {
			$_POST = $original;
		}

		if ( null !== $error ) {
			return new WP_Error( 'invalid_hcaptcha', $error, [ 'status' => 400 ] );
		}

		$verdict = API::get_siteverify_response();
		if ( true === ( $verdict['success'] ?? false ) && ! $this->issue_grant( $fields, $verdict ) ) {
			return new WP_Error( 'invalid_hcaptcha', hcap_get_error_messages()['fail'], [ 'status' => 400 ] );
		}

		return $response;
	}

	/**
	 * Carry one successful proof to Stripe's automatic native form submission.
	 *
	 * @param array $fields Setup request.
	 * @param array $verdict Remote verification result.
	 */
	private function issue_grant( array $fields, array $verdict ): bool {
		$token = $fields['h-captcha-response'] ?? '';
		if ( ! is_string( $token ) || '' === $token ) {
			return false;
		}

		return OrderPayGrant::issue( 'setup:' . $token, $this->grant_binding( $fields ), $verdict );
	}

	/**
	 * Scope the grant to this account, session, gateway and signed widget.
	 *
	 * @param array $fields Submitted fields.
	 */
	private function grant_binding( array $fields ): array {
		return [
			'context'  => self::ACTION,
			'user'     => get_current_user_id(),
			'session'  => wp_get_session_token(),
			'gateway'  => $fields['payment_method'] ?? '',
			'widget'   => $fields[ HCaptcha::HCAPTCHA_WIDGET_ID ] ?? '',
			'site_key' => hcaptcha()->settings()->get_site_key(),
		];
	}

	/**
	 * Enqueue styles for the Add Payment Method endpoint.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function enqueue_styles(): void {
		if ( ! is_account_page() || ! is_wc_endpoint_url( 'add-payment-method' ) ) {
			return;
		}

		$min = hcap_min_suffix();

		$this->enqueue_setup_script( 'add_payment_method' );
		wp_enqueue_style(
			self::STYLE_HANDLE,
			HCAPTCHA_URL . "/assets/css/hcaptcha-wc-add-payment-method$min.css",
			[],
			HCAPTCHA_VERSION
		);
	}

	/**
	 * Enqueue the script that passes the widget fields to the setup requests of the gateway.
	 *
	 * @param string $form_id HTML id of the form with the widget.
	 *
	 * @return void
	 */
	private function enqueue_setup_script( string $form_id ): void {
		if ( 'add_payment_method' === $form_id ) {
			Checkout::enqueue_stripe_request();
		}

		OrderPay::register_payment_script();
		wp_enqueue_script( OrderPay::SCRIPT_HANDLE );
		wp_localize_script(
			OrderPay::SCRIPT_HANDLE,
			'HCaptchaWCSetupObject',
			[
				'formId'    => $form_id,
				'nonceName' => self::NONCE,
				'retry'     => __( 'Please complete the hCaptcha challenge and try again.', 'hcaptcha-for-forms-and-more' ),
			]
		);
	}

	/**
	 * Display the widget in the form that changes the payment method of a subscription.
	 *
	 * The legacy checkout of WooCommerce Stripe confirms the new card of a subscription through
	 * the same AJAX action as a card added to the account.
	 *
	 * @return void
	 */
	public function display_payment_method_change(): void {
		if ( ! wp_script_is( 'woocommerce_stripe' ) ) {
			return;
		}

		$this->enqueue_setup_script( 'order_review' );
		HCaptcha::form_display( $this->get_form_args() );
	}

	/**
	 * Start buffering before rendering the target template.
	 *
	 * @param string|mixed $template_name Template name.
	 * @param string       $template_path Template path.
	 * @param string       $located       Located path.
	 * @param array        $args          Template args.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function before_template_part( $template_name, string $template_path, string $located, array $args ): void {
		$template_name = is_scalar( $template_name ) ? (string) $template_name : '';

		if ( ! $this->is_target_template( $template_name ) ) {
			return;
		}

		ob_start();
	}

	/**
	 * Inject hCaptcha into the target template output and print it.
	 *
	 * @param string|mixed $template_name Template name.
	 * @param string       $template_path Template path.
	 * @param string       $located       Located path.
	 * @param array        $args          Template args.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function after_template_part( $template_name, string $template_path, string $located, array $args ): void {
		$template_name = is_scalar( $template_name ) ? (string) $template_name : '';

		if ( ! $this->is_target_template( $template_name ) ) {
			return;
		}

		$output = ob_get_clean();

		$hcap_args = $this->get_form_args();

		$updated = preg_replace_callback(
			'/<button\s+type="submit"/i',
			static fn( $matches ) => HCaptcha::form( $hcap_args ) . "\n" . $matches[0],
			$output,
			1
		);

		$output = is_string( $updated ) ? $updated : $output;

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $output;
	}

	/**
	 * Verify the Add Payment Method form.
	 *
	 * @param bool|mixed $is_valid Whether the form is valid.
	 *
	 * @return bool
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function verify( $is_valid ): bool {
		$is_valid = (bool) $is_valid;

		if ( ! $is_valid ) {
			return false;
		}

		$token = Request::filter_input( INPUT_POST, 'h-captcha-response' );
		$proof = null;
		if ( is_user_logged_in() && is_string( $token ) && '' !== $token ) {
			$binding = $this->grant_binding(
				[
					'payment_method'             => Request::filter_input( INPUT_POST, 'payment_method' ),
					HCaptcha::HCAPTCHA_WIDGET_ID => Request::filter_input( INPUT_POST, HCaptcha::HCAPTCHA_WIDGET_ID ),
				]
			);
			$proof   = OrderPayGrant::redeem( 'setup:' . $token, $binding );
		}

		$entry         = [
			'nonce_name'   => self::NONCE,
			'nonce_action' => self::ACTION,
			'expected_id'  => $this->get_expected_id(),
		];
		$error_message = $proof ? API::verify_preverified( $entry, $proof ) : API::verify( $entry );

		if ( null === $error_message ) {
			return true;
		}

		wc_add_notice( $error_message, 'error' );

		return false;
	}

	/**
	 * Get arguments of the hCaptcha widget.
	 *
	 * @return array
	 */
	private function get_form_args(): array {
		return [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_expected_id(),
		];
	}

	/**
	 * Get expected hCaptcha widget id.
	 *
	 * @return array
	 */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( static::class ),
			'form_id' => 'add_payment_method',
		];
	}

	/**
	 * Check whether the template is a WooCommerce Add Payment Method template.
	 *
	 * @param string $template_name Template name.
	 *
	 * @return bool
	 */
	private function is_target_template( string $template_name ): bool {
		return self::TEMPLATE_NAME === $template_name;
	}

	/**
	 * Official Stripe checks its own rate limit and nonce before this filter.
	 *
	 * @param bool $valid Existing CAPTCHA decision.
	 *
	 * @return bool
	 */
	public function verify_stripe_confirmation( $valid ): bool {
		if ( ! $valid || ! is_user_logged_in() ) {
			return false;
		}

		return null === $this->verify_card( Request::filter_input( INPUT_POST, 'payment_method' ) );
	}

	/**
	 * Identify the account form with its native, user-bound WooCommerce nonce.
	 *
	 * A client-selected context or referer cannot select an unprotected integration.
	 *
	 * @return bool
	 */
	public static function is_stripe_setup_request(): bool {
		$nonce = Request::filter_input( INPUT_POST, 'woocommerce-add-payment-method-nonce' );

		return 'wc_ajax_wc_stripe_init_setup_intent' === current_action() &&
			is_user_logged_in() && is_string( $nonce ) &&
			(bool) wp_verify_nonce( $nonce, 'woocommerce-add-payment-method' );
	}

	/**
	 * Non-deferred Stripe methods need a setup intent before the account form submits.
	 */
	public function verify_stripe_initialization(): void {
		if ( ! self::is_stripe_setup_request() ) {
			return;
		}

		if ( ! $this->verify_stripe_confirmation( true ) ) {
			wp_send_json_error( [ 'error' => [ 'message' => hcap_get_error_messages()['fail'] ] ] );
		}
	}

	/**
	 * Load the shared Stripe initialization script as a module without checkout protection.
	 *
	 * @param string $tag    Script tag.
	 * @param string $handle Script handle.
	 * @return string
	 */
	public function add_type_module( string $tag, string $handle ): string {
		return 'hcaptcha-wc-stripe-request' === $handle ? HCaptcha::add_type_module( $tag ) : $tag;
	}

	/**
	 * WooPayments confirms the card before the browser submits the form.
	 *
	 * @return void
	 */
	public function verify_woopayments(): void {
		// WooPayments rejects such a request itself.
		if ( ! check_ajax_referer( 'wcpay_create_setup_intent_nonce', false, false ) ) {
			return;
		}

		$error = $this->verify_card( 'woocommerce_payments' );

		if ( null !== $error ) {
			wp_send_json_error( [ 'error' => [ 'message' => $error ] ] );
		}
	}

	/**
	 * Verify the card which the gateway confirms, and carry the proof to the following submission of the form.
	 *
	 * @param string|mixed $gateway Payment method of the form.
	 *
	 * @return string|null Null on success, error message on failure.
	 */
	private function verify_card( $gateway ): ?string {
		$error = API::verify_post( self::NONCE, self::ACTION, $this->get_expected_id() );

		if ( null !== $error ) {
			return $error;
		}

		$verdict = API::get_siteverify_response();

		// Exempt forms have no remote token to carry into the account submission.
		if (
			true !== ( $verdict['success'] ?? false ) ||
			$this->issue_grant(
				[
					'h-captcha-response'         => Request::filter_input( INPUT_POST, 'h-captcha-response' ),
					HCaptcha::HCAPTCHA_WIDGET_ID => Request::filter_input( INPUT_POST, HCaptcha::HCAPTCHA_WIDGET_ID ),
					'payment_method'             => $gateway,
				],
				$verdict
			)
		) {
			return null;
		}

		return hcap_get_error_messages()['fail'];
	}

	/**
	 * Older Stripe releases confirm through WC AJAX without the CAPTCHA filter.
	 */
	public function verify_legacy_stripe(): void {
		if ( ! is_user_logged_in() || ! isset( $_POST['nonce'] ) ||
			! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), 'wc_stripe_create_si' )
		) {
			return;
		}

		if ( ! $this->verify_stripe_confirmation( true ) ) {
			wp_send_json(
				[
					'status' => 'error',
					'error'  => [
						'type'    => 'setup_intent_error',
						'message' => hcap_get_error_messages()['fail'],
					],
				]
			);
		}
	}
}
