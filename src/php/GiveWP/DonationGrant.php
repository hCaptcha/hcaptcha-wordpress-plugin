<?php
/**
 * Single-use proof for a legacy GiveWP form checked via AJAX.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\GiveWP;

use HCaptcha\Helpers\FormGrant;

/**
 * Carries an already verified hCaptcha response from GiveWP's AJAX check of a legacy form to the donation itself.
 */
class DonationGrant extends FormGrant {
	/**
	 * Private options prefix.
	 */
	protected const PREFIX = 'hcap_givewp_donation_';

	/**
	 * Grant lifetime, in seconds. A donor can approve a PayPal subscription between the check and the donation.
	 */
	protected const LIFETIME = 1200;

	/** Cron hook for expired grants. */
	public const CLEANUP_HOOK = 'hcap_givewp_donation_cleanup';
}
