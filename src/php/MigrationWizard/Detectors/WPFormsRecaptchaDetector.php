<?php
/**
 * WPFormsRecaptchaDetector class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Class WPFormsRecaptchaDetector.
 *
 * Detects reCAPTCHA or Turnstile usage from WPForms.
 * WPForms stores CAPTCHA settings in the 'wpforms_settings' option.
 */
class WPFormsRecaptchaDetector extends AbstractDetector {

	/**
	 * WPForms plugin slugs.
	 */
	private const PLUGIN_SLUGS = [
		'wpforms/wpforms.php',
		'wpforms-lite/wpforms.php',
	];

	/**
	 * WPForms surface IDs to detect.
	 */
	private const SURFACES = [
		'wpforms_form',
		'wpforms_embed',
	];

	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		foreach ( self::PLUGIN_SLUGS as $slug ) {
			if ( $this->is_plugin_active( $slug ) ) {
				return $slug;
			}
		}

		return self::PLUGIN_SLUGS[0];
	}

	/**
	 * Get the source plugin display name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'WPForms';
	}

	/**
	 * Check if this detector is applicable.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		foreach ( self::PLUGIN_SLUGS as $slug ) {
			if ( $this->is_plugin_active( $slug ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Run detection.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$results  = [];
		$settings = get_option( 'wpforms_settings', [] );

		if ( ! is_array( $settings ) || empty( $settings ) ) {
			return $results;
		}

		$captcha_provider = $settings['captcha-provider'] ?? '';

		// WPForms supports recaptcha, hcaptcha, and turnstile.
		if ( ! in_array( $captcha_provider, [ 'recaptcha', 'turnstile' ], true ) ) {
			return $results;
		}

		$site_key   = $settings[ $captcha_provider . '-site-key' ] ?? '';
		$secret_key = $settings[ $captcha_provider . '-secret-key' ] ?? '';

		if ( empty( $site_key ) || empty( $secret_key ) ) {
			return $results;
		}

		foreach ( self::SURFACES as $surface_id ) {
			$results[] = $this->build_result(
				$captcha_provider,
				$surface_id,
				DetectionResult::CONFIDENCE_MEDIUM,
				sprintf(
					/* translators: %s: CAPTCHA provider name. */
					__( 'WPForms has %s configured. Individual forms may or may not use it.', 'hcaptcha-for-forms-and-more' ),
					$captcha_provider
				)
			);
		}

		return $results;
	}
}
