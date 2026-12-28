<?php
/**
 * CF7 Apps hCaptcha compatibility.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\NativeCaptcha;

use CF7Apps_hCaptcha_App;
use HCaptcha\Helpers\Utils;

/**
 * Share the hCaptcha SDK with CF7 Apps.
 */
class CF7Apps {
	/**
	 * CF7 Apps form tag.
	 */
	public const TAG = 'cf7apps_hcaptcha';

	/**
	 * Attribute identifying a CF7 Apps widget.
	 */
	public const WIDGET_ATTRIBUTE = 'data-hcap-cf7apps';

	/**
	 * Name of the validation field next to a CF7 Apps widget, where CF7 shows an error.
	 */
	public const DATA_NAME = 'cf7apps-hcaptcha';

	/**
	 * Run the original loader after WordPress has printed the footer scripts, as a fallback.
	 */
	private const FOOTER_PRIORITY = 21;

	/**
	 * The app instance registered by CF7 Apps.
	 *
	 * @var CF7Apps_hCaptcha_App|null
	 */
	private ?CF7Apps_hCaptcha_App $app = null;

	/**
	 * Register hooks.
	 */
	public function __construct() {
		add_action( 'wpcf7_init', [ $this, 'init' ], 20 );
	}

	/**
	 * Find the app after it registers its form tag and defer its footer loader.
	 *
	 * @return void
	 */
	public function init(): void {
		global $wp_filter;

		foreach ( $wp_filter['wp_footer']->callbacks[10] ?? [] as $action ) {
			$callback = $action['function'];

			if ( ! is_array( $callback ) || ! $callback[0] instanceof CF7Apps_hCaptcha_App || 'enqueue_script' !== $callback[1] ) {
				continue;
			}

			$this->app = $callback[0];
			remove_action( 'wp_footer', $callback );
			add_action( 'wp_footer', $callback, self::FOOTER_PRIORITY );
			add_filter( 'wpcf7_form_elements', [ $this, 'prepare_widgets' ] );

			return;
		}
	}

	/**
	 * Whether CF7 Apps verifies submissions containing its hCaptcha tag.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->app && $this->app->get_option( 'is_enabled' ) && false !== has_filter( 'wpcf7_validate', [ $this->app, 'validate_hcaptcha' ] );
	}

	/**
	 * Enable rendering with the shared SDK or hide the stale markup of a disabled app.
	 *
	 * @param string|mixed $html CF7 form elements.
	 *
	 * @return string
	 */
	public function prepare_widgets( $html ): string {
		$html = (string) $html;

		// CF7 Apps renders its widget immediately before the validation field.
		return preg_replace_callback(
			'#<div(\s+class="h-captcha(?:\s[^"]*)?"[^>]*)></div>' .
			'(\s*<span class="wpcf7-form-control-wrap cf7apps-hcaptcha" data-name="cf7apps-hcaptcha">\s*<input\b[^>]*>\s*</span>)#',
			function ( array $matches ): string {
				if ( ! $this->is_enabled() ) {
					return '';
				}

				hcaptcha()->form_shown = true;

				return '<h-captcha' . $matches[1] . ' ' . self::WIDGET_ATTRIBUTE . '></h-captcha>' . $matches[2];
			},
			$html
		) ?? $html;
	}

	/**
	 * Remove the CF7 Apps loader when hCaptcha for WP prints the shared SDK.
	 *
	 * @return void
	 */
	public function use_shared_sdk(): void {
		Utils::instance()->remove_action_regex( '/^CF7Apps_hCaptcha_App::enqueue_script$/', 'wp_footer' );
	}
}
