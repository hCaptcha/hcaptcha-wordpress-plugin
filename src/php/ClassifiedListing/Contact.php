<?php
/**
 * Contact class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\ClassifiedListing;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use WP_Error;

/**
 * Class Contact.
 */
class Contact {
	use RefreshTokens;

	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_classified_listing_contact';

	/**
	 * Nonce name.
	 */
	private const NONCE = 'hcaptcha_classified_listing_contact_nonce';

	/**
	 * Class constructor.
	 */
	public function __construct() {
		$this->init_hooks();
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		add_action( 'rtcl_before_template_part', [ $this, 'before_template_part' ], 10, 3 );
		add_action( 'rtcl_after_template_part', [ $this, 'after_template_part' ], 10, 3 );
		add_filter( 'rtcl_contact_email_rate_limit', [ $this, 'verify_before_quota' ], 0, 2 );
		add_action( 'rtcl_listing_seller_contact_form_validation', [ $this, 'verify' ], 10, 2 );
	}

	/**
	 * Start the output buffer before the template part.
	 *
	 * @param string|mixed     $template_name Template name.
	 * @param string           $located       Location.
	 * @param array|null|mixed $template_args Arguments.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function before_template_part( $template_name, string $located, $template_args ): void {
		$template_name = is_scalar( $template_name ) ? (string) $template_name : '';

		if ( 'listing/email-to-seller-form' !== $template_name ) {
			return;
		}

		ob_start();
	}

	/**
	 * Stop the output buffer after the template part and add captcha.
	 *
	 * @param string|mixed     $template_name Template name.
	 * @param string           $located       Location.
	 * @param array|null|mixed $template_args Arguments.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function after_template_part( $template_name, string $located, $template_args ): void {
		$template_name = is_scalar( $template_name ) ? (string) $template_name : '';

		if ( 'listing/email-to-seller-form' !== $template_name ) {
			return;
		}

		$template = ob_get_clean();

		$this->enqueue_refresh_tokens_script();

		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_expected_id(),
		];

		$search   = '<button type="submit"';
		$replace  = HCaptcha::form( $args ) . $search;
		$template = str_replace( $search, $replace, $template );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $template;
	}

	/**
	 * Verify a contact form.
	 *
	 * @param WP_Error $error Error.
	 * @param array    $data  Form data.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function verify( WP_Error $error, array $data ): void {
		$error_message = API::verify_post(
			static::NONCE,
			static::ACTION,
			$this->get_expected_id(),
			EntryData::with_emails( [ 'data' => EntryData::from_array( $data, [] ) ], [ $data['email'] ?? '' ] )
		);

		HCaptcha::add_error_message( $error, $error_message );
	}

	/**
	 * Get the expected form identity.
	 *
	 * @return array
	 */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'contact',
		];
	}

	/**
	 * Check the proof after native nonce and listing checks, before either counter changes.
	 * The later validation hook reuses the API result and checks the final filtered email.
	 *
	 * @param mixed  $limit Configured limit.
	 * @param string $scope Counter scope.
	 *
	 * @return mixed
	 */
	public function verify_before_quota( $limit, $scope ) {
		if ( 'ip' !== $scope ) {
			return $limit;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Same slashed inputs as the native contact handler after its nonce check.
		$data = [
			'post_id' => absint( $_POST['post_id'] ?? 0 ),
			'email'   => sanitize_email( $_POST['email'] ?? '' ),
			'name'    => sanitize_text_field( $_POST['name'] ?? '' ),
			'phone'   => sanitize_text_field( $_POST['phone'] ?? '' ),
			'message' => sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) ),
		];
		// phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$error = new WP_Error();
		$this->verify( $error, $data );
		if ( $error->has_errors() ) {
			wp_send_json_error( [ 'error' => apply_filters( 'rtcl_seller_contact_form_error', $error->get_error_message(), $error ) ] );
		}

		return $limit;
	}
}
