<?php
/**
 * Single-use proof for a form checked via AJAX.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Helpers;

/**
 * Carries an already verified hCaptcha response from the AJAX check of a form to the submission of the same form.
 */
abstract class FormGrant extends VerificationGrant {
	/**
	 * Keep the proof of the posted response for the submission.
	 *
	 * @return bool Whether the grant was stored.
	 */
	public static function keep(): bool {
		return self::issue( self::get_field( 'h-captcha-response' ), self::get_binding(), API::get_siteverify_response() );
	}

	/**
	 * Verify the form, which could have already been checked via AJAX.
	 *
	 * @param array $entry Verification entry.
	 *
	 * @return string|null Null on success, error message on failure.
	 */
	public static function verify( array $entry ): ?string {
		$proof = self::redeem( self::get_field( 'h-captcha-response' ), self::get_binding() );

		if ( ! $proof ) {
			return API::verify( $entry );
		}

		// The AJAX check has verified the nonce of the form, and could have logged in the user after that.
		unset( $entry['nonce_name'], $entry['nonce_action'] );

		return API::verify_preverified( $entry, $proof );
	}

	/**
	 * Bind a verified response to the user, the rendered widget, which is signed for its form, and the site key.
	 *
	 * @return array
	 */
	private static function get_binding(): array {
		return [
			'user_id'  => get_current_user_id(),
			'widget'   => self::get_field( HCaptcha::HCAPTCHA_WIDGET_ID ),
			'site_key' => hcaptcha()->settings()->get_site_key(),
		];
	}

	/**
	 * Read a posted text field.
	 *
	 * @param string $name Field name.
	 *
	 * @return string
	 */
	private static function get_field( string $name ): string {
		$value = Request::filter_input( INPUT_POST, $name );

		return is_string( $value ) ? $value : '';
	}
}
