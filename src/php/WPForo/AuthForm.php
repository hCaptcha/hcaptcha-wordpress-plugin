<?php
/**
 * Authentication form output for wpForo.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\WPForo;

/** Render only on wpForo's form-specific end hooks. */
trait AuthForm {
	/** Group the widget and its fields for placement before the submit button. */
	public function add_captcha(): void {
		$html = $this->get_hcaptcha();

		if ( '' === $html ) {
			return;
		}

		wp_enqueue_script(
			'hcaptcha-wpforo-auth',
			HCAPTCHA_URL . '/assets/js/hcaptcha-wpforo-auth' . hcap_min_suffix() . '.js',
			[],
			HCAPTCHA_VERSION,
			true
		);

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HCaptcha::form() escapes its own output.
		echo '<div class="hcaptcha-wpforo-auth">' . $html . '</div>';
	}
}
