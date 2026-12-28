<?php
/**
 * Store API product protection tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Integration\WC;

use Automattic\WooCommerce\StoreApi\RoutesController;
use Automattic\WooCommerce\StoreApi\StoreApi;
use HCaptcha\ProtectContent\ProtectContent;
use WP_REST_Request;

/** Verify the registered Store API routes with native WooCommerce product responses. */
class StoreApiProductsTest extends WooCommerceTestCase {

	/** Check both namespaces and both item selectors, including a real editor request. */
	public function test_protected_product(): void {
		// WordPress resets action counts between tests while the product types remain registered.
		foreach ( [ 'woocommerce_after_register_taxonomy', 'woocommerce_after_register_post_type' ] as $hook ) {
			if ( ! did_action( $hook ) ) {
				do_action( $hook );
			}
		}

		$id = $this->factory()->post->create(
			[
				'post_type'    => 'product',
				'post_status'  => 'publish',
				'post_name'    => 'protected-product',
				'post_content' => 'Private product description',
				'post_excerpt' => 'Private short description',
			]
		);
		self::assertInstanceOf( \WC_Product::class, wc_get_product( $id ) );

		hcaptcha()->settings()->set( 'protect_content', [ 'on' ] );
		hcaptcha()->settings()->set( 'protected_urls', get_permalink( $id ) );
		$subject = new ProtectContent();
		$subject->init();
		$subject->build_index();

		$previous = $GLOBALS['wp_rest_server'] ?? null;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate the REST registry.
		$GLOBALS['wp_rest_server'] = null;

		try {
			$server = rest_get_server();
			StoreApi::container()->get( RoutesController::class )->register_all_routes();
			wp_set_current_user( 0 );
			foreach ( [ '/wc/store/v1/products/' . $id, '/wc/store/products/protected-product' ] as $route ) {
				$response = $server->dispatch( new WP_REST_Request( 'GET', $route ) );
				self::assertSame( 403, $response->get_status() );
				self::assertSame( 'hcaptcha_content_protected', $response->get_data()['code'] );
			}

			$collection = new WP_REST_Request( 'GET', '/wc/store/v1/products' );
			$collection->set_param( 'include', [ $id ] );
			$response = $server->dispatch( $collection );
			self::assertSame( 200, $response->get_status() );
			self::assertSame( [], $response->get_data() );

			// Read the same product getters used by cart items and cross-sells during REST dispatch.
			$read_descriptions = static function () use ( $id ) {
				$product = wc_get_product( $id );

				return [ $product->get_description(), $product->get_short_description(), $product->get_description( 'edit' ) ];
			};
			add_filter( 'rest_dispatch_request', $read_descriptions, 9 );
			$cart = $server->dispatch( new WP_REST_Request( 'GET', '/wc/store/v1/cart' ) );
			remove_filter( 'rest_dispatch_request', $read_descriptions, 9 );

			self::assertSame( [ '', '', 'Private product description' ], $cart->get_data() );

			// The isolated WooCommerce bootstrap does not install product roles.
			$editor = wp_set_current_user( $this->factory()->user->create() );
			$caps   = get_post_type_object( 'product' )->cap;
			$editor->add_cap( $caps->edit_posts );
			$editor->add_cap( $caps->edit_others_posts );
			$editor->add_cap( $caps->edit_published_posts );
			self::assertTrue( current_user_can( 'edit_post', $id ) );
			$response = $server->dispatch( new WP_REST_Request( 'GET', $route ) );
			self::assertSame( 200, $response->get_status() );
			self::assertStringContainsString( 'Private product description', $response->get_data()['description'] );
			$response = $server->dispatch( $collection );
			self::assertSame( [ $id ], wp_list_pluck( $response->get_data(), 'id' ) );
		} finally {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the REST registry.
			$GLOBALS['wp_rest_server'] = $previous;
		}
	}
}
