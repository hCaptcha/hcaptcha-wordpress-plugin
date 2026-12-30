<?php
/**
 * MaxMindDb class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Admin;

use PharData;
use Throwable;

/**
 * Class MaxMindDb.
 */
class MaxMindDb {
	/**
	 * MaxMind download API URL.
	 */
	private const DOWNLOAD_API = 'https://download.maxmind.com/app/geoip_download';

	/**
	 * MaxMind database name.
	 */
	private const DATABASE = 'GeoLite2-Country';

	/**
	 * MaxMind database extension.
	 */
	public const DATABASE_EXTENSION = '.mmdb';

	/**
	 * Action Scheduler hook name.
	 */
	public const UPDATE_ACTION = 'hcap_update_maxmind_db';

	/**
	 * MaxMind DB file name.
	 */
	private const DB_FILE = self::DATABASE . self::DATABASE_EXTENSION;

	/**
	 * MaxMind response archive suffix.
	 */
	private const ARCHIVE_SUFFIX = 'tar.gz';

	/**
	 * Class constructor.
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
		$this->init_hooks();
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		add_action( 'hcap_load_maxmind_db', [ $this, 'load_db' ] );
		add_action( self::UPDATE_ACTION, [ $this, 'update_db' ] );
	}

	/**
	 * Handle key activation: download the DB if needed, schedule updates.
	 *
	 * @param string $key MaxMind license key.
	 *
	 * @return void
	 */
	public function activate( string $key ): void {
		$this->load_db( $key );
		$this->schedule_update();
	}

	/**
	 * Handle key deactivation: unschedule updates.
	 *
	 * @return void
	 */
	public function deactivate(): void {
		$this->unschedule_update();
	}

	/**
	 * Restore a missing weekly update and replace legacy 15-day schedules.
	 *
	 * @param bool $enabled Whether a MaxMind key is configured.
	 */
	public function ensure_update( bool $enabled ): void {
		if ( ! $enabled ) {
			$this->unschedule_update();

			return;
		}

		if ( function_exists( 'as_get_scheduled_actions' ) ) {
			$actions = as_get_scheduled_actions(
				[
					'hook'     => self::UPDATE_ACTION,
					'group'    => 'hcaptcha',
					'status'   => 'pending',
					'per_page' => 2,
				]
			);

			if ( 1 === count( $actions ) ) {
				$schedule = reset( $actions )->get_schedule();

				if ( $schedule instanceof \ActionScheduler_IntervalSchedule && WEEK_IN_SECONDS === (int) $schedule->get_recurrence() ) {
					return;
				}
			}

			if ( $actions ) {
				$this->unschedule_update();
			}
		}

		$this->schedule_update();
	}

	/**
	 * Schedule the recurring DB update via Action Scheduler.
	 *
	 * @return void
	 */
	protected function schedule_update(): void {
		if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}

		as_schedule_recurring_action(
			time() + WEEK_IN_SECONDS,
			WEEK_IN_SECONDS,
			self::UPDATE_ACTION,
			[],
			'hcaptcha',
			true
		);
	}

	/**
	 * Unschedule the recurring DB update.
	 *
	 * @return void
	 */
	protected function unschedule_update(): void {
		if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
			return;
		}

		as_unschedule_all_actions( self::UPDATE_ACTION, [], 'hcaptcha' );
	}

	/**
	 * Load MaxMind DB if needed.
	 *
	 * @param string|mixed $key Maxmind key.
	 *
	 * @return void
	 */
	public function load_db( $key = '' ): void {
		$key = is_scalar( $key ) ? (string) $key : '';

		if ( ! $key ) {
			return;
		}

		if ( $this->has_maxmind_db() ) {
			return;
		}

		$this->download_db( $key );
	}

	/**
	 * Update MaxMind DB.
	 *
	 * @return void
	 */
	public function update_db(): void {
		$settings = hcaptcha()->settings();
		$key      = $settings ? $settings->get( 'maxmind_key' ) : '';

		if ( ! $key ) {
			return;
		}

		$this->download_db( $key );
	}

	/**
	 * Check whether MaxMind DB exists.
	 *
	 * @return bool
	 */
	private function has_maxmind_db(): bool {
		return '' !== $this->get_existing_db_path();
	}

	/**
	 * Get an existing MaxMind DB path.
	 *
	 * @return string
	 */
	private function get_existing_db_path(): string {
		/**
		 * Filters MaxMind country DB path.
		 *
		 * @param string $path Path to *.mmdb file.
		 */
		$path = (string) apply_filters( 'hcap_maxmind_db_path', '' );

		if ( $path && is_readable( $path ) ) {
			return $path;
		}

		foreach ( $this->get_default_db_paths() as $default_path ) {
			if ( is_readable( $default_path ) ) {
				return $default_path;
			}
		}

		return '';
	}

	/**
	 * Get default MaxMind DB paths.
	 *
	 * @return string[]
	 */
	private function get_default_db_paths(): array {
		return [
			WP_CONTENT_DIR . '/uploads/hcaptcha/' . self::DB_FILE,
		];
	}

	/**
	 * Get the target MaxMind DB path for download.
	 *
	 * @return string
	 */
	private function get_target_db_path(): string {
		/**
		 * Filters MaxMind country DB path.
		 *
		 * @param string $path Path to *.mmdb file.
		 */
		$path = (string) apply_filters( 'hcap_maxmind_db_path', '' );

		if ( $path ) {
			return $path;
		}

		return $this->get_default_db_paths()[0];
	}

	/**
	 * Download MaxMind DB and place it into the target path.
	 *
	 * @param string $license_key MaxMind license key.
	 *
	 * @return void
	 */
	private function download_db( string $license_key ): void {
		$download_uri = add_query_arg(
			array(
				'edition_id'  => self::DATABASE,
				'license_key' => rawurlencode( sanitize_text_field( $license_key ) ),
				'suffix'      => self::ARCHIVE_SUFFIX,
			),
			self::DOWNLOAD_API
		);

		// Needed for the download_url call right below.
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$tmp_archive_path = download_url( esc_url_raw( $download_uri ) );

		if ( is_wp_error( $tmp_archive_path ) ) {
			return;
		}

		$this->extract_db_from_archive( $tmp_archive_path, $this->get_target_db_path() );
	}

	/**
	 * Extract MaxMind DB from the archive.
	 *
	 * @param string $tmp_archive_path Archive path.
	 * @param string $target_path      Target DB path.
	 *
	 * @return void
	 */
	private function extract_db_from_archive( string $tmp_archive_path, string $target_path ): void {
		global $wp_filesystem;

		$tmp_dir      = '';
		$owns_tmp_dir = false;

		try {
			if ( ! $this->init_filesystem() ) {
				return;
			}

			$tmp_dir = wp_tempnam( 'hcaptcha-maxmind' );
			if ( ! $tmp_dir ) {
				return;
			}

			wp_delete_file( $tmp_dir );
			// PharData extracts locally, so create a private local directory as well.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
			if ( ! mkdir( $tmp_dir, 0700 ) ) {
				return;
			}
			$owns_tmp_dir = true;

			$file = new PharData( $tmp_archive_path );

			$tmp_db_filename = trailingslashit( $file->current()->getFilename() ) . self::DATABASE . self::DATABASE_EXTENSION;
			$tmp_db_path     = trailingslashit( $tmp_dir ) . $tmp_db_filename;

			$file->extractTo( $tmp_dir, $tmp_db_filename );

			if ( ! is_file( $tmp_db_path ) ) {
				return;
			}

			if ( ! $this->mkdir_p( dirname( $target_path ) ) ) {
				return;
			}

			if ( ! $wp_filesystem->move( $tmp_db_path, $target_path, true ) ) {
				return;
			}
		} catch ( Throwable $exception ) {
			return;
		} finally {
			try {
				if ( $owns_tmp_dir ) {
					$wp_filesystem->rmdir( $tmp_dir, true );
				}
			} catch ( Throwable $cleanup_error ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// Cleanup is best-effort and must not interrupt the request.
			} finally {
				wp_delete_file( $tmp_archive_path );
			}
		}
	}

	/**
	 * Recursively create a directory path using WP_Filesystem.
	 *
	 * @param string $target_dir Target directory path.
	 *
	 * @return bool
	 */
	private function mkdir_p( string $target_dir ): bool {
		global $wp_filesystem;

		$target_dir = untrailingslashit( wp_normalize_path( $target_dir ) );

		if ( '' === $target_dir || $wp_filesystem->is_dir( $target_dir ) ) {
			return true;
		}

		$segments = explode( '/', $target_dir );
		$current  = '';

		if ( preg_match( '/^[A-Za-z]:$/', $segments[0] ?? '' ) ) {
			$current = array_shift( $segments ) . '/';
		} elseif ( '' === ( $segments[0] ?? '' ) ) {
			$current = '/';

			array_shift( $segments );
		}

		foreach ( $segments as $segment ) {
			if ( '' === $segment ) {
				continue;
			}

			$current = rtrim( $current, '/' ) . '/' . $segment;

			if ( $wp_filesystem->is_dir( $current ) ) {
				continue;
			}

			if ( ! $wp_filesystem->mkdir( $current, FS_CHMOD_DIR ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Init WP filesystem.
	 *
	 * @return bool
	 */
	private function init_filesystem(): bool {
		global $wp_filesystem;

		require_once ABSPATH . 'wp-admin/includes/file.php';

		if ( ! WP_Filesystem() ) {
			return false;
		}

		return (bool) $wp_filesystem;
	}
}
