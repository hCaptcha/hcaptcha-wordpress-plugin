<?php
/**
 * Mailchimp for WordPress Procaptcha detector.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detects Prosopo Procaptcha fields in published Mailchimp forms.
 */
class MailchimpProcaptchaDetector extends AbstractDetector {
	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'mailchimp-for-wp/mailchimp-for-wp.php';
	}

	/**
	 * Get the source plugin name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'Mailchimp for WordPress';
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
	 * Detect active Procaptcha on a saved form.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$integrations = get_option( 'mc4wp_integrations', [] );
		$options      = is_array( $integrations ) ? ( $integrations['prosopo-procaptcha'] ?? [] ) : [];

		if ( ! is_array( $options ) || '1' !== ( $options['enabled'] ?? '' )
			|| ! $this->has_key( $options['site_key'] ?? '' ) || ! $this->has_key( $options['secret_key'] ?? '' ) ) {
			return [];
		}

		$form_ids = get_posts(
			[
				'post_type'      => 'mc4wp-form',
				'post_status'    => [ 'publish', 'private' ],
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			]
		);

		foreach ( $form_ids as $form_id ) {
			$content = get_post_field( 'post_content', (int) $form_id );

			if ( is_string( $content ) && preg_match( '/<input\b[^>]*\bname=[\'"]procaptcha[\'"][^>]*>/i', $content ) ) {
				return [
					$this->build_result(
						'procaptcha',
						'mailchimp_form',
						DetectionResult::CONFIDENCE_HIGH,
						'Disable the Prosopo integration after verifying hCaptcha on the Mailchimp form.'
					),
				];
			}
		}

		return [];
	}

	/**
	 * Check whether a Procaptcha credential is present.
	 *
	 * @param mixed $key Credential.
	 * @return bool
	 */
	private function has_key( $key ): bool {
		return is_string( $key ) && '' !== trim( $key );
	}
}
