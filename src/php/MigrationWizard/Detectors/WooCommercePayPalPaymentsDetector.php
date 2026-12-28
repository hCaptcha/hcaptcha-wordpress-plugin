<?php
/**
 * WooCommerce PayPal Payments detector.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detects native PayPal Payments reCAPTCHA protection.
 */
class WooCommercePayPalPaymentsDetector extends AbstractDetector {
	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'woocommerce-paypal-payments/woocommerce-paypal-payments.php';
	}

	/**
	 * Get the source plugin name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'WooCommerce PayPal Payments';
	}

	/**
	 * Check whether PayPal Payments is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( $this->get_source_plugin() );
	}

	/**
	 * Detect enabled native reCAPTCHA.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$settings = get_option( 'woocommerce_ppcp-recaptcha_settings', [] );

		if ( ! is_array( $settings ) || 'yes' !== ( $settings['enabled'] ?? '' ) ) {
			return [];
		}

		foreach ( [ 'site_key_v3', 'secret_key_v3', 'site_key_v2', 'secret_key_v2' ] as $key ) {
			if ( '' === trim( (string) ( $settings[ $key ] ?? '' ) ) ) {
				return [];
			}
		}

		return [
			$this->build_result(
				'recaptcha',
				'paypal_payments_button',
				DetectionResult::CONFIDENCE_HIGH,
				__( 'PayPal Payments reCAPTCHA is enabled. Test every payment flow after migration.', 'hcaptcha-for-forms-and-more' )
			),
		];
	}
}
