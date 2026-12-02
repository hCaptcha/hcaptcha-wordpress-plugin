<?php
/**
 * CF7 form's class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\CF7;

use HCaptcha\DelayedScript\DelayedScript;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Main;
use HCaptcha\NativeCaptcha\CF7Apps;
use WPCF7_ContactForm;
use WPCF7_FormTag;
use WPCF7_Submission;
use WPCF7_Validation;

/**
 * Class CF7.
 */
class CF7 extends Base {
	/**
	 * Script handle.
	 */
	public const HANDLE = 'hcaptcha-cf7';

	/**
	 * CF7 shortcode.
	 */
	private const SHORTCODE = 'cf7-hcaptcha';

	/**
	 * Data name.
	 */
	private const DATA_NAME = 'hcap-cf7';

	/**
	 * Field type.
	 */
	public const FIELD_TYPE = 'hcaptcha';

	/**
	 * Form shown, use this flag to run the script.
	 *
	 * @var boolean
	 */
	private bool $form_shown = false;

	/**
	 * Whether Really Simple CAPTCHA tags should be replaced.
	 *
	 * @var bool
	 */
	private bool $mode_replace = false;

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	public function init_hooks(): void {
		parent::init_hooks();
		$this->mode_replace = hcaptcha()->settings()->is( 'cf7_status', 'replace_rsc' );

		add_filter( 'do_shortcode_tag', [ $this, 'wpcf7_shortcode' ], 20, 4 );
		add_shortcode( self::SHORTCODE, [ $this, 'cf7_hcaptcha_shortcode' ] );
		add_filter( 'rest_authentication_errors', [ $this, 'check_rest_nonce' ] );
		add_filter( 'wpcf7_validate', [ $this, 'verify_hcaptcha' ], 20, 2 );
		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
		add_action( 'wp_head', [ $this, 'print_inline_styles' ], 20 );
	}

	/**
	 * Add hCaptcha to CF7 form.
	 *
	 * @param string|mixed $output Shortcode output.
	 * @param string       $tag    Shortcode name.
	 * @param array|string $attr   Shortcode attribute array or empty string.
	 * @param array        $m      Regular expression match array.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function wpcf7_shortcode( $output, string $tag, $attr, array $m ): string {
		$output = (string) $output;

		if ( ! in_array( $tag, [ 'contact-form-7', 'contact-form' ], true ) ) {
			return $output;
		}

		if ( $this->has_stripe_element( $output ) || false !== strpos( $output, ' ' . CF7Apps::WIDGET_ATTRIBUTE . '>' ) ) {
			// Stripe and CF7 Apps provide their own hCaptcha.
			return preg_replace( '/\[cf7-hcaptcha.*?]/', '', $output );
		}

		$form_id            = $this->get_form_id( $output, (array) $attr );
		$cf7_hcap_shortcode = $this->get_cf7_hcap_shortcode( $output );
		$replace_rsc        = $this->mode_replace && $this->form_has_rsc_tag( $form_id, 'captchac' ) && $this->form_has_rsc_tag( $form_id, 'captchar' );

		if ( $cf7_hcap_shortcode ) {
			if ( $this->mode_embed || $replace_rsc ) {
				$output            = $this->add_form_id_to_cf7_hcap_shortcode( $output, $form_id );
				$cf7_hcap_sc_regex = get_shortcode_regex( [ self::SHORTCODE ] );

				return preg_replace_callback(
					"/$cf7_hcap_sc_regex/",
					static function ( array $matches ): string {
						return do_shortcode( $matches[0] );
					},
					$output
				);
			}

			$output = str_replace( $cf7_hcap_shortcode, '', $output );
		}

		if ( ! $this->mode_auto ) {
			return $output;
		}

		$cf7_hcap_form = do_shortcode( '[' . self::SHORTCODE . " form_id=\"$form_id\"]" );
		$submit_button = '/(<(input|button) .*?type="submit")/';

		$this->form_shown = true;

		return preg_replace(
			$submit_button,
			$cf7_hcap_form . '$1',
			$output
		);
	}

	/**
	 * CF7 hCaptcha shortcode.
	 *
	 * @param array|string $attr Shortcode attributes.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function cf7_hcaptcha_shortcode( $attr = [] ): string {
		$attr = (array) $attr;

		foreach ( $attr as $key => $value ) {
			if ( preg_match( '/(^id|^class):([\w-]+)/', $value, $m ) ) {
				$attr[ 'cf7-' . $m[1] ] = $m[2];
				unset( $attr[ $key ] );
			}
		}

		$attr['action'] = 'wp_rest';
		$attr['name']   = '_wpnonce';
		$attr['id']     = $this->get_expected_id( (int) ( $attr['form_id'] ?? 0 ) );

		$hcap_form = hcap_shortcode( $attr );

		$id        = $attr['cf7-id'] ?? uniqid( 'hcap_cf7-', true );
		$class     = $attr['cf7-class'] ?? '';
		$hcap_form = preg_replace_callback(
			'/<h-captcha\s+?class="([^"]*)"/',
			static function ( array $matches ) use ( $id, $class ): string {
				$classes = 'wpcf7-form-control ' . $matches[1] . ( $class ? ' ' . $class : ' ' );

				return '<span id="' . esc_attr( $id ) . '" class="' . esc_attr( $classes ) . '"';
			},
			$hcap_form
		);
		$hcap_form = str_replace( '</h-captcha>', '</span>', $hcap_form );

		$submission         = WPCF7_Submission::get_instance();
		$hcap_invalid_field = $submission ? $submission->get_invalid_field( 'hcap-cf7' ) : [];
		$reason             = $hcap_invalid_field['reason'] ?? '';
		$not_valid_tip      = $reason ? '<span class="wpcf7-not-valid-tip" aria-hidden="true">' . $reason . '</span>' : '';

		$this->form_shown = true;

		return (
			'<span class="wpcf7-form-control-wrap" data-name="' . self::DATA_NAME . '">' .
			$hcap_form .
			'</span>' .
			$not_valid_tip
		);
	}

	/**
	 * Check rest nonce and remove it for not logged-in users.
	 *
	 * @param WP_Error|mixed $result Error from another authentication handler.
	 *                               It is null if we should handle it, or another value if not.
	 *
	 * @return WP_Error|mixed
	 */
	public function check_rest_nonce( $result ) {
		if ( is_user_logged_in() ) {
			return $result;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$form_id        = isset( $_POST['_wpcf7'] ) ? (int) $_POST['_wpcf7'] : 0;
		$cf7_submit_uri = '/' . rest_get_url_prefix() . '/contact-form-7/v1/contact-forms/' . $form_id . '/feedback';
		$uri            = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		if ( $cf7_submit_uri !== $uri ) {
			return $result;
		}

		unset( $_REQUEST['_wpnonce'] );

		return $result;
	}

	/**
	 * Verify hCaptcha.
	 *
	 * @param WPCF7_Validation|mixed $result Result.
	 * @param WPCF7_FormTag[]|mixed  $tag    Tag.
	 *
	 * @return WPCF7_Validation|mixed
	 */
	public function verify_hcaptcha( $result, $tag ) {
		$submission = WPCF7_Submission::get_instance();

		if ( null === $submission ) {
			return $this->get_invalidated_result( $result );
		}

		if ( $this->has_field( $submission, 'stripe' ) ) {
			/**
			 * Do not verify CF7 form having Stripe field.
			 * Stripe payment form has its own hidden hCaptcha field.
			 */
			return $result;
		}

		$cf7_apps = hcaptcha()->get( CF7Apps::class );

		if ( $cf7_apps instanceof CF7Apps && $cf7_apps->is_enabled() ) {
			foreach ( (array) $tag as $form_tag ) {
				if ( CF7Apps::TAG === ( $form_tag->type ?? '' ) ) {
					return $result;
				}
			}
		}

		if (
			! $this->mode_auto &&
			! ( $this->mode_embed && $this->has_field( $submission, self::FIELD_TYPE ) ) &&
			! ( $this->mode_replace && $this->has_rsc_tag( $submission->get_contact_form(), 'captchar' ) )
		) {
			return $result;
		}

		$captcha_result = API::verify( $this->get_entry( $submission ) );

		if ( null !== $captcha_result ) {
			return $this->get_invalidated_result( $result, $captcha_result );
		}

		return $result;
	}

	/**
	 * Whether form has a field of a given type.
	 *
	 * @param WPCF7_Submission $submission Submission.
	 * @param string           $type       Field type.
	 *
	 * @return bool
	 */
	protected function has_field( WPCF7_Submission $submission, string $type ): bool {
		$has_field    = false;
		$contact_form = $submission->get_contact_form();

		if ( self::FIELD_TYPE === $type && has_shortcode( $contact_form->form_html(), 'cf7-hcaptcha' ) ) {
			$has_field = true;
		} else {
			$form_fields = $contact_form->scan_form_tags();

			foreach ( $form_fields as $form_field ) {
				if ( $type === $form_field->type ) {
					$has_field = true;

					break;
				}
			}
		}

		/**
		 * Filter whether a form has a field of a given type.
		 *
		 * @param bool $has_field Form has field.
		 */
		return apply_filters( 'hcap_cf7_has_field', $has_field, $submission, $type );
	}

	/**
	 * Whether the saved form contains a Really Simple CAPTCHA tag.
	 *
	 * @param WPCF7_ContactForm $contact_form Contact form.
	 * @param string            $tag          Tag type.
	 *
	 * @return bool
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function has_rsc_tag( WPCF7_ContactForm $contact_form, string $tag ): bool {
		$whitespaces = function_exists( 'wpcf7_get_unicode_whitespaces' )
			? wpcf7_get_unicode_whitespaces()
			: '\\s';
		$matches     = [];

		preg_match_all(
			'/(\[?)\[' . preg_quote( $tag, '/' ) . '\*?(?=[' . $whitespaces . ']|])[^]]*](]?)/u',
			(string) $contact_form->prop( 'form' ),
			$matches,
			PREG_SET_ORDER
		);

		foreach ( $matches as $match ) {
			if ( '[' !== $match[1] || ']' !== $match[2] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the rendered form belongs to a saved RSC form.
	 *
	 * @param int    $form_id Contact form ID.
	 * @param string $tag     Tag type.
	 *
	 * @return bool
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function form_has_rsc_tag( int $form_id, string $tag ): bool {
		if ( 0 === $form_id ) {
			return false;
		}

		$contact_form = WPCF7_ContactForm::get_current();
		if ( ! $contact_form || $form_id !== (int) $contact_form->id() ) {
			$contact_form = wpcf7_contact_form( $form_id );
		}

		return $contact_form instanceof WPCF7_ContactForm && $this->has_rsc_tag( $contact_form, $tag );
	}

	/**
	 * Get an invalidated result.
	 *
	 * @param WPCF7_Validation|mixed $result         Result.
	 * @param string|null            $captcha_result hCaptcha result.
	 *
	 * @return WPCF7_Validation|mixed
	 * @noinspection PhpMissingParamTypeInspection
	 */
	private function get_invalidated_result( $result, $captcha_result = '' ) {
		if ( '' === $captcha_result ) {
			$captcha_result = hcap_get_error_messages()['empty'];
		}

		$result->invalidate(
			[
				'type' => self::FIELD_TYPE,
				'name' => self::DATA_NAME,
			],
			$captcha_result
		);

		return $result;
	}

	/**
	 * Enqueue CF7 scripts.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		if ( ! $this->form_shown ) {
			return;
		}

		$min = hcap_min_suffix();

		wp_register_script(
			self::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-cf7$min.js",
			[ Main::HANDLE ],
			HCAPTCHA_VERSION,
			true
		);

		DelayedScript::enqueue( self::HANDLE );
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
	span[data-name="hcap-cf7"] .h-captcha {
		margin-bottom: 0;
	}

	span[data-name="hcap-cf7"] ~ input[type="submit"],
	span[data-name="hcap-cf7"] ~ button[type="submit"] {
		margin-top: 2rem;
	}
';

		HCaptcha::css_display( $css );
	}

	/**
	 * Get CF7 hCaptcha shortcode.
	 *
	 * @param string $output CF7 form output.
	 *
	 * @return string
	 */
	private function get_cf7_hcap_shortcode( string $output ): string {
		$cf7_hcap_sc_regex = get_shortcode_regex( [ self::SHORTCODE ] );

		return preg_match( "/$cf7_hcap_sc_regex/", $output, $matches )
			? $matches[0]
			: '';
	}

	/**
	 * Get CF7 form id.
	 *
	 * @param string $output CF7 form output.
	 * @param array  $attr   Shortcode attributes.
	 *
	 * @return int
	 */
	private function get_form_id( string $output, array $attr ): int {
		if ( preg_match( '/<input[^>]+name=([\'"])_wpcf7\1[^>]+value=([\'"])(\d+)\2/i', $output, $m ) ) {
			return (int) $m[3];
		}

		if ( preg_match( '/<input[^>]+value=([\'"])(\d+)\1[^>]+name=([\'"])_wpcf7\3/i', $output, $m ) ) {
			return (int) $m[2];
		}

		if ( preg_match( '/data-wpcf7-id=([\'"])(\d+)\1/i', $output, $m ) ) {
			return (int) $m[2];
		}

		return isset( $attr['id'] ) ? (int) $attr['id'] : 0;
	}

	/**
	 * Add form_id to cf7_hcaptcha shortcode if it does not exist.
	 * Replace to proper form_id if needed.
	 *
	 * @param string $output  CF7 form output.
	 * @param int    $form_id CF7 form id.
	 *
	 * @return string
	 */
	protected function add_form_id_to_cf7_hcap_shortcode( string $output, int $form_id ): string {
		$cf7_hcap_shortcode = $this->get_cf7_hcap_shortcode( $output );

		if ( ! $cf7_hcap_shortcode ) {
			return $output;
		}

		$cf7_hcap_sc = preg_replace(
			[ '/\s*\[|]\s*/', '/(id|class|akismet)\s*:\s*([\w-]+)/' ],
			[ '', '$1=$2' ],
			$cf7_hcap_shortcode
		);
		$atts        = shortcode_parse_atts( $cf7_hcap_sc );

		unset( $atts[0] );

		if ( isset( $atts['form_id'] ) && (int) $atts['form_id'] === $form_id ) {
			return $output;
		}

		$atts['form_id'] = $form_id;

		array_walk(
			$atts,
			static function ( &$value, $key ) {
				if ( in_array( $key, [ 'id', 'class', 'akismet' ], true ) ) {
					$value = "$key:$value";

					return;
				}

				$value = "$key=\"$value\"";
			}
		);

		$updated_cf_hcap_sc = self::SHORTCODE . ' ' . implode( ' ', $atts );

		return str_replace( $cf7_hcap_shortcode, "[$updated_cf_hcap_sc]", $output );
	}

	/**
	 * Get entry.
	 *
	 * @param WPCF7_Submission $submission CF& submission instance.
	 *
	 * @return array
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function get_entry( WPCF7_Submission $submission ): array {
		$entry  = [
			'data' => [],
		];
		$emails = [];

		$data                   = $submission->get_posted_data();
		$contact_form           = $submission->get_contact_form();
		$form_id                = $contact_form->id();
		$post                   = get_post( $form_id );
		$entry['form_date_gmt'] = $post->post_modified_gmt ?? null;
		$entry['expected_id']   = $this->get_expected_id( $form_id );
		$form_tags              = $contact_form->scan_form_tags();

		foreach ( $form_tags as $form_tag ) {
			$type  = $form_tag->basetype;
			$name  = $form_tag->name;
			$value = $data[ $name ] ?? '';

			if ( 'email' === $type ) {
				// Native CF7 validation checks every value under a configured email tag.
				$emails = array_merge( $emails, wpcf7_array_flatten( $value ) );
			}

			if ( EntryData::has_sensitive_field( (string) $type, (string) $name ) ) {
				continue;
			}

			$entry['data'][ $name ] = $value;
		}

		$entry = EntryData::with_emails( $entry, $emails );

		if ( isset( $entry['data']['email'] ) ) {
			$entry['email'] = $entry['data']['email'];
		}

		return $entry;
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
}
