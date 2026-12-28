<?php
/**
 * AbstractDetector class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;
use HCaptcha\MigrationWizard\SourceDetectorInterface;
use HCaptcha\MigrationWizard\SurfaceMapping;

/**
 * Class AbstractDetector.
 *
 * Base class for source plugin detectors.
 */
abstract class AbstractDetector implements SourceDetectorInterface {

	/**
	 * Posts loaded per detection query.
	 */
	protected const SCAN_BATCH_SIZE = 100;

	/**
	 * Most posts one detector inspects, so a scan of a large site finishes in one request.
	 */
	protected const SCAN_MAX_POSTS = 5000;

	/**
	 * Whether a query reached the inspection limit.
	 *
	 * @var bool
	 */
	protected bool $limit_reached = false;

	/**
	 * Read and clear the flag between scans.
	 *
	 * @return bool
	 */
	public function take_limit_reached(): bool {
		$reached             = $this->limit_reached;
		$this->limit_reached = false;

		return $reached;
	}

	/**
	 * Visit the posts selected by a query in bounded batches.
	 *
	 * WP_Query loads each batch, and its meta when asked, with one query instead of one
	 * query per post. Newly read posts are dropped from request-local caches after use;
	 * a persistent cache shared with other requests must remain intact.
	 *
	 * @param array    $query_args get_posts() arguments.
	 * @param callable $callback   Receives one post ID. Returning true stops the scan.
	 * @param bool     $with_meta  Whether the callback reads post meta.
	 *
	 * @return void
	 */
	protected function each_post( array $query_args, callable $callback, bool $with_meta = false ): void {
		unset( $query_args['numberposts'], $query_args['nopaging'], $query_args['fields'] );

		$query_args     = array_merge(
			$query_args,
			[
				'posts_per_page'         => static::SCAN_BATCH_SIZE,
				'orderby'                => 'ID',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => $with_meta,
			]
		);
		$external_cache = wp_using_ext_object_cache();

		for ( $page = 1; ( $page - 1 ) * static::SCAN_BATCH_SIZE < static::SCAN_MAX_POSTS; $page++ ) {
			$posts = (array) get_posts( array_merge( $query_args, [ 'paged' => $page ] ) );

			foreach ( $posts as $post ) {
				$post_id = (int) ( is_object( $post ) ? $post->ID : $post );
				$stop    = true === $callback( $post_id );

				if ( ! $external_cache ) {
					wp_cache_delete( $post_id, 'posts' );

					if ( $with_meta ) {
						wp_cache_delete( $post_id, 'post_meta' );
					}
				}

				if ( $stop ) {
					return;
				}
			}

			if ( count( $posts ) < static::SCAN_BATCH_SIZE ) {
				return;
			}
		}

		$this->limit_reached = true;
	}

	/**
	 * Check if a plugin is active.
	 *
	 * @param string $plugin_slug Plugin slug (e.g., 'plugin-dir/plugin-file.php').
	 *
	 * @return bool
	 */
	protected function is_plugin_active( string $plugin_slug ): bool {
		$active_plugins = get_option( 'active_plugins', [] );

		if ( is_array( $active_plugins ) && in_array( $plugin_slug, $active_plugins, true ) ) {
			return true;
		}

		return function_exists( 'is_multisite' ) && is_multisite() &&
			isset( get_site_option( 'active_sitewide_plugins', [] )[ $plugin_slug ] );
	}

	/**
	 * Build a DetectionResult for a given surface.
	 *
	 * @param string $provider   Provider (recaptcha/turnstile/mtcaptcha).
	 * @param string $surface_id Normalized surface identifier.
	 * @param string $confidence Confidence level.
	 * @param string $notes      Optional notes.
	 * @param string $label      Optional display label for an unsupported surface.
	 *
	 * @return DetectionResult
	 */
	protected function build_result( string $provider, string $surface_id, string $confidence, string $notes = '', string $label = '' ): DetectionResult {
		$mapping = SurfaceMapping::get( $surface_id );

		$support_status        = $mapping ? DetectionResult::STATUS_SUPPORTED : DetectionResult::STATUS_UNSUPPORTED;
		$hcaptcha_option_key   = $mapping[0] ?? '';
		$hcaptcha_option_value = $mapping[1] ?? '';
		$surface_label         = $label ?: ( $mapping[2] ?? $surface_id );

		return new DetectionResult(
			[
				'provider'              => $provider,
				'source_plugin'         => $this->get_source_plugin(),
				'source_name'           => $this->get_source_name(),
				'surface'               => $surface_id,
				'surface_label'         => $surface_label,
				'confidence'            => $confidence,
				'support_status'        => $support_status,
				'hcaptcha_option_key'   => $hcaptcha_option_key,
				'hcaptcha_option_value' => $hcaptcha_option_value,
				'notes'                 => $notes,
			]
		);
	}
}
