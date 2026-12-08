<?php
/**
 * SimpleDownloadMonitorDetector class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detects reCAPTCHA configured for Simple Download Monitor buttons.
 */
class SimpleDownloadMonitorDetector extends AbstractDetector {
	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'simple-download-monitor/main.php';
	}

	/**
	 * Get the source name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'Simple Download Monitor';
	}

	/**
	 * Check if the source plugin is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( $this->get_source_plugin() );
	}

	/**
	 * Detect enabled reCAPTCHA with configured keys.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$options = get_option( 'sdm_advanced_options', [] );

		if ( ! is_array( $options ) ) {
			return [];
		}

		$versions = [
			[ 'recaptcha_v3_enable', 'recaptcha_v3_site_key', 'recaptcha_v3_secret_key' ],
			[ 'recaptcha_enable', 'recaptcha_site_key', 'recaptcha_secret_key' ],
		];

		foreach ( $versions as [$enabled, $site_key, $secret_key] ) {
			if (
				'on' === ( $options[ $enabled ] ?? '' ) &&
				! empty( $options[ $site_key ] ) &&
				! empty( $options[ $secret_key ] )
			) {
				return [ $this->build_result( 'recaptcha', 'simple_download_form', DetectionResult::CONFIDENCE_HIGH ) ];
			}
		}

		return [];
	}
}
