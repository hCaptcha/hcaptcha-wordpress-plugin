<?php
/**
 * Essential Addons lost password form class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\EssentialAddons;

use Elementor\Widget_Base;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;

/**
 * Protects the Login | Register widget's password recovery form.
 */
class LostPassword {
	use Base;

	/** Nonce action. */
	private const ACTION = 'hcaptcha_essential_addons_lost_password';

	/** Nonce name. */
	private const NONCE = 'hcaptcha_essential_addons_lost_password_nonce';

	/** Constructor. */
	public function __construct() {
		add_action( 'eael/login-register/before-lostpassword-footer', [ $this, 'add_captcha' ] );
		add_action( 'eael/login-register/before-lostpassword-email', [ $this, 'verify' ] );
		add_filter( 'hcap_print_hcaptcha_scripts', [ $this, 'print_hcaptcha_scripts' ], 0 );
		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
	}

	/**
	 * Add hCaptcha before the recovery submit button.
	 *
	 * @param Widget_Base $widget Widget.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_captcha( Widget_Base $widget ): void {
		HCaptcha::form_display(
			[
				'action' => self::ACTION,
				'name'   => self::NONCE,
				'id'     => $this->get_expected_id(),
			]
		);
	}

	/** Verify after Essential Addons checks its own form nonce.
	 *
	 * @noinspection ForgottenDebugOutputInspection
	 */
	public function verify(): void {
		$entry         = EntryData::with_emails(
			[ 'data' => EntryData::from_post( [ 'username' => 'eael-user-lostpassword' ] ) ],
			[]
		);
		$error_message = API::verify_post( self::NONCE, self::ACTION, $this->get_expected_id(), $entry );

		if ( null === $error_message ) {
			return;
		}

		if ( wp_doing_ajax() ) {
			wp_send_json_error( $error_message );
		}

		wp_die(
			esc_html( $error_message ),
			esc_html__( 'hCaptcha error', 'hcaptcha-for-forms-and-more' ),
			[
				'back_link' => true,
				'response'  => 403,
			]
		);
	}

	/** Get the signed form identity. */
	protected function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'lost_password',
		];
	}
}
