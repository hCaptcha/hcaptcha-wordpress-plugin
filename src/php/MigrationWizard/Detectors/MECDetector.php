<?php
/**
 * Modern Events Calendar detector.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detect MEC Pro booking and frontend submission CAPTCHA settings.
 */
class MECDetector extends AbstractDetector {
	/**
	 * MEC Pro plugin slug.
	 */
	private const PLUGIN_SLUG = 'modern-events-calendar/mec.php';

	/**
	 * MEC checks the first enabled provider in this order.
	 */
	private const PROVIDERS = [
		[
			'provider' => 'recaptcha',
			'name'     => 'Google reCAPTCHA v2',
			'status'   => 'google_recaptcha_status',
			'prefix'   => 'google_recaptcha_',
			'site'     => 'google_recaptcha_sitekey',
			'secret'   => 'google_recaptcha_secretkey',
		],
		[
			'provider' => 'recaptcha',
			'name'     => 'Google reCAPTCHA v3',
			'status'   => 'google_recaptcha_v3_status',
			'prefix'   => 'google_recaptcha_v3_',
			'site'     => 'google_recaptcha_v3_sitekey',
			'secret'   => 'google_recaptcha_v3_secretkey',
		],
		[
			'provider' => 'mtcaptcha',
			'name'     => 'MTCaptcha',
			'status'   => 'mtcaptcha_status',
			'prefix'   => 'mtcaptcha_',
			'site'     => 'mtcaptcha_sitekey',
			'secret'   => 'mtcaptcha_privatekey',
		],
	];

	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return self::PLUGIN_SLUG;
	}

	/**
	 * Get the source plugin name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'Modern Events Calendar Pro';
	}

	/**
	 * Check if MEC Pro is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( self::PLUGIN_SLUG );
	}

	/**
	 * Detect the active MEC CAPTCHA provider and enabled form locations.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$options = get_option( 'mec_options', [] );

		if ( ! is_array( $options ) || ! isset( $options['settings'] ) || ! is_array( $options['settings'] ) ) {
			return [];
		}

		$settings = $options['settings'];

		foreach ( self::PROVIDERS as $provider ) {
			if ( empty( $settings[ $provider['status'] ] ) ) {
				continue;
			}

			// An enabled provider takes precedence even when its credentials are incomplete.
			if ( ! $this->has_credentials( $settings, $provider ) ) {
				return [];
			}

			return $this->detect_locations( $settings, $provider );
		}

		return [];
	}

	/**
	 * Check the keys used by the selected provider.
	 *
	 * @param array $settings MEC settings.
	 * @param array $provider Provider definition.
	 * @return bool
	 */
	private function has_credentials( array $settings, array $provider ): bool {
		$site   = $settings[ $provider['site'] ] ?? null;
		$secret = $settings[ $provider['secret'] ] ?? null;

		return is_string( $site ) && '' !== trim( $site ) && is_string( $secret ) && '' !== trim( $secret );
	}

	/**
	 * Build results for the configured MEC locations.
	 *
	 * @param array $settings MEC settings.
	 * @param array $provider Provider definition.
	 * @return DetectionResult[]
	 */
	private function detect_locations( array $settings, array $provider ): array {
		$results     = [];
		$fes_enabled = ! empty( $settings[ $provider['prefix'] . 'fes' ] );

		if ( ( $settings['booking_status'] ?? true ) && ! empty( $settings[ $provider['prefix'] . 'booking' ] ) ) {
			$notes = sprintf(
				/* translators: %s: CAPTCHA provider name. */
				__( 'MEC Pro booking uses %s. The hCaptcha booking integration suppresses MEC CAPTCHA on this form.', 'hcaptcha-for-forms-and-more' ),
				$provider['name']
			);

			$results[] = $this->build_result(
				$provider['provider'],
				'mec_booking',
				DetectionResult::CONFIDENCE_HIGH,
				$notes
			);
		}

		if ( $fes_enabled ) {
			$results[] = $this->build_result(
				$provider['provider'],
				'mec_fes',
				DetectionResult::CONFIDENCE_HIGH,
				sprintf(
					/* translators: %s: CAPTCHA provider name. */
					__( 'MEC Frontend Event Submission uses %s. The hCaptcha event submission integration suppresses MEC CAPTCHA on this form.', 'hcaptcha-for-forms-and-more' ),
					$provider['name']
				)
			);
		}

		return $results;
	}
}
