<?php
/**
 * ProductReviewTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\Blocksy;

use HCaptcha\Blocksy\ProductReview;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\WC\WooCommerceTestCase;
use HCaptcha\WP\Comment;
use ReflectionClass;
use WP_REST_Request;

/**
 * Test ProductReview class.
 *
 * @group blocksy
 */
class ProductReviewTest extends WooCommerceTestCase {

	/**
	 * Blocksy theme stylesheet.
	 *
	 * @var string
	 */
	protected static string $theme = 'blocksy';

	/**
	 * Optional incorrect usage notice raised by the live theme.
	 *
	 * @var string[]
	 */
	protected static array $plugin_optional_incorrect_usage = [ "add_theme_support( 'title-tag' )" ];

	/**
	 * Test that the live Blocksy screen manager and WooCommerce are loaded.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_live_blocksy_and_woocommerce_are_loaded(): void {
		$theme_file = wp_normalize_path( ( new ReflectionClass( 'Blocksy_Screen_Manager' ) )->getFileName() );

		self::assertTrue( is_plugin_active( static::$plugin ) );
		self::assertSame( 'blocksy', get_stylesheet() );
		self::assertStringStartsWith( wp_normalize_path( get_theme_root() . '/blocksy/' ), $theme_file );
		self::assertNotNull( blocksy_manager()->screen );
	}

	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		unset( $_POST );

		parent::tearDown();
	}

	/**
	 * Test constructor and init_hooks().
	 *
	 * @return void
	 */
	public function test_constructor_and_init_hooks(): void {
		$subject = new ProductReview();

		self::assertSame( 0, has_filter( 'comment_form_submit_field', [ $subject, 'add_hcaptcha' ] ) );
		self::assertSame( - PHP_INT_MAX, has_filter( 'preprocess_comment', [ $subject, 'verify' ] ) );
		self::assertSame( 20, has_filter( 'pre_comment_approved', [ $subject, 'pre_comment_approved' ] ) );
	}

	/**
	 * Only product comments require the product-bound challenge.
	 */
	public function test_rest_product_review(): void {
		$subject = new ProductReview();
		$product = $this->factory()->post->create( [ 'post_type' => 'product' ] );
		$request = new WP_REST_Request( 'POST', '/wp/v2/comments' );
		$review  = [ 'comment_post_ID' => $product ];
		$comment = [ 'comment_post_ID' => $this->factory()->post->create() ];
		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'subscriber' ] ) );

		self::assertSame( $comment, $subject->verify_rest_comment( $comment, $request ) );
		$error = $subject->verify_rest_comment( $review, $request );
		self::assertWPError( $error );
		self::assertSame( 'invalid_hcaptcha', $error->get_error_code() );
		self::assertSame( $error, $subject->verify_rest_comment( $error, $request ) );

		$this->prepare_verify_post( 'hcaptcha_blocksy_product_review_nonce', 'hcaptcha_blocksy_product_review' );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => HCaptcha::get_class_source( ProductReview::class ),
				'form_id' => $product,
			]
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Copy the signed test fixture into the REST request.
		$request->set_body_params( $_POST );

		self::assertSame( $review, $subject->verify_rest_comment( $review, $request ) );
	}

	/**
	 * Test add_hcaptcha() when not a product page.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_add_hcaptcha_not_product(): void {
		$page_id = wp_insert_post(
			[
				'post_title'  => 'Test Page',
				'post_status' => 'publish',
				'post_type'   => 'page',
			]
		);
		$this->go_to( get_permalink( $page_id ) );

		$submit_field = '<div class="form-submit"><button type="submit">Submit</button></div>';
		$comment_args = [];

		$subject = new ProductReview();

		$result = $subject->add_hcaptcha( $submit_field, $comment_args );

		self::assertFalse( blocksy_manager()->screen->is_product() );
		self::assertStringNotContainsString( '<h-captcha', $result );
		self::assertStringContainsString( '<button type="submit">Submit</button>', $result );
	}

	/**
	 * Test add_hcaptcha() when on a product page.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_add_hcaptcha_product(): void {
		$product_id = wp_insert_post(
			[
				'post_title'  => 'Test Product',
				'post_status' => 'publish',
				'post_type'   => 'product',
			]
		);

		$this->go_to( get_permalink( $product_id ) );

		$GLOBALS['wp_query']->queried_object    = get_post( $product_id );
		$GLOBALS['wp_query']->queried_object_id = $product_id;

		$submit_field = '<div class="form-submit"><button type="submit">Submit</button></div>';
		$comment_args = [];

		$subject = new ProductReview();

		$result = $subject->add_hcaptcha( $submit_field, $comment_args );

		self::assertTrue( blocksy_manager()->screen->is_product() );
		self::assertStringContainsString( 'h-captcha', $result );
		self::assertStringContainsString( '<button type="submit">Submit</button>', $result );
	}

	/**
	 * A product shortcode does not own the comments on the enclosing post.
	 */
	public function test_shortcode_and_post_comments(): void {
		$product = self::factory()->post->create( [ 'post_type' => 'product' ] );
		$post    = self::factory()->post->create( [ 'post_content' => '[product_page id="' . $product . '"]' ] );

		$this->go_to( get_permalink( $post ) );

		$review        = new ProductReview();
		$submit        = '<button>Submit</button>';
		$post_field    = $submit . get_comment_id_fields( $post );
		$product_field = $submit . get_comment_id_fields( $product );

		self::assertStringNotContainsString( '<h-captcha', $review->add_hcaptcha( $post_field, [] ) );

		hcaptcha()->settings()->set( 'wp_status', [ 'comment' ] );

		$comment = new Comment();
		$this->set_protected_property( hcaptcha(), 'loaded_classes', [ Comment::class => $comment ] );

		$html = apply_filters( 'comment_form_submit_field', $product_field, [] );
		self::assertSame( 1, substr_count( $html, '<h-captcha' ) );
		self::assertStringContainsString( 'name="hcaptcha_blocksy_product_review_nonce"', $html );

		$html = apply_filters( 'comment_form_submit_field', $post_field, [] );
		self::assertSame( 1, substr_count( $html, '<h-captcha' ) );
		self::assertStringContainsString( 'name="hcaptcha_comment_nonce"', $html );
		self::assertStringNotContainsString( 'name="hcaptcha_blocksy_product_review_nonce"', $html );
	}

	/**
	 * Test print_inline_styles().
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	public function test_print_inline_styles(): void {
		$subject = new ProductReview();

		ob_start();

		$subject->print_inline_styles();

		$output = ob_get_clean();

		self::assertStringContainsString( '.ct-product-waitlist-form input[type="email"]', $output );
		self::assertStringContainsString( '.ct-product-waitlist-form h-captcha', $output );
		self::assertStringContainsString( '.ct-product-waitlist-form button', $output );
	}
}
