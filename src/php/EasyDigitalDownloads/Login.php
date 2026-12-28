<?php
/**
 * The Form class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\EasyDigitalDownloads;

use HCaptcha\Helpers\HCaptcha;
use WP_Block;

/**
 * Class Form.
 */
class Login {
	use CheckoutLogin;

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
		Gateway::init();
		add_filter( 'render_block', [ $this, 'add_captcha' ], 10, 3 );
		add_action( 'edd_checkout_login_fields_after', [ $this, 'add_checkout_captcha' ] );
		add_action( 'edd_register_fields_before', [ $this, 'prepare_checkout_login' ] );
		add_action( 'edd_user_login', [ $this, 'verify' ], 9 );
		if ( ! hcaptcha()->settings()->is( 'easy_digital_downloads_status', 'checkout' ) ) {
			$this->register_checkout_login_hooks();
		}
		add_filter( 'edd_errors', [ $this, 'errors' ] );
		add_action( 'hcap_delay_api', [ $this, 'delay_api' ], 0 );
	}

	/** Load the login scripts before EDD swaps registration for an AJAX login fragment. */
	public function prepare_checkout_login(): void {
		if ( 'both' !== edd_get_option( 'show_register_form', 'none' ) ) {
			return;
		}

		hcaptcha()->form_shown = true;
		$this->enqueue_checkout_login();
	}

	/** Enqueue the checkout login adapter. */
	private function enqueue_checkout_login(): void {
		$this->login_form_shown = true;

		$min = hcap_min_suffix();
		wp_enqueue_script(
			'hcaptcha-easy-digital-downloads',
			HCAPTCHA_URL . "/assets/js/hcaptcha-easy-digital-downloads$min.js",
			[ 'jquery', 'wp-hooks' ],
			HCAPTCHA_VERSION,
			true
		);
	}

	/** Add hCaptcha to the checkout login form, including the checkout block. */
	public function add_checkout_captcha(): void {
		$this->enqueue_checkout_login();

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

		return HCaptcha::insert_before(
			'#<div class="edd-blocks-form__group edd-blocks-form__group-submit">[\s\S]*?<input id="edd_login_submit"#',
			'<div class="edd-blocks-form__group">' . HCaptcha::form( $args ) . '</div>',
			(string) $block_content
		);
	}

	/**
	 * Verify login form.
	 *
	 * @return void
	 */
	public function verify(): void {
		$this->error_message = $this->verify_proof();

		if ( null !== $this->error_message ) {
			// Prevent login.
			remove_action( 'edd_user_login', 'edd_process_login_form' );
		}
	}

	/** Verify the login widget when checkout protection is disabled. */
	private function verify_proof(): ?string {
		return $this->verify_entry(
			[
				'nonce_name'   => self::NONCE,
				'nonce_action' => self::ACTION,
				'expected_id'  => $this->get_expected_id(),
			]
		);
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
