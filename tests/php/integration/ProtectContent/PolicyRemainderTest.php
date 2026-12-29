<?php
/**
 * PolicyRemainderTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\ProtectContent;

use HCaptcha\ProtectContent\ProtectContent;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use WP_REST_Request;

/** Test native content serializers and visibility-index invalidation. */
class PolicyRemainderTest extends HCaptchaWPTestCase {
	/** Recreate REST routes after each test registers its native post type. */
	public function setUp(): void {
		parent::setUp();
		$GLOBALS['wp_rest_server'] = null;
	}

	/** Restore optional post types, visitor clearance and REST route state. */
	public function tearDown(): void {
		if ( post_type_exists( 'hcap_policy_asset' ) ) {
			unregister_post_type( 'hcap_policy_asset' );
		}
		unset( $_COOKIE['hcaptcha_content_protection_session'], $_COOKIE['hcaptcha_content_protection'] );
		parent::tearDown();
		$GLOBALS['wp_rest_server'] = null;
	}

	/** A changed CPT rewrite must stop using visibility metadata for the previous address. */
	public function test_cpt_rewrite_invalidates_visibility(): void {
		$this->set_permalink_structure( '/%postname%/' );
		register_post_type(
			'hcap_policy_asset',
			[
				'public'       => true,
				'show_in_rest' => true,
				'rewrite'      => [ 'slug' => 'public' ],
			]
		);
		$id      = self::factory()->post->create(
			[
				'post_type'   => 'hcap_policy_asset',
				'post_status' => 'publish',
				'post_name'   => 'asset',
			]
		);
		$subject = $this->protection( '/private/' );
		$subject->init_index();
		$subject->build_index();
		self::assertFalse( $subject->is_hidden_object( get_post( $id ) ) );
		$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/search';
		$search                 = static function (): array {
			$request = new WP_REST_Request( 'GET', '/wp/v2/search' );
			$request->set_param( 'type', 'post' );
			$request->set_param( 'subtype', 'hcap_policy_asset' );
			return rest_do_request( $request )->get_data();
		};
		self::assertContains( $id, wp_list_pluck( $search(), 'id' ) );
		unregister_post_type( 'hcap_policy_asset' );
		register_post_type(
			'hcap_policy_asset',
			[
				'public'       => true,
				'show_in_rest' => true,
				'rewrite'      => [ 'slug' => 'private' ],
			]
		);
		self::assertStringContainsString( '/private/', get_permalink( $id ) );
		self::assertTrue( $subject->is_hidden_object( get_post( $id ) ) );
		self::assertNotContains( $id, wp_list_pluck( $search(), 'id' ) );
		self::assertNotFalse( wp_next_scheduled( 'hcap_index_protected_content' ) );
		$subject->build_index();
		self::assertNotContains( $id, wp_list_pluck( $search(), 'id' ) );
		self::assertArrayHasKey( 'hcap_rest_collection', $subject->protect_rest_query( [ 'post_type' => 'hcap_policy_asset' ], new WP_REST_Request( 'GET', '/wp/v2/search' ) ) );
		unregister_post_type( 'hcap_policy_asset' );
	}

	/**
	 * Native front-page and fallback-category changes also move a previously indexed resource.
	 *
	 * @param string $change Native option change.
	 * @dataProvider dp_address_changes
	 */
	public function test_native_address_option_change( string $change ): void {
		$this->set_permalink_structure( '/%category%/%postname%/' );
		$id = self::factory()->post->create(
			[
				'post_type'   => 'front' === $change ? 'page' : 'post',
				'post_status' => 'publish',
				'post_name'   => 'address-change',
			]
		);
		wp_set_post_terms( $id, [], 'category' );
		$rules   = 'front' === $change ? home_url( '/' ) . '$' : '/private-category/';
		$subject = $this->protection( $rules );
		$subject->init_index();
		$subject->build_index();
		self::assertFalse( $subject->is_hidden_object( get_post( $id ) ) );
		if ( 'front' === $change ) {
			update_option( 'page_on_front', $id );
			update_option( 'show_on_front', 'page' );
			self::assertSame( home_url( '/' ), get_permalink( $id ) );
		} else {
			$category = self::factory()->category->create( [ 'slug' => 'private-category' ] );
			update_option( 'default_category', $category );
			self::assertStringContainsString( '/private-category/', get_permalink( $id ) );
		}
		self::assertTrue( $subject->is_hidden_object( get_post( $id ) ) );
		$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/search';
		$request                = new WP_REST_Request( 'GET', '/wp/v2/search' );
		$request->set_param( 'type', 'post' );
		$request->set_param( 'subtype', 'front' === $change ? 'page' : 'post' );
		self::assertNotContains( $id, wp_list_pluck( rest_do_request( $request )->get_data(), 'id' ) );
		$subject->build_index();
		self::assertNotContains( $id, wp_list_pluck( rest_do_request( $request )->get_data(), 'id' ) );
		$this->clear_resource( $subject, $rules );
		self::assertContains( $id, wp_list_pluck( rest_do_request( $request )->get_data(), 'id' ) );
		unset( $_COOKIE['hcaptcha_content_protection_session'], $_COOKIE['hcaptcha_content_protection'] );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		self::assertContains( $id, wp_list_pluck( rest_do_request( $request )->get_data(), 'id' ) );
	}

	/** Native address changes independent of permalink_structure. */
	public function dp_address_changes(): array {
		return [ [ 'front' ], [ 'category' ] ];
	}

	/** A native navigation REST read must not serialize a saved protected label or URL. */
	public function test_native_rest_navigation(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$hidden                 = self::factory()->post->create(
			[
				'post_type'   => 'page',
				'post_name'   => 'private-page',
				'post_title'  => 'PRIVATE-NAVPAGE-TITLE',
				'post_status' => 'publish',
			]
		);
		$block                  = [
			'blockName'    => 'core/navigation-link',
			'attrs'        => [
				'label' => 'protected-navigation-marker',
				'kind'  => 'post-type',
				'type'  => 'page',
				'id'    => $hidden,
				'url'   => get_permalink( $hidden ),
			],
			'innerBlocks'  => [],
			'innerHTML'    => '',
			'innerContent' => [],
		];
		$external               = $block;
		$external['attrs']      = [
			'label' => 'PUBLIC-EXTERNAL-LINK',
			'kind'  => 'custom',
			'url'   => 'https://other.example.org/',
		];
		$custom                 = $block;
		$custom['attrs']        = [
			'label' => 'protected-custom-link',
			'kind'  => 'custom',
			'url'   => get_permalink( $hidden ),
		];
		$markup                 = serialize_block(
			[
				'blockName'    => 'core/navigation-submenu',
				'attrs'        => [
					'label' => 'PUBLIC-SUBMENU',
					'kind'  => 'custom',
					'url'   => 'https://other.example.org/',
				],
				'innerBlocks'  => [ $block, $external, $custom ],
				'innerHTML'    => '',
				'innerContent' => [ null, null, null ],
			]
		);
		$markup                .= '<!-- wp:page-list /-->';
		$navigation             = self::factory()->post->create(
			[
				'post_type'    => 'wp_navigation',
				'post_status'  => 'publish',
				'post_content' => $markup,
			]
		);
		$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/navigation/' . $navigation;
		$subject                = $this->protection( '/private-page/' );
		$response               = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/navigation/' . $navigation ) );
		self::assertSame( 200, $response->get_status() );
		self::assertStringNotContainsString( 'protected-navigation-marker', wp_json_encode( $response->get_data() ) );
		self::assertStringNotContainsString( 'protected-custom-link', wp_json_encode( $response->get_data() ) );
		self::assertStringNotContainsString( 'PRIVATE-NAVPAGE-TITLE', wp_json_encode( $response->get_data() ) );
		self::assertStringContainsString( 'PUBLIC-EXTERNAL-LINK', wp_json_encode( $response->get_data() ) );
		self::assertStringContainsString( 'PUBLIC-SUBMENU', wp_json_encode( $response->get_data() ) );
		$this->clear_resource( $subject, '/private-page/' );
		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/navigation/' . $navigation ) );
		self::assertStringContainsString( 'protected-navigation-marker', wp_json_encode( $response->get_data() ) );
		unset( $_COOKIE['hcaptcha_content_protection_session'], $_COOKIE['hcaptcha_content_protection'] );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$request = new WP_REST_Request( 'GET', '/wp/v2/navigation/' . $navigation );
		$request->set_param( 'context', 'edit' );
		$response = rest_do_request( $request );
		self::assertStringContainsString( 'protected-navigation-marker', $response->get_data()['content']['raw'] );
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
	 * Configure the same protection used by native frontend and REST hooks.
	 *
	 * @param string $rules Protected URL rules.
	 */
	private function protection( string $rules ): ProtectContent {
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
		$subject->init_rest_hooks();
		return $subject;
	}
}
