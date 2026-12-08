<?php
/**
 * DiviDetector class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\MigrationWizard\Detectors;

use ET\Builder\FrontEnd\Assets\DetectFeature;
use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detects native Divi reCAPTCHA on published contact and email opt-in forms.
 */
class DiviDetector extends AbstractDetector {
	/**
	 * Resolve the active Divi theme or builder plugin.
	 *
	 * @return string
	 */
	private function get_component(): string {
		if ( defined( 'ET_BUILDER_PLUGIN_VERSION' ) ) {
			return 'divi_builder';
		}

		$theme = get_template();

		return in_array( $theme, [ 'Divi', 'Extra' ], true ) ? strtolower( $theme ) : '';
	}

	/**
	 * Get the active source.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		$component = $this->get_component();

		return 'divi_builder' === $component ? 'divi-builder/divi-builder.php' : ucfirst( $component ?: 'divi' );
	}

	/**
	 * Get the source display name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'divi_builder' === $this->get_component() ? 'Divi Builder' : $this->get_source_plugin();
	}

	/**
	 * Check whether a Divi component is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return '' !== $this->get_component();
	}

	/**
	 * Scan published Divi modules for configured reCAPTCHA.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$component = $this->get_component();

		if ( '' === $component ) {
			return [];
		}

		$posts = get_posts(
			[
				'post_type'      => 'any',
				'post_status'    => [ 'publish', 'private' ],
				'posts_per_page' => -1,
				'fields'         => 'ids',
			]
		);

		$found = [];

		foreach ( $posts as $post_id ) {
			$content = (string) get_post_field( 'post_content', $post_id );

			if ( false !== strpos( $content, '[et_pb_' ) ) {
				$this->scan_shortcodes( $content, $found );
			}

			if ( false !== strpos( $content, '<!-- wp:divi/' ) ) {
				$this->scan_blocks( parse_blocks( $content ), $found );
			}
		}

		$results = [];

		foreach ( array_keys( $found ) as $form ) {
			$results[] = $this->build_result( 'recaptcha', $component . '_' . $form, DetectionResult::CONFIDENCE_MEDIUM );
		}

		return $results;
	}

	/**
	 * Inspect legacy Divi shortcodes individually.
	 *
	 * @param string $content Saved post content.
	 * @param array  $found   Confirmed forms.
	 *
	 * @return void
	 */
	private function scan_shortcodes( string $content, array &$found ): void {
		preg_match_all( '/\[(et_pb_contact_form|et_pb_signup)\b([^]]*)]/', $content, $matches, PREG_SET_ORDER );

		foreach ( $matches as $match ) {
			$attributes = shortcode_parse_atts( $match[2] );
			$account    = trim( (string) ( $attributes['recaptcha_list'] ?? '' ) );

			if (
				'on' !== ( $attributes['use_spam_service'] ?? '' ) ||
				'on' === ( $attributes['captcha'] ?? '' ) ||
				'' === $account ||
				in_array( strtolower( $account ), [ '0', 'none' ], true )
			) {
				continue;
			}

			$module = $match[0] . '[/' . $match[1] . ']';

			if ( $this->has_divi_recaptcha( $module ) ) {
				$found[ 'et_pb_signup' === $match[1] ? 'email_optin' : 'contact' ] = true;
			}
		}
	}

	/**
	 * Inspect Divi 5 blocks without letting one module confirm another.
	 *
	 * @param array $blocks Parsed blocks.
	 * @param array $found  Confirmed forms.
	 *
	 * @return void
	 */
	private function scan_blocks( array $blocks, array &$found ): void {
		if ( ! $this->has_divi_api() ) {
			return;
		}

		foreach ( $blocks as $block ) {
			$name = $block['blockName'] ?? '';

			if ( 'divi/contact-form' === $name && $this->has_divi_recaptcha( serialize_block( $block ) ) ) {
				$found['contact'] = true;
			}

			if ( ! empty( $block['innerBlocks'] ) ) {
				$this->scan_blocks( $block['innerBlocks'], $found );
			}
		}
	}

	/**
	 * Ask Divi to validate native reCAPTCHA when its detection API is available.
	 *
	 * @param string $content A single Divi module.
	 *
	 * @return bool
	 */
	protected function has_divi_recaptcha( string $content ): bool {
		return ! $this->has_divi_api() || DetectFeature::has_recaptcha_enabled( $content );
	}

	/**
	 * Check whether Divi's content detection API is available.
	 *
	 * @return bool
	 */
	protected function has_divi_api(): bool {
		return class_exists( DetectFeature::class );
	}
}
