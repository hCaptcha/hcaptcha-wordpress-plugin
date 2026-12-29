<?php
/**
 * The Form class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\ACFE;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use HCaptcha\Helpers\Utils;

/**
 * Class Form.
 */
class Form {

	/**
	 * Script handle.
	 */
	public const HANDLE = 'hcaptcha-acfe';

	/**
	 * Render hook.
	 */
	public const RENDER_HOOK = 'acf/render_field/type=acfe_recaptcha';

	/**
	 * Validation hook.
	 */
	public const VALIDATION_HOOK = 'acf/validate_value/type=acfe_recaptcha';

	/**
	 * Transient name.
	 */
	private const TRANSIENT = 'hcaptcha_acfe';

	/**
	 * Form id.
	 *
	 * @var int
	 */
	protected int $form_id = 0;

	/**
	 * Captcha added.
	 *
	 * @var bool
	 */
	private bool $captcha_added = false;

	/**
	 * Verification result shared by callbacks in one validation stage.
	 *
	 * @var array|null
	 */
	private ?array $form_validation = null;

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
		$before_fields = defined( 'ACFE_VERSION' ) && version_compare( ACFE_VERSION, '0.9', '<' )
			? 'acfe/form/render/before_fields'
			: 'acfe/form/render_before_fields';

		add_action( $before_fields, [ $this, 'before_fields' ] );
		add_action( 'acfe/form/validate_form', [ $this, 'validate_form' ] );
		add_action( self::RENDER_HOOK, [ $this, 'remove_recaptcha_render' ], 8 );
		add_action( self::RENDER_HOOK, [ $this, 'add_hcaptcha' ], 11 );
		add_filter( self::VALIDATION_HOOK, [ $this, 'remove_recaptcha_verify' ], 9, 4 );
		add_filter( self::VALIDATION_HOOK, [ $this, 'verify' ], 11, 4 );
		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
	}

	/**
	 * Store form_id on the before_fields hook.
	 *
	 * @param array|mixed $args Arguments.
	 *
	 * @return void
	 */
	public function before_fields( $args ): void {
		$args = (array) $args;

		$this->form_id = (int) ( $args['ID'] ?? 0 );
	}

	/**
	 * Start the output buffer on processing the reCaptcha field.
	 *
	 * @param array|mixed $field Field.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function remove_recaptcha_render( $field ): void {
		$field = (array) $field;

		if ( ! $this->is_recaptcha( $field ) ) {
			return;
		}

		$recaptcha = acf_get_field_type( 'acfe_recaptcha' );

		remove_action( self::RENDER_HOOK, [ $recaptcha, 'render_field' ], 9 );
	}

	/**
	 * Replaces reCaptcha field by hCaptcha.
	 *
	 * @param array|mixed $field Field.
	 *
	 * @return void
	 */
	public function add_hcaptcha( $field ): void {
		$field = (array) $field;

		if ( ! $this->is_recaptcha( $field ) ) {
			return;
		}

		$args = [
			'id' => [
				'source'  => HCaptcha::get_class_source( __CLASS__ ),
				'form_id' => $this->form_id,
			],
		];

		$form =
			'<div class="acf-input-wrap acfe-field-recaptcha"> ' .
			'<div>' . HCaptcha::form( $args ) . '</div>' .
			'<input type="hidden" id="acf-' . $field['key'] . '" name="' . $field['name'] . '">' .
			'</div>';

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $form;

		$this->captcha_added = true;
	}

	/**
	 * Remove reCaptcha verify filter.
	 *
	 * @param bool|mixed $valid Whether the field is valid.
	 * @param string     $value Field Value.
	 * @param array      $field Field.
	 * @param string     $input Input name.
	 *
	 * @return bool|mixed
	 * @noinspection PhpUnusedParameterInspection
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function remove_recaptcha_verify( $valid, string $value, array $field, string $input ) {
		$recaptcha = acf_get_field_type( 'acfe_recaptcha' );

		remove_filter( self::VALIDATION_HOOK, [ $recaptcha, 'validate_value' ] );

		return $valid;
	}

	/**
	 * Verify forms with a required CAPTCHA even when its field is omitted from POST.
	 *
	 * @param array|mixed $form Registered ACFE form.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function validate_form( $form ): void {
		$form = (array) $form;

		if ( ! $this->has_required_recaptcha( $form ) ) {
			return;
		}

		$this->form_validation = null;
		$result                = $this->verify( true, '', [ 'required' => true ], '', $form );
		$this->form_validation = [
			'form_id'    => (int) ( $form['ID'] ?? 0 ),
			'submission' => $this->get_transient_name( wp_unslash( $_POST ) ), // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ACFE verifies its form nonce before this hook.
			'result'     => $result,
			'ajax'       => wp_doing_ajax(),
		];

		if ( true !== $result ) {
			acf_add_validation_error( '', $result );
		}
	}

	/**
	 * Verify request.
	 *
	 * @param bool|mixed $valid Whether the field is valid.
	 * @param string     $value Field Value.
	 * @param array      $field Field.
	 * @param string     $input Input name.
	 * @param array|null $submitted_form Form supplied by the ACFE validation hook.
	 *
	 * @return bool|string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function verify( $valid, string $value, array $field, string $input, ?array $submitted_form = null ) {
		if ( ! $field['required'] ) {
			return $valid;
		}

		$form = $submitted_form ?? $this->get_form();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( is_admin() && ( ! wp_doing_ajax() || ( ! $form && empty( $_POST['_acf_form'] ) ) ) ) {
			// In admin, the recaptcha field is required and $valid set to false in the acf_validate_value().
			// So, we fix it.
			return true;
		}

		$this->form_id = (int) ( $form['ID'] ?? 0 );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$post_data = wp_unslash( $_POST );

		if (
			null !== $this->form_validation &&
			$this->form_id === $this->form_validation['form_id'] &&
			$this->get_transient_name( $post_data ) === $this->form_validation['submission'] &&
			wp_doing_ajax() === $this->form_validation['ajax']
		) {
			return $this->form_validation['result'];
		}

		$result = $this->verify_submission( $post_data );

		if ( wp_doing_ajax() ) {
			// API::verify() clears the consumed proof from POST; bind the in-request result to that state.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$validated_data        = wp_unslash( $_POST );
			$this->form_validation = [
				'form_id'    => $this->form_id,
				'submission' => $this->get_transient_name( $validated_data ),
				'result'     => $result,
				'ajax'       => true,
			];
		}

		return $result;
	}

	/**
	 * Verify the current ACFE submission across its AJAX and final POST stages.
	 *
	 * @param array $post_data Unslashed POST data.
	 *
	 * @return bool|string
	 */
	private function verify_submission( array $post_data ) {
		$transient_name = $this->get_transient_name( $post_data );

		// ACFE uses a two-step submission flow: AJAX field validation first, then a direct POST submission.
		// The token/honeypot can only be verified once,
		// so we verify during the AJAX step and cache the result in a transient.
		// On the subsequent direct POST, we retrieve the cached result instead of verifying again
		// (which would fail on a consumed token).
		if ( wp_doing_ajax() ) {
			$error  = API::verify( $this->get_entry( $post_data ) );
			$result = null === $error ? true : $error;

			if ( true === $result ) {
				set_transient( $transient_name, [ $this->form_id, true ], 30 );
			}

			return $result;
		}

		// Some ACFE forms submit directly without the AJAX validation step.
		// In that case, verify the current POST once instead of requiring a transient.
		if ( false === get_transient( $transient_name ) ) {
			$error = API::verify( $this->get_entry( $post_data ) );

			return null === $error ? true : $error;
		}

		return $this->consume_validation_transient( $transient_name );
	}

	/**
	 * Consume a successful AJAX proof under a database advisory lock.
	 *
	 * @param string $transient_name Submission transient name.
	 *
	 * @return bool|string
	 */
	private function consume_validation_transient( string $transient_name ) {
		global $wpdb;

		$lock_name = 'hcaptcha_acfe_' . md5( $wpdb->options . '|' . $transient_name );
		$error     = __( 'Token replayed or expired.', 'hcaptcha-for-forms-and-more' );

		// The lock covers both database and external-object-cache transients.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock_name, 1 ) );

		if ( '1' !== (string) $acquired ) {
			return $error;
		}

		try {
			$transient = get_transient( $transient_name );

			if ( ! is_array( $transient ) || ( $transient[0] ?? null ) !== $this->form_id || true !== ( $transient[1] ?? null ) ) {
				return $error;
			}

			// Keep a short-lived consumed marker so later POSTs cannot fall back to direct verification.
			return set_transient( $transient_name, [ $this->form_id, 'used' ], 30 ) ? true : $error;
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}
	}

	/**
	 * Bind the cached validation result to the same tokens and submitted answers.
	 *
	 * @param array $post_data Post data.
	 *
	 * @return string
	 */
	private function get_transient_name( array $post_data ): string {
		$submission = [
			$this->form_id,
			$post_data['h-captcha-response'] ?? '',
			$post_data['hcap_fst_token'] ?? '',
			$post_data['acf'] ?? [],
		];

		return self::TRANSIENT . '_' . hash( 'sha256', wp_json_encode( $submission ) );
	}

	/**
	 * Get entry.
	 *
	 * @param array $post_data Post data.
	 *
	 * @return array
	 */
	private function get_entry( array $post_data ): array {
		$form_post = get_post( $this->form_id );
		$acf_data  = $post_data['acf'] ?? [];
		$emails    = [];
		$entry     = [
			'nonce_name'         => null,
			'nonce_action'       => null,
			'h-captcha-response' => $post_data['h-captcha-response'] ?? '',
			'form_date_gmt'      => $form_post->post_modified_gmt ?? null,
			'post_data'          => $post_data,
			'data'               => $this->get_data( $acf_data, $emails ),
			'expected_id'        => $this->get_expected_id(),
		];

		return EntryData::with_emails( $entry, $emails );
	}

	/**
	 * Get expected hCaptcha widget id.
	 *
	 * @return array
	 */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => $this->form_id,
		];
	}

	/**
	 * Get data.
	 *
	 * @param array $acf_data ACF form data.
	 * @param array $emails   Addresses from saved email fields.
	 *
	 * @return array
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function get_data( array $acf_data, array &$emails = [] ): array {
		$data = [];
		$name = [];

		foreach ( $acf_data as $field_key => $value ) {
			if ( '_validate_email' === $field_key ) {
				continue;
			}

			$acf_field = acf_get_field( $field_key );
			$acf_field = is_array( $acf_field ) ? $acf_field : [];
			$acf_field = wp_parse_args(
				$acf_field,
				[
					'label' => '',
					'type'  => '',
					'name'  => '',
				]
			);

			$label      = $acf_field['label'];
			$type       = $acf_field['type'];
			$field_name = $acf_field['name'];

			$this->collect_emails( $emails, $type, $value );

			$value = $this->sanitize_acf_value( $value );
			if ( null === $value || '' === $value || [] === $value ) {
				continue;
			}

			$data_key = $field_name ?: $field_key;
			$data_key = $label ?: $data_key;

			if ( ! EntryData::is_safe_field( (string) $data_key, (string) $type, (string) $field_name, (string) $label ) ) {
				continue;
			}

			$label_name = strtolower( $label );

			if ( ( 'name' === $field_name || 'name' === $label_name ) && is_scalar( $value ) ) {
				$name[] = $value;
			}

			EntryData::add_field( $data, (string) $data_key, $value, (string) $field_key );
		}

		EntryData::add_name( $data, $name );

		return $data;
	}

	/**
	 * Preserve nested ACF answers while excluding sensitive subfields.
	 *
	 * @param mixed $value Submitted ACF value.
	 *
	 * @return array|string|null
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function sanitize_acf_value( $value ) {
		if ( ! is_array( $value ) ) {
			return EntryData::sanitize_value( $value );
		}

		$result = [];

		foreach ( $value as $key => $item ) {
			$field = acf_get_field( $key );
			$field = is_array( $field ) ? $field : [];

			if ( EntryData::has_sensitive_field(
				(string) $key,
				(string) ( $field['name'] ?? '' ),
				(string) ( $field['label'] ?? '' ),
				(string) ( $field['type'] ?? '' )
			) ) {
				continue;
			}

			$sanitized = $this->sanitize_acf_value( $item );

			if ( null !== $sanitized ) {
				$result[ $key ] = $sanitized;
			}
		}

		return $result;
	}

	/**
	 * Get form.
	 *
	 * @return array|false
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function get_form() {
		// Current ACFE tokens use a separate encryption context from legacy ACF forms.
		$submitted = function_exists( 'acfe_get_form_sent' ) ? acfe_get_form_sent() : false;

		if ( is_array( $submitted ) ) {
			return $submitted;
		}

		$acf_form = Request::filter_input( INPUT_POST, '_acf_form' );

		if ( ! $acf_form ) {
			return false;
		}

		// Load registered form using id.
		$form = acf()->form_front->get_form( $acf_form );

		if ( $form ) {
			return $form;
		}

		// Fallback to encrypted JSON.
		$form = Utils::json_decode_arr( acf_decrypt( $acf_form ) );

		return $form ?: false;
	}

	/**
	 * Find required CAPTCHA fields from the form's registered field groups.
	 *
	 * @param array $form Registered ACFE form.
	 *
	 * @return bool
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function has_required_recaptcha( array $form ): bool {
		$field_groups = acfe_as_array( $form['field_groups'] ?? [] );

		if ( ! empty( $form['post_field_groups'] ) ) {
			$field_groups = wp_list_pluck( acf_get_field_groups( [ 'post_id' => $form['post_field_groups'] ] ), 'key' );
		}

		foreach ( $field_groups as $group_key ) {
			$fields = acf_get_fields( $group_key );

			if ( ! $fields ) {
				continue;
			}

			foreach ( acfe_get_fields_details_recursive( $fields ) as $details ) {
				$field = $details['field'];

				if ( $this->is_recaptcha( $field ) && ! empty( $field['required'] ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Enqueue scripts.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		if ( ! $this->captcha_added ) {
			return;
		}

		$min  = hcap_min_suffix();
		$deps = [ 'jquery', 'hcaptcha' ];

		if ( wp_script_is( 'acf-extended-input', 'registered' ) ) {
			$deps[] = 'acf-extended-input';
		}

		wp_enqueue_script(
			self::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-acfe$min.js",
			$deps,
			HCAPTCHA_VERSION,
			true
		);
	}

	/**
	 * Whether it is the reCaptcha field.
	 *
	 * @param array $field Field.
	 *
	 * @return bool
	 */
	private function is_recaptcha( array $field ): bool {
		return isset( $field['type'] ) && 'acfe_recaptcha' === $field['type'];
	}

	/**
	 * Inspect field types inside ACF groups and repeater rows without copying other values.
	 *
	 * @param array  $emails Addresses collected so far.
	 * @param string $type   Saved field type.
	 * @param mixed  $value  Sanitized field value.
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function collect_emails( array &$emails, string $type, $value ): void {
		if ( 'email' === $type && is_string( $value ) ) {
			$emails[] = trim( $value );

			return;
		}

		if ( ! is_array( $value ) ) {
			return;
		}

		foreach ( $value as $key => $child ) {
			$field = is_string( $key ) && 0 === strpos( $key, 'field_' ) ? acf_get_field( $key ) : [];
			$this->collect_emails( $emails, $field['type'] ?? '', $child );
		}
	}
}
