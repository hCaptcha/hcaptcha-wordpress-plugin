<?php
/**
 * The Login class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Divi;

use HCaptcha\Abstracts\LoginBase;
use WP_Block;

/**
 * Class Login.
 */
class Login extends LoginBase {
	use Component;

	/**
	 * Login form shortcode tag.
	 */
	public const TAG = 'et_pb_login';

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	protected function init_hooks(): void {
		parent::init_hooks();

		add_filter( self::TAG . '_shortcode_output', [ $this, 'add_hcaptcha_to_shortcode' ], 10, 2 );
		add_filter( 'render_block', [ $this, 'add_hcaptcha_to_block' ], 10, 3 );
	}

	/**
	 * Add hCaptcha to the login form.
	 *
	 * @param string|mixed $output      Module output.
	 * @param string       $module_slug Module slug.
	 *
	 * @return string|mixed
	 * @noinspection PhpUnusedParameterInspection
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function add_hcaptcha_to_shortcode( $output, string $module_slug ) {
		if ( ! is_string( $output ) || $this->is_frontend_builder() ) {
			// Do not add captcha in the frontend builder.

			return $output;
		}

		return $this->add_divi_login_hcaptcha( $output );
	}

	/**
	 * Add hcaptcha to a Divi Login From block.
	 *
	 * @param string|mixed $block_content The block content.
	 * @param array        $block         The full block, including name and attributes.
	 * @param WP_Block     $instance      The block instance.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_hcaptcha_to_block( $block_content, array $block, WP_Block $instance ): string {
		$block_content = (string) $block_content;

		if ( 'divi/login' !== $block['blockName'] ) {
			return $block_content;
		}

		return $this->add_divi_login_hcaptcha( $block_content );
	}

	/**
	 * Add hCaptcha to the Divi login form.
	 *
	 * @param string $output Output.
	 *
	 * @return string
	 * @noinspection UnnecessaryCastingInspection
	 */
	private function add_divi_login_hcaptcha( string $output ): string {
		$hcaptcha = '';

		// Check the login status, because the class is always loading when a Divi component is active.
		if ( $this->is_login_enabled() ) {
			ob_start();

			$this->add_captcha();
			$hcaptcha = (string) ob_get_clean();
		}

		ob_start();

		/**
		 * Display hCaptcha signature.
		 */
		do_action( 'hcap_signature', $this->get_active_divi_component() . '-login' );

		$signatures = (string) ob_get_clean();

		$pattern     = '/(<p>[\s]*?<button)/';
		$replacement = $hcaptcha . $signatures . "\n$1";

		// Insert hCaptcha.
		return (string) preg_replace( $pattern, $replacement, $output );
	}

	/**
	 * Whether the active Divi component's login protection is enabled.
	 *
	 * @return bool
	 */
	protected function is_login_enabled(): bool {
		return hcaptcha()->settings()->is( $this->get_active_divi_component() . '_status', 'login' );
	}

	/**
	 * Get expected hCaptcha widget id.
	 *
	 * @return array
	 */
	protected function get_expected_id(): array {
		return [
			'source'  => $this->get_active_divi_source( __CLASS__ ),
			'form_id' => 'login',
		];
	}

	/** Check whether Divi is rendering the frontend builder. */
	protected function is_frontend_builder(): bool {
		return et_core_is_fb_enabled();
	}
}
