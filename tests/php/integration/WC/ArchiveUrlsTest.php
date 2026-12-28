<?php
/**
 * ArchiveUrlsTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\WC;

use HCaptcha\ProtectContent\ArchiveUrls;
use WP_Query;

/**
 * Test addresses of WooCommerce archives for the content protection.
 *
 * @group woocommerce
 * @group protect-content
 */
class ArchiveUrlsTest extends WooCommerceTestCase {

	/**
	 * The archive of products is the shop page.
	 */
	public function test_shop_page(): void {
		$shop_id = self::factory()->post->create( [ 'post_type' => 'page' ] );

		update_option( 'woocommerce_shop_page_id', $shop_id );

		$shop = [ get_permalink( $shop_id ) ];

		self::assertContains( $shop, ( new ArchiveUrls( new WP_Query( [ 'post_type' => 'product' ] ) ) )->get() );

		// WooCommerce changes the query when the shop is the front page. The request does not have the post type.
		$query                       = new WP_Query();
		$query->is_post_type_archive = true;

		$query->set( 'post_type', 'product' );

		self::assertContains( $shop, ( new ArchiveUrls( $query ) )->get() );
	}
}
