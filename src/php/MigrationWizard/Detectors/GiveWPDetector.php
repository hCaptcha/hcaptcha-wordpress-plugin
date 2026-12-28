<?php
/**
 * GiveWP detector.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detects reCAPTCHA on the donor dashboard email access form.
 */
class GiveWPDetector extends AbstractDetector {
	/** GiveWP also accepts boolean true stored by give_update_option(). */
	private const ENABLED_VALUES = [ 'enabled', 'on', 'yes', true ];

	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'give/give.php';
	}

	/**
	 * Get the source name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'GiveWP';
	}

	/**
	 * Check whether GiveWP is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( $this->get_source_plugin() );
	}

	/**
	 * Detect the configured donor dashboard CAPTCHA.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$options = get_option( 'give_settings', [] );

		if (
			! is_array( $options )
			|| empty( $options['recaptcha_secret'] )
			|| empty( $options['recaptcha_key'] )
			|| ! in_array( $options['email_access'] ?? '', self::ENABLED_VALUES, true )
			|| ! in_array( $options['enable_recaptcha'] ?? '', self::ENABLED_VALUES, true )
		) {
			return [];
		}

		return [ $this->build_result( 'recaptcha', 'give_wp_donor_dashboard', DetectionResult::CONFIDENCE_HIGH ) ];
	}
}
