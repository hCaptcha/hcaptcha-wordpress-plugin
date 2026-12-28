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
	use AuthForm;

	/** Nonce action. */
	private const ACTION = 'hcaptcha_wpforo_register';

	/** Nonce name. */
	private const NONCE = 'hcaptcha_wpforo_register_nonce';

	/** Constructor. */
	public function __construct() {
		add_action( 'wpforo_register_form_end', [ $this, 'add_captcha' ] );
		add_action( 'wpforo_action_registration', [ $this, 'check_files' ], 1 );
		add_filter( 'registration_errors', [ $this, 'verify' ], 10, 3 );
		add_filter( 'wpforo_create_profile', [ $this, 'verify_multisite_signup' ], PHP_INT_MAX );
	}

	/** Keep unverified registration files out of wpForo's directory preparation. */
	public function check_files(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only detect an upload before checking its proof.
		if ( empty( $_POST['wpfreg'] ) || empty( $_FILES['data']['name'] ) ) {
			return;
		}

		if ( null !== API::verify_post( self::NONCE, self::ACTION, $this->get_expected_id() ) ) {
			// Let native validation and the registration checks report the error.
			unset( $_FILES['data'] );
		}
	}

	/**
	 * Multisite wpForo may call wpmu_signup_user() directly after its profile filter.
	 *
	 * @param array|mixed $fields Native registration fields.
	 *
	 * @return array|mixed
	 */
	public function verify_multisite_signup( $fields ) {
		if ( ! is_multisite() || ! is_array( $fields ) || ! $fields || ! empty( $fields['error'] ) || ! doing_action( 'wpforo_action_registration' ) ) {
			return $fields;
		}

		$login  = is_string( $fields['user_login'] ?? null ) ? $fields['user_login'] : '';
		$email  = is_string( $fields['user_email'] ?? null ) ? $fields['user_email'] : '';
		$errors = $this->verify( new WP_Error(), $login, $email );
		if ( $errors->has_errors() ) {
			$fields['error'] = $errors->get_error_message();
		}

		return $fields;
	}

	/** Get hCaptcha for the forum registration form. */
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
	 * Verify during native WordPress registration.
	 *
	 * @param WP_Error|mixed $errors Native errors.
	 * @param string         $login  Native username.
	 * @param string         $email  Native email.
	 *
	 * @return WP_Error|mixed
	 */
	public function verify( $errors, string $login, string $email ) {
		// wpForo routes wpfaction from POST and GET, so check the dispatched action instead.
		if ( ! doing_action( 'wpforo_action_registration' ) ) {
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
