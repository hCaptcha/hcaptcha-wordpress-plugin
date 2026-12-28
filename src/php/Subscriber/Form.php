<?php
/**
 * The Form class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Subscriber;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;

/**
 * Class Form.
 */
class Form {

	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_subscriber_form';

	/**
	 * Nonce name.
	 */
	private const NAME = 'hcaptcha_subscriber_form_nonce';

	/**
	 * Form constructor.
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
		add_filter( 'sbscrbr_add_field', [ $this, 'add_captcha' ] );
		add_filter( 'sbscrbr_check', [ $this, 'verify' ] );
	}

	/**
	 * Add captcha to the subscriber form.
	 *
	 * @param string|mixed $content Subscriber form content.
	 *
	 * @return string
	 */
	public function add_captcha( $content ): string {
		$args = [
			'action' => self::ACTION,
			'name'   => self::NAME,
			'id'     => $this->get_expected_id(),
		];

		return $content . HCaptcha::form( $args );
	}

	/**
	 * Verify subscriber captcha.
	 *
	 * @param bool|mixed $check_result Check result.
	 *
	 * @return bool|string|mixed
	 * @noinspection NullCoalescingOperatorCanBeUsedInspection
	 */
	public function verify( $check_result ) {
		// Widgets and shortcodes pass differently normalized addresses to submit().
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized per renderer below.
		$raw = isset( $_POST['sbscrbr_email'] ) && is_scalar( $_POST['sbscrbr_email'] ) ? wp_unslash( (string) $_POST['sbscrbr_email'] ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified below.
		$id    = sanitize_text_field( wp_unslash( $_POST['sbscrbr_form_id'] ?? '' ) );
		$email = 0 === strpos( $id, 'sbscrbr_widget-' ) ? sanitize_text_field( $raw ) : sanitize_email( $raw );

		$error_message = API::verify_post(
			self::NAME,
			self::ACTION,
			$this->get_expected_id(),
			EntryData::with_emails( [], [ $email ] )
		);

		if ( null !== $error_message ) {
			return $error_message;
		}

		return $check_result;
	}

	/**
	 * Get the expected form identity.
	 *
	 * @return array
	 */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( static::class ),
			'form_id' => 'form',
		];
	}
}
