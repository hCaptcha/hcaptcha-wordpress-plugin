<?php
/**
 * Customer Reviews for WooCommerce - Review Form class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\CustomerReviews;

use HCaptcha\Abstracts\CommentBase;
use HCaptcha\Blocksy\ProductReview;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use HCaptcha\WP\Comment;
use WP_Error;
use WP_REST_Request;

/**
 * Class Review.
 */
class Review extends Base {

	/**
	 * Review form identity.
	 */
	protected const FORM_ID = 'review';

	/**
	 * Template name.
	 */
	protected const WC_TEMPLATE_NAME = 'cr-review-form.php';

	/**
	 * 'After template part' action.
	 * Gets the output buffer after the template part and adds hCaptcha.
	 *
	 * @param string $template_name Template name.
	 * @param string $template_path Template path.
	 * @param string $located       Located.
	 * @param array  $template_args Arguments.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_captcha( string $template_name, string $template_path, string $located, array $template_args ): void {
		if ( self::WC_TEMPLATE_NAME !== $template_name ) {
			return;
		}

		$template = ob_get_clean();

		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_expected_id(),
		];

		// Find the $search string and insert hCaptcha before it.
		$search   = '#<div class="cr-review-form-buttons">#';
		$template = preg_replace_callback(
			$search,
			static function ( array $m ) use ( $args ) {
				return (
					"\n" . '<div class="cr-review-form-item">' .
					HCaptcha::form( $args ) .
					"\n" . '</div>' .
					$m[0]
				);
			},
			$template
		);

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $template;

		$this->form_shown = true;
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	protected function init_hooks(): void {
		parent::init_hooks();

		add_action( 'wp_ajax_cr_submit_review', [ $this, 'verify' ], 0 );
		add_action( 'wp_ajax_nopriv_cr_submit_review', [ $this, 'verify' ], 0 );
		add_filter( 'ivole_custom_fields_attachment2', [ $this, 'add_upload_challenge' ] );
		add_filter( 'woocommerce_product_review_comment_form_args', [ $this, 'protect_classic_form' ], 20 );
		// The priority must be lower than in the HCaptcha\WP\Comment class.
		add_filter( 'comment_form_submit_field', [ $this, 'add_classic_captcha' ], 5, 2 );
		add_filter( 'pre_comment_approved', [ $this, 'verify_classic_review' ], 20, 2 );
		add_filter( 'rest_preprocess_comment', [ $this, 'verify_rest_review' ], 10, 2 );
		foreach ( [ 'cr_upload_media', 'cr_upload_local_images_frontend' ] as $action ) {
			add_action( 'wp_ajax_' . $action, [ $this, 'verify_upload' ], 0 );
			add_action( 'wp_ajax_nopriv_' . $action, [ $this, 'verify_upload' ], 0 );
		}
	}

	/**
	 * Include a challenge on standard WooCommerce reviews even when uploads are disabled.
	 *
	 * @param array|mixed $args Standard review form arguments.
	 *
	 * @return array
	 */
	public function protect_classic_form( $args ): array {
		$args  = (array) $args;
		$field = (string) ( $args['comment_field'] ?? '' );
		if ( false === strpos( $field, self::NONCE ) ) {
			$args['comment_field'] = $this->add_upload_challenge( $field );
		}

		return $args;
	}

	/**
	 * Include a challenge on a standard review form that a theme shows without the filter of WooCommerce.
	 *
	 * @param string|mixed $submit_field Submit field of the comment form.
	 * @param array|mixed  $args         Arguments of the comment form.
	 *
	 * @return string
	 */
	public function add_classic_captcha( $submit_field, $args = [] ): string {
		$submit_field = (string) $submit_field;
		$args         = (array) $args;
		$field        = (string) ( $args['comment_field'] ?? '' );

		if (
			false !== strpos( $field, self::NONCE ) ||
			'product' !== get_post_type( CommentBase::get_comment_post_id( $submit_field ) )
		) {
			return $submit_field;
		}

		return $this->add_upload_challenge( '' ) . $submit_field;
	}

	/**
	 * Preserve CAPTCHA coverage on the native comment route when Customer Reviews masks its provider.
	 *
	 * @param int|string|WP_Error $approved Approval status.
	 * @param array               $comment  Comment data.
	 *
	 * @return int|string|WP_Error
	 */
	public function verify_classic_review( $approved, array $comment ) {
		// WooCommerce may set DOING_AJAX even when WordPress is processing the comment script.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Compare the script path only.
		$script = $_SERVER['SCRIPT_FILENAME'] ?? '';
		if (
			is_wp_error( $approved ) || $this->comment_verifier() ||
			( ! Request::is_frontend() && wp_basename( $script ) !== 'wp-comments-post.php' ) ||
			empty( $comment['comment_post_ID'] ) || 'product' !== get_post_type( $comment['comment_post_ID'] )
		) {
			return $approved;
		}

		$error = API::verify_post(
			self::NONCE,
			self::ACTION,
			$this->get_expected_id(),
			EntryData::with_emails( [], [ wp_unslash( $comment['comment_author_email'] ?? '' ) ] )
		);

		return null === $error ? $approved : new WP_Error( 'invalid_hcaptcha', $error, 400 );
	}

	/**
	 * Protect product reviews sent via the WordPress REST API.
	 *
	 * @param array|WP_Error|mixed $prepared_comment Prepared comment or an earlier error.
	 * @param WP_REST_Request      $request          REST request.
	 *
	 * @return array|WP_Error|mixed
	 */
	public function verify_rest_review( $prepared_comment, WP_REST_Request $request ) {
		$post_id = is_array( $prepared_comment ) ? (int) ( $prepared_comment['comment_post_ID'] ?? 0 ) : 0;

		if ( ! $post_id || 'product' !== get_post_type( $post_id ) || hcaptcha()->get( ProductReview::class ) ) {
			return $prepared_comment;
		}

		return CommentBase::verify_rest_form(
			$prepared_comment,
			$request,
			[
				'nonce_name'   => self::NONCE,
				'nonce_action' => self::ACTION,
				'expected_id'  => $this->get_expected_id(),
			]
		);
	}

	/**
	 * Reuse the product comment challenge when another integration already supplies it.
	 *
	 * @param string|mixed $fields Native attachment controls.
	 *
	 * @return string
	 */
	public function add_upload_challenge( $fields ): string {
		$this->form_shown = true;
		if ( $this->comment_verifier() ) {
			return (string) $fields;
		}

		return $fields . HCaptcha::form(
			[
				'action' => self::ACTION,
				'name'   => self::NONCE,
				'id'     => $this->get_expected_id(),
				'auto'   => false,
				'ajax'   => false,
			]
		);
	}

	/**
	 * Get the integration that renders a standard product review widget.
	 *
	 * @return string
	 */
	private function comment_verifier(): string {
		if ( hcaptcha()->get( ProductReview::class ) ) {
			return ProductReview::class;
		}

		return hcaptcha()->get( Comment::class ) && hcaptcha()->settings()->is( 'wp_status', 'comment' ) ? Comment::class : '';
	}

	/**
	 * Verify each file before Customer Reviews creates its temporary attachment and upload key.
	 */
	public function verify_upload(): void {
		$classic  = doing_action( 'wp_ajax_cr_upload_local_images_frontend' ) || doing_action( 'wp_ajax_nopriv_cr_upload_local_images_frontend' );
		$verifier = $classic ? $this->comment_verifier() : '';
		$id       = $this->get_expected_id();
		$action   = self::ACTION;
		$nonce    = self::NONCE;

		if ( $verifier ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- API::verify_upload() checks this widget's nonce.
			$product = isset( $_POST['cr_postid'] ) ? absint( $_POST['cr_postid'] ) : 0;
			$id      = [
				'source'  => HCaptcha::get_class_source( $verifier ),
				'form_id' => $product,
			];
			$action  = ProductReview::class === $verifier ? 'hcaptcha_blocksy_product_review' : 'hcaptcha_comment';
			$nonce   = $action . '_nonce';
		}

		$error = API::verify_upload( $nonce, $action, $id );
		if ( null !== $error ) {
			wp_send_json(
				[
					'code'    => 504,
					'message' => $error,
				]
			);
		}
	}
}
