<?php
/**
 * Profile Builder detector.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detects configured reCAPTCHA and Turnstile fields on Profile Builder forms.
 */
class ProfileBuilderDetector extends AbstractDetector {
	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'profile-builder/index.php';
	}

	/**
	 * Get the source plugin name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'Profile Builder';
	}

	/**
	 * Check whether Profile Builder is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( $this->get_source_plugin() );
	}

	/**
	 * Detect old CAPTCHA on the supported plugin forms.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$fields = get_option( 'wppb_manage_fields', [] );

		if ( ! is_array( $fields ) ) {
			return [];
		}

		$mapping    = [
			'pb_login'            => 'profile_builder_login',
			'pb_register'         => 'profile_builder_register',
			'pb_recover_password' => 'profile_builder_lost_pass',
		];
		$wp_mapping = [
			'default_wp_login'            => 'wp_login',
			'default_wp_register'         => 'wp_register',
			'default_wp_recover_password' => 'wp_lost_password',
			'default_wp_comments'         => 'wp_comment',
		];
		$results    = [];

		foreach ( $fields as $field ) {
			$config = is_array( $field ) ? $this->get_captcha_config( $field ) : [];

			if ( ! $config ) {
				continue;
			}

			foreach ( $mapping as $form => $surface ) {
				if ( false !== strpos( $config['forms'], $form ) ) {
					$results[] = $this->build_result( $config['provider'], $surface, DetectionResult::CONFIDENCE_HIGH );
				}
			}

			foreach ( $wp_mapping as $form => $surface ) {
				if ( false !== strpos( $config['wp_forms'], $form ) ) {
					$results[] = $this->build_result( $config['provider'], $surface, DetectionResult::CONFIDENCE_HIGH );
				}
			}
		}

		return $results;
	}

	/**
	 * Get a configured CAPTCHA field's provider and selected forms.
	 *
	 * @param array $field Profile Builder field.
	 * @return array
	 */
	private function get_captcha_config( array $field ): array {
		if ( 'reCAPTCHA' === ( $field['field'] ?? '' ) ) {
			$provider = 'recaptcha';
			$list_key = 'captcha-pb-forms';
			$wp_key   = 'captcha-wp-forms';
			$site_key = 'public-key';
			$secret   = 'private-key';
		} elseif ( 'Turnstile' === ( $field['field'] ?? '' ) ) {
			$provider = 'turnstile';
			$list_key = 'turnstile-pb-forms';
			$wp_key   = 'turnstile-wp-forms';
			$site_key = 'turnstile-site-key';
			$secret   = 'turnstile-secret-key';
		} else {
			return [];
		}

		if ( empty( $field[ $site_key ] ) || empty( $field[ $secret ] ) ) {
			return [];
		}

		return [
			'provider' => $provider,
			'forms'    => is_string( $field[ $list_key ] ?? null ) ? $field[ $list_key ] : '',
			'wp_forms' => is_string( $field[ $wp_key ] ?? null ) ? $field[ $wp_key ] : '',
		];
	}
}
