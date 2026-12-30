<?php
/**
 * Checkout verification for Easy Digital Downloads payment gateways.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\EasyDigitalDownloads;

use HCaptcha\AntiSpam\DisposableEmail;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use WP_Error;
use WP_REST_Request;

/**
 * Check the native form before a gateway processes a purchase or authenticates a user.
 */
class Gateway {
	/**
	 * Whether the form has already been accepted in this request.
	 *
	 * @var bool
	 */
	private static bool $verified = false;

	/**
	 * Verified Stripe form awaiting native checkout validation before Stripe creates its intent.
	 *
	 * @var array
	 */
	private static array $stripe_form = [];

	/**
	 * Both login and checkout use the same hooks, registered once by WordPress.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'edd_pre_process_purchase', [ self::class, 'verify_ajax' ], 1 );
		add_action( 'edd_straight_to_gateway', [ self::class, 'verify_direct_purchase' ], 0 );
		add_action( 'edd_gateway_stripe', [ self::class, 'verify_gateway' ], PHP_INT_MIN );
		add_action( 'edd_gateway_paypal_commerce', [ self::class, 'verify_gateway' ], PHP_INT_MIN );
		add_action( 'wp_ajax_edds_update_intent', [ self::class, 'verify_card_change' ], 0 );
		add_action( 'wp_ajax_nopriv_edds_update_intent', [ self::class, 'verify_card_change' ], 0 );
		add_action( 'wp_ajax_edds_create_payment', [ self::class, 'verify_stripe_payment' ], 0 );
		add_action( 'wp_ajax_nopriv_edds_create_payment', [ self::class, 'verify_stripe_payment' ], 0 );
		add_filter( 'edd/actions/router/blocked_hooks', [ self::class, 'block_gateway_hooks' ] );
		add_filter( 'rest_dispatch_request', [ self::class, 'verify_rest' ], 9, 3 );
	}

	/**
	 * Let the accepted form reach the gateway.
	 *
	 * @return void
	 */
	public static function set_verified(): void {
		self::$verified = true;
	}

	/**
	 * Gateways of the protected checkout are called by the checkout only.
	 *
	 * @param array|mixed $hooks Hooks which EDD does not dispatch from the request.
	 *
	 * @return array
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public static function block_gateway_hooks( $hooks ): array {
		$hooks = (array) $hooks;

		if ( ! hcaptcha()->settings()->is( 'easy_digital_downloads_status', 'checkout' ) ) {
			return $hooks;
		}

		foreach ( array_keys( edd_get_payment_gateways() ) as $gateway ) {
			$hooks[] = 'edd_gateway_' . $gateway;
		}

		return $hooks;
	}

	/**
	 * Verify the form of a purchase link, which EDD sends right to the gateway.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public static function verify_direct_purchase(): void {
		if ( ! wp_doing_ajax() ) {
			// EDD adds the download to the cart first, so the buyer without hCaptcha can pay for it at the checkout.
			foreach ( array_keys( edd_get_enabled_payment_gateways() ) as $gateway ) {
				add_action( 'edd_gateway_' . $gateway, [ self::class, 'verify_gateway' ], PHP_INT_MIN );
			}

			return;
		}

		$error = self::verify( self::get_ajax_form() );

		if ( null !== $error ) {
			// The PayPal button shows this markup in the form.
			wp_send_json_error( edd_build_errors_html( [ 'hcaptcha' => $error ] ) );
		}
	}

	/**
	 * Verify the form when the gateway is called without the checks of the checkout.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public static function verify_gateway(): void {
		$error             = self::$verified ? null : self::verify( self::get_ajax_form() );
		$form              = self::$stripe_form;
		self::$stripe_form = [];

		if ( null === $error && $form && doing_action( 'edd_gateway_stripe' ) && ! CheckoutGrant::keep_stripe( $form ) ) {
			// Store the final callback's proof before Stripe can charge the buyer.
			$error = hcap_get_error_messages()['already-seen-response'];
		}

		if ( null === $error ) {
			return;
		}

		if ( wp_doing_ajax() ) {
			wp_send_json_error( [ 'message' => $error ] );
		}

		// The buyer can pay at the checkout, which has its own widget.
		edd_send_back_to_checkout();
	}

	/**
	 * Verify finalization before EDD can rebuild a missing purchase session and authenticate a buyer.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public static function verify_stripe_payment(): void {
		if ( ! function_exists( '_edds_map_form_data_to_request' ) ) {
			return;
		}

		// Use the native projection before its priority-ten callback reads credentials.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verification below includes the widget nonce.
		_edds_map_form_data_to_request( $_POST );
		$error = self::verify( self::get_ajax_form(), false, true );

		if ( null !== $error ) {
			wp_send_json_error( [ 'message' => $error ] );
		}
	}

	/**
	 * Verify the form which changes the card of the started payment.
	 *
	 * @return void
	 */
	public static function verify_card_change(): void {
		$form = self::get_ajax_form();
		$data = $form['form_data'] ?? '';

		parse_str( is_string( $data ) ? $data : '', $form_data );

		$form  = array_merge( $form, $form_data );
		$nonce = $form['edd_recurring_update_nonce'] ?? '';

		// The subscriber changes the card in the form of EDD Recurring, which has no widget.
		if (
			! isset( $form['payment_method'] ) ||
			( is_string( $nonce ) && wp_verify_nonce( $nonce, 'update-payment' ) )
		) {
			return;
		}

		$error = self::verify( $form );

		if ( null !== $error ) {
			wp_send_json_error( [ 'message' => $error ] );
		}
	}

	/**
	 * Stripe and Square have unpacked their form data at this point, before checkout validation.
	 *
	 * @return void
	 */
	public static function verify_ajax(): void {
		foreach ( [ 'edds_process_purchase_form', 'edds_prb_ajax_process_checkout', 'edd_square_process_checkout_form' ] as $action ) {
			if ( doing_action( 'wp_ajax_' . $action ) || doing_action( 'wp_ajax_nopriv_' . $action ) ) {
				$form  = self::get_ajax_form();
				$error = self::verify( $form, 'edds_process_purchase_form' === $action );
				if ( null !== $error ) {
					if ( 'edd_square_process_checkout_form' === $action && function_exists( 'edd_set_error' ) ) {
						edd_set_error( 'hcaptcha', $error );
					}

					wp_send_json_error( [ 'message' => $error ] );
				}

				if ( in_array( $action, [ 'edds_process_purchase_form', 'edds_prb_ajax_process_checkout' ], true ) &&
					true === ( API::get_siteverify_response()['success'] ?? false ) ) {
					self::$stripe_form = $form;
				}

				return;
			}
		}
	}

	/**
	 * Get the checkout data with the hCaptcha fields.
	 *
	 * Apple Pay and Google Pay on a product page send the purchase link form apart from the checkout data.
	 *
	 * @return array
	 */
	private static function get_ajax_form(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verification includes the widget nonce.
		$form = wp_unslash( $_POST );
		$link = $form['post_data'] ?? '';

		unset( $form['post_data'] );
		parse_str( is_string( $link ) ? $link : '', $link_form );

		return $form + $link_form;
	}

	/**
	 * Verify the checkout fields the EDD REST controllers merge into the purchase.
	 *
	 * @param mixed           $result  Earlier dispatch result.
	 * @param WP_REST_Request $request Incoming request.
	 * @param string          $route   Registered REST route.
	 *
	 * @return mixed
	 */
	public static function verify_rest( $result, WP_REST_Request $request, string $route ) {
		if ( null !== $result || 'POST' !== $request->get_method() ||
			! in_array( $route, [ '/edd/v3/unbranded-card/create', '/edd/v3/fastlane/process-payment' ], true )
		) {
			return $result;
		}

		$body = $request->get_json_params();
		$form = is_array( $body['form_data'] ?? null ) ? $body['form_data'] : [];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verification below includes the widget nonce.
		$error = self::verify( array_merge( wp_unslash( $_POST ), $form ) );

		if ( null !== $error ) {
			return new WP_Error( 'hcaptcha', $error, [ 'status' => 400 ] );
		}

		self::guard_checkout_user( $request );

		return null;
	}

	/**
	 * Choose the same widget as the checkout renderer.
	 *
	 * @param array $form         Native checkout data.
	 * @param bool  $checked      Whether EDD could have already checked this form via AJAX.
	 * @param bool  $stripe_final Whether this is the final callback after Stripe confirmed the intent.
	 *
	 * @return string|null
	 */
	private static function verify( array $form, bool $checked = false, bool $stripe_final = false ): ?string {
		$settings = hcaptcha()->settings();
		$checkout = $settings->is( 'easy_digital_downloads_status', 'checkout' );
		$login    = isset( $form['edd_login_submit'] ) || 'needs-to-login' === sanitize_text_field( $form['edd-purchase-var'] ?? '' );

		if ( ! $checkout && ( ! $login || ! $settings->is( 'easy_digital_downloads_status', 'login' ) ) ) {
			return null;
		}

		$action = $checkout ? 'hcaptcha_easy_digital_downloads_register' : 'hcaptcha_easy_digital_downloads_login';
		$email  = $form['edd_email'] ?? wp_get_current_user()->user_email;
		$entry  = EntryData::with_emails(
			[
				'nonce_name'   => $action . '_nonce',
				'nonce_action' => $action,
				'post_data'    => $form,
				'expected_id'  => [
					'source'  => HCaptcha::get_class_source( $checkout ? Checkout::class : Login::class ),
					'form_id' => $checkout ? 'checkout' : 'login',
				],
			],
			[ is_string( $email ) ? sanitize_email( $email ) : '' ]
		);

		if ( $stripe_final ) {
			$error = CheckoutGrant::verify_stripe( $entry );
		} else {
			$error = $checked ? CheckoutGrant::verify( $entry ) : API::verify( $entry );
		}

		self::$verified = self::$verified || null === $error;

		return $error;
	}

	/**
	 * Limit the resolved-user check to this protected PayPal checkout callback.
	 *
	 * @param WP_REST_Request $request Matched REST request.
	 */
	private static function guard_checkout_user( WP_REST_Request $request ): void {
		$settings = hcaptcha()->settings();
		if ( ! $settings->is( 'easy_digital_downloads_status', 'checkout' ) ||
			! $settings->is_on( 'disposable_email' ) || empty( API::get_siteverify_response()['success'] ) ) {
			return;
		}

		$check   = static function ( $user ): void {
			$email = $user['user_email'] ?? '';
			if ( ! is_string( $email ) || '' === $email ) {
				return;
			}

			if ( ! ( new DisposableEmail() )->verify( EntryData::with_emails( [], [ $email ] ) ) ) {
				edd_set_error( 'hcaptcha', hcap_get_error_messages()['disposable-email'] );
			}
		};
		$cleanup = static function ( $response, $handler, $current ) use ( $request, $check, &$cleanup ) {
			if ( $request === $current ) {
				remove_action( 'edd_checkout_user_error_checks', $check );
				remove_filter( 'rest_request_after_callbacks', $cleanup );
			}

			return $response;
		};

		add_action( 'edd_checkout_user_error_checks', $check );
		add_filter( 'rest_request_after_callbacks', $cleanup, 10, 3 );
	}
}
