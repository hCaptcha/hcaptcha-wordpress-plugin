<?php
/**
 * EmailOptin class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Divi;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;

/**
 * Class EmailOptin.
 */
class EmailOptin {
	use Component;

	/**
	 * Script handle.
	 */
	public const HANDLE = 'hcaptcha-divi-email-optin';

	/**
	 * Nonce action.
	 */
	public const ACTION = 'hcaptcha_divi_email_optin';

	/**
	 * Nonce name.
	 */
	public const NONCE = 'hcaptcha_divi_email_optin_nonce';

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
		add_filter( 'et_pb_module_shortcode_attributes', [ $this, 'disable_native_spam_service' ], 10, 3 );
		add_filter( 'pre_option', [ $this, 'filter_native_spam_option' ], 10, 2 );
		add_filter( 'et_pb_signup_form_field_html_submit_button', [ $this, 'add_captcha' ], 10, 2 );
		add_filter( 'render_block_divi/signup', [ $this, 'add_captcha' ] );
		add_action( 'wp_ajax_et_pb_submit_subscribe_form', [ $this, 'verify' ], 9 );
		add_action( 'wp_ajax_nopriv_et_pb_submit_subscribe_form', [ $this, 'verify' ], 9 );
		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
		add_filter( 'script_loader_tag', [ $this, 'add_type_module' ], 10, 3 );
	}

	/**
	 * Keep Divi's reCAPTCHA disabled while rendering a protected Email Opt-in.
	 *
	 * @param mixed  $props Module properties.
	 * @param array  $attrs Original shortcode attributes.
	 * @param string $slug  Module slug.
	 *
	 * @return mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function disable_native_spam_service( $props, array $attrs, string $slug ) {
		if ( 'et_pb_signup' === $slug && is_array( $props ) && ! is_admin() ) {
			$props['use_spam_service'] = 'off';
		}

		return $props;
	}

	/**
	 * Mask Divi's per-module spam switch without changing the saved option.
	 *
	 * Divi reads the switch et_pb_signup_{checksum} in its submit handler. Its provider,
	 * account, and score options share the prefix and stay untouched. On other requests
	 * Divi 5 compares the switch with the module settings and saves it on a mismatch,
	 * so the switch is masked only in a signed hCaptcha submission.
	 *
	 * @param mixed  $value  Short-circuit value.
	 * @param string $option Option name.
	 * @return mixed
	 */
	public function filter_native_spam_option( $value, string $option ) {
		if ( ! preg_match( '/^et_pb_signup_[0-9a-f]{32}$/', $option ) || ! wp_doing_ajax() ) {
			return $value;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The widget signature selects the protected integration; verify() validates the nonce.
		$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() validates the nonce after routing.
		if ( 'et_pb_submit_subscribe_form' !== $action || ! isset( $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] ) ) {
			return $value;
		}

		$id_info = HCaptcha::decode_id_info();

		return $id_info['valid'] &&
			'email_optin' === ( $id_info['id']['form_id'] ?? '' ) &&
			$this->get_active_divi_source( __CLASS__ ) === ( $id_info['id']['source'] ?? [] )
			? 'off'
			: $value;
	}

	/**
	 * Add hCaptcha to the email optin form.
	 *
	 * @param string|mixed $html              Submit button or signup block HTML.
	 * @param string       $single_name_field Whether a single name field is being used.
	 *                                        Only applicable when "$field" is 'name'.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_captcha( $html, string $single_name_field = '' ): string {
		$html   = (string) $html;
		$search = '<p class="et_pb_newsletter_button_wrap">';

		// Divi 5 can render the module description without a signup form.
		if ( false === strpos( $html, $search ) || false !== strpos( $html, self::NONCE ) ) {
			return $html;
		}

		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_expected_id(),
		];

		$replace = HCaptcha::form( $args ) . "\n" . $search;

		// Insert hCaptcha.
		return str_replace( $search, $replace, $html );
	}

	/**
	 * Verify the email optin form.
	 *
	 * @return void
	 */
	public function verify(): void {
		$error_message = API::verify( $this->get_entry() );

		if ( null === $error_message ) {
			return;
		}

		wp_send_json( [ 'error' => $error_message ] );
	}

	/**
	 * Get the submitted signup fields.
	 *
	 * @return array
	 */
	private function get_entry(): array {
		$entry = [
			'nonce_name'   => self::NONCE,
			'nonce_action' => self::ACTION,
			'data'         => EntryData::from_post(
				[
					'email'      => 'et_email',
					'first_name' => 'et_firstname',
					'last_name'  => 'et_lastname',
				]
			),
			'expected_id'  => $this->get_expected_id(),
		];

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verification uses the nonce in this entry.
		$email = sanitize_text_field( wp_unslash( $_POST['et_email'] ?? '' ) );

		return EntryData::with_emails( $entry, [ $email ] );
	}

	/**
	 * Get expected hCaptcha widget id.
	 *
	 * @return array
	 */
	private function get_expected_id(): array {
		return [
			'source'  => $this->get_active_divi_source( __CLASS__ ),
			'form_id' => 'email_optin',
		];
	}

	/**
	 * Enqueue Email Optin script.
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
			HCAPTCHA_URL . "/assets/js/hcaptcha-divi-email-optin$min.js",
			[ 'jquery' ],
			HCAPTCHA_VERSION,
			true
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
}
