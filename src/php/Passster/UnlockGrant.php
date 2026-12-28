<?php
/**
 * Single-use proof for the Passster hash request following an unlock.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Passster;

use HCaptcha\Helpers\VerificationGrant;

/**
 * Keep the proof valid only for the immediate follow-up.
 */
class UnlockGrant extends VerificationGrant {
	/** Private options prefix. */
	protected const PREFIX = 'hcap_passster_unlock_';

	/** Lifetime in seconds. */
	protected const LIFETIME = 60;

	/** Cron hook for expired grants. */
	public const CLEANUP_HOOK = 'hcap_passster_unlock_cleanup';
}
