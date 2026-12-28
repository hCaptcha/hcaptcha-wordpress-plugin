<?php
/**
 * UninstallTest class file.
 *
 * @package HCaptchaTests
 */

namespace HCaptcha\Tests\Integration;

use HCaptcha\Settings\PluginSettingsBase;
use KAGG\Settings\Abstracts\SettingsBase;
use lucatume\WPBrowser\TestCase\WPTestCase;

/**
 * Test the uninstall decision with conflicting network and local settings.
 */
class UninstallTest extends WPTestCase {

	/**
	 * Only the active settings scope controls cleanup.
	 *
	 * @param bool $network_wide Use network settings.
	 * @param bool $local        Local cleanup flag.
	 * @param bool $network      Network cleanup flag.
	 * @param bool $cleanup      Expected cleanup decision.
	 *
	 * @dataProvider dp_cleanup
	 */
	public function test_cleanup( bool $network_wide, bool $local, bool $network, bool $cleanup ): void {
		self::assertTrue( is_multisite() );
		$blog_id          = $this->factory()->blog->create();
		$option           = PluginSettingsBase::OPTION_NAME;
		$scope            = $option . SettingsBase::NETWORK_WIDE;
		$local_settings   = [ 'cleanup_on_uninstall' => $local ? [ 'on' ] : [] ];
		$network_settings = [ 'cleanup_on_uninstall' => $network ? [ 'on' ] : [] ];
		$shared           = $network_wide ? [ 'on' ] : [];
		$blocks           = 'hcaptcha_offender_blocks_v1';

		delete_site_option( $scope );
		delete_site_option( $option );
		delete_option( $option );
		add_option( $option, $local_settings );
		add_site_option( $option, $network_settings );
		add_site_option( $scope, $shared );
		add_blog_option( $blog_id, $option, [ 'theme' => 'dark' ] );
		update_option( $blocks, [ 'main-site-block' ], false );
		add_blog_option( $blog_id, $blocks, [ 'subsite-block' ] );

		// Record table drops without committing the WordPress test transaction.
		$drops = [];
		add_filter(
			'query',
			static function ( string $query ) use ( &$drops ): string {
				if ( 0 === strpos( $query, 'DROP TABLE IF EXISTS' ) && false !== strpos( $query, 'hcaptcha_events' ) ) {
					$drops[] = get_current_blog_id();

					return 'SELECT 1';
				}

				return $query;
			},
			1
		);

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', true );
		}

		if ( function_exists( 'hcap_cleanup_data' ) ) {
			hcap_cleanup_data();
		} else {
			require HCAPTCHA_PATH . '/uninstall.php';
		}

		if ( $cleanup ) {
			self::assertFalse( get_option( $option ) );
			self::assertFalse( get_blog_option( $blog_id, $option ) );
			self::assertFalse( get_option( $blocks ) );
			self::assertFalse( get_blog_option( $blog_id, $blocks ) );
			self::assertFalse( get_site_option( $option ) );
			self::assertFalse( get_site_option( $scope ) );
			self::assertEqualsCanonicalizing( [ get_current_blog_id(), $blog_id ], $drops );

			return;
		}

		self::assertSame( $local_settings, get_option( $option ) );
		self::assertSame( [ 'theme' => 'dark' ], get_blog_option( $blog_id, $option ) );
		self::assertSame( [ 'main-site-block' ], get_option( $blocks ) );
		self::assertSame( [ 'subsite-block' ], get_blog_option( $blog_id, $blocks ) );
		self::assertSame( $network_settings, get_site_option( $option ) );
		self::assertSame( $shared, get_site_option( $scope ) );
		self::assertSame( [], $drops );
	}

	/** Verify the page boundary without deleting data from synthetic sites. */
	public function test_site_batches(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', true );
		}

		require_once HCAPTCHA_PATH . '/uninstall.php';

		foreach ( [ 100, 101, 251 ] as $count ) {
			$ids   = range( 1, $count );
			$sites = static function ( $result, $query ) use ( $ids ) {
				$args = $query->query_vars;
				self::assertSame( 'ids', $args['fields'] );
				self::assertSame( 100, $args['number'] );
				return array_slice( $ids, $args['offset'], $args['number'] );
			};
			add_filter( 'sites_pre_query', $sites, 10, 2 );
			try {
				self::assertSame( $ids, array_map( 'intval', iterator_to_array( hcap_uninstall_site_ids(), false ) ) );
			} finally {
				remove_filter( 'sites_pre_query', $sites );
			}
		}
	}

	/**
	 * Conflicting cleanup flags in each settings mode.
	 *
	 * @return array
	 */
	public function dp_cleanup(): array {
		return [
			'network keeps data'   => [ true, true, false, false ],
			'network removes data' => [ true, false, true, true ],
			'local keeps data'     => [ false, false, true, false ],
			'local removes data'   => [ false, true, false, true ],
		];
	}
}
