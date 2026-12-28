<?php
/**
 * The Form class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\WPDiscuz;

use HCaptcha\Abstracts\CommentBase;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\WP\Comment as WPComment;
use WP_Error;
use WP_REST_Request;

/**
 * Class Form.
 */
class Comment extends Base {
	/**
	 * Native comment reCAPTCHA flags.
	 */
	protected const RECAPTCHA_OPTIONS = [ 'showForGuests', 'showForUsers' ];

	/**
	 * Hooks that run wpDiscuz's addComment() through admin-ajax and its own AJAX dispatcher.
	 */
	private const ADD_COMMENT_HOOKS = [
		'wp_ajax_wpdAddComment',
		'wp_ajax_nopriv_wpdAddComment',
		'wpdiscuz_wpdAddComment',
		'wpdiscuz_nopriv_wpdAddComment',
		'wp_ajax_wpdAddInlineComment',
		'wp_ajax_nopriv_wpdAddInlineComment',
		'wpdiscuz_wpdAddInlineComment',
		'wpdiscuz_nopriv_wpdAddInlineComment',
	];

	/**
	 * Add hooks.
	 *
	 * @return void
	 */
	public function init_hooks(): void {
		parent::init_hooks();

		add_action( 'wpdiscuz_submit_button_before', [ $this, 'add_hcaptcha' ] );
		add_filter( 'wpdiscuz_after_feedback_form_fields', [ $this, 'add_inline_captcha' ], 10, 2 );
		// The priority must be lower than in the HCaptcha\WP\Comment class.
		add_filter( 'comment_form_submit_field', [ $this, 'add_core_captcha' ], 9 );
		add_filter( 'preprocess_comment', [ $this, 'verify' ], 9 );
		add_filter( 'rest_preprocess_comment', [ $this, 'verify_rest_comment' ], 10, 2 );
		add_action( 'wp_head', [ $this, 'print_inline_styles' ], 20 );
	}

	/**
	 * Include the same post-bound challenge in the dynamically loaded feedback form.
	 *
	 * @param string|mixed $fields Existing fields.
	 * @param int          $post_id Feedback post ID.
	 *
	 * @return string
	 */
	public function add_inline_captcha( $fields, int $post_id ): string {
		return (string) $fields . HCaptcha::form( [ 'id' => $this->get_id( $post_id ) ] );
	}

	/**
	 * Add hCaptcha to wpDiscuz form.
	 *
	 * @return void
	 */
	public function add_hcaptcha(): void {
		global $post;

		$args = [
			'id' => $this->get_id( $post->ID ?? 0 ),
		];

		?>
		<div class="wpd-field-hcaptcha wpdiscuz-item">
			<div class="wpdiscuz-hcaptcha"></div>
			<?php HCaptcha::form_display( $args ); ?>
			<div class="clearfix"></div>
		</div>
		<?php
	}

	/**
	 * Add hCaptcha to the comment form of the theme when wpDiscuz has a form for the post but does not show it.
	 *
	 * This is so on a static front page, unless wpDiscuz is enabled there.
	 *
	 * @param string|mixed $submit_field Submit field of the comment form.
	 *
	 * @return string
	 */
	public function add_core_captcha( $submit_field ): string {
		$submit_field = (string) $submit_field;
		$post_id      = CommentBase::get_comment_post_id( $submit_field );

		if (
			false !== strpos( $submit_field, 'name="' . HCaptcha::HCAPTCHA_WIDGET_ID . '"' ) ||
			! $this->is_core_form_protected( $post_id )
		) {
			return $submit_field;
		}

		$args = [
			'sign' => CommentBase::SIGNATURE_GROUP,
			'id'   => $this->get_id( $post_id ),
			'auto' => false,
		];

		return HCaptcha::form( $args ) . $submit_field;
	}

	/**
	 * Verify request.
	 *
	 * @param array|mixed $comment_data Comment data.
	 *
	 * @return array|mixed
	 * @noinspection PhpUndefinedFunctionInspection
	 * @noinspection ForgottenDebugOutputInspection
	 */
	public function verify( $comment_data ) {
		$post_id = isset( $comment_data['comment_post_ID'] ) && is_scalar( $comment_data['comment_post_ID'] ) ? (int) $comment_data['comment_post_ID'] : 0;
		$is_core = ! $this->is_add_comment_request();

		if ( $is_core && ! ( CommentBase::is_native_comment_submission() && $this->is_core_form_protected( $post_id ) ) ) {
			return $comment_data;
		}

		$wp_discuz = wpDiscuz();

		remove_filter( 'preprocess_comment', [ $wp_discuz, 'validateRecaptcha' ] );

		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$hcaptcha_response = isset( $_POST['h-captcha-response'] ) ?
			filter_var( wp_unslash( $_POST['h-captcha-response'] ), FILTER_SANITIZE_FULL_SPECIAL_CHARS ) :
			'';

		$expected_id = $this->get_id( $post_id );
		$result      = API::verify(
			EntryData::with_emails(
				[
					'expected_id'        => $expected_id,
					'h-captcha-response' => $hcaptcha_response,
					'data'               => EntryData::from_array( $comment_data, [] ),
				],
				[ $comment_data['comment_author_email'] ?? '' ]
			)
		);

		if ( null === $result ) {
			return $comment_data;
		}

		unset( $_POST['h-captcha-response'], $_POST['g-recaptcha-response'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( $is_core ) {
			wp_die(
				esc_html( $result ),
				'',
				[
					'response'  => 400,
					'back_link' => true,
				]
			);
		} else {
			wp_die( esc_html( $result ) );
		}
	}

	/**
	 * Protect comments sent via the WordPress REST API to posts served by wpDiscuz.
	 *
	 * @param array|WP_Error|mixed $prepared_comment Prepared comment or an earlier error.
	 * @param WP_REST_Request      $request          REST request.
	 *
	 * @return array|WP_Error|mixed
	 */
	public function verify_rest_comment( $prepared_comment, WP_REST_Request $request ) {
		$post_id = is_array( $prepared_comment ) ? (int) ( $prepared_comment['comment_post_ID'] ?? 0 ) : 0;

		if ( ! $this->has_form( $post_id ) ) {
			return $prepared_comment;
		}

		return CommentBase::verify_rest_form( $prepared_comment, $request, [ 'expected_id' => $this->get_id( $post_id ) ] );
	}

	/**
	 * Whether a comment sent to WordPress itself needs the proof of wpDiscuz.
	 *
	 * @param int $post_id Target post.
	 *
	 * @return bool
	 */
	private function is_core_form_protected( int $post_id ): bool {
		if ( hcaptcha()->get( WPComment::class ) && hcaptcha()->settings()->is( 'wp_status', 'comment' ) ) {
			return false;
		}

		return $this->has_form( $post_id );
	}

	/**
	 * Whether wpDiscuz has a form for the post.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return bool
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function has_form( int $post_id ): bool {
		$forms = wpDiscuz()->wpdiscuzForm ?? null;

		if ( ! $post_id || ! $forms ) {
			return false;
		}

		if ( is_callable( [ $forms, 'getPostFormID' ] ) ) {
			return $forms->getPostFormID( $post_id ) > 0;
		}

		// Older versions of wpDiscuz.
		$form = is_callable( [ $forms, 'getForm' ] ) ? $forms->getForm( $post_id ) : null;

		return $form && $form->getFormID() > 0;
	}

	/**
	 * Get the widget identity for a post.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return array
	 */
	private function get_id( int $post_id ): array {
		return [
			'source'  => HCaptcha::get_class_source( static::class ),
			'form_id' => $post_id,
		];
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
	.wpd-field-hcaptcha {
		min-width: 302px;
	}

	.wpd-field-hcaptcha .h-captcha {
		margin-left: auto;
	}
';

		HCaptcha::css_display( $css );
	}

	/**
	 * Whether wpDiscuz is adding a comment through admin-ajax or its own AJAX dispatcher.
	 *
	 * The dispatched hook decides, not the raw action: the wpDiscuz dispatcher trims the
	 * action, so a padded action such as "wpdAddComment " still adds the comment.
	 *
	 * @return bool
	 */
	private function is_add_comment_request(): bool {
		foreach ( self::ADD_COMMENT_HOOKS as $hook ) {
			if ( doing_action( $hook ) ) {
				return true;
			}
		}

		return false;
	}
}
