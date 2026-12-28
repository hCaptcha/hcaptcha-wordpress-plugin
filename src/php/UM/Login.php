<?php
/**
 * The Login class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\UM;

/**
 * Class Login
 */
class Login extends Base {

	/**
	 * UM action.
	 */
	protected const UM_ACTION = 'um_submit_form_errors_hook_login';

	/** Run before Ultimate Member checks the password at priority ten. */
	protected const VERIFY_PRIORITY = 1;

	/**
	 * UM mode.
	 */
	public const UM_MODE = 'login';

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	protected function init_hooks(): void {
		parent::init_hooks();
		$this->init_login_attempt_hooks();

		add_filter( 'login_errors', [ $this, 'mute_login_hcaptcha_notice' ], 10, 2 );
	}

	/**
	 * Prevent showing hcaptcha error before the login form.
	 *
	 * @param string|mixed $message   Message.
	 * @param string       $error_key Error_key.
	 *
	 * @return string|mixed
	 */
	public function mute_login_hcaptcha_notice( $message, string $error_key = '' ) {
		if ( self::KEY !== $error_key ) {
			return $message;
		}

		return '';
	}

	/**
	 * Add hCaptcha to form fields.
	 *
	 * @param array|mixed $fields Form fields.
	 *
	 * @return array|mixed
	 */
	public function add_um_captcha( $fields ) {
		if ( ! $this->is_login_limit_exceeded() ) {
			return $fields;
		}

		return parent::add_um_captcha( $fields );
	}

	/**
	 * Verify hCaptcha.
	 *
	 * @param array|mixed $submitted_data Submitted data.
	 * @param array       $form_data      Form data.
	 *
	 * @return void
	 */
	public function verify( $submitted_data, array $form_data = [] ): void {
		if ( ! $this->is_login_limit_exceeded() ) {
			return;
		}

		parent::verify( $submitted_data, $form_data );

		if ( ! doing_action( self::UM_ACTION ) || ! UM()->form()->has_error( self::KEY ) ) {
			return;
		}

		// An error alone does not stop other callbacks on the same action.
		if ( remove_action( self::UM_ACTION, self::UM_ACTION ) ) {
			add_action( self::UM_ACTION, [ $this, 'restore_login_check' ], PHP_INT_MAX );
		}
	}

	/** Restore the native password check for subsequent login attempts. */
	public function restore_login_check(): void {
		remove_action( self::UM_ACTION, [ $this, 'restore_login_check' ], PHP_INT_MAX );
		add_action( self::UM_ACTION, self::UM_ACTION );
	}
}
