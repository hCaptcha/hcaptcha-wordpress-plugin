<?php
/**
 * Download Manager register class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\DownloadManager;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use WP_Error;

/** Protects the Download Manager registration form. */
class Register {
	/** Nonce action. */
	private const ACTION = 'hcaptcha_download_manager_register';

	/** Nonce name. */
	private const NONCE = 'hcaptcha_download_manager_register_nonce';

	/** Constructor. */
	public function __construct() {
		add_action( 'wpdm_register_form', [ $this, 'add_captcha' ] );
		add_filter( 'registration_errors', [ $this, 'verify' ], 10, 3 );
	}

	/** Add the challenge to Download Manager's form. */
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
	 * Verify before Download Manager creates the account.
	 *
	 * @param WP_Error|mixed $errors Native errors.
	 * @param string         $login  Native username.
	 * @param string         $email  Native email.
	 *
	 * @return WP_Error|mixed
	 */
	public function verify( $errors, string $login, string $email ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST['wpdm_reg'] ) ) {
			return $errors;
		}

		$error_message = API::verify_post(
			self::NONCE,
			self::ACTION,
			$this->get_expected_id(),
			[
				'data' => EntryData::from_array(
					[
						'username' => $login,
						'email'    => $email,
					],
					[]
				),
			]
		);

		return HCaptcha::add_error_message( $errors, $error_message );
	}

	/** Get the signed form identity. */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'register',
		];
	}
}
