<?php
/**
 * SupportCandy detector.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detects SupportCandy's shared CAPTCHA provider.
 */
class SupportCandyDetector extends AbstractDetector {
	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'supportcandy/supportcandy.php';
	}

	/**
	 * Get the source name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'SupportCandy';
	}

	/**
	 * Check whether SupportCandy is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( $this->get_source_plugin() );
	}

	/**
	 * Detect protected portal surfaces.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$options = get_option( 'wpsc-recaptcha-settings', [] );

		if ( ! is_array( $options ) ) {
			return [];
		}

		$provider = $options['captcha-provider'] ?? '';

		if ( 'google-recaptcha' === $provider && ! empty( $options['recaptcha-site-key'] )
			&& ! empty( $options['recaptcha-secret-key'] ) ) {
			$provider = 'recaptcha';
		} elseif ( 'cloudflare-turnstile' === $provider && ! empty( $options['cloudflare-site-key'] )
			&& ! empty( $options['cloudflare-secret-key'] ) ) {
			$provider = 'turnstile';
		} else {
			return [];
		}

		$surfaces = [ 'supportcandy_form', 'supportcandy_login', 'supportcandy_register', 'supportcandy_profile' ];

		// File upload validation is available only for Google reCAPTCHA v3.
		if ( 'recaptcha' === $provider && 3 === (int) ( $options['recaptcha-version'] ?? 0 ) ) {
			$surfaces[] = 'supportcandy_upload';
		}

		$results = [];

		foreach ( $surfaces as $surface ) {
			$results[] = $this->build_result( $provider, $surface, DetectionResult::CONFIDENCE_HIGH );
		}

		return $results;
	}
}
