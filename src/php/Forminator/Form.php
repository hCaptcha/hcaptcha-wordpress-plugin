<?php
/**
 * The Form class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\Forminator;

use Forminator_CForm_Front;
use Forminator_Front_Action;
use Forminator_Render_Form;
use HCaptcha\AntiSpam\DisposableEmail;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;

/**
 * Class Form.
 */
class Form {
	/**
	 * Verify action.
	 */
	private const ACTION = 'hcaptcha_forminator';

	/**
	 * Verify nonce.
	 */
	private const NONCE = 'hcaptcha_forminator_nonce';

	/**
	 * Script handle.
	 */
	private const HANDLE = 'hcaptcha-forminator';

	/**
	 * Admin script handle.
	 */
	private const ADMIN_HANDLE = 'admin-forminator';

	/**
	 * Script localization object.
	 */
	private const OBJECT = 'HCaptchaForminatorObject';

	/**
	 * Form id.
	 *
	 * @var int
	 */
	protected int $form_id = 0;

	/**
	 * Form has hCaptcha field.
	 *
	 * @var bool
	 */
	protected bool $has_hcaptcha_field = false;

	/**
	 * Quform constructor.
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
		add_action( 'forminator_before_form_render', [ $this, 'before_form_render' ], 10, 5 );
		add_filter( 'forminator_render_button_markup', [ $this, 'add_hcaptcha' ] );
		add_filter( 'forminator_pagination_submit_markup', [ $this, 'add_hcaptcha' ] );
		add_filter( 'forminator_cform_form_is_submittable', [ $this, 'verify' ], 10, 3 );
		add_filter( 'forminator_custom_form_submit_errors', [ $this, 'check_email_fields' ], 10, 3 );
		add_action( 'wp_ajax_nopriv_forminator_multiple_file_upload', [ $this, 'verify_upload' ], 0 );
		add_action( 'wp_ajax_forminator_multiple_file_upload', [ $this, 'verify_upload' ], 0 );
		foreach ( [ 'forminator_pp_create_order', 'forminator_update_payment_amount', 'forminator_check_stripe_checkout_session_status' ] as $action ) {
			add_action( 'wp_ajax_' . $action, [ $this, 'reject_payment_uploads' ], 0 );
			add_action( 'wp_ajax_nopriv_' . $action, [ $this, 'reject_payment_uploads' ], 0 );
		}

		add_filter( 'hcap_print_hcaptcha_scripts', [ $this, 'print_hcaptcha_scripts' ], 0 );

		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
		add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );

		add_filter( 'forminator_data', [ $this, 'filter_editor_data' ] );
		add_filter( 'forminator_cform_render_fields', [ $this, 'filter_captcha_wrappers' ] );
		add_filter( 'forminator_field_markup', [ $this, 'replace_hcaptcha_field' ], 10, 3 );
		add_filter( 'forminator_prepared_data', [ $this, 'remove_other_captcha_fields' ], 10, 2 );

		add_action( 'wp_head', [ $this, 'print_inline_styles' ] );
	}

	/** Require an independent proof for the temporary upload request. */
	public function verify_upload(): void {
		$form_id = absint( Request::filter_input( INPUT_POST, 'form_id' ) );
		$error   = API::verify_upload( self::NONCE, self::ACTION, $this->get_expected_id( $form_id ) );

		if ( null !== $error ) {
			wp_send_json_error( [ 'message' => $error ] );
		}
	}

	/** Payment preflights must not upload post images while native visibility is being prepared. */
	public function reject_payment_uploads(): void {
		$form_id = (int) \Forminator_Core::sanitize_text_field( 'form_id' );
		if ( $form_id <= 0 || ! HCaptcha::is_protection_enabled( $this->get_expected_id( $form_id ) ) ) {
			return;
		}

		$has_upload = false;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Reject uploads before the native handler initializes the form.
		foreach ( $_FILES as $file ) {
			$errors = (array) ( $file['error'] ?? [ UPLOAD_ERR_OK ] );
			array_walk_recursive(
				$errors,
				static function ( $error ) use ( &$has_upload ): void {
					$has_upload = $has_upload || UPLOAD_ERR_NO_FILE !== (int) $error;
				}
			);
		}
		if ( $has_upload ) {
			$error = hcap_get_error_messages()['fail'];
			wp_send_json_error( $this->is_ajax_action( 'forminator_pp_create_order' ) ? $error : [ 'message' => $error ] );
		}
	}

	/**
	 * Get form id before render.
	 *
	 * @param int|mixed $id            Form id.
	 * @param string    $form_type     Form type.
	 * @param int       $post_id       Post id.
	 * @param array     $form_fields   Form fields.
	 * @param array     $form_settings Form settings.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function before_form_render( $id, string $form_type, int $post_id, array $form_fields, array $form_settings ): void {
		$this->form_id            = 'custom-form' === $form_type ? (int) $id : 0;
		$this->has_hcaptcha_field = $this->form_id && $this->has_hcaptcha_field( $form_fields );
	}

	/**
	 * Add hCaptcha.
	 *
	 * @param string|mixed $html   Shortcode output.
	 *
	 * @return string|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_hcaptcha( $html ) {
		if ( ! $this->form_id || $this->has_hcaptcha_field ) {
			return $html;
		}

		// Forminator filters the PayPal row separately and may hide the entire normal submit row.
		if ( false !== strpos( (string) $html, 'forminator-paypal-row' ) ) {
			return $html;
		}

		if ( false !== strpos( (string) $html, 'forminator-row-last' ) ) {
			return $this->get_hcaptcha() . $html;
		}

		return str_replace( '<button ', $this->get_hcaptcha() . '<button ', (string) $html );
	}

	/**
	 * Verify.
	 *
	 * @param array|mixed $can_show      Can show the form.
	 * @param int         $id            Form id.
	 * @param array       $form_settings Form settings.
	 *
	 * @return array|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function verify( $can_show, int $id, array $form_settings ) {
		$module_object = Forminator_Front_Action::$module_object;

		foreach ( $module_object->fields as $key => $field ) {
			if ( isset( $field->raw['captcha_provider'] ) && 'hcaptcha' === $field->raw['captcha_provider'] ) {
				// Remove the hCaptcha field from the form to prevent it from verifying by Forminator.
				unset( $module_object->fields[ $key ] );
				break;
			}
		}

		$entry    = $this->get_entry( $module_object->fields, $id );
		$response = $entry['h-captcha-response'];
		$proof    = is_string( $response ) ? PaymentGrant::redeem( $response, $this->payment_binding( $id ) ) : null;

		$error_message = $proof ? API::verify_preverified( $entry, $proof ) : API::verify( $entry );

		if ( null !== $error_message ) {
			return [
				'can_submit' => false,
				'error'      => $error_message,
			];
		}

		return $can_show;
	}

	/**
	 * Filter printed hCaptcha scripts status and return true on Forminator form wizard page.
	 *
	 * @param bool|mixed $status Print scripts status.
	 *
	 * @return bool
	 */
	public function print_hcaptcha_scripts( $status ): bool {
		$forminator_api_handle = 'forminator-hcaptcha';

		wp_dequeue_script( $forminator_api_handle );
		wp_deregister_script( $forminator_api_handle );

		if ( $this->has_hcaptcha_field ) {
			return true;
		}

		return $this->is_forminator_admin_page() || $status;
	}

	/**
	 * Enqueue frontend scripts.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		if ( ! hcaptcha()->form_shown ) {
			return;
		}

		wp_dequeue_script( 'forminator-google-recaptcha' );
		wp_dequeue_script( 'forminator-turnstile' );

		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-forminator$min.js",
			[],
			HCAPTCHA_VERSION,
			true
		);
	}

	/**
	 * Let the form builder use the hCaptcha settings managed by this integration.
	 *
	 * @param array|mixed $data Forminator admin data.
	 *
	 * @return array
	 */
	public function filter_editor_data( $data ): array {
		$data = (array) $data;

		if ( $this->is_forminator_admin_page() && 'forminator_page_forminator-settings' !== get_current_screen()->id ) {
			$data['hasHCaptcha'] = true;
		}

		return $data;
	}

	/**
	 * Enqueue script in admin.
	 *
	 * @return void
	 */
	public function admin_enqueue_scripts(): void {
		if ( ! $this->is_forminator_admin_page() ) {
			return;
		}

		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::ADMIN_HANDLE,
			constant( 'HCAPTCHA_URL' ) . "/assets/js/admin-forminator$min.js",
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
			constant( 'HCAPTCHA_URL' ) . "/assets/css/admin-forminator$min.css",
			[],
			constant( 'HCAPTCHA_VERSION' )
		);
	}

	/**
	 * Remove replaced CAPTCHA columns before Forminator builds the grid.
	 *
	 * @param array|mixed $wrappers Form rows.
	 *
	 * @return array
	 */
	public function filter_captcha_wrappers( $wrappers ): array {
		$wrappers = (array) $wrappers;

		foreach ( $wrappers as $key => $wrapper ) {
			if ( empty( $wrapper['fields'] ) ) {
				continue;
			}

			$fields = array_filter(
				$wrapper['fields'],
				fn( $field ) => ! $this->is_other_captcha_field( $field )
			);

			if ( ! $fields ) {
				unset( $wrappers[ $key ] );
			} elseif ( count( $fields ) !== count( $wrapper['fields'] ) ) {
				// Forminator reads the first remaining field at index zero.
				$wrappers[ $key ]['fields'] = array_values( $fields );
			}
		}

		return $wrappers;
	}

	/**
	 * Replace Forminator hCaptcha field.
	 *
	 * @param string|mixed           $html           Field html.
	 * @param array                  $field          Field.
	 * @param Forminator_Render_Form $front_instance Module renderer.
	 *
	 * @return string|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function replace_hcaptcha_field( $html, array $field, Forminator_Render_Form $front_instance ) {
		if ( ! $front_instance instanceof Forminator_CForm_Front ) {
			return $html;
		}

		if ( $this->is_other_captcha_field( $field ) ) {
			return '';
		}

		if ( ! $this->is_hcaptcha_field( $field ) ) {
			return $html;
		}

		return $this->get_hcaptcha();
	}

	/**
	 * Remove competing CAPTCHA fields before Forminator builds its validation data.
	 *
	 * Forminator applies this filter right after it records the form's CAPTCHA field, both
	 * on submission and on its PayPal and Stripe payment requests.
	 *
	 * @param array|mixed  $data   Prepared submission data.
	 * @param object|mixed $module Forminator form model.
	 * @return array|mixed
	 */
	public function remove_other_captcha_fields( $data, $module ) {
		$paypal = $this->is_ajax_action( 'forminator_pp_create_order' );
		$stripe = $this->is_ajax_action( 'forminator_update_payment_amount' );

		if ( $this->is_ajax_action( 'forminator_check_stripe_checkout_session_status' ) ) {
			return $data;
		}

		if ( $paypal || $stripe ) {
			$error = $this->verify_payment( (array) $data, (int) Forminator_Front_Action::$module_id );

			if ( null !== $error ) {
				wp_send_json_error( $paypal ? esc_html( $error ) : [ 'message' => esc_html( $error ) ] );
			}

			Forminator_Front_Action::$info['captcha_settings'] = [];
		}

		$this->clear_other_captcha_settings();

		if ( ! is_object( $module ) || ! isset( $module->fields ) || ! is_array( $module->fields ) ) {
			return $data;
		}

		foreach ( $module->fields as $key => $field ) {
			if ( ! is_object( $field ) || ! isset( $field->raw ) || ! is_array( $field->raw ) ) {
				continue;
			}

			if ( $this->is_other_captcha_field( $field->raw ) ) {
				unset( $module->fields[ $key ] );
			}
		}

		return $data;
	}

	/**
	 * Match the actual WordPress AJAX dispatcher for either authentication state.
	 *
	 * @param string $action Forminator action.
	 */
	private function is_ajax_action( string $action ): bool {
		return doing_action( 'wp_ajax_' . $action ) || doing_action( 'wp_ajax_nopriv_' . $action );
	}

	/**
	 * Verify serialized payment fields after Forminator checks its nonce and before gateway access.
	 *
	 * @param array $data    Forminator's prepared fields.
	 * @param int   $form_id Form loaded by the payment handler.
	 */
	private function verify_payment( array $data, int $form_id ): ?string {
		$response = $data['h-captcha-response'] ?? '';

		if ( $form_id <= 0 || ! is_string( $response ) ) {
			return hcap_get_error_messages()['fail'];
		}

		$stripe = $this->is_ajax_action( 'forminator_update_payment_amount' );
		// Stripe initialization receives an independent response, like an upload; the form keeps its timing token.
		$error = API::verify_post_data( self::NONCE, self::ACTION, $data, $this->get_expected_id( $form_id ), [ 'keep_fst' => $stripe ] );

		if ( $stripe || null !== $error || '' === $response ) {
			return $error;
		}

		// Forminator submits the same single-use token again after approval.
		return PaymentGrant::issue( $response, $this->payment_binding( $form_id, $data ), API::get_siteverify_response() )
			? null
			: hcap_get_error_messages()['fail'];
	}

	/**
	 * Bind the one-time remote verdict to the same signed widget and session.
	 *
	 * @param int        $form_id Native form ID.
	 * @param array|null $data    Serialized preflight fields, or null on final submission.
	 */
	private function payment_binding( int $form_id, ?array $data = null ): array {
		$binding = [
			'form'    => $form_id,
			'user'    => get_current_user_id(),
			'session' => wp_get_session_token(),
		];

		foreach ( [ HCaptcha::HCAPTCHA_WIDGET_ID, 'hcap_fst_token', self::NONCE ] as $key ) {
			$binding[ $key ] = null === $data ? Request::filter_input( INPUT_POST, $key ) : ( $data[ $key ] ?? '' );
		}

		return $binding;
	}

	/**
	 * Stop Forminator from checking a competing CAPTCHA that hCaptcha replaced.
	 *
	 * Forminator records the settings of the form's CAPTCHA field and later checks its
	 * token. The field is not rendered, so the token is always missing.
	 *
	 * @return void
	 */
	private function clear_other_captcha_settings(): void {
		if ( ! class_exists( 'Forminator_Front_Action', false ) ) {
			return;
		}

		$captcha_settings = Forminator_Front_Action::$info['captcha_settings'] ?? [];

		if ( is_array( $captcha_settings ) && $this->is_other_captcha_field( $captcha_settings ) ) {
			Forminator_Front_Action::$info['captcha_settings'] = [];
		}
	}

	/**
	 * Print inline styles.
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol CssUnusedSymbol.
	 */
	public function print_inline_styles(): void {
		/* language=CSS */
		$css = '
	.forminator-pagination--content ~ h-captcha {
	    margin-top: 2rem;
	}
';

		HCaptcha::css_display( $css );
	}

	/**
	 * Get hCaptcha.
	 *
	 * @return string
	 */
	private function get_hcaptcha(): string {
		HCaptcha::enqueue_form_upload();

		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_expected_id( $this->form_id ),
		];

		return HCaptcha::form( $args );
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
	 * Whether we are on the Forminator admin pages.
	 *
	 * @return bool
	 */
	protected function is_forminator_admin_page(): bool {
		if ( ! is_admin() ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! $screen ) {
			// @codeCoverageIgnoreStart
			return false;
			// @codeCoverageIgnoreEnd
		}

		$forminator_admin_pages = [
			'forminator_page_forminator-cform',
			'forminator_page_forminator-cform-wizard',
			'forminator_page_forminator-settings',
		];

		return in_array( $screen->id, $forminator_admin_pages, true );
	}

	/**
	 * Whether the field is hCaptcha field.
	 *
	 * @param array $field Field.
	 *
	 * @return bool
	 */
	private function is_hcaptcha_field( array $field ): bool {
		return 'captcha' === ( $field['type'] ?? '' ) && 'hcaptcha' === ( $field['captcha_provider'] ?? '' );
	}

	/**
	 * Whether a field belongs to a competing CAPTCHA provider.
	 *
	 * @param array $field Forminator field.
	 * @return bool
	 */
	private function is_other_captcha_field( array $field ): bool {
		return 'captcha' === ( $field['type'] ?? '' ) && in_array( $field['captcha_provider'] ?? 'recaptcha', [ 'recaptcha', 'turnstile' ], true );
	}

	/**
	 * Whether form has its own hCaptcha field.
	 *
	 * @param array $form_fields Form fields.
	 *
	 * @return bool
	 */
	private function has_hcaptcha_field( array $form_fields ): bool {
		foreach ( $form_fields as $form_field ) {
			if ( $this->is_hcaptcha_field( $form_field ) ) {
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
		$form = get_post( $form_id );

		$entry = [
			'nonce_name'         => self::NONCE,
			'nonce_action'       => self::ACTION,
			'h-captcha-response' => Request::filter_input( INPUT_POST, 'h-captcha-response' ) ?? '',
			'form_date_gmt'      => $form->post_modified_gmt ?? null,
			'data'               => [],
			'expected_id'        => $this->get_expected_id( $form_id ),
		];

		$name   = [];
		$emails = [];

		foreach ( $fields as $field ) {
			$id    = $field->raw['element_id'];
			$type  = $field->raw['type'];
			$label = $field->raw['field_label'];
			$value = Request::filter_input( INPUT_POST, $id ) ?? '';

			if ( 'email' === $type ) {
				$emails[] = $value;
			}

			if ( ! EntryData::is_content_field_type( (string) $type ) || EntryData::has_sensitive_field( (string) $label, (string) $id ) ) {
				continue;
			}

			if ( 'name' === $type ) {
				$name[] = $value;
			}

			EntryData::add_field( $entry['data'], (string) $label, $value, (string) $id );
		}

		EntryData::add_name( $entry['data'], $name );

		return EntryData::with_emails( $entry, $emails );
	}

	/**
	 * Check canonical values after Forminator has sanitized and expanded group copies.
	 *
	 * @param array|mixed $errors  Native submission errors.
	 * @param int|mixed   $form_id Selected form.
	 * @param array|mixed $fields  Prepared fields.
	 *
	 * @return array
	 */
	public function check_email_fields( $errors, $form_id, $fields ): array {
		$errors  = (array) $errors;
		$form_id = (int) $form_id;
		$fields  = (array) $fields;

		if ( ! hcaptcha()->settings()->is_on( 'disposable_email' ) || ! HCaptcha::is_protection_enabled( $this->get_expected_id( $form_id ) ) ) {
			return $errors;
		}

		$emails = [];
		foreach ( $fields as $field ) {
			if ( 'email' === ( $field['field_type'] ?? '' ) && is_string( $field['value'] ?? null ) ) {
				$emails[ $field['name'] ] = $field['value'];
			}
		}

		$policy = new DisposableEmail();
		foreach ( $emails as $name => $email ) {
			if ( ! $policy->verify( EntryData::with_emails( [], [ $email ] ) ) ) {
				$errors[] = [ $name => hcap_get_error_messages()['disposable-email'] ];
			}
		}

		return $errors;
	}
}
