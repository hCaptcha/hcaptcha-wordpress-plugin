<?php
/**
 * 'Register' class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\UM;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\HCaptcha;

/**
 * Class Register
 */
class Register extends Base {

	/**
	 * UM action.
	 */
	protected const UM_ACTION = 'um_submit_form_errors_hook__registration';

	/**
	 * UM mode.
	 */
	public const UM_MODE = 'register';

	/** Verify registration uploads before Ultimate Member handles files. */
	protected function init_hooks(): void {
		parent::init_hooks();

		add_action( 'wp_ajax_um_imageupload', [ $this, 'verify_upload' ], 0 );
		add_action( 'wp_ajax_um_fileupload', [ $this, 'verify_upload' ], 0 );
		add_action( 'wp_ajax_nopriv_um_imageupload', [ $this, 'verify_upload' ], 0 );
		add_action( 'wp_ajax_nopriv_um_fileupload', [ $this, 'verify_upload' ], 0 );
		add_action( 'um_main_register_fields', [ $this, 'enqueue_upload' ] );
	}

	/** Load the upload handler when the registration form is rendered. */
	public function enqueue_upload(): void {
		HCaptcha::enqueue_form_upload();
	}

	/** Bind the upload proof to the native registration form ID. */
	public function verify_upload(): void {
		// Match Ultimate Member's form lookup. Authenticated profile uploads share these actions.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$id = absint( $_POST['set_id'] ?? 0 );

		if ( is_user_logged_in() && self::UM_MODE !== ( UM()->query()->post_data( $id )['mode'] ?? '' ) ) {
			return;
		}

		$error = API::verify_upload( 'hcaptcha_um_register_nonce', 'hcaptcha_um_register', $this->get_expected_id( $id ) );

		if ( null !== $error ) {
			wp_send_json_error( [ 'error' => $error ] );
		}
	}
}
