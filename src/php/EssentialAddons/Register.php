<?php
/**
 * The Register class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\EssentialAddons;

use Elementor\Widget_Base;
use HCaptcha\Helpers\HCaptcha;

/**
 * Class Register.
 */
class Register {
	use Base;

	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_essential_addons_register';

	/**
	 * Nonce name.
	 */
	private const NONCE = 'hcaptcha_essential_addons_register_nonce';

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
		add_action( 'eael/login-register/before-register-recaptcha', [ $this, 'add_register_hcaptcha' ] );
		add_action( 'eael/login-register/before-register', [ $this, 'verify' ] );
		add_filter( 'eael/login-register/register-form-allowed-html', [ $this, 'allow_hcaptcha_html' ] );

		add_action( 'wp_head', [ $this, 'print_inline_styles' ] );

		add_filter( 'hcap_print_hcaptcha_scripts', [ $this, 'print_hcaptcha_scripts' ], 0 );

		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
	}

	/**
	 * Add hCaptcha after all registration fields, including forms without a password input.
	 *
	 * @param Widget_Base $widget The widget.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_register_hcaptcha( Widget_Base $widget ): void {
		$args = [
			'action' => static::ACTION,
			'name'   => static::NONCE,
			'id'     => $this->get_expected_id(),
		];

		HCaptcha::form_display( $args );
	}

	/**
	 * Preserve the hCaptcha widget when Essential Addons sanitizes register markup.
	 *
	 * @param array|mixed $allowed_html Allowed HTML tags and attributes.
	 *
	 * @return array
	 */
	public function allow_hcaptcha_html( $allowed_html ): array {
		$allowed_html = (array) $allowed_html;

		$allowed_html['h-captcha'] = array_merge(
			$allowed_html['h-captcha'] ?? [],
			array_fill_keys(
				[
					'class',
					'data-sitekey',
					'data-theme',
					'data-size',
					'data-auto',
					'data-ajax',
					'data-force',
					'data-hl',
					'data-tabindex',
					'data-callback',
					'data-expired-callback',
					'data-chalexpired-callback',
					'data-open-callback',
					'data-close-callback',
					'data-error-callback',
					'data-orientation',
				],
				true
			)
		);

		return $allowed_html;
	}

	/**
	 * Verify hCaptcha.
	 *
	 * @return void
	 */
	public function verify(): void {
		// The nonce is verified in Base::base_verify().
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$this->base_verify( $_POST );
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
	#eael-register-form .h-captcha {
		margin-top: 1rem;
		margin-bottom: 0;
	}
';

		HCaptcha::css_display( $css );
	}

	/**
	 * Get expected hCaptcha widget id.
	 *
	 * @return array
	 */
	protected function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( static::class ),
			'form_id' => 'register',
		];
	}
}
