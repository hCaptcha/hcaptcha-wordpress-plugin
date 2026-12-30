<?php
/**
 * Single-use verification of a SupportCandy chatbot ticket.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\SupportCandy;

use HCaptcha\Helpers\VerificationGrant;

/** Keep successful verification separate from the cached chat state. */
class ChatbotGrant extends VerificationGrant {
	/** Private options prefix. */
	protected const PREFIX = 'hcap_supportcandy_chat_';

	/** Match the lifetime of the chat verification state. */
	protected const LIFETIME = 3600;

	/** Cleanup hook for expired records. */
	public const CLEANUP_HOOK = 'hcap_supportcandy_chat_cleanup';

	/**
	 * Give each accepted response its own proof, so a changed chat binding can receive a new challenge.
	 *
	 * @param string $chat_id Native chat identity.
	 * @param string $response Accepted hCaptcha response.
	 * @param array  $binding Current account and form configuration.
	 * @param array  $siteverify Verified remote verdict.
	 * @return string Opaque proof ID, or an empty string on failure.
	 */
	public static function issue_for_chat( string $chat_id, string $response, array $binding, array $siteverify ): string {
		if ( '' === $chat_id || '' === $response ) {
			return '';
		}
		$id = hash_hmac( 'sha256', $response, wp_salt() );

		return self::restore_for_chat( $chat_id, $id, $binding, $siteverify ) ? $id : '';
	}

	/**
	 * Atomically claim this response for its original chat and current configuration.
	 *
	 * @param string $chat_id Native chat identity.
	 * @param string $id Opaque proof ID.
	 * @param array  $binding Current account and form configuration.
	 * @return array|null
	 */
	public static function redeem_for_chat( string $chat_id, string $id, array $binding ): ?array {
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $id ) ) {
			return null;
		}

		return parent::redeem( $id, [ $chat_id, $binding ] );
	}

	/**
	 * Return an unconsumed proof when native confirmation or email correction is still needed.
	 *
	 * @param string $chat_id Native chat identity.
	 * @param string $id Opaque proof ID.
	 * @param array  $binding Current account and form configuration.
	 * @param array  $siteverify Verified remote verdict.
	 * @return bool
	 */
	public static function restore_for_chat( string $chat_id, string $id, array $binding, array $siteverify ): bool {
		return '' !== $chat_id && 1 === preg_match( '/^[a-f0-9]{64}$/D', $id ) &&
			parent::issue( $id, [ $chat_id, $binding ], $siteverify );
	}
}
