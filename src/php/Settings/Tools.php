<?php
/**
 * Tools class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Settings;

use HCaptcha\Helpers\Request;
use HCaptcha\Helpers\Utils;
use HCaptcha\MigrationWizard\MigrationWizard;

/**
 * Class Tools
 *
 * Settings page "Tools".
 */
class Tools extends PluginSettingsBase {

	/**
	 * Admin script and style handle.
	 */
	public const HANDLE = 'hcaptcha-tools';

	/**
	 * Script localization object.
	 */
	public const OBJECT = 'HCaptchaToolsObject';

	/**
	 * Export settings ajax action.
	 */
	public const EXPORT_ACTION = 'hcaptcha-export';

	/**
	 * Import settings ajax action.
	 */
	public const IMPORT_ACTION = 'hcaptcha-import';

	/**
	 * User settings meta key.
	 */
	public const USER_SETTINGS_META = 'hcaptcha_user_settings';

	/**
	 * Get page title.
	 *
	 * @return string
	 */
	protected function page_title(): string {
		return __( 'Tools', 'hcaptcha-for-forms-and-more' );
	}

	/**
	 * Get section title.
	 *
	 * @return string
	 */
	protected function section_title(): string {
		return 'tools';
	}

	/**
	 * Get form fields for the command palette.
	 *
	 * @return array
	 */
	public function command_palette_form_fields(): array {
		return [
			'hcaptcha-migration-wizard' => [
				'label' => __( 'Migration Wizard', 'hcaptcha-for-forms-and-more' ),
			],
			'hcaptcha-section-export'   => [
				'label' => __( 'Export Options', 'hcaptcha-for-forms-and-more' ),
			],
			'hcaptcha-section-import'   => [
				'label' => __( 'Import Options', 'hcaptcha-for-forms-and-more' ),
			],
		];
	}

	/**
	 * Migration wizard instance.
	 *
	 * @var MigrationWizard
	 */
	private MigrationWizard $migration_wizard;

	/**
	 * AJAX requests can reach admin-ajax.php without a tab referer.
	 */
	public function init(): void {
		parent::init();

		if ( wp_doing_ajax() && ! isset( $this->migration_wizard ) ) {
			$this->register_ajax_actions();
		}
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	protected function init_hooks(): void {
		parent::init_hooks();
		$this->register_ajax_actions();
	}

	/**
	 * Register handlers with their own nonce and capability checks.
	 */
	private function register_ajax_actions(): void {
		$this->migration_wizard = new MigrationWizard();
		$this->migration_wizard->init();

		add_action( 'wp_ajax_' . self::EXPORT_ACTION, [ $this, 'ajax_handle_export' ] );
		add_action( 'wp_ajax_' . self::IMPORT_ACTION, [ $this, 'ajax_handle_import' ] );
	}

	/**
	 * Enqueue class scripts.
	 *
	 * @return void
	 */
	public function admin_enqueue_scripts(): void {
		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::HANDLE,
			constant( 'HCAPTCHA_URL' ) . "/assets/js/tools$min.js",
			[ 'jquery' ],
			constant( 'HCAPTCHA_VERSION' ),
			true
		);

		wp_enqueue_style(
			self::HANDLE,
			constant( 'HCAPTCHA_URL' ) . "/assets/css/tools$min.css",
			[],
			constant( 'HCAPTCHA_VERSION' )
		);

		wp_localize_script(
			self::HANDLE,
			self::OBJECT,
			[
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'exportAction'   => self::EXPORT_ACTION,
				'exportNonce'    => wp_create_nonce( self::EXPORT_ACTION ),
				'importAction'   => self::IMPORT_ACTION,
				'importNonce'    => wp_create_nonce( self::IMPORT_ACTION ),
				'exportFailed'   => __( 'Export failed.', 'hcaptcha-for-forms-and-more' ),
				'importFailed'   => __( 'Import failed.', 'hcaptcha-for-forms-and-more' ),
				'selectJsonFile' => __( 'Please select a JSON file.', 'hcaptcha-for-forms-and-more' ),
			]
		);

		$this->migration_wizard->admin_enqueue_scripts();
	}

	/**
	 * Handle Export.
	 *
	 * @return void
	 */
	public function ajax_handle_export(): void {
		$this->run_checks( self::EXPORT_ACTION );

		$include_keys = 'on' === Request::filter_input( INPUT_POST, 'include_keys' );

		$transfer = new SettingsTransfer();
		$data     = $transfer->build_export_payload( $include_keys );

		wp_send_json( $data );
	}

	/**
	 * Handle Import.
	 *
	 * @return void
	 * @noinspection PhpUnreachableStatementInspection
	 */
	public function ajax_handle_import(): void {
		$this->run_checks( self::IMPORT_ACTION );

		// Nonce is checked in run_checks().
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$file         = (array) ( $_FILES['import_file'] ?? [] );
		$filename     = (string) ( $file['tmp_name'] ?? '' );
		$upload_error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if (
			'' === $filename ||
			UPLOAD_ERR_OK !== $upload_error ||
			! is_uploaded_file( $filename )
		) {
			wp_send_json_error( [ 'message' => __( 'Import failed.', 'hcaptcha-for-forms-and-more' ) ] );

			return; // For testing purposes.
		}

		$include_keys = 'on' === Request::filter_input( INPUT_POST, 'include_keys_import' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$json = file_get_contents( $filename );

		if ( false === $json ) {
			wp_send_json_error( [ 'message' => __( 'Import failed.', 'hcaptcha-for-forms-and-more' ) ] );

			return; // For testing purposes.
		}

		$data = Utils::json_decode_arr( $json );

		// Admin UI import keeps keys if present.
		$transfer = new SettingsTransfer();
		$result   = $transfer->apply_import_payload( $data, $include_keys );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ] );

			return; // For testing purposes.
		}

		$response = [
			'message' => $result ?? __( 'hCaptcha settings were successfully imported.', 'hcaptcha-for-forms-and-more' ),
		];

		if ( $transfer->has_skipped_hosts( $data, $include_keys ) ) {
			$response['message'] .= ' ' . __( 'Enterprise hosts were not imported, because you are not allowed to change them.', 'hcaptcha-for-forms-and-more' );
		}

		// The importer rebuilds the settings tabs. This AJAX handler still uses the previous menu.
		$tools = hcaptcha()->settings()->get_tab( self::class );

		if ( $tools && $tools->admin_mode !== $this->admin_mode ) {
			$response['redirect'] = $tools->tab_url( $tools );
		}

		wp_send_json_success( $response );
	}

	/**
	 * Section callback.
	 *
	 * @param array $arguments Section arguments.
	 *
	 * @return void
	 */
	public function section_callback( array $arguments ): void {
		$this->print_header();

		?>
		<p>
			<?php esc_html_e( 'Manage migration wizard, export and import of hCaptcha plugin settings.', 'hcaptcha-for-forms-and-more' ); ?>
		</p>
		<?php

		$this->print_section_header( 'migration-wizard', __( 'Migration Wizard', 'hcaptcha-for-forms-and-more' ) );

		$this->migration_wizard->render_section();

		$this->print_section_header( 'export', __( 'Export', 'hcaptcha-for-forms-and-more' ) );

		?>
		<div id="hcaptcha-section-export">
			<p><?php esc_html_e( 'Export your hCaptcha settings to a JSON file.', 'hcaptcha-for-forms-and-more' ); ?></p>
			<fieldset>
				<label for="include_keys">
					<input id="include_keys" name="include_keys" type="checkbox" value="on">
					<?php esc_html_e( 'Include site, secret, and MaxMind license keys', 'hcaptcha-for-forms-and-more' ); ?>
				</label>
			</fieldset>
			<p class="export-notice">
				<span>
					<?php esc_html_e( 'Including keys will export sensitive data. Only use this file in a trusted environment.', 'hcaptcha-for-forms-and-more' ); ?>
				</span>
			</p>
			<p>
				<input
						type="submit" name="hcaptcha_export" id="hcaptcha-export-btn" class="button button-primary"
						value="<?php esc_attr_e( 'Export', 'hcaptcha-for-forms-and-more' ); ?>">
			</p>
		</div>

		<?php $this->print_section_header( 'import', __( 'Import', 'hcaptcha-for-forms-and-more' ) ); ?>

		<div id="hcaptcha-section-import" class="hcaptcha-section-import">
			<p><?php esc_html_e( 'Import your hCaptcha settings from a JSON file. Missing settings keep their current values. An empty form list disables all forms for that integration.', 'hcaptcha-for-forms-and-more' ); ?></p>
			<div class="hcaptcha-file-upload">
				<label for="hcaptcha-import-file" class="button button-secondary">
					<?php esc_html_e( 'Select JSON file', 'hcaptcha-for-forms-and-more' ); ?>
				</label>
				<span class="hcaptcha-file-name" data-empty="<?php esc_attr_e( 'No file selected', 'hcaptcha-for-forms-and-more' ); ?>">
					<?php esc_html_e( 'No file selected', 'hcaptcha-for-forms-and-more' ); ?>
				</span>
				<input type="file" id="hcaptcha-import-file" name="import_file" accept=".json,application/json"/>
			</div>
			<p id="hcaptcha-import-preserved" hidden aria-live="polite"
					data-groups="<?php echo esc_attr( (string) wp_json_encode( $this->get_enabled_integrations() ) ); ?>">
				<?php esc_html_e( 'The file omits these integrations. Their current form selections will be kept.', 'hcaptcha-for-forms-and-more' ); ?>
				<span></span>
			</p>
			<fieldset>
				<label for="include_keys_import">
					<input id="include_keys_import" name="include_keys_import" type="checkbox" value="on">
					<?php esc_html_e( 'Include site, secret, and MaxMind license keys, the mode, and Enterprise hosts', 'hcaptcha-for-forms-and-more' ); ?>
				</label>
			</fieldset>
			<p class="import-notice">
				<span>
					<?php esc_html_e( 'Including keys will import sensitive data. Only use this file in a trusted environment.', 'hcaptcha-for-forms-and-more' ); ?>
				</span>
			</p>
			<p>
				<input
						type="submit" name="hcaptcha_import" id="hcaptcha-import-btn" class="button button-primary"
						value="<?php esc_attr_e( 'Import', 'hcaptcha-for-forms-and-more' ); ?>">
			</p>
		</div>
		<?php
	}

	/**
	 * Get integration labels for saved form selections in the import preview.
	 *
	 * @return string[]
	 */
	protected function get_enabled_integrations(): array {
		$integrations = hcaptcha()->settings()->get_tab( Integrations::class );
		$selected     = array_filter( (array) $this->get_raw_settings() );
		$labels       = [];

		if ( $integrations instanceof Integrations ) {
			foreach ( array_intersect_key( $integrations->get_form_fields(), $selected ) as $key => $field ) {
				$labels[ $key ] = $field['label'];
			}
		}

		return $labels;
	}

	/**
	 * Print section header.
	 *
	 * @param string $id    Section id.
	 * @param string $title Section title.
	 *
	 * @return void
	 */
	private function print_section_header( string $id, string $title ): void {
		$user                   = wp_get_current_user();
		$hcaptcha_user_settings = [];

		if ( $user ) {
			$hcaptcha_user_settings = (array) get_user_meta( $user->ID, self::USER_SETTINGS_META, true );
		}

		$open  = $hcaptcha_user_settings['sections'][ $id ] ?? true;
		$class = $open ? '' : ' closed';

		?>
		<hr class="hcaptcha-section-<?php echo esc_attr( $id ); ?>">
		<h3 class="hcaptcha-section-<?php echo esc_attr( $id ); ?><?php echo esc_attr( $class ); ?>">
			<span class="hcaptcha-section-header-title">
				<?php echo esc_html( $title ); ?>
			</span>
			<span class="hcaptcha-section-header-toggle"></span>
		</h3>
		<?php
	}
}
