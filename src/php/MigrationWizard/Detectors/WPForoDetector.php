<?php
/**
 * WpForo detector.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detects wpForo's native reCAPTCHA form switches.
 */
class WPForoDetector extends AbstractDetector {
	/**
	 * Native form setting to hCaptcha surface mapping.
	 */
	public const SURFACE_MAP = [
		'topic_editor'      => 'wpforo_new_topic',
		'post_editor'       => 'wpforo_reply',
		'wpf_login_form'    => 'wpforo_login',
		'wpf_reg_form'      => 'wpforo_register',
		'wpf_lostpass_form' => 'wpforo_lost_password',
		'login_form'        => 'wp_login',
		'reg_form'          => 'wp_register',
		'lostpass_form'     => 'wp_lost_password',
	];
	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'wpforo/wpforo.php';
	}

	/**
	 * Get the source name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'wpForo';
	}

	/**
	 * Check whether wpForo is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( $this->get_source_plugin() );
	}

	/**
	 * Detect the enabled forum and WordPress forms.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$options = get_option( 'wpforo_recaptcha', [] );

		if ( ! is_array( $options ) || empty( $options['site_key'] ) || empty( $options['secret_key'] ) ) {
			return [];
		}

		$results = [];

		foreach ( self::SURFACE_MAP as $setting => $surface ) {
			if ( ! empty( $options[ $setting ] ) ) {
				$results[] = $this->build_result( 'recaptcha', $surface, DetectionResult::CONFIDENCE_HIGH );
			}
		}

		return $results;
	}
}
