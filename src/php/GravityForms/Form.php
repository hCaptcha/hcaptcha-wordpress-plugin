<?php
/**
 * The Form class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\GravityForms;

use GF_Field;
use GFCommon;
use GFFormDisplay;
use GFFormsModel;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;

/**
 * Class Form
 */
class Form extends Base {
	/**
	 * Script handle.
	 */
	public const HANDLE = 'hcaptcha-gravity-forms';

	/**
	 * The hCaptcha error message.
	 *
	 * @var string|null
	 */
	protected ?string $error_message = null;

	/**
	 * Whether hCaptcha should be auto-added to any form.
	 *
	 * @var bool
	 */
	private bool $mode_auto = false;

	/**
	 * Whether hCaptcha can be embedded into form in the GF form editor.
	 *
	 * @var bool
	 */
	private bool $mode_embed = false;

	/**
	 * Current form id.
	 *
	 * @var int
	 */
	protected int $form_id = 0;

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
		$this->mode_auto  = hcaptcha()->settings()->is( 'gravity_status', 'form' );
		$this->mode_embed = hcaptcha()->settings()->is( 'gravity_status', 'embed' );

		if ( $this->mode_auto ) {
			add_filter( 'gform_submit_button', [ $this, 'add_hcaptcha' ], 20, 2 );
			add_filter( 'gform_next_button', [ $this, 'add_hcaptcha' ], 20, 2 );
		}

		add_filter( 'gform_form_after_open', [ $this, 'gform_open' ], 10, 2 );
		add_filter( 'gform_form_tag', [ $this, 'add_shared_widget' ], 10, 2 );
		add_filter( 'gform_get_form_filter', [ $this, 'gform_close' ], 10, 2 );
		add_filter( 'gform_get_form_save_confirmation_filter', [ $this, 'gform_close' ], 10, 2 );
		add_filter( 'gform_pre_render', [ $this, 'remove_native_captcha_fields' ] );
		add_filter( 'gform_pre_render', [ $this, 'prepare_shared_widget' ], 20 );
		add_filter( 'gform_pre_validation', [ $this, 'remove_native_captcha_fields' ] );
		add_filter( 'gform_pre_submission_filter', [ $this, 'remove_native_captcha_fields' ] );

		add_filter( 'gform_pre_process', [ $this, 'verify_draft' ] );
		add_filter( 'gform_multifile_upload_field', [ $this, 'verify_upload' ], 10, 2 );
		add_filter( 'gform_validation', [ $this, 'verify' ], 10, 2 );
		add_filter( 'gform_form_validation_errors', [ $this, 'form_validation_errors' ], 10, 2 );
		add_filter( 'gform_form_validation_errors_markup', [ $this, 'form_validation_errors_markup' ], 10, 2 );
		add_action( 'wp_head', [ $this, 'print_inline_styles' ], 20 );
		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
	}

	/**
	 * Save and Continue skips the normal validation filter.
	 *
	 * @param array|mixed $form Form resolved by Gravity Forms.
	 *
	 * @return array|mixed
	 */
	public function verify_draft( $form ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified below.
		if ( empty( $_POST['gform_save'] ) ) {
			return $form;
		}

		// Gravity Forms saves its own copy of the form when another callback returns nothing.
		$draft = is_array( $form ) ? $form : $this->get_submitted_form();

		if ( ! $this->mode_auto && ! $this->has_hcaptcha( $draft ) ) {
			return $form;
		}

		$error = API::verify_post( self::NONCE, self::ACTION, $this->get_expected_id( (int) ( $draft['id'] ?? 0 ) ) );

		if ( null !== $error ) {
			wp_die(
				esc_html( $error ),
				'',
				[
					'response'  => 403,
					'back_link' => true,
				]
			);
		}

		return $form;
	}

	/**
	 * Get the saved form that is being submitted.
	 *
	 * @return array
	 */
	private function get_submitted_form(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by the caller.
		$form_id = isset( $_POST['gform_submit'] ) ? absint( $_POST['gform_submit'] ) : 0;

		return (array) GFFormsModel::get_form_meta( $form_id );
	}

	/**
	 * Stop unverified uploads before Gravity Forms creates its temporary directory.
	 *
	 * @param mixed $field File upload field.
	 * @param array $form  Form resolved by Gravity Forms.
	 * @return mixed
	 */
	public function verify_upload( $field, array $form ) {
		if ( ! $this->mode_auto && ! $this->has_hcaptcha( $form ) ) {
			return $field;
		}

		// The entry screen in the admin has the same upload field, but no widget.
		if ( GFCommon::current_user_can_any( 'gravityforms_edit_entries' ) ) {
			return $field;
		}

		$error = API::verify_upload( self::NONCE, self::ACTION, $this->get_expected_id( (int) $form['id'] ) );
		if ( null !== $error ) {
			wp_send_json(
				[
					'status' => 'error',
					'error'  => [
						'code'    => 403,
						'message' => $error,
					],
				],
				403
			);
		}

		return $field;
	}

	/**
	 * Omit native reCAPTCHA fields on forms that receive our hCaptcha.
	 *
	 * @param array|mixed $form Gravity Forms form.
	 * @return array|mixed
	 */
	public function remove_native_captcha_fields( $form ) {
		if ( ! is_array( $form ) || ! isset( $form['fields'] ) || ! is_array( $form['fields'] ) ) {
			return $form;
		}

		$has_hcaptcha_field = false;

		foreach ( $form['fields'] as $field ) {
			if ( 'hcaptcha' === ( $field->type ?? '' ) ) {
				$has_hcaptcha_field = true;
				break;
			}
		}

		if ( ! $this->mode_auto && ! ( $this->mode_embed && $has_hcaptcha_field ) ) {
			return $form;
		}

		$form['fields'] = array_values(
			array_filter(
				$form['fields'],
				static function ( $field ): bool {
					return 'captcha' !== ( $field->type ?? '' );
				}
			)
		);

		return $form;
	}

	/**
	 * Keep one challenge outside the pages that Gravity Forms hides or replaces.
	 * Only the rendering copy changes. Verification still uses the saved fields.
	 *
	 * @param array|mixed $form Gravity Forms form.
	 *
	 * @return array|mixed
	 */
	public function prepare_shared_widget( $form ) {
		if ( ! is_array( $form ) || ( is_admin() && ! wp_doing_ajax() ) || ! GFCommon::has_pages( $form ) ) {
			return $form;
		}

		if ( empty( $form['save']['enabled'] ) && ! $this->has_file_upload( $form ) ) {
			return $form;
		}

		foreach ( $form['fields'] as $index => $field ) {
			if ( $this->mode_embed && $field instanceof Field ) {
				$form['hcaptcha_shared'] = $field;
				unset( $form['fields'][ $index ] );
				$form['fields'] = array_values( $form['fields'] );

				return $form;
			}

			$shortcode = $this->get_shortcode( $field->content ?? '' );
			if ( $shortcode ) {
				[ $tag, $offset ]                  = $shortcode;
				$form['hcaptcha_shared']           = $tag;
				$form['fields'][ $index ]          = clone $field;
				$form['fields'][ $index ]->content = substr_replace( $field->content, '', $offset, strlen( $tag ) );

				return $form;
			}
		}

		if ( $this->mode_auto ) {
			$form['hcaptcha_shared'] = true;
		}

		return $form;
	}

	/**
	 * Render the challenge inside the form before its paginated body.
	 *
	 * @param string|mixed $tag  Opening form tag.
	 * @param array        $form Gravity Forms form.
	 *
	 * @return string
	 */
	public function add_shared_widget( $tag, array $form ): string {
		$tag    = (string) $tag;
		$widget = $form['hcaptcha_shared'] ?? null;

		if ( ! $widget ) {
			return $tag;
		}

		if ( is_string( $widget ) ) {
			return $tag . do_shortcode( $widget );
		}

		return $tag . ( $widget instanceof Field ? $widget->get_field_input( $form ) : HCaptcha::form() );
	}

	/**
	 * Filter the `submit` button element HTML.
	 *
	 * @param string|mixed $button_input Button HTML.
	 * @param array        $form         Form data and settings.
	 *
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_hcaptcha( $button_input, array $form ): string {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $button_input;
		}

		if ( ! empty( $form['hcaptcha_shared'] ) || $this->has_hcaptcha( $form ) ) {
			return $button_input;
		}

		// If all remaining pages are conditional, this page may submit the form.
		$next_button = $this->get_possible_submit_button( $form );

		if ( $next_button && false === strpos( $button_input, $next_button ) ) {
			return $button_input;
		}

		if ( ! $next_button && 'gform_next_button' === current_filter() ) {
			return $button_input;
		}

		return HCaptcha::form() . $button_input;
	}

	/**
	 * Locate the active Next button when all later pages can be hidden.
	 *
	 * @param array $form Gravity Forms form.
	 */
	private function get_possible_submit_button( array $form ): string {
		$id      = (int) $form['id'];
		$current = GFFormDisplay::get_current_page( $id );
		$button  = '';

		foreach ( $form['fields'] ?? [] as $field ) {
			// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$page = (int) ( $field->pageNumber ?? 0 );

			if ( 'page' !== $field->type || $page <= $current ) {
				continue;
			}

			// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			if ( empty( $field->conditionalLogic ) ) {
				return '';
			}

			if ( $page === $current + 1 ) {
				$button = "gform_next_button_{$id}_{$field->id}";
			}
		}

		return $button;
	}

	/**
	 * Whether a file can be uploaded before submitting the form.
	 *
	 * @param array $form          Gravity Forms form.
	 * @param bool  $multiple_only Only check for asynchronous multi-file fields.
	 */
	private function has_file_upload( array $form, bool $multiple_only = false ): bool {
		foreach ( $form['fields'] ?? [] as $field ) {
			// Post images and custom fields can receive a file too.
			// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Gravity Forms field property.
			if ( $field instanceof \GF_Field_FileUpload && ( ! $multiple_only || ! empty( $field->multipleFiles ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Add hCaptcha args filter on opening the form.
	 *
	 * @param string|mixed $markup The current string to append.
	 * @param array        $form   The form being displayed.
	 *
	 * @return string
	 */
	public function gform_open( $markup, array $form ): string {
		$this->form_id = (int) ( $form['id'] ?? 0 );

		if ( $this->has_file_upload( $form, true ) ) {
			HCaptcha::enqueue_form_upload();
		}

		add_filter( 'hcap_form_args', [ $this, 'hcap_form_args' ] );

		return (string) $markup;
	}

	/**
	 * Remove hCaptcha args filter on closing the form.
	 *
	 * @param string|mixed $form_string The current form string.
	 * @param array        $form        The form being displayed.
	 *
	 * @return string
	 * @noinspection PhpMissingParamTypeInspection
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function gform_close( $form_string, $form ): string {
		$this->form_id = 0;

		remove_filter( 'hcap_form_args', [ $this, 'hcap_form_args' ] );

		return (string) $form_string;
	}

	/**
	 * Filter hCaptcha from args on the form.
	 *
	 * @param array|mixed $args Form arguments.
	 *
	 * @return array
	 */
	public function hcap_form_args( $args ): array {
		$args = (array) $args;

		return array_merge(
			$args,
			[
				'action'        => self::ACTION,
				'name'          => self::NONCE,
				// Gravity Forms expects an absolute source URL during Ajax validation.
				'nonce_referer' => false,
				'id'            => [
					'source'  => HCaptcha::get_class_source( __CLASS__ ),
					'form_id' => $this->form_id,
				],
			]
		);
	}

	/**
	 * Verify hCaptcha.
	 *
	 * @param array|mixed $validation_result      {
	 *                                            An array containing the validation properties.
	 *
	 * @type bool         $is_valid               The validation result.
	 * @type array        $form                   The form currently being validated.
	 * @type int          $failed_validation_page The number of the page that failed validation or the current page if
	 *       the form is valid.
	 *                                            }
	 *
	 * @param string      $context                The context for the current submission. Possible values: form-submit,
	 *                                            api-submit, api-validate.
	 *
	 * @return array|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function verify( $validation_result, string $context ) {
		$form_id = $this->get_form_id( (array) $validation_result );

		if ( ! $this->should_verify( $form_id, $validation_result['form'] ?? [] ) ) {
			return $validation_result;
		}

		$this->error_message = API::verify( $this->get_entry( $validation_result['form']['fields'], $form_id ) );

		GFCommon::log_debug(
			sprintf(
				'hCaptcha: form %d, validation=%s, siteverify.success=%s',
				$form_id,
				null === $this->error_message ? 'passed' : 'failed',
				wp_json_encode( API::get_siteverify_response()['success'] ?? null )
			)
		);

		if ( null === $this->error_message ) {
			return $validation_result;
		}

		$validation_result = (array) $validation_result;

		$validation_result['is_valid']                  = false;
		$validation_result['form']['validationSummary'] = '1';

		// Gravity Forms persists new single files even on invalid forms unless the field itself failed.
		foreach ( $validation_result['form']['fields'] as $field ) {
			$files = $this->get_pending_single_upload( $field );

			if ( ! $files ) {
				continue;
			}

			$field->failed_validation = true;

			// Older versions skip persistence but leave the rejected upload in the submission.
			if ( method_exists( $field, 'set_submission_files' ) ) {
				$files['new'] = [];
				$field->set_submission_files( $files );
			}
		}

		return $validation_result;
	}

	/**
	 * Get submission files only when a single-file field has a new upload.
	 *
	 * @param mixed $field Form field.
	 *
	 * @return array
	 */
	private function get_pending_single_upload( $field ): array {
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native Gravity Forms property.
		if ( ! $field instanceof \GF_Field_FileUpload || $field->multipleFiles || ! method_exists( $field, 'get_submission_files' ) ) {
			return [];
		}

		$files = $field->get_submission_files();

		return empty( $files['new'] ) ? [] : $files;
	}

	/**
	 * Filter validation errors array.
	 *
	 * @param array|mixed $errors List of validation errors.
	 * @param array       $form   The current form object.
	 *
	 * @return array|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function form_validation_errors( $errors, array $form ) {
		if ( null === $this->error_message ) {
			return $errors;
		}

		$errors = (array) $errors;

		$error['field_selector'] = '';
		$error['field_label']    = 'hCaptcha';
		$error['message']        = $this->error_message;

		$errors[] = $error;

		return $errors;
	}

	/**
	 * Filter validation errors markup.
	 *
	 * @param string|mixed $validation_errors_markup Validation errors markup.
	 * @param array        $form                     The current form object.
	 *
	 * @return string|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function form_validation_errors_markup( $validation_errors_markup, array $form ) {
		if ( null === $this->error_message ) {
			return $validation_errors_markup;
		}

		// Our empty field selector produces an empty href. A real field can also be named hCaptcha.
		return preg_replace_callback(
			'#<a\b[^>]*\shref\s*=\s*(?:""|\'\')[^>]*>\s*hCaptcha:\s*(?:(?!</a>).)*</a>#is',
			function (): string {
				return '<div>' . esc_html( $this->error_message ) . '</div>';
			},
			$validation_errors_markup,
			1
		);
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
	.gform_previous_button + .h-captcha {
		margin-top: 2rem;
	}

	.gform_footer.before .h-captcha[data-size="normal"] {
		margin-bottom: 3px;
	}

	.gform_footer.before .h-captcha[data-size="compact"] {
		margin-bottom: 0;
	}

	.gform_wrapper.gravity-theme .gform_footer,
	.gform_wrapper.gravity-theme .gform_page_footer {
		flex-wrap: wrap;
	}

	.gform_wrapper.gravity-theme .h-captcha,
	.gform_wrapper.gravity-theme .h-captcha {
		margin: 0;
		flex-basis: 100%;
	}

	.gform_wrapper.gravity-theme input[type="submit"],
	.gform_wrapper.gravity-theme input[type="submit"] {
		align-self: flex-start;
	}

	.gform_wrapper.gravity-theme .h-captcha ~ input[type="submit"],
	.gform_wrapper.gravity-theme .h-captcha ~ input[type="submit"] {
		margin: 1em 0 0 0 !important;
	}
';

		HCaptcha::css_display( $css );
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
			HCAPTCHA_URL . "/assets/js/hcaptcha-gravity-forms$min.js",
			[ 'jquery', 'wp-hooks' ],
			HCAPTCHA_VERSION,
			true
		);
	}

	/**
	 * Whether we should verify the hCaptcha.
	 *
	 * @param int   $form_id ID of the form being validated by Gravity Forms.
	 * @param array $form    Form being validated.
	 *
	 * @return bool
	 */
	private function should_verify( int $form_id, array $form = [] ): bool {
		// Nonce is checked in the \HCaptcha\Helpers\API::verify_post().
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST['gform_submit'] ) ) {
			// We are not in the Gravity Form submit process.
			return false;
		}

		// Nested children may authorize payments before their parent is submitted.
		if ( ! $this->should_verify_multipage( $form_id, $form ) ) {
			return false;
		}

		if ( $this->mode_auto ) {
			// In auto mode, verify all forms.
			return true;
		}

		if ( $this->has_hcaptcha( (array) GFFormsModel::get_form_meta( $form_id ) ) ) {
			// Verify only a form having hCaptcha field.
			return true;
		}

		return false;
	}

	/**
	 * Should verify hCaptcha for multipage form.
	 *
	 * @param int   $form_id Form ID.
	 * @param array $form    Form being validated.
	 *
	 * @return bool
	 */
	private function should_verify_multipage( int $form_id, array $form ): bool {
		$target_page_name = "gform_target_page_number_$form_id";
		$source_page_name = "gform_source_page_number_$form_id";

		// Nonce is checked in the \HCaptcha\Helpers\API::verify_post().
		// phpcs:disable WordPress.Security.NonceVerification.Missing

		$target_page = isset( $_POST[ $target_page_name ] ) ? (int) $_POST[ $target_page_name ] : 0;
		$source_page = isset( $_POST[ $source_page_name ] ) ? (int) $_POST[ $source_page_name ] : 0;
		$form_meta   = $form ?: (array) GFFormsModel::get_form_meta( $form_id );

		// Gravity Forms persists new single files on Next, even without an entry.
		foreach ( $form_meta['fields'] ?? [] as $field ) {
			if ( $this->get_pending_single_upload( $field ) ) {
				return true;
			}
		}

		// Plain page navigation needs no proof.
		return (
			0 === $target_page ||
			$target_page === $source_page ||
			GFFormDisplay::is_last_page( $form_meta ) ||
			! isset(
				$form_meta['pagination']['pages'][ $target_page - 1 ],
				$form_meta['pagination']['pages'][ $source_page - 1 ]
			)
		);
	}

	/**
	 * Whether form has hCaptcha.
	 *
	 * @param array $form Gravity Forms form.
	 *
	 * @return bool
	 */
	private function has_hcaptcha( array $form ): bool {
		foreach ( $form['fields'] ?? [] as $field ) {
			if ( ( $this->mode_embed && 'hcaptcha' === ( $field->type ?? '' ) ) || $this->get_shortcode( $field->content ?? '' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Find the first active shortcode and its byte offset, leaving escaped examples alone.
	 *
	 * @param string $content Field content.
	 */
	private function get_shortcode( string $content ): array {
		if ( false === strpos( $content, '[hcaptcha' ) || ! shortcode_exists( 'hcaptcha' ) ) {
			return [];
		}

		$regex = get_shortcode_regex( [ 'hcaptcha' ] );
		preg_match_all( "/$regex/", $content, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );

		foreach ( $matches as $match ) {
			if ( '[' !== $match[1][0] || ']' !== $match[6][0] ) {
				return $match[0];
			}
		}

		return [];
	}

	/**
	 * Get form id from the validation result.
	 *
	 * @param array $validation_result Validation result.
	 *
	 * @return int
	 */
	private function get_form_id( array $validation_result ): int {
		$form = (array) ( $validation_result['form'] ?? [] );

		return (int) ( $form['id'] ?? 0 );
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
			'source'  => HCaptcha::get_class_source( $this->mode_embed && $this->has_hcaptcha_field( $form_id ) ? Field::class : __CLASS__ ),
			'form_id' => $form_id,
		];
	}

	/**
	 * Whether the form has an embedded hCaptcha field.
	 *
	 * @param int $form_id Form id.
	 *
	 * @return bool
	 */
	private function has_hcaptcha_field( int $form_id ): bool {
		$form = GFFormsModel::get_form_meta( $form_id );

		if ( ! $form ) {
			return false;
		}

		foreach ( $form['fields'] as $field ) {
			$type = $field->type ?? '';

			if ( 'hcaptcha' === $type ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get entry.
	 *
	 * @param array $fields  Form data.
	 * @param int   $form_id Form id.
	 *
	 * @return array
	 */
	private function get_entry( array $fields, int $form_id ): array {
		$entry = [
			'nonce_name'         => self::NONCE,
			'nonce_action'       => self::ACTION,
			'h-captcha-response' => Request::filter_input( INPUT_POST, 'h-captcha-response' ) ?? '',
			'form_date_gmt'      => null, // GF does not support form updated date.
			'data'               => [],
			'expected_id'        => $this->get_expected_id( $form_id ),
		];

		$name   = [];
		$emails = [];

		foreach ( $fields as $field ) {
			$type  = $field->type;
			$label = $field->label;
			if ( $field instanceof \GF_Field_Repeater ) {
				$emails = array_merge( $emails, $this->repeater_emails( $field->fields, (array) $field->get_value_submission( [] ) ) );
				continue;
			}

			$email = 'email' === $type ? $this->get_value( $field ) : null;

			if ( null !== $email ) {
				$emails[] = $email;
			}

			if ( ! EntryData::is_content_field_type( (string) $type ) || EntryData::has_sensitive_field( (string) $label ) ) {
				continue;
			}

			$value = $email ?? $this->get_value( $field );

			if ( 'name' === $type ) {
				$name[] = $value;
			}

			EntryData::add_field( $entry['data'], (string) $label, $value, (string) $field->id );
		}

		EntryData::add_name( $entry['data'], $name );

		return EntryData::with_emails( $entry, $emails );
	}

	/**
	 * Get field value.
	 *
	 * @param GF_Field $field Field.
	 *
	 * @return string
	 */
	protected function get_value( GF_Field $field ): string {
		$id = $field->id;

		if ( $field->inputs ) {
			$value = [];

			foreach ( $field->inputs as $input ) {
				$input_id = 'input_' . str_replace( '.', '_', $input['id'] );
				$value[]  = Request::filter_input( INPUT_POST, $input_id ) ?? '';
			}
		} else {
			$value = Request::filter_input( INPUT_POST, 'input_' . $id ) ?? '';
		}

		return $this->normalize_value( $value );
	}

	/**
	 * Normalize field value.
	 *
	 * @param array|string $value Field value.
	 *
	 * @return string
	 */
	private function normalize_value( $value ): string {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		$values = array_map( [ $this, 'normalize_value' ], $value );

		return implode( ' ', array_filter( $values ) );
	}

	/**
	 * Use Gravity Forms row and confirmation input IDs, including nested repeaters.
	 *
	 * @param array $fields Saved children.
	 * @param array $rows   Hydrated values.
	 */
	private function repeater_emails( array $fields, array $rows ): array {
		$emails = [];
		foreach ( $fields as $child ) {
			if ( 'repeater' === $child->type ) {
				foreach ( $rows as $row ) {
					$emails = array_merge( $emails, $this->repeater_emails( $child->fields, (array) ( $row[ $child->id ] ?? [] ) ) );
				}
			} elseif ( 'email' === $child->type ) {
				$inputs = $child->get_repeater_inputs();
				$key    = $inputs[0]['id'] ?? $child->id;
				$emails = array_merge( $emails, array_column( $rows, $key ) );
			}
		}

		return $emails;
	}
}
