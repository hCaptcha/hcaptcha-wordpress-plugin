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

namespace HCaptcha\FluentForm;

use FluentForm\App\Helpers\Helper;
use FluentForm\App\Models\Form as FluentForm;
use FluentForm\App\Modules\Form\FormFieldsParser;
use FluentForm\Framework\Helpers\ArrayHelper;
use HCaptcha\Abstracts\LoginBase;
use HCaptcha\DelayedScript\DelayedScript;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Utils;
use HCaptcha\Main;
use stdClass;
use WP_User;

/**
 * Class Form
 *
 * Can be used as a login form also.
 */
class Form extends LoginBase {

	/**
	 * Nonce action.
	 */
	protected const ACTION = 'hcaptcha_fluentform';

	/**
	 * Nonce name.
	 */
	protected const NONCE = 'hcaptcha_fluentform_nonce';

	/**
	 * Script handle.
	 */
	private const HANDLE = 'hcaptcha-fluentform';

	/**
	 * Admin script handle.
	 */
	private const ADMIN_HANDLE = 'admin-fluentform';

	/**
	 * Script localization object.
	 */
	private const OBJECT = 'HCaptchaFluentFormObject';

	/**
	 * Fluent Forms conversational script handle.
	 */
	private const FLUENT_FORMS_CONVERSATIONAL_HANDLE = 'fluent_forms_conversational_form';

	/**
	 * Conversational form id.
	 *
	 * @var int
	 */
	protected int $form_id = 0;

	/**
	 * Form shown, use this flag to run the script.
	 *
	 * @var boolean
	 */
	private bool $form_shown = false;

	/**
	 * IDs of conversational forms rendered on this page.
	 *
	 * @var int[]
	 */
	private array $conversational_ids = [];

	/**
	 * Verified credentials awaiting a successful native submission.
	 *
	 * @var array<int, WP_User>
	 */
	private array $pending_login_users = [];

	/**
	 * ID of the form whose native reCAPTCHA or Turnstile is rendered or checked now.
	 *
	 * Set only for a form that hCaptcha does not verify in this request.
	 *
	 * @var int
	 */
	private int $native_captcha_form_id = 0;

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	protected function init_hooks(): void {
		add_filter( 'pre_option', [ $this, 'pre_option' ], 10, 3 );
		add_filter( 'fluentform/rendering_field_html_hcaptcha', [ $this, 'render_field_hcaptcha' ], 10, 3 );
		add_action( 'fluentform/render_item_submit_button', [ $this, 'add_hcaptcha' ], 9, 2 );
		add_action( 'fluentform/starting_file_upload', [ $this, 'verify_upload' ], 0, 2 );
		add_action( 'fluentform/starting_file_processing', [ $this, 'verify_promotion' ], 0, 4 );
		add_action( 'fluentform/validation_errors', [ $this, 'verify' ], 10, 4 );
		add_action( 'fluentform/submission_inserted', [ $this, 'submission_inserted' ], 10, 3 );
		add_filter( 'fluentform/rendering_form', [ $this, 'fluentform_rendering_form_filter' ] );
		add_filter( 'fluentform/has_hcaptcha', [ $this, 'fluentform_has_hcaptcha' ] );
		add_filter( 'fluentform/disable_captcha', [ $this, 'disable_other_captcha' ], 10, 3 );
		add_filter( 'fluentform/rendering_field_data_recaptcha', [ $this, 'select_native_captcha_form' ], PHP_INT_MAX, 2 );
		add_filter( 'fluentform/rendering_field_data_turnstile', [ $this, 'select_native_captcha_form' ], PHP_INT_MAX, 2 );
		add_filter( 'hcap_mask_native_captcha', [ $this, 'mask_native_captcha' ], 10, 2 );
		add_action( 'fluentform/after_form_render', [ $this, 'reset_native_captcha_form' ] );
		add_filter( 'hcap_print_hcaptcha_scripts', [ $this, 'print_hcaptcha_scripts' ], 0 );
		add_action( 'wp_print_footer_scripts', [ $this, 'print_footer_scripts' ], 9 );
		add_filter( 'script_loader_tag', [ $this, 'add_type_module' ], 10, 3 );
		add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
		add_action( 'wp_head', [ $this, 'print_inline_styles' ], 20 );
	}

	/**
	 * Skip Fluent Forms' validation where the hCaptcha plugin validates the submission.
	 *
	 * The hCaptcha plugin replaces Fluent Forms' own hCaptcha field. A native
	 * reCAPTCHA or Turnstile stays in force on a form that hCaptcha does not verify:
	 * a login form below the login threshold, or a form excluded from protection.
	 *
	 * @param bool|mixed   $disabled Whether validation is already disabled.
	 * @param object|mixed $form     Submitted form.
	 * @param string       $type     CAPTCHA provider.
	 * @return bool
	 */
	public function disable_other_captcha( $disabled, $form, string $type ): bool {
		if ( $disabled || 'hcaptcha' === $type ) {
			return true;
		}

		if ( ! in_array( $type, [ 'recaptcha', 'turnstile' ], true ) ) {
			return false;
		}

		// Fluent Forms reads its CAPTCHA keys right after this filter.
		$this->native_captcha_form_id = $this->keeps_native_captcha( $form ) ? (int) $form->id : 0;

		return 0 === $this->native_captcha_form_id;
	}

	/**
	 * Select the form whose native CAPTCHA field Fluent Forms renders next.
	 *
	 * @param array|mixed  $data Field data.
	 * @param object|mixed $form Rendered form.
	 * @return array|mixed
	 */
	public function select_native_captcha_form( $data, $form ) {
		$this->native_captcha_form_id = $this->keeps_native_captcha( $form ) ? (int) $form->id : 0;

		return $data;
	}

	/**
	 * Keep the native Fluent Forms CAPTCHA keys for the selected form.
	 *
	 * @param bool|mixed $mask     Whether to mask the native setting.
	 * @param array      $surfaces Protected surfaces controlled by the setting.
	 * @return bool
	 */
	public function mask_native_captcha( $mask, array $surfaces ): bool {
		return (bool) $mask && ! ( $this->native_captcha_form_id && in_array( 'fluent_form', $surfaces, true ) );
	}

	/**
	 * Mask the native keys again after a form is rendered.
	 *
	 * @return void
	 */
	public function reset_native_captcha_form(): void {
		$this->native_captcha_form_id = 0;
	}

	/**
	 * Whether a form is a Fluent Forms conversational form.
	 *
	 * @param int $form_id Form ID.
	 * @return bool
	 */
	protected function is_conversational_form( int $form_id ): bool {
		return class_exists( Helper::class ) && Helper::isConversionForm( $form_id );
	}

	/**
	 * Whether a form keeps its native CAPTCHA because hCaptcha does not verify it in this request.
	 *
	 * @param object|mixed $form Form.
	 * @return bool
	 */
	private function keeps_native_captcha( $form ): bool {
		$form_id = is_object( $form ) ? (int) ( $form->id ?? 0 ) : 0;

		// A conversational form never renders the native field, so its token is always missing.
		if ( ! $form_id || $this->is_conversational_form( $form_id ) ) {
			return false;
		}

		$id = $this->get_form_expected_id( $form_id );

		/** This filter is documented in src/php/Helpers/HCaptcha.php. */
		if ( ! apply_filters( 'hcap_protect_form', true, $id['source'], $id['form_id'] ) ) {
			return true;
		}

		return $this->is_login_form( $form ) && ! $this->is_login_limit_exceeded();
	}

	/**
	 * Filters the value of an existing option before it is retrieved.
	 *
	 * @param mixed        $pre_option    The value to return instead of the option value.
	 * @param string|mixed $option        Option name.
	 * @param mixed        $default_value The fallback value to return if the option does not exist.
	 *
	 * @return mixed
	 *
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function pre_option( $pre_option, $option, $default_value ) {
		if ( '_fluentform_hCaptcha_details' === $option ) {
			$settings = hcaptcha()->settings();

			// Fluent Forms exposes this option to settings delegates. API::verify() reads the secret itself.
			return [ 'siteKey' => $settings ? $settings->get_site_key() : '' ];
		}

		if ( '_fluentform_hCaptcha_keys_status' === $option ) {
			return '1';
		}

		return $pre_option;
	}

	/**
	 * Replace Fluent Forms hCaptcha field.
	 * Works for embedded hCaptcha field.
	 *
	 * @param string|mixed $html The hCaptcha field HTML.
	 * @param array        $data Field data.
	 * @param stdClass     $form Form.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 * @noinspection UnnecessaryCastingInspection
	 */
	public function render_field_hcaptcha( $html, array $data, stdClass $form ): string {
		$html = (string) $html;

		$this->form_id = (int) $form->id;

		$search = 'ff-el-input--content';
		$html   = str_replace(
			[ $search, "name='h-captcha-response'" ],
			[ $search . ' ff-el-input--hcaptcha', '' ],
			$html
		);

		$hcaptcha = $this->get_hcaptcha();

		// Do not use the widget as a replacement string. See HCaptcha::insert_before().
		return (string) preg_replace_callback(
			'#<div\s*data-sitekey.*?</div>#s',
			static function () use ( $hcaptcha ): string {
				return $hcaptcha;
			},
			$html
		);
	}

	/**
	 * Insert hCaptcha before the 'submit' button.
	 * Works for auto-added hCaptcha.
	 *
	 * @param array|mixed $submit_button Form data and settings.
	 * @param stdClass    $form          Form data and settings.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_hcaptcha( $submit_button, stdClass $form ): void {
		$submit_button = (array) $submit_button;

		// Do not add if the form has its own hcaptcha.
		if ( $this->has_own_hcaptcha( $form ) ) {
			return;
		}

		$this->form_id = (int) ( $form->id ?? 0 );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $this->get_hcaptcha_wrapped();
	}

	/**
	 * Filter errors during form validation.
	 *
	 * @param array|mixed $errors Errors.
	 * @param array       $data   Sanitized entry fields.
	 * @param FluentForm  $form   Form data and settings.
	 * @param array       $fields Form fields.
	 *
	 * @return array
	 * @noinspection PhpUnusedParameterInspection
	 * @noinspection PhpUndefinedMethodInspection
	 * @noinspection PhpUndefinedFieldInspection
	 */
	public function verify( $errors, array $data, FluentForm $form, array $fields ): array {
		$errors = (array) $errors;

		// Fluent Forms has checked its native CAPTCHA by now.
		$this->reset_native_captcha_form();

		$form_id               = (int) $form->id;
		$login_user            = null;
		$requires_verification = true;

		unset( $this->pending_login_users[ $form_id ] );

		if ( $this->is_login_form( $form ) ) {
			// A password comparison cannot remove this submission's existing challenge requirement.
			$requires_verification = $this->is_login_limit_exceeded();
			$email                 = (string) ArrayHelper::get( $data, 'email' );
			$password              = (string) ArrayHelper::get( $data, 'password' );
			$user                  = get_user_by( 'email', $email );

			if ( $user && wp_check_password( $password, $user->user_pass, $user->ID ) ) {
				$login_user = $user;
			} else {
				$this->login_failed( $email );
			}

			$requires_verification = $requires_verification || $this->is_login_limit_exceeded();
		}

		$error_message = null;

		if ( $requires_verification ) {
			remove_filter( 'pre_http_request', [ $this, 'pre_http_request' ] );

			$error_message = API::verify( $this->get_entry( $form, $data ) );
		}

		if ( null === $error_message ) {
			if ( ! $errors && $login_user ) {
				$this->pending_login_users[ $form_id ] = $login_user;
			}

			return $errors;
		}

		$errors['h-captcha-response'] = [ $error_message ];

		return $errors;
	}

	/**
	 * Reset captured failures after the verified form has a native submission.
	 *
	 * @param int|mixed  $submission_id Native submission id.
	 * @param array      $data          Native submission data.
	 * @param FluentForm $form          Saved native form.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFieldInspection
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function submission_inserted( $submission_id, array $data, FluentForm $form ): void {
		$submission_id = (int) $submission_id;

		$form_id = (int) $form->id;

		if ( $submission_id <= 0 || ! isset( $this->pending_login_users[ $form_id ] ) ) {
			return;
		}

		$user = $this->pending_login_users[ $form_id ];
		unset( $this->pending_login_users[ $form_id ] );

		$this->login( $user->user_email, $user );
	}

	/**
	 * Filters print hCaptcha scripts status.
	 *
	 * @param bool|mixed $status Print scripts status.
	 *
	 * @return bool
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function print_hcaptcha_scripts( $status ): bool {
		$this->remove_ff_hcaptcha();

		// Always run hCaptcha main script with conversational forms.
		if ( $this->form_shown && wp_script_is( self::FLUENT_FORMS_CONVERSATIONAL_HANDLE ) ) {
			return true;
		}

		return $this->form_shown || $status;
	}

	/**
	 * Print footer scripts.
	 *
	 * @return void
	 */
	public function print_footer_scripts(): void {
		global $wp_scripts;

		if ( ! $this->form_shown ) {
			return;
		}

		HCaptcha::enqueue_form_upload();
		$min = hcap_min_suffix();

		wp_register_script(
			self::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-fluentform$min.js",
			[ 'jquery', Main::HANDLE ],
			HCAPTCHA_VERSION,
			true
		);
		$wp_scripts->add_data( self::HANDLE, 'type', 'module' );

		DelayedScript::enqueue( self::HANDLE );

		if ( ! wp_script_is( self::FLUENT_FORMS_CONVERSATIONAL_HANDLE ) ) {
			return;
		}

		// Conversational form-related actions.
		wp_print_inline_script_tag(
			'var ' . self::OBJECT . ' = ' . wp_json_encode(
				[
					'id'  => self::FLUENT_FORMS_CONVERSATIONAL_HANDLE,
					'url' => $wp_scripts->registered[ self::FLUENT_FORMS_CONVERSATIONAL_HANDLE ]->src,
				]
			) . ';'
		);

		// Print localization data of conversational script.
		$wp_scripts->print_extra_script( self::FLUENT_FORMS_CONVERSATIONAL_HANDLE );

		// Remove a localization script. We will launch it from our HANDLE script on hCaptchaLoaded event.
		wp_dequeue_script( self::FLUENT_FORMS_CONVERSATIONAL_HANDLE );
		wp_deregister_script( self::FLUENT_FORMS_CONVERSATIONAL_HANDLE );

		$current_id = $this->form_id;

		foreach ( $this->conversational_ids ?: [ $current_id ] as $id ) {
			$this->form_id = $id;
			$this->print_conversational_template();
		}

		$this->form_id = $current_id;
	}

	/**
	 * Print the signed template for one conversational form.
	 *
	 * @return void
	 */
	private function print_conversational_template(): void {
		$hcap_form = $this->get_hcaptcha();
		$hcap_form = preg_replace(
			'#class="[^"]*\bh-captcha\b[^"]*"#',
			'class=""',
			$hcap_form
		);

		// The script shows the widget at the last question. A file sent earlier needs a timing token as old as the page.
		$hcap_form .= '<input type="hidden" name="hcap_fst_token">';
		$hcap_form  = '<div class="h-captcha-hidden" data-form-id="' . $this->form_id . '" style="display: none;">' . "\n$hcap_form\n</div>";

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $hcap_form;
	}

	/**
	 * Enqueue script in admin.
	 *
	 * @return void
	 */
	public function admin_enqueue_scripts(): void {
		if ( ! $this->is_fluent_forms_admin_page() ) {
			return;
		}

		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::ADMIN_HANDLE,
			constant( 'HCAPTCHA_URL' ) . "/assets/js/admin-fluentform$min.js",
			[ 'jquery' ],
			constant( 'HCAPTCHA_VERSION' ),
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
			constant( 'HCAPTCHA_URL' ) . "/assets/css/admin-fluentform$min.css",
			[],
			constant( 'HCAPTCHA_VERSION' )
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
	 * Whether we are on the Fluent Forms admin pages.
	 *
	 * @return bool
	 */
	protected function is_fluent_forms_admin_page(): bool {
		if ( ! is_admin() ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! $screen ) {
			// @codeCoverageIgnoreStart
			return false;
			// @codeCoverageIgnoreEnd
		}

		$fluent_forms_admin_pages = [
			'fluent-forms_page_fluent_forms_settings',
			'fluent-forms-pro_page_fluent_forms_settings',
		];

		return in_array( $screen->id, $fluent_forms_admin_pages, true );
	}

	/**
	 * Fluentform load form assets hook.
	 *
	 * @param stdClass|mixed $form Form.
	 *
	 * @return stdClass|mixed
	 */
	public function fluentform_rendering_form_filter( $form ) {
		if ( ! $form instanceof stdClass ) {
			return $form;
		}

		$this->form_id    = (int) ( $form->id ?? 0 );
		$this->form_shown = true;

		if ( $this->form_id && $this->is_conversational_form( $this->form_id ) ) {
			$this->conversational_ids[ $this->form_id ] = $this->form_id;
		}

		return $form;
	}

	/**
	 * Do not allow auto-adding of hCaptcha by Fluent form plugin. We do it by ourselves.
	 *
	 * @return false
	 */
	public function fluentform_has_hcaptcha(): bool {
		add_filter( 'pre_http_request', [ $this, 'pre_http_request' ], 10, 3 );

		return false;
	}

	/**
	 * Filter http request to block hCaptcha validation by Fluent Forms plugin.
	 *
	 * @param false|array|WP_Error $response    A preemptive return value of an HTTP request. Default false.
	 * @param array                $parsed_args HTTP request arguments.
	 * @param string               $url         The request URL.
	 *
	 * @return false|array|WP_Error
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function pre_http_request( $response, array $parsed_args, string $url ) {
		$verify_url     = hcaptcha()->get_verify_url();
		$old_verify_url = str_replace( 'api.', '', $verify_url );
		$api_urls       = [
			$verify_url,
			$old_verify_url,
		];

		if ( ! in_array( $url, $api_urls, true ) ) {
			return $response;
		}

		return [
			'body'     => '{"success":true}',
			'response' =>
				[
					'code'    => 200,
					'message' => 'OK',
				],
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
	.frm-fluent-form .h-captcha {
		line-height: 0;
		margin-bottom: 0;
	}
	
	.fluentform-step.active .ff-el-input--hcaptcha {
		justify-self: end;
	}
';

		HCaptcha::css_display( $css );
	}

	/**
	 * Whether the form has its own hcaptcha set in admin.
	 *
	 * @param FluentForm|stdClass $form Form data and settings.
	 *
	 * @return bool
	 */
	protected function has_own_hcaptcha( $form ): bool {
		return $this->has_element( $form, 'hcaptcha' );
	}

	/**
	 * Get hCaptcha.
	 *
	 * @return string
	 */
	protected function get_hcaptcha(): string {
		$form = FluentForm::find( $this->form_id );

		if ( $this->is_login_form( $form ) && ! $this->is_login_limit_exceeded() ) {
			return '';
		}

		$this->form_shown = true;

		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_expected_id(),
		];

		return HCaptcha::form( $args );
	}

	/**
	 * Whether the form is a login form.
	 *
	 * @param FluentForm|stdClass $form Form.
	 *
	 * @return bool
	 */
	protected function is_login_form( $form ): bool {
		$form_id = (int) ( $form->id ?? 0 );

		// Login behavior must be explicitly enabled for this saved form.
		return (
			$form_id > 0 &&
			$this->has_element( $form, 'input_email' ) &&
			$this->has_element( $form, 'input_password' ) &&
			apply_filters( 'hcap_fluentform_is_login_form', false, $form_id, $form )
		);
	}

	/**
	 * Whether the form has an element.
	 *
	 * @param FluentForm|stdClass $form         Form.
	 * @param string              $element_name Element name.
	 *
	 * @return bool
	 */
	private function has_element( $form, string $element_name ): bool {
		FormFieldsParser::resetData();

		return FormFieldsParser::hasElement( $form, $element_name );
	}

	/**
	 * Get hCaptcha wrapped as a Fluent Forms field.
	 *
	 * @return string
	 */
	private function get_hcaptcha_wrapped(): string {
		ob_start();

		/* language=HTML */
		?>
		<div class="ff-el-group">
			<div class="ff-el-input--content ff-el-input--hcaptcha">
				<div data-fluent_id="1" name="h-captcha-response">
					<?php
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo $this->get_hcaptcha();
					?>
				</div>
			</div>
		</div>
		<?php

		return ob_get_clean();
	}

	/**
	 * Removes the hCaptcha API script enqueued by Fluent Forms.
	 *
	 * @return void
	 */
	private function remove_ff_hcaptcha(): void {
		// Remove an API script by Fluent Forms, having the 'hcaptcha' handle.
		$handle     = 'hcaptcha';
		$wp_scripts = wp_scripts();
		$script     = $wp_scripts->query( $handle );

		if ( ! $script ) {
			return;
		}

		$src = $script->src;

		if ( false === strpos( $src, 'api.js' ) ) {
			return;
		}

		wp_dequeue_script( $handle );
		wp_deregister_script( $handle );
	}

	/**
	 * Get entry.
	 *
	 * @param FluentForm $form Form data and settings.
	 * @param array|null $native_data Native sanitized submission fields.
	 *
	 * @return array
	 * @noinspection PhpCastIsUnnecessaryInspection
	 * @noinspection UnnecessaryCastingInspection
	 * @noinspection PhpUndefinedMethodInspection
	 */
	private function get_entry( FluentForm $form, ?array $native_data = null ): array {
		// Fluent Forms sends serialized form data; sanitizing the whole query string breaks encoded field values.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$post_data_str = isset( $_POST['data'] ) ? wp_unslash( $_POST['data'] ) : '';

		wp_parse_str( $post_data_str, $post_data );

		$post_data = (array) $post_data; // The $post_data is filtered in the wp_parse_str() and can be anything.

		$attributes       = $form->getAttributes();
		$form_id          = (int) ( $attributes['id'] ?? $form->id ?? 0 );
		$form_fields_json = $attributes['form_fields'] ?? [];
		$form_fields      = Utils::json_decode_arr( $form_fields_json );
		$fields           = $form_fields['fields'] ?? [];

		// Build map.
		$fields_map = $this->collect_frontend_fields_map( $fields );

		// Keep only real form inputs (drop tokens, nonce, etc.).
		$data   = $this->filter_post_data_by_fields_map( $post_data, $fields_map );
		$emails = $this->get_emails( $form, $native_data ?? $post_data, null === $native_data );
		$emails = array_merge( $emails, $this->repeater_emails( $fields, $native_data ?? $post_data, null === $native_data ) );

		return EntryData::with_emails(
			[
				'nonce_name'    => self::NONCE,
				'nonce_action'  => self::ACTION,
				'form_date_gmt' => $form->updated_at ?? null,
				'data'          => $data,
				'post_data'     => $post_data,
				'expected_id'   => $this->get_form_expected_id( $form_id ),
			],
			$emails
		);
	}

	/**
	 * Collect accepted typed email values from the saved native schema.
	 *
	 * @param FluentForm $form      Saved native form.
	 * @param array      $data      Native submission fields.
	 * @param bool       $normalize Whether raw values need native normalization.
	 *
	 * @return array
	 * @noinspection PhpUndefinedMethodInspection
	 */
	private function get_emails( FluentForm $form, array $data, bool $normalize ): array {
		$emails = [];
		$fields = FormFieldsParser::getInputsByElementTypes( $form, [ 'input_email' ], [ 'element' ] );

		foreach ( array_keys( $fields ) as $key ) {
			foreach ( $this->get_email_values( $data, (string) $key ) as $value ) {
				if ( is_string( $value ) ) {
					$emails[] = $normalize ? strtolower( sanitize_text_field( $value ) ) : $value;
				}
			}
		}

		return $emails;
	}

	/**
	 * Use native validation accessors for ordinary and repeated email fields.
	 *
	 * @param array  $data Submission fields.
	 * @param string $key  Native schema accessor.
	 *
	 * @return array
	 */
	private function get_email_values( array $data, string $key ): array {
		// Native Parser/Validations converts bracket names into dot paths and drops the terminal repeater wildcard.
		$path  = rtrim( str_replace( [ '[', ']', '*' ], [ '.' ], $key ), '.' );
		$value = ArrayHelper::get( $data, $path );

		if ( is_array( $value ) && '.*' === substr( $key, -2 ) ) {
			return array_values( $value );
		}

		return [ $value ];
	}

	/**
	 * Get expected hCaptcha widget id.
	 *
	 * @return array
	 */
	protected function get_expected_id(): array {
		return $this->get_form_expected_id( $this->form_id );
	}

	/**
	 * Get expected hCaptcha widget id for the form.
	 *
	 * @param int $form_id Form id.
	 *
	 * @return array
	 */
	private function get_form_expected_id( int $form_id ): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => $form_id,
		];
	}

	/**
	 * Build a map of frontend post_data keys to field metadata.
	 *
	 * Example output:
	 * [
	 *   'namesfirst_name' => ['type' => 'text', 'source_name' => 'first_name'],
	 *   'email'           => ['type' => 'email', 'source_name' => 'email'],
	 * ]
	 *
	 * @param array $fields Tree of FluentForm fields (objects/arrays).
	 *
	 * @return array
	 */
	private function collect_frontend_fields_map( array $fields ): array {
		$result = [];
		$this->walk_form_fields( $fields, '', $result );

		return $result;
	}

	/**
	 * Recursive walker over FluentForm fields structure.
	 *
	 * @param array  $nodes  Array of field nodes (each node may contain nested "fields").
	 * @param string $prefix Frontend key prefix (used for composite fields like Name).
	 * @param array  $out    Output map passed by reference.
	 *
	 * @return void
	 */
	private function walk_form_fields( array $nodes, string $prefix, array &$out ): void {
		foreach ( $nodes as $node ) {
			$element = (string) ( $node['element'] ?? '' );

			if ( 'hcaptcha' === $element ) {
				continue;
			}

			$attrs = (array) ( $node['attributes'] ?? [] );

			// Current node "name" (as configured in builder).
			$raw_name = (string) ( $attrs['name'] ?? '' );

			$children = $node['fields'] ?? [];

			// Composite field (like input_name): it has nested fields inside $node['fields'].
			if ( $children ) {
				// For composite fields, the frontend key is parentName + childName.
				$this->walk_form_fields( $children, $prefix . $raw_name, $out );

				continue;
			}

			// Leaf field: build a frontend key and store metadata.
			if ( '' === $raw_name ) {
				continue;
			}

			$out[ $prefix . $raw_name ] = [
				'type'        => $this->resolve_field_type( $node ),
				'source_name' => $raw_name,
			];
		}
	}

	/**
	 * Resolve a field "type": prefer an HTML input type, otherwise element.
	 *
	 * @param array $node Node.
	 *
	 * @return string
	 */
	private function resolve_field_type( array $node ): string {
		$element = (string) ( $node['element'] ?? '' );
		$attrs   = (array) ( $node['attributes'] ?? [] );
		$type    = (string) ( $attrs['type'] ?? '' );

		if ( $type ) {
			return $type;
		}

		// Fallback by element.
		return $element ?: 'text';
	}

	/**
	 * Filter raw post_data and keep only keys that exist in the field map.
	 * Returns values enriched with type/element.
	 *
	 * @param array $post_data  Raw parsed post data.
	 * @param array $fields_map Output of collect_frontend_fields_map().
	 *
	 * @return array
	 */
	private function filter_post_data_by_fields_map( array $post_data, array $fields_map ): array {
		$filtered = [];

		foreach ( $post_data as $key => $value ) {
			if ( ! isset( $fields_map[ $key ] ) ) {
				continue;
			}
			if ( ! EntryData::is_content_field_type( (string) $fields_map[ $key ]['type'] ) ||
				EntryData::has_sensitive_field( (string) $fields_map[ $key ]['source_name'], (string) $key ) ) {
				continue;
			}

			EntryData::add_field( $filtered, (string) $fields_map[ $key ]['source_name'], $value, (string) $key );
		}

		return $filtered;
	}

	/**
	 * Verify before the Pro uploader stores an attachment.
	 *
	 * @param mixed  $files Native files.
	 * @param object $form Form resolved by Fluent Forms.
	 */
	public function verify_upload( $files, $form ): void {
		if ( $this->is_login_form( $form ) && ! $this->is_login_limit_exceeded() ) {
			return;
		}

		remove_filter( 'pre_http_request', [ $this, 'pre_http_request' ] );
		$error = API::verify_upload( self::NONCE, self::ACTION, $this->get_form_expected_id( (int) $form->id ) );
		if ( null !== $error ) {
			wp_send_json( [ 'errors' => [ 'h-captcha-response' => [ $error ] ] ], 422 );
		}
	}

	/**
	 * Fluent Forms Pro numbers inputs across columns and submits one array per row.
	 *
	 * @param array $fields    Saved form fields.
	 * @param array $data      Canonical input values.
	 * @param bool  $normalize Whether the native sanitizer has yet to run.
	 */
	private function repeater_emails( array $fields, array $data, bool $normalize ): array {
		$emails = [];
		foreach ( $fields as $field ) {
			$children = array_merge( [], ...array_column( $field['columns'] ?? [], 'fields' ) );
			if ( 'repeater_container' !== ( $field['element'] ?? '' ) ) {
				$emails = array_merge( $emails, $this->repeater_emails( $children, $data, false ) );
				continue;
			}

			$rows = (array) ArrayHelper::get( $data, (string) ( $field['attributes']['name'] ?? '' ), [] );
			foreach ( array_values( $children ) as $index => $child ) {
				if ( 'input_email' === ( $child['element'] ?? '' ) ) {
					$emails = array_merge( $emails, array_column( $rows, $index ) );
				}
			}
		}

		return $normalize ? array_map( 'sanitize_text_field', $emails ) : $emails;
	}

	/**
	 * Check the final form before Pro copies temporary files into the media library.
	 *
	 * @param array      $files    Decrypted upload references.
	 * @param string     $location Saved storage location.
	 * @param array      $data     Submitted form data.
	 * @param FluentForm $form     Native form.
	 */
	public function verify_promotion( $files, $location, $data, $form ): void {
		if ( ! $files || 'wp_media' !== $location || ( $this->is_login_form( $form ) && ! $this->is_login_limit_exceeded() ) ) {
			return;
		}

		remove_filter( 'pre_http_request', [ $this, 'pre_http_request' ] );

		$error = API::verify( $this->get_entry( $form, $data ) );

		if ( null !== $error ) {
			wp_send_json( [ 'errors' => [ 'h-captcha-response' => [ $error ] ] ], 422 );
		}
	}
}
