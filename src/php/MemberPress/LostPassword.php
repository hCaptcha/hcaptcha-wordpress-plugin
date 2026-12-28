<?php
/**
 * The MemberPress lost password class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MemberPress;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;

/**
 * Protects the MemberPress forgot password form.
 */
class LostPassword {
	/** Nonce action. */
	private const ACTION = 'hcaptcha_memberpress_lost_password';

	/** Nonce name. */
	private const NONCE = 'hcaptcha_memberpress_lost_password_nonce';

	/** Constructor. */
	public function __construct() {
		add_action( 'mepr-forgot-password-form', [ $this, 'add_captcha' ] );
		add_filter( 'mepr-validate-forgot-password', [ $this, 'verify' ] );
	}

	/** Render the challenge in both MemberPress forgot password templates. */
	public function add_captcha(): void {
		HCaptcha::form_display(
			[
				'action' => self::ACTION,
				'name'   => self::NONCE,
				'id'     => $this->get_expected_id(),
			]
		);
	}

	/**
	 * Validate before MemberPress sends a reset email.
	 *
	 * @param array|mixed $errors Native errors.
	 *
	 * @return array
	 */
	public function verify( $errors ): array {
		$errors        = (array) $errors;
		$error_message = API::verify_post(
			self::NONCE,
			self::ACTION,
			$this->get_expected_id(),
			EntryData::with_emails(
				[ 'data' => EntryData::from_post( [ 'username' => 'mepr_user_or_email' ] ) ],
				[]
			)
		);

		if ( null !== $error_message ) {
			$errors[] = $error_message;
		}

		return $errors;
	}

	/** Get the signed form identity. */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'lost_password',
		];
	}
}
