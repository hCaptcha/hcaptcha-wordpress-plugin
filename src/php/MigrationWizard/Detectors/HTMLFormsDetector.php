<?php
/**
 * HTML Forms detector.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detects the global reCAPTCHA v3 configuration on HTML Forms.
 */
class HTMLFormsDetector extends AbstractDetector {
	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'html-forms/html-forms.php';
	}

	/**
	 * Get the source plugin name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'HTML Forms';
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
	 * Detect a configured provider and an available form.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$settings  = get_option( 'hf_settings', [] );
		$recaptcha = is_array( $settings ) ? ( $settings['google_recaptcha'] ?? [] ) : [];

		if ( ! is_array( $recaptcha ) || ! $this->has_key( $recaptcha['site_key'] ?? '' ) || ! $this->has_key( $recaptcha['secret_key'] ?? '' ) ) {
			return [];
		}

		$form_ids = get_posts(
			[
				'post_type'      => 'html-form',
				'post_status'    => [ 'publish', 'private' ],
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			]
		);

		return $form_ids
			? [ $this->build_result( 'recaptcha', 'html_forms_form', DetectionResult::CONFIDENCE_HIGH ) ]
			: [];
	}

	/**
	 * Check whether a reCAPTCHA credential is present.
	 *
	 * @param mixed $key Credential.
	 * @return bool
	 */
	private function has_key( $key ): bool {
		return is_string( $key ) && '' !== trim( $key );
	}
}
