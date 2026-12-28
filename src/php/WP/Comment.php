<?php
/**
 * The 'Comment' class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\WP;

use HCaptcha\Abstracts\CommentBase;
use HCaptcha\Blocksy\ProductReview;
use HCaptcha\Divi\Comment as DiviComment;
use HCaptcha\Helpers\HCaptcha;

/**
 * Class Comment
 */
class Comment extends CommentBase {

	/**
	 * Nonce action.
	 */
	protected const ACTION = 'hcaptcha_comment';

	/**
	 * Nonce name.
	 */
	protected const NONCE = 'hcaptcha_comment_nonce';

	/**
	 * Add captcha to the form.
	 *
	 * @var bool
	 */
	protected bool $active;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->active = hcaptcha()->settings()->is( 'wp_status', 'comment' );

		$this->init_hooks();
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	protected function init_hooks(): void {
		add_filter( 'comment_form_submit_field', [ $this, 'add_captcha' ], 10, 2 );

		parent::init_hooks();
		add_filter( 'rest_preprocess_comment', [ $this, 'verify_rest_comment' ], 10, 2 );
	}

	/**
	 * Add captcha.
	 *
	 * @param string|mixed $submit_field HTML markup for the 'submit' field.
	 * @param array        $comment_args Arguments passed to comment_form().
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_captcha( $submit_field, array $comment_args ): string {
		$submit_field = (string) $submit_field;

		// Another integration has added its widget with the WordPress signature.
		if ( false !== strpos( $submit_field, 'name="' . HCaptcha::get_signature_name( __CLASS__ ) . '"' ) ) {
			return $submit_field;
		}

		$this->form_id        = self::get_comment_post_id( $submit_field );
		$is_divi              = $this->is_divi_form( $submit_field );
		$this->hcaptcha_shown = $this->active || $is_divi;

		if ( ! $this->hcaptcha_shown ) {
			return $this->get_signatures() . $submit_field;
		}

		$args = [
			'action'  => self::ACTION,
			'name'    => self::NONCE,
			'sign'    => self::SIGNATURE_GROUP,
			'id'      => [
				'source'  => HCaptcha::get_class_source( __CLASS__ ),
				'form_id' => $this->form_id,
			],
			'ajax'    => ! $is_divi && hcaptcha()->settings()->is_on( 'ajax_forms' ),
			'auto'    => false,
			// The Divi integration adds the widget itself, so its form needs the signature only.
			'protect' => ! $is_divi,
		];

		return HCaptcha::form( $args ) . $submit_field;
	}

	/**
	 * Whether the Divi integration shows the widget in the form.
	 *
	 * @param string $submit_field HTML markup for the 'submit' field.
	 *
	 * @return bool
	 */
	private function is_divi_form( string $submit_field ): bool {
		global $et_pb_comments_print;

		return (
			hcaptcha()->get( DiviComment::class ) &&
			false !== strpos( $submit_field, 'et_pb_submit' ) &&
			// The Divi integration does not add a second widget.
			false === strpos( $submit_field, 'h-captcha' ) &&
			// Divi leaves its submit button to the forms that follow the Comments module on the page.
			false !== $et_pb_comments_print
		);
	}

	/**
	 * Get signatures for the form without a widget.
	 *
	 * Every comment integration verifies the form, unless its signature says that hCaptcha was not shown.
	 *
	 * @return string
	 */
	private function get_signatures(): string {
		ob_start();

		do_action(
			'hcap_signature_' . self::SIGNATURE_GROUP,
			[
				'action' => '',
				'id'     => [ 'form_id' => $this->form_id ],
			]
		);

		return (string) ob_get_clean();
	}

	/** Require an active product review verifier and its own signed challenge. */
	protected function can_delegate(): bool {
		if ( ! $this->active ) {
			return true;
		}

		$review = hcaptcha()->get( ProductReview::class );

		return $review instanceof ProductReview &&
			// The review verifier skips other transports.
			self::is_page_submission() &&
			'product' === get_post_type( $this->form_id ) &&
			false !== has_filter( 'preprocess_comment', [ $review, 'verify' ] ) &&
			false !== has_filter( 'pre_comment_approved', [ $review, 'pre_comment_approved' ] ) &&
			null === HCaptcha::check_signature( ProductReview::class, $this->form_id );
	}
}
