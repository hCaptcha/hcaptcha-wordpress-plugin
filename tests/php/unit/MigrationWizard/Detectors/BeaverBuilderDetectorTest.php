<?php
/**
 * BeaverBuilderDetectorTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;
use HCaptcha\MigrationWizard\Detectors\BeaverBuilderDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use Mockery;
use stdClass;
use WP_Mock;

/**
 * Test BeaverBuilderDetector class.
 *
 * @group migration-wizard
 */
class BeaverBuilderDetectorTest extends HCaptchaTestCase {

	/**
	 * Test get_source_plugin.
	 *
	 * @return void
	 */
	public function test_get_source_plugin(): void {
		$detector = new BeaverBuilderDetector();

		self::assertSame( 'bb-plugin/fl-builder.php', $detector->get_source_plugin() );
	}

	/**
	 * Test get_source_name.
	 *
	 * @return void
	 */
	public function test_get_source_name(): void {
		$detector = new BeaverBuilderDetector();

		self::assertSame( 'Beaver Builder', $detector->get_source_name() );
	}

	/**
	 * Test is_applicable when the plugin is active.
	 *
	 * @return void
	 */
	public function test_is_applicable_true(): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'active_plugins', [] )
			->andReturn( [ 'bb-plugin/fl-builder.php' ] );

		$detector = new BeaverBuilderDetector();

		self::assertTrue( $detector->is_applicable() );
	}

	/**
	 * Test is_applicable when the plugin is not active.
	 *
	 * @return void
	 */
	public function test_is_applicable_false(): void {
		WP_Mock::userFunction( 'get_option' )
			->with( 'active_plugins', [] )
			->andReturn( [] );

		$detector = new BeaverBuilderDetector();

		self::assertFalse( $detector->is_applicable() );
	}

	/**
	 * Build serialized '_fl_builder_data' with given recaptcha key values.
	 *
	 * @param string $site_key   reCAPTCHA site key.
	 * @param string $secret_key reCAPTCHA secret key.
	 * @param string $module     Beaver Builder module type.
	 *
	 * @return string
	 */
	private function build_meta_value( string $site_key, string $secret_key, string $module = 'contact-form' ): string {
		$settings                       = new stdClass();
		$settings->recaptcha_site_key   = $site_key;
		$settings->recaptcha_secret_key = $secret_key;
		$settings->type                 = $module;
		$toggle                         = 'subscribe-form' === $module ? 'show_recaptcha' : 'recaptcha_toggle';
		$settings->{$toggle}            = 'show';

		$node           = new stdClass();
		$node->node     = 'abc123';
		$node->type     = 'module';
		$node->settings = $settings;

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
		return serialize( [ 'abc123' => $node ] );
	}

	/**
	 * Set up wpdb mock.
	 *
	 * @param string|array|null $meta_value Layout values, or null for no row.
	 *
	 * @return void
	 */
	private function setup_wpdb( $meta_value ): void {
		global $wpdb;

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$wpdb           = Mockery::mock( 'wpdb' );
		$wpdb->postmeta = 'wp_postmeta';
		$wpdb->posts    = 'wp_posts';

		$wpdb->shouldReceive( 'esc_like' )->andReturnUsing(
			static function ( string $text ): string {
				return $text;
			}
		);

		$values = (array) $meta_value;
		$wpdb->shouldReceive( 'prepare' )->andReturnUsing(
			static function ( $sql, $key, $pattern, $last_id, $limit ) {
				self::assertStringContainsString( 'pm.meta_id > %d', $sql );

				return [ $last_id, $limit ];
			}
		);

		$wpdb->shouldReceive( 'get_results' )->andReturnUsing(
			static function ( $query ) use ( $values ) {
				[ $last_id, $limit ] = $query;
				$layouts             = [];

				foreach ( array_slice( $values, (int) ( $last_id / 3 ), $limit, true ) as $index => $value ) {
					$layout             = new stdClass();
					$layout->meta_id    = 3 * ( $index + 1 );
					$layout->meta_value = $value;
					$layouts[]          = $layout;
				}

				return $layouts;
			}
		);

		WP_Mock::userFunction( 'maybe_unserialize' )
			->andReturnUsing(
				static function ( $data ) {
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged
					$result = @unserialize( $data );

					return false !== $result ? $result : $data;
				}
			);
	}

	/**
	 * Test detect returns result when reCAPTCHA keys are configured.
	 *
	 * @return void
	 */
	public function test_detect_with_keys(): void {
		$meta_value = $this->build_meta_value( 'site_key_value', 'secret_key_value' );

		$this->setup_wpdb( $meta_value );

		$detector = new BeaverBuilderDetector();
		$results  = $detector->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'recaptcha', $results[0]->get_provider() );
		self::assertSame( 'beaver_builder_contact', $results[0]->get_surface() );
		self::assertSame( DetectionResult::CONFIDENCE_HIGH, $results[0]->get_confidence() );
	}

	/**
	 * Test detect returns empty array when no postmeta row is found.
	 *
	 * @return void
	 */
	public function test_detect_no_rows(): void {
		$this->setup_wpdb( null );

		$detector = new BeaverBuilderDetector();
		$results  = $detector->detect();

		self::assertSame( [], $results );
	}

	/**
	 * Report only uninspected layouts beyond the limit.
	 *
	 * @dataProvider provide_layout_limits
	 *
	 * @param int  $count     Number of layouts.
	 * @param bool $truncated Whether some layouts were left uninspected.
	 */
	public function test_layout_limit( int $count, bool $truncated ): void {
		global $wpdb;

		$this->setup_wpdb( array_fill( 0, $count, $this->build_meta_value( 'site', 'secret' ) ) );
		$detector = new BeaverBuilderDetector();

		self::assertCount( 1, $detector->detect() );
		self::assertSame( $truncated, $detector->take_limit_reached() );
		self::assertFalse( $detector->take_limit_reached() );
		$wpdb->shouldHaveReceived( 'get_results' )->times( 50 );
	}

	/**
	 * Provide layout counts around the scan limit.
	 *
	 * @return array
	 */
	public static function provide_layout_limits(): array {
		return [
			'exactly at limit' => [ 5000, false ],
			'over limit'       => [ 10000, true ],
		];
	}

	/**
	 * Scan large layout collections in batches and find modules beyond the first batch.
	 */
	public function test_detect_modules_in_second_batch(): void {
		$values   = array_fill( 0, 100, 'invalid' );
		$values[] = $this->build_meta_value( 'contact-site', 'contact-secret' );
		$values[] = $this->build_meta_value( 'subscribe-site', 'subscribe-secret', 'subscribe-form' );
		$this->setup_wpdb( $values );

		$results = ( new BeaverBuilderDetector() )->detect();

		self::assertCount( 2, $results );
		self::assertSame( 'beaver_builder_contact', $results[0]->get_surface() );
		self::assertSame( 'beaver_builder_subscribe', $results[1]->get_surface() );
	}

	/**
	 * Test detect returns empty array when serialized data is not an array.
	 *
	 * @return void
	 */
	public function test_detect_invalid_data(): void {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
		$this->setup_wpdb( serialize( 'not_an_array' ) );

		$detector = new BeaverBuilderDetector();
		$results  = $detector->detect();

		self::assertSame( [], $results );
	}

	/**
	 * Test detect returns empty array when site key is empty.
	 *
	 * @return void
	 */
	public function test_detect_empty_site_key(): void {
		$this->setup_wpdb( $this->build_meta_value( '', 'secret_key_value' ) );

		$detector = new BeaverBuilderDetector();
		$results  = $detector->detect();

		self::assertSame( [], $results );
	}

	/**
	 * Test detect returns empty array when secret key is empty.
	 *
	 * @return void
	 */
	public function test_detect_empty_secret_key(): void {
		$this->setup_wpdb( $this->build_meta_value( 'site_key_value', '' ) );

		$detector = new BeaverBuilderDetector();
		$results  = $detector->detect();

		self::assertSame( [], $results );
	}

	/**
	 * Test detect returns empty array when keys contain only whitespace.
	 *
	 * @return void
	 */
	public function test_detect_whitespace_keys(): void {
		$this->setup_wpdb( $this->build_meta_value( '   ', '   ' ) );

		$detector = new BeaverBuilderDetector();
		$results  = $detector->detect();

		self::assertSame( [], $results );
	}

	/**
	 * Test detect finds keys among multiple nodes when first node lacks recaptcha settings.
	 *
	 * @return void
	 */
	public function test_detect_finds_keys_in_second_node(): void {
		$settings_no_captcha = new stdClass();

		$node_row           = new stdClass();
		$node_row->node     = 'row1';
		$node_row->type     = 'row';
		$node_row->settings = $settings_no_captcha;

		$settings_captcha                       = new stdClass();
		$settings_captcha->recaptcha_site_key   = 'site_abc';
		$settings_captcha->recaptcha_secret_key = 'secret_abc';
		$settings_captcha->type                 = 'contact-form';
		$settings_captcha->recaptcha_toggle     = 'show';

		$node_form           = new stdClass();
		$node_form->node     = 'mod1';
		$node_form->type     = 'module';
		$node_form->settings = $settings_captcha;

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
		$meta_value = serialize(
			[
				'row1' => $node_row,
				'mod1' => $node_form,
			]
		);

		$this->setup_wpdb( $meta_value );

		$detector = new BeaverBuilderDetector();
		$results  = $detector->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'beaver_builder_contact', $results[0]->get_surface() );
	}

	/**
	 * Separate contact and subscribe modules are both detected.
	 *
	 * @return void
	 */
	public function test_detect_subscribe_module_in_second_post(): void {
		$this->setup_wpdb(
			[
				$this->build_meta_value( 'contact-site', 'contact-secret' ),
				$this->build_meta_value( 'subscribe-site', 'subscribe-secret', 'subscribe-form' ),
			]
		);

		$results = ( new BeaverBuilderDetector() )->detect();

		self::assertCount( 2, $results );
		self::assertSame( 'beaver_builder_contact', $results[0]->get_surface() );
		self::assertSame( 'beaver_builder_subscribe', $results[1]->get_surface() );
	}
}
