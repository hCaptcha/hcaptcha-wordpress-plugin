<?php
/**
 * Back In Stock Notifier detector.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detects the CAPTCHA selected for WooCommerce stock notification forms.
 */
class BackInStockNotifierDetector extends AbstractDetector {
	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'back-in-stock-notifier-for-woocommerce/cwginstocknotifier.php';
	}

	/**
	 * Get the source plugin name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'Back In Stock Notifier for WooCommerce';
	}

	/**
	 * Check whether the plugin is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( $this->get_source_plugin() );
	}

	/**
	 * Detect the enabled CAPTCHA provider with complete credentials.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$options = get_option( 'cwginstocksettings', [] );

		if ( ! is_array( $options ) ) {
			return [];
		}

		$turnstile = 'turnstile' === ( $options['bot_protection_via'] ?? '' );

		if ( $turnstile ) {
			if ( ! $this->is_enabled( $options, 'enable_turnstile' ) || ! $this->has_keys( $options, 'turnstile_site_key', 'turnstile_secret_key' ) ) {
				return [];
			}

			$provider = 'turnstile';
		} else {
			$version = 'v3' === ( $options['select_recaptcha_version'] ?? '' ) ? 'recaptcha_v3_' : 'recaptcha_';

			if ( ! $this->is_enabled( $options, 'enable_recaptcha' ) || ! $this->has_keys( $options, $version . 'site_key', $version . 'secret_key' ) ) {
				return [];
			}

			$provider = 'recaptcha';
		}

		return [ $this->build_result( $provider, 'back_in_stock_form', DetectionResult::CONFIDENCE_HIGH ) ];
	}

	/**
	 * Check whether a settings checkbox is on.
	 *
	 * @param array  $options Settings.
	 * @param string $key     Checkbox key.
	 * @return bool
	 */
	private function is_enabled( array $options, string $key ): bool {
		return '1' === (string) ( $options[ $key ] ?? '' );
	}

	/**
	 * Check that the selected provider has both keys.
	 *
	 * @param array  $options    Settings.
	 * @param string $site_key   Site key name.
	 * @param string $secret_key Secret key name.
	 * @return bool
	 */
	private function has_keys( array $options, string $site_key, string $secret_key ): bool {
		return '' !== trim( (string) ( $options[ $site_key ] ?? '' ) )
			&& '' !== trim( (string) ( $options[ $secret_key ] ?? '' ) );
	}
}
