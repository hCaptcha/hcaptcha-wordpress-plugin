<?php
/**
 * Product Review class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Blocksy;

use HCaptcha\Abstracts\CommentBase;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\WP\Comment;
use WP_Error;
use WP_REST_Request;

/**
 * Class Product Review.
 */
class ProductReview extends CommentBase {

	/**
	 * Nonce action.
	 */
	protected const ACTION = 'hcaptcha_blocksy_product_review';

	/**
	 * Nonce name.
	 */
	protected const NONCE = 'hcaptcha_blocksy_product_review_nonce';

	/**
	 * Class constructor.
	 */
	public function __construct() {
		$this->init_hooks();
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	protected function init_hooks(): void {
		// The priority must be lower than in the HCaptcha\WP\Comment class to handle reviews first.
		add_filter( 'comment_form_submit_field', [ $this, 'add_hcaptcha' ], 0, 2 );
		add_filter( 'rest_preprocess_comment', [ $this, 'verify_rest_comment' ], 10, 2 );

		parent::init_hooks();
	}

	/**
	 * Protect product comments when the general WordPress comment verifier is absent.
	 *
	 * @param array|WP_Error  $prepared_comment Prepared comment or an earlier error.
	 * @param WP_REST_Request $request          REST request.
	 *
	 * @return array|WP_Error
	 */
	public function verify_rest_comment( $prepared_comment, WP_REST_Request $request ) {
		$comment = hcaptcha()->get( Comment::class );
		if ( $comment && false !== has_filter( 'rest_preprocess_comment', [ $comment, 'verify_rest_comment' ] ) ) {
			return $prepared_comment;
		}

		if ( ! is_array( $prepared_comment ) || empty( $prepared_comment['comment_post_ID'] ) || 'product' !== get_post_type( $prepared_comment['comment_post_ID'] ) ) {
			return $prepared_comment;
		}

		return parent::verify_rest_comment( $prepared_comment, $request );
	}

	/**
	 * Add hCaptcha.
	 *
	 * @param string|mixed $submit_field HTML markup for the 'submit' field.
	 * @param array        $comment_args Arguments passed to comment_form().
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_hcaptcha( $submit_field, array $comment_args ): string {
		$submit_field = (string) $submit_field;

		$this->form_id        = self::get_comment_post_id( $submit_field );
		$this->hcaptcha_shown = 'product' === get_post_type( $this->form_id );

		if ( ! $this->hcaptcha_shown ) {
			$comment = hcaptcha()->get( Comment::class );

			// The WordPress form already includes signatures for both integrations.
			if ( $comment && false !== has_filter( 'comment_form_submit_field', [ $comment, 'add_captcha' ] ) ) {
				return $submit_field;
			}

			return $this->get_signature() . $submit_field;
		}

		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'sign'   => self::SIGNATURE_GROUP,
			'id'     => [
				'source'  => HCaptcha::get_class_source( __CLASS__ ),
				'form_id' => $this->form_id,
			],
		];

		$search  = '<button';
		$replace = HCaptcha::form( $args ) . $search;

		return str_replace( $search, $replace, $submit_field );
	}

	/**
	 * Print inline styles.
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	public function print_inline_styles(): void {
		/* language=CSS */
		$css = '
	.ct-product-waitlist-form input[type="email"] {
		grid-row: 1;
	}

	.ct-product-waitlist-form h-captcha {
		grid-row: 2;
		margin-bottom: 0;
	}

	.ct-product-waitlist-form button {
		grid-row: 3;
	}
';

		HCaptcha::css_display( $css );
	}
}
