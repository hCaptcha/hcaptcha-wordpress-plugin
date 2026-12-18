<?php
/**
 * BeaverBuilderDetector class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Class BeaverBuilderDetector.
 *
 * Detects reCAPTCHA usage configured in Beaver Builder form modules.
 * Beaver Builder stores per-form settings in the '_fl_builder_data' post meta
 * as a serialized flat array of node objects, each containing a 'settings' object.
 */
class BeaverBuilderDetector extends AbstractDetector {
	/** Layouts loaded per database query. */
	private const LAYOUT_BATCH_SIZE = 100;


	/**
	 * Beaver Builder plugin slug.
	 */
	private const PLUGIN_SLUG = 'bb-plugin/fl-builder.php';

	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return self::PLUGIN_SLUG;
	}

	/**
	 * Get the source plugin display name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'Beaver Builder';
	}

	/**
	 * Check if this detector is applicable.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( self::PLUGIN_SLUG );
	}

	/**
	 * Run detection.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$results = [];

		foreach ( $this->get_recaptcha_modules() as $module ) {
			$surface   = 'subscribe-form' === $module ? 'beaver_builder_subscribe' : 'beaver_builder_contact';
			$results[] = $this->build_result( 'recaptcha', $surface, DetectionResult::CONFIDENCE_HIGH );
		}

		return $results;
	}

	/**
	 * Find protected contact and subscribe modules in Beaver Builder post meta.
	 *
	 * @return string[] Module types.
	 */
	private function get_recaptcha_modules(): array {
		global $wpdb;

		$has_key = '%' . $wpdb->esc_like( 'recaptcha_site_key' ) . '%';

		$found = [];

		for ( $offset = 0; ; $offset += self::LAYOUT_BATCH_SIZE ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$meta_values = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT pm.meta_value FROM $wpdb->postmeta pm INNER JOIN $wpdb->posts p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value LIKE %s AND p.post_status IN ('publish', 'private') ORDER BY pm.meta_id ASC LIMIT %d OFFSET %d",
					'_fl_builder_data',
					$has_key,
					self::LAYOUT_BATCH_SIZE,
					$offset
				)
			);

			foreach ( $meta_values as $meta_value ) {
				$data = maybe_unserialize( $meta_value );

				if ( ! is_array( $data ) ) {
					continue;
				}

				foreach ( $data as $node ) {
					$module = $this->get_protected_module( $node );

					if ( '' !== $module ) {
						$found[ $module ] = true;
					}
				}

				if ( 2 === count( $found ) ) {
					return array_keys( $found );
				}
			}

			if ( count( $meta_values ) < self::LAYOUT_BATCH_SIZE ) {
				break;
			}
		}

		return array_keys( $found );
	}

	/**
	 * Get a module type only when its reCAPTCHA is enabled and configured.
	 *
	 * @param mixed $node Beaver Builder node.
	 * @return string
	 */
	private function get_protected_module( $node ): string {
		if ( ! is_object( $node ) || ! isset( $node->settings ) || ! is_object( $node->settings ) ) {
			return '';
		}

		$module = $node->settings->type ?? '';

		if (
			! isset( $node->settings->recaptcha_site_key, $node->settings->recaptcha_secret_key )
			|| ! in_array( $module, [ 'contact-form', 'subscribe-form' ], true )
		) {
			return '';
		}

		$toggle = 'subscribe-form' === $module ? 'show_recaptcha' : 'recaptcha_toggle';

		if ( 'show' !== ( $node->settings->{$toggle} ?? '' )
			|| '' === trim( (string) $node->settings->recaptcha_site_key )
			|| '' === trim( (string) $node->settings->recaptcha_secret_key ) ) {
			return '';
		}

		return $module;
	}
}
