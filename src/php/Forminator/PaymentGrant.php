<?php
/**
 * Single-use proof for Forminator payment preparation.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Forminator;

use HCaptcha\Helpers\VerificationGrant;

/**
 * Carries an already verified hCaptcha response to Forminator's final form submission.
 */
class PaymentGrant extends VerificationGrant {
	/**
	 * Private options prefix.
	 */
	protected const PREFIX = 'hcap_forminator_payment_';

	/**
	 * Grant lifetime, in seconds.
	 */
	protected const LIFETIME = 600;

	/** Cron hook for expired grants. */
	public const CLEANUP_HOOK = 'hcap_forminator_payment_cleanup';
}
