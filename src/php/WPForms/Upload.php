<?php
/**
 * WPForms temporary upload grants.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\WPForms;

/** Keep chunk authorizations and the visitor's upload allowance in one expiring record. */
final class Upload {
	/** Charge the declared file size at initialization, including abandoned uploads. */
	private const WINDOW = 15 * MINUTE_IN_SECONDS;

	/** Keep an authorization while the browser sends a long queue of files over a slow connection. */
	private const LIFETIME = 3 * HOUR_IN_SECONDS;

	/** An address may start this many uploads in the window, unless the field needs more. */
	private const MAX_FILES = 100;

	/** An address may start uploading this many bytes in the window, unless the field needs more. */
	private const MAX_SIZE = GB_IN_BYTES;

	/** Visitors with the same address who may use everything that the field allows in the window. */
	private const VISITORS = 3;

	/**
	 * Reserve a file or check a subsequent chunk against the same form, field and upload.
	 *
	 * @param int    $form Form ID.
	 * @param int    $field Field ID.
	 * @param string $uuid Dropzone upload identifier.
	 * @param string $stage Native action.
	 * @param int    $bytes File size at initialization, actual chunk size on upload.
	 * @param int    $offset Byte offset of a chunk.
	 * @param array  $settings Saved field settings.
	 */
	public static function allow( int $form, int $field, string $uuid, string $stage, int $bytes, int $offset = 0, array $settings = [] ): bool {
		if ( $form <= 0 || $field <= 0 || ! wp_is_uuid( $uuid ) || $bytes < 0 || $offset < 0 ) {
			return false;
		}

		$visitor = self::visitor( 'wpforms_upload_chunk_init' === $stage );

		if ( '' === $visitor ) {
			return false;
		}

		$key = 'hcap_wpf_' . wp_hash( $visitor );
		$id  = wp_hash( "$form:$field:$uuid" );

		return self::reserve( $key, $id, $stage, $bytes, $offset, self::get_limits( $form, $field, $settings ) );
	}

	/**
	 * Get how much one address may start uploading in the window. An address can be shared by an office or a network.
	 *
	 * @param int   $form Form ID.
	 * @param int   $field Field ID.
	 * @param array $settings Saved field settings.
	 *
	 * @return array{files: int, size: int|float}
	 */
	private static function get_limits( int $form, int $field, array $settings ): array {
		$files  = self::VISITORS * max( 1, (int) ( $settings['max_file_number'] ?? 1 ) );
		$size   = (float) preg_replace( '/[^0-9.]/', '', (string) ( $settings['max_size'] ?? '' ) ) * MB_IN_BYTES;
		$size   = $files * ( $size ? min( $size, wp_max_upload_size() ) : wp_max_upload_size() );
		$limits = [
			'files' => max( self::MAX_FILES, $files ),
			'size'  => max( self::MAX_SIZE, $size ),
		];

		/**
		 * Filters how much one address may start uploading to WPForms in 15 minutes.
		 *
		 * @param array $limits Limits: 'files' is the number of files, 'size' is their total size in bytes.
		 * @param int   $form   Form ID.
		 * @param int   $field  Field ID.
		 */
		return (array) apply_filters( 'hcap_wpforms_upload_limits', $limits, $form, $field ) + $limits;
	}

	/**
	 * Serialize concurrent initializations and parallel chunks, including with an external object cache.
	 *
	 * @param string $key Visitor key.
	 * @param string $id File key.
	 * @param string $stage Native action.
	 * @param int    $bytes Declared or uploaded bytes.
	 * @param int    $offset Chunk offset.
	 * @param array  $limits Limits for the visitor.
	 */
	private static function reserve( string $key, string $id, string $stage, int $bytes, int $offset, array $limits ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 2)', $key ) );

		// Only 0 means that the lock is taken. A database without named locks, such as SQLite, returns something else.
		if ( '0' === (string) $locked ) {
			return false;
		}

		try {
			$files = array_filter(
				(array) get_transient( $key ),
				static function ( $file ): bool {
					return ( $file['expires'] ?? 0 ) > time();
				}
			);

			$file = $files[ $id ] ?? null;
			$new  = 'wpforms_upload_chunk_init' === $stage
				? self::start( $file, $files, $bytes, $limits )
				: self::proceed( $file, $stage, $bytes, $offset );

			if ( ! $new ) {
				return false;
			}

			$files[ $id ] = $new;

			// WordPress reports a failure when the value has not changed.
			return $new === $file || set_transient( $key, $files, self::LIFETIME );
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) );
		}
	}

	/**
	 * Start a file within the visitor's allowance.
	 *
	 * @param array|null $file Known file.
	 * @param array      $files Files of the visitor.
	 * @param int        $bytes Declared bytes.
	 * @param array      $limits Limits for the visitor.
	 *
	 * @return array|null
	 */
	private static function start( ?array $file, array $files, int $bytes, array $limits ): ?array {
		$recent = array_filter(
			$files,
			static function ( $file ): bool {
				return $file['created'] > time() - self::WINDOW;
			}
		);

		if ( $file || ! $bytes || count( $recent ) >= $limits['files'] || $bytes + array_sum( array_column( $recent, 'size' ) ) > $limits['size'] ) {
			return null;
		}

		return [
			'size'    => $bytes,
			'chunks'  => [],
			'created' => time(),
			'expires' => time() + self::LIFETIME,
		];
	}

	/**
	 * Accept a chunk of a started file, or its completion.
	 *
	 * @param array|null $file Known file.
	 * @param string     $stage Native action.
	 * @param int        $bytes Uploaded bytes.
	 * @param int        $offset Chunk offset.
	 *
	 * @return array|null
	 */
	private static function proceed( ?array $file, string $stage, int $bytes, int $offset ): ?array {
		if ( ! $file ) {
			return null;
		}

		if ( 'wpforms_file_chunks_uploaded' === $stage ) {
			// The browser asks again when it gets no answer. Only the allowance has to be remembered now.
			return array_merge(
				$file,
				[
					'chunks'  => null,
					'expires' => time() + self::WINDOW,
				]
			);
		}

		if ( ! $bytes || ! is_array( $file['chunks'] ) || $offset + $bytes > $file['size'] ) {
			return null;
		}

		// WPForms stores chunks by their offset, so a chunk sent again after a network failure replaces the first one.
		$file['chunks'][ $offset ] = $bytes;
		$file['expires']           = time() + self::LIFETIME;

		return array_sum( $file['chunks'] ) <= $file['size'] ? $file : null;
	}

	/**
	 * Keep the shared public IP budget, using only the configured trusted proxy chain.
	 * Without a public address, scope the budget to the account or a signed browser session.
	 *
	 * @param bool $init Whether a verified initialization can issue a new cookie.
	 */
	private static function visitor( bool $init ): string {
		$ip = hcap_get_user_ip();

		if ( $ip ) {
			return $ip;
		}

		if ( is_user_logged_in() ) {
			return 'user:' . get_current_user_id();
		}

		$name  = 'hcap_wpf_session_' . get_current_blog_id();
		$value = sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ?? '' ) );
		$parts = explode( '.', $value, 2 );

		if ( wp_is_uuid( $parts[0] ) && hash_equals( wp_hash( $name . $parts[0] ), $parts[1] ?? '' ) ) {
			return 'session:' . $parts[0];
		}

		if ( ! $init ) {
			return '';
		}

		$id      = wp_generate_uuid4();
		$value   = $id . '.' . wp_hash( $name . $id );
		$options = [
			'path'     => COOKIEPATH ?: '/',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		];

		if ( ! setcookie( $name, $value, $options ) ) {
			return '';
		}

		$_COOKIE[ $name ] = $value;

		return 'session:' . $id;
	}
}
