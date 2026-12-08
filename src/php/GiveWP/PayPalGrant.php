<?php
/**
 * Single-use proof for GiveWP PayPal order creation.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\GiveWP;

use HCaptcha\Helpers\VerificationGrant;

/**
 * Carries an already verified hCaptcha response to GiveWP's final donation request.
 */
class PayPalGrant extends VerificationGrant {
	/**
	 * Private options prefix.
	 */
	protected const PREFIX = 'hcap_givewp_paypal_';

	/**
	 * Grant lifetime, in seconds.
	 */
	protected const LIFETIME = 1200;

	/** Cron hook for expired grants. */
	protected const CLEANUP_HOOK = 'hcap_givewp_paypal_cleanup';
}
