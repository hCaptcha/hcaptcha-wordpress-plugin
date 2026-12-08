<?php
/**
 * The Form class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\Brizy;

use Brizy_Editor;
use Brizy_Editor_Project;
use Throwable;

/**
 * Class Form.
 * Supports Brizy form.
 */
class Form extends Base {
	/**
	 * Script handle.
	 */
	public const HANDLE = 'hcaptcha-brizy';

	/**
	 * Nonce action.
	 */
	protected const ACTION = 'hcaptcha_brizy_form';

	/**
	 * Nonce name.
	 */
	protected const NAME = 'hcaptcha_brizy_nonce';

	/**
	 * Add captcha hook.
	 */
	protected const ADD_CAPTCHA_HOOK = 'brizy_content';

	/**
	 * Verify hook.
	 */
	protected const VERIFY_HOOK = 'brizy_form';

	/**
	 * Register native reCAPTCHA coordination.
	 */
	protected function init_hooks(): void {
		parent::init_hooks();

		add_action( 'init', [ $this, 'disable_native_recaptcha' ], 9 );
	}

	/**
	 * Hide Brizy reCAPTCHA accounts for protected forms in this request only.
	 */
	public function disable_native_recaptcha(): void {
		if ( is_admin() && ! $this->is_form_submission() ) {
			return;
		}

		if ( ! class_exists( Brizy_Editor_Project::class ) ) {
			return;
		}

		// Brizy_Editor_Project::get() creates a project if none exists.
		$projects = get_posts(
			[
				'post_type'              => Brizy_Editor_Project::BRIZY_PROJECT,
				'post_status'            => 'publish',
				'numberposts'            => 1,
				'fields'                 => 'ids',
				// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Match Brizy's project lookup, which bypasses query filters.
				'suppress_filters'       => true,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			]
		);
		if ( ! $projects ) {
			return;
		}

		try {
			$project = Brizy_Editor_Project::get();
		} catch ( Throwable $e ) {
			return;
		}
		if ( ! $project ) {
			return;
		}

		$accounts = $project->getAccounts();
		if ( ! is_array( $accounts ) ) {
			return;
		}

		$project->setAccounts(
			array_values(
				array_filter(
					$accounts,
					static function ( $account ): bool {
						return ! is_array( $account ) || 'recaptcha' !== ( $account['group'] ?? '' );
					}
				)
			)
		);
	}

	/**
	 * Check whether the request submits a Brizy form.
	 */
	private function is_form_submission(): bool {
		if ( ! class_exists( Brizy_Editor::class ) || ! wp_doing_ajax() ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- Read-only request routing; Brizy verifies the submission.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';

		return Brizy_Editor::prefix( '_submit_form' ) === $action;
	}
}
