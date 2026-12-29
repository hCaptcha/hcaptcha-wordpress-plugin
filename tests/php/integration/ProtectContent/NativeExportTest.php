<?php
/**
 * NativeExportTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\ProtectContent;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Test fixtures intentionally model incoming native read requests.

use HCaptcha\ProtectContent\ProtectContent;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use Mockery;
use ReflectionClass;
use tad\FunctionMocker\FunctionMocker;

/**
 * Exercise native exporters that intentionally bypass WordPress query filters.
 */
class NativeExportTest extends HCaptchaWPTestCase {
	/**
	 * All three native map responses share the same final JSON serializer.
	 *
	 * @param string $operation Native map operation.
	 * @dataProvider dp_map_operations
	 */
	public function test_events_manager_native_map_exports( string $operation ): void {
		$this->require_native( 'events-manager/classes/em-object.php' );
		$this->require_native( 'events-manager/classes/em-location.php' );
		wp_set_current_user( 0 );
		register_post_type( 'location', [ 'public' => true ] );
		[ $hidden, $public ] = $this->create_sources( 'location' );
		$subject             = $this->protect( get_permalink( $hidden ) );
		$before              = $_REQUEST;
		$_REQUEST            = 'get_location' === $operation ? [ 'em_ajax_action' => $operation ] : [
			'em_ajax' => true,
			'query'   => $operation,
		];
		$locations           = [];
		foreach ( [
			301 => $hidden,
			302 => $public,
		] as $id => $post_id ) {
			$location                     = ( new ReflectionClass( \EM_Location::class ) )->newInstanceWithoutConstructor();
			$location->location_id        = $id;
			$location->post_id            = $post_id;
			$location->location_name      = get_the_title( $post_id );
			$location->location_latitude  = 50;
			$location->location_longitude = 20;
			wp_cache_set( $id, $location, 'em_locations' );
			$locations[] = $location->to_array();
		}

		try {
			if ( 'get_location' === $operation ) {
				self::assertSame( 302, json_decode( \EM_Object::json_encode( $locations[1] ), true )['location_id'] );
				self::assertSame( 0, json_decode( \EM_Object::json_encode( $locations[0] ), true )['location_id'] );
			} else {
				$output = json_decode( \EM_Object::json_encode( $locations ), true );
				self::assertSame( [ 302 ], array_column( $output, 'location_id' ) );
			}

			$this->clear_resource( $subject, get_permalink( $hidden ) );
			$cleared = json_decode( \EM_Object::json_encode( 'get_location' === $operation ? $locations[0] : $locations ), true );
			self::assertSame( 301, 'get_location' === $operation ? $cleared['location_id'] : $cleared[0]['location_id'] );
		} finally {
			$_REQUEST = $before;
			wp_cache_delete( 301, 'em_locations' );
			wp_cache_delete( 302, 'em_locations' );
			unregister_post_type( 'location' );
		}
	}

	/** Native map output modes. */
	public function dp_map_operations(): array {
		return [ [ 'get_location' ], [ 'GlobalMapData' ], [ 'GlobalEventsMapData' ] ];
	}
	/** Reset resource clearances between independent native requests. */
	public function tearDown(): void {
		unset( $_COOKIE['hcaptcha_content_protection'], $_COOKIE['hcaptcha_content_protection_session'], $_GET['format'], $_SERVER['HTTP_ACCEPT'] );

		parent::tearDown();
	}

	/**
	 * The real Elementor read tool executes through the WordPress ability boundary.
	 */
	public function test_elementor_native_read_ability(): void {
		if ( ! class_exists( '\WP_Ability' ) ) {
			$this->markTestSkipped( 'WordPress Abilities API is unavailable.' );
		}
		wp_set_current_user( 0 );
		$endpoint            = $this->elementor_endpoint();
		[ $hidden, $public ] = $this->create_sources( 'post' );
		$subject             = $this->protect( get_permalink( $hidden ) );
		$tool                = new \Elementor\Modules\Agents\Components\Webmcp\Tools\Read_Page_Content(
			Mockery::mock( \Elementor\Modules\Agents\Agent_Ready_Settings::class ),
			$endpoint,
			new \Elementor\Modules\Agents\Prompt_Injection_Sanitizer()
		);
		$ability             = new \WP_Ability(
			$tool->get_ability_name(),
			[
				'label'               => $tool->get_label(),
				'description'         => $tool->get_description(),
				'category'            => 'hcaptcha',
				'input_schema'        => $tool->get_input_schema(),
				'execute_callback'    => [ $tool, 'execute' ],
				'permission_callback' => '__return_true',
			]
		);

		self::assertSame( $public, $ability->execute( [ 'id' => $public ] )['id'] );
		self::assertWPError( $ability->execute( [ 'id' => $hidden ] ) );
		self::assertWPError( $ability->execute( [ 'id' => str_pad( (string) $hidden, 10, '0', STR_PAD_LEFT ) ] ) );
		self::assertWPError( $ability->execute( [ 'id' => [ $hidden ] ] ) );
		$this->clear_resource( $subject, get_permalink( $hidden ) );
		self::assertStringContainsString( 'PRIVATE-EXPORT-MARKER', $ability->execute( [ 'id' => $hidden ] )['content'] );
	}

	/**
	 * Agent Ready's private .md selection must not bypass the native access check.
	 */
	public function test_elementor_native_markdown_access(): void {
		wp_set_current_user( 0 );
		$endpoint            = $this->elementor_endpoint();
		[ $hidden, $public ] = $this->create_sources( 'post' );
		$subject             = $this->protect( get_permalink( $hidden ) );

		foreach ( [ '/selected.md', '/selected%2emd', '/index.php?format=markdown' ] as $uri ) {
			$_SERVER['REQUEST_URI'] = $uri;
			$_GET['format']         = false !== strpos( $uri, '?' ) ? 'markdown' : '';
			self::assertTrue( $endpoint->is_markdown_access_allowed( get_post( $public ) ) );
			self::assertFalse( $endpoint->is_markdown_access_allowed( get_post( $hidden ) ) );
		}

		$this->clear_resource( $subject, get_permalink( $hidden ) );
		self::assertTrue( $endpoint->is_markdown_access_allowed( get_post( $hidden ) ) );
	}

	/**
	 * Load the current native permission and serialization implementation.
	 *
	 * @return \Elementor\Modules\Agents\Components\Readability\Markdown_Endpoint
	 */
	private function elementor_endpoint() {
		foreach ( [
			'classes/feature-component.php',
			'classes/post-noindex.php',
			'agent-ready-settings.php',
			'markdown-manual-content.php',
			'prompt-injection-sanitizer.php',
			'components/readability/markdown-endpoint.php',
			'components/webmcp/tools/abstract-webmcp-tool.php',
			'components/webmcp/tools/read-page-content.php',
		] as $file ) {
			$this->require_native( 'elementor/modules/agents/' . $file );
		}
		$settings = Mockery::mock( \Elementor\Modules\Agents\Agent_Ready_Settings::class );
		$settings->shouldReceive( 'is_markdown_enabled' )->andReturn( true );
		$settings->shouldReceive( 'get_markdown_post_types' )->andReturn( [ 'post' ] );
		$settings->shouldReceive( 'is_post_excluded' )->andReturn( false );
		$manual = Mockery::mock( \Elementor\Modules\Agents\Markdown_Manual_Content::class );
		$manual->shouldReceive( 'has_override' )->andReturn( true );
		$manual->shouldReceive( 'get_content' )->andReturnUsing(
			static function ( $id ) {
				return get_post_field( 'post_content', $id, 'raw' );
			}
		);

		return new \Elementor\Modules\Agents\Components\Readability\Markdown_Endpoint( $settings, $manual );
	}

	/**
	 * EDD's own collection and single-object serializers must omit protected downloads.
	 */
	public function test_edd_native_product_exports(): void {
		wp_set_current_user( 0 );
		$this->require_native( 'easy-digital-downloads/includes/download-functions.php' );
		$this->require_native( 'easy-digital-downloads/includes/api/class-edd-api.php' );
		FunctionMocker::replace( 'edd_has_variable_prices', false );
		FunctionMocker::replace( 'edd_get_download_price', 0 );
		register_post_type( 'download', [ 'public' => true ] );
		[ $hidden, $public ] = $this->create_sources( 'download' );
		$subject             = $this->protect( get_permalink( $hidden ) );
		$api                 = ( new ReflectionClass( \EDD_API::class ) )->newInstanceWithoutConstructor();
		$api->user_id        = 0;
		$this->set_protected_property( $api, 'override', false );

		try {
			$collection = $api->get_products();
			self::assertSame( [ $public ], array_column( array_column( $collection['products'], 'info' ), 'id' ) );
			self::assertStringNotContainsString( 'PRIVATE-EXPORT-MARKER', wp_json_encode( $collection ) );
			self::assertEmpty( $api->get_products( [ 'product' => $hidden ] )['products'] );
			self::assertSame( $public, $api->get_products( [ 'product' => $public ] )['products'][0]['info']['id'] );

			$this->clear_resource( $subject, get_permalink( $hidden ) );
			self::assertSame( $hidden, $api->get_products( [ 'product' => $hidden ] )['products'][0]['info']['id'] );
		} finally {
			unregister_post_type( 'download' );
		}
	}

	/**
	 * GiveWP's native serializer exports metadata outside WP_Query filters.
	 */
	public function test_give_native_form_exports(): void {
		wp_set_current_user( 0 );
		foreach ( [ 'setting-functions.php', 'misc-functions.php', 'price-functions.php', 'forms/functions.php', 'formatting.php', 'api/class-give-api.php' ] as $file ) {
			$this->require_native( 'give/includes/' . $file );
		}
		FunctionMocker::replace( 'give_get_option', 'disabled' );
		FunctionMocker::replace( 'give_is_setting_enabled', false );
		FunctionMocker::replace( 'give_has_variable_prices', false );
		FunctionMocker::replace( 'give_get_form_price', 0 );
		FunctionMocker::replace( 'give_format_decimal', '0' );
		FunctionMocker::replace(
			'give_get_meta',
			static function ( $id, $key ) {
				return get_post_meta( $id, $key, true );
			}
		);
		register_post_type( 'give_forms', [ 'public' => true ] );
		[ $hidden, $public ] = $this->create_sources( 'give_forms' );
		update_post_meta( $hidden, '_give_form_content', 'PRIVATE-EXPORT-MARKER' );
		$subject      = $this->protect( get_permalink( $hidden ) );
		$api          = ( new ReflectionClass( \Give_API::class ) )->newInstanceWithoutConstructor();
		$api->user_id = 0;
		$this->set_protected_property( $api, 'override', false );

		try {
			$collection = apply_filters( 'give_api_output_data', $api->get_forms(), 'forms', $api );
			self::assertSame( [ $public ], array_column( array_column( $collection['forms'], 'info' ), 'id' ) );
			self::assertStringNotContainsString( 'PRIVATE-EXPORT-MARKER', wp_json_encode( $collection ) );
			$single = apply_filters( 'give_api_output_data', $api->get_forms( $hidden ), 'forms', $api );
			self::assertEmpty( $single['forms'] );

			$this->clear_resource( $subject, get_permalink( $hidden ) );
			$cleared = apply_filters( 'give_api_output_data', $api->get_forms( $hidden ), 'forms', $api );
			self::assertSame( $hidden, $cleared['forms'][0]['info']['id'] );
		} finally {
			unregister_post_type( 'give_forms' );
		}
	}

	/**
	 * Create a protected and a public source, using actual WordPress records.
	 *
	 * @param string $post_type Native post type.
	 * @return int[]
	 */
	private function create_sources( string $post_type ): array {
		$hidden = self::factory()->post->create(
			[
				'post_type'    => $post_type,
				'post_status'  => 'publish',
				'post_title'   => 'PRIVATE-EXPORT-MARKER',
				'post_content' => 'PRIVATE-EXPORT-MARKER',
			]
		);
		$public = self::factory()->post->create(
			[
				'post_type'   => $post_type,
				'post_status' => 'publish',
				'post_title'  => 'Public export',
			]
		);

		return [ $hidden, $public ];
	}

	/**
	 * Configure content protection without changing the native form integration toggles.
	 *
	 * @param string $rules Protected URL rules.
	 * @return ProtectContent
	 */
	private function protect( string $rules ): ProtectContent {
		update_option(
			'hcaptcha_settings',
			[
				'protect_content' => [ 'on' ],
				'protected_urls'  => $rules,
			]
		);
		hcaptcha()->init_hooks();
		$subject = new ProtectContent();
		$subject->init();

		return $subject;
	}

	/**
	 * Issue the ordinary resource clearance through the existing implementation.
	 *
	 * @param ProtectContent $subject Content protection.
	 * @param string         $scope Resource URL rule.
	 */
	private function clear_resource( ProtectContent $subject, string $scope ): void {
		$session = 'v1.' . str_repeat( 'a', 64 );
		$this->set_protected_property( $subject, 'resource_scope', $scope );
		$_COOKIE['hcaptcha_content_protection_session'] = $session;
		$_COOKIE['hcaptcha_content_protection']         = $this->set_method_accessibility( $subject, 'create_clearance' )->invoke( $subject, $session, time() );
	}

	/**
	 * Load only the native serializer and its function definitions.
	 *
	 * @param string $path Path relative to WP_PLUGIN_DIR.
	 */
	private function require_native( string $path ): void {
		$file = WP_PLUGIN_DIR . '/' . $path;
		if ( ! is_file( $file ) ) {
			$this->markTestSkipped( 'Native integration dependency is not installed.' );
		}

		require_once $file;
	}
}
