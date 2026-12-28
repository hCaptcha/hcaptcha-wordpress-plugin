<?php
/**
 * Modern Events Calendar booking integration.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MEC;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;

/**
 * Protect the MEC Pro attendee form.
 */
class Booking {
	/**
	 * HCaptcha nonce action.
	 */
	private const ACTION = 'hcaptcha_mec_booking';

	/**
	 * HCaptcha nonce name.
	 */
	private const NONCE = 'hcaptcha_mec_booking_nonce';

	/**
	 * Initialize hooks.
	 */
	public function __construct() {
		NativeCaptcha::init();
		add_filter( 'mec_booking_module_abort', [ $this, 'prepare_booking_form' ] );
		add_action( 'mec_booking_end_form_step_2', [ $this, 'add_hcaptcha' ] );
		add_action( 'wp_ajax_mec_book_form', [ $this, 'verify' ], 0 );
		add_action( 'wp_ajax_nopriv_mec_book_form', [ $this, 'verify' ], 0 );
		add_action( 'wp_ajax_mec_book_form_upload_file', [ $this, 'verify' ], 0 );
	}

	/**
	 * Load hCaptcha scripts when MEC renders the initial booking step.
	 *
	 * @param mixed $abort MEC abort value.
	 *
	 * @return mixed
	 */
	public function prepare_booking_form( $abort ) {
		if ( false === $abort ) {
			hcaptcha()->form_shown = true;
		}

		return $abort;
	}

	/**
	 * Add hCaptcha to the AJAX-loaded attendee form.
	 *
	 * @param int|string $event_id Event ID.
	 *
	 * @return void
	 */
	public function add_hcaptcha( $event_id ): void {
		?>
		<div class="mec-form-row hcaptcha-mec-booking">
			<?php
			HCaptcha::form_display(
				[
					'action' => self::ACTION,
					'name'   => self::NONCE,
					'ajax'   => true,
					'id'     => $this->get_id( $event_id ),
				]
			);
			?>
		</div>
		<?php
	}

	/**
	 * Verify the second booking step before MEC creates a transaction or uploads files.
	 *
	 * @return void
	 */
	public function verify(): void {
		if ( ! $this->is_attendee_submission() ) {
			return;
		}

		// MEC takes the event and the tickets from $_REQUEST.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- API::verify_post() checks the hCaptcha nonce below.
		$event_id = isset( $_REQUEST['event_id'] ) && is_scalar( $_REQUEST['event_id'] ) ? absint( wp_unslash( (string) $_REQUEST['event_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Native booking data is read only; email addresses are sanitized below.
		$tickets = isset( $_REQUEST['book']['tickets'] ) && is_array( $_REQUEST['book']['tickets'] ) ? wp_unslash( $_REQUEST['book']['tickets'] ) : [];
		$emails  = [];

		foreach ( $tickets as $ticket ) {
			if ( isset( $ticket['email'] ) && is_string( $ticket['email'] ) ) {
				// MEC treats the address as a text field.
				$emails[] = sanitize_email( sanitize_text_field( $ticket['email'] ) );
			}
		}

		$error_message = API::verify_post(
			self::NONCE,
			self::ACTION,
			$this->get_id( $event_id ),
			EntryData::with_emails( [], $emails )
		);

		if ( null === $error_message ) {
			return;
		}

		wp_send_json(
			[
				'success' => 0,
				'code'    => 'HCAPTCHA_IS_INVALID',
				'message' => esc_html( $error_message ),
			]
		);
	}

	/**
	 * Check whether MEC will process attendee data or booking files in this request.
	 *
	 * MEC uploads booking files before it reads the step. It then takes the step from
	 * $_REQUEST and matches it with a loose switch, so '02' and '2.0' also select step 2.
	 *
	 * @return bool
	 */
	private function is_attendee_submission(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- API::verify_post() checks the hCaptcha nonce.
		if ( ! empty( $_FILES['book'] ) ) {
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- API::verify_post() checks the hCaptcha nonce.
		$step = isset( $_REQUEST['step'] ) && is_scalar( $_REQUEST['step'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['step'] ) ) : '';

		return is_numeric( $step ) && 2.0 === (float) $step;
	}

	/**
	 * Get the widget identity for an event.
	 *
	 * @param int|string $event_id Event ID.
	 *
	 * @return array
	 */
	private function get_id( $event_id ): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => absint( $event_id ),
		];
	}
}
