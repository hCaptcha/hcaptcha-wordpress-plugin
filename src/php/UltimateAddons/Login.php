<?php
/**
 * The Login class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\UltimateAddons;

use Elementor\Element_Base;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\Request;
use HCaptcha\Helpers\HCaptcha;
use UltimateElementor\Modules\LoginForm\Widgets\LoginForm as UltimateElementorLogin;
use WP_Error;
use WP_User;

/**
 * Class Login.
 */
class Login extends Base {

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	protected function init_hooks(): void {
		parent::init_hooks();
		$this->init_login_attempt_hooks();

		add_filter( 'wp_authenticate_user', [ $this, 'verify' ], 10, 2 );
	}

	/**
	 * Before frontend element render.
	 *
	 * @param Element_Base $element The element.
	 *
	 * @return void
	 */
	public function before_render( Element_Base $element ): void {
		if ( ! is_a( $element, UltimateElementorLogin::class ) ) {
			return;
		}

		ob_start();
	}

	/**
	 * After frontend element render.
	 *
	 * @param Element_Base $element The element.
	 *
	 * @return void
	 */
	public function add_hcaptcha( Element_Base $element ): void {
		if ( ! is_a( $element, UltimateElementorLogin::class ) ) {
			return;
		}

		$form = (string) ob_get_clean();

		if ( ! $this->is_login_limit_exceeded() ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $form;

			return;
		}

		$pattern = '/<div class="elementor-field-group.+?<button type="submit"/s';

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo HCaptcha::insert_before( $pattern, $this->get_hcap_form() . "\n", $form );
	}

	/**
	 * Verify a login form.
	 *
	 * @param WP_User|WP_Error $user     WP_User or WP_Error object if a previous callback failed authentication.
	 * @param string           $password Password to check against the user.
	 *
	 * @return WP_User|WP_Error|void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function verify( $user, string $password ) {
		$ajax = doing_action( 'wp_ajax_nopriv_uael_login_form_submit' ) || doing_action( 'wp_ajax_uael_login_form_submit' );

		// UAEL checks its login nonce before calling wp_signon() during init.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Match the native submit marker, including an empty button value.
		if ( ! $ajax && ! ( doing_action( 'init' ) && isset( $_POST['uael-login-submit'], $_POST['uael-login-nonce'] ) ) ) {
			return $user;
		}

		if ( ! $this->is_login_limit_exceeded() ) {
			return $user;
		}

		$error_message = API::verify(
			[
				'nonce_name'   => self::NONCE,
				'nonce_action' => self::ACTION,
				'data'         => EntryData::from_array(
					$ajax ? (array) Request::filter_input( INPUT_POST, 'data' ) : [ 'username' => Request::filter_input( INPUT_POST, 'username' ) ],
					[
						'username' => 'username',
					]
				),
				'expected_id'  => $this->get_expected_id(),
			]
		);

		if ( null === $error_message ) {
			return $user;
		}

		if ( ! $ajax ) {
			return new WP_Error( 'incorrect_password', $error_message );
		}

		wp_send_json_error( [ 'hCaptchaError' => $error_message ] );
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
	.uael-login-form .h-captcha {
		margin-bottom: 0;
	}
';

		HCaptcha::css_display( $css );
	}
}
