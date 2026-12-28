<?php
/**
 * 'Register' class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\ProfileBuilder;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use WP_Error;

/**
 * Class Register.
 */
class Register {

	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_profile_builder_register';

	/**
	 * Nonce name.
	 */
	private const NONCE = 'hcaptcha_profile_builder_register_nonce';

	/**
	 * Script handle of the Profile Builder uploader.
	 */
	private const UPLOAD_HANDLE = 'wppb-upload-script';

	/**
	 * The hCaptcha validation error message.
	 *
	 * @var string|null
	 */
	private ?string $error_message = null;

	/**
	 * Whether the registration form is on the page.
	 *
	 * @var bool
	 */
	private bool $form_shown = false;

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
	protected function init_hooks(): void {
		add_action( 'wppb_register_form_content', [ $this, 'add_captcha' ] );
		add_action( 'wp_footer', [ $this, 'add_upload_captcha' ] );
		add_action( 'wp_ajax_nopriv_wppb_ajax_simple_avatar', [ $this, 'verify_upload' ], 0 );
		add_filter( 'wppb_output_field_errors_filter', [ $this, 'verify' ], 10, 4 );
		add_filter( 'wppb_general_top_error_message', [ $this, 'general_top_error_message' ] );
	}

	/**
	 * Add captcha.
	 *
	 * @param string|mixed $form_content Form content.
	 *
	 * @return string|mixed
	 */
	public function add_captcha( $form_content ) {
		if ( ! is_user_logged_in() ) {
			HCaptcha::enqueue_form_upload();
		}

		$this->form_shown = true;

		// Do not close this tag.
		$search = '<p class="form-submit"';

		return str_replace( $search, $this->get_captcha() . $search, $form_content );
	}

	/**
	 * Add hCaptcha for avatars uploaded outside the registration form.
	 *
	 * Profile Builder can show its fields at the WooCommerce checkout.
	 *
	 * @return void
	 */
	public function add_upload_captcha(): void {
		if ( $this->form_shown || is_user_logged_in() || ! wp_script_is( self::UPLOAD_HANDLE ) ) {
			return;
		}

		HCaptcha::enqueue_form_upload();

		// A file needs a timing token as old as the page.
		$template = $this->get_captcha() . '<input type="hidden" name="hcap_fst_token">';

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<div id="hcaptcha-profile-builder-upload" style="display: none;">' . "\n$template\n</div>\n";
	}

	/** Match the native uploader's text response and WP_Error structure. */
	public function verify_upload(): void {
		$error = API::verify_upload( self::NONCE, self::ACTION, $this->get_expected_id() );

		if ( null !== $error ) {
			echo wp_json_encode( new WP_Error( 'hcaptcha', $error ) );
			wp_die();
		}
	}

	/**
	 * Verify login form.
	 *
	 * @param string[]|mixed $output_field_errors Validation errors.
	 * @param array          $form_fields         Form fields.
	 * @param array          $global_request      Copy of $_POST.
	 * @param string         $form_type           Form type.
	 *
	 * @return WP_Error|mixed
	 */
	public function verify( $output_field_errors, array $form_fields, array $global_request, string $form_type ) {
		if ( 'register' !== $form_type ) {
			return $output_field_errors;
		}

		$this->error_message = API::verify_post(
			self::NONCE,
			self::ACTION,
			$this->get_expected_id(),
			EntryData::with_emails( [ 'data' => EntryData::from_array( wp_unslash( $global_request ), [] ) ], [ $this->get_native_email( $form_fields, $global_request ) ] )
		);

		if ( null === $this->error_message ) {
			return $output_field_errors;
		}

		$output_field_errors   = (array) $output_field_errors;
		$output_field_errors[] = $this->error_message;

		return $output_field_errors;
	}

	/**
	 * Error message.
	 *
	 * @param string|mixed $top_error_message Error message.
	 *
	 * @return string|mixed
	 */
	public function general_top_error_message( $top_error_message ) {
		if ( ! $this->error_message ) {
			return $top_error_message;
		}

		return $top_error_message . '<p class="wppb-error">' . $this->error_message . '</p>';
	}

	/**
	 * Get hCaptcha of the registration form.
	 *
	 * @return string
	 */
	private function get_captcha(): string {
		return HCaptcha::form(
			[
				'action' => self::ACTION,
				'name'   => self::NONCE,
				'id'     => $this->get_expected_id(),
			]
		);
	}

	/**
	 * Get the expected form identity.
	 *
	 * @return array
	 */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'register',
		];
	}

	/**
	 * Get the address accepted by the native default email field.
	 *
	 * @param array $form_fields    Native form fields.
	 * @param array $global_request Native request data.
	 *
	 * @return string
	 */
	private function get_native_email( array $form_fields, array $global_request ): string {
		if (
			! isset( $global_request['email'] ) ||
			! is_scalar( $global_request['email'] ) ||
			! in_array( 'Default - E-mail', array_column( $form_fields, 'field' ), true )
		) {
			return '';
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Profile Builder filter.
		$email = apply_filters( 'wppb_before_processing_email_from_forms', wp_unslash( (string) $global_request['email'] ) );

		return is_scalar( $email ) ? sanitize_text_field( trim( (string) $email ) ) : '';
	}
}
