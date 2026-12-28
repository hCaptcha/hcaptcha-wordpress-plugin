<?php
/**
 * Single-use proof for an EDD purchase form checked via AJAX.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\EasyDigitalDownloads;

use HCaptcha\Helpers\FormGrant;

/**
 * Carries an already verified hCaptcha response from EDD's AJAX check of the purchase form to the purchase itself.
 */
class CheckoutGrant extends FormGrant {
	/**
	 * Private options prefix.
	 */
	protected const PREFIX = 'hcap_edd_checkout_';

	/**
	 * Grant lifetime, in seconds.
	 */
	protected const LIFETIME = 300;

	/** Cron hook for expired grants. */
	public const CLEANUP_HOOK = 'hcap_edd_checkout_cleanup';
}
