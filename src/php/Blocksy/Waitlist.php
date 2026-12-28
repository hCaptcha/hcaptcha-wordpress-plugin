<?php
/**
 * Waitlist class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Blocksy;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use WP_Error;

/**
 * Class Waitlist.
 */
class Waitlist {
	/**
	 * Script handle.
	 */
	private const HANDLE = 'hcaptcha-blocksy';

	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_blocksy_waitlist';

	/**
	 * Nonce name.
	 */
	private const NONCE = 'hcaptcha_blocksy_waitlist_nonce';

	/**
	 * Class constructor.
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
		add_action( 'blocksy:ext:woocommerce-extra:waitlist:subscribe:fields', [ $this, 'render_field' ] );
		// Older versions of Blocksy Companion do not have the action above.
		add_action( 'blocksy:woocommerce:product:custom:layer', [ $this, 'before_layer' ], 0 );
		add_action( 'blocksy:woocommerce:product:custom:layer', [ $this, 'after_layer' ], 20 );
		add_filter( 'hcap_print_hcaptcha_scripts', [ $this, 'needs_scripts' ], 0 );

		add_filter( 'blocksy:ext:woocommerce-extra:waitlist:subscribe:validate', [ $this, 'verify' ], 10, 3 );

		add_action( 'wp_head', [ $this, 'print_inline_styles' ] );
		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
		add_filter( 'script_loader_tag', [ $this, 'add_type_module' ], 10, 3 );
	}

	/**
	 * Quick View can load its first form after the page footer has run.
	 *
	 * @param bool|mixed $shown Whether a form has already been rendered.
	 *
	 * @return bool
	 */
	public function needs_scripts( $shown ): bool {
		return $shown || class_exists( 'Blocksy\\Extensions\\WoocommerceExtra\\QuickView', false );
	}

	/**
	 * Render inside the shared waitlist subscription form.
	 *
	 * @return void
	 */
	public function render_field(): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Generated widget markup.
		echo $this->get_widget();
	}

	/**
	 * Before Blocksy Waitlist layer.
	 *
	 * @param array|mixed $layer Layer.
	 *
	 * @return void
	 */
	public function before_layer( $layer ): void {
		if ( ! $this->is_waitlist_layer( $layer ) ) {
			return;
		}

		ob_start();
	}

	/**
	 * After Blocksy Waitlist layer.
	 *
	 * Add the widget to the subscription form, if it is not there yet.
	 *
	 * @param array|mixed $layer Layer.
	 *
	 * @return void
	 */
	public function after_layer( $layer ): void {
		if ( ! $this->is_waitlist_layer( $layer ) ) {
			return;
		}

		$output = (string) ob_get_clean();
		$search = '<button class="ct-button" type="submit">';

		// A product in stock has no form.
		if ( false !== strpos( $output, $search ) && false === strpos( $output, self::NONCE ) ) {
			$output = str_replace( $search, $this->get_widget() . "\n" . $search, $output );
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup of Blocksy and the generated widget.
		echo $output;
	}

	/**
	 * Verify captcha.
	 *
	 * @param ?WP_Error|mixed $value      Validation value.
	 * @param int             $product_id Product ID.
	 * @param string          $email      Email.
	 *
	 * @return ?WP_Error
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function verify( $value, int $product_id, string $email ): ?WP_Error {
		if ( ! ( null === $value || $value instanceof WP_Error ) ) {
			$value = null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification
		$error_message = API::verify( $this->get_entry( wp_unslash( $_POST ), $product_id, $email ) );

		if ( null !== $error_message ) {
			$value = $value ?? new WP_Error( 'hcaptcha_error', $error_message );
			$value->add( 'hcaptcha_error', $error_message );
		}

		return $value;
	}

	/**
	 * Enqueue scripts.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		if ( ! $this->needs_scripts( hcaptcha()->form_shown ) ) {
			return;
		}

		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-blocksy$min.js",
			[],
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

	/**
	 * Print inline styles.
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	public function print_inline_styles(): void {
		/* language=CSS */
		$css = '
	.ct-product-waitlist-form input[type="email"] {
		grid-row: 1;
	}

	.ct-product-waitlist-form h-captcha {
		grid-row: 2;
		margin-bottom: 0;
	}

	.ct-product-waitlist-form button {
		grid-row: 3;
	}
';

		HCaptcha::css_display( $css );
	}

	/**
	 * Whether the layer contains the waitlist.
	 *
	 * @param array|mixed $layer Layer.
	 *
	 * @return bool
	 */
	private function is_waitlist_layer( $layer ): bool {
		return is_array( $layer ) && 'product_waitlist' === ( $layer['id'] ?? '' );
	}

	/**
	 * Get the widget for the subscription form.
	 *
	 * @return string
	 */
	private function get_widget(): string {
		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_expected_id(),
		];

		return HCaptcha::form( $args );
	}

	/**
	 * Get entry.
	 *
	 * @param array  $form_data  Unslashed form data.
	 * @param int    $product_id Native product ID.
	 * @param string $email      Native subscriber email.
	 *
	 * @return array
	 */
	private function get_entry( array $form_data, int $product_id, string $email ): array {
		$form_data['email']      = $email;
		$form_data['product_id'] = (string) $product_id;

		$post = get_post( $product_id );

		$entry = [
			'nonce_name'         => self::NONCE,
			'nonce_action'       => self::ACTION,
			'h-captcha-response' => $form_data['h-captcha-response'] ?? '',
			'form_date_gmt'      => $post->post_modified_gmt ?? null,
			'data'               => EntryData::from_array(
				$form_data,
				[
					'email'      => 'email',
					'product_id' => 'product_id',
				]
			),
			'expected_id'        => $this->get_expected_id(),
		];

		return EntryData::with_emails( $entry, [ $email ] );
	}

	/**
	 * Get expected hCaptcha widget id.
	 *
	 * @return array
	 */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'waitlist',
		];
	}
}
