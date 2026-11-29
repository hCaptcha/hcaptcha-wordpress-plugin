<?php
/**
 * Avada user registration class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Avada;

use HCaptcha\Abstracts\RegisterBase;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use WP_Error;

/** Protects the Avada user registration element. */
class Register extends RegisterBase {
	/** Nonce action. */
	private const ACTION = 'hcaptcha_avada_register';

	/** Nonce name. */
	private const NONCE = 'hcaptcha_avada_register_nonce';

	/** Constructor. */
	public function __construct() {
		$this->init_owner_hooks();
		$this->init_auto_verify_hooks();
		add_filter( 'do_shortcode_tag', [ $this, 'add_captcha' ], 10, 4 );
		add_filter( 'registration_errors', [ $this, 'verify' ], 9, 3 );
	}

	/**
	 * Insert hCaptcha inside the Avada registration form.
	 *
	 * @param string|mixed $output Shortcode markup.
	 * @param string       $tag    Shortcode tag.
	 * @param mixed        $attr   Attributes.
	 * @param mixed        $matches Shortcode match.
	 *
	 * @return string|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_captcha( $output, string $tag, $attr, $matches ) {
		if ( 'fusion_register' !== $tag || false === strpos( (string) $output, '<form ' ) ) {
			return $output;
		}

		$container = strpos( (string) $output, 'class="fusion-login-submit-wrapper"' );
		$button    = false !== $container ? strpos( (string) $output, '<button ', $container ) : false;

		if ( false === $button ) {
			return $output;
		}

		$widget = HCaptcha::form(
			[
				'action' => self::ACTION,
				'name'   => self::NONCE,
				'id'     => $this->get_expected_id(),
			]
		);

		return substr_replace( (string) $output, $widget, $button, 0 );
	}

	/**
	 * Verify before Avada redirects or WordPress creates an account.
	 *
	 * @param WP_Error|mixed $errors Native errors.
	 * @param string         $login  Username.
	 * @param string         $email  Email.
	 *
	 * @return WP_Error|mixed
	 */
	public function verify( $errors, string $login, string $email ) {
		if ( ! $this->can_handle_request() ) {
			return $errors;
		}

		$error_message = API::verify_post(
			self::NONCE,
			self::ACTION,
			$this->get_expected_id(),
			[
				'data' => EntryData::from_array(
					[
						'username' => $login,
						'email'    => $email,
					],
					[]
				),
			]
		);

		return HCaptcha::add_error_message( $errors, $error_message );
	}

	/** Match Avada wp-login.php registration request. */
	protected function can_handle_request(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST['fusion_login_box'] ) && $this->is_wp_login_action( 'register' );
	}

	/** Get the signed form identity. */
	protected function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'register',
		];
	}
}
