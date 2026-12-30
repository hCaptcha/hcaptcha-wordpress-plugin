<?php
/**
 * EntryData class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Helpers;

/**
 * Maps submitted, non-secret form fields to anti-spam entry data.
 */
class EntryData {
	/**
	 * Attach email addresses selected and normalized by the native form handler.
	 *
	 * The top-level list is separate from submitted field names and labels.
	 * An explicit empty list identifies an email-free form, even if a text field is named "email".
	 *
	 * @param array $entry  Verification entry.
	 * @param array $emails Native email addresses, already unslashed and normalized.
	 *
	 * @return array
	 */
	public static function with_emails( array $entry, array $emails ): array {
		$entry['email_addresses'] = self::valid_emails( $emails );
		$entry['data']            = (array) ( $entry['data'] ?? [] );
		unset( $entry['data']['email'] );

		if ( $entry['email_addresses'] ) {
			$entry['data']['email'] = $entry['email_addresses'][0];
		}

		return $entry;
	}

	/**
	 * Attach addresses read from an existing account, not from the submitted form.
	 *
	 * The email policy answers for them only after the challenge is verified, so that a visitor
	 * cannot learn about the account without solving it.
	 *
	 * @param array $entry  Verification entry.
	 * @param array $emails Email addresses of the account, empty if there is no account.
	 *
	 * @return array
	 */
	public static function with_account_emails( array $entry, array $emails ): array {
		return self::with_emails( $entry, $emails ) + [ 'account_emails' => true ];
	}

	/**
	 * Get authoritative addresses, with the previous scalar contract as fallback.
	 *
	 * @param array $entry Verification entry.
	 *
	 * @return string[]
	 */
	public static function get_emails( array $entry ): array {
		if ( array_key_exists( 'email_addresses', $entry ) ) {
			return is_array( $entry['email_addresses'] ) ? self::valid_emails( $entry['email_addresses'] ) : [];
		}

		$email = $entry['data']['email'] ?? '';

		return is_string( $email ) && is_email( $email ) ? [ $email ] : [];
	}

	/**
	 * Retain valid scalar addresses without guessing aliases or altering native values.
	 *
	 * @param array $emails Native email addresses.
	 *
	 * @return string[]
	 */
	private static function valid_emails( array $emails ): array {
		$valid = [];
		$seen  = [];

		foreach ( $emails as $email ) {
			if ( ! is_string( $email ) ) {
				continue;
			}

			$separator = strrpos( $email, '@' );

			if ( false !== $separator && $separator > 0 && $separator < strlen( $email ) - 1 && ! isset( $seen[ $email ] ) ) {
				$valid[]        = $email;
				$seen[ $email ] = true;
			}
		}

		return $valid;
	}

	/**
	 * Remove fields identified as credentials, verification tokens, or payment data.
	 *
	 * @param array $data Form data.
	 *
	 * @return array
	 */
	public static function without_sensitive_fields( array $data ): array {
		$filtered = [];

		foreach ( $data as $key => $value ) {
			if ( is_resource( $value ) || is_object( $value ) || self::is_sensitive_field( (string) $key ) ) {
				continue;
			}

			$filtered[ $key ] = is_array( $value )
				? self::without_sensitive_fields( $value )
				: $value;
		}

		return $filtered;
	}

	/**
	 * Prepare an entry for anti-spam providers without request transport data.
	 *
	 * @param array $entry Verification entry.
	 *
	 * @return array
	 */
	public static function for_antispam( array $entry ): array {
		unset( $entry['post_data'], $entry['email_addresses'], $entry['account_emails'] );

		return self::without_sensitive_fields( $entry );
	}

	/**
	 * Check whether a field name identifies a secret or payment value.
	 *
	 * @param string $key Field name.
	 *
	 * @return bool
	 * @noinspection UnnecessaryCastingInspection
	 */
	public static function is_sensitive_field( string $key ): bool {
		if ( preg_match( '/password|passwd|passcode|pwd|token|nonce|secret|captcha|csrf|cvv|cvc|csc|iban|swift|routing|stripe|paypal|authorization|authentication/i', $key ) ) {
			return true;
		}

		$key = (string) preg_replace( '/([A-Z]+)([A-Z][a-z])/', '$1_$2', $key );
		$key = (string) preg_replace( '/([a-z])([A-Z])/', '$1_$2', $key );

		return (bool) preg_match(
			'/(?:^|[^a-z0-9])(?:(?:user|customer|account)?password\d*|passwd|passcode|pwd|pass\d*|' .
			'(?:access|refresh|session|api)?token|nonce|secret|(?:h|re)?captcha|csrf|' .
			'verification|security|payment|card(?:number|holder|expiry|expiration|security|code)?|cvv|cvc|csc|' .
			'iban|swift|routing|sort[_-]?code|expiry|expiration|exp[_-]?(?:month|year|date)|stripe|paypal|' .
			'bank(?:account|details|number)?|(?:account|acct)[_-]?(?:number|num)|' .
			'credit(?:card)?|debit(?:card)?|transaction|authorization|authentication|pin|otp|2fa|auth|cc)' .
			'(?:$|[^a-z0-9])|(?:^|[^a-z0-9])(?:api|access|private|license)[_-]?key(?:$|[^a-z0-9])/i',
			$key
		);
	}

	/**
	 * Add a submitted field without overwriting another field with the same label.
	 *
	 * @param array  $data     Entry data.
	 * @param string $label    Field label or name.
	 * @param mixed  $value    Submitted value.
	 * @param string $field_id Stable field identifier.
	 *
	 * @return void
	 */
	public static function add_field( array &$data, string $label, $value, string $field_id = '' ): void {
		$key = trim( $label );

		if ( '' === $key ) {
			$key = $field_id;
		}

		if ( '' === $key ) {
			return;
		}

		if ( array_key_exists( $key, $data ) ) {
			$key .= ' [' . ( '' !== $field_id ? $field_id : count( $data ) ) . ']';
		}

		while ( array_key_exists( $key, $data ) ) {
			$key .= ' [2]';
		}

		$data[ $key ] = $value;
	}

	/**
	 * Add a composed name without replacing a submitted field named "name".
	 *
	 * @param array $data  Entry data.
	 * @param array $parts Name parts.
	 *
	 * @return void
	 */
	public static function add_name( array &$data, array $parts ): void {
		$name = trim( implode( ' ', array_filter( $parts, 'is_scalar' ) ) );

		if ( '' !== $name && ! array_key_exists( 'name', $data ) ) {
			$data['name'] = $name;
		}
	}

	/**
	 * Check whether a field type represents submitted content.
	 *
	 * @param string $type Field type.
	 *
	 * @return bool
	 */
	public static function is_content_field_type( string $type ): bool {
		return '' !== $type && ! in_array( strtolower( $type ), [ 'submit', 'button', 'reset', 'hidden', 'file', 'upload', 'html' ], true ) &&
			! self::is_sensitive_field( $type );
	}

	/**
	 * Check field metadata for secret or payment indicators.
	 *
	 * @param string ...$fields Field names, types or labels.
	 *
	 * @return bool
	 */
	public static function has_sensitive_field( string ...$fields ): bool {
		foreach ( $fields as $field ) {
			if ( self::is_sensitive_field( $field ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check that a field has a usable name and no sensitive metadata.
	 *
	 * @param string $key       Entry key.
	 * @param string ...$fields Field names, types or labels.
	 *
	 * @return bool
	 */
	public static function is_safe_field( string $key, string ...$fields ): bool {
		return '' !== $key && ! self::has_sensitive_field( $key, ...$fields );
	}

	/**
	 * Get mapped and additional non-secret fields from the current POST request.
	 *
	 * @param array $field_map Entry key => submitted field name(s).
	 *
	 * @return array
	 */
	public static function from_post( array $field_map ): array {
		// The hCaptcha nonce is verified by API::verify() after this data is collected.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return self::from_array( wp_unslash( $_POST ), $field_map );
	}

	/**
	 * Get mapped and additional non-secret fields from a submission.
	 *
	 * Configured aliases use canonical entry keys. Additional non-secret fields keep their submitted names,
	 * so custom form fields remain available for anti-spam checks.
	 *
	 * @param array $submission Submitted form fields, already unslashed.
	 * @param array $field_map  Entry key => submitted field name(s).
	 *
	 * @return array
	 */
	public static function from_array( array $submission, array $field_map ): array {
		$data         = [];
		$mapped_names = [];

		foreach ( $field_map as $entry_key => $field_names ) {
			$mapped_names[] = (array) $field_names;
			$value          = self::first_value( $submission, (array) $field_names, $entry_key );

			if ( null !== $value ) {
				$data[ $entry_key ] = $value;
			}
		}

		$mapped_names = array_merge( ...$mapped_names );

		if ( ! isset( $data['name'] ) ) {
			$name = trim( ( $data['first_name'] ?? '' ) . ' ' . ( $data['last_name'] ?? '' ) );

			if ( '' !== $name ) {
				$data['name'] = $name;
			}
		}

		foreach ( $submission as $key => $value ) {
			$key = (string) $key;

			if ( in_array( $key, $mapped_names, true ) || ! self::is_safe_field( $key ) || self::is_transport_field( $key ) ) {
				continue;
			}

			$value = self::sanitize_additional_value( $key, $value, ! $field_map );

			if ( null !== $value && '' !== $value && [] !== $value ) {
				self::add_field( $data, $key, $value );
			}
		}

		return $data;
	}

	/**
	 * Sanitize scalar and array field values while discarding objects.
	 *
	 * @param mixed $value Submitted value.
	 *
	 * @return array|string|null
	 */
	public static function sanitize_value( $value ) {
		if ( is_array( $value ) ) {
			$result = [];

			foreach ( $value as $key => $item ) {
				if ( self::is_sensitive_field( (string) $key ) ) {
					continue;
				}

				$sanitized = self::sanitize_value( $item );

				if ( null !== $sanitized ) {
					$result[ $key ] = $sanitized;
				}
			}

			return $result;
		}

		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : null;
	}

	/**
	 * Exclude request transport controls from custom form data.
	 *
	 * @param string $key Submitted field name.
	 *
	 * @return bool
	 */
	private static function is_transport_field( string $key ): bool {
		return 1 === preg_match( '/^(?:hcap[_-]|hcaptcha[_-]|g-recaptcha|_wp|wp-submit$|submit$|redirect|data$|post_data$|formData$|fields$|bbp_(?:topic|reply|forum)_id$)/i', $key );
	}

	/**
	 * Find the first non-empty scalar field from the configured aliases.
	 *
	 * @param array  $submission Submitted form fields.
	 * @param array  $field_names Submitted field names.
	 * @param string $entry_key Entry key.
	 *
	 * @return array|string|null
	 */
	private static function first_value( array $submission, array $field_names, string $entry_key ) {
		foreach ( $field_names as $field_name ) {
			$value = $submission[ $field_name ] ?? null;

			if ( is_array( $value ) && ! in_array( $entry_key, [ 'email', 'username', 'first_name', 'last_name', 'name' ], true ) ) {
				$value = self::sanitize_value( $value );

				if ( $value ) {
					return $value;
				}
			}

			if ( ! is_scalar( $value ) ) {
				continue;
			}

			$value = 'email' === $entry_key
				? sanitize_email( (string) $value )
				: sanitize_text_field( (string) $value );

			if ( '' !== $value ) {
				return $value;
			}
		}

		return null;
	}

	/**
	 * Preserve literal percent escapes in the local part of a canonical mailbox.
	 *
	 * @param string $key       Submitted field name.
	 * @param mixed  $value     Submitted value.
	 * @param bool   $unmapped Whether the form has no aliases.
	 *
	 * @return mixed
	 */
	private static function sanitize_additional_value( string $key, $value, bool $unmapped ) {
		if ( $unmapped && 'email' === $key && is_string( $value ) && is_email( $value ) ) {
			return $value;
		}

		return self::sanitize_value( $value );
	}

	/**
	 * Convert only the domain as the native mail consumer does.
	 *
	 * @param string $address Original mailbox.
	 * @param int    $flags   UTS 46 conversion profile.
	 */
	public static function ascii_mailbox( string $address, int $flags = 0 ): string {
		$at = strrpos( $address, '@' );
		if ( false === $at || ! function_exists( 'idn_to_ascii' ) || ! defined( 'INTL_IDNA_VARIANT_UTS46' ) ) {
			return $address;
		}

		$domain = substr( $address, $at + 1 );
		if ( '' === $domain || ! preg_match( '/[^\x00-\x7f]/', $domain ) ) {
			return $address;
		}

		$ascii = idn_to_ascii( $domain, $flags, INTL_IDNA_VARIANT_UTS46 );

		return $ascii ? substr( $address, 0, $at + 1 ) . $ascii : $address;
	}
}
