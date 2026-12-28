<?php
/**
 * BrizyDetector class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\MigrationWizard\Detectors;

use Brizy_Editor_Accounts_ServiceAccountManager;
use Brizy_Editor_Project;
use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detects Brizy reCAPTCHA configured for published forms.
 */
class BrizyDetector extends AbstractDetector {
	/** Brizy form marker in page and compiled section HTML. */
	private const FORM_PATTERN = '/<form\b[^>]*\bbrz-form\b/i';

	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'brizy/brizy.php';
	}

	/**
	 * Get the source display name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'Brizy';
	}

	/**
	 * Check whether Brizy is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( $this->get_source_plugin() );
	}

	/**
	 * Detect an active account and a published Brizy form.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		if ( ! $this->has_recaptcha_account() ) {
			return [];
		}

		$found = false;

		$this->each_post(
			[
				'post_type'   => 'any',
				'post_status' => [ 'publish', 'private' ],
			],
			static function ( int $post_id ) use ( &$found ): bool {
				$found = (bool) preg_match( self::FORM_PATTERN, (string) get_post_field( 'post_content', $post_id ) );

				return $found;
			}
		);

		if ( ! $found && ! $this->has_compiled_form() ) {
			return [];
		}

		return [ $this->build_result( 'recaptcha', 'brizy_form', DetectionResult::CONFIDENCE_MEDIUM ) ];
	}

	/**
	 * Published popups and blocks with inclusion rules can appear without a page reference.
	 * Other global blocks must be reachable from a displayed document.
	 *
	 * @return bool
	 */
	private function has_compiled_form(): bool {
		$found   = false;
		$forms   = [];
		$parents = [];
		$used    = [];

		$this->each_post(
			[
				'post_type'   => [ 'brizy-global-block', 'editor-popup' ],
				'post_status' => 'publish',
			],
			static function ( int $post_id ) use ( &$found, &$forms, &$parents, &$used ): bool {
				$html = self::compiled_html( $post_id );

				if ( '' === $html ) {
					return false;
				}

				$has_form = (bool) preg_match( self::FORM_PATTERN, $html );

				if ( 'editor-popup' === get_post_type( $post_id ) || self::has_inclusion_rule( $post_id ) ) {
					$found = $has_form;
					$used += self::block_references( $html );

					return $found;
				}

				$uid = get_post_meta( $post_id, 'brizy_post_uid', true );

				if ( ! is_string( $uid ) || '' === $uid ) {
					return false;
				}

				if ( $has_form ) {
					$forms[ $uid ] = true;
				} else {
					foreach ( self::block_references( $html ) as $child => $_ ) {
						$parents[ $child ][] = $uid;
					}
				}

				return false;
			},
			true
		);

		if ( $found || ! $forms ) {
			return $found;
		}

		$forms = self::include_parent_blocks( $forms, $parents );

		if ( array_intersect_key( $forms, $used ) ) {
			return true;
		}

		return $this->has_page_reference( $forms );
	}

	/**
	 * Include blocks that embed a form indirectly, visiting each UID once even in a cycle.
	 *
	 * @param array $forms   Form blocks keyed by UID.
	 * @param array $parents Parent UIDs keyed by child UID.
	 *
	 * @return array
	 */
	private static function include_parent_blocks( array $forms, array $parents ): array {
		$pending = array_keys( $forms );

		while ( $pending ) {
			$child = array_pop( $pending );

			foreach ( $parents[ $child ] ?? [] as $parent ) {
				if ( ! isset( $forms[ $parent ] ) ) {
					$forms[ $parent ] = true;
					$pending[]        = $parent;
				}
			}
		}

		return $forms;
	}

	/**
	 * Find a page referencing any of the form blocks.
	 *
	 * @param array $forms Form blocks keyed by UID.
	 *
	 * @return bool
	 */
	private function has_page_reference( array $forms ): bool {
		$found = false;

		// Brizy removes global block placeholders from post_content when compiling a page.
		$this->each_post(
			[
				'post_type'   => 'any',
				'post_status' => [ 'publish', 'private' ],
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only load metadata for Brizy documents.
				'meta_key'    => 'brizy-compiled-sections',
			],
			static function ( int $post_id ) use ( &$found, $forms ): bool {
				$found = (bool) array_intersect_key( self::block_references( self::compiled_html( $post_id ) ), $forms );

				return $found;
			},
			true
		);

		return $found;
	}

	/**
	 * Read the HTML Brizy renders from a document's compiled sections.
	 *
	 * @param int $post_id Document ID.
	 *
	 * @return string
	 */
	private static function compiled_html( int $post_id ): string {
		$encoded = get_post_meta( $post_id, 'brizy-compiled-sections', true );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Brizy stores compiled JSON as base64.
		$sections = is_string( $encoded ) ? json_decode( (string) base64_decode( $encoded, true ), true ) : [];

		if ( ! is_array( $sections['blocks'] ?? null ) ) {
			return '';
		}

		return implode( "\n", array_filter( array_column( $sections['blocks'], 'html' ), 'is_string' ) );
	}

	/**
	 * Collect exact UIDs from Brizy global block placeholders.
	 *
	 * @param string $html Compiled HTML.
	 *
	 * @return array<string, bool>
	 */
	private static function block_references( string $html ): array {
		preg_match_all( '~\{\{\s*brizy_dc_global_block(?=\s)[^{}]*?\suid\s*=\s*(["\'])([^"\'\s{}]+)\1[^{}]*\}\}~', $html, $matches );

		return array_fill_keys( $matches[2] ?? [], true );
	}

	/**
	 * Check current and legacy Brizy rules for a placement, ignoring exclusions.
	 *
	 * @param int $post_id Global block ID.
	 *
	 * @return bool
	 */
	private static function has_inclusion_rule( int $post_id ): bool {
		$rules = get_post_meta( $post_id, 'brizy-rules', true );

		if ( ! $rules ) {
			$rules = get_post_meta( $post_id, 'brizy-template-rules', true );
		}

		foreach ( (array) $rules as $rule ) {
			// Brizy_Admin_Rule::TYPE_INCLUDE is stored as 1.
			if ( is_array( $rule ) && in_array( $rule['type'] ?? null, [ 1, '1' ], true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Confirm Brizy has a usable reCAPTCHA account.
	 *
	 * @return bool
	 */
	protected function has_recaptcha_account(): bool {
		if ( ! class_exists( Brizy_Editor_Project::class ) || ! class_exists( Brizy_Editor_Accounts_ServiceAccountManager::class ) ) {
			return false;
		}

		$project = Brizy_Editor_Project::get();

		if ( ! $project ) {
			return false;
		}

		$accounts = ( new Brizy_Editor_Accounts_ServiceAccountManager( $project ) )->getAccountsByGroup( 'recaptcha' );
		foreach ( $accounts as $account ) {
			$settings = $account->convertToOptionValue();

			if (
				! empty( $settings['secretkey'] ) &&
				! empty( $settings['sitekey'] ) &&
				'recaptcha' === $account->getService()
			) {
				return true;
			}
		}

		return false;
	}
}
