<?php
/**
 * The Form class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\HTMLForms;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;

/**
 * Class Form
 */
class Form {

	/**
	 * Nonce action.
	 */
	private const ACTION = 'html_forms_form';

	/**
	 * Nonce name.
	 */
	private const NONCE = 'html_forms_form_nonce';

	/**
	 * The hCaptcha general error code.
	 */
	private const HCAPTCHA_ERROR = 'hcaptcha_error';

	/**
	 * Error message.
	 *
	 * @var string|null
	 */
	private ?string $error_message = null;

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
		add_filter( 'hf_form_html', [ $this, 'add_captcha' ], 10, 2 );
		add_action( 'hf_admin_output_form_tab_fields', [ $this, 'add_to_fields' ] );
		add_filter( 'hf_validate_form_request_size', '__return_false' );
		add_filter( 'hf_validate_form', [ $this, 'verify' ], 10, 3 );
		add_filter( 'wp_insert_post_data', [ $this, 'insert_post_data' ], 10, 4 );
		add_filter( 'hf_form_message_' . self::HCAPTCHA_ERROR, [ $this, 'get_message' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
		add_action( 'wp_head', [ $this, 'print_inline_styles' ], 20 );
	}

	/**
	 * Enqueue HTML Forms integration script.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		$min = hcap_min_suffix();

		wp_enqueue_script(
			'hcaptcha-html-forms',
			HCAPTCHA_URL . "/assets/js/hcaptcha-html-forms$min.js",
			[ 'hcaptcha' ],
			HCAPTCHA_VERSION,
			true
		);
	}

	/**
	 * Filter the Submit button element HTML.
	 *
	 * @param string|mixed     $html Button HTML.
	 * @param \HTML_Forms\Form $form Form data and settings.
	 *
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_captcha( $html, \HTML_Forms\Form $form ): string {
		$html    = $this->remove_preview( (string) $html );
		$form_id = (int) ( $form->ID ?? 0 );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$preview_id = isset( $_GET['hf_preview_form'] ) ?
			(int) sanitize_text_field( wp_unslash( $_GET['hf_preview_form'] ) ) :
			0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( $preview_id === $form_id ) {
			ob_start();
			$this->print_inline_styles();
			$html = ob_get_clean() . $html;
		}

		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_expected_id( $form_id ),
		];

		// The submit button, together with its wrapper when nothing stands between them.
		$pattern = '~(?:<(?:p|div|span)\b[^>]*>\s*)?' .
			'<(?:input\b[^>]*\stype\s*=\s*["\']?(?:submit|image)\b|button\b(?![^>]*\stype\s*=\s*["\']?(?:button|reset)\b))~i';

		if ( ! preg_match( $pattern, $html ) ) {
			$pattern = '~</form>~i';
		}

		return HCaptcha::insert_before( $pattern, HCaptcha::form( $args ) . "\n", $html, 1 );
	}

	/**
	 * Add hCaptcha to fields.
	 *
	 * @param \HTML_Forms\Form $form Form.
	 *
	 * @return void
	 */
	public function add_to_fields( \HTML_Forms\Form $form ): void {
		if ( preg_match( '#class="[^"]*\bh-captcha\b[^"]*"#', $form->markup ) ) {
			return;
		}

		$form->markup = $this->add_captcha( $form->markup, $form );
	}

	/**
	 * Verify hCaptcha.
	 *
	 * @param string|mixed     $error_code Error code.
	 * @param \HTML_Forms\Form $form       Form.
	 * @param array            $data       Form data.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function verify( $error_code, \HTML_Forms\Form $form, array $data ): string {
		$error_code = (string) $error_code;

		$emails = [];
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- HTML Forms filter.
		$ignored = (array) apply_filters( 'hf_ignored_field_names', [] );
		$values  = array_filter(
			$data,
			static function ( $key ) use ( $ignored ) {
				return 0 !== strpos( (string) $key, '_' ) && ! in_array( $key, $ignored, true );
			},
			ARRAY_FILTER_USE_KEY
		);
		$values  = $this->normalize_keys( $values );

		foreach ( $form->get_email_fields() as $field_name ) {
			$value = hf_array_get( $values, $field_name );

			if ( is_string( $value ) ) {
				$emails[] = html_entity_decode( trim( wp_unslash( $value ) ), ENT_NOQUOTES );
			}
		}

		$this->error_message = API::verify_post(
			self::NONCE,
			self::ACTION,
			$this->get_expected_id( (int) ( $form->ID ?? 0 ) ),
			EntryData::with_emails( [ 'data' => EntryData::without_sensitive_fields( wp_unslash( $data ) ) ], $emails )
		);

		if ( null !== $this->error_message ) {
			return self::HCAPTCHA_ERROR;
		}

		return $error_code;
	}

	/**
	 * Get the native HTML Forms form identity.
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
	 * Filter inserted post data.
	 * Remove generated preview fields from the saved content.
	 *
	 * @param array|mixed $data                An array of slashed, sanitized, and processed post data.
	 * @param array       $postarr             An array of sanitized (and slashed) but otherwise unmodified post data.
	 * @param array       $unsanitized_postarr An array of slashed yet *unsanitized* and unprocessed post data as
	 *                                         originally passed to wp_insert_post().
	 * @param bool        $update              Whether this is an existing post being updated.
	 *
	 * @return array
	 * @noinspection RegExpRedundantEscape
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function insert_post_data( $data, array $postarr, array $unsanitized_postarr, bool $update ): array {
		$data = (array) $data;

		if ( 'html-form' !== $postarr['post_type'] ) {
			return $data;
		}

		$data['post_content'] = wp_slash( $this->remove_preview( wp_unslash( $data['post_content'] ) ) );

		return $data;
	}

	/**
	 * Remove both legacy and current editor previews, including their transient proof fields.
	 *
	 * @param string $html Unslashed form markup.
	 * @return string
	 */
	private function remove_preview( string $html ): string {
		if ( false === strpos( $html, 'h-captcha' ) && false === strpos( $html, 'hcaptcha-widget-id' ) ) {
			return $html;
		}

		return (string) preg_replace(
			[
				'#\s*<div\s+class="[^"]*\bh-captcha\b[^"]*"[^>]*>.*?</div>#is',
				'#\s*<h-captcha\b[^>]*>.*?</h-captcha>#is',
				'#\s*<p class="hcaptcha-invisible-disclosure">.*?</p>#is',
				'#\s*<input\b[^>]*\s(?:name|id)="(?:hcaptcha-widget-id|hcap_hp_[^"]+|hcap_fst_token)"[^>]*>#i',
				'#\s*<input\b[^>]*\sid="html_forms_form_nonce"[^>]*>(?:\s*<input\b[^>]*\sname="_wp_http_referer"[^>]*>)?#i',
			],
			'',
			$html
		);
	}

	/**
	 * Get the error message.
	 *
	 * @param string|mixed $error_code Error code.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function get_message( $error_code ): ?string {

		return $this->error_message;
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
	#form-preview .h-captcha {
		margin-bottom: 2rem;
	}

	.hf-fields-wrap .h-captcha {
		margin-top: 2rem;
	}
';

		HCaptcha::css_display( $css );
	}

	/**
	 * Preserve the native last assignment for each sanitized key.
	 *
	 * @param array $values Submitted field map.
	 */
	private function normalize_keys( array $values ): array {
		$result = [];
		foreach ( $values as $key => $value ) {
			$key = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $key );
			if ( '' !== $key ) {
				$result[ $key ] = is_array( $value ) ? $this->normalize_keys( $value ) : $value;
			}
		}

		return $result;
	}
}
