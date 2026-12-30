<?php
/**
 * Single-use proof for an EDD purchase form checked via AJAX.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\EasyDigitalDownloads;

use HCaptcha\Helpers\FormGrant;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\HCaptcha;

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

	/**
	 * Carry one accepted card or wallet checkout to Stripe's final callback after native validation succeeded.
	 *
	 * @param array $form Verified native form.
	 *
	 * @return bool
	 */
	public static function keep_stripe( array $form ): bool {
		$response = $form['h-captcha-response'] ?? '';

		return is_string( $response ) && '' !== $response && self::issue(
			'stripe-final:' . sanitize_text_field( $response ),
			self::stripe_binding( $form ),
			API::get_siteverify_response()
		);
	}

	/**
	 * Consume the Stripe checkout proof once, or require a fresh response for a direct callback.
	 *
	 * @param array $entry Verification entry.
	 *
	 * @return string|null
	 */
	public static function verify_stripe( array $entry ): ?string {
		$form     = $entry['post_data'];
		$response = $form['h-captcha-response'] ?? '';
		$proof    = is_string( $response ) && '' !== $response
			? self::redeem( 'stripe-final:' . sanitize_text_field( $response ), self::stripe_binding( $form ) )
			: null;

		if ( ! $proof ) {
			return API::verify( $entry );
		}

		// Native validation can have logged in the buyer after the guest's nonce was checked.
		unset( $entry['nonce_name'], $entry['nonce_action'] );

		return API::verify_preverified( $entry, $proof );
	}

	/**
	 * Bind the final callback to the buyer and the same signed checkout widget.
	 *
	 * @param array $form Native form fields.
	 *
	 * @return array
	 */
	private static function stripe_binding( array $form ): array {
		return [
			'user_id'  => get_current_user_id(),
			'widget'   => $form[ HCaptcha::HCAPTCHA_WIDGET_ID ] ?? '',
			'site_key' => hcaptcha()->settings()->get_site_key(),
		];
	}
}
