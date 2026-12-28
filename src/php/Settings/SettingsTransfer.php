<?php
/**
 * Shared logic for exporting and importing settings (Ajax and WP-CLI).
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Settings;

use HCaptcha\Admin\MaxMindDb;
use HCaptcha\Admin\OnboardingWizard;
use HCaptcha\AntiSpam\DisposableEmail;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use WP_Error;

/**
 * Class SettingsTransfer
 */
class SettingsTransfer {
	/**
	 * Schema version for import/export payloads.
	 */
	public const SCHEMA_VERSION = '1.0';

	/**
	 * Settings imported only together with keys.
	 *
	 * Besides the credentials, these hosts decide where the secret key is sent and
	 * where the hCaptcha script loads from, so a file imported without keys cannot change them.
	 */
	private const KEY_SETTINGS = [
		'site_key',
		'secret_key',
		'maxmind_key',
		// A test mode replaces the keys with test keys that accept any token.
		'mode',
		'backend',
		'api_host',
		'asset_host',
		'endpoint',
		'host',
		'image_host',
		'report_api',
		'sentry',
	];

	/**
	 * Build export payload.
	 *
	 * @param bool $include_keys Whether to include keys block.
	 *
	 * @return array
	 */
	public function build_export_payload( bool $include_keys = false ): array {
		$settings = hcaptcha()->settings();
		// A site that never saved settings, such as a new subsite on a network, has no option yet.
		$old_settings = (array) $settings->get_raw_settings();
		$keys         = [];

		if ( $include_keys ) {
			$keys['site_key']   = $old_settings['site_key'] ?? '';
			$keys['secret_key'] = $old_settings['secret_key'] ?? '';

			if ( array_key_exists( 'maxmind_key', $old_settings ) ) {
				$keys['maxmind_key'] = $old_settings['maxmind_key'];
			}
		}

		// Remove keys from settings to avoid duplication and accidental exposure.
		unset( $old_settings['site_key'], $old_settings['secret_key'], $old_settings['maxmind_key'], $old_settings['license'] );

		// Network mode and setup progress belong to the individual installation.
		unset( $old_settings[ General::NETWORK_WIDE ], $old_settings[ OnboardingWizard::OPTION_NAME ] );

		$data = [
			'meta'     => [
				'plugin'         => $settings->get_plugin_name(),
				'plugin_version' => constant( 'HCAPTCHA_VERSION' ),
				'schema_version' => self::SCHEMA_VERSION,
				'exported_at'    => gmdate( 'c' ),
			],
			'settings' => $old_settings,
		];

		if ( $include_keys ) {
			$data['keys'] = $keys;
		}

		return $data;
	}

	/**
	 * Validate import payload structure and meta.
	 *
	 * @param mixed $payload Decoded JSON payload.
	 *
	 * @return WP_Error|null
	 */
	public function validate_import_payload( $payload ): ?WP_Error {
		$plugin = $payload['meta']['plugin'] ?? '';
		$schema = $payload['meta']['schema_version'] ?? '';

		if ( self::SCHEMA_VERSION !== $schema || hcaptcha()->settings()->get_plugin_name() !== $plugin ) {
			return new WP_Error(
				'plugin_mismatch',
				__( 'Unsupported settings format.', 'hcaptcha-for-forms-and-more' )
			);
		}

		return null;
	}

	/**
	 * Apply the import payload using the admin sanitization path.
	 *
	 * @param array $payload    Validated payload.
	 * @param bool  $allow_keys Whether to allow importing keys block.
	 * @param bool  $dry_run    Do not write settings when true.
	 *
	 * @return WP_Error|string|null
	 */
	public function apply_import_payload( array $payload, bool $allow_keys = false, bool $dry_run = false ) {
		$result = $this->validate_import_payload( $payload );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$new_settings = $this->get_import_settings( $payload, $allow_keys );
		$settings     = hcaptcha()->settings();
		$general      = $settings->get_tab( General::class );
		$network_wide = $general->is_network_wide();

		// A dry run reports the same permission result as the import itself.
		if ( ! $this->can_import_network_settings( $network_wide ) ) {
			return new WP_Error(
				'hcaptcha_network_settings_forbidden',
				__( 'You are not allowed to import network-wide settings.', 'hcaptcha-for-forms-and-more' )
			);
		}

		if ( $dry_run ) {
			return null;
		}

		// An import keeps the current network-wide mode, which is switched only on the General tab.
		$new_settings[ General::NETWORK_WIDE ] = $network_wide ? [ 'on' ] : [];

		$old_settings         = $settings->get_raw_settings();
		$old_network_settings = $network_wide ? get_site_option( PluginSettingsBase::OPTION_NAME, [] ) : null;

		// Only sanitize incoming fields. Omitted values have already been saved by their own tabs.
		foreach ( $settings->get_tabs() as $tab ) {
			$new_settings = $tab->sanitize_option_callback( $new_settings );
		}

		// Preserve omitted settings, including checkboxes that admin form saves treat as off.
		$new_settings = array_replace( (array) $old_settings, $new_settings );

		// Prepare the combined settings value like the admin UI does.
		$prepared = $general->pre_update_option_filter( $new_settings, $old_settings, true );

		if ( $prepared !== $old_settings ) {
			// The active tab must not prepare this combined value a second time.
			$updated = false !== $prepared && SettingsStorage::write_prepared( $prepared, false );

			if ( ! $updated ) {
				return new WP_Error(
					'save_failed',
					__( 'Failed to save settings.', 'hcaptcha-for-forms-and-more' )
				);
			}
		} elseif ( ! $network_wide || get_site_option( PluginSettingsBase::OPTION_NAME, [] ) === $old_network_settings ) {
			// A network-wide write returns the old blog value even when it saves the site option.
			return __( 'Current and imported hCaptcha settings are the same.', 'hcaptcha-for-forms-and-more' );
		}

		// Network-wide writes return the old blog value from the pre-update filter.
		// Synchronize MaxMind from the value actually saved in the site option.
		$saved_settings = $this->get_saved_import_settings( $network_wide, (array) $prepared );
		$this->sync_maxmind_db( $settings, (array) $old_settings, $saved_settings );
		$this->sync_disposable_email( $settings, (array) $old_settings, $saved_settings, $network_wide );

		$settings->init(); // Use the imported credentials for license detection.
		HCaptcha::save_license_level();
		$settings->refresh_settings(); // Expose the stored license in this request.

		return null;
	}

	/**
	 * Allow only editable fields in the current scope, for both forms and imports.
	 *
	 * Everyone who manages the settings may change the keys. Hosts need more rights, as scripts are loaded from them.
	 *
	 * @param array $value  Submitted values.
	 * @param array $fields Field definitions.
	 * @param bool  $import Whether the settings are imported.
	 *
	 * @return array
	 */
	public static function filter_fields( array $value, array $fields, bool $import = false ): array {
		$value = array_intersect_key( $value, $fields );

		foreach ( $value as $key => $setting ) {
			$field = $fields[ $key ];

			if ( in_array( $field['type'], [ 'file', 'button' ], true ) ||
				( General::SECTION_ENTERPRISE === ( $field['section'] ?? '' ) && ! Advanced::can_edit_enterprise_hosts( $import ) )
			) {
				unset( $value[ $key ] );
			}
		}

		return $value;
	}

	/**
	 * Whether the current user may not import Enterprise hosts that the file contains.
	 *
	 * @param array $payload    Import payload.
	 * @param bool  $allow_keys Whether keys and hosts are imported.
	 *
	 * @return bool
	 */
	public function has_skipped_hosts( array $payload, bool $allow_keys ): bool {
		if ( Advanced::can_edit_enterprise_hosts( true ) ) {
			return false;
		}

		$settings = hcaptcha()->settings();
		$fields   = General::get_all_form_fields();

		foreach ( $this->get_import_settings( $payload, $allow_keys ) as $key => $host ) {
			if ( General::SECTION_ENTERPRISE === ( $fields[ $key ]['section'] ?? '' ) && $host && $settings->get( $key ) !== $host ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Read the effective settings after a network-wide import.
	 *
	 * @param bool  $network_wide Whether settings are stored network-wide.
	 * @param array $prepared     Prepared blog option value.
	 * @return array
	 */
	private function get_saved_import_settings( bool $network_wide, array $prepared ): array {
		return $network_wide ? (array) get_site_option( PluginSettingsBase::OPTION_NAME, [] ) : $prepared;
	}

	/**
	 * Load or stop the MaxMind database when an import changes its license key.
	 *
	 * The Anti-spam tab does it on save, but its hooks are registered only on that tab,
	 * not on the Tools tab or in the Abilities API that import settings.
	 *
	 * @param Settings $settings     Plugin settings.
	 * @param array    $old_settings Settings before the import.
	 * @param array    $new_settings Imported settings.
	 *
	 * @return void
	 */
	private function sync_maxmind_db( Settings $settings, array $old_settings, array $new_settings ): void {
		if ( ( $new_settings['maxmind_key'] ?? '' ) === ( $old_settings['maxmind_key'] ?? '' ) ) {
			return;
		}

		$tab = $settings->get_tab( AntiSpamPage::class );

		if (
			! $tab instanceof AntiSpamPage ||
			! hcaptcha()->get( MaxMindDb::class ) ||
			false !== has_filter( 'pre_update_option_' . PluginSettingsBase::OPTION_NAME, [ $tab, 'maybe_load_maxmind_db' ] )
		) {
			return;
		}

		$tab->maybe_load_maxmind_db( $new_settings, $old_settings );
	}

	/**
	 * Synchronize blocklist updates when importing outside the Anti-spam tab.
	 *
	 * @param Settings $settings     Plugin settings.
	 * @param array    $old_settings Settings before the import.
	 * @param array    $new_settings Imported settings.
	 * @param bool     $network_wide Whether the option is network-wide.
	 */
	private function sync_disposable_email( Settings $settings, array $old_settings, array $new_settings, bool $network_wide ): void {
		if ( ( $new_settings['disposable_email'][0] ?? '' ) === ( $old_settings['disposable_email'][0] ?? '' ) ) {
			return;
		}

		$tab  = $settings->get_tab( AntiSpamPage::class );
		$hook = ( $network_wide ? 'pre_update_site_option_' : 'pre_update_option_' ) . PluginSettingsBase::OPTION_NAME;

		if ( $tab instanceof AntiSpamPage && false === has_filter( $hook, [ $tab, 'maybe_toggle_disposable_email' ] ) && hcaptcha()->get( DisposableEmail::class ) ) {
			$tab->maybe_toggle_disposable_email( SettingsStorage::get( $network_wide ), $old_settings );
		}
	}

	/**
	 * Check whether network-wide settings can be imported in the current context.
	 *
	 * @param bool $network_wide Whether network-wide settings are active.
	 *
	 * @return bool
	 */
	private function can_import_network_settings( bool $network_wide ): bool {
		return ! $network_wide ||
			Request::is_cli() ||
			current_user_can( 'manage_network_options' );
	}

	/**
	 * Summarize the same fields the importer reads, including keys in older settings blocks.
	 *
	 * @param array $payload Import payload.
	 *
	 * @return array{settings_count:int, has_keys:bool}
	 */
	public function get_import_summary( array $payload ): array {
		$fields = $this->get_import_settings( $payload, true );
		unset( $fields[ 'maxmind_key' . General::REMOVE_SUFFIX ] );
		$keys = array_intersect_key( $fields, array_flip( [ 'site_key', 'secret_key', 'maxmind_key' ] ) );

		return [
			'settings_count' => count( $fields ) - count( $keys ),
			'has_keys'       => (bool) $keys,
		];
	}

	/**
	 * Get settings from an import payload.
	 *
	 * @param array $payload    Import payload.
	 * @param bool  $allow_keys Whether to allow importing keys block.
	 *
	 * @return array
	 */
	private function get_import_settings( array $payload, bool $allow_keys ): array {
		$settings = (array) ( $payload['settings'] ?? [] );

		// Import files cannot supply the admin form's removal checkbox.
		unset( $settings[ 'maxmind_key' . General::REMOVE_SUFFIX ], $settings['license'] );
		unset( $settings[ General::NETWORK_WIDE ], $settings[ OnboardingWizard::OPTION_NAME ] );

		$settings = $this->map_registration( $settings );

		if ( ! $allow_keys ) {
			$settings = array_diff_key( $settings, array_flip( self::KEY_SETTINGS ) );
		}

		if ( $allow_keys && is_array( $payload['keys'] ?? null ) ) {
			if ( array_key_exists( 'site_key', $payload['keys'] ) ) {
				$settings['site_key'] = $payload['keys']['site_key'];
			}

			if ( array_key_exists( 'secret_key', $payload['keys'] ) ) {
				$settings['secret_key'] = $payload['keys']['secret_key'];
			}

			if ( array_key_exists( 'maxmind_key', $payload['keys'] ) ) {
				$settings['maxmind_key'] = $payload['keys']['maxmind_key'];

				// An explicitly empty exported key clears the license. An omitted key preserves it.
				if ( '' === $settings['maxmind_key'] ) {
					$settings[ 'maxmind_key' . General::REMOVE_SUFFIX ] = '1';
				}
			}
		}

		return $settings;
	}

	/**
	 * Map Theme My Login registration to the destination site type.
	 *
	 * @param array $settings Imported settings.
	 *
	 * @return array
	 */
	private function map_registration( array $settings ): array {
		if ( ! is_array( $settings['theme_my_login_status'] ?? null ) ) {
			return $settings;
		}

		$registration = is_multisite() ? 'signup' : 'register';
		$forms        = [];

		foreach ( $settings['theme_my_login_status'] as $form ) {
			$form = in_array( $form, [ 'signup', 'register' ], true ) ? $registration : $form;

			if ( ! in_array( $form, $forms, true ) ) {
				$forms[] = $form;
			}
		}

		$settings['theme_my_login_status'] = $forms;

		return $settings;
	}
}
