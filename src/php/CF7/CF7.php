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
use WPCF7_FormTagsManager;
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
	 * Templates being rendered, including nested forms.
	 *
	 * @var array
	 */
	private array $form_templates = [];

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
		add_filter( 'wpcf7_form_hidden_fields', [ $this, 'prepare_form_template' ] );
		add_filter( 'wpcf7_form_elements', [ $this, 'render_form_template' ], 20 );
		add_filter( 'hcap_cf7_form_template', [ $this, 'get_form_template' ], 10, 2 );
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
		global $shortcode_tags;

		$output = (string) $output;

		if ( 'wpb-pcf-button' === $tag && '' !== $output ) {
			// The popup requests its form after the page footer has already run.
			$this->form_shown      = true;
			hcaptcha()->form_shown = true;

			return $output;
		}

		if ( ! in_array( $tag, [ 'contact-form-7', 'contact-form' ], true ) ) {
			return $output;
		}

		// Jetpack also registers the legacy [contact-form] shortcode.
		if ( 'contact-form' === $tag && 'wpcf7_contact_form_tag_func' !== ( $shortcode_tags[ $tag ] ?? null ) ) {
			return $output;
		}

		if ( false !== strpos( $output, ' ' . CF7Apps::WIDGET_ATTRIBUTE . '>' ) ) {
			// CF7 Apps provides its own hCaptcha.
			return $output;
		}

		if ( ! $this->mode_auto || false !== strpos( $output, '<span class="wpcf7-form-control-wrap" data-name="' . self::DATA_NAME . '">' ) ) {
			return $output;
		}

		$form_id       = $this->get_form_id( $output, (array) $attr );
		$cf7_hcap_form = $this->cf7_hcaptcha_shortcode( [ 'form_id' => $form_id ] );
		// Stay inside one opening tag and skip quoted attribute values.
		$submit_button = '~(<(?:input|button)(?=\s)(?:[^<>"\'\s]++|"[^"]*"|\'[^\']*\'|\s)*?\stype\s*=\s*(?:"submit"|\'submit\'|submit(?=[\s/>])))~i';

		$this->form_shown = true;

		return preg_replace_callback(
			$submit_button,
			static function ( array $matches ) use ( $cf7_hcap_form ): string {
				return $cf7_hcap_form . $matches[1];
			},
			$output
		);
	}

	/**
	 * Mark trusted template tags before CF7 inserts submitted field values.
	 *
	 * @param array|mixed $hidden_fields CF7 hidden fields.
	 *
	 * @return array
	 */
	public function prepare_form_template( $hidden_fields ): array {
		$hidden_fields = (array) $hidden_fields;
		$contact_form  = WPCF7_ContactForm::get_current();

		if ( ! $contact_form ) {
			return $hidden_fields;
		}

		$properties       = $contact_form->get_properties();
		$restore_template = (string) $properties['form'];
		$template         = $this->get_form_template( $restore_template, $contact_form );
		$replace_rsc      = $this->mode_replace && self::template_has_tag( $template, 'captchac' ) && self::template_has_tag( $template, 'captchar' );
		$widgets          = [];
		$form_id          = (int) $contact_form->id();
		$prepared         = self::map_template_tags(
			$template,
			function ( array $matches ) use ( &$widgets, $form_id, $replace_rsc ): string {
				$tag = rtrim( $matches[2], '*' );

				if ( self::SHORTCODE !== $tag && ( ! $this->mode_replace || ! in_array( $tag, [ 'captchac', 'captchar' ], true ) ) ) {
					return $matches[0];
				}

				if ( '[' === $matches[1] && ']' === $matches[4] ) {
					return substr( $matches[0], 1, -1 );
				}

				if ( 'captchar' === $tag || ! ( $this->mode_embed || $replace_rsc ) ) {
					return $matches[1] . $matches[4];
				}

				$attributes            = preg_replace( '/(id|class|akismet)\s*:\s*([\w-]+)/', '$1:$2', $matches[3] );
				$attributes            = preg_replace( '~/\s*$~', '', $attributes );
				$attributes            = (array) shortcode_parse_atts( $attributes );
				$attributes['form_id'] = $form_id;
				$marker                = 'hcap_cf7_' . str_replace( '-', '', wp_generate_uuid4() );
				$widgets[ $marker ]    = $attributes;

				return $matches[1] . $marker . $matches[4];
			}
		);

		$this->form_templates[] = [
			'contact_form' => $contact_form,
			'template'     => $template,
			'restore'      => $prepared === $restore_template ? null : $restore_template,
			'widgets'      => $widgets,
		];

		if ( $prepared !== $restore_template ) {
			$properties['form'] = $prepared;
			$contact_form->set_properties( $properties );
		}

		return $hidden_fields;
	}

	/**
	 * Restore the template and render only markers created for this form.
	 *
	 * @param string|mixed $output Rendered CF7 form elements.
	 *
	 * @return string
	 */
	public function render_form_template( $output ): string {
		$output  = (string) $output;
		$context = array_pop( $this->form_templates );

		if ( ! $context ) {
			return $output;
		}

		if ( null !== $context['restore'] ) {
			$properties         = $context['contact_form']->get_properties();
			$properties['form'] = $context['restore'];
			$context['contact_form']->set_properties( $properties );
		}

		if ( ! $context['widgets'] ) {
			return $output;
		}

		$cf7_apps = false !== strpos( $output, ' ' . CF7Apps::WIDGET_ATTRIBUTE . '>' );
		$pattern  = '~' . implode( '|', array_keys( $context['widgets'] ) ) . '~';

		return preg_replace_callback(
			$pattern,
			function ( array $matches ) use ( $context, $cf7_apps ): string {
				return $cf7_apps ? '' : $this->cf7_hcaptcha_shortcode( $context['widgets'][ $matches[0] ] );
			},
			$output
		);
	}

	/**
	 * Get the original template even during a nested render of the same form.
	 *
	 * @param string|mixed      $template     Current template.
	 * @param WPCF7_ContactForm $contact_form Contact form.
	 *
	 * @return string
	 */
	public function get_form_template( $template, WPCF7_ContactForm $contact_form ): string {
		foreach ( array_reverse( $this->form_templates ) as $context ) {
			if ( $context['contact_form'] === $contact_form && null !== $context['restore'] ) {
				return $context['template'];
			}
		}

		return (string) $template;
	}

	/**
	 * Whether a trusted template contains an actual embedded hCaptcha field.
	 *
	 * @param string $template Form template.
	 *
	 * @return bool
	 */
	public static function has_embedded_tag( string $template ): bool {
		return self::template_has_tag( $template, self::SHORTCODE );
	}

	/**
	 * Visit only template text, excluding attributes and field or script contents.
	 *
	 * @param string   $template Form template.
	 * @param callable $callback Template tag callback.
	 *
	 * @return string
	 */
	private static function map_template_tags( string $template, callable $callback ): string {
		$parts   = wp_html_split( $template );
		$content = '';
		$pattern = self::get_tag_pattern( $template );

		foreach ( $parts as &$part ) {
			if ( isset( $part[0] ) && '<' === $part[0] ) {
				if ( preg_match( '~^<(/?)(textarea|select|option|script|style|title|xmp|iframe|noembed|noframes|plaintext)\b~i', $part, $matches ) ) {
					$name = strtolower( $matches[2] );

					if ( '' === $content && '' === $matches[1] && ! preg_match( '~/\s*>$~', $part ) ) {
						$content = $name;
					} elseif ( $name === $content && '/' === $matches[1] ) {
						$content = '';
					}
				}

				continue;
			}

			if ( '' === $content ) {
				$part = preg_replace_callback( $pattern, $callback, $part ) ?? $part;
			}
		}

		return implode( '', $parts );
	}

	/**
	 * Get the pattern of a form tag.
	 * Like in CF7, any tag ends at the first closing bracket, even if a quote is left open.
	 *
	 * @param string $template Form template.
	 *
	 * @return string
	 */
	private static function get_tag_pattern( string $template ): string {
		// Consume other form tags too, so field defaults cannot become widgets.
		$types = array_merge(
			WPCF7_FormTagsManager::get_instance()->collect_tag_types(),
			[ self::SHORTCODE, 'captchac', 'captchar' ]
		);
		$types = implode( '|', array_map( 'preg_quote', $types ) );

		// A template with broken UTF-8 matches nothing in the Unicode mode.
		$unicode     = function_exists( 'wpcf7_get_unicode_whitespaces' ) && preg_match( '//u', $template );
		$whitespaces = $unicode ? wpcf7_get_unicode_whitespaces() : '\s';

		return '~(\[?)\[((?:' . $types . ')\*?)(?=[' . $whitespaces . '/\]])([^\]]*+)\](\]?)~' . ( $unicode ? 'u' : '' );
	}

	/**
	 * Check for an unescaped tag in trusted template text.
	 *
	 * @param string $template Form template.
	 * @param string $tag      Tag name.
	 *
	 * @return bool
	 */
	private static function template_has_tag( string $template, string $tag ): bool {
		$found = false;
		self::map_template_tags(
			$template,
			static function ( array $matches ) use ( &$found, $tag ): string {
				if ( rtrim( $matches[2], '*' ) === $tag && ! ( '[' === $matches[1] && ']' === $matches[4] ) ) {
					$found = true;
				}

				return $matches[0];
			}
		);

		return $found;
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
		$attr           = $this->parse_cf7_attributes( (array) $attr );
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
	 * Convert positional CF7 options to shortcode attributes.
	 *
	 * @param array $attr Shortcode attributes.
	 *
	 * @return array
	 */
	private function parse_cf7_attributes( array $attr ): array {
		if ( isset( $attr['id'] ) && is_string( $attr['id'] ) ) {
			$attr['cf7-id'] = $attr['id'];
			unset( $attr['id'] );
		}

		if ( isset( $attr['class'] ) && is_string( $attr['class'] ) ) {
			$attr['cf7-class'] = trim( ( $attr['cf7-class'] ?? '' ) . ' ' . $attr['class'] );
			unset( $attr['class'] );
		}

		foreach ( $attr as $key => $value ) {
			if ( ! preg_match( '/^(id|class):([\w-]+)/', $value, $matches ) ) {
				continue;
			}

			if ( 'class' === $matches[1] ) {
				$attr['cf7-class'] = trim( ( $attr['cf7-class'] ?? '' ) . ' ' . $matches[2] );
			} else {
				$attr['cf7-id'] = $matches[2];
			}

			unset( $attr[ $key ] );
		}

		return $attr;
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

		if (
			! $this->mode_auto &&
			! ( $this->mode_embed && $this->has_field( $submission, self::FIELD_TYPE ) ) &&
			! ( $this->mode_replace && self::has_rsc_tag( $submission->get_contact_form(), 'captchar' ) )
		) {
			return $result;
		}

		$entry = $this->get_entry( $submission );

		if ( $this->is_verified_by_cf7_apps( (array) $tag ) ) {
			// CF7 Apps has already redeemed the single-use response, but it does not know our sender restrictions.
			$captcha_result = API::verify_sender( $entry );
			$field_name     = CF7Apps::DATA_NAME;
		} else {
			$captcha_result = API::verify( $entry );
			$field_name     = self::DATA_NAME;
		}

		if ( null !== $captcha_result ) {
			return $this->get_invalidated_result( $result, $captcha_result, $field_name );
		}

		return $result;
	}

	/**
	 * Whether CF7 Apps verifies the hCaptcha response of the submitted form.
	 *
	 * @param WPCF7_FormTag[]|array $tags Form tags.
	 *
	 * @return bool
	 */
	private function is_verified_by_cf7_apps( array $tags ): bool {
		$cf7_apps = hcaptcha()->get( CF7Apps::class );

		return (
			$cf7_apps instanceof CF7Apps &&
			$cf7_apps->is_enabled() &&
			in_array( CF7Apps::TAG, array_column( $tags, 'type' ), true )
		);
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

		if ( self::FIELD_TYPE === $type && self::has_embedded_tag( $this->get_form_template( (string) $contact_form->prop( 'form' ), $contact_form ) ) ) {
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
	public static function has_rsc_tag( WPCF7_ContactForm $contact_form, string $tag ): bool {
		return self::template_has_tag( (string) $contact_form->prop( 'form' ), $tag );
	}

	/**
	 * Get an invalidated result.
	 *
	 * @param WPCF7_Validation|mixed $result         Result.
	 * @param string|null            $captcha_result hCaptcha result.
	 * @param string                 $field_name     Name of the field showing the error.
	 *
	 * @return WPCF7_Validation|mixed
	 * @noinspection PhpMissingParamTypeInspection
	 */
	private function get_invalidated_result( $result, $captcha_result = '', string $field_name = self::DATA_NAME ) {
		if ( '' === $captcha_result ) {
			$captcha_result = hcap_get_error_messages()['empty'];
		}

		$result->invalidate(
			[
				'type' => self::FIELD_TYPE,
				'name' => $field_name,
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

		// Brevo maps all submitted names, not only CF7 email tags, to its EMAIL attribute.
		$brevo = $contact_form->prop( 'sendinblue' );
		if ( ( ! empty( $brevo['enable_contact_list'] ) || ! empty( $brevo['enable_transactional_email'] ) ) && function_exists( 'wpcf7_sendinblue_collect_parameters' ) ) {
			$params   = wpcf7_sendinblue_collect_parameters();
			$emails[] = $params['EMAIL'] ?? '';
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
