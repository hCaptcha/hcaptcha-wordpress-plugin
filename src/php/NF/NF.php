<?php
/**
 * NF form class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\NF;

use HCaptcha\DelayedScript\DelayedScript;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use HCaptcha\Helpers\Utils;
use HCaptcha\Main;

/**
 * Class NF
 * Support Ninja Forms.
 */
class NF implements Base {

	/**
	 * Dialog scripts and style handle.
	 */
	private const DIALOG_HANDLE = 'kagg-dialog';

	/**
	 * Script handle.
	 */
	private const HANDLE = 'hcaptcha-nf';

	/**
	 * Admin script handle.
	 */
	private const ADMIN_HANDLE = 'admin-nf';

	/**
	 * Script localization object.
	 */
	private const OBJECT = 'HCaptchaAdminNFObject';

	/**
	 * Native challenges replaced by the embedded hCaptcha field.
	 */
	private const NATIVE_FIELDS = [ 'recaptcha', 'recaptcha_v3', 'turnstile' ];

	/**
	 * Whether the current draft contains our embedded field.
	 *
	 * @var bool
	 */
	private bool $preview_has_hcaptcha = false;

	/**
	 * Form id.
	 *
	 * @var int
	 */
	protected int $form_id = 0;

	/**
	 * Saved hCaptcha field presence by form ID for this request.
	 *
	 * @var bool[]
	 */
	private array $has_hcaptcha = [];

	/**
	 * Templates dir.
	 *
	 * @var string
	 */
	protected string $templates_dir;

	/**
	 * Form shown, use this flag to run the script.
	 *
	 * @var boolean
	 */
	private bool $form_shown = false;

	/**
	 * IDs of the forms shown with the embedded field.
	 *
	 * @var int[]
	 */
	private array $shown_forms = [];

	/**
	 * Whether a native Ninja Forms hCaptcha field was shown.
	 *
	 * @var boolean
	 */
	private bool $native_form_shown = false;

	/**
	 * Whether another form on this page needs native reCAPTCHA.
	 *
	 * @var bool
	 */
	private bool $native_recaptcha_needed = false;

	/**
	 * Whether another form on this page needs native Turnstile.
	 *
	 * @var bool
	 */
	private bool $native_turnstile_needed = false;

	/**
	 * NF constructor.
	 */
	public function __construct() {
		$this->templates_dir = __DIR__ . '/templates/';

		$this->init_hooks();
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	public function init_hooks(): void {
		$name = Base::NAME;

		add_action( 'toplevel_page_ninja-forms', [ $this, 'admin_template' ], 11 );
		add_action( 'nf_admin_enqueue_scripts', [ $this, 'nf_admin_enqueue_scripts' ] );
		add_filter( 'ninja_forms_register_fields', [ $this, 'register_fields' ] );
		add_filter( 'ninja_forms_field_template_file_paths', [ $this, 'template_file_paths' ] );
		add_action( 'nf_get_form_id', [ $this, 'set_form_id' ] );
		add_action( 'wp_ajax_nf_fu_upload', [ $this, 'verify_upload' ], 0 );
		add_action( 'wp_ajax_nopriv_nf_fu_upload', [ $this, 'verify_upload' ], 0 );
		add_filter( "ninja_forms_localize_field_$name", [ $this, 'localize_field' ] );
		add_filter( "ninja_forms_localize_field_{$name}_preview", [ $this, 'localize_field' ] );
		add_filter( 'ninja_forms_localize_field_hcaptcha', [ $this, 'mark_native_field' ] );
		add_filter( 'ninja_forms_localize_field_hcaptcha_preview', [ $this, 'mark_native_field' ] );
		add_filter( 'ninja_forms_display_fields', [ $this, 'remove_other_captcha_fields' ], 20 );
		add_filter( 'ninja_forms_display_before_fields', [ $this, 'prepare_preview' ], 10, 3 );

		foreach ( self::NATIVE_FIELDS as $type ) {
			add_filter( 'ninja_forms_preview_display_type_' . $type, [ $this, 'show_native_preview_field' ] );
		}

		add_filter( 'ninja_forms_submit_data', [ $this, 'set_submission_form_id' ] );
		add_filter( 'ninja_forms_pre_validate_field_settings', [ $this, 'skip_other_captcha_validation' ] );
		add_filter( 'ninja_forms_run_action_type_recaptcha', [ $this, 'allow_other_captcha_action' ] );
		add_filter( 'ninja_forms_pre_enqueue_recaptcha_v3_js', [ $this, 'skip_other_captcha_script' ] );
		add_action( 'wp_print_footer_scripts', [ $this, 'nf_captcha_script' ], 9 );

		// Block native hCaptcha settings in the Ninja Forms plugin.
		add_action( 'ninja-forms_page_nf-settings', [ $this, 'before_nf_settings' ], 0 );
		add_action( 'ninja-forms_page_nf-settings', [ $this, 'after_nf_settings' ], 20 );
		add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
	}

	/**
	 * Bind uploads to the saved form and its file field before Ninja Forms handles the file.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function verify_upload(): void {
		$form_id   = absint( Request::filter_input( INPUT_POST, 'form_id' ) );
		$field_id  = absint( Request::filter_input( INPUT_POST, 'field_id' ) );
		$matched   = false;
		$protected = false;

		foreach ( Ninja_Forms()->form( $form_id )->get_fields() as $field ) {
			$type      = $field->get_setting( 'type' );
			$protected = $protected || Base::NAME === $type;

			if ( (int) $field->get_id() === $field_id ) {
				// The ID of a file field in a repeatable fieldset starts with the ID of the fieldset.
				$types   = 'repeater' === $type ? array_column( (array) $field->get_setting( 'fields' ), 'type' ) : [ $type ];
				$matched = in_array( 'file_upload', $types, true );
			}
		}

		if ( ! $matched ) {
			$this->refuse_upload( hcap_get_error_messages()['bad-signature'] );

			return;
		}

		if ( ! $protected ) {
			return;
		}

		$entry = [
			'expected_id' => $this->get_expected_id( $form_id ),
			'keep_fst'    => true,
		];
		$error = UploadGrant::verify( $entry, $field_id );

		if ( null !== $error ) {
			$this->refuse_upload( $error );
		}
	}

	/**
	 * Refuse a file in the format of Ninja Forms, which shows the error under the field.
	 *
	 * @param string $error Error message.
	 *
	 * @return void
	 */
	private function refuse_upload( string $error ): void {
		wp_send_json(
			[
				'data'   => [],
				'errors' => [ $error ],
				'debug'  => [],
			]
		);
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
	 * Hide native reCAPTCHA fields from protected Ninja Forms.
	 *
	 * @param array|mixed $fields Localized form fields.
	 * @return array|mixed
	 */
	public function remove_other_captcha_fields( $fields ) {
		if ( ! is_array( $fields ) || ( is_admin() && ! wp_doing_ajax() ) ) {
			return $fields;
		}

		if ( ! $this->replace_native_fields( $fields ) ) {
			return $fields;
		}

		foreach ( $fields as $key => $field ) {
			$type = $field['settings']['type'] ?? $field['type'] ?? '';

			if ( in_array( $type, self::NATIVE_FIELDS, true ) ) {
				unset( $fields[ $key ] );
			}
		}

		return array_values( $fields );
	}

	/**
	 * Ninja Forms previews bypass ninja_forms_display_fields and process one field at a time.
	 *
	 * @param string|mixed $content Output before the fields.
	 * @param int|string   $form_id Form ID.
	 * @param bool         $preview Whether Ninja Forms is displaying a draft.
	 *
	 * @return mixed
	 */
	public function prepare_preview( $content, $form_id, bool $preview = false ) {
		if ( $preview ) {
			$form   = get_user_option( 'nf_form_preview_' . $form_id );
			$fields = $form['fields'] ?? [];

			$this->preview_has_hcaptcha = is_array( $fields ) && $this->replace_native_fields( $fields );
		}

		return $content;
	}

	/**
	 * Respect the visibility chosen by other preview filters.
	 *
	 * @param bool|mixed $display Whether to display the native field.
	 *
	 * @return bool
	 */
	public function show_native_preview_field( $display ): bool {
		return $display && ! $this->preview_has_hcaptcha;
	}

	/**
	 * Keep scripts needed by other forms when replacing native challenges.
	 *
	 * @param array $fields Form fields.
	 */
	private function replace_native_fields( array $fields ): bool {
		if ( $this->has_field_type( $fields, [ Base::NAME ] ) ) {
			return true;
		}

		$this->native_recaptcha_needed = $this->native_recaptcha_needed || $this->has_field_type( $fields, [ 'recaptcha', 'recaptcha_v3' ] );
		$this->native_turnstile_needed = $this->native_turnstile_needed || $this->has_field_type( $fields, [ 'turnstile' ] );

		return false;
	}

	/**
	 * Check localized fields for any matching type.
	 *
	 * @param array $fields Field data.
	 * @param array $types  Field types.
	 * @return bool
	 */
	private function has_field_type( array $fields, array $types ): bool {
		foreach ( $fields as $field ) {
			if ( in_array( $field['settings']['type'] ?? $field['type'] ?? '', $types, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Capture the form being submitted before its fields and actions are checked.
	 *
	 * @param array|mixed $data Submission data.
	 * @return array
	 */
	public function set_submission_form_id( $data ): array {
		$data          = (array) $data;
		$this->form_id = absint( $data['id'] ?? 0 );

		return $data;
	}

	/**
	 * Skip native reCAPTCHA field validation; our field has its own verifier.
	 *
	 * @param array|mixed $field Field settings.
	 * @return array|mixed
	 */
	public function skip_other_captcha_validation( $field ) {
		if (
			is_array( $field ) &&
			in_array( $field['type'] ?? '', self::NATIVE_FIELDS, true ) &&
			$this->form_has_hcaptcha_field()
		) {
			$field['type'] = 'hcap-disabled-native-captcha';
		}

		return $field;
	}

	/**
	 * Skip the native v3 action on forms with an embedded hCaptcha field.
	 *
	 * @param bool|mixed $run Whether to run the action.
	 * @return bool
	 */
	public function allow_other_captcha_action( $run ): bool {
		return $run && ! $this->form_has_hcaptcha_field();
	}

	/**
	 * Skip loading native v3 script on forms with an embedded hCaptcha field.
	 *
	 * @param bool|mixed $skip Whether to skip the native script.
	 * @return bool
	 */
	public function skip_other_captcha_script( $skip ): bool {
		return $skip || $this->form_has_hcaptcha_field();
	}

	/**
	 * Check the saved Ninja Forms fields for our embedded field.
	 *
	 * @return bool
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function form_has_hcaptcha_field(): bool {
		if ( ! $this->form_id || ! function_exists( 'Ninja_Forms' ) ) {
			return false;
		}

		$form_id = $this->form_id;

		if ( isset( $this->has_hcaptcha[ $form_id ] ) ) {
			return $this->has_hcaptcha[ $form_id ];
		}

		$found = false;

		foreach ( Ninja_Forms()->form( $form_id )->get_fields() as $field ) {
			if ( Base::NAME === $field->get_setting( 'type' ) ) {
				$found = true;
				break;
			}
		}

		$this->has_hcaptcha[ $form_id ] = $found;

		return $found;
	}

	/**
	 * Display the template on the form edit page.
	 *
	 * @return void
	 */
	public function admin_template(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['form_id'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$template = file_get_contents( $this->templates_dir . 'fields-' . Base::NAME . '.html' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $template;
	}

	/**
	 * Add hCaptcha to the field data.
	 *
	 * @return void
	 */
	public function nf_admin_enqueue_scripts(): void {
		global $wp_scripts;

		// Add hCaptcha to the preloaded form data.
		$data = $wp_scripts->registered['nf-builder']->extra['data'] ?? '';

		if ( ! preg_match( '/var nfDashInlineVars = (.+);/', $data, $m ) ) {
			return;
		}

		$vars  = Utils::json_decode_arr( $m[1] );
		$found = false;

		foreach ( $vars['preloadedFormData']['fields'] as & $field ) {
			if ( Base::NAME === $field['type'] ) {
				$found             = true;
				$field['hcaptcha'] = preg_replace(
					'#class="([^"]*\bh-captcha\b[^"]*)"#',
					'class="$1" style="z-index: 2;"',
					$this->get_hcaptcha( $field['id'] )
				);

				break;
			}
		}

		unset( $field );

		if ( $found ) {
			$data = str_replace( $m[1], wp_json_encode( $vars ), $data );

			$wp_scripts->registered['nf-builder']->extra['data'] = $data;
		}

		// Enqueue admin script.
		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::DIALOG_HANDLE,
			constant( 'HCAPTCHA_URL' ) . "/assets/js/kagg-dialog$min.js",
			[],
			constant( 'HCAPTCHA_VERSION' ),
			true
		);

		wp_enqueue_style(
			self::DIALOG_HANDLE,
			constant( 'HCAPTCHA_URL' ) . "/assets/css/kagg-dialog$min.css",
			[],
			constant( 'HCAPTCHA_VERSION' )
		);

		wp_enqueue_script(
			self::ADMIN_HANDLE,
			HCAPTCHA_URL . "/assets/js/admin-nf$min.js",
			[ self::DIALOG_HANDLE ],
			HCAPTCHA_VERSION,
			true
		);

		wp_localize_script(
			self::ADMIN_HANDLE,
			self::OBJECT,
			[
				'onlyOne'   => __( 'Only one hCaptcha field allowed.', 'hcaptcha-for-forms-and-more' ),
				'OKBtnText' => __( 'OK', 'hcaptcha-for-forms-and-more' ),
			]
		);
	}

	/**
	 * Filter ninja_forms_register_fields.
	 *
	 * @param array|mixed $fields Fields.
	 *
	 * @return array
	 */
	public function register_fields( $fields ): array {
		$fields = (array) $fields;

		$index = array_search( 'recaptcha', array_keys( $fields ), true );
		$index = false === $index ? count( $fields ) : $index;

		return array_merge(
			array_slice( $fields, 0, $index ),
			[ Base::NAME => new Field() ],
			array_slice( $fields, $index )
		);
	}

	/**
	 * Add a template file path.
	 *
	 * @param array|mixed $paths Paths.
	 *
	 * @return array
	 */
	public function template_file_paths( $paths ): array {
		$paths = (array) $paths;

		$paths[] = $this->templates_dir;

		return $paths;
	}

	/**
	 * Get form id.
	 *
	 * @param int|mixed $form_id Form id.
	 *
	 * @return void
	 */
	public function set_form_id( $form_id ): void {
		$form_id = (int) $form_id;

		$this->form_id = $form_id;
	}

	/**
	 * Filter ninja_forms_localize_field_hcaptcha-for-ninja-forms.
	 *
	 * @param array|mixed $field Field.
	 *
	 * @return array
	 */
	public function localize_field( $field ): array {
		$field = (array) $field;

		$field['settings']['hcaptcha'] = $this->get_hcaptcha( $field['id'] );

		// Mark hCaptcha as shown in any case. Needed on the preview page.
		$this->form_shown    = true;
		$this->shown_forms[] = $this->form_id;

		return $field;
	}

	/**
	 * Track native hCaptcha fields so their frontend script remains available.
	 *
	 * @param array|mixed $field Field.
	 *
	 * @return mixed
	 */
	public function mark_native_field( $field ) {
		$this->native_form_shown = true;

		return $field;
	}

	/**
	 * Get hCaptcha.
	 *
	 * @param int|string $field_id Field id.
	 *
	 * @return string
	 */
	private function get_hcaptcha( $field_id ): string {
		$hcaptcha_id = uniqid( 'hcaptcha-nf-', true );

		// Nonce is checked by Ninja forms.
		$hcaptcha = HCaptcha::form( [ 'id' => $this->get_expected_id( $this->form_id ) ] );

		return str_replace(
			'<h-captcha',
			'<h-captcha id="' . $hcaptcha_id . '" data-fieldId="' . $field_id . '"',
			$hcaptcha
		);
	}

	/**
	 * Enqueue script.
	 *
	 * @return void
	 */
	public function nf_captcha_script(): void {
		if ( ! $this->form_shown ) {
			return;
		}

		if ( has_action( 'wp_ajax_nopriv_nf_fu_get_new_nonce' ) ) {
			HCaptcha::enqueue_form_upload();
			$this->print_upload_templates();
		}

		$min = hcap_min_suffix();

		wp_register_script(
			self::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-nf$min.js",
			[ 'jquery', Main::HANDLE, 'nf-front-end', 'nf-front-end-deps' ],
			HCAPTCHA_VERSION,
			true
		);

		DelayedScript::enqueue( self::HANDLE );

		if ( ! $this->native_recaptcha_needed ) {
			wp_dequeue_script( 'nf-google-recaptcha' );
		}

		if ( ! $this->native_turnstile_needed ) {
			wp_dequeue_script( 'nf-cloudflare-turnstile' );
		}

		if ( ! $this->native_form_shown ) {
			// Ninja Forms enqueues its hCaptcha script on preview pages without a native field.
			wp_dequeue_script( 'nf-hcaptcha' );
		}
	}

	/**
	 * Print hCaptcha for the files of each form.
	 *
	 * The Multi-Part add-on keeps only the current part of a form on the page. The hCaptcha field can be in another one.
	 *
	 * @return void
	 */
	private function print_upload_templates(): void {
		foreach ( array_unique( $this->shown_forms ) as $form_id ) {
			// A file needs a timing token as old as the page.
			$template = HCaptcha::form( [ 'id' => $this->get_expected_id( $form_id ) ] ) . '<input type="hidden" name="hcap_fst_token">';

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<div id="hcaptcha-nf-upload-' . $form_id . '" style="display: none;">' . "\n$template\n</div>\n";
		}
	}

	/**
	 * Before Ninja Forms settings.
	 */
	public function before_nf_settings(): void {
		ob_start();
	}

	/**
	 * After Ninja Forms settings.
	 * Block native hCaptcha settings.
	 */
	public function after_nf_settings(): void {
		$output = (string) ob_get_clean();

		$notice = HCaptcha::get_hcaptcha_plugin_notice();

		ob_start();

		?>
		<div class="postbox">
			<h3 class="hndle">
				<span><?php esc_html_e( 'hCaptcha Settings', 'hcaptcha-for-forms-and-more' ); ?></span>
			</h3>
			<div class="inside">
				<div class="hcaptcha-notice-label"><?php echo wp_kses_post( $notice['label'] ); ?></div>
				<div class="hcaptcha-notice-description"><?php echo wp_kses_post( $notice['description'] ); ?></div>
			</div>
		</div>
		<?php

		$notice_section = ob_get_clean();

		$search = '<div id="ninja_forms_metabox_hcaptcha_settings"';

		// Block native output and add our notice.
		$output = str_replace(
			$search,
			$notice_section . $search . ' style="display:none;"',
			$output
		);

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $output;
	}

	/**
	 * Enqueue admin scripts.
	 *
	 * @return void
	 */
	public function admin_enqueue_scripts(): void {
		$min = hcap_min_suffix();

		wp_enqueue_style(
			self::ADMIN_HANDLE,
			constant( 'HCAPTCHA_URL' ) . "/assets/css/admin-nf$min.css",
			[],
			constant( 'HCAPTCHA_VERSION' )
		);
	}
}
