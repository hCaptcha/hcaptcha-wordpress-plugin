<?php
/**
 * Interactivity class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Helpers;

use WP_HTML_Tag_Processor;

/**
 * Coordinate widget rendering with the WordPress Interactivity API.
 */
class Interactivity {

	/**
	 * Let WordPress signal when it has hydrated the widget's DOM.
	 *
	 * @param string|mixed $html Rendered block or form.
	 *
	 * @return string
	 */
	public static function prepare( $html ): string {
		$html = (string) $html;

		if (
			! class_exists( WP_HTML_Tag_Processor::class ) ||
			! function_exists( 'wp_interactivity_state' ) ||
			! function_exists( 'wp_enqueue_script_module' ) ||
			false === strpos( $html, '<h-captcha' ) ||
			false === strpos( $html, 'data-wp-interactive' )
		) {
			return $html;
		}

		$tags = new WP_HTML_Tag_Processor( $html );

		while ( $tags->next_tag( 'h-captcha' ) ) {
			if ( ! $tags->has_class( 'h-captcha' ) || null !== $tags->get_attribute( 'data-hcap-cf7apps' ) ) {
				continue;
			}

			$tags->set_attribute( 'data-wp-init---hcaptcha', 'hcaptcha::callbacks.init' );

			wp_enqueue_script_module(
				'hcaptcha-interactivity',
				constant( 'HCAPTCHA_URL' ) . '/assets/js/modules/hcaptcha-interactivity.js',
				[ '@wordpress/interactivity' ],
				constant( 'HCAPTCHA_VERSION' )
			);
		}

		return $tags->get_updated_html();
	}
}
