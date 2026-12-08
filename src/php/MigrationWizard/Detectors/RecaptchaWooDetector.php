<?php
/**
 * RecaptchaWooDetector class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detects reCAPTCHA for WooCommerce by RelyWP.
 */
class RecaptchaWooDetector extends AbstractDetector {
	/**
	 * Option-to-surface map.
	 */
	public const SURFACE_MAP = [
		'rcfwc_login'        => 'wp_login',
		'rcfwc_register'     => 'wp_register',
		'rcfwc_woo_reset'    => [ 'wp_lost_password', 'wc_lost_password' ],
		'rcfwc_woo_login'    => 'wc_login',
		'rcfwc_woo_register' => 'wc_register',
		'rcfwc_woo_checkout' => 'wc_checkout',
	];

	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'recaptcha-woo/recaptcha-woo.php';
	}

	/**
	 * Get the source plugin name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'reCAPTCHA for WooCommerce';
	}

	/**
	 * Check whether the source plugin is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( $this->get_source_plugin() );
	}

	/**
	 * Detect enabled reCAPTCHA forms with configured keys.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		if ( ! $this->is_applicable() || ! get_option( 'rcfwc_key' ) || ! get_option( 'rcfwc_secret' ) ) {
			return [];
		}

		$results        = [];
		$wc_is_active   = $this->is_plugin_active( 'woocommerce/woocommerce.php' );
		$wc_only_prefix = 'rcfwc_woo_';

		foreach ( self::SURFACE_MAP as $option => $surfaces ) {
			if ( ! $wc_is_active && 'rcfwc_woo_reset' !== $option && 0 === strpos( $option, $wc_only_prefix ) ) {
				continue;
			}

			if ( ! get_option( $option ) ) {
				continue;
			}

			foreach ( (array) $surfaces as $surface ) {
				if ( 'wc_lost_password' === $surface && ! $wc_is_active ) {
					continue;
				}

				$results[] = $this->build_result( 'recaptcha', $surface, DetectionResult::CONFIDENCE_HIGH );
			}
		}

		return $results;
	}
}
