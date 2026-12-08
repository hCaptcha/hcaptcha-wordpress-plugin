<?php
/**
 * Wordfence login verification grant.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Wordfence;

use HCaptcha\Helpers\VerificationGrant;

/**
 * Carry one verified challenge from password preflight to the final login.
 */
class LoginGrant extends VerificationGrant {
	/** Private option namespace. */
	protected const PREFIX = 'hcap_wf_login_';

	/** Allow five minutes to enter a second factor. */
	protected const LIFETIME = 300;

	/** Cron hook for expired grants. */
	public const CLEANUP_HOOK = 'hcap_wf_login_cleanup';
}
