<?php
/**
 * LostPassword class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\LearnDash;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\HCaptcha;

/**
 * Class LostPassword.
 */
class LostPassword {

	/**
	 * Name and action of the LearnDash nonce in the form that requests the recovery email.
	 */
	private const EMAIL_NONCE = 'learndash-reset-password-form-nonce';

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
		add_action( 'init', [ $this, 'verify_recovery' ], 0 );
		add_filter( 'do_shortcode_tag', [ $this, 'add_captcha' ], 10, 4 );
	}

	/**
	 * Filters the output created by a shortcode callback.
	 *
	 * The shortcode prints one of three forms: the email request, the new password, or the WordPress login.
	 * Only the email request has the LearnDash nonce that verify_recovery() checks, so only it gets the widget.
	 *
	 * @param string|mixed $output Shortcode output.
	 * @param string       $tag    Shortcode name.
	 * @param array|string $attr   Shortcode attributes array or empty string.
	 * @param array        $m      Regular expression match array.
	 *
	 * @return string|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_captcha( $output, string $tag, $attr, array $m ) {
		if ( 'ld_reset_password' !== $tag ) {
			return $output;
		}

		return (string) preg_replace_callback(
			'/(name="' . self::EMAIL_NONCE . '"[\s\S]*?)(<input\s+type="submit")/',
			function ( array $matches ): string {
				$args = [
					'action' => HCAPTCHA_ACTION,
					'name'   => HCAPTCHA_NONCE,
					'id'     => $this->get_id(),
				];

				return $matches[1] . HCaptcha::form( $args ) . $matches[2];
			},
			(string) $output
		);
	}

	/**
	 * Check the email operation before LearnDash processes the shortcode on any page.
	 *
	 * The nonce alone selects this operation: LearnDash reads the other fields of the request in its own way.
	 */
	public function verify_recovery(): void {
		$nonce = self::EMAIL_NONCE;

		if (
			! isset( $_POST['user_login'], $_POST[ $nonce ] ) ||
			! is_string( $_POST[ $nonce ] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $nonce ] ) ), $nonce )
		) {
			return;
		}

		$error = API::verify_post( HCAPTCHA_NONCE, HCAPTCHA_ACTION, $this->get_id() );

		if ( null !== $error ) {
			unset( $_POST[ $nonce ] );
			wp_die( esc_html( $error ), 'hCaptcha', [ 'response' => 403 ] );
		}
	}

	/** Recovery has one identity across all self-posting pages. */
	private function get_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'lost_password',
		];
	}
}
