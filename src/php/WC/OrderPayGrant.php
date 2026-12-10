<?php
/**
 * Single-use proof for a Pay for Order request paid through a REST route.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\WC;

use HCaptcha\Helpers\VerificationGrant;

/**
 * Carries an already verified hCaptcha response to the order payment form submission
 * that follows a gateway's REST payment.
 */
class OrderPayGrant extends VerificationGrant {
	/**
	 * Private options prefix.
	 */
	protected const PREFIX = 'hcap_wc_order_pay_';

	/**
	 * Grant lifetime, in seconds. It covers a 3D Secure confirmation.
	 */
	protected const LIFETIME = 1200;

	/** Cron hook for expired grants. */
	public const CLEANUP_HOOK = 'hcap_wc_order_pay_cleanup';
}
