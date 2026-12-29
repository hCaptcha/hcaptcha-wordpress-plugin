<?php
/**
 * Migration class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\Migrations;

use ActionScheduler_Store;
use HCaptcha\Admin\Events\Events;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Settings\General;
use HCaptcha\Settings\PluginSettingsBase;
use HCaptcha\Settings\SettingsStorage;
use RuntimeException;

/**
 * Migrations class.
 */
class Migrations {

	/**
	 * Migrated versions options name.
	 */
	public const MIGRATED_VERSIONS_OPTION_NAME = 'hcaptcha_versions';

	/**
	 * Records that a site marked as not requiring migration has no 1.x options.
	 */
	public const LEGACY_OPTIONS_CHECKED = 'hcaptcha_legacy_options_checked';

	/** Fields the legacy import owns across retries. */
	public const LEGACY_IMPORT_FIELDS = 'hcaptcha_legacy_import_fields';

	/** Records that imported settings were verified before legacy cleanup. */
	public const LEGACY_IMPORT_COMPLETE = 'hcaptcha_legacy_import_complete';

	/**
	 * Plugin version.
	 */
	private const PLUGIN_VERSION = HCAPTCHA_VERSION;

	/**
	 * Migration started status.
	 */
	public const STARTED = - 1;

	/**
	 * Migration failed status.
	 */
	public const FAILED = - 2;

	/**
	 * Migration completed status.
	 */
	public const COMPLETED = - 3;

	/**
	 * Priority of the plugins_loaded action to load Migrations.
	 */
	public const LOAD_PRIORITY = -PHP_INT_MAX;

	/**
	 * Plugin name.
	 */
	private const PLUGIN_NAME = 'hCaptcha Plugin';

	/**
	 * Action Scheduler group name.
	 */
	private const AS_GROUP = 'hcaptcha';

	/** Allow the initial execution and three retries in a rolling day. */
	private const MAX_DAILY_ATTEMPTS = 4;

	/** Leave time for a transient failure to clear before retrying. */
	private const RETRY_DELAY = 5 * MINUTE_IN_SECONDS;

	/**
	 * Review trusted address headers option name.
	 */
	public const REVIEW_TRUSTED_ADDRESS_HEADERS_OPTION = 'review_trusted_address_headers';

	/**
	 * Whether a table check was done during the current request.
	 *
	 * @var bool
	 */
	private bool $tables_check_done = false;

	/**
	 * Migration constructor.
	 */
	public function __construct() {
		$this->init();
	}

	/**
	 * Init class.
	 *
	 * @return void
	 */
	private function init(): void {
		if ( ! $this->is_allowed() ) {
			return;
		}

		$this->maybe_prepare_migration_option();
		$this->maybe_create_tables();
		$this->init_hooks();
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		// Activation runs after plugins_loaded. Create the queue tables before the next request.
		register_activation_hook( HCAPTCHA_FILE, [ $this, 'load_action_scheduler' ] );

		add_action( 'plugins_loaded', [ $this, 'migrate' ], self::LOAD_PRIORITY );
		add_action( 'plugins_loaded', [ $this, 'load_action_scheduler' ], -10 );
		add_action( 'admin_init', [ $this, 'maybe_migrate_network_trusted_headers' ] );

		add_action( 'async_migrate_4_11_0', [ $this, 'async_migrate_4_11_0' ] );
		add_action( 'async_migrate_5_0_0', [ $this, 'async_migrate_5_0_0' ] );
		add_action( 'async_migrate_5_1_0', [ $this, 'async_migrate_5_1_0' ] );
		add_action( 'async_migrate_5_4_0', [ $this, 'async_migrate_5_4_0' ] );
		add_action( 'async_migrate_5_7_0', [ $this, 'async_migrate_5_7_0' ] );
	}

	/**
	 * Load action scheduler.
	 *
	 * @return void
	 */
	public function load_action_scheduler(): void {
		require_once HCAPTCHA_PATH . '/vendor/woocommerce/action-scheduler/action-scheduler.php';
	}

	/**
	 * Migrate.
	 *
	 * @return void
	 */
	public function migrate(): void {
		$migrated             = (array) get_option( self::MIGRATED_VERSIONS_OPTION_NAME, [] );
		$plugin_major_version = explode( '-', self::PLUGIN_VERSION )[0];

		$this->check_plugin_update( $migrated, $plugin_major_version );

		$upgrade_versions = [];

		foreach ( $this->get_migrations() as $migration ) {
			$upgrade_version = $this->get_upgrade_version( $migration );

			if ( ! $upgrade_version ) {
				continue;
			}

			$upgrade_versions[] = $upgrade_version;

			if (
				( isset( $migrated[ $upgrade_version ] ) && $migrated[ $upgrade_version ] >= 0 ) ||
				version_compare( $upgrade_version, $plugin_major_version, '>' )
			) {
				continue;
			}

			if ( ! isset( $migrated[ $upgrade_version ] ) ) {
				$migrated[ $upgrade_version ] = static::STARTED;

				$this->log( sprintf( 'Migration of %1$s to %2$s started.', self::PLUGIN_NAME, $upgrade_version ) );
			}

			// Run migration.
			$result = $this->{$migration}();

			// Some migration methods can be called several times to support AS action,
			// so do not log their completion here.
			if ( null === $result ) {
				// @codeCoverageIgnoreStart
				continue;
				// @codeCoverageIgnoreEnd
			}

			$migrated[ $upgrade_version ] = $result ? time() : static::FAILED;

			$this->log_migration_message( $result, $upgrade_version );

			if ( ! $result && '2.0.0' === $upgrade_version ) {
				// Later migrations read the consolidated settings. Retry the import first.
				// The update is not complete yet, so do not report it on every retry.
				remove_action( 'init', [ $this, 'send_plugin_stats' ] );
				update_option( self::MIGRATED_VERSIONS_OPTION_NAME, $migrated );
				return;
			}
		}

		// Set the current version update time if it does not exist.
		$current_version_migrated = $migrated[ $plugin_major_version ] ?? time();

		// Remove any keys that are not in the migration list.
		$migrated = array_intersect_key( $migrated, array_flip( $upgrade_versions ) );

		// Restore the current version update time.
		// Prevents updating the option on each request.
		$migrated[ $plugin_major_version ] = $current_version_migrated;

		// Sort the array by version.
		uksort( $migrated, 'version_compare' );

		update_option( self::MIGRATED_VERSIONS_OPTION_NAME, $migrated );
	}

	/**
	 * Determine if migration is allowed.
	 */
	private function is_allowed(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['service-worker'] ) ) {
			return false;
		}

		return (
			is_admin() ||
			wp_doing_cron() ||
			( defined( 'WP_CLI' ) && constant( 'WP_CLI' ) )
		);
	}

	/**
	 * Maybe prepare the migration option.
	 */
	private function maybe_prepare_migration_option(): void {
		$migrated = get_option( self::MIGRATED_VERSIONS_OPTION_NAME );

		// Earlier releases could mark an unexamined 1.x install as "not required" (zero).
		if ( is_array( $migrated ) && ( 0 !== ( $migrated['2.0.0'] ?? null ) || get_option( self::LEGACY_OPTIONS_CHECKED ) ) ) {
			return;
		}

		if ( $this->has_legacy_options() ) {
			$this->prepare_legacy_migrations( is_array( $migrated ) ? $migrated : [] );
			return;
		}

		update_option( self::LEGACY_OPTIONS_CHECKED, true, true );

		if ( is_array( $migrated ) ) {
			return;
		}

		$migrated = [];

		foreach ( $this->get_migrations() as $migration ) {
			$upgrade_version = $this->get_upgrade_version( $migration );

			if ( ! $upgrade_version ) {
				continue;
			}

			// Mark migration as done.
			$migrated[ $upgrade_version ] = 0;
		}

		// Sort the array by version.
		uksort( $migrated, 'version_compare' );

		update_option( self::MIGRATED_VERSIONS_OPTION_NAME, $migrated );
	}

	/**
	 * Check for any stored 1.x field, including disabled and non-autoloaded options.
	 */
	private function has_legacy_options(): bool {
		$names = self::get_legacy_option_names();

		// WordPress 6.4+ can load the non-autoloaded options in one query.
		if ( function_exists( 'wp_prime_option_caches' ) ) {
			wp_prime_option_caches( $names );
		}

		foreach ( $names as $name ) {
			if ( null !== get_option( $name, null ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Schedule the legacy import and any conversions needed by newly imported fields.
	 *
	 * @param array $migrated Existing migration history.
	 */
	private function prepare_legacy_migrations( array $migrated ): void {
		$settings             = SettingsStorage::get( false );
		$dependent_migrations = [
			'wpforms_status' => '3.6.0',
			'cf7_status'     => '4.6.0',
		];

		unset( $migrated['2.0.0'] );
		foreach ( $dependent_migrations as $field => $version ) {
			if ( array_key_exists( $field, $settings ) ) {
				$migrated[ $version ] = $migrated[ $version ] ?? 0;
			} else {
				unset( $migrated[ $version ] );
			}
		}

		update_option( self::MIGRATED_VERSIONS_OPTION_NAME, $migrated );
	}

	/**
	 * Maybe create custom database tables.
	 *
	 * @return void
	 */
	private function maybe_create_tables(): void {
		if ( $this->tables_check_done ) {
			return;
		}

		Events::create_table();
		$this->add_events_retention_index();

		$this->tables_check_done = true;
	}

	/**
	 * Send plugin statistics.
	 *
	 * @return void
	 */
	public function send_plugin_stats(): void {
		/**
		 * Statistics switch is turned on, send plugin statistics.
		 *
		 * @param bool $force_send Whether to force sending stats. Default is false.
		 */
		do_action( 'hcap_send_plugin_stats' );
	}

	/**
	 * Check if the plugin was updated.
	 *
	 * @param array  $migrated             Migrated versions.
	 * @param string $plugin_major_version Plugin version without pre-release suffix.
	 *
	 * @return void
	 */
	private function check_plugin_update( array $migrated, string $plugin_major_version ): void {
		if ( isset( $migrated[ $plugin_major_version ] ) ) {
			return;
		}

		// Send statistics on plugin update.
		add_action( 'init', [ $this, 'send_plugin_stats' ] );
	}

	/**
	 * Get an upgrade version from the method name.
	 *
	 * @param string $method Method name.
	 *
	 * @return string
	 */
	private function get_upgrade_version( string $method ): string {
		// Find only the digits and underscores to get the version number.
		if ( ! preg_match( '/(\d_?)+/', $method, $matches ) ) {
			// @codeCoverageIgnoreStart
			return '';
			// @codeCoverageIgnoreEnd
		}

		$raw_version = $matches[0];

		if ( strpos( $raw_version, '_' ) ) {
			// Modern notation: 3_10_0 means the 3.10.0 version.

			// @codeCoverageIgnoreStart
			return str_replace( '_', '.', $raw_version );
			// @codeCoverageIgnoreEnd
		}

		// Legacy notation, with 1-digit subversion numbers: 360 means 3.6.0 version.
		return implode( '.', str_split( $raw_version ) );
	}

	/**
	 * Output the message into the log file.
	 *
	 * @param string $message Message to log.
	 *
	 * @return void
	 * @noinspection ForgottenDebugOutputInspection
	 */
	private function log( string $message ): void {
		if ( ! ( defined( 'WP_DEBUG' ) && constant( 'WP_DEBUG' ) ) ) {
			// @codeCoverageIgnoreStart
			return;
			// @codeCoverageIgnoreEnd
		}

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( self::PLUGIN_NAME . ':  ' . $message );
	}

	/**
	 * Log migration message.
	 *
	 * @param bool   $migrated        Migration status.
	 * @param string $upgrade_version Upgrade version.
	 *
	 * @return void
	 */
	private function log_migration_message( bool $migrated, string $upgrade_version ): void {
		$message = $migrated ?
			sprintf( 'Migration of %1$s to %2$s completed.', self::PLUGIN_NAME, $upgrade_version ) :
			// @codeCoverageIgnoreStart
			sprintf( 'Migration of %1$s to %2$s failed.', self::PLUGIN_NAME, $upgrade_version );
		// @codeCoverageIgnoreEnd

		$this->log( $message );
	}

	/**
	 * Get the individual 1.x options owned by the plugin.
	 *
	 * @return string[]
	 */
	public static function get_legacy_option_names(): array {
		return array_keys( self::get_legacy_option_map() );
	}

	/**
	 * Map individual 1.x options to consolidated settings.
	 *
	 * @return array
	 */
	private static function get_legacy_option_map(): array {
		return [
			'hcaptcha_api_key'                     => 'site_key',
			'hcaptcha_secret_key'                  => 'secret_key',
			'hcaptcha_theme'                       => 'theme',
			'hcaptcha_size'                        => 'size',
			'hcaptcha_language'                    => 'language',
			'hcaptcha_off_when_logged_in'          => [ 'off_when_logged_in', 'on' ],
			'hcaptcha_recaptchacompat'             => [ 'recaptcha_compat_off', 'on' ],
			'hcaptcha_cmf_status'                  => [ 'wp_status', 'comment' ],
			'hcaptcha_lf_status'                   => [ 'wp_status', 'login' ],
			'hcaptcha_lpf_status'                  => [ 'wp_status', 'lost_pass' ],
			'hcaptcha_rf_status'                   => [ 'wp_status', 'register' ],
			'hcaptcha_bbp_new_topic_status'        => [ 'bbp_status', 'new_topic' ],
			'hcaptcha_bbp_reply_status'            => [ 'bbp_status', 'reply' ],
			'hcaptcha_bp_create_group_status'      => [ 'bp_status', 'create_group' ],
			'hcaptcha_bp_reg_status'               => [ 'bp_status', 'registration' ],
			'hcaptcha_cf7_status'                  => [ 'cf7_status', 'form' ],
			'hcaptcha_divi_cmf_status'             => [ 'divi_status', 'comment' ],
			'hcaptcha_divi_cf_status'              => [ 'divi_status', 'contact' ],
			'hcaptcha_divi_lf_status'              => [ 'divi_status', 'login' ],
			'hcaptcha_elementor__pro_form_status'  => [ 'elementor_pro_status', 'form' ],
			'hcaptcha_fluentform_status'           => [ 'fluent_status', 'form' ],
			'hcaptcha_gravityform_status'          => [ 'gravity_status', 'form' ],
			'hcaptcha_jetpack_cf_status'           => [ 'jetpack_status', 'contact' ],
			'hcaptcha_mc4wp_status'                => [ 'mailchimp_status', 'form' ],
			'hcaptcha_memberpress_register_status' => [ 'memberpress_status', 'register' ],
			'hcaptcha_nf_status'                   => [ 'ninja_status', 'form' ],
			'hcaptcha_subscribers_status'          => [ 'subscriber_status', 'form' ],
			'hcaptcha_um_login_status'             => [ 'ultimate_member_status', 'login' ],
			'hcaptcha_um_lost_pass_status'         => [ 'ultimate_member_status', 'lost_pass' ],
			'hcaptcha_um_register_status'          => [ 'ultimate_member_status', 'register' ],
			'hcaptcha_wc_checkout_status'          => [ 'woocommerce_status', 'checkout' ],
			'hcaptcha_wc_login_status'             => [ 'woocommerce_status', 'login' ],
			'hcaptcha_wc_lost_pass_status'         => [ 'woocommerce_status', 'lost_pass' ],
			'hcaptcha_wc_order_tracking_status'    => [ 'woocommerce_status', 'order_tracking' ],
			'hcaptcha_wc_reg_status'               => [ 'woocommerce_status', 'register' ],
			'hcaptcha_wc_wl_create_list_status'    => [ 'woocommerce_wishlists_status', 'create_list' ],
			'hcaptcha_wpforms_status'              => [ 'wpforms_status', 'lite' ],
			'hcaptcha_wpforms_pro_status'          => [ 'wpforms_status', 'pro' ],
			'hcaptcha_wpforo_new_topic_status'     => [ 'wpforo_status', 'new_topic' ],
			'hcaptcha_wpforo_reply_status'         => [ 'wpforo_status', 'reply' ],
		];
	}

	/**
	 * Migrate to 2.0.0.
	 *
	 * @return bool|null
	 * @noinspection PhpUnused
	 */
	protected function migrate_200(): ?bool {
		if ( get_option( self::LEGACY_IMPORT_COMPLETE, false ) ) {
			return $this->cleanup_legacy_options();
		}

		$options_map = self::get_legacy_option_map();
		$new_options = [ 'mode' => General::MODE_LIVE ];

		foreach ( $options_map as $old_option_name => $new_option_name ) {
			$old_option = get_option( $old_option_name, '' );

			if ( 'language' === $new_option_name && is_string( $old_option ) && '' !== $old_option ) {
				$languages  = array_keys( General::get_all_form_fields()['language']['options'] );
				$normalized = array_combine( array_map( 'strtolower', $languages ), $languages );
				$old_option = $normalized[ strtolower( $old_option ) ] ?? $old_option;
			}

			if ( ! is_array( $new_option_name ) ) {
				$new_options[ $new_option_name ] = $old_option;
				continue;
			}

			[ $new_option_key, $new_option_value ] = $new_option_name;

			$new_options[ $new_option_key ] = $new_options[ $new_option_key ] ?? [];

			if ( 'on' === $old_option ) {
				$new_options[ $new_option_key ][] = $new_option_value;
			}
		}

		return $this->import_legacy_settings( $new_options ) && $this->cleanup_legacy_options();
	}

	/**
	 * Retry only remaining 1.x rows without reapplying previously imported values.
	 *
	 * @return bool Whether all legacy rows were removed.
	 */
	private function cleanup_legacy_options(): bool {
		global $wpdb;

		$names        = self::get_legacy_option_names();
		$placeholders = implode( ', ', array_fill( 0, count( $names ), '%s' ) );

		// A failed delete_option() can still mark a row missing in the options cache.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$remaining = $wpdb->get_col(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One generated %s per legacy option.
			$wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name IN ($placeholders)", $names )
		);

		if ( $wpdb->last_error ) {
			return false;
		}

		$complete = true;
		foreach ( array_intersect( $names, $remaining ) as $name ) {
			if ( ! delete_option( $name ) ) {
				$complete = false;
			}
		}

		if ( ! $complete ) {
			return false;
		}

		delete_option( self::LEGACY_IMPORT_FIELDS );
		delete_option( self::LEGACY_IMPORT_COMPLETE );

		return true;
	}

	/**
	 * Import and verify legacy settings before starting independently retryable cleanup.
	 *
	 * @param array $new_options Settings mapped from legacy options.
	 * @return bool
	 */
	private function import_legacy_settings( array $new_options ): bool {
		// Persist the intended fields before writing so partial imports can be retried.
		$stored = SettingsStorage::get( false );
		$fields = get_option( self::LEGACY_IMPORT_FIELDS, null );

		if ( null === $fields ) {
			$fields = array_keys( array_diff_key( $new_options, $stored ) );

			if ( $fields && ! add_option( self::LEGACY_IMPORT_FIELDS, $fields, '', false ) ) {
				return false;
			}
		}

		$changes = $this->pending_legacy_settings( $new_options, (array) $fields, $stored );

		if ( $changes && ! $this->save_legacy_settings( $changes ) ) {
			// A filter can reject individual values. Record only the fields still needing a retry.
			$stored = SettingsStorage::get( false );
			$retry  = [];
			foreach ( $changes as $key => $value ) {
				if ( ! array_key_exists( $key, $stored ) ) {
					$retry[] = $key;
				} elseif ( $stored[ $key ] !== $value ) {
					$retry[ $key ] = wp_hash( (string) wp_json_encode( $stored[ $key ] ) );
				}
			}
			update_option( self::LEGACY_IMPORT_FIELDS, $retry, false );

			return false;
		}

		return add_option( self::LEGACY_IMPORT_COMPLETE, true, '', false );
	}

	/**
	 * Retry only missing fields or rejected values unchanged since the last attempt.
	 *
	 * @param array $options Legacy settings.
	 * @param array $fields Missing names and fingerprints of rejected values.
	 * @param array $stored Current settings.
	 * @return array
	 */
	private function pending_legacy_settings( array $options, array $fields, array $stored ): array {
		$pending = [];
		foreach ( $fields as $key => $value ) {
			if ( is_int( $key ) ) {
				if ( ! array_key_exists( $value, $stored ) ) {
					$pending[] = $value;
				}
			} elseif ( array_key_exists( $key, $stored ) && wp_hash( (string) wp_json_encode( $stored[ $key ] ) ) === $value ) {
				$pending[] = $key;
			}
		}

		return array_intersect_key( $options, array_flip( $pending ) );
	}

	/**
	 * Verify every copied value before removing the legacy options.
	 *
	 * @param array $changes Settings imported from the legacy options.
	 * @param bool  $network Whether to update the network settings.
	 * @return bool
	 */
	private function save_legacy_settings( array $changes, bool $network = false ): bool {
		SettingsStorage::update( $changes, [], $network );
		$stored = SettingsStorage::get( $network );

		foreach ( $changes as $key => $value ) {
			if ( ! array_key_exists( $key, $stored ) || $value !== $stored[ $key ] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Migrate to 3.6.0
	 *
	 * @return bool|null
	 * @noinspection PhpUnused
	 */
	protected function migrate_360(): ?bool {
		foreach ( SettingsStorage::is_network_wide() ? [ false, true ] : [ false ] as $network ) {
			$status = (array) ( SettingsStorage::get( $network )['wpforms_status'] ?? [] );

			// A subsite can come here long after the network settings were saved. Convert only the old statuses.
			if ( ! array_intersect( [ 'lite', 'pro' ], $status ) ) {
				continue;
			}

			if ( ! $this->save_legacy_settings( [ 'wpforms_status' => [ 'form' ] ], $network ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Migrate to 4.0.0
	 *
	 * @return bool|null
	 * @noinspection PhpUnused
	 */
	protected function migrate_4_0_0(): ?bool {
		Events::create_table();

		add_action( 'plugins_loaded', [ HCaptcha::class, 'save_license_level' ] );

		return true;
	}

	/**
	 * Migrate to 4.6.0
	 *
	 * @return bool|null
	 * @noinspection PhpUnused
	 */
	protected function migrate_4_6_0(): ?bool {
		// Every site runs this migration. The main site changes the network settings, so it happens once.
		$networks = SettingsStorage::is_network_wide() && is_main_site() ? [ false, true ] : [ false ];

		foreach ( $networks as $network ) {
			$old = (array) ( SettingsStorage::get( $network )['cf7_status'] ?? [] );
			$new = array_unique( array_merge( $old, [ 'live' ] ) );

			if ( $new !== $old && ! $this->save_legacy_settings( [ 'cf7_status' => $new ], $network ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Migrate to 4.11.0
	 *
	 * @return bool|null
	 * @noinspection PhpUnused
	 */
	protected function migrate_4_11_0(): ?bool {
		return $this->run_async( __FUNCTION__ );
	}

	/**
	 * Async migration to 4.11.0.
	 *
	 * @return void
	 */
	public function async_migrate_4_11_0(): void {
		global $wpdb;

		$table_name = $wpdb->prefix . Events::TABLE_NAME;

		$this->add_index(
			$table_name,
			'idx_date_source_form',
			'date_gmt, ' . $this->source_form_index_key_part()
		);

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP INDEX hcaptcha_id on $table_name" );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$this->mark_completed();
	}

	/**
	 * Migrate to 5.0.0
	 *
	 * @return bool|null
	 * @noinspection PhpUnused
	 */
	protected function migrate_5_0_0(): ?bool {
		return $this->run_async( __FUNCTION__ );
	}

	/**
	 * Async migration to 5.0.0.
	 *
	 * @return void
	 * @throws RuntimeException When Action Scheduler needs to retry an incomplete schema change.
	 */
	public function async_migrate_5_0_0(): void {
		$this->add_trusted_address_headers();
		$this->add_events_trash_folder();

		if ( ! $this->has_trash_columns() ) {
			throw new RuntimeException( esc_html__( 'Could not add the trash columns to the hCaptcha events table.', 'hcaptcha-for-forms-and-more' ) );
		}

		$this->mark_completed();
	}

	/**
	 * Migrate to 5.1.0
	 *
	 * @return bool|null
	 * @noinspection PhpUnused
	 */
	protected function migrate_5_1_0(): ?bool {
		return $this->run_async( __FUNCTION__ );
	}

	/**
	 * Async migration to 5.1.0.
	 *
	 * @return void
	 */
	public function async_migrate_5_1_0(): void {
		$this->update_events_source_indexes();

		$this->mark_completed();
	}

	/**
	 * Migrate to 5.4.0.
	 *
	 * @return bool|null
	 * @noinspection PhpUnused
	 */
	protected function migrate_5_4_0(): ?bool {
		return $this->run_async( __FUNCTION__ );
	}

	/**
	 * Async migration to 5.4.0.
	 *
	 * @return void
	 */
	public function async_migrate_5_4_0(): void {
		$this->add_events_retention_index();

		$this->mark_completed();
	}

	/**
	 * Migrate to 5.7.0.
	 *
	 * @return bool|null
	 * @noinspection PhpUnused
	 */
	protected function migrate_5_7_0(): ?bool {
		return $this->run_async( __FUNCTION__ );
	}

	/**
	 * Async migration to 5.7.0.
	 *
	 * @return void
	 * @throws RuntimeException When Action Scheduler needs to retry an incomplete schema change.
	 */
	public function async_migrate_5_7_0(): void {
		$this->add_trusted_address_headers();

		if ( ! $this->expand_events_form_id() ) {
			throw new RuntimeException( esc_html__( 'Could not expand the form ID column of the hCaptcha events table.', 'hcaptcha-for-forms-and-more' ) );
		}

		$this->mark_completed();
	}

	/**
	 * Run async action.
	 *
	 * @param string $method Method name.
	 * @param array  $args   Arguments.
	 *
	 * @return bool|null
	 * @noinspection PhpSameParameterValueInspection
	 */
	private function run_async( string $method, array $args = [] ): ?bool {
		$hook      = 'async_' . $method;
		$group     = self::AS_GROUP;
		$transient = $group . '_' . $hook;

		$status = (int) get_transient( $transient );

		if ( self::COMPLETED === $status ) {
			delete_transient( $transient );

			return true;
		}

		if ( ! $status ) {
			set_transient( $transient, self::STARTED );
		}

		add_action(
			'init',
			function () use ( $hook, $args, $group ) {
				$transient = $group . '_' . $hook;
				$previous  = (int) get_transient( $transient );

				if ( self::COMPLETED === $previous ) {
					return;
				}

				$status = $this->create_as_action( $hook, $args, $group );
				if ( $previous !== $status ) {
					set_transient( $transient, $status );
				}
			},
			20
		);

		return null;
	}

	/**
	 * Add the trusted address headers option.
	 *
	 * @return void
	 */
	private function add_trusted_address_headers(): void {
		$scopes = [ false => get_option( PluginSettingsBase::OPTION_NAME, [] ) ];

		if ( is_multisite() ) {
			$scopes[ true ] = get_site_option( PluginSettingsBase::OPTION_NAME, null );
		}

		$scopes = array_filter(
			$scopes,
			static function ( $option ): bool {
				return is_array( $option ) && ! array_key_exists( 'trusted_address_headers', $option );
			}
		);

		if ( ! $scopes ) {
			return;
		}

		$address_headers          = hcap_get_address_headers();
		$filtered_address_headers = [];

		if ( has_filter( 'hcap_trusted_address_headers' ) ) {
			// Migration has no reliable visitor request context, so do not use the current REMOTE_ADDR.
			$filtered_address_headers = hcap_filter_address_headers( $address_headers, '', $address_headers );
		}

		$changes = [
			'trusted_address_headers' => array_values(
				array_intersect( $filtered_address_headers, $address_headers )
			),
		];

		if ( ! $changes['trusted_address_headers'] ) {
			$changes[ self::REVIEW_TRUSTED_ADDRESS_HEADERS_OPTION ] = 'on';
		}

		foreach ( $scopes as $network => $option ) {
			SettingsStorage::update( $changes, [], (bool) $network );
		}
	}

	/**
	 * Repair network settings on installations whose earlier blog migration is complete.
	 */
	public function maybe_migrate_network_trusted_headers(): void {
		if ( ! is_multisite() || ! current_user_can( 'manage_network_options' ) ) {
			return;
		}

		$option = get_site_option( PluginSettingsBase::OPTION_NAME, null );

		if ( is_array( $option ) && ! array_key_exists( 'trusted_address_headers', $option ) ) {
			$this->add_trusted_address_headers();
		}
	}

	/**
	 * Add support for the Trash Folder.
	 *
	 * @return void
	 */
	private function add_events_trash_folder(): void {
		global $wpdb;

		$table_name = $wpdb->prefix . Events::TABLE_NAME;

		Events::create_table();

		if ( ! Events::table_exists() ) {
			return;
		}

		$this->add_column(
			$table_name,
			'status',
			"VARCHAR(20) NOT NULL DEFAULT '" . Events::STATUS_ACTIVE . "' AFTER date_gmt"
		);
		$this->add_column(
			$table_name,
			'trashed_at_gmt',
			'DATETIME NULL AFTER status'
		);

		$this->add_index( $table_name, 'status_date_gmt', 'status, date_gmt' );
		$this->add_index(
			$table_name,
			'status_source_form',
			'status, ' . $this->source_form_index_key_part()
		);

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE $table_name SET status = %s WHERE status = ''",
				Events::STATUS_ACTIVE
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Create an AS action.
	 *
	 * @param string $hook  Hook name.
	 * @param array  $args  Hook arguments.
	 * @param string $group Group name.
	 *
	 * @return int Started or failed.
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function create_as_action( string $hook, array $args, string $group ): int {
		if ( as_has_scheduled_action( $hook, $args, $group ) ) {
			return self::STARTED;
		}

		$query = compact( 'hook', 'args', 'group' );
		$store = ActionScheduler_Store::instance();
		$last  = $store->query_action(
			$query + [
				'orderby' => 'action_id',
				'order'   => 'DESC',
			]
		);

		try {
			$status = $last ? $store->get_status( $last ) : null;
		} catch ( \InvalidArgumentException $e ) {
			// The queue cleaner removed the row. Recheck on the next request.
			return self::FAILED;
		}

		if ( ActionScheduler_Store::STATUS_CANCELED === $status ) {
			return self::FAILED;
		}

		if ( ActionScheduler_Store::STATUS_FAILED === $status ) {
			if ( $this->retry_limit_reached( $query ) ) {
				return self::FAILED;
			}

			$action_id = as_schedule_single_action( time() + self::RETRY_DELAY, $hook, $args, $group, true );
		} else {
			$action_id = as_enqueue_async_action( $hook, $args, $group, true );
		}

		return $action_id ? self::STARTED : self::FAILED;
	}

	/**
	 * Count recent failed executions without letting old failures block recovery.
	 *
	 * @param array $query Migration hook, arguments and group.
	 */
	private function retry_limit_reached( array $query ): bool {
		$failures = as_get_scheduled_actions(
			$query + [
				'status'           => ActionScheduler_Store::STATUS_FAILED,
				'modified'         => time() - DAY_IN_SECONDS,
				'modified_compare' => '>=',
				'per_page'         => self::MAX_DAILY_ATTEMPTS,
				'orderby'          => 'none',
			],
			'ids'
		);

		return count( $failures ) >= self::MAX_DAILY_ATTEMPTS;
	}

	/**
	 * Mark async migration as completed.
	 *
	 * @return void
	 */
	private function mark_completed(): void {
		$hook      = current_action();
		$group     = self::AS_GROUP;
		$transient = $group . '_' . $hook;

		set_transient( $transient, self::COMPLETED );
	}

	/**
	 * Add an index to a table.
	 *
	 * @param string $table_name Table.
	 * @param string $index_name Index name.
	 * @param string $key_part   Key part.
	 *
	 * @return void
	 * @noinspection PhpSameParameterValueInspection
	 */
	private function add_index( string $table_name, string $index_name, string $key_part ): void {
		global $wpdb;

		if ( $this->index_exists( $table_name, $index_name ) ) {
			return;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( "CREATE INDEX $index_name ON $table_name ( $key_part )" );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Replace an index.
	 *
	 * @param string $table_name        Table.
	 * @param string $index_name        Index name.
	 * @param string $key_part          Key part.
	 * @param bool   $create_if_missing Whether to create the index if it does not exist.
	 *
	 * @return void
	 */
	private function replace_index(
		string $table_name,
		string $index_name,
		string $key_part,
		bool $create_if_missing = true
	): void {
		global $wpdb;

		$exists = $this->index_exists( $table_name, $index_name );

		if ( ! $exists && ! $create_if_missing ) {
			return;
		}

		if ( $exists ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching
			// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query( "DROP INDEX $index_name ON $table_name" );
			// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		}

		$this->add_index( $table_name, $index_name, $key_part );
	}

	/**
	 * Check if an index exists.
	 *
	 * @param string $table_name Table.
	 * @param string $index_name Index name.
	 *
	 * @return bool
	 */
	private function index_exists( string $table_name, string $index_name ): bool {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(1) IndexIsThere
					FROM INFORMATION_SCHEMA.STATISTICS
					WHERE table_schema = DATABASE()
						AND table_name = %s
						AND index_name = %s',
				$table_name,
				$index_name
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return 0 < (int) $result;
	}

	/**
	 * Update events table indexes that include the source column.
	 *
	 * @return void
	 */
	private function update_events_source_indexes(): void {
		global $wpdb;

		Events::create_table( true );

		if ( ! Events::table_exists() ) {
			return;
		}

		$table_name        = $wpdb->prefix . Events::TABLE_NAME;
		$source_form_index = $this->source_form_index_key_part();

		$this->replace_index( $table_name, 'source', $this->source_index_key_part() );
		$this->replace_index( $table_name, 'hcaptcha_id', $source_form_index, false );
		$this->replace_index(
			$table_name,
			'idx_date_source_form',
			'date_gmt, ' . $source_form_index
		);

		if ( $this->column_exists( $table_name, 'status' ) ) {
			$this->replace_index(
				$table_name,
				'status_source_form',
				'status, ' . $source_form_index
			);
		}
	}

	/**
	 * Check both columns before completing the upgrade or rebuilding its indexes.
	 *
	 * @return bool
	 */
	private function has_trash_columns(): bool {
		global $wpdb;

		$table = $wpdb->prefix . Events::TABLE_NAME;

		return Events::table_exists() && $this->column_exists( $table, 'status' ) && $this->column_exists( $table, 'trashed_at_gmt' );
	}

	/**
	 * Add the index used to expire trashed events in bounded batches.
	 *
	 * @return void
	 */
	private function add_events_retention_index(): void {
		global $wpdb;

		if ( Events::is_retention_schema_ready() ) {
			return;
		}

		Events::create_table( true );

		if ( ! Events::table_exists() ) {
			return;
		}

		$table_name = $wpdb->prefix . Events::TABLE_NAME;

		if ( Events::is_retention_schema_ready() ) {
			return;
		}

		// Older migrations could report success after an interrupted ALTER TABLE.
		if ( ! $this->has_trash_columns() ) {
			$this->add_events_trash_folder();
			if ( ! $this->has_trash_columns() ) {
				return;
			}
		}

		$this->replace_index(
			$table_name,
			'status_trashed_at_gmt',
			'status, trashed_at_gmt'
		);
	}

	/**
	 * Expand the original 20-character form ID column without shrinking customized schemas.
	 *
	 * @return bool Whether the table does not need this change anymore.
	 */
	private function expand_events_form_id(): bool {
		global $wpdb;

		Events::create_table( true );

		$table_name = $wpdb->prefix . Events::TABLE_NAME;

		if ( ! Events::table_exists() || $this->is_form_id_expanded( $table_name ) ) {
			return true;
		}

		$source_form_index = $this->source_form_index_key_part();
		$changes           = [ 'MODIFY COLUMN form_id VARCHAR(' . Events::FORM_ID_LENGTH . ') NOT NULL' ];
		$indexes           = [
			'hcaptcha_id'          => $source_form_index,
			'idx_date_source_form' => 'date_gmt, ' . $source_form_index,
			'status_source_form'   => 'status, ' . $source_form_index,
		];

		// Indexes of the whole column would grow with it. One statement rebuilds the table only once.
		foreach ( $indexes as $index_name => $key_part ) {
			if ( $this->index_exists( $table_name, $index_name ) ) {
				$changes[] = "DROP INDEX $index_name";
				$changes[] = "ADD INDEX $index_name ( $key_part )";
			}
		}

		$changes = implode( ', ', $changes );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( "ALTER TABLE $table_name $changes" );
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange

		return $this->is_form_id_expanded( $table_name );
	}

	/**
	 * Whether the form ID column is long enough or has a customized type.
	 *
	 * @param string $table_name Table name.
	 *
	 * @return bool
	 */
	private function is_form_id_expanded( string $table_name ): bool {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the current schema before and after the ALTER TABLE.
		$type = (string) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COLUMN_TYPE
					FROM INFORMATION_SCHEMA.COLUMNS
					WHERE table_schema = DATABASE()
						AND table_name = %s
						AND column_name = 'form_id'",
				$table_name
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return ! preg_match( '/^varchar\((\d+)\)$/i', $type, $matches ) || (int) $matches[1] >= Events::FORM_ID_LENGTH;
	}

	/**
	 * Get the source index key part.
	 *
	 * @return string
	 */
	private function source_index_key_part(): string {
		return 'source(' . Events::SOURCE_INDEX_LENGTH . ')';
	}

	/**
	 * Get the key part of the indexes by source and form ID.
	 *
	 * @return string
	 */
	private function source_form_index_key_part(): string {
		return $this->source_index_key_part() . ', form_id(' . Events::FORM_ID_INDEX_LENGTH . ')';
	}

	/**
	 * Add a column to a table if it does not exist.
	 *
	 * @param string $table_name Table name.
	 * @param string $column     Column name.
	 * @param string $definition Column definition.
	 *
	 * @return void
	 */
	private function add_column( string $table_name, string $column, string $definition ): void {
		global $wpdb;

		if ( $this->column_exists( $table_name, $column ) ) {
			return;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( "ALTER TABLE $table_name ADD COLUMN $column $definition" );
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
	}

	/**
	 * Check if a column exists.
	 *
	 * @param string $table_name Table name.
	 * @param string $column     Column name.
	 *
	 * @return bool
	 */
	private function column_exists( string $table_name, string $column ): bool {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$columns = $wpdb->get_results(
			$wpdb->prepare( "SHOW COLUMNS FROM $table_name LIKE %s", $column ),
			'ARRAY_N'
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return ! empty( $columns );
	}

	/**
	 * Get migrations.
	 *
	 * @return string[]
	 */
	private function get_migrations(): array {
		return array_filter(
			get_class_methods( $this ),
			static function ( $migration ) {
				return 0 === strpos( $migration, 'migrate_' );
			}
		);
	}
}
