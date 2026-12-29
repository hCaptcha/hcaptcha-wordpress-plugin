<?php
/**
 * MigrationsTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\Tests\Integration\Migrations;

use ActionScheduler_QueueRunner;
use ActionScheduler_Store;
use HCaptcha\Admin\Events\Events;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Migrations\Migrations;
use HCaptcha\Settings\General;
use HCaptcha\Settings\PluginSettingsBase;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use Mockery;
use ReflectionException;
use RuntimeException;
use tad\FunctionMocker\FunctionMocker;

/**
 * Test MigrationsTest class.
 *
 * @group migrations
 */
class MigrationsTest extends HCaptchaWPTestCase {

	/**
	 * Setup test.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		delete_option( 'hcaptcha_settings' );

		// Creating the events table can commit legacy fixtures across test transactions.
		$legacy_options = [
			'hcaptcha_api_key',
			'hcaptcha_secret_key',
			'hcaptcha_cmf_status',
			'hcaptcha_lf_status',
			'hcaptcha_rf_status',
			'hcaptcha_size',
			'hcaptcha_wpforms_status',
			'hcaptcha_wpforms_pro_status',
			'hcaptcha_cf7_status',
		];
		foreach ( $legacy_options as $name ) {
			delete_option( $name );
		}
		delete_option( Migrations::LEGACY_OPTIONS_CHECKED );
		delete_option( Migrations::LEGACY_IMPORT_FIELDS );
		delete_option( Migrations::LEGACY_IMPORT_COMPLETE );

		// Disable temporary tables creating.
		remove_all_filters( 'query', 10 );

		$this->drop_events_table();
	}

	/**
	 * Tear down the test.
	 */
	public function tearDown(): void {
		unset( $_GET['service-worker'], $GLOBALS['current_screen'] );
		delete_transient( 'hcaptcha_async_migrate_4_11_0' );
		delete_transient( 'hcaptcha_async_migrate_5_0_0' );
		delete_transient( 'hcaptcha_async_migrate_5_1_0' );
		delete_transient( 'hcaptcha_async_migrate_5_4_0' );
		delete_transient( 'hcaptcha_async_migrate_5_7_0' );

		parent::tearDown();
	}

	/**
	 * Test init() and init_hooks().
	 *
	 * @param bool     $worker   The service-worker is set.
	 * @param bool     $admin    In admin.
	 * @param bool|int $expected Expected value.
	 *
	 * @return void
	 * @dataProvider dp_test_init_and_init_hooks
	 */
	public function test_init_and_init_hooks( bool $worker, bool $admin, $expected ): void {
		if ( $worker ) {
			$_GET['service-worker'] = 'some';
		}

		if ( $admin ) {
			set_current_screen( 'some-screen' );
		}

		$subject = new Migrations();

		self::assertSame( $expected, has_action( 'plugins_loaded', [ $subject, 'migrate' ] ) );
		self::assertSame( false === $expected ? false : 10, has_action( 'activate_' . plugin_basename( HCAPTCHA_FILE ), [ $subject, 'load_action_scheduler' ] ) );
	}

	/**
	 * Data provider for test_init_and_init_hooks().
	 *
	 * @return array
	 */
	public function dp_test_init_and_init_hooks(): array {
		return [
			[ false, false, false ],
			[ true, false, false ],
			[ false, true, -PHP_INT_MAX ],
			[ true, true, false ],
		];
	}

	/**
	 * Test migrate().
	 *
	 * @return void
	 */
	public function test_migrate(): void {
		$time                 = time();
		$size                 = 'normal';
		$plugin_major_version = explode( '-', HCAPTCHA_VERSION )[0];
		$expected_option      = [
			'2.0.0'               => $time,
			'3.6.0'               => $time,
			'4.0.0'               => $time,
			'4.6.0'               => $time,
			'4.11.0'              => $time,
			$plugin_major_version => $time,
		];
		$expected_settings    = [
			Events::TABLE_CREATED_OPTION_NAME => 'on',
			'mode'                            => General::MODE_LIVE,
			'site_key'                        => 'legacy-site-key',
			'secret_key'                      => 'legacy-secret-key',
			'theme'                           => '',
			'size'                            => $size,
			'language'                        => '',
			'off_when_logged_in'              => [],
			'recaptcha_compat_off'            => [],
			'wp_status'                       => [ 'comment', 'login' ],
			'bbp_status'                      => [],
			'bp_status'                       => [],
			'cf7_status'                      => [ 'live' ],
			'divi_status'                     => [],
			'elementor_pro_status'            => [],
			'fluent_status'                   => [],
			'gravity_status'                  => [],
			'jetpack_status'                  => [],
			'mailchimp_status'                => [],
			'memberpress_status'              => [],
			'ninja_status'                    => [],
			'subscriber_status'               => [],
			'ultimate_member_status'          => [],
			'woocommerce_status'              => [],
			'woocommerce_wishlists_status'    => [],
			'wpforms_status'                  => [ 'form' ],
			'wpforo_status'                   => [],
		];

		if ( version_compare( '5.0.0', $plugin_major_version, '<=' ) ) {
			$expected_option['5.0.0'] = $time;
		}

		if ( version_compare( '5.1.0', $plugin_major_version, '<=' ) ) {
			$expected_option['5.1.0'] = $time;
		}

		if ( version_compare( '5.4.0', $plugin_major_version, '<=' ) ) {
			$expected_option['5.4.0'] = $time;
		}

		if ( version_compare( '5.7.0', $plugin_major_version, '<=' ) ) {
			$expected_option['5.7.0'] = $time;
		}

		uksort( $expected_option, 'version_compare' );

		set_current_screen( 'plugins' );
		delete_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME );
		update_option( 'hcaptcha_api_key', 'legacy-site-key' );
		update_option( 'hcaptcha_secret_key', 'legacy-secret-key' );
		update_option( 'hcaptcha_cmf_status', 'on' );
		update_option( 'hcaptcha_lf_status', 'on' );
		update_option( 'hcaptcha_rf_status', 'off' );
		update_option( 'hcaptcha_size', $size );
		update_option( 'hcaptcha_wpforms_status', 'on' );

		self::assertSame( [], get_option( 'hcaptcha_settings', [] ) );

		$subject = new Migrations();

		// Do not run async migrations via Action Scheduler.
		set_transient( 'hcaptcha_async_migrate_4_11_0', Migrations::COMPLETED );
		set_transient( 'hcaptcha_async_migrate_5_0_0', Migrations::COMPLETED );
		set_transient( 'hcaptcha_async_migrate_5_1_0', Migrations::COMPLETED );
		set_transient( 'hcaptcha_async_migrate_5_4_0', Migrations::COMPLETED );
		set_transient( 'hcaptcha_async_migrate_5_7_0', Migrations::COMPLETED );

		$subject->migrate();

		self::assertSame( 10, has_action( 'init', [ $subject, 'send_plugin_stats' ] ) );

		$history = get_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME, [] );
		self::assertGreaterThan( 0, $history['2.0.0'] );
		self::assertTrue( $this->compare_migrated( $expected_option, $history ) );
		self::assertSame( $expected_settings, get_option( 'hcaptcha_settings', [] ) );
		self::assertTrue( Events::table_exists() );
		self::assertFalse( get_option( 'hcaptcha_size' ) );
		self::assertFalse( get_option( 'hcaptcha_api_key' ) );
		self::assertFalse( get_option( 'hcaptcha_secret_key' ) );
		self::assertFalse( get_option( 'hcaptcha_wpforms_status' ) );

		// No migrations on the second run.
		$subject = new Migrations();

		$subject->migrate();

		self::assertSame( $history, get_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME ) );
		self::assertSame( $expected_settings, get_option( PluginSettingsBase::OPTION_NAME ) );
	}

	/**
	 * A clean installation skips historical migrations and keeps current defaults.
	 */
	public function test_fresh_install_skips_legacy_migrations(): void {
		set_current_screen( 'plugins' );
		delete_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME );
		$subject = new Migrations();
		$subject->migrate();

		$history = get_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME );
		self::assertSame( 0, $history['2.0.0'] );
		self::assertSame( 0, $history['3.6.0'] );
		self::assertSame( 0, $history['4.6.0'] );
		self::assertArrayNotHasKey( 'site_key', get_option( PluginSettingsBase::OPTION_NAME ) );
		self::assertNotEmpty( get_option( Migrations::LEGACY_OPTIONS_CHECKED ) );
	}

	/**
	 * Recover a skipped import without replacing settings the administrator has since saved.
	 */
	public function test_recovers_skipped_legacy_import(): void {
		set_current_screen( 'plugins' );
		update_option(
			Migrations::MIGRATED_VERSIONS_OPTION_NAME,
			[
				'2.0.0' => 0,
				'3.6.0' => 0,
				'4.0.0' => 0,
				'4.6.0' => 0,
			]
		);
		update_option(
			PluginSettingsBase::OPTION_NAME,
			[
				'site_key'   => 'modern-key',
				'cf7_status' => [],
			]
		);
		update_option( 'hcaptcha_api_key', 'old-key' );
		update_option( 'hcaptcha_secret_key', 'old-secret' );
		update_option( 'hcaptcha_wpforms_pro_status', 'on' );
		update_option( 'hcaptcha_cf7_status', 'on' );

		$subject = new Migrations();
		$subject->migrate();

		$settings = get_option( PluginSettingsBase::OPTION_NAME );
		$history  = get_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME );
		self::assertSame( 'modern-key', $settings['site_key'] );
		self::assertSame( 'old-secret', $settings['secret_key'] );
		self::assertSame( [ 'form' ], $settings['wpforms_status'] );
		self::assertSame( [], $settings['cf7_status'] );
		self::assertGreaterThan( 0, $history['2.0.0'] );
		self::assertSame( 0, $history['4.0.0'] );
		self::assertSame( 0, $history['4.6.0'] );
	}

	/**
	 * A rejected settings write preserves the 1.x data and retries dependent migrations in order.
	 *
	 * @param string $failure Behavior of the option filter.
	 *
	 * @dataProvider dp_failed_legacy_write
	 */
	public function test_legacy_import_retries_after_failed_write( string $failure ): void {
		set_current_screen( 'plugins' );
		delete_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME );
		add_option( 'hcaptcha_theme', 'dark' );
		add_option( 'hcaptcha_wpforms_status', 'on', '', false );
		$subject = new Migrations();
		$reject  = static function ( $value, $old_value ) use ( $failure ) {
			if ( 'drop' === $failure ) {
				unset( $value['wpforms_status'] );
				return $value;
			}

			if ( 'replace' === $failure ) {
				$value['wpforms_status'] = [];
				return $value;
			}

			return $old_value;
		};
		$hook    = 'pre_update_option_' . PluginSettingsBase::OPTION_NAME;
		add_filter( $hook, $reject, PHP_INT_MAX, 2 );
		try {
			$subject->migrate();
		} finally {
			remove_filter( $hook, $reject, PHP_INT_MAX );
		}

		$history = get_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME );
		self::assertSame( Migrations::FAILED, $history['2.0.0'] );
		self::assertArrayNotHasKey( '3.6.0', $history );
		self::assertSame( 'on', get_option( 'hcaptcha_wpforms_status' ) );
		// A failed import is retried on the next request without reporting the update each time.
		self::assertFalse( has_action( 'init', [ $subject, 'send_plugin_stats' ] ) );

		$settings          = get_option( PluginSettingsBase::OPTION_NAME, [] );
		$settings['theme'] = 'light';
		update_option( PluginSettingsBase::OPTION_NAME, $settings );
		$subject = new Migrations();
		$subject->migrate();
		self::assertSame( 'light', get_option( PluginSettingsBase::OPTION_NAME )['theme'] );
		self::assertSame( 10, has_action( 'init', [ $subject, 'send_plugin_stats' ] ) );
		self::assertGreaterThan( 0, get_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME )['2.0.0'] );
		self::assertSame( [ 'form' ], get_option( PluginSettingsBase::OPTION_NAME )['wpforms_status'] );
		self::assertFalse( get_option( 'hcaptcha_wpforms_status' ) );
	}

	/**
	 * Failed conversions must retry even after the underlying legacy options are gone.
	 */
	public function test_retry_dependent_conversions(): void {
		set_current_screen( 'plugins' );
		delete_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME );
		add_option( 'hcaptcha_wpforms_status', 'on' );
		add_option( 'hcaptcha_cf7_status', 'on' );
		$subject = new Migrations();
		$reject  = static function ( $value, $old_value ) {
			if ( [ 'form' ] === ( $value['wpforms_status'] ?? [] ) || in_array( 'live', $value['cf7_status'] ?? [], true ) ) {
				return $old_value;
			}

			return $value;
		};
		$hook    = 'pre_update_option_' . PluginSettingsBase::OPTION_NAME;
		add_filter( $hook, $reject, PHP_INT_MAX, 2 );
		try {
			$subject->migrate();
		} finally {
			remove_filter( $hook, $reject, PHP_INT_MAX );
		}

		$history = get_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME );
		self::assertGreaterThan( 0, $history['2.0.0'] );
		self::assertSame( Migrations::FAILED, $history['3.6.0'] );
		self::assertSame( Migrations::FAILED, $history['4.6.0'] );
		self::assertFalse( get_option( 'hcaptcha_wpforms_status' ) );

		$subject->migrate();
		$settings = get_option( PluginSettingsBase::OPTION_NAME );
		self::assertSame( [ 'form' ], $settings['wpforms_status'] );
		self::assertSame( [ 'form', 'live' ], $settings['cf7_status'] );
	}

	/**
	 * A failed delete can leave a row hidden by WordPress's negative option cache.
	 */
	public function test_retry_failed_legacy_delete(): void {
		set_current_screen( 'plugins' );
		delete_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME );
		update_option( 'hcaptcha_theme', 'dark' );
		update_option( 'hcaptcha_size', 'compact' );

		$subject = new Migrations();
		$block   = static function ( $sql ) {
			return 0 === strpos( $sql, 'DELETE' ) && false !== strpos( $sql, "'hcaptcha_theme'" ) ? '' : $sql;
		};
		add_filter( 'query', $block, PHP_INT_MAX );
		try {
			$subject->migrate();
		} finally {
			remove_filter( 'query', $block, PHP_INT_MAX );
		}

		self::assertSame( Migrations::FAILED, get_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME )['2.0.0'] );
		self::assertNotEmpty( get_option( Migrations::LEGACY_IMPORT_COMPLETE ) );
		$settings = get_option( PluginSettingsBase::OPTION_NAME );
		self::assertSame( 'dark', $settings['theme'] );
		$settings['theme'] = 'light';
		update_option( PluginSettingsBase::OPTION_NAME, $settings );

		( new Migrations() )->migrate();
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		self::assertFalse( get_option( 'hcaptcha_theme' ) );
		self::assertFalse( get_option( 'hcaptcha_size' ) );
		self::assertFalse( get_option( Migrations::LEGACY_IMPORT_COMPLETE ) );
		self::assertSame( 'light', get_option( PluginSettingsBase::OPTION_NAME )['theme'] );
		self::assertGreaterThan( 0, get_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME )['2.0.0'] );
	}

	/**
	 * A retry after partial legacy cleanup must not import missing options as empty values.
	 */
	public function test_legacy_import_retry_after_partial_cleanup(): void {
		$settings = [
			'site_key'   => 'imported-site-key',
			'secret_key' => 'imported-secret-key',
			'wp_status'  => [ 'login' ],
		];
		update_option( PluginSettingsBase::OPTION_NAME, $settings );
		update_option( 'hcaptcha_secret_key', 'imported-secret-key' );
		update_option( 'hcaptcha_lf_status', 'on' );
		update_option( Migrations::LEGACY_IMPORT_FIELDS, array_keys( $settings ) );
		update_option( Migrations::LEGACY_IMPORT_COMPLETE, true );

		$subject = new Migrations();
		$method  = $this->set_method_accessibility( $subject, 'migrate_200' );

		self::assertTrue( $method->invoke( $subject ) );
		self::assertSame( $settings, get_option( PluginSettingsBase::OPTION_NAME ) );
		self::assertFalse( get_option( 'hcaptcha_secret_key' ) );
		self::assertFalse( get_option( 'hcaptcha_lf_status' ) );
		self::assertFalse( get_option( Migrations::LEGACY_IMPORT_FIELDS ) );
		self::assertFalse( get_option( Migrations::LEGACY_IMPORT_COMPLETE ) );
	}

	/**
	 * Legacy text fields allowed arbitrary capitalization of supported language codes.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_migrate_legacy_language(): void {
		$subject = new Migrations();
		$method  = $this->set_method_accessibility( $subject, 'migrate_200' );
		update_option( 'hcaptcha_language', 'zh-cn' );
		self::assertTrue( $method->invoke( $subject ) );
		self::assertSame( 'zh-CN', get_option( PluginSettingsBase::OPTION_NAME )['language'] );
	}

	/**
	 * Rejected writes to the consolidated settings.
	 *
	 * @return array
	 */
	public function dp_failed_legacy_write(): array {
		return [
			'full rejection'    => [ 'reject' ],
			'partial rejection' => [ 'drop' ],
			'replaced value'    => [ 'replace' ],
		];
	}

	/**
	 * Test init() creates the events table when no migration is pending.
	 *
	 * @return void
	 */
	public function test_init_creates_events_table_when_no_migration_is_pending(): void {
		$this->drop_events_table();

		self::assertFalse( Events::table_exists() );

		$plugin_major_version = explode( '-', HCAPTCHA_VERSION )[0];

		update_option(
			Migrations::MIGRATED_VERSIONS_OPTION_NAME,
			[
				'2.0.0'               => 0,
				'3.6.0'               => 0,
				'4.0.0'               => 0,
				'4.6.0'               => 0,
				'4.11.0'              => 0,
				'5.0.0'               => 0,
				$plugin_major_version => time(),
			]
		);

		set_current_screen( 'some-screen' );
		new Migrations();

		self::assertTrue( Events::table_exists() );
	}

	/**
	 * Test load_action_scheduler().
	 *
	 * @return void
	 */
	public function test_load_action_scheduler(): void {
		$subject = new Migrations();

		$subject->load_action_scheduler();

		self::assertTrue( function_exists( 'as_get_scheduled_actions' ) );
	}

	/**
	 * Test migration methods without an upgrade version are skipped.
	 *
	 * @return void
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_migrations_without_upgrade_version_are_skipped(): void {
		$subject = new class() extends Migrations {

			/**
			 * Migration without a version in the method name.
			 *
			 * @return bool|null
			 * @noinspection PhpUnused
			 */
			public function migrate_without_version(): ?bool {
				return true;
			}
		};
		$method  = $this->set_method_accessibility( $subject, 'maybe_prepare_migration_option' );

		delete_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME );

		$method->invoke( $subject );

		$migrated = get_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME, [] );

		self::assertIsArray( $migrated );
		self::assertArrayNotHasKey( '', $migrated );

		$subject->migrate();

		self::assertArrayNotHasKey( '', get_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME, [] ) );
	}

	/**
	 * Test maybe_create_tables() returns after the table check was already done.
	 *
	 * @return void
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_maybe_create_tables_returns_after_first_check(): void {
		set_current_screen( 'some-screen' );

		$subject = new Migrations();
		$method  = $this->set_method_accessibility( $subject, 'maybe_create_tables' );

		$method->invoke( $subject );

		self::assertTrue( $this->get_protected_property( $subject, 'tables_check_done' ) );
	}

	/**
	 * Test async_migrate_4_11_0().
	 *
	 * @return void
	 */
	public function test_async_migrate_4_11_0(): void {
		global $wpdb;

		$table_name = $wpdb->prefix . Events::TABLE_NAME;
		$subject    = new Migrations();

		Events::create_table();

		add_action( 'async_migrate_4_11_0', [ $subject, 'async_migrate_4_11_0' ] );

		do_action( 'async_migrate_4_11_0' );

		$indexes = $this->get_index_sub_parts(
			$table_name,
			[
				'idx_date_source_form',
				'hcaptcha_id',
			]
		);

		self::assertSame( Migrations::COMPLETED, (int) get_transient( 'hcaptcha_async_migrate_4_11_0' ) );
		self::assertArrayHasKey( 'idx_date_source_form', $indexes );
		self::assertArrayNotHasKey( 'hcaptcha_id', $indexes );

		Events::create_table( true );
	}

	/** A rejected ALTER must fail the action and delay the next attempt. */
	public function test_incomplete_trash_schema(): void {
		global $wpdb;

		$subject = new Migrations();
		$subject->load_action_scheduler();
		$this->create_legacy_events_table();
		$hook   = 'async_migrate_5_0_0';
		$group  = 'hcaptcha_test_' . wp_generate_uuid4();
		$store  = ActionScheduler_Store::instance();
		$method = $this->set_method_accessibility( $subject, 'create_as_action' );
		$query  = compact( 'hook', 'group' );
		$reject = static function ( $sql ) {
			return false !== stripos( $sql, 'ADD COLUMN trashed_at_gmt' ) ? 'SELECT 1' : $sql;
		};
		add_filter( 'query', $reject );
		add_action( $hook, [ $subject, 'async_migrate_5_0_0' ] );
		try {
			$id = as_enqueue_async_action( $hook, [], $group, true );
			ActionScheduler_QueueRunner::instance()->process_action( $id );
			self::assertSame( ActionScheduler_Store::STATUS_FAILED, $store->get_status( $id ) );
			self::assertNotSame( Migrations::COMPLETED, (int) get_transient( 'hcaptcha_async_migrate_5_0_0' ) );

			$before = time();
			self::assertSame( Migrations::STARTED, $method->invoke( $subject, $hook, [], $group ) );
			$retry = $store->query_action( $query + [ 'status' => ActionScheduler_Store::STATUS_PENDING ] );
			self::assertNotEmpty( $retry );
			self::assertGreaterThanOrEqual( $before + 5 * MINUTE_IN_SECONDS, $store->get_date( $retry )->getTimestamp() );
		} finally {
			remove_filter( 'query', $reject );
			foreach ( as_get_scheduled_actions( $query, 'ids' ) as $id ) {
				$store->delete_action( $id );
			}
		}

		$method = $this->set_method_accessibility( $subject, 'add_events_retention_index' );
		$method->invoke( $subject );
		self::assertContains( 'trashed_at_gmt', $this->get_column_names( $wpdb->prefix . Events::TABLE_NAME ) );
		self::assertTrue( Events::is_retention_schema_ready() );
	}

	/**
	 * Legacy tables must accept the full CoBlocks digest and PayPal Express identifier.
	 *
	 * @param string $engine Table engine.
	 *
	 * @return void
	 * @dataProvider dp_events_table_engine
	 */
	public function test_async_migrate_5_7_0( string $engine ): void {
		global $wpdb;

		$table_name = $wpdb->prefix . Events::TABLE_NAME;
		$subject    = new Migrations();

		$this->create_legacy_events_table( $engine );
		update_option( PluginSettingsBase::OPTION_NAME, [ 'statistics' => [ 'on' ] ] );
		hcaptcha()->init_hooks();
		Events::create_table( true );

		add_action( 'async_migrate_5_0_0', [ $subject, 'async_migrate_5_0_0' ] );
		add_action( 'async_migrate_5_1_0', [ $subject, 'async_migrate_5_1_0' ] );
		add_action( 'async_migrate_5_4_0', [ $subject, 'async_migrate_5_4_0' ] );
		add_action( 'async_migrate_5_7_0', [ $subject, 'async_migrate_5_7_0' ] );

		do_action( 'async_migrate_5_0_0' );
		do_action( 'async_migrate_5_1_0' );
		do_action( 'async_migrate_5_4_0' );

		self::assertTrue( Events::is_retention_schema_ready() );
		self::assertSame( 'varchar(20)', $this->get_form_id_type() );

		do_action( 'async_migrate_5_7_0' );

		self::assertSame( Migrations::COMPLETED, (int) get_transient( 'hcaptcha_async_migrate_5_7_0' ) );
		self::assertSame( 'varchar(63)', $this->get_form_id_type() );
		self::assertSame(
			[
				'form_id'              => [
					'form_id' => null,
				],
				'hcaptcha_id'          => [
					'source'  => 191,
					'form_id' => 20,
				],
				'idx_date_source_form' => [
					'date_gmt' => null,
					'source'   => 191,
					'form_id'  => 20,
				],
				'status_source_form'   => [
					'status'  => null,
					'source'  => 191,
					'form_id' => 20,
				],
			],
			$this->get_index_sub_parts( $table_name, [ 'form_id', 'hcaptcha_id', 'idx_date_source_form', 'status_source_form' ] )
		);

		$ids = [ str_repeat( 'a', 40 ), 'express_payment_block' ];
		foreach ( $ids as $id ) {
			$info = (object) [
				'expected_id' => [
					'source'  => [ 'test' ],
					'form_id' => $id,
				],
			];
			( new Events() )->save_event( null, [], $info );
		}

		self::assertSame( $ids, array_column( Events::get_events()['items'], 'form_id' ) );
	}

	/**
	 * Data provider for tests with different table engines.
	 *
	 * @return array
	 */
	public function dp_events_table_engine(): array {
		return [
			'InnoDB' => [ 'InnoDB' ],
			'MyISAM' => [ 'MyISAM' ],
		];
	}

	/**
	 * Admin requests must leave the change of the form ID column to the background migration.
	 *
	 * @return void
	 */
	public function test_init_does_not_change_the_form_id_column(): void {
		$queries = [];
		$filter  = static function ( string $query ) use ( &$queries ): string {
			if ( preg_match( '/^\s*(?:ALTER|SHOW COLUMNS)\s/i', $query ) ) {
				$queries[] = $query;
			}

			return $query;
		};

		$this->create_legacy_events_table();
		Events::create_table( true );
		( new Migrations() )->async_migrate_5_0_0();
		( new Migrations() )->async_migrate_5_4_0();

		set_current_screen( 'some-screen' );
		add_filter( 'query', $filter );

		new Migrations();

		remove_filter( 'query', $filter );

		self::assertSame( [], $queries );
		self::assertSame( 'varchar(20)', $this->get_form_id_type() );
	}

	/**
	 * A failed change of the form ID column must be retried.
	 *
	 * @return void
	 */
	public function test_async_migrate_5_7_0_fails_when_the_column_stays_short(): void {
		$subject = new Migrations();
		$reject  = static function ( string $query ): string {
			return false !== stripos( $query, 'MODIFY COLUMN form_id' ) ? 'SELECT 1' : $query;
		};
		$message = '';

		// Schema changes in other tests can commit the transient before it is deleted.
		delete_transient( 'hcaptcha_async_migrate_5_7_0' );
		$this->create_legacy_events_table();
		add_filter( 'query', $reject );
		add_action( 'async_migrate_5_7_0', [ $subject, 'async_migrate_5_7_0' ] );

		try {
			do_action( 'async_migrate_5_7_0' );
		} catch ( RuntimeException $e ) {
			$message = $e->getMessage();
		} finally {
			remove_filter( 'query', $reject );
		}

		self::assertSame( 'Could not expand the form ID column of the hCaptcha events table.', $message );
		self::assertNotSame( Migrations::COMPLETED, (int) get_transient( 'hcaptcha_async_migrate_5_7_0' ) );
	}

	/**
	 * Migration to 5.7.0 must not shrink a longer column of a customized table.
	 *
	 * @return void
	 */
	public function test_async_migrate_5_7_0_keeps_a_longer_column(): void {
		global $wpdb;

		$table_name = $wpdb->prefix . Events::TABLE_NAME;
		$subject    = new Migrations();

		$this->create_legacy_events_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "ALTER TABLE $table_name MODIFY COLUMN form_id VARCHAR(100) NOT NULL" );

		$subject->async_migrate_5_7_0();

		self::assertSame( 'varchar(100)', $this->get_form_id_type() );
	}

	/**
	 * A new events table must fit into the key length of MyISAM.
	 *
	 * @param string $engine Table engine.
	 *
	 * @return void
	 * @dataProvider dp_events_table_engine
	 */
	public function test_create_table_with_engine( string $engine ): void {
		global $wpdb;

		$table_name = $wpdb->prefix . Events::TABLE_NAME;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$default_engine = $wpdb->get_var( 'SELECT @@SESSION.default_storage_engine' );

		$wpdb->query( "SET SESSION default_storage_engine = $engine" );

		Events::create_table( true );

		$wpdb->query( "SET SESSION default_storage_engine = $default_engine" );

		$status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table_name ) ), ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		self::assertTrue( Events::table_exists() );
		self::assertSame( $engine, $status['Engine'] ?? '' );
		self::assertSame( 'varchar(63)', $this->get_form_id_type() );
	}

	/**
	 * Test async_migrate_5_0_0().
	 *
	 * @return void
	 */
	public function test_async_migrate_5_0_0(): void {
		global $wpdb;

		$table_name = $wpdb->prefix . Events::TABLE_NAME;
		$subject    = new Migrations();
		$filter     = static function (): array {
			return [ 'HTTP_CF_CONNECTING_IP' ];
		};

		$this->create_legacy_events_table();
		add_filter( 'hcap_trusted_address_headers', $filter );
		add_action( 'async_migrate_5_0_0', [ $subject, 'async_migrate_5_0_0' ] );

		try {
			do_action( 'async_migrate_5_0_0' );
		} finally {
			remove_filter( 'hcap_trusted_address_headers', $filter );
		}

		$option = get_option( PluginSettingsBase::OPTION_NAME, [] );

		self::assertSame( [ 'HTTP_CF_CONNECTING_IP' ], $option['trusted_address_headers'] );
		self::assertSame( Migrations::COMPLETED, (int) get_transient( 'hcaptcha_async_migrate_5_0_0' ) );
		self::assertContains( 'status', $this->get_column_names( $table_name ) );
		self::assertContains( 'trashed_at_gmt', $this->get_column_names( $table_name ) );
		self::assertSame(
			[
				'status_date_gmt'    => [
					'status'   => null,
					'date_gmt' => null,
				],
				'status_source_form' => [
					'status'  => null,
					'source'  => 191,
					'form_id' => null,
				],
			],
			$this->get_index_sub_parts(
				$table_name,
				[
					'status_date_gmt',
					'status_source_form',
				]
			)
		);
	}

	/**
	 * Test async_migrate_5_1_0().
	 *
	 * @return void
	 */
	public function test_async_migrate_5_1_0(): void {
		global $wpdb;

		$table_name = $wpdb->prefix . Events::TABLE_NAME;
		$subject    = new Migrations();

		Events::create_table();
		add_action( 'async_migrate_5_1_0', [ $subject, 'async_migrate_5_1_0' ] );

		do_action( 'async_migrate_5_1_0' );

		self::assertSame( Migrations::COMPLETED, (int) get_transient( 'hcaptcha_async_migrate_5_1_0' ) );
		self::assertSame(
			[
				'source'               => [
					'source' => 191,
				],
				'hcaptcha_id'          => [
					'source'  => 191,
					'form_id' => 20,
				],
				'idx_date_source_form' => [
					'date_gmt' => null,
					'source'   => 191,
					'form_id'  => 20,
				],
				'status_source_form'   => [
					'status'  => null,
					'source'  => 191,
					'form_id' => 20,
				],
			],
			$this->get_index_sub_parts(
				$table_name,
				[
					'source',
					'hcaptcha_id',
					'idx_date_source_form',
					'status_source_form',
				]
			)
		);
	}

	/**
	 * Test async_migrate_5_4_0().
	 *
	 * @return void
	 */
	public function test_async_migrate_5_4_0(): void {
		global $wpdb;

		$table_name = $wpdb->prefix . Events::TABLE_NAME;
		$subject    = new Migrations();

		Events::create_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP INDEX status_trashed_at_gmt ON $table_name" );

		add_action( 'async_migrate_5_4_0', [ $subject, 'async_migrate_5_4_0' ] );
		do_action( 'async_migrate_5_4_0' );

		self::assertSame( Migrations::COMPLETED, (int) get_transient( 'hcaptcha_async_migrate_5_4_0' ) );
		self::assertSame(
			[
				'status_trashed_at_gmt' => [
					'status'         => null,
					'trashed_at_gmt' => null,
				],
			],
			$this->get_index_sub_parts( $table_name, [ 'status_trashed_at_gmt' ] )
		);
	}

	/**
	 * Test init repairs the retention index when RC1 already marked 5.4.0 as migrated.
	 *
	 * @return void
	 */
	public function test_init_repairs_retention_index_when_5_4_0_was_already_migrated(): void {
		global $wpdb;

		$table_name  = $wpdb->prefix . Events::TABLE_NAME;
		$old_date    = gmdate( 'Y-m-d H:i:s', time() - ( Events::ACTIVE_RETENTION_DAYS + 1 ) * DAY_IN_SECONDS );
		$recent_date = gmdate( 'Y-m-d H:i:s' );
		$migrated_at = time();

		Events::create_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP INDEX status_trashed_at_gmt ON $table_name" );

		update_option(
			Migrations::MIGRATED_VERSIONS_OPTION_NAME,
			[
				'2.0.0'  => $migrated_at,
				'3.6.0'  => $migrated_at,
				'4.0.0'  => $migrated_at,
				'4.6.0'  => $migrated_at,
				'4.11.0' => $migrated_at,
				'5.0.0'  => $migrated_at,
				'5.1.0'  => $migrated_at,
				'5.4.0'  => $migrated_at,
			]
		);
		update_option(
			PluginSettingsBase::OPTION_NAME,
			[
				'statistics'                      => [ 'on' ],
				Events::TABLE_CREATED_OPTION_NAME => 'on',
			]
		);
		hcaptcha()->init_hooks();

		self::assertFalse( Events::is_retention_schema_ready() );

		set_current_screen( 'some-screen' );
		$subject = new Migrations();
		$subject->migrate();

		self::assertTrue( Events::is_retention_schema_ready() );
		self::assertSame(
			$migrated_at,
			get_option( Migrations::MIGRATED_VERSIONS_OPTION_NAME, [] )['5.4.0']
		);
		self::assertSame(
			[
				'status_trashed_at_gmt' => [
					'status'         => null,
					'trashed_at_gmt' => null,
				],
			],
			$this->get_index_sub_parts( $table_name, [ 'status_trashed_at_gmt' ] )
		);

		$event = [
			'source'         => '[]',
			'form_id'        => 'test',
			'ip'             => '',
			'user_agent'     => '',
			'uuid'           => '',
			'error_codes'    => '[]',
			'date_gmt'       => $old_date,
			'status'         => Events::STATUS_ACTIVE,
			'trashed_at_gmt' => null,
		];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert( $table_name, $event );

		$event['date_gmt'] = $recent_date;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert( $table_name, $event );

		Events::cleanup_trash();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		self::assertSame( 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table_name WHERE date_gmt = %s", $old_date ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		self::assertSame( 1, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table_name WHERE date_gmt = %s", $recent_date ) ) );
	}

	/**
	 * Test async migration scheduling records failed Action Scheduler status.
	 *
	 * @return void
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_run_async_sets_failed_transient_when_action_creation_fails(): void {
		$subject      = new Migrations();
		$method       = $this->set_method_accessibility( $subject, 'run_async' );
		$hook         = 'async_migrate_custom_async';
		$transient    = 'hcaptcha_' . $hook;
		$enqueue_args = [];
		$filter       = static function ( $pre, string $hook, array $args, string $group, int $priority, bool $unique ) use ( &$enqueue_args ): int {
			$enqueue_args = compact( 'hook', 'args', 'group', 'priority', 'unique' );

			return 0;
		};

		$subject->load_action_scheduler();
		delete_transient( $transient );
		add_filter( 'pre_as_enqueue_async_action', $filter, 10, 6 );

		try {
			$result = $method->invoke( $subject, 'migrate_custom_async' );

			self::assertNull( $result );
			self::assertSame( Migrations::STARTED, (int) get_transient( $transient ) );

			$this->run_last_init_callback_at_priority_20();

			self::assertSame( Migrations::FAILED, (int) get_transient( $transient ) );
			self::assertSame(
				[
					'hook'     => $hook,
					'args'     => [],
					'group'    => 'hcaptcha',
					'priority' => 10,
					'unique'   => true,
				],
				$enqueue_args
			);
		} finally {
			remove_filter( 'pre_as_enqueue_async_action', $filter );
			delete_transient( $transient );
		}
	}

	/**
	 * Live actions must not be duplicated, and canceling a retry must stop it.
	 *
	 * @return void
	 * @throws ReflectionException Reflection exception.
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_create_as_action_returns_started_for_existing_action(): void {
		$subject = new Migrations();
		$method  = $this->set_method_accessibility( $subject, 'create_as_action' );
		$hook    = 'hcaptcha_existing_action_test_' . wp_generate_uuid4();
		$group   = 'hcaptcha';
		$query   = [
			'hook'   => $hook,
			'group'  => $group,
			'args'   => [],
			'status' => ActionScheduler_Store::STATUS_PENDING,
		];

		$subject->load_action_scheduler();

		$action_id = as_enqueue_async_action( $hook, [], $group, true );
		$store     = ActionScheduler_Store::instance();

		try {
			self::assertGreaterThan( 0, $action_id );
			self::assertSame( Migrations::STARTED, $method->invoke( $subject, $hook, [], $group ) );
			self::assertSame( [ $action_id ], array_map( 'intval', as_get_scheduled_actions( $query, 'ids' ) ) );

			$store->log_execution( $action_id );
			self::assertSame( Migrations::STARTED, $method->invoke( $subject, $hook, [], $group ) );
			self::assertSame( [], as_get_scheduled_actions( $query, 'ids' ) );
			$store->mark_failure( $action_id );
			self::assertSame( Migrations::STARTED, $method->invoke( $subject, $hook, [], $group ) );
			self::assertSame( Migrations::STARTED, $method->invoke( $subject, $hook, [], $group ) );
			$pending = as_get_scheduled_actions( $query, 'ids' );
			self::assertCount( 1, $pending );
			$retry = (int) $pending[0];
			self::assertNotSame( (int) $action_id, $retry );
			$store->cancel_action( $retry );
			self::assertSame( ActionScheduler_Store::STATUS_CANCELED, $store->get_status( $retry ) );
			self::assertSame( Migrations::FAILED, $method->invoke( $subject, $hook, [], $group ) );
			self::assertFalse( as_has_scheduled_action( $hook, [], $group ) );
		} finally {
			unset( $query['status'] );
			foreach ( as_get_scheduled_actions( $query, 'ids' ) as $id ) {
				$store->delete_action( $id );
			}
		}
	}

	/** Repeated execution failures must not schedule an immediate or unlimited retry loop. */
	public function test_background_migration_retry_limit(): void {
		$subject = new Migrations();
		$subject->load_action_scheduler();
		$method = $this->set_method_accessibility( $subject, 'create_as_action' );
		$hook   = 'hcaptcha_retry_test_' . wp_generate_uuid4();
		$group  = 'hcaptcha';
		$store  = ActionScheduler_Store::instance();
		$query  = [
			'hook'     => $hook,
			'group'    => $group,
			'per_page' => 10,
		];

		try {
			$id = as_enqueue_async_action( $hook, [], $group, true );
			$store->cancel_action( $id );
			// A new attempt supersedes the older cancellation.
			$id = as_enqueue_async_action( $hook, [], $group, true );
			for ( $retry = 1; $retry <= 3; ++$retry ) {
				$store->log_execution( $id );
				$store->mark_failure( $id );
				$before = time();
				self::assertSame( Migrations::STARTED, $method->invoke( $subject, $hook, [], $group ) );
				$id = $store->query_action( $query + [ 'status' => ActionScheduler_Store::STATUS_PENDING ] );
				self::assertNotEmpty( $id );
				self::assertGreaterThanOrEqual( $before + 5 * MINUTE_IN_SECONDS, $store->get_date( $id )->getTimestamp() );
			}
			$store->log_execution( $id );
			$store->mark_failure( $id );
			self::assertSame( Migrations::FAILED, $method->invoke( $subject, $hook, [], $group ) );
			self::assertFalse( as_has_scheduled_action( $hook, [], $group ) );

			// Old failures remain in the history but no longer count against the limit.
			FunctionMocker::replace( 'time', time() + DAY_IN_SECONDS + 1 );
			self::assertSame( Migrations::STARTED, $method->invoke( $subject, $hook, [], $group ) );
			self::assertTrue( as_has_scheduled_action( $hook, [], $group ) );
		} finally {
			foreach ( as_get_scheduled_actions( $query, 'ids' ) as $id ) {
				$store->delete_action( $id );
			}
		}
	}

	/**
	 * Test add_trusted_address_headers() returns on settings that do not need migration.
	 *
	 * @return void
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_add_trusted_address_headers_returns_when_settings_do_not_need_migration(): void {
		$subject = new Migrations();
		$method  = $this->set_method_accessibility( $subject, 'add_trusted_address_headers' );

		update_option( PluginSettingsBase::OPTION_NAME, 'not-an-array' );

		$method->invoke( $subject );

		self::assertSame( 'not-an-array', get_option( PluginSettingsBase::OPTION_NAME ) );

		update_option(
			PluginSettingsBase::OPTION_NAME,
			[
				'trusted_address_headers' => [ 'HTTP_X_FORWARDED_FOR' ],
			]
		);

		$method->invoke( $subject );

		self::assertSame(
			[
				'trusted_address_headers' => [ 'HTTP_X_FORWARDED_FOR' ],
			],
			get_option( PluginSettingsBase::OPTION_NAME )
		);
	}

	/**
	 * Test add_events_trash_folder() returns when the Events table is not available.
	 *
	 * @return void
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_add_events_trash_folder_returns_when_table_is_missing(): void {
		$subject = new Migrations();
		$method  = $this->set_method_accessibility( $subject, 'add_events_trash_folder' );

		FunctionMocker::replace( '\HCaptcha\Admin\Events\Events::create_table' );
		FunctionMocker::replace( '\HCaptcha\Admin\Events\Events::table_exists', false );

		$method->invoke( $subject );

		self::assertFalse( Events::table_exists() );
	}

	/**
	 * Test table helper early returns.
	 *
	 * @return void
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_table_helpers_return_when_schema_items_already_match(): void {
		global $wpdb;

		$subject       = new Migrations();
		$table_name    = $wpdb->prefix . Events::TABLE_NAME;
		$add_index     = $this->set_method_accessibility( $subject, 'add_index' );
		$replace_index = $this->set_method_accessibility( $subject, 'replace_index' );
		$add_column    = $this->set_method_accessibility( $subject, 'add_column' );

		Events::create_table();

		$add_index->invoke( $subject, $table_name, 'date_gmt', 'date_gmt' );
		$replace_index->invoke( $subject, $table_name, 'missing_migration_index', 'source(191)', false );
		$add_column->invoke( $subject, $table_name, 'status', "VARCHAR(20) NOT NULL DEFAULT 'active'" );

		self::assertContains( 'status', $this->get_column_names( $table_name ) );
		self::assertArrayHasKey( 'date_gmt', $this->get_index_sub_parts( $table_name, [ 'date_gmt' ] ) );
	}

	/**
	 * Test update_events_source_indexes() returns when the Events table is unavailable.
	 *
	 * @return void
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_update_events_source_indexes_returns_when_table_is_missing(): void {
		$subject = new Migrations();
		$method  = $this->set_method_accessibility( $subject, 'update_events_source_indexes' );

		FunctionMocker::replace( '\HCaptcha\Admin\Events\Events::create_table' );
		FunctionMocker::replace( '\HCaptcha\Admin\Events\Events::table_exists', false );

		$method->invoke( $subject );

		self::assertFalse( Events::table_exists() );
	}

	/**
	 * Compare migrated option data.
	 *
	 * @param array $expected_option Expected option.
	 * @param array $option          Actual option.
	 *
	 * @return bool
	 */
	private function compare_migrated( array $expected_option, array $option ): bool {
		if ( array_keys( $expected_option ) !== array_keys( $option ) ) {
			return false;
		}

		foreach ( $expected_option as $version => $time ) {
			// Due to the glitch with mocking time(), let us allow 5-second time difference.
			if ( $option[ $version ] - $time > 5 ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Test send_plugin_stats().
	 *
	 * @return void
	 */
	public function test_send_plugin_stats(): void {
		$subject = new Migrations();

		self::assertSame( 0, did_action( 'hcap_send_plugin_stats' ) );

		$subject->send_plugin_stats();

		self::assertSame( 1, did_action( 'hcap_send_plugin_stats' ) );
	}

	/**
	 * Test migrate_360() when WPForms status not set.
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_migrate_360_when_wpforms_status_not_set(): void {
		$method  = 'migrate_360';
		$subject = Mockery::mock( Migrations::class )->makePartial();

		$this->set_method_accessibility( $subject, $method );

		$option = get_option( 'hcaptcha_settings', [] );

		$subject->$method();

		self::assertSame( $option, get_option( 'hcaptcha_settings', [] ) );
	}

	/**
	 * Test migrate_4_0_0().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_migrate_4_0_0(): void {
		global $wpdb;

		$method          = 'migrate_4_0_0';
		$subject         = Mockery::mock( Migrations::class )->makePartial();
		$table_name      = Events::TABLE_NAME;
		$charset_collate = $wpdb->get_charset_collate();
		$actual_query    = '';
		$expected_query  = "CREATE TABLE $wpdb->prefix$table_name (
		    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		    source      VARCHAR(256)    NOT NULL,
		    form_id     VARCHAR(63)     NOT NULL,
		    ip          VARCHAR(39)     NOT NULL,
		    user_agent  VARCHAR(256)    NOT NULL,
		    uuid        VARCHAR(36)     NOT NULL,
		    error_codes VARCHAR(256)    NOT NULL,
		    date_gmt    DATETIME        NOT NULL,
		    status      VARCHAR(20)     NOT NULL DEFAULT 'active',
		    trashed_at_gmt DATETIME     NULL,
		    PRIMARY KEY (id),
		    KEY source (source(191)),
		    KEY form_id (form_id),
		    KEY hcaptcha_id (source(191), form_id(20)),
		    KEY ip (ip),
		    KEY uuid (uuid),
		    KEY date_gmt (date_gmt),
		    KEY status_date_gmt (status, date_gmt),
		    KEY status_trashed_at_gmt (status, trashed_at_gmt),
		    KEY status_source_form (status, source(191), form_id(20))
		) $charset_collate;";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS $wpdb->prefix$table_name" );

		add_filter(
			'dbdelta_queries',
			static function ( $queries ) use ( &$actual_query ) {
				$actual_query = $queries;

				return $queries;
			}
		);

		$this->set_method_accessibility( $subject, $method );

		$subject->$method();

		self::assertSame( array_filter( explode( ';', $expected_query ) ), $actual_query );
	}

	/**
	 * Test update_events_source_indexes().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_update_events_source_indexes(): void {
		global $wpdb;

		$method_name = 'update_events_source_indexes';
		$subject     = new Migrations();
		$table_name  = $wpdb->prefix . Events::TABLE_NAME;

		$this->drop_events_table();

		Events::create_table();

		$method = $this->set_method_accessibility( $subject, $method_name );

		$method->invoke( $subject );

		self::assertSame(
			[
				'source'               => [
					'source' => 191,
				],
				'hcaptcha_id'          => [
					'source'  => 191,
					'form_id' => 20,
				],
				'idx_date_source_form' => [
					'date_gmt' => null,
					'source'   => 191,
					'form_id'  => 20,
				],
				'status_source_form'   => [
					'status'  => null,
					'source'  => 191,
					'form_id' => 20,
				],
			],
			$this->get_index_sub_parts(
				$table_name,
				[
					'source',
					'hcaptcha_id',
					'idx_date_source_form',
					'status_source_form',
				]
			)
		);
	}

	/**
	 * Test add_events_retention_index().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_add_events_retention_index(): void {
		global $wpdb;

		$subject    = new Migrations();
		$table_name = $wpdb->prefix . Events::TABLE_NAME;

		Events::create_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP INDEX status_trashed_at_gmt ON $table_name" );

		$method = $this->set_method_accessibility( $subject, 'add_events_retention_index' );
		$method->invoke( $subject );

		self::assertSame(
			[
				'status_trashed_at_gmt' => [
					'status'         => null,
					'trashed_at_gmt' => null,
				],
			],
			$this->get_index_sub_parts( $table_name, [ 'status_trashed_at_gmt' ] )
		);
	}

	/**
	 * Retention migration stops when creating the Events table fails.
	 */
	public function test_add_events_retention_index_without_table(): void {
		$subject = new Migrations();
		$method  = $this->set_method_accessibility( $subject, 'add_events_retention_index' );

		FunctionMocker::replace( Events::class . '::is_retention_schema_ready', false );
		FunctionMocker::replace( Events::class . '::create_table' );
		FunctionMocker::replace( Events::class . '::table_exists', false );

		$method->invoke( $subject );
		self::assertFalse( Events::table_exists() );
	}

	/**
	 * Retention migration stops when another request completes the schema first.
	 */
	public function test_add_events_retention_index_when_schema_becomes_ready(): void {
		$subject = new Migrations();
		$method  = $this->set_method_accessibility( $subject, 'add_events_retention_index' );
		$checks  = 0;

		FunctionMocker::replace(
			Events::class . '::is_retention_schema_ready',
			static function () use ( &$checks ): bool {
				++$checks;

				return 1 < $checks;
			}
		);
		FunctionMocker::replace( Events::class . '::create_table' );
		FunctionMocker::replace( Events::class . '::table_exists', true );

		$method->invoke( $subject );
		self::assertSame( 2, $checks );
	}

	/**
	 * Test repeated initialization skips DDL when the retention schema is ready.
	 *
	 * @return void
	 */
	public function test_repeated_init_skips_ddl_when_retention_schema_is_ready(): void {
		$create_table_calls = [];
		$dbdelta_queries    = [];
		$ddl_queries        = [];
		$dbdelta_filter     = static function ( array $queries ) use ( &$dbdelta_queries ): array {
			$dbdelta_queries = array_merge( $dbdelta_queries, $queries );

			return $queries;
		};
		$query_filter       = static function ( string $query ) use ( &$ddl_queries ): string {
			if ( preg_match( '/^\\s*(?:CREATE|ALTER|DROP)\\s/i', $query ) ) {
				$ddl_queries[] = $query;
			}

			return $query;
		};

		set_current_screen( 'some-screen' );
		Events::create_table();

		self::assertTrue( Events::is_retention_schema_ready() );

		FunctionMocker::replace(
			Events::class . '::create_table',
			static function ( bool $force = false ) use ( &$create_table_calls ): void {
				$create_table_calls[] = $force;
			}
		);

		add_filter( 'dbdelta_queries', $dbdelta_filter );
		add_filter( 'query', $query_filter );

		try {
			new Migrations();
			new Migrations();
		} finally {
			remove_filter( 'dbdelta_queries', $dbdelta_filter );
			remove_filter( 'query', $query_filter );
		}

		self::assertSame( [ false, false ], $create_table_calls );
		self::assertSame( [], $dbdelta_queries );
		self::assertSame( [], $ddl_queries );
	}

	/**
	 * Drop the events table.
	 *
	 * @return void
	 */
	private function drop_events_table(): void {
		global $wpdb;

		$table_name = Events::TABLE_NAME;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS $wpdb->prefix$table_name" );
		$this->clear_events_table_created();
	}

	/**
	 * Clear the events table created marker.
	 *
	 * @return void
	 */
	private function clear_events_table_created(): void {
		$settings = get_option( PluginSettingsBase::OPTION_NAME, [] );
		$settings = is_array( $settings ) ? $settings : [];

		unset( $settings[ Events::TABLE_CREATED_OPTION_NAME ] );

		update_option( PluginSettingsBase::OPTION_NAME, $settings );
	}

	/**
	 * Get the type of the form ID column.
	 *
	 * @return string
	 */
	private function get_form_id_type(): string {
		global $wpdb;

		$table_name = $wpdb->prefix . Events::TABLE_NAME;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (string) $wpdb->get_var( "SHOW COLUMNS FROM $table_name WHERE Field = 'form_id'", 1 );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Create a legacy Events table without Trash Folder columns and indexes.
	 *
	 * @param string $engine Table engine.
	 *
	 * @return void
	 */
	private function create_legacy_events_table( string $engine = 'InnoDB' ): void {
		global $wpdb;

		$table_name          = $wpdb->prefix . Events::TABLE_NAME;
		$charset_collate     = $wpdb->get_charset_collate();
		$source_index_length = Events::SOURCE_INDEX_LENGTH;

		$this->drop_events_table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query(
			"CREATE TABLE $table_name (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				source VARCHAR(256) NOT NULL,
				form_id VARCHAR(20) NOT NULL,
				ip VARCHAR(39) NOT NULL,
				user_agent VARCHAR(256) NOT NULL,
				uuid VARCHAR(36) NOT NULL,
				error_codes VARCHAR(256) NOT NULL,
				date_gmt DATETIME NOT NULL,
				PRIMARY KEY (id),
				KEY source (source($source_index_length)),
				KEY form_id (form_id),
				KEY hcaptcha_id (source($source_index_length), form_id),
				KEY date_gmt (date_gmt)
			) ENGINE=$engine $charset_collate"
		);
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
	}

	/**
	 * Get table column names.
	 *
	 * @param string $table_name Table name.
	 *
	 * @return string[]
	 */
	private function get_column_names( string $table_name ): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = (array) $wpdb->get_results( "SHOW COLUMNS FROM $table_name", ARRAY_A );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return array_map(
			static function ( array $row ): string {
				return $row['Field'];
			},
			$rows
		);
	}

	/**
	 * Run the last init callback registered at priority 20.
	 *
	 * @return void
	 */
	private function run_last_init_callback_at_priority_20(): void {
		$callbacks = $GLOBALS['wp_filter']['init']->callbacks[20] ?? [];

		self::assertNotEmpty( $callbacks );

		$callback = end( $callbacks );
		$function = $callback['function'] ?? null;

		self::assertIsCallable( $function );

		$function();
	}

	/**
	 * Get index sub-parts.
	 *
	 * @param string   $table_name  Table name.
	 * @param string[] $index_names Index names.
	 *
	 * @return array
	 */
	private function get_index_sub_parts( string $table_name, array $index_names ): array {
		global $wpdb;

		$index_map = array_fill_keys( $index_names, true );
		$sub_parts = array_fill_keys( $index_names, [] );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT INDEX_NAME, COLUMN_NAME, SUB_PART
					FROM INFORMATION_SCHEMA.STATISTICS
					WHERE table_schema = DATABASE()
						AND table_name = %s
					ORDER BY INDEX_NAME, SEQ_IN_INDEX',
				$table_name
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		foreach ( $rows as $row ) {
			$index_name = $row['INDEX_NAME'];

			if ( ! isset( $index_map[ $index_name ] ) ) {
				continue;
			}

			$sub_parts[ $index_name ][ $row['COLUMN_NAME'] ] = null === $row['SUB_PART'] ?
				null :
				(int) $row['SUB_PART'];
		}

		return array_filter(
			$sub_parts,
			static function ( array $parts ): bool {
				return [] !== $parts;
			}
		);
	}

	/**
	 * Test migrate_4_6_0().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_migrate_4_6_0(): void {
		$method  = 'migrate_4_6_0';
		$subject = Mockery::mock( Migrations::class )->makePartial();

		$this->set_method_accessibility( $subject, $method );

		$subject->$method();

		$option = get_option( PluginSettingsBase::OPTION_NAME, [] );

		self::assertSame( [ 'live' ], $option['cf7_status'] );
	}

	/**
	 * Test add_trusted_address_headers().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_add_trusted_address_headers(): void {
		$method_name = 'add_trusted_address_headers';
		$subject     = new Migrations();
		$filter      = static function () {
			return [
				'HTTP_CF_CONNECTING_IP',
				'HTTP_X_FORWARDED_FOR',
			];
		};

		$method = $this->set_method_accessibility( $subject, $method_name );

		add_filter( 'hcap_trusted_address_headers', $filter );

		$method->invoke( $subject );

		$option = get_option( PluginSettingsBase::OPTION_NAME, [] );

		self::assertSame(
			[
				'HTTP_CF_CONNECTING_IP',
				'HTTP_X_FORWARDED_FOR',
			],
			$option['trusted_address_headers']
		);
		self::assertArrayNotHasKey( Migrations::REVIEW_TRUSTED_ADDRESS_HEADERS_OPTION, $option );

		remove_filter( 'hcap_trusted_address_headers', $filter );
	}

	/**
	 * Test add_trusted_address_headers() without a custom trusted address headers filter.
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_add_trusted_address_headers_without_filter(): void {
		$method_name = 'add_trusted_address_headers';
		$subject     = new Migrations();

		$method = $this->set_method_accessibility( $subject, $method_name );

		$_SERVER['HTTP_X_FORWARDED_FOR'] = '7.7.7.15';

		try {
			$method->invoke( $subject );
			$method->invoke( $subject );

			$option = get_option( PluginSettingsBase::OPTION_NAME, [] );

			self::assertSame( [], $option['trusted_address_headers'] );
			self::assertSame( 'on', $option[ Migrations::REVIEW_TRUSTED_ADDRESS_HEADERS_OPTION ] );
		} finally {
			unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
		}
	}

	/**
	 * Test save_license_level().
	 *
	 * @param string $license_level License level.
	 *
	 * @return void
	 * @dataProvider dp_test_save_license_level
	 */
	public function test_save_license_level( string $license_level ): void {
		new Migrations();

		$option = get_option( PluginSettingsBase::OPTION_NAME, [] );

		self::assertSame( [], $option );

		switch ( $license_level ) {
			case 'free':
				$result   = [
					'features' => [],
					'pass'     => true,
				];
				$expected = [
					'license' => $license_level,
				];

				break;
			case 'pro':
				$result   = [
					'features' => [
						'custom_theme' => [ 'some theme' ],
					],
					'pass'     => true,
				];
				$expected = [
					'license' => $license_level,
				];

				break;
			case 'error':
				$result['pass']  = false;
				$result['error'] = 'some error';
				$expected        = [];

				break;
			default:
				$result   = [];
				$expected = [];

				break;
		}

		add_filter(
			'pre_http_request',
			static function ( $value, $parsed_args, $url ) use ( $result ) {
				if ( false !== strpos( $url, 'hcaptcha.com' ) ) {
					return [
						'body' => wp_json_encode( $result ),
					];
				}

				return $value;
			},
			10,
			3
		);
		add_filter(
			'hcap_site_key',
			static function () {
				return General::MODE_TEST_PUBLISHER_SITE_KEY;
			}
		);
		add_filter(
			'hcap_secret_key',
			static function () {
				return General::MODE_TEST_SECRET_KEY;
			}
		);

		HCaptcha::save_license_level();

		self::assertSame( $expected, get_option( PluginSettingsBase::OPTION_NAME, [] ) );
	}

	/**
	 * Data provider for test_save_license_level().
	 *
	 * @return array
	 */
	public function dp_test_save_license_level(): array {
		return [
			[ 'free' ],
			[ 'pro' ],
			[ 'error' ],
		];
	}
}
