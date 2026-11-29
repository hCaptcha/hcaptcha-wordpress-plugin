<?php
/**
 * WPForo registration class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\WPForo;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use WP_Error;

/** Protects the wpForo frontend registration form. */
class Register {
	/** Nonce action. */
	private const ACTION = 'hcaptcha_wpforo_register';

	/** Nonce name. */
	private const NONCE = 'hcaptcha_wpforo_register_nonce';

	/** Constructor. */
	public function __construct() {
		add_action( 'wpforo_register_form_end', [ $this, 'add_captcha' ] );
		add_filter( 'registration_errors', [ $this, 'verify' ], 10, 3 );
	}

	/** Add hCaptcha to the forum registration form. */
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
	 * Verify during native WordPress registration.
	 *
	 * @param WP_Error|mixed $errors Native errors.
	 * @param string         $login  Native username.
	 * @param string         $email  Native email.
	 *
	 * @return WP_Error|mixed
	 */
	public function verify( $errors, string $login, string $email ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$action = isset( $_POST['wpfaction'] ) ? sanitize_key( wp_unslash( $_POST['wpfaction'] ) ) : '';

		if ( 'registration' !== $action ) {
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
