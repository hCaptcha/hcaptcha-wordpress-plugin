<?php
/**
 * Single-use proof for a booking of held spaces.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\EventsManager;

use HCaptcha\Helpers\FormGrant;

/**
 * Carries an already verified hCaptcha response from the hold of spaces to the booking itself.
 */
class BookingGrant extends FormGrant {
	/**
	 * Private options prefix.
	 */
	protected const PREFIX = 'hcap_em_booking_';

	/**
	 * Grant lifetime, in seconds. The response in the form expires earlier.
	 */
	protected const LIFETIME = 300;

	/** Cron hook for expired grants. */
	public const CLEANUP_HOOK = 'hcap_em_booking_cleanup';
}
