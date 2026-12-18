<?php
/**
 * Avada user lost password class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Avada;

use HCaptcha\Abstracts\LostPasswordBase;

/** Protects the Avada lost password element. */
class LostPassword extends LostPasswordBase {
	/** Nonce action. */
	protected const ACTION = 'hcaptcha_avada_lost_password';

	/** Nonce name. */
	protected const NONCE = 'hcaptcha_avada_lost_password_nonce';

	/** This element renders through a shortcode rather than an action. */
	protected const ADD_CAPTCHA_ACTION = 'hcap_avada_lost_password_form';

	/** Native field required by LostPasswordBase. */
	protected const POST_KEY = 'user_login';

	/** No fixed native field value. */
	protected const POST_VALUE = null;

	/** Register hooks. */
	protected function init_hooks(): void {
		parent::init_hooks();
		add_filter( 'do_shortcode_tag', [ $this, 'add_captcha_to_shortcode' ], 10, 4 );
	}

	/**
	 * Insert hCaptcha inside the Avada lost password form.
	 *
	 * @param string|mixed $output Shortcode markup.
	 * @param string       $tag    Shortcode tag.
	 * @param mixed        $attr   Attributes.
	 * @param mixed        $matches Shortcode match.
	 *
	 * @return string|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_captcha_to_shortcode( $output, string $tag, $attr, $matches ) {
		if ( 'fusion_lost_password' !== $tag || false === strpos( (string) $output, '<form ' ) ) {
			return $output;
		}

		$container = strpos( (string) $output, 'class="fusion-login-submit-wrapper"' );
		$button    = false !== $container ? strpos( (string) $output, '<button ', $container ) : false;

		if ( false === $button ) {
			return $output;
		}

		ob_start();
		$this->add_captcha();
		$widget = (string) ob_get_clean();

		return substr_replace( (string) $output, $widget, $button, 0 );
	}

	/** Match Avada wp-login.php password recovery request. */
	protected function can_handle_request(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST['fusion_login_box'] ) && parent::can_handle_request();
	}
}
