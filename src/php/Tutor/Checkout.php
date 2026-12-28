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

namespace HCaptcha\Tutor;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData as FormEntryData;
use HCaptcha\Helpers\HCaptcha;
use Tutor\Ecommerce\CheckoutController;

/**
 * Class Checkout
 */
class Checkout {

	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_tutor_checkout';

	/**
	 * Nonce name.
	 */
	private const NONCE = 'hcaptcha_tutor_checkout_nonce';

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
		add_action( 'tutor_load_template_before', [ $this, 'template_before' ], 10, 2 );
		add_action( 'tutor_load_template_after', [ $this, 'template_after' ], 10, 2 );
		add_action( 'tutor_action_tutor_pay_now', [ $this, 'verify' ], 0 );
		add_filter( 'tutor_after_pay_button', [ $this, 'retry_form' ], 20, 2 );
		add_action( 'tutor_action_tutor_pay_incomplete_order', [ $this, 'verify_retry' ], 0 );
	}

	/**
	 * Add an order-specific challenge to the Tutor Pro payment modal.
	 *
	 * @param mixed $html  Pay button and optional modal.
	 * @param mixed $order Native order.
	 *
	 * @return mixed
	 */
	public function retry_form( $html, $order ) {
		$order_id = (int) ( $order->id ?? 0 );
		if ( ! $order_id || ! is_string( $html ) || false === strpos( $html, 'value="tutor_pay_incomplete_order"' ) ) {
			return $html;
		}

		$challenge = HCaptcha::form(
			[
				'action' => self::ACTION . '_retry_' . $order_id,
				'name'   => self::NONCE,
				'id'     => $this->get_expected_id(),
			]
		);

		$end = strpos( $html, '</form>', strpos( $html, 'value="tutor_pay_incomplete_order"' ) );

		return false === $end ? $html : substr_replace( $html, $challenge, $end, 0 );
	}

	/** Stop an unverified payment retry before Tutor updates the existing order. */
	public function verify_retry(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified against the order-specific action below.
		$order_id = absint( $_POST['order_id'] ?? 0 );
		$error    = API::verify_post( self::NONCE, self::ACTION . '_retry_' . $order_id, $this->get_expected_id() );
		if ( null !== $error ) {
			set_transient( CheckoutController::PAY_NOW_ERROR_TRANSIENT_KEY . get_current_user_id(), [ $error ], MINUTE_IN_SECONDS );
			remove_all_actions( 'tutor_action_tutor_pay_incomplete_order' );
		}
	}

	/**
	 * Before template.
	 *
	 * @param string|mixed $template  The template.
	 * @param array|mixed  $variables The variables.
	 *
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function template_before( $template, $variables ): void {
		$template = (string) $template;

		if ( 'ecommerce.checkout' !== $template ) {
			return;
		}

		ob_start();
	}

	/**
	 * After template.
	 *
	 * @param string|mixed $template  The template.
	 * @param array|mixed  $variables The variables.
	 *
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function template_after( $template, $variables ): void {
		$template = (string) $template;

		if ( 'ecommerce.checkout' !== $template ) {
			return;
		}

		$template = (string) ob_get_clean();

		if ( ! preg_match( '~<form\b[^>]*\sid=["\']tutor-checkout-form["\'][^>]*>.*?</form>~is', $template, $form, PREG_OFFSET_CAPTURE ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $template;

			return;
		}

		[ $checkout, $offset ] = $form[0];

		// Older templates only identify the submit button by its type.
		if (
			! preg_match( '~<button\b[^>]*\sid=["\']tutor-checkout-pay-now-button["\']~i', $checkout, $button, PREG_OFFSET_CAPTURE ) &&
			! preg_match( '~<button\b[^>]*\stype=["\']submit["\']~i', $checkout, $button, PREG_OFFSET_CAPTURE )
		) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $template;

			return;
		}

		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_expected_id(),
		];

		$hcaptcha = HCaptcha::form( $args );

		$template = substr_replace( $template, $hcaptcha . "\n", $offset + $button[0][1], 0 );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $template;
	}

	/**
	 * Verify the checkout form.
	 *
	 * @return void
	 */
	public function verify(): void {
		$error_message = API::verify( $this->get_entry() );

		if ( null !== $error_message ) {
			$current_user_id = get_current_user_id();

			set_transient( CheckoutController::PAY_NOW_ERROR_TRANSIENT_KEY . $current_user_id, [ $error_message ] );
			remove_all_actions( 'tutor_action_tutor_pay_now' );
		}
	}

	/**
	 * Get checkout data for hCaptcha and anti-spam verification.
	 *
	 * @return array
	 */
	private function get_entry(): array {
		$data = EntryData::checkout();

		return FormEntryData::with_emails(
			[
				'nonce_name'   => self::NONCE,
				'nonce_action' => self::ACTION,
				'data'         => $data,
				'expected_id'  => $this->get_expected_id(),
			],
			[ $data['email'] ?? '' ]
		);
	}

	/**
	 * Get the expected widget id.
	 *
	 * @return array
	 */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'checkout',
		];
	}
}
