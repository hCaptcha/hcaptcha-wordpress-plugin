<?php
/**
 * The Form class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\EasyDigitalDownloads;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\HCaptcha;
use WP_Block;

/**
 * Class Form.
 */
class Login {

	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_easy_digital_downloads_login';

	/**
	 * Nonce name.
	 */
	private const NONCE = 'hcaptcha_easy_digital_downloads_login_nonce';

	/**
	 * The hCaptcha error message.
	 *
	 * @var string|null
	 */
	private ?string $error_message = null;

	/**
	 * Login form shown.
	 *
	 * @var bool
	 */
	private bool $login_form_shown = false;

	/**
	 * Form constructor.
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
		add_filter( 'render_block', [ $this, 'add_captcha' ], 10, 3 );
		add_action( 'edd_checkout_login_fields_after', [ $this, 'add_checkout_captcha' ] );
		add_action( 'edd_user_login', [ $this, 'verify' ], 9 );
		add_action( 'wp_ajax_nopriv_edd_process_checkout_login', [ $this, 'verify_checkout_login' ], 9 );
		add_action( 'wp_ajax_edd_process_checkout_login', [ $this, 'verify_checkout_login' ], 9 );
		add_action( 'edd_purchase', [ $this, 'verify_checkout_login' ], 9 );
		add_action( 'wp_ajax_nopriv_edd_process_checkout', [ $this, 'verify_checkout_login' ], 9 );
		add_action( 'wp_ajax_edd_process_checkout', [ $this, 'verify_checkout_login' ], 9 );
		add_filter( 'edd_errors', [ $this, 'errors' ] );
		add_action( 'hcap_delay_api', [ $this, 'delay_api' ], 0 );
	}

	/**
	 * Add hCaptcha to the checkout login form, including the checkout block.
	 *
	 * @return void
	 */
	public function add_checkout_captcha(): void {
		$this->login_form_shown = true;

		$min = hcap_min_suffix();
		wp_enqueue_script(
			'hcaptcha-easy-digital-downloads',
			HCAPTCHA_URL . "/assets/js/hcaptcha-easy-digital-downloads$min.js",
			[ 'jquery' ],
			HCAPTCHA_VERSION,
			true
		);

		if ( hcaptcha()->settings()->is( 'easy_digital_downloads_status', 'checkout' ) ) {
			// The checkout integration already displays a challenge in this form.
			return;
		}

		HCaptcha::form_display(
			[
				'action' => self::ACTION,
				'name'   => self::NONCE,
				'id'     => $this->get_expected_id(),
			]
		);
	}

	/**
	 * Add hcaptcha to MailPoet form.
	 *
	 * @param string|mixed $block_content The block content.
	 * @param array        $block         The full block, including name and attributes.
	 * @param WP_Block     $instance      The block instance.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_captcha( $block_content, array $block, WP_Block $instance ): string {
		if ( 'edd/login' !== $block['blockName'] || ! did_action( 'edd_login_fields_after' ) ) {
			return $block_content;
		}

		$this->login_form_shown = true;

		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_expected_id(),
		];

		return preg_replace(
			'#(<div class="edd-blocks-form__group edd-blocks-form__group-submit">[\s\S]*?<input id="edd_login_submit")#',
			'<div class="edd-blocks-form__group">' . HCaptcha::form( $args ) . '</div>$1',
			(string) $block_content
		);
	}

	/**
	 * Verify login form.
	 *
	 * @return void
	 */
	public function verify(): void {
		$this->error_message = API::verify_post( self::NONCE, self::ACTION, $this->get_expected_id() );

		if ( null !== $this->error_message ) {
			// Prevent login.
			remove_action( 'edd_user_login', 'edd_process_login_form' );
		}
	}

	/**
	 * Verify a checkout login before EDD authenticates the submitted user.
	 *
	 * @return void
	 * @noinspection ForgottenDebugOutputInspection
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function verify_checkout_login(): void {
		if ( ! $this->is_checkout_login_request() ) {
			return;
		}

		if ( hcaptcha()->settings()->is( 'easy_digital_downloads_status', 'checkout' ) ) {
			$error_message = API::verify_post(
				'hcaptcha_easy_digital_downloads_register_nonce',
				'hcaptcha_easy_digital_downloads_register',
				[
					'source'  => HCaptcha::get_class_source( Checkout::class ),
					'form_id' => 'checkout',
				]
			);
		} else {
			$error_message = API::verify_post( self::NONCE, self::ACTION, $this->get_expected_id() );
		}

		if ( null === $error_message ) {
			return;
		}

		$code = array_search( $error_message, hcap_get_error_messages(), true ) ?: 'fail';

		if ( function_exists( 'edd_set_error' ) ) {
			edd_set_error( $code, $error_message );
		}

		if ( function_exists( 'edd_redirect' ) && doing_action( 'edd_purchase' ) ) {
			edd_redirect( wp_get_referer() ?: edd_get_checkout_uri() );
		} elseif ( function_exists( 'edd_die' ) ) {
			do_action( 'edd_ajax_checkout_errors' );
			edd_die();
		}

		// Fall back when EDD is unavailable or its termination helper returns in tests.
		wp_die( esc_html( $error_message ), 'hCaptcha', [ 'response' => 403 ] );
	}

	/**
	 * Whether the current request can authenticate through checkout login.
	 *
	 * @return bool
	 */
	private function is_checkout_login_request(): bool {
		if ( ! $this->is_purchase_request() ) {
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- This marker only selects the native login path.
		$purchase_var = isset( $_POST['edd-purchase-var'] ) ? sanitize_text_field( wp_unslash( $_POST['edd-purchase-var'] ) ) : '';

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- This marker only selects the native login path.
		return isset( $_POST['edd_login_submit'] ) || 'needs-to-login' === $purchase_var;
	}

	/**
	 * Whether the current action is a purchase that can also process checkout login.
	 *
	 * @return bool
	 */
	private function is_purchase_request(): bool {
		return doing_action( 'edd_purchase' ) ||
			doing_action( 'wp_ajax_nopriv_edd_process_checkout' ) ||
			doing_action( 'wp_ajax_edd_process_checkout' );
	}

	/**
	 * Process errors.
	 *
	 * @param array|mixed $errors Errors.
	 *
	 * @return array|mixed
	 */
	public function errors( $errors ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$post_value = isset( $_POST['edd_action'] ) ?
			sanitize_text_field( wp_unslash( $_POST['edd_action'] ) ) :
			'';

		if ( 'user_login' !== $post_value ) {
			return $errors;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( null === $this->error_message ) {
			return $errors;
		}

		$code = array_search( $this->error_message, hcap_get_error_messages(), true ) ?: 'fail';

		$errors          = $errors ? (array) $errors : [];
		$errors[ $code ] = $this->error_message;

		return $errors;
	}

	/**
	 * Filters delay time for the hCaptcha API script.
	 *
	 * @param int|mixed $delay Number of milliseconds to delay hCaptcha API script.
	 *                         Any negative value means delay until user interaction.
	 *
	 * @return int
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function delay_api( $delay ): int {
		// Do not delay API request on login forms for compatibility with password managers.
		return $this->login_form_shown ? 0 : (int) $delay;
	}

	/**
	 * Get the expected form identity.
	 *
	 * @return array
	 */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'login',
		];
	}
}
