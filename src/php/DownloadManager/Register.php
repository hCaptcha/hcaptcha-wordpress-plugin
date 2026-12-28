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

	/** Script handle. */
	private const HANDLE = 'hcaptcha-download-manager';

	/** Constructor. */
	public function __construct() {
		add_action( 'init', [ $this, 'verify_before_session' ], 9 );
		add_action( 'wpdm_register_form', [ $this, 'add_captcha' ] );
		add_filter( 'registration_errors', [ $this, 'verify' ], 10, 3 );
	}

	/** Download Manager copies registration data to the session at init priority 10. */
	public function verify_before_session(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified below.
		if ( ! isset( $_POST['wpdm_reg'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$login = is_string( $_POST['wpdm_reg']['user_login'] ?? null ) ? sanitize_user( wp_unslash( $_POST['wpdm_reg']['user_login'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$email  = is_string( $_POST['wpdm_reg']['user_email'] ?? null ) ? sanitize_email( wp_unslash( $_POST['wpdm_reg']['user_email'] ) ) : '';
		$errors = $this->verify( new WP_Error(), $login, $email );

		if ( ! $errors->has_errors() ) {
			return;
		}

		$message = $errors->get_error_message();
		if ( function_exists( 'wpdm_is_ajax' ) && wpdm_is_ajax() ) {
			wp_send_json(
				[
					'success' => false,
					'message' => $message,
				]
			);
		}

		wp_die( esc_html( $message ), '', [ 'response' => 403 ] );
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

		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-download-manager$min.js",
			[ 'jquery' ],
			HCAPTCHA_VERSION,
			true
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
