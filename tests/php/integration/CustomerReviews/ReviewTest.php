<?php
/**
 * ReviewTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\CustomerReviews;

use HCaptcha\CustomerReviews\Review;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use HCaptcha\WP\Comment;
use WP_REST_Request;

/**
 * Test Review class.
 *
 * @group customer-reviews
 * @group customer-reviews-review
 */
class ReviewTest extends HCaptchaWPTestCase {

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		hcaptcha()->settings()->set( 'honeypot', 'on' );
		hcaptcha()->settings()->set( 'set_min_submit_time', 'on' );
		hcaptcha()->settings()->set( 'customer_reviews_status', 'review' );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
	}

	/**
	 * Test the review form contains honeypot fields.
	 *
	 * @return void
	 */
	public function test_add_captcha(): void {
		$template = '<form id="review_form"><div class="cr-review-form-buttons"></div></form>';
		$subject  = new Review();

		ob_start();
		$subject->before_template_part( 'cr-review-form.php', '', '', [] );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Test fixture.
		echo $template;

		$subject->add_captcha( 'cr-review-form.php', '', '', [] );
		$output = (string) ob_get_clean();
		$id     = [
			'source'  => [ 'customer-reviews-woocommerce/ivole.php' ],
			'form_id' => 'review',
		];

		self::assertStringContainsString( 'h-captcha', $output );
		self::assertStringContainsString( HCaptcha::widget_id_value( $id ), $output );
		self::assertStringContainsString( 'name="hcap_hp_test"', $output );
		self::assertStringContainsString( 'name="hcap_hp_sig"', $output );
	}

	/**
	 * Ignore templates other than the Customer Reviews form.
	 */
	public function test_add_captcha_ignores_other_templates(): void {
		ob_start();
		( new Review() )->add_captcha( 'other-template.php', '', '', [] );

		self::assertSame( '', ob_get_clean() );
	}

	/**
	 * Standard product reviews remain protected without the enhanced form or native provider.
	 */
	public function test_classic_product_review(): void {
		$subject = new Review();
		$args    = $subject->protect_classic_form( [ 'comment_field' => '<textarea></textarea>' ] );
		self::assertStringContainsString( 'hcaptcha_customer_reviews_nonce', $args['comment_field'] );
		self::assertSame( $args, $subject->protect_classic_form( $args ) );

		$comment = [ 'comment_post_ID' => $this->factory()->post->create() ];
		self::assertSame( 1, $subject->verify_classic_review( 1, $comment ) );
		$comment = [ 'comment_post_ID' => $this->factory()->post->create( [ 'post_type' => 'product' ] ) ];
		self::assertWPError( $subject->verify_classic_review( 1, $comment ) );

		$this->prepare_verify_post( 'hcaptcha_customer_reviews_nonce', 'hcaptcha_customer_reviews' );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'customer-reviews-woocommerce/ivole.php' ],
				'form_id' => 'review',
			]
		);
		self::assertSame( 0, $subject->verify_classic_review( 0, $comment ) );
	}

	/**
	 * The standard review form has one widget in any theme.
	 *
	 * @param string $post_type  Post type.
	 * @param bool   $wc_filter  Whether the theme applies the filter of WooCommerce.
	 * @param bool   $wp_comment Whether WordPress comments are protected.
	 * @param string $nonce      Nonce of the expected widget, empty when the form needs no widget.
	 *
	 * @dataProvider dp_test_classic_form_in_theme
	 */
	public function test_classic_form_in_theme( string $post_type, bool $wc_filter, bool $wp_comment, string $nonce ): void {
		$post_id = $this->factory()->post->create(
			[
				'post_type'      => $post_type,
				'comment_status' => 'open',
			]
		);
		$classes = $this->get_protected_property( hcaptcha(), 'loaded_classes' );
		$args    = [ 'comment_field' => '<textarea name="comment"></textarea>' ];

		hcaptcha()->settings()->set( 'wp_status', $wp_comment ? [ 'comment' ] : [] );
		unset( $classes[ Comment::class ] );

		if ( $wp_comment ) {
			$classes[ Comment::class ] = new Comment();
		}

		$this->set_protected_property( hcaptcha(), 'loaded_classes', $classes );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );

		new Review();

		if ( $wc_filter ) {
			$args = apply_filters( 'woocommerce_product_review_comment_form_args', $args );
		}

		ob_start();
		comment_form( $args, $post_id );
		$form = ob_get_clean();

		self::assertSame( $nonce ? 1 : 0, substr_count( $form, '<h-captcha' ) );
		self::assertSame( $nonce ? 1 : 0, substr_count( $form, 'name="hcaptcha-widget-id"' ) );

		if ( $nonce ) {
			self::assertStringContainsString( 'name="' . $nonce . '"', $form );
		}
	}

	/**
	 * The standard review form works when the class for WordPress comments is loaded only for Divi comments.
	 *
	 * @param bool $wc_filter Whether the theme applies the filter of WooCommerce.
	 * @param bool $is_divi   Whether it is the form of the Divi Comments module.
	 *
	 * @dataProvider dp_test_classic_form_with_divi_comments
	 */
	public function test_classic_form_with_divi_comments( bool $wc_filter, bool $is_divi ): void {
		$post_id = $this->factory()->post->create(
			[
				'post_type'      => 'product',
				'comment_status' => 'open',
			]
		);
		$classes = $this->get_protected_property( hcaptcha(), 'loaded_classes' );
		$args    = [ 'comment_field' => '<textarea name="comment"></textarea>' ];

		if ( $is_divi ) {
			$args['id_submit'] = 'et_pb_submit';
		}

		$this->set_protected_property( hcaptcha(), 'loaded_classes', [ Comment::class => new Comment() ] + $classes );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );

		new Review();

		if ( $wc_filter ) {
			$args = apply_filters( 'woocommerce_product_review_comment_form_args', $args );
		}

		ob_start();
		comment_form( $args, $post_id );
		$form = ob_get_clean();

		self::assertSame( 1, substr_count( $form, '<h-captcha' ) );
		self::assertSame( 1, substr_count( $form, 'name="hcaptcha-widget-id"' ) );

		preg_match_all( '/<input[^>]+?name=["\'](hcaptcha[^"\']+)["\'][^>]+?value=["\']([^"\']*)["\']/', $form, $fields );

		$_POST   = array_combine( $fields[1], $fields[2] );
		$comment = [
			'comment_post_ID'      => $post_id,
			'comment_author'       => 'Author',
			'comment_author_email' => 'author@example.com',
			'comment_author_url'   => '',
			'comment_content'      => 'Some review',
			'comment_type'         => 'review',
			'user_id'              => 0,
		];

		self::assertWPError( wp_new_comment( $comment, true ) );

		hcaptcha()->has_result = false;
		$this->prepare_verify_request( 'some response' );

		// Notifications look up the domain of the visitor.
		add_filter( 'notify_moderator', '__return_false' );
		add_filter( 'notify_post_author', '__return_false' );

		self::assertIsInt( wp_new_comment( $comment, true ) );

		$this->set_protected_property( hcaptcha(), 'loaded_classes', $classes );
	}

	/**
	 * Data provider for test_classic_form_with_divi_comments().
	 *
	 * @return array
	 */
	public function dp_test_classic_form_with_divi_comments(): array {
		return [
			'with the filter'                  => [ true, false ],
			'without the filter'               => [ false, false ],
			'form of the Divi Comments module' => [ false, true ],
		];
	}

	/**
	 * Data provider for test_classic_form_in_theme().
	 *
	 * @return array
	 */
	public function dp_test_classic_form_in_theme(): array {
		$review  = 'hcaptcha_customer_reviews_nonce';
		$comment = 'hcaptcha_comment_nonce';

		return [
			'with the filter'                       => [ 'product', true, false, $review ],
			'without the filter'                    => [ 'product', false, false, $review ],
			'protected comments'                    => [ 'product', true, true, $comment ],
			'protected comments without the filter' => [ 'product', false, true, $comment ],
			'post'                                  => [ 'post', false, false, '' ],
		];
	}

	/**
	 * Product reviews sent via REST require the same proof.
	 */
	public function test_rest_product_review(): void {
		new Review();
		wp_set_current_user( $this->factory()->user->create() );

		$comment = [ 'comment_post_ID' => $this->factory()->post->create() ];
		$review  = [ 'comment_post_ID' => $this->factory()->post->create( [ 'post_type' => 'product' ] ) ];
		$request = new WP_REST_Request( 'POST', '/wp/v2/comments' );

		self::assertSame( $comment, apply_filters( 'rest_preprocess_comment', $comment, $request ) );
		self::assertSame( [], apply_filters( 'rest_preprocess_comment', [], $request ) );

		$error = apply_filters( 'rest_preprocess_comment', $review, $request );

		self::assertWPError( $error );
		self::assertSame( 'invalid_hcaptcha', $error->get_error_code() );
		self::assertSame( 400, $error->get_error_data()['status'] );

		$this->prepare_verify_post( 'hcaptcha_customer_reviews_nonce', 'hcaptcha_customer_reviews' );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'customer-reviews-woocommerce/ivole.php' ],
				'form_id' => 'review',
			]
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$request->set_body_params( $_POST );

		$_POST = [];

		self::assertSame( $review, apply_filters( 'rest_preprocess_comment', $review, $request ) );

		// Moderators can reply from applications.
		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'editor' ] ) );
		$request->set_body_params( [] );
		hcaptcha()->has_result = false;

		self::assertSame( $review, apply_filters( 'rest_preprocess_comment', $review, $request ) );
	}

	/**
	 * A widget ID alone is insufficient for either native media upload.
	 */
	public function test_media_upload_verification(): void {
		$subject = new Review();
		$id      = [
			'source'  => [ 'customer-reviews-woocommerce/ivole.php' ],
			'form_id' => 'review',
		];
		$widget  = HCaptcha::widget_id_value( $id );
		self::assertStringContainsString( $widget, $subject->add_upload_challenge( '<input type="file">' ) );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $widget;
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function () {};
			}
		);
		foreach ( [ 'cr_upload_media', 'cr_upload_local_images_frontend' ] as $action ) {
			foreach ( [ 'wp_ajax_', 'wp_ajax_nopriv_' ] as $prefix ) {
				self::assertSame( 0, has_action( $prefix . $action, [ $subject, 'verify_upload' ] ) );
			}
			ob_start();
			$subject->verify_upload();
			$rejected = json_decode( (string) ob_get_clean(), true );
			self::assertSame( 504, $rejected['code'] );
		}

		$this->prepare_verify_post( 'hcaptcha_customer_reviews_nonce', 'hcaptcha_customer_reviews' );
		ob_start();
		$subject->verify_upload();
		self::assertSame( '', ob_get_clean() );
	}

	/**
	 * Test filled honeypot blocks review processing.
	 *
	 * @return void
	 */
	public function test_filled_honeypot_is_rejected(): void {
		$this->prepare_verify_post( 'hcaptcha_customer_reviews_nonce', 'hcaptcha_customer_reviews' );

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'customer-reviews-woocommerce/ivole.php' ],
				'form_id' => 'review',
			]
		);
		$_POST['hcap_hp_test']                 = 'bot';

		$die_arr = [];

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		ob_start();
		( new Review() )->verify();
		$output = (string) ob_get_clean();

		self::assertSame(
			'{"code":1,"description":"Anti-spam check failed.","button":"Try again"}',
			$output
		);
		self::assertSame( [ '', '', [ 'response' => null ] ], $die_arr );
	}
}
