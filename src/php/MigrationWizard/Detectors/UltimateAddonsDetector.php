<?php
/**
 * Ultimate Addons for Elementor detector.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;
use JsonException;

/**
 * Detects reCAPTCHA v3 fields in published Ultimate Addons registration forms.
 */
class UltimateAddonsDetector extends AbstractDetector {
	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'ultimate-elementor/ultimate-elementor.php';
	}

	/**
	 * Get the source plugin name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'Ultimate Addons for Elementor';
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
	 * Detect a configured reCAPTCHA field on a published registration form.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$options = is_multisite() ? get_site_option( '_uael_integration', [] ) : get_option( '_uael_integration', [] );

		if ( ! is_array( $options ) || empty( $options['recaptcha_v3_key'] ) || empty( $options['recaptcha_v3_secretkey'] ) ) {
			return [];
		}

		$found = false;

		// The Elementor data index narrows the scan to posts containing this widget.
		$this->each_post(
			[
				'post_type'   => array_merge( get_post_types( [ 'exclude_from_search' => false ] ), [ 'elementor_library' ] ),
				'post_status' => [ 'publish', 'private' ],
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'  => [
					[
						'key'     => '_elementor_data',
						'value'   => 'uael-registration-form',
						'compare' => 'LIKE',
					],
				],
			],
			function ( int $post_id ) use ( &$found ): bool {
				$data = get_post_meta( $post_id, '_elementor_data', true );

				try {
					$decoded_data = is_string( $data ) ? json_decode( $data, true, 512, JSON_THROW_ON_ERROR ) : null;
				} catch ( JsonException $e ) {
					$decoded_data = null;
				}

				$found = is_array( $decoded_data ) && $this->has_recaptcha_field( $decoded_data );

				return $found;
			},
			true
		);

		if ( ! $found ) {
			return [];
		}

		return [
			$this->build_result(
				'recaptcha',
				'ultimate_addons_register',
				DetectionResult::CONFIDENCE_HIGH,
				__( 'Disable the Ultimate Addons reCAPTCHA field after verifying hCaptcha on the registration form.', 'hcaptcha-for-forms-and-more' )
			),
		];
	}

	/**
	 * Find a registration widget with a reCAPTCHA v3 field.
	 *
	 * @param array $elements Elementor elements.
	 * @return bool
	 */
	private function has_recaptcha_field( array $elements ): bool {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( 'uael-registration-form' === ( $element['widgetType'] ?? '' ) && $this->widget_has_recaptcha( $element ) ) {
				return true;
			}

			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) && $this->has_recaptcha_field( $element['elements'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check the fields configured on a registration widget.
	 *
	 * @param array $widget Registration widget configuration.
	 * @return bool
	 */
	private function widget_has_recaptcha( array $widget ): bool {
		$fields = $widget['settings']['fields_list'] ?? [];

		if ( ! is_array( $fields ) ) {
			return false;
		}

		foreach ( $fields as $field ) {
			if ( is_array( $field ) && 'recaptcha_v3' === ( $field['field_type'] ?? '' ) ) {
				return true;
			}
		}

		return false;
	}
}
