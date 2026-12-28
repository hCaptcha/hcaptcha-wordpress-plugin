<?php
/**
 * Customer Reviews for WooCommerce - Question and Answer Forms class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\CustomerReviews;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use WP_Error;

/**
 * Class Question and Answer.
 */
class QuestionAnswer extends Base {

	/**
	 * Question and answer form identity.
	 */
	protected const FORM_ID = 'q&a';

	/**
	 * Template name.
	 */
	protected const WC_TEMPLATE_NAME = 'single-product/tabs/tabs.php';

	/**
	 * WC product Q&A tab callback.
	 *
	 * @var callable
	 */
	private $qna_callback;

	/**
	 * Whether hCaptcha was added.
	 *
	 * @var bool
	 */
	protected bool $has_hcaptcha = false;

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	protected function init_hooks(): void {
		parent::init_hooks();

		add_filter( 'woocommerce_product_tabs', [ $this, 'product_tabs' ], 20 );
		add_filter( 'do_shortcode_tag', [ $this, 'protect_shortcode' ], 10, 2 );

		add_action( 'wp_ajax_cr_new_qna', [ $this, 'verify' ], 0 );
		add_action( 'wp_ajax_nopriv_cr_new_qna', [ $this, 'verify' ], 0 );
		add_filter( 'pre_comment_approved', [ $this, 'verify_reply' ], 10, 2 );
	}

	/**
	 * Filter WC product tabs.
	 *
	 * @param array|mixed $tabs Tabs.
	 *
	 * @return array
	 */
	public function product_tabs( $tabs ): array {
		$tabs = (array) $tabs;

		if ( ! isset( $tabs['cr_qna'] ) ) {
			return $tabs;
		}

		$this->qna_callback = $tabs['cr_qna']['callback'];

		$tabs['cr_qna']['callback'] = [ $this, 'display_qna_tab' ];

		return $tabs;
	}

	/**
	 * Customer Reviews renders its Q&A shortcode without calling the product tab callback.
	 *
	 * @param string|mixed $output Shortcode output.
	 * @param string       $tag    Shortcode name.
	 * @return string|mixed
	 */
	public function protect_shortcode( $output, string $tag ) {
		if ( 'cusrev_qna' !== $tag || false !== strpos( (string) $output, self::NONCE ) ) {
			return $output;
		}

		$this->has_hcaptcha = true;
		$this->form_shown   = true;

		return $this->protect_questions( (string) $output );
	}

	/**
	 * Display Q&A tab.
	 *
	 * @param mixed $attributes Attributes.
	 *
	 * @return void
	 */
	public function display_qna_tab( $attributes ): void {
		// WooCommerce may render multiple product pages and then filter each enclosing tab template.
		$this->has_hcaptcha = false;
		ob_start();
		call_user_func( $this->qna_callback, $attributes );
		$this->add_captcha( self::WC_TEMPLATE_NAME, '', '', [] );
	}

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

		if ( ! $this->has_hcaptcha ) {
			$this->has_hcaptcha = true;
			$template           = $this->protect_questions( $template );
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Native template with generated form controls.
		echo $template;
		$this->form_shown = true;
	}

	/**
	 * Insert a challenge before each question and answer button.
	 *
	 * @param string $template Native Q&A template.
	 * @return string
	 */
	private function protect_questions( string $template ): string {
		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_expected_id(),
		];

		// Find the $search string and insert hCaptcha before it.
		$search = '#<div class="cr-review-form-buttons">\s*<button type="button" class="cr-review-form-submit" data-crcptcha=#';
		return (string) preg_replace_callback(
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
	}

	/**
	 * Keep an unrendered copy for answer forms returned by the Q&A list AJAX action.
	 *
	 * @return void
	 */
	public function print_footer_scripts(): void {
		if ( ! $this->form_shown ) {
			return;
		}

		parent::print_footer_scripts();
		echo '<template id="hcaptcha-cr-answer"><div class="cr-review-form-item">';
		HCaptcha::form_display(
			[
				'action' => self::ACTION,
				'name'   => self::NONCE,
				'id'     => $this->get_expected_id(),
			]
		);
		echo '</div></template>';
	}

	/**
	 * Cover replies submitted through WordPress instead of the verified Q&A action.
	 *
	 * @param int|string|bool|WP_Error $approved Approval status.
	 * @param array                    $comment Pending comment.
	 *
	 * @return int|string|bool|WP_Error
	 */
	public function verify_reply( $approved, array $comment ) {
		if ( is_wp_error( $approved ) || doing_action( 'wp_ajax_cr_new_qna' ) || doing_action( 'wp_ajax_nopriv_cr_new_qna' ) ) {
			return $approved;
		}

		$parent = (int) ( $comment['comment_parent'] ?? 0 );

		if (
			( 'cr_qna' !== ( $comment['comment_type'] ?? '' ) && ( ! $parent || 'cr_qna' !== get_comment_type( $parent ) ) ) ||
			current_user_can( 'moderate_comments' )
		) {
			return $approved;
		}

		$email = wp_unslash( $comment['comment_author_email'] ?? '' );
		$error = API::verify_post( self::NONCE, self::ACTION, $this->get_expected_id(), EntryData::with_emails( [], [ $email ] ) );

		return null === $error ? $approved : new WP_Error( 'invalid_hcaptcha', $error, 403 );
	}
}
