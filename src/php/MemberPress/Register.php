<?php
/**
 * 'Register' class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MemberPress;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;

/**
 * Class Register
 */
class Register {
	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_memberpress_register';

	/**
	 * Nonce name.
	 */
	private const NONCE = 'hcaptcha_memberpress_register_nonce';

	/**
	 * Result obtained before MemberPress processes signup attachments.
	 *
	 * @var array|null
	 */
	private $upload_errors;

	/**
	 * Whether the signup has been verified in this request.
	 *
	 * @var bool
	 */
	private $verified = false;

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
		add_action( 'mepr-checkout-before-submit', [ $this, 'add_captcha' ] );
		add_filter( 'mepr-validate-signup', [ $this, 'verify' ] );
		add_action( 'mepr-txn-store', [ $this, 'allow_payment' ], 10, 2 );
		add_action( 'init', [ $this, 'guard_uploads' ], 9 );
		add_action( 'init', [ $this, 'guard_payment' ], 9 );
		foreach ( [ 'mepr_stripe_confirm_payment', 'mepr_stripe_create_checkout_session', 'mepr_paypal_commerce_create_smart_button' ] as $action ) {
			add_action( 'wp_ajax_' . $action, [ $this, 'guard_uploads' ], 1 );
			add_action( 'wp_ajax_nopriv_' . $action, [ $this, 'guard_uploads' ], 1 );
		}
		foreach ( [ 'mepr_stripe_confirm_payment', 'mepr_stripe_create_checkout_session' ] as $action ) {
			add_action( 'wp_ajax_' . $action, [ $this, 'guard_payment' ], 1 );
			add_action( 'wp_ajax_nopriv_' . $action, [ $this, 'guard_payment' ], 1 );
		}
	}

	/** MemberPress saves custom files inside validate_signup(), before mepr-validate-signup. */
	public function guard_uploads(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The signup nonce is verified below.
		if ( empty( $_FILES ) || ( 'init' === current_action() && ! isset( $_POST['mepr_process_signup_form'] ) ) ) {
			return;
		}

		// Existing transactions do not run the signup validator.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Match the native is_numeric check exactly.
		$transaction = $_POST['mepr_transaction_id'] ?? '';
		$stripe      = false !== strpos( current_action(), 'mepr_stripe_' );
		if ( is_numeric( $transaction ) && ( ! $stripe || (int) $transaction > 0 ) ) {
			return;
		}

		$this->upload_errors = $this->verify( [] );
		if ( $this->upload_errors ) {
			$_FILES = [];
		}
	}

	/**
	 * Let the visitor pay for the transaction created by the verified signup.
	 *
	 * @param object|mixed $transaction Stored transaction.
	 * @param object|mixed $previous    The same transaction before it was stored.
	 *
	 * @return void
	 */
	public function allow_payment( $transaction, $previous = null ): void {
		// MemberPress creates transactions for order bumps as well, but takes the payment for the membership.
		if (
			$this->verified &&
			empty( $previous->id ) &&
			$this->get_posted_id( 'mepr_product_id' ) === (int) ( $transaction->product_id ?? 0 )
		) {
			SignupGrant::allow( (int) $transaction->id );
		}
	}

	/**
	 * Check a payment for the transaction, which an earlier signup has created.
	 *
	 * @return void
	 */
	public function guard_payment(): void {
		$is_page        = 'init' === current_action();
		$transaction_id = $this->get_posted_id( 'mepr_transaction_id' );
		$id             = $this->get_expected_id();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The signup nonce is verified below.
		if (
			$transaction_id <= 0 ||
			( $is_page && ! isset( $_POST['mepr_process_signup_form'] ) && ! isset( $_POST['mepr_process_payment_form'] ) ) ||
			/** This filter is documented in src/php/Helpers/HCaptcha.php. */
			! apply_filters( 'hcap_protect_form', true, $id['source'], $id['form_id'] ) ||
			SignupGrant::use_attempt( $transaction_id )
		) {
			return;
		}

		$has_widget = isset( $_POST['h-captcha-response'] );
		$errors     = $this->verify( [] );

		if ( ! $errors ) {
			SignupGrant::allow( $transaction_id );

			return;
		}

		if ( ! $has_widget ) {
			// The payment form goes after the signup form and has no widget.
			$errors = [ __( 'Please start the registration again.', 'hcaptcha-for-forms-and-more' ) ];
		}

		if ( ! $is_page ) {
			wp_send_json( [ 'errors' => $errors ] );
		}

		// MemberPress shows the same form with the errors.
		unset( $_POST['mepr_process_signup_form'], $_POST['mepr_process_payment_form'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$_REQUEST['errors'] = $errors;
	}

	/**
	 * Add hCaptcha to the Register form.
	 *
	 * @return void
	 */
	public function add_captcha(): void {
		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_expected_id(),
		];

		HCaptcha::form_display( $args );
	}

	/**
	 * Verify hCaptcha.
	 *
	 * @param array|mixed $errors Errors.
	 *
	 * @return array|mixed
	 */
	public function verify( $errors ) {
		if ( null !== $this->upload_errors ) {
			return array_merge( $errors, $this->upload_errors );
		}

		// Existing members keep their stored email; new users use the native slashed field.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$email = is_user_logged_in() ? wp_get_current_user()->user_email : ( $_POST['user_email'] ?? '' );
		$email = is_scalar( $email ) ? sanitize_email( (string) $email ) : '';

		$error_message = API::verify_post(
			self::NONCE,
			self::ACTION,
			$this->get_expected_id(),
			EntryData::with_emails( [], [ $email ] )
		);

		$this->verified = null === $error_message;

		if ( ! $this->verified ) {
			$errors[] = $error_message;
		}

		return $errors;
	}

	/**
	 * Get a posted ID as MemberPress reads it.
	 *
	 * @param string $name Field name.
	 *
	 * @return int
	 */
	private function get_posted_id( string $name ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$id = $_POST[ $name ] ?? '';

		return is_numeric( $id ) ? (int) $id : 0;
	}

	/**
	 * Get the expected form identity.
	 *
	 * @return array
	 */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'register',
		];
	}
}
