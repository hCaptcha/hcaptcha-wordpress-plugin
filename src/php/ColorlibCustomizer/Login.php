<?php
/**
 * The Login class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\ColorlibCustomizer;

/**
 * Class Login
 */
class Login extends Base {
	/** Colorlib customizes the native login form, so its switch enables native verification. */
	protected function init_hooks(): void {
		parent::init_hooks();
		add_filter( 'hcap_wp_login_protection_enabled', [ $this, 'protect_native_login' ] );
	}

	/**
	 * Preserve native protection when either native login setting is enabled.
	 *
	 * @param bool $enabled Native WordPress login setting.
	 * @return bool
	 */
	public function protect_native_login( bool $enabled ): bool {
		return $enabled || hcaptcha()->settings()->is( 'colorlib_customizer_status', 'login' );
	}

	/**
	 * Get login style.
	 *
	 * @param string $hcaptcha_size hCaptcha widget size.
	 *
	 * @return string
	 * @noinspection CssUnusedSymbol
	 */
	protected function get_style( string $hcaptcha_size ): string {
		$css = parent::get_style( $hcaptcha_size );

		switch ( $hcaptcha_size ) {
			case 'compact':
			case 'normal':
				/* language=CSS */
				$css .= '
	.ml-container #loginform {
		height: unset;
	}
';
				break;
			case 'invisible':
			default:
				break;
		}

		return $css;
	}
}
