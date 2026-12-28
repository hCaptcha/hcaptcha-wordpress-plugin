<?php
/**
 * Single-use proof for a file that Ninja Forms receives in chunks.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\NF;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\VerificationGrant;

/**
 * Carries an already verified hCaptcha response from one chunk of a file to the next one.
 */
class UploadGrant extends VerificationGrant {
	/**
	 * Private options prefix.
	 */
	protected const PREFIX = 'hcap_nf_upload_';

	/**
	 * Grant lifetime, in seconds. Ninja Forms keeps a temporary file for the same time.
	 */
	protected const LIFETIME = 3600;

	/** Cron hook for expired grants. */
	public const CLEANUP_HOOK = 'hcap_nf_upload_cleanup';

	/**
	 * Verify a file or its first chunk. Each next chunk uses the grant issued after the previous one.
	 *
	 * @param array $entry    Verification entry.
	 * @param int   $field_id File field ID.
	 *
	 * @return string|null Null on success, error message on failure.
	 */
	public static function verify( array $entry, int $field_id ): ?string {
		// Ninja Forms parses the range, such as 'bytes 0-524287/2000000', in the same way.
		$range = preg_split( '/\D+/', self::get_header( 'HTTP_CONTENT_RANGE' ) );
		$chunk = [
			'form_id'  => (int) $entry['expected_id']['form_id'],
			'field_id' => $field_id,
			'total'    => (int) ( $range[3] ?? 0 ),
			'offset'   => (int) ( $range[1] ?? 0 ),
			'file'     => '',
		];
		$proof = null;

		if ( $chunk['offset'] ) {
			$chunk['file'] = self::get_temporary_name();
			$proof         = self::redeem( implode( '|', $chunk ), $chunk );
		}

		if ( ! $proof ) {
			$error = API::verify( $entry );

			if ( null !== $error ) {
				return $error;
			}

			$proof = API::get_siteverify_response();
		}

		// Ninja Forms answers after it has checked and stored the chunk.
		add_action(
			'ninja_forms_before_response',
			static function ( $data ) use ( $chunk, $proof ) {
				self::allow_next( $chunk, (array) ( $data['files'] ?? [] ), $proof );
			}
		);

		return null;
	}

	/**
	 * Issue the grant for the next chunk of the same file.
	 *
	 * @param array $chunk Stored chunk.
	 * @param array $files Files in the response of Ninja Forms.
	 * @param array $proof Verified siteverify response.
	 *
	 * @return void
	 */
	private static function allow_next( array $chunk, array $files, array $proof ): void {
		$file = 1 === count( $files ) ? current( $files ) : [];

		// Ninja Forms adds the key to a stored file.
		if ( ! isset( $file['new_tmp_key'] ) ) {
			return;
		}

		$chunk['offset'] += (int) $file['size'];
		$chunk['file']    = $file['tmp_name'];

		if ( $chunk['offset'] < $chunk['total'] ) {
			self::issue( implode( '|', $chunk ), $chunk, $proof );
		}
	}

	/**
	 * Get the name of the temporary file to which Ninja Forms appends the chunk.
	 *
	 * @return string Empty string if Ninja Forms could create another file.
	 */
	private static function get_temporary_name(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- The name is compared with the one in the grant.
		$file = 1 === count( $_FILES ) ? current( $_FILES ) : [];

		// Repeat the native code: a field named after the file, which is in the header, has the temporary name.
		$name = preg_replace( '/(^[^"]+")|("$)/', '', self::get_header( 'HTTP_CONTENT_DISPOSITION' ) );
		$name = rtrim( rawurldecode( $name ), '\\' );

		if ( ! $name || 1 !== count( (array) ( $file['name'] ?? [] ) ) ) {
			return '';
		}

		$key            = strtolower( str_replace( [ ' ', '.' ], '_', $name ) );
		$temporary_name = wp_unslash( $_POST[ $key ] ?? '' );
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput

		return is_string( $temporary_name ) ? $temporary_name : '';
	}

	/**
	 * Get a request header exactly as Ninja Forms reads it.
	 *
	 * @param string $name Name in $_SERVER.
	 *
	 * @return string
	 */
	private static function get_header( string $name ): string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return (string) ( $_SERVER[ $name ] ?? '' );
	}
}
