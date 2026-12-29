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

namespace HCaptcha\MetForm;

use Elementor\Plugin;
use Elementor\Widget_Base;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use MetForm\Core\Entries\Action as EntriesAction;
use WP_Error;
use WP_REST_Request;

/**
 * Class Form.
 */
class Form {

	/**
	 * MetForm submit button widget name.
	 */
	private const WIDGET_NAME = 'mf-button';

	/**
	 * MetForm REST route.
	 */
	private const REST_ROUTE = '#^/metform/v1/entries/(\w+)/(\w+)/?$#i';

	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_metform';

	/**
	 * Nonce name.
	 */
	private const NONCE = 'hcaptcha_metform_nonce';

	/**
	 * Script handle.
	 */
	private const HANDLE = 'hcaptcha-metform';

	/**
	 * Current MetForm form ID.
	 *
	 * @var int
	 */
	private int $form_id = 0;

	/**
	 * Whether a competing MetForm widget was hidden on this page.
	 *
	 * @var bool
	 */
	private bool $other_captcha_hidden = false;

	/**
	 * Stored native keys before runtime masking.
	 *
	 * @var array|null
	 */
	private ?array $native_captcha_settings = null;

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
		add_filter( 'elementor/widget/render_content', [ $this, 'add_hcaptcha' ], 10, 2 );
		add_filter( 'do_shortcode_tag', [ $this, 'builder_shortcode' ], 10, 2 );
		add_filter( 'option_metform_option__settings', [ $this, 'mask_other_captcha_settings' ] );
		add_filter( 'pre_update_option_metform_option__settings', [ $this, 'preserve_native_captcha_settings' ], PHP_INT_MAX, 2 );
		add_filter( 'rest_request_before_callbacks', [ $this, 'capture_form_id' ], 10, 3 );
		add_filter( 'mf_after_validation_check', [ $this, 'verify' ] );
		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
	}

	/**
	 * Native builder documents bypass Elementor's widget renderer.
	 *
	 * @param mixed  $output Rendered shortcode.
	 * @param string $tag    Shortcode name.
	 *
	 * @return mixed
	 */
	public function builder_shortcode( $output, string $tag ) {
		if ( 'metform' !== $tag || ! is_string( $output ) || false !== strpos( $output, self::NONCE ) ) {
			return $output;
		}

		$submit = strpos( $output, '<button type="submit" class="mfb-button"' );
		if ( false === $submit || ! preg_match( '/data-metform-form="(\d+)"/', $output, $matches ) ) {
			return $output;
		}

		return substr_replace( $output, $this->widget_html( (int) $matches[1] ), $submit, 0 );
	}

	/**
	 * Add hCaptcha before the MetForm submit button.
	 *
	 * @param string|mixed $content Widget content.
	 * @param Widget_Base  $widget  Elementor widget.
	 *
	 * @return string
	 */
	public function add_hcaptcha( $content, Widget_Base $widget ): string {
		$content = (string) $content;

		if ( 'mf-recaptcha' === $widget->get_name() ) {
			$this->other_captcha_hidden = true;

			// MetForm rejects a form with a reCAPTCHA widget as an unauthorized submission
			// unless the response field is posted. Its token check is skipped with the masked keys.
			return '<input type="hidden" name="g-recaptcha-response" value="" />';
		}

		if ( self::WIDGET_NAME !== $widget->get_name() ) {
			return $content;
		}

		// MetForm parses this widget as a React template. Close void inputs and use React honeypot props.
		$hcaptcha = $this->widget_html( $this->get_form_id() );
		$hcaptcha = strtr(
			$hcaptcha,
			[
				'readonly inputmode=' => 'readOnly inputMode=',
				' autocomplete='      => ' autoComplete=',
				' tabindex='          => ' tabIndex=',
			]
		);

		return preg_replace( '~(<input\b[^>]*)(?<!/)>~i', '$1 />', $hcaptcha ) . $content;
	}

	/**
	 * Generate the field for either MetForm renderer.
	 *
	 * @param int $form_id Form post ID.
	 *
	 * @return string
	 */
	private function widget_html( int $form_id ): string {
		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => [
				'source'  => HCaptcha::get_class_source( __CLASS__ ),
				'form_id' => $form_id,
			],
		];

		// MetForm embeds widget output in a JavaScript template literal.
		$hcaptcha = str_replace(
			[ '\\', '`', '$' ],
			[ '&#92;', '&#96;', '&#36;' ],
			HCaptcha::form( $args )
		);

		return '<div class="hcaptcha-metform-placeholder">' . $hcaptcha . "</div>\n";
	}

	/**
	 * Hide native reCAPTCHA keys while rendering or submitting a protected form.
	 *
	 * @param mixed $settings MetForm global settings.
	 * @return mixed
	 */
	public function mask_other_captcha_settings( $settings ) {
		$this->native_captcha_settings = null;

		if (
			( defined( 'REST_REQUEST' ) && REST_REQUEST && ! $this->form_id ) ||
			! is_array( $settings ) ||
			is_admin()
		) {
			return $settings;
		}

		foreach ( [ 'mf_recaptcha_site_key', 'mf_recaptcha_secret_key', 'mf_recaptcha_site_key_v3', 'mf_recaptcha_secret_key_v3' ] as $key ) {
			$this->native_captcha_settings[ $key ] = $settings[ $key ] ?? '';
			$settings[ $key ]                      = '';
		}

		return $settings;
	}

	/**
	 * Keep native keys when a caller saves back masked reads with unrelated changes.
	 *
	 * @param mixed $value New settings.
	 * @param mixed $old_value Settings read in this request.
	 * @return mixed
	 */
	public function preserve_native_captcha_settings( $value, $old_value ) {
		if ( ! is_array( $value ) || ! is_array( $old_value ) || null === $this->native_captcha_settings ) {
			return $value;
		}

		foreach ( $this->native_captcha_settings as $key => $stored ) {
			if ( array_key_exists( $key, $value ) && '' === $value[ $key ] && '' === ( $old_value[ $key ] ?? null ) ) {
				$value[ $key ] = $stored;
			}
		}

		return $value;
	}

	/**
	 * Capture the form ID from the current MetForm REST request.
	 *
	 * @param mixed           $response Result to send to the client.
	 * @param array           $handler  Route handler used for the request.
	 * @param WP_REST_Request $request  Request used to generate the response.
	 *
	 * @return mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function capture_form_id( $response, array $handler, WP_REST_Request $request ) {
		if ( is_wp_error( $response ) || 'POST' !== $request->get_method() ||
			! preg_match( self::REST_ROUTE, $request->get_route(), $matches ) ) {
			return $response;
		}

		$action = $request['action'];

		if ( ! is_string( $action ) || 0 !== strcasecmp( $action, 'insert' ) ) {
			return $response;
		}

		$route_id   = filter_var( $matches[2], FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] );
		$request_id = $request['id'];
		$request_id = is_string( $request_id ) || is_int( $request_id )
			? filter_var( $request_id, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] )
			: false;

		if ( $route_id !== $request_id || false === $route_id || 0 !== strcasecmp( $matches[1], 'insert' ) ) {
			$this->form_id = 0;

			return new WP_Error(
				'hcaptcha_metform_invalid_form_id',
				__( 'Invalid MetForm form ID.', 'hcaptcha-for-forms-and-more' ),
				[ 'status' => 400 ]
			);
		}

		$this->form_id = $request_id;

		return $response;
	}

	/**
	 * Verify hCaptcha.
	 *
	 * @param array|mixed $validation MetForm validation data.
	 *
	 * @return array
	 */
	public function verify( $validation ): array {
		$validation = (array) $validation;

		if ( empty( $validation['is_valid'] ) ) {
			return $validation;
		}

		$form_data = (array) ( $validation['form_data'] ?? [] );
		$error     = API::verify( $this->get_entry( $form_data ) );

		if ( null !== $error ) {
			$validation['is_valid'] = false;
			$validation['message']  = $error;
		}

		return $validation;
	}

	/**
	 * Get entry.
	 *
	 * @param array $form_data Form data.
	 *
	 * @return array
	 */
	private function get_entry( array $form_data ): array {
		$form   = get_post( $this->form_id );
		$emails = [];

		$entry = [
			'nonce_name'         => self::NONCE,
			'nonce_action'       => self::ACTION,
			'h-captcha-response' => $form_data['h-captcha-response'] ?? '',
			'form_date_gmt'      => $form->post_modified_gmt ?? null,
			'post_data'          => $form_data,
			'data'               => $this->get_data( $form_data, $emails ),
			'expected_id'        => [
				'source'  => HCaptcha::get_class_source( __CLASS__ ),
				'form_id' => $this->form_id,
			],
		];

		return EntryData::with_emails( $entry, $emails );
	}

	/**
	 * Get data for anti-spam checks.
	 *
	 * @param array $form_data Form data.
	 * @param array $emails    Native email values.
	 *
	 * @return array
	 */
	private function get_data( array $form_data, array &$emails ): array {
		$data = [];
		$name = [];

		foreach ( $this->get_fields() as $field_name => $field ) {
			$field_name = (string) $field_name;
			$field      = (array) $field;
			$type       = (string) ( $field['widgetType'] ?? '' );

			if ( 'mf-email' === $type && array_key_exists( $field_name, $form_data ) ) {
				$this->add_recipients( $emails, $form_data[ $field_name ] );
			}

			$value = $this->get_field_value( $form_data, $field_name, $field );

			if ( null === $value ) {
				continue;
			}

			$label      = (string) ( $field['mf_input_label'] ?? '' );
			$input_name = (string) ( $field['mf_input_name'] ?? $field_name );

			$key = $label ?: $input_name;

			if ( is_scalar( $value ) && $this->is_name_field( $type, $input_name, $label ) ) {
				$name[] = $value;
			}

			EntryData::add_field( $data, $key, $value, $field_name );
		}

		EntryData::add_name( $data, $name );

		return $data;
	}

	/**
	 * Get a normalized form field value.
	 *
	 * @param array  $form_data Form data.
	 * @param string $field_name Field name.
	 * @param array  $field      Field metadata.
	 *
	 * @return array|string|null
	 */
	private function get_field_value( array $form_data, string $field_name, array $field ) {
		if ( EntryData::has_sensitive_field(
			$field_name,
			(string) ( $field['widgetType'] ?? '' ),
			(string) ( $field['mf_input_name'] ?? '' ),
			(string) ( $field['mf_input_label'] ?? '' )
		) ) {
			return null;
		}

		if ( ! array_key_exists( $field_name, $form_data ) ) {
			return null;
		}

		$value = EntryData::sanitize_value( $form_data[ $field_name ] );

		return '' === $value || [] === $value ? null : $value;
	}

	/**
	 * Determine whether the field contains a name or a part of a name.
	 *
	 * @param string $type       MetForm widget type.
	 * @param string $input_name Input name.
	 * @param string $label      Input label.
	 *
	 * @return bool
	 */
	private function is_name_field( string $type, string $input_name, string $label ): bool {
		return in_array( $type, [ 'mf-listing-fname', 'mf-listing-lname' ], true ) ||
			'name' === $input_name ||
			'name' === strtolower( $label );
	}

	/**
	 * Get MetForm fields.
	 *
	 * @return array
	 */
	protected function get_fields(): array {
		return (array) EntriesAction::instance()->get_fields( $this->form_id );
	}

	/**
	 * Enqueue MetForm integration script.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		if ( $this->other_captcha_hidden ) {
			wp_dequeue_script( 'recaptcha-v2' );
			wp_dequeue_script( 'recaptcha-v3' );
		}

		if ( ! hcaptcha()->form_shown ) {
			return;
		}

		wp_enqueue_script(
			self::HANDLE,
			HCAPTCHA_URL . '/assets/js/hcaptcha-metform.min.js',
			[ 'jquery' ],
			HCAPTCHA_VERSION,
			true
		);
	}

	/**
	 * Get the current MetForm document ID.
	 *
	 * @return int
	 */
	protected function get_form_id(): int {
		$documents = Plugin::$instance->documents ?? null;

		if ( ! $documents || ! method_exists( $documents, 'get_current' ) ) {
			return 0;
		}

		$document = $documents->get_current();

		return $document && method_exists( $document, 'get_main_id' )
			? (int) $document->get_main_id()
			: 0;
	}

	/**
	 * Include each recipient accepted by wp_mail() for an email field.
	 *
	 * @param array $emails Policy mailboxes.
	 * @param mixed $value  Submitted field value.
	 */
	private function add_recipients( array &$emails, $value ): void {
		$values = (array) $value;

		foreach ( array_filter( $values, 'is_string' ) as $address ) {
			foreach ( explode( ',', $address ) as $recipient ) {
				$emails[] = preg_match( '/<([^<>]+)>/', $recipient, $match ) ? $match[1] : trim( $recipient );
			}
		}
	}
}
