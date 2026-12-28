<?php
/**
 * Newsletter Subscribe class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Blocksy;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use WP_Block;

/**
 * Class `Newsletter Subscribe`.
 */
class NewsletterSubscribe {
	/**
	 * Script handle.
	 */
	private const HANDLE = 'hcaptcha-blocksy';

	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_blocksy_newsletter_subscribe';

	/**
	 * Nonce name.
	 */
	private const NONCE = 'hcaptcha_blocksy_newsletter_subscribe_nonce';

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
	private function init_hooks(): void {
		add_filter( 'render_block', [ $this, 'add_hcaptcha' ], 10, 3 );
		add_filter( 'do_shortcode_tag', [ $this, 'newsletter_shortcode' ], 10, 2 );
		add_action( 'blocksy:single:page-elements:contained:before', [ $this, 'start_post_forms' ], 9 );
		add_action( 'blocksy:single:page-elements:contained:before', [ $this, 'end_post_forms' ], 11 );
		add_action(
			'wp_ajax_blc_newsletter_subscribe_process_ajax_subscribe',
			[ $this, 'verify' ],
			9
		);
		add_action(
			'wp_ajax_nopriv_blc_newsletter_subscribe_process_ajax_subscribe',
			[ $this, 'verify' ],
			9
		);

		add_action( 'wp_head', [ $this, 'print_inline_styles' ] );
		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
		add_filter( 'script_loader_tag', [ $this, 'add_type_module' ], 10, 3 );
	}

	/**
	 * Render block filter.
	 *
	 * @param string|mixed $block_content Block content.
	 * @param array        $block         Block.
	 * @param WP_Block     $instance      Instance.
	 *
	 * @return string|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_hcaptcha( $block_content, array $block, WP_Block $instance ): string {
		$block_content = (string) $block_content;

		if ( 'blocksy/newsletter' !== $block['blockName'] ) {
			return $block_content;
		}

		return $this->insert_field( $block_content );
	}

	/**
	 * Process the newsletter shortcode independently of the block renderer.
	 *
	 * @param mixed  $output Shortcode output.
	 * @param string $tag    Shortcode name.
	 *
	 * @return mixed
	 */
	public function newsletter_shortcode( $output, string $tag ) {
		return 'blocksy_newsletter_subscribe' === $tag && is_string( $output ) ? $this->insert_field( $output ) : $output;
	}

	/** Capture the extension's post template at priority ten. */
	public function start_post_forms(): void {
		ob_start();
	}

	/** Ignore other forms printed at the same priority. */
	public function end_post_forms(): void {
		$content = (string) ob_get_clean();
		$output  = preg_replace_callback(
			'~<form\b[^>]*\sclass="ct-newsletter-subscribe-form"[^>]*>.*?</form>~is',
			function ( array $matches ): string {
				return $this->insert_field( $matches[0] );
			},
			$content
		);

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Blocksy template output.
		echo $output ?? $content;
	}

	/**
	 * Add one field to the shared newsletter markup.
	 *
	 * @param string $block_content Newsletter HTML.
	 *
	 * @return string
	 */
	private function insert_field( string $block_content ): string {
		if ( false === strpos( $block_content, '<button' ) || false !== strpos( $block_content, self::NONCE ) ) {
			return $block_content;
		}

		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_expected_id(),
		];

		$search = '<button';

		return str_replace(
			$search,
			"\n" . HCaptcha::form( $args ) . "\n" . $search,
			$block_content
		);
	}

	/**
	 * Verify.
	 *
	 * @return void
	 */
	public function verify(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$error_message = API::verify( $this->get_entry( $_POST ) );

		if ( null === $error_message ) {
			return;
		}

		wp_send_json_error(
			[
				'result'  => 'no',
				'message' => $error_message,
			]
		);
	}

	/**
	 * Enqueue scripts.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		if ( ! hcaptcha()->form_shown ) {
			return;
		}

		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-blocksy$min.js",
			[],
			HCAPTCHA_VERSION,
			true
		);
	}

	/**
	 * Add the type="module" attribute to the script tag.
	 *
	 * @param string|mixed $tag    Script tag.
	 * @param string       $handle Script handle.
	 * @param string       $src    Script source.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_type_module( $tag, string $handle, string $src ): string {
		$tag = (string) $tag;

		if ( self::HANDLE !== $handle ) {
			return $tag;
		}

		return HCaptcha::add_type_module( $tag );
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
	.ct-newsletter-subscribe-form input[type="email"] {
		grid-row: 1;
	}

	.ct-newsletter-subscribe-form h-captcha {
		grid-row: 2;
		margin-bottom: 0;
	}

	.ct-newsletter-subscribe-form button {
		grid-row: 3;
	}
';

		HCaptcha::css_display( $css );
	}

	/**
	 * Get entry.
	 *
	 * @param array $form_data Form data.
	 *
	 * @return array
	 */
	private function get_entry( array $form_data ): array {
		global $post;

		// Blocksy subscribes the uppercase EMAIL field even if a lowercase alias is also present.
		if ( is_string( $form_data['EMAIL'] ?? null ) ) {
			$form_data['email'] = sanitize_email( wp_unslash( $form_data['EMAIL'] ) );
		}

		return [
			'nonce_name'         => self::NONCE,
			'nonce_action'       => self::ACTION,
			'h-captcha-response' => $form_data['h-captcha-response'] ?? '',
			'form_date_gmt'      => $post->post_modified_gmt ?? null,
			'data'               => EntryData::from_array(
				$form_data,
				[
					'email' => 'email',
					'group' => 'group',
				]
			),
			'expected_id'        => $this->get_expected_id(),
		];
	}

	/**
	 * Get expected hCaptcha widget id.
	 *
	 * @return array
	 */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'newsletter-subscribe',
		];
	}
}
