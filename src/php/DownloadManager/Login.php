<?php
/**
 * Download Manager login class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\DownloadManager;

use HCaptcha\Abstracts\LoginBase;
use HCaptcha\Helpers\EntryData;
use WP_Error;
use WP_User;

/** Protects the Download Manager login form. */
class Login extends LoginBase {
	/** Nonce action. */
	protected const ACTION = 'hcaptcha_download_manager_login';

	/** Nonce name. */
	protected const NONCE = 'hcaptcha_download_manager_login_nonce';

	/** Register hooks. */
	protected function init_hooks(): void {
		parent::init_hooks();
		add_action( 'wpdm_login_form', [ $this, 'add_captcha' ] );
		add_filter( 'wp_authenticate_user', [ $this, 'verify' ], 10, 2 );
	}

	/**
	 * Verify only the Download Manager login request.
	 *
	 * @param WP_User|WP_Error $user     Authenticated user or error.
	 * @param string           $password Password.
	 *
	 * @return WP_User|WP_Error
	 */
	public function verify( $user, string $password ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST['wpdm_login'] ) || ! $this->is_login_limit_exceeded() ) {
			return $user;
		}

		return $this->login_base_verify( $user, $password );
	}

	/** Get the nested Download Manager username. */
	protected function get_login_entry(): array {
		$entry = parent::get_login_entry();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$post          = isset( $_POST['wpdm_login'] ) && is_array( $_POST['wpdm_login'] ) ? wp_unslash( $_POST['wpdm_login'] ) : [];
		$entry['data'] = EntryData::from_array( $post, [ 'username' => 'log' ] );

		return $entry;
	}
}
