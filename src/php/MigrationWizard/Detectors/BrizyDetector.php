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
				$found = (bool) preg_match( '/<form\b[^>]*\bbrz-form\b/i', (string) get_post_field( 'post_content', $post_id ) );

				return $found;
			}
		);

		return $found ? [ $this->build_result( 'recaptcha', 'brizy_form', DetectionResult::CONFIDENCE_MEDIUM ) ] : [];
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
