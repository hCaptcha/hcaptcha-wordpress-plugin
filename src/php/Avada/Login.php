<?php
/**
 * Avada user login class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Avada;

use HCaptcha\Abstracts\LoginBase;
use WP_Error;
use WP_User;

/** Protects the Avada user login element. */
class Login extends LoginBase {
	/** Nonce action. */
	protected const ACTION = 'hcaptcha_avada_login';

	/** Nonce name. */
	protected const NONCE = 'hcaptcha_avada_login_nonce';

	/** Register hooks. */
	protected function init_hooks(): void {
		parent::init_hooks();
		add_filter( 'do_shortcode_tag', [ $this, 'add_captcha_to_shortcode' ], 10, 4 );
		add_filter( 'wp_authenticate_user', [ $this, 'verify' ], 10, 2 );
	}

	/**
	 * Insert hCaptcha inside the Avada login form.
	 *
	 * @param string|mixed $output Shortcode markup.
	 * @param string       $tag    Shortcode tag.
	 * @param mixed        $attr   Shortcode attributes.
	 * @param mixed        $matches Shortcode match.
	 *
	 * @return string|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_captcha_to_shortcode( $output, string $tag, $attr, $matches ) {
		if ( 'fusion_login' !== $tag || false === strpos( (string) $output, '<form ' ) ) {
			return $output;
		}

		$hcaptcha = $this->get_hcaptcha();

		// Avada posts to wp-login.php without firing login_form, so sign the form for every login verifier there.
		ob_start();

		/**
		 * Display hCaptcha signature.
		 */
		do_action( 'hcap_signature', 'login' );

		$signatures = (string) ob_get_clean();

		return $this->insert_before_submit( (string) $output, $hcaptcha . $signatures );
	}

	/**
	 * Verify Avada wp-login.php submission.
	 *
	 * @param WP_User|WP_Error $user     User or error.
	 * @param string           $password Password.
	 *
	 * @return WP_User|WP_Error
	 */
	public function verify( $user, string $password ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST['fusion_login_box'] ) ) {
			return $user;
		}

		return $this->login_base_verify( $user, $password );
	}

	/**
	 * Insert the widget before the submit button.
	 *
	 * @param string $html   Native form markup.
	 * @param string $widget Widget markup.
	 *
	 * @return string
	 */
	private function insert_before_submit( string $html, string $widget ): string {
		$container = strpos( $html, 'class="fusion-login-submit-wrapper"' );
		$button    = false !== $container ? strpos( $html, '<button ', $container ) : false;

		return false === $button ? $html : substr_replace( $html, $widget, $button, 0 );
	}
}
