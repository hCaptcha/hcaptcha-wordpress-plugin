<?php
/**
 * AvadaDetector class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detects native reCAPTCHA and Turnstile elements in published Avada forms.
 */
class AvadaDetector extends AbstractDetector {
	/**
	 * Get the source theme.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'Avada';
	}

	/**
	 * Get the source display name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'Avada';
	}

	/**
	 * Check whether the Avada theme is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return 'Avada' === get_template();
	}

	/**
	 * Detect configured CAPTCHA elements in published Avada forms.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$options = get_option( 'fusion_options', [] );

		if ( ! is_array( $options ) ) {
			return [];
		}

		$providers = [
			'recaptcha' => [ 'recaptcha_public', 'recaptcha_private', 'fusion_form_recaptcha' ],
			'turnstile' => [ 'turnstile_site_key', 'turnstile_secret_key', 'fusion_form_turnstile' ],
		];

		$posts = get_posts(
			[
				'post_type'      => 'fusion_form',
				'post_status'    => [ 'publish', 'private' ],
				'posts_per_page' => -1,
				'fields'         => 'ids',
			]
		);

		$found = [];

		foreach ( $posts as $post_id ) {
			$content = (string) get_post_field( 'post_content', $post_id );

			foreach ( $providers as $provider => $settings ) {
				[ $site_key, $secret_key, $shortcode ] = $settings;

				if (
					! empty( $options[ $site_key ] ) &&
					! empty( $options[ $secret_key ] ) &&
					preg_match( '~\[' . $shortcode . '[\s/\]]~', $content )
				) {
					$found[ $provider ] = true;
				}
			}
		}

		$results = [];

		foreach ( array_keys( $found ) as $provider ) {
			$results[] = $this->build_result( $provider, 'avada_form', DetectionResult::CONFIDENCE_MEDIUM );
		}

		if ( ! empty( $options['recaptcha_public'] ) && ! empty( $options['recaptcha_private'] ) ) {
			if ( ! empty( $options['recaptcha_login_form'] ) ) {
				foreach ( [ 'avada_login', 'avada_lost_password', 'avada_register' ] as $surface ) {
					$results[] = $this->build_result( 'recaptcha', $surface, DetectionResult::CONFIDENCE_HIGH );
				}
			}

			if ( ! empty( $options['recaptcha_comment_form'] ) ) {
				$results[] = $this->build_result( 'recaptcha', 'wp_comment', DetectionResult::CONFIDENCE_HIGH );
			}
		}

		return $results;
	}
}
