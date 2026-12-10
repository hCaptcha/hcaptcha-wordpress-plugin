<?php
/**
 * Test AbstractDetector.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\AbstractDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use WP_Mock;

/**
 * Test AbstractDetector.
 *
 * @group migration-wizard
 */
class AbstractDetectorTest extends HCaptchaTestCase {

	/**
	 * Test is_plugin_active handles the non-array active_plugins option.
	 */
	public function test_is_plugin_active_handles_non_array_active_plugins(): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'active_plugins', [] )
			->andReturn( 'broken' );

		$detector = new class() extends AbstractDetector {

			/**
			 * Get a source plugin.
			 *
			 * @return string
			 */
			public function get_source_plugin(): string {
				return 'test/plugin.php';
			}

			/**
			 * Get the source name.
			 *
			 * @return string
			 */
			public function get_source_name(): string {
				return 'Test Plugin';
			}

			/**
			 * Whether a detector is applicable.
			 *
			 * @return bool
			 */
			public function is_applicable(): bool {
				return $this->is_plugin_active( 'test/plugin.php' );
			}

			/**
			 * Detect settings.
			 *
			 * @return array
			 */
			public function detect(): array {
				return [];
			}
		};

		self::assertFalse( $detector->is_applicable() );
	}

	/**
	 * A scan reads posts in batches, stops at its limit, and does not keep visited posts cached.
	 */
	public function test_each_post_reads_bounded_batches(): void {
		$pages = [];

		WP_Mock::userFunction( 'get_posts' )->andReturnUsing(
			static function ( array $args ) use ( &$pages ): array {
				$pages[] = $args['paged'];

				self::assertSame( 100, $args['posts_per_page'] );
				self::assertArrayNotHasKey( 'fields', $args );
				self::assertFalse( $args['update_post_term_cache'] );
				self::assertTrue( $args['update_post_meta_cache'] );

				return range( ( $args['paged'] - 1 ) * 100 + 1, $args['paged'] * 100 );
			}
		);
		WP_Mock::userFunction( 'wp_cache_delete' )->times( 10000 );

		$visited = 0;

		$this->scan(
			[
				'post_type' => 'any',
				'fields'    => 'ids',
			],
			static function () use ( &$visited ): void {
				++$visited;
			},
			true
		);

		self::assertSame( range( 1, 50 ), $pages );
		self::assertSame( 5000, $visited );
	}

	/**
	 * A scan stops when the callback returns true, and a short batch ends it.
	 */
	public function test_each_post_stops_early(): void {
		WP_Mock::userFunction( 'get_posts' )->once()->andReturn( [ 1, 2, 3 ] );
		WP_Mock::userFunction( 'wp_cache_delete' )->twice();

		$visited = [];

		$this->scan(
			[ 'post_type' => 'page' ],
			static function ( int $post_id ) use ( &$visited ): bool {
				$visited[] = $post_id;

				return 2 === $post_id;
			}
		);

		self::assertSame( [ 1, 2 ], $visited );
	}

	/**
	 * Run AbstractDetector::each_post() on a test detector.
	 *
	 * @param array    $query_args Query arguments.
	 * @param callable $callback   Callback.
	 * @param bool     $with_meta  Whether the callback reads post meta.
	 *
	 * @return void
	 */
	private function scan( array $query_args, callable $callback, bool $with_meta = false ): void {
		$detector = new class() extends AbstractDetector {

			/**
			 * Get a source plugin.
			 *
			 * @return string
			 */
			public function get_source_plugin(): string {
				return 'test/plugin.php';
			}

			/**
			 * Get the source name.
			 *
			 * @return string
			 */
			public function get_source_name(): string {
				return 'Test Plugin';
			}

			/**
			 * Whether a detector is applicable.
			 *
			 * @return bool
			 */
			public function is_applicable(): bool {
				return true;
			}

			/**
			 * Detect settings.
			 *
			 * @return array
			 */
			public function detect(): array {
				return [];
			}

			/**
			 * Expose the scan helper.
			 *
			 * @param array    $query_args Query arguments.
			 * @param callable $callback   Callback.
			 * @param bool     $with_meta  Whether the callback reads post meta.
			 *
			 * @return void
			 */
			public function run( array $query_args, callable $callback, bool $with_meta ): void {
				$this->each_post( $query_args, $callback, $with_meta );
			}
		};

		$detector->run( $query_args, $callback, $with_meta );
	}
}
