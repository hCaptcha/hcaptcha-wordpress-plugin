<?php
/**
 * LearnPress REST verification.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\LearnPress;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use WP_Error;
use WP_REST_Request;

/** Check only the REST request being dispatched, including inside a batch. */
trait RestVerification {

	/**
	 * Verify the proof before invoking the corresponding LearnPress JWT controller.
	 *
	 * @param mixed           $response Earlier REST response.
	 * @param array           $handler  Matched route handler.
	 * @param WP_REST_Request $request  REST request.
	 *
	 * @return mixed
	 */
	public function verify_rest( $response, array $handler, WP_REST_Request $request ) {
		$id = $this->get_expected_id();

		if (
			null !== $response ||
			'POST' !== $request->get_method() ||
			! preg_match( self::REST_ROUTE, $request->get_route() ) ||
			/** This filter is documented in src/php/Helpers/HCaptcha.php. */
			! apply_filters( 'hcap_protect_form', true, $id['source'], $id['form_id'] )
		) {
			return $response;
		}

		if ( $this instanceof Checkout && is_user_logged_in() ) {
			$emails = [ wp_get_current_user()->user_email ];
			if ( class_exists( \LearnPress::class ) ) {
				$emails[] = \LearnPress::instance()->checkout()->get_checkout_email();
			}
		} else {
			$email  = $request->get_param( 'email' );
			$emails = is_string( $email ) ? [ sanitize_email( $email ) ] : [];
		}

		$entry = EntryData::with_emails( [], $emails );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Restored immediately after verification.
		$original = $_POST;
		$_POST    = wp_slash( $request->get_params() );

		try {
			$error = API::verify_post( self::NONCE, self::ACTION, $id, $entry );
		} finally {
			$_POST = $original;
		}

		return null === $error ? $response : new WP_Error( 'invalid_hcaptcha', $error, [ 'status' => 400 ] );
	}
}
