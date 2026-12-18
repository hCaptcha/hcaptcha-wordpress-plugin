<?php
/**
 * Shared logic for exporting and importing settings (Ajax and WP-CLI).
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Settings;

use HCaptcha\Admin\MaxMindDb;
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
		// The network-wide mode belongs to the exporting site, not to the settings.
		unset( $old_settings['site_key'], $old_settings['secret_key'], $old_settings['maxmind_key'], $old_settings[ General::NETWORK_WIDE ] );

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
		// REST and Abilities callers may import only a few fields. Preserve every
		// omitted setting, including checkboxes that admin form saves treat as off.
		$new_settings = array_replace( (array) $old_settings, $new_settings );

		// Apply the same field-specific sanitization as each admin settings tab.
		foreach ( $settings->get_tabs() as $tab ) {
			$new_settings = $tab->sanitize_option_callback( $new_settings );
		}

		// Prepare the combined settings value like the admin UI does.
		$prepared = $general->pre_update_option_filter( $new_settings, $old_settings );

		if ( $prepared !== $old_settings ) {
			$updated = update_option( PluginSettingsBase::OPTION_NAME, $prepared );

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

		$settings->init(); // Re-read options.
		HCaptcha::save_license_level();

		return null;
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
	 * Get settings from an import payload.
	 *
	 * @param array $payload    Import payload.
	 * @param bool  $allow_keys Whether to allow importing keys block.
	 *
	 * @return array
	 */
	private function get_import_settings( array $payload, bool $allow_keys ): array {
		$settings = (array) ( $payload['settings'] ?? [] );

		unset( $settings[ General::NETWORK_WIDE ] );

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
			}
		}

		return $settings;
	}
}
