<?php
/**
 * WPForo lost password class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\WPForo;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use WP_Error;

/** Protects the wpForo frontend password recovery form. */
class LostPassword {
	use AuthForm;

	/** Nonce action. */
	private const ACTION = 'hcaptcha_wpforo_lost_password';

	/** Nonce name. */
	private const NONCE = 'hcaptcha_wpforo_lost_password_nonce';

	/** Constructor. */
	public function __construct() {
		add_action( 'wpforo_lostpass_form_end', [ $this, 'add_captcha' ] );
		add_action( 'lostpassword_post', [ $this, 'verify' ] );
	}

	/** Get hCaptcha for the forum recovery form. */
	private function get_hcaptcha(): string {
		return HCaptcha::form(
			[
				'action' => self::ACTION,
				'name'   => self::NONCE,
				'id'     => $this->get_expected_id(),
			]
		);
	}

	/**
	 * Verify before WordPress sends a password reset email.
	 *
	 * @param WP_Error|mixed $errors Native errors.
	 *
	 * @return void
	 */
	public function verify( $errors ): void {
		// wpForo routes wpfaction from POST and GET, so check the dispatched action instead.
		if ( ! doing_action( 'wpforo_action_lostpassword' ) ) {
			return;
		}

		$error_message = API::verify_post(
			self::NONCE,
			self::ACTION,
			$this->get_expected_id(),
			EntryData::with_emails(
				[ 'data' => EntryData::from_post( [ 'username' => 'user_login' ] ) ],
				[]
			)
		);

		HCaptcha::add_error_message( $errors, $error_message );
	}

	/** Get the signed form identity. */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'lost_password',
		];
	}
}
