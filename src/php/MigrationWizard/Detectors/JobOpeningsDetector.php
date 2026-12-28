<?php
/**
 * WP Job Openings detector.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detects CAPTCHA on the job application form.
 */
class JobOpeningsDetector extends AbstractDetector {
	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'wp-job-openings/wp-job-openings.php';
	}

	/**
	 * Get the source plugin name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'WP Job Openings';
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
	 * Detect new provider settings or the legacy reCAPTCHA switch.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		if ( function_exists( 'awsm_jobs_is_new_captcha_enabled' ) && awsm_jobs_is_new_captcha_enabled() ) {
			$selected = get_option( 'awsm_jobs_enable_captcha', 'none' );

			if ( ! in_array( $selected, [ 'recaptcha', 'turnstile' ], true ) ) {
				return [];
			}

			$prefix = 'recaptcha' === $selected && 'v3' === get_option( 'awsm_jobs_recaptcha_type', 'v2' )
				? 'awsm_jobs_recaptcha_v3_'
				: 'awsm_jobs_' . $selected . '_';
		} else {
			if ( 'enable' !== get_option( 'awsm_jobs_enable_recaptcha', '' ) ) {
				return [];
			}

			$selected = 'recaptcha';
			$prefix   = 'awsm_jobs_recaptcha_';
		}

		if ( ! $this->has_key( get_option( $prefix . 'site_key', '' ) )
			|| ! $this->has_key( get_option( $prefix . 'secret_key', '' ) ) ) {
			return [];
		}

		return [ $this->build_result( $selected, 'wp_job_openings_form', DetectionResult::CONFIDENCE_HIGH ) ];
	}

	/**
	 * Check whether a CAPTCHA credential is present.
	 *
	 * @param mixed $key Credential.
	 * @return bool
	 */
	private function has_key( $key ): bool {
		return is_string( $key ) && '' !== trim( $key );
	}
}
