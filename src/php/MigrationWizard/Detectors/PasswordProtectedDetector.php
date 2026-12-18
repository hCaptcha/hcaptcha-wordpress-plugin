<?php
/**
 * PasswordProtectedDetector class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detects native reCAPTCHA on the Password Protected form.
 */
class PasswordProtectedDetector extends AbstractDetector {
	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'password-protected/password-protected.php';
	}

	/**
	 * Get the source display name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'Password Protected';
	}

	/**
	 * Check whether Password Protected is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( $this->get_source_plugin() );
	}

	/**
	 * Detect the enabled reCAPTCHA version and its configured keys.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$settings = get_option( 'password_protected_recaptcha', [] );

		if ( ! is_array( $settings ) || empty( $settings['enable'] ) ) {
			return [];
		}

		$version = $settings['version'] ?? '';

		if ( ! in_array( $version, [ 'google_recaptcha_v2', 'google_recaptcha_v3' ], true ) ) {
			return [];
		}

		$key_prefix = 'google_recaptcha_v3' === $version ? 'v3' : 'v2';
		$site_key   = trim( (string) ( $settings[ $key_prefix . '_site_key' ] ?? '' ) );
		$secret_key = trim( (string) ( $settings[ $key_prefix . '_secret_key' ] ?? '' ) );

		if ( '' === $site_key || '' === $secret_key ) {
			return [];
		}

		return [ $this->build_result( 'recaptcha', 'password_protected_form', DetectionResult::CONFIDENCE_HIGH ) ];
	}
}
