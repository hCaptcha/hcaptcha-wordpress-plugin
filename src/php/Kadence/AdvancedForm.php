<?php
/**
 * AdvancedForm class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\Kadence;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use KB_Ajax_Advanced_Form;
use WP_Block;

/**
 * Class AdvancedForm.
 */
class AdvancedForm extends Base {

	/**
	 * Admin script handle.
	 */
	private const ADMIN_HANDLE = 'admin-kadence-advanced';

	/**
	 * Script localization object.
	 */
	private const OBJECT = 'HCaptchaKadenceAdvancedFormObject';

	/**
	 * Script handle.
	 */
	private const HANDLE = 'hcaptcha-kadence-advanced';

	/**
	 * Form constructor.
	 */
	public function __construct() {
		$this->init_hooks();
	}

	/**
	 * Add hooks.
	 *
	 * @return void
	 */
	public function init_hooks(): void {
		parent::init_hooks();

		add_filter( 'render_block', [ $this, 'render_block' ], 10, 3 );
		add_filter( 'render_block_data', [ $this, 'render_block_data' ] );

		if ( Request::is_frontend() ) {
			add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
			add_filter( 'script_loader_tag', [ $this, 'add_type_module' ], 10, 3 );

			return;
		}

		$settings = hcaptcha()->settings();

		if ( ! $settings ) {
			// @codeCoverageIgnoreStart
			return;
			// @codeCoverageIgnoreEnd
		}

		add_action( 'wp_ajax_kb_process_advanced_form_submit', [ $this, 'process_ajax' ], 9 );
		add_action( 'wp_ajax_nopriv_kb_process_advanced_form_submit', [ $this, 'process_ajax' ], 9 );

		// The block editor needs the site key to show the preview. Never provide the secret key here:
		// Kadence returns these options via the REST API, and it does not need the secret key to process the form.
		add_filter(
			'pre_option_kadence_blocks_hcaptcha_site_key',
			static function () use ( $settings ) {
				return $settings->get_site_key();
			}
		);
		add_action( 'enqueue_block_editor_assets', [ $this, 'editor_assets' ] );
	}

	/**
	 * Render block filter.
	 *
	 * @param string|mixed $block_content Block content.
	 * @param array        $block         Block.
	 * @param WP_Block     $instance      Instance.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 * @noinspection HtmlUnknownAttribute
	 * @noinspection UnnecessaryCastingInspection
	 */
	public function render_block( $block_content, array $block, WP_Block $instance ): string {
		$block_content = (string) $block_content;

		if ( 'kadence/advanced-form-submit' === $block['blockName'] && ! $this->has_captcha ) {
			$search = '<div class="kb-adv-form-field kb-submit-field';

			return str_replace( $search, $this->get_hcaptcha() . $search, $block_content );
		}

		if ( 'kadence/advanced-form-captcha' !== $block['blockName'] ) {
			return $block_content;
		}

		$this->has_captcha = true;

		// Replace any captcha by this plugin hCaptcha.
		$block_content = (string) preg_replace(
			'#<div class="(g-recaptcha|cf-turnstile|h-captcha)" .*?></div>#',
			$this->get_hcaptcha(),
			$block_content,
			1,
			$count
		);

		$this->has_captcha = (bool) $count;

		return $block_content;
	}

	/**
	 * Store the current advanced form id before rendering its inner blocks.
	 *
	 * @param array|mixed $parsed_block The block being rendered.
	 *
	 * @return array
	 */
	public function render_block_data( $parsed_block ): array {
		$parsed_block = (array) $parsed_block;

		if ( 'kadence/advanced-form' !== ( $parsed_block['blockName'] ?? '' ) ) {
			return $parsed_block;
		}

		BlockParser::$form_id = (int) ( $parsed_block['attrs']['id'] ?? 0 );

		// Each form needs its own widget, but the scripts of Kadence are common for the page.
		$this->had_captcha = $this->had_captcha || $this->has_captcha;
		$this->has_captcha = false;

		return $parsed_block;
	}

	/**
	 * Process ajax.
	 *
	 * @return void
	 * @noinspection PhpUndefinedClassInspection
	 */
	public function process_ajax(): void {
		// Nonce is checked by Kadence.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$error = API::verify( $this->get_entry( $_POST ) );

		if ( null === $error ) {
			// Disable native validation. The hCaptcha token is already verified and cannot be used again.
			add_filter( 'pre_option_kadence_blocks_recaptcha_site_key', '__return_empty_string' );
			add_filter( 'pre_option_kadence_blocks_turnstile_site_key', '__return_empty_string' );
			add_filter( 'pre_option_kadence_blocks_hcaptcha_site_key', '__return_empty_string' );

			return;
		}

		KB_Ajax_Advanced_Form::get_instance()->process_bail(
			$error,
			__( 'hCaptcha Failed', 'hcaptcha-for-forms-and-more' )
		);
	}

	/**
	 * Enqueue scripts.
	 *
	 * @return void
	 */
	public static function enqueue_scripts(): void {
		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-kadence-advanced$min.js",
			[ 'hcaptcha', 'kadence-blocks-advanced-form' ],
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
	 * Enqueue editor assets.
	 *
	 * @return void
	 */
	public function editor_assets(): void {
		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::ADMIN_HANDLE,
			HCAPTCHA_URL . "/assets/js/admin-kadence-advanced$min.js",
			[],
			HCAPTCHA_VERSION,
			true
		);

		$notice = HCaptcha::get_hcaptcha_plugin_notice();

		wp_localize_script(
			self::ADMIN_HANDLE,
			self::OBJECT,
			[
				'noticeLabel'       => $notice['label'],
				'noticeDescription' => $notice['description'],
			]
		);

		wp_enqueue_style(
			self::ADMIN_HANDLE,
			constant( 'HCAPTCHA_URL' ) . "/assets/css/admin-kadence-advanced$min.css",
			[],
			HCAPTCHA_VERSION
		);
	}

	/**
	 * Get hCaptcha.
	 *
	 * @return string
	 */
	private function get_hcaptcha(): string {
		$args = [
			'id' => [
				'source'  => HCaptcha::get_class_source( __CLASS__ ),
				'form_id' => BlockParser::$form_id,
			],
		];

		return HCaptcha::form( $args );
	}

	/**
	 * Get entry.
	 *
	 * @param array $form_data Form data.
	 *
	 * @return array
	 */
	private function get_entry( array $form_data ): array {
		$post_id = (int) Request::filter_input( INPUT_POST, '_kb_adv_form_post_id' );
		$post    = get_post( $post_id );

		$entry = [
			'h-captcha-response' => $form_data['h-captcha-response'] ?? '',
			'form_date_gmt'      => $post->post_modified_gmt ?? null,
			'data'               => [],
			'expected_id'        => $this->get_expected_id( $post_id ),
		];

		$blocks = parse_blocks( $post->post_content ?? '' );
		$fields = $this->get_fields( $blocks );
		$emails = [];

		foreach ( $fields as $field ) {
			$this->add_form_field( $entry['data'], $field, $emails, $form_data );
		}

		return EntryData::with_emails( $entry, $emails );
	}

	/**
	 * Add one submitted advanced form field to the entry.
	 *
	 * @param array $data      Entry data.
	 * @param array $field     Form block.
	 * @param array $emails    Native email addresses.
	 * @param array $form_data Raw native submission data.
	 *
	 * @return void
	 */
	private function add_form_field( array &$data, array $field, array &$emails, array $form_data ): void {
		if ( ! preg_match( '#kadence/advanced-form-(.+)#', $field['blockName'] ?? '', $matches ) ) {
			return;
		}

		$type = $matches[1];

		if ( ! EntryData::is_content_field_type( (string) $type ) ) {
			return;
		}

		$attrs      = wp_parse_args(
			$field['attrs'] ?? [],
			[
				'label'     => '',
				'uniqueID'  => '',
				'inputName' => '',
			]
		);
		$label      = (string) $attrs['label'];
		$unique_id  = (string) $attrs['uniqueID'];
		$input_name = (string) $attrs['inputName'];
		$value      = Request::filter_input( INPUT_POST, $input_name ?: "field$unique_id" );

		// Match Kadence sanitize_field(): email is normalized directly from raw POST, without text cleanup or unslashing.
		$email = $form_data[ $input_name ?: "field$unique_id" ] ?? '';
		if ( 'email' === $type && is_string( $email ) ) {
			$emails[] = sanitize_email( trim( $email ) );
		}

		if ( EntryData::has_sensitive_field( $label, $unique_id ) ) {
			return;
		}

		EntryData::add_field( $data, $label, $value, $unique_id );
	}

	/**
	 * Get expected hCaptcha widget id.
	 *
	 * @param int $form_id Form id.
	 *
	 * @return array
	 */
	private function get_expected_id( int $form_id ): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => $form_id,
		];
	}

	/**
	 * Get Kadence fields.
	 *
	 * @param array $blocks Blocks.
	 *
	 * @return array
	 */
	private function get_fields( array $blocks ): array {
		$form = $blocks[0] ?? [];

		if ( 'kadence/advanced-form' !== ( $form['blockName'] ?? '' ) ) {
			return [];
		}

		return $this->get_form_fields( $form['innerBlocks'] ?? [] );
	}

	/**
	 * Get Kadence form fields.
	 *
	 * @param array $blocks Blocks.
	 *
	 * @return array
	 */
	private function get_form_fields( array $blocks ): array {
		$form_fields = [];

		foreach ( $blocks as $block ) {
			$inner_blocks = $block['innerBlocks'] ?? [];

			if ( $inner_blocks ) {
				$form_fields = array_merge( $form_fields, $this->get_form_fields( $inner_blocks ) );
				continue;
			}

			if ( 0 === strpos( (string) ( $block['blockName'] ?? '' ), 'kadence/advanced-form-' ) ) {
				$form_fields[] = $block;
			}
		}

		return $form_fields;
	}
}
