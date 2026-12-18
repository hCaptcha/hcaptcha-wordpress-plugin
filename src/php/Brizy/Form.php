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
	 * Post meta key of the Brizy project.
	 */
	private const PROJECT_META_KEY = 'brizy-project';

	/**
	 * Native reCAPTCHA accounts hidden in this request.
	 *
	 * @var array
	 */
	private array $hidden_accounts = [];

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

		$this->hide_recaptcha_accounts( $project );
	}

	/**
	 * Hide the project's reCAPTCHA accounts and keep them in any project saved in this request.
	 *
	 * The project is shared by the whole request. If Brizy saves it, the saved accounts must
	 * still include the native reCAPTCHA, or it would be lost for good.
	 *
	 * @param Brizy_Editor_Project|object $project Brizy project.
	 *
	 * @return void
	 */
	public function hide_recaptcha_accounts( $project ): void {
		$accounts = $project->getAccounts();
		if ( ! is_array( $accounts ) ) {
			return;
		}

		$visible = [];
		$hidden  = [];

		foreach ( $accounts as $account ) {
			if ( is_array( $account ) && 'recaptcha' === ( $account['group'] ?? '' ) ) {
				$hidden[] = $account;
			} else {
				$visible[] = $account;
			}
		}

		if ( ! $hidden ) {
			return;
		}

		$this->hidden_accounts = $hidden;

		add_filter( 'sanitize_post_meta_' . self::PROJECT_META_KEY, [ $this, 'restore_hidden_accounts' ] );
		$project->setAccounts( $visible );
	}

	/**
	 * Put the hidden reCAPTCHA accounts back into a project that Brizy saves.
	 *
	 * @param mixed $value Project storage being saved.
	 *
	 * @return mixed
	 */
	public function restore_hidden_accounts( $value ) {
		if ( ! is_array( $value ) || ! array_key_exists( 'accounts', $value ) ) {
			return $value;
		}

		$accounts = is_array( $value['accounts'] ) ? array_values( $value['accounts'] ) : [];

		foreach ( $this->hidden_accounts as $account ) {
			if ( ! in_array( $account, $accounts, true ) ) {
				$accounts[] = $account;
			}
		}

		$value['accounts'] = $accounts;

		return $value;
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
