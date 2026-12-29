<?php
/**
 * Classified Listing submission class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\ClassifiedListing;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use WP_Error;

/** Protects both classic and form builder listing submissions. */
class Listing {
	use RefreshTokens;

	/** Nonce action. */
	private const ACTION = 'hcaptcha_classified_listing_listing';

	/** Nonce name. */
	private const NONCE = 'hcaptcha_classified_listing_listing_nonce';

	/** Constructor. */
	public function __construct() {
		add_action( 'rtcl_listing_form_end', [ $this, 'add_captcha' ], 40 );
		add_action( 'rtcl_fb_extra_form', [ $this, 'add_captcha' ] );
		add_action( 'wp_ajax_rtcl_post_new_listing', [ $this, 'verify_classic' ], 0 );
		add_action( 'wp_ajax_nopriv_rtcl_post_new_listing', [ $this, 'verify_classic' ], 0 );
		add_filter( 'rtcl_fb_extra_form_validation', [ $this, 'verify_builder' ] );

		foreach ( [ 'rtcl_gallery_upload', 'rtcl_fb_gallery_image_upload', 'rtcl_fb_file_upload' ] as $action ) {
			add_action( 'wp_ajax_' . $action, [ $this, 'verify_upload' ], 0 );
			add_action( 'wp_ajax_nopriv_' . $action, [ $this, 'verify_upload' ], 0 );
		}
	}

	/** Add hCaptcha within the native listing form. */
	public function add_captcha(): void {
		$this->enqueue_refresh_tokens_script();

		HCaptcha::enqueue_form_upload();

		HCaptcha::form_display(
			[
				'action' => self::ACTION,
				'name'   => self::NONCE,
				'id'     => $this->get_expected_id(),
			]
		);
	}

	/** Return both classic gallery and builder error fields before any upload. */
	public function verify_upload(): void {
		$message = API::verify_upload( self::NONCE, self::ACTION, $this->get_expected_id() );

		if ( null !== $message ) {
			wp_send_json(
				[
					'success' => false,
					'data'    => $message,
					'result'  => 0,
					'error'   => $message,
				]
			);
		}
	}

	/** Stop a classic submission before the native handler saves a listing. */
	public function verify_classic(): void {
		$message = $this->get_error( 'classic' );

		if ( null !== $message ) {
			wp_send_json_error( $message );
		}
	}

	/**
	 * Attach an error to the form builder validation result.
	 *
	 * @param WP_Error|mixed $errors Native errors.
	 *
	 * @return WP_Error
	 */
	public function verify_builder( $errors ): WP_Error {
		$message = $this->get_error( 'builder' );

		return HCaptcha::add_error_message( $errors, $message );
	}

	/**
	 * Verify the signed widget and token.
	 *
	 * @param string $surface Listing submission type.
	 */
	private function get_error( string $surface ): ?string {
		$entry = [];
		if ( ! is_user_logged_in() && apply_filters( 'rtcl_is_enable_post_for_unregister', false ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verification below includes the nonce.
			$email = sanitize_text_field( wp_unslash( $_POST['email'] ?? '' ) );
			if ( 'builder' === $surface ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Parse the native serialized value before sanitizing.
				$raw = $_POST['formData'] ?? '';
				parse_str( is_string( $raw ) ? $raw : '', $fields );
				$email = $fields['email'] ?? '';
			}

			$entry = EntryData::with_emails( [], [ is_string( $email ) ? sanitize_email( $email ) : '' ] );
		}

		return API::verify_post( self::NONCE, self::ACTION, $this->get_expected_id(), $entry );
	}

	/** Get the signed form identity. */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'listing',
		];
	}
}
