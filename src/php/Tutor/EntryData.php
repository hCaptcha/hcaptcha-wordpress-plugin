<?php
/**
 * EntryData class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tutor;

use HCaptcha\Helpers\EntryData as FormEntryData;
use Tutor\Models\BillingModel;

/**
 * Read non-secret Tutor LMS form fields for anti-spam checks.
 */
class EntryData {

	/**
	 * Get login form data.
	 *
	 * @return array
	 */
	public static function login(): array {
		return self::post_fields( [ 'log' ] );
	}

	/**
	 * Get registration form data.
	 *
	 * @return array
	 */
	public static function registration(): array {
		$data = self::post_fields( [ 'first_name', 'last_name', 'user_login', 'email' ] );

		// Tutor reads the merged request through input_old() and applies its text sanitizer.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- Protected by the registration verifier.
		$request = self::native_fields( $_REQUEST + $_POST );
		$email   = sanitize_text_field( wp_unslash( $request['email'] ?? '' ) );
		if ( '' !== $email ) {
			$data['email'] = $email;
		}

		return self::add_name( $data, 'first_name', 'last_name' );
	}

	/**
	 * Get lost-password form data.
	 *
	 * @return array
	 */
	public static function lost_password(): array {
		return self::post_fields( [ 'user_login' ] );
	}

	/**
	 * Get checkout form data.
	 *
	 * @return array
	 */
	public static function checkout(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Protected by the checkout verifier.
		$input  = self::native_fields( $_POST );
		$fields = [ 'billing_first_name', 'billing_last_name', 'billing_email' ];
		$data   = FormEntryData::from_array( wp_unslash( $input ), array_combine( $fields, $fields ) );
		unset( $data['email'] );

		// Tutor updates only supplied fields and retains the current customer's other billing values.
		$email_supplied = array_key_exists( 'billing_email', $input );

		if ( class_exists( BillingModel::class ) && ! $email_supplied && get_current_user_id() ) {
			$billing = ( new BillingModel() )->get_info( get_current_user_id() );

			if ( $billing && isset( $billing->billing_email ) && is_string( $billing->billing_email ) ) {
				$data['billing_email'] = $billing->billing_email;
			}
		}

		if ( isset( $data['billing_email'] ) && is_string( $data['billing_email'] ) ) {
			$data['email'] = $data['billing_email'];
		}

		return self::add_name( $data, 'billing_first_name', 'billing_last_name' );
	}

	/**
	 * Read and sanitize scalar POST fields.
	 *
	 * @param string[] $fields Field names.
	 *
	 * @return array
	 */
	private static function post_fields( array $fields ): array {
		$field_map = [];

		foreach ( $fields as $field ) {
			$field_map[ $field ] = $field;
		}

		return FormEntryData::from_post( $field_map );
	}

	/**
	 * Add a name assembled from sanitized form fields.
	 *
	 * @param array  $data       Form data.
	 * @param string $first_name First name field.
	 * @param string $last_name  Last name field.
	 *
	 * @return array
	 */
	private static function add_name( array $data, string $first_name, string $last_name ): array {
		$name = trim( ( $data[ $first_name ] ?? '' ) . ' ' . ( $data[ $last_name ] ?? '' ) );

		if ( '' !== $name ) {
			$data['name'] = $name;
		}

		return $data;
	}

	/**
	 * Match Tutor Input::sanitize_array() key handling and overwrite order.
	 *
	 * @param array $input Original slashed values.
	 *
	 * @return array
	 */
	private static function native_fields( array $input ): array {
		$fields = [];
		foreach ( $input as $key => $value ) {
			$fields[ is_array( $value ) ? $key : sanitize_text_field( $key ) ] = $value;
		}

		return $fields;
	}
}
