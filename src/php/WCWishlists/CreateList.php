<?php
/**
 * WooCommerce Wishlists class file.
 *
 * Add integration for WooCommerce Wishlists plugin.
 * See: https://woocommerce.com/products/woocommerce-wishlists/
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\WCWishlists;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;

/**
 * Class Create List.
 */
class CreateList {
	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_wc_create_wishlists_action';

	/**
	 * Nonce name.
	 */
	private const NONCE = 'hcaptcha_wc_create_wishlists_nonce';

	/**
	 * Create a List constructor.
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
		add_action( 'woocommerce_wishlists_before_wrapper', [ $this, 'before_wrapper' ] );
		add_action( 'woocommerce_wishlists_after_wrapper', [ $this, 'after_wrapper' ] );
		add_filter( 'woocommerce_validate_wishlist_create', [ $this, 'verify' ], 10, 2 );
		add_filter( 'pre_option_wc_wishlist_autocreate', [ $this, 'require_guest_form' ] );
	}

	/**
	 * Use the native pending-item session and Create a List form for guests.
	 * Automatic creation skips woocommerce_validate_wishlist_create.
	 *
	 * @param mixed $value Previous option override.
	 * @return mixed
	 */
	public function require_guest_form( $value ) {
		return is_user_logged_in() ? $value : 'no';
	}

	/**
	 * Before WooCommerce Wishlists wrapper action.
	 *
	 * @return void
	 */
	public function before_wrapper(): void {
		ob_start();
	}

	/**
	 * After WooCommerce Wishlists wrapper action.
	 *
	 * @return void
	 */
	public function after_wrapper(): void {
		$wrapper = (string) ob_get_clean();

		// The wrapper can also contain edit and search forms.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Native template and generated widget.
		echo preg_replace_callback( '~<form\b[^>]*>.*?</form>~is', [ $this, 'add_create_list_field' ], $wrapper ) ?? $wrapper;
	}

	/**
	 * Insert the field only before the submit row of the native create-list form.
	 *
	 * @param array $matches Form markup.
	 *
	 * @return string
	 */
	private function add_create_list_field( array $matches ): string {
		$form = $matches[0];

		if ( ! preg_match( '~<input\b(?=[^>]*\sname=["\']wlaction["\'])(?=[^>]*\svalue=["\']create-list["\'])~i', $form ) ) {
			return $form;
		}

		$pattern = '~<p\s+class=["\']form-row["\']>\s*<(?:input|button)\b[^>]*\stype=["\']submit["\']~i';

		if ( ! preg_match( $pattern, $form, $submit, PREG_OFFSET_CAPTURE ) ) {
			return $form;
		}

		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_expected_id(),
		];

		return substr_replace( $form, "\n" . HCaptcha::form( $args ) . "\n", $submit[0][1], 0 );
	}

	/**
	 * Verify captcha.
	 *
	 * @param mixed $valid_captcha Valid captcha.
	 * @param array $args Native wishlist arguments.
	 *
	 * @return mixed|bool
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function verify( $valid_captcha, array $args = [] ) {
		$email         = wp_unslash( sanitize_text_field( $args['wishlist_owner_email'] ?? '' ) );
		$error_message = API::verify_post( self::NONCE, self::ACTION, $this->get_expected_id(), EntryData::with_emails( [], [ $email ] ) );

		if ( null !== $error_message ) {
			wc_add_notice( $error_message, 'error' );

			return false;
		}

		return $valid_captcha;
	}

	/**
	 * Get the expected form identity.
	 *
	 * @return array
	 */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( static::class ),
			'form_id' => 'form',
		];
	}
}
