<?php
/**
 * Beaver Builder Subscribe Form class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\BeaverBuilder;

use FLBuilderModule;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;

/**
 * Protects the Beaver Builder Subscribe Form module.
 */
class Subscribe extends Base {
	/** Nonce action. */
	protected const ACTION = 'hcaptcha_beaver_builder_subscribe';

	/** Nonce name. */
	protected const NONCE = 'hcaptcha_beaver_builder_subscribe_nonce';

	/** Register hooks. */
	protected function init_hooks(): void {
		parent::init_hooks();

		add_filter( 'fl_builder_render_module_content', [ $this, 'add_subscribe_captcha' ], 10, 2 );
		add_action( 'wp_ajax_fl_builder_subscribe_form_submit', [ $this, 'verify' ], 0 );
		add_action( 'wp_ajax_nopriv_fl_builder_subscribe_form_submit', [ $this, 'verify' ], 0 );
	}

	/**
	 * Keep the inline button in the same row as the subscription fields.
	 *
	 * @param string|mixed    $out    Module markup.
	 * @param FLBuilderModule $module Module.
	 *
	 * @return string|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_subscribe_captcha( $out, FLBuilderModule $module ) {
		if ( 'subscribe-form' !== $module->slug || false === strpos( (string) $out, 'class="fl-subscribe-form ' ) ) {
			return $out;
		}

		$widget = HCaptcha::form(
			[
				'action' => self::ACTION,
				'name'   => self::NONCE,
				'id'     => $this->get_expected_id(),
			]
		);

		// In the inline template the success message follows the button and optional terms.
		$target = '<div class="fl-form-button"';

		if ( false !== strpos( $out, 'fl-subscribe-form-inline' ) && false !== strpos( $out, '<div class="fl-form-success-message"' ) ) {
			$target = '<div class="fl-form-success-message"';
		}

		return str_replace( $target, $widget . $target, (string) $out );
	}

	/** Verify before the native AJAX callback subscribes the email. */
	public function verify(): void {
		$error_message = API::verify_post(
			self::NONCE,
			self::ACTION,
			$this->get_expected_id(),
			EntryData::with_emails(
				[
					'data' => EntryData::from_post(
						[
							'email' => 'email',
							'name'  => 'name',
						]
					),
				],
				[ $this->native_email() ]
			)
		);

		if ( null !== $error_message ) {
			wp_send_json( [ 'error' => $error_message ] );
		}
	}

	/** Get the signed form identity. */
	protected function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'subscribe',
		];
	}
}
