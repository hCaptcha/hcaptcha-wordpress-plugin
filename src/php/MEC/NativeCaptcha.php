<?php
/**
 * Modern Events Calendar native CAPTCHA coordination.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MEC;

/**
 * Disable MEC CAPTCHA only on forms protected by hCaptcha.
 */
class NativeCaptcha {
	/**
	 * Register the MEC options filter once for either integration.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'option_mec_options', [ __CLASS__, 'filter_options' ] );
	}

	/**
	 * Mask native CAPTCHA settings on frontend and MEC submission requests.
	 *
	 * @param mixed $options MEC options.
	 * @return mixed
	 */
	public static function filter_options( $options ) {
		if ( ! is_array( $options ) || ! isset( $options['settings'] ) || ! is_array( $options['settings'] ) ) {
			return $options;
		}

		if ( ! self::should_filter_options() ) {
			return $options;
		}

		$settings = hcaptcha()->settings();

		// With direct WooCommerce checkout, MEC skips the second booking step.
		$direct  = ! empty( $options['settings']['wc_status'] ) && empty( $options['settings']['wc_booking_form'] );
		$booking = ! $direct && $settings->is( 'mec_status', 'booking' );
		$fes     = $settings->is( 'mec_status', 'fes' );

		foreach ( [ 'google_recaptcha_', 'google_recaptcha_v3_', 'mtcaptcha_' ] as $prefix ) {
			if ( $booking ) {
				$options['settings'][ $prefix . 'booking' ] = 0;
			}

			if ( $fes ) {
				$options['settings'][ $prefix . 'fes' ] = 0;
			}
		}

		foreach ( [ 'google_recaptcha_status', 'google_recaptcha_v3_status', 'mtcaptcha_status' ] as $status ) {
			$prefix = substr( $status, 0, -6 );

			if ( empty( $options['settings'][ $prefix . 'booking' ] ) && empty( $options['settings'][ $prefix . 'fes' ] ) ) {
				$options['settings'][ $status ] = 0;
			}
		}

		return $options;
	}

	/**
	 * Keep saved options visible outside MEC frontend and submission requests.
	 *
	 * @return bool
	 */
	private static function should_filter_options(): bool {
		if ( ! is_admin() ) {
			return true;
		}

		if ( ! wp_doing_ajax() ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing check; MEC verifies its submission nonce.
		$action = isset( $_REQUEST['action'] ) && is_scalar( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : '';

		return in_array( $action, [ 'mec_book_form', 'mec_book_form_upload_file', 'mec_fes_form' ], true );
	}
}
