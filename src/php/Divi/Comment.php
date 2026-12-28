<?php
/**
 * The 'Comment' class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Divi;

use HCaptcha\Helpers\HCaptcha;

/**
 * Class Comment.
 */
class Comment {

	/**
	 * The Comment form shortcode tag.
	 */
	public const TAG = 'et_pb_comments';

	/**
	 * Nonce action.
	 */
	public const ACTION = 'hcaptcha_comment';

	/**
	 * Nonce name.
	 */
	public const NONCE = 'hcaptcha_comment_nonce';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->init_hooks();
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		add_filter( self::TAG . '_shortcode_output', [ $this, 'add_captcha' ], 10, 2 );
		add_filter( 'render_block_divi/comments', [ $this, 'add_captcha' ] );
	}

	/**
	 * Add hCaptcha to the comment form.
	 *
	 * @param string|string[] $output      Module output.
	 * @param string          $module_slug Module slug.
	 *
	 * @return string|string[]
	 * @noinspection PhpUnusedParameterInspection
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function add_captcha( $output, string $module_slug = '' ) {
		if ( ! is_string( $output ) || false !== strpos( $output, 'h-captcha' ) || $this->is_frontend_builder() ) {
			// Do not add captcha in the frontend builder, or if it already added by \HCaptcha\WP\Comment class.
			return $output;
		}

		$post_id = 0;

		if (
			preg_match(
				"<input type='hidden' name='comment_post_ID' value='(.+)?' id='comment_post_ID' />",
				$output,
				$m
			)
		) {
			$post_id = (int) $m[1];
		}

		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => [
				'source'  => HCaptcha::get_class_source( \HCaptcha\WP\Comment::class ),
				'form_id' => $post_id,
			],
		];

		// Insert hcaptcha.
		return HCaptcha::insert_before( '/<button name="submit"/', HCaptcha::form( $args ) . "\n", $output );
	}

	/** Check whether Divi is rendering the frontend builder. */
	protected function is_frontend_builder(): bool {
		return et_core_is_fb_enabled();
	}
}
