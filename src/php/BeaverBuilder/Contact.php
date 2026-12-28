<?php
/**
 * The Contact class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\BeaverBuilder;

use FLBuilderModule;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\Request;
use stdClass;

/**
 * Class Contact.
 */
class Contact extends Base {

	/**
	 * Nonce action.
	 */
	protected const ACTION = 'hcaptcha_beaver_builder';

	/**
	 * Nonce name.
	 */
	protected const NONCE = 'hcaptcha_beaver_builder_nonce';

	/**
	 * Add hooks.
	 *
	 * @return void
	 */
	public function init_hooks(): void {
		parent::init_hooks();

		add_filter( 'fl_builder_render_module_content', [ $this, 'add_beaver_builder_captcha' ], 10, 2 );
		add_action( 'fl_module_contact_form_before_send', [ $this, 'verify' ], 10, 5 );
	}

	/**
	 * Filters the `Beaver Builder Contact Form` submit button HTML and adds hCaptcha.
	 *
	 * @param string|mixed    $out    Button html.
	 * @param FLBuilderModule $module Button module.
	 *
	 * @return string|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_beaver_builder_captcha( $out, FLBuilderModule $module ) {
		// Process contact form only.
		if ( false === strpos( (string) $out, '<form class="fl-contact-form"' ) ) {
			return $out;
		}

		return $this->add_hcap_form( (string) $out, $module );
	}

	/**
	 * Verify request.
	 *
	 * @param string|mixed $mailto   Email address.
	 * @param string       $subject  Email subject.
	 * @param string       $template Email template.
	 * @param string[]     $headers  Email headers.
	 * @param stdClass     $settings Settings.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function verify( $mailto, string $subject, string $template, array $headers, stdClass $settings ): void {

		$result = API::verify( $this->get_entry() );

		if ( null === $result ) {
			return;
		}

		$response = [
			'error'   => true,
			'message' => $result,
		];

		wp_send_json( $response );
	}

	/**
	 * Get entry.
	 *
	 * @return array
	 */
	private function get_entry(): array {
		$post_id = (int) Request::filter_input( INPUT_POST, 'post_id' );
		$post    = get_post( $post_id );

		$entry = [
			'nonce_name'         => self::NONCE,
			'nonce_action'       => self::ACTION,
			'h-captcha-response' => Request::filter_input( INPUT_POST, 'h-captcha-response' ),
			'form_date_gmt'      => $post->post_modified_gmt ?? null,
			'data'               => $this->get_data(),
			'expected_id'        => $this->get_expected_id(),
		];

		return EntryData::with_emails( $entry, [ $this->native_email() ] );
	}

	/**
	 * Get form data for anti-spam checks.
	 *
	 * @return array
	 */
	private function get_data(): array {
		return EntryData::from_post(
			[
				'name'    => 'name',
				'subject' => 'subject',
				'email'   => 'email',
				'phone'   => 'phone',
				'message' => 'message',
			]
		);
	}
}
