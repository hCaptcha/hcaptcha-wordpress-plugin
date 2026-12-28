<?php
/**
 * File of the Booking class.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\EventsManager;

use EM_Booking;
use EM_Booking_Intents;
use EM_Bookings;
use EM_Event;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;

/**
 * Class Booking.
 */
class Booking {

	/**
	 * Script handle.
	 */
	private const HANDLE = 'hcaptcha-events-manager';

	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_events_manager';

	/**
	 * Nonce name.
	 */
	private const NONCE = 'hcaptcha_events_manager_nonce';

	/**
	 * Class of the field that tells the script how the check of a hold has ended.
	 */
	private const HOLD_CLASS = 'hcaptcha-events-manager-hold';

	/**
	 * How the check of a hold has ended in this request: 'required', 'refused' or 'verified'.
	 *
	 * @var string
	 */
	private string $hold_status = '';

	/**
	 * Form constructor.
	 */
	public function __construct() {
		$this->init_hooks();
	}

	/**
	 * Add hooks.
	 *
	 * @return void
	 */
	public function init_hooks(): void {
		add_action( 'em_booking_form_before_buttons', [ $this, 'add_hcaptcha' ] );
		add_filter( 'em_booking_validate', [ $this, 'verify' ], 10, 2 );
		add_filter( 'em_booking_intent_availability_errors', [ $this, 'verify_hold' ], PHP_INT_MAX, 2 );
		add_filter( 'em_booking_intent_limit_message', [ $this, 'limit_hold' ], PHP_INT_MAX, 3 );
		add_filter( 'em_booking_output_intent_html', [ $this, 'add_hold_status' ] );
		add_action( 'wp_head', [ $this, 'print_inline_styles' ], 20 );
	}

	/**
	 * Add hCaptcha.
	 *
	 * @param EM_Event $event Event.
	 *
	 * @return void
	 */
	public function add_hcaptcha( EM_Event $event ): void {
		$this->enqueue_scripts();

		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_id( $event->event_id ),
		];

		?>
		<div class="em-booking-section">
			<?php HCaptcha::form_display( $args ); ?>
		</div>
		<?php
	}

	/**
	 * Enqueue Events Manager script.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-events-manager$min.js",
			[ 'jquery' ],
			HCAPTCHA_VERSION,
			true
		);
	}

	/**
	 * Do not hold spaces without hCaptcha in Events Manager versions that do not limit holds.
	 *
	 * @param array|mixed $errors  Why the spaces are not available.
	 * @param EM_Booking  $booking Booking whose spaces are to be held.
	 *
	 * @return array
	 */
	public function verify_hold( $errors, EM_Booking $booking ): array {
		$errors = (array) $errors;

		if ( $errors || method_exists( EM_Booking_Intents::class, 'check_limits' ) ) {
			return $errors;
		}

		return array_filter( [ $this->check_hold( $booking ) ] );
	}

	/**
	 * Do not hold spaces without hCaptcha. The visitor can still book them, so it is not an error.
	 *
	 * @param string|mixed $message Why the spaces are not held. Empty to hold them.
	 * @param string|mixed $reason  Which limit of holds is reached.
	 * @param EM_Booking   $booking Booking whose spaces are to be held.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function limit_hold( $message, $reason, EM_Booking $booking ): string {
		$message = (string) $message;

		return '' === $message ? $this->check_hold( $booking ) : $message;
	}

	/**
	 * Tell the script how the check of a hold has ended.
	 *
	 * @param string|mixed $html Fields of the booking intent.
	 *
	 * @return string
	 */
	public function add_hold_status( $html ): string {
		$html = (string) $html;

		if ( ! $this->hold_status ) {
			return $html;
		}

		return $html . '<input type="hidden" class="' . self::HOLD_CLASS . '" value="' . esc_attr( $this->hold_status ) . '">';
	}

	/**
	 * Check hCaptcha before Events Manager holds spaces.
	 *
	 * @param EM_Booking $booking Booking whose spaces are to be held.
	 *
	 * @return string Why the spaces are not held. Empty to hold them.
	 */
	private function check_hold( EM_Booking $booking ): string {
		// The visitor can change the tickets of a hold, but cannot prolong it.
		if ( $this->has_hold( $booking ) ) {
			return '';
		}

		$id = $this->get_id( $booking->get_event_id() );

		if ( HCaptcha::is_protection_enabled( $id ) && '' === Request::filter_input( INPUT_POST, 'h-captcha-response' ) ) {
			// Spaces are usually selected before the challenge. It is not a failure to report.
			$this->hold_status = 'required';
		} elseif ( null === API::verify_post( self::NONCE, self::ACTION, $id ) ) {
			$this->hold_status = 'verified';

			// The visitor books the held spaces with the same response.
			BookingGrant::keep();

			return '';
		} else {
			$this->hold_status = 'refused';
		}

		return __( 'Please complete the hCaptcha to hold these spaces while you book.', 'hcaptcha-for-forms-and-more' );
	}

	/**
	 * Whether the visitor already holds spaces, for which hCaptcha has been verified.
	 *
	 * @param EM_Booking $booking Booking whose spaces are to be held.
	 *
	 * @return bool
	 */
	private function has_hold( EM_Booking $booking ): bool {
		$hold = EM_Booking_Intents::from_request();

		return (
			$hold instanceof EM_Booking &&
			$hold->is_intent() &&
			! EM_Booking_Intents::is_expired( $hold ) &&
			(int) $hold->event_id === (int) $booking->event_id &&
			(int) $hold->timeslot_id === (int) $booking->timeslot_id
		);
	}

	/**
	 * Verify hCaptcha.
	 *
	 * @param bool|mixed $validated Validated.
	 * @param EM_Booking $booking   Booking.
	 *
	 * @return bool
	 */
	public function verify( $validated, EM_Booking $booking ): bool {
		$event       = $booking->get_event();
		$expected_id = $this->get_id( $event instanceof EM_Event ? $event->event_id : 0 );
		$person      = $booking->get_person();
		$email       = $person->user_email ?? '';

		// Guest registration reads this native field after booking validation, while get_person() still has a placeholder.
		if ( ! is_user_logged_in() || EM_Bookings::is_registration_forced() ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Native booking controller verifies its nonce; the exact address is unslashed below.
			$native_email = $_REQUEST['user_email'] ?? null;

			if ( is_string( $native_email ) ) {
				$email = trim( wp_unslash( $native_email ) );
			}
		}

		$entry         = [
			'nonce_name'   => self::NONCE,
			'nonce_action' => self::ACTION,
			'expected_id'  => $expected_id,
		];
		$error_message = BookingGrant::verify( EntryData::with_emails( $entry, [ $email ] ) );

		if ( null === $error_message ) {
			return $validated;
		}

		$booking->add_error( $error_message );

		return false;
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
			'form_id' => $event_id,
		];
	}

	/**
	 * Print inline styles.
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	public function print_inline_styles(): void {
		/* language=CSS */
		$css = '
	.em-booking-section .h-captcha {
		margin-bottom: 0;
	}
';

		HCaptcha::css_display( $css );
	}
}
