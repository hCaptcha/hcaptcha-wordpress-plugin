<?php
/**
 * Classified Listing submission class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\ClassifiedListing;

use HCaptcha\Helpers\API;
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
	}

	/** Add hCaptcha within the native listing form. */
	public function add_captcha(): void {
		$this->enqueue_refresh_tokens_script();

		HCaptcha::form_display(
			[
				'action' => self::ACTION,
				'name'   => self::NONCE,
				'id'     => $this->get_expected_id(),
			]
		);
	}

	/** Stop a classic submission before the native handler saves a listing. */
	public function verify_classic(): void {
		$message = $this->get_error();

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
		$message = $this->get_error();

		return HCaptcha::add_error_message( $errors, $message );
	}

	/** Verify the signed widget and token. */
	private function get_error(): ?string {
		return API::verify_post( self::NONCE, self::ACTION, $this->get_expected_id() );
	}

	/** Get the signed form identity. */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'listing',
		];
	}
}
