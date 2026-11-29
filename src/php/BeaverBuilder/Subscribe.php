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
	 * Add the widget before the module's submit button.
	 *
	 * @param string|mixed    $out    Module markup.
	 * @param FLBuilderModule $module Module.
	 *
	 * @return string|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_subscribe_captcha( $out, FLBuilderModule $module ) {
		if ( false === strpos( (string) $out, 'class="fl-subscribe-form ' ) ) {
			return $out;
		}

		$widget = HCaptcha::form(
			[
				'action' => self::ACTION,
				'name'   => self::NONCE,
				'id'     => $this->get_expected_id(),
			]
		);

		return str_replace( '<div class="fl-form-button"', $widget . '<div class="fl-form-button"', (string) $out );
	}

	/** Verify before the native AJAX callback subscribes the email. */
	public function verify(): void {
		$error_message = API::verify_post(
			self::NONCE,
			self::ACTION,
			$this->get_expected_id(),
			[
				'data' => EntryData::from_post(
					[
						'email' => 'email',
						'name'  => 'name',
					]
				),
			]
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
