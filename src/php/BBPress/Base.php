<?php
/**
 * Base class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\BBPress;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;

/**
 * Class Base.
 */
abstract class Base {
	/**
	 * Author email selected by bbPress for this submission.
	 *
	 * @var string|null
	 */
	private ?string $author_email = null;


	/**
	 * Base constructor.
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
		add_filter( 'bbp_filter_anonymous_post_data', [ $this, 'capture_author' ], PHP_INT_MAX );
		add_action( static::ADD_CAPTCHA_HOOK, [ $this, 'add_captcha' ] );
		add_action( static::VERIFY_HOOK, [ $this, 'verify' ] );
	}

	/**
	 * Add captcha to the form.
	 *
	 * @return void
	 */
	public function add_captcha(): void {
		$args = [
			'action' => static::ACTION,
			'name'   => static::NAME,
			'id'     => $this->get_expected_id(),
		];

		HCaptcha::form_display( $args );
	}

	/**
	 * Verify captcha.
	 *
	 * @return bool
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function verify(): bool {
		$entry = $this->get_entry();

		if ( null !== $this->author_email ) {
			$entry              = EntryData::with_emails( $entry, [ $this->author_email ] );
			$this->author_email = null;
		}

		$error_message = API::verify( $entry );

		if ( null !== $error_message ) {
			bbp_add_error( 'hcap_error', $error_message );

			return false;
		}

		return true;
	}

	/**
	 * Get hCaptcha verification entry.
	 *
	 * @return array
	 */
	protected function get_entry(): array {
		return [
			'nonce_name'   => static::NAME,
			'nonce_action' => static::ACTION,
			'expected_id'  => $this->get_expected_id(),
		];
	}

	/**
	 * Get expected hCaptcha widget id.
	 *
	 * @return array
	 */
	protected function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( static::class ),
			'form_id' => str_replace( 'hcaptcha_bbp_', '', static::ACTION ),
		];
	}

	/**
	 * Remember the canonical author email before the native error gate.
	 *
	 * @param array $data Anonymous author data.
	 *
	 * @return array
	 */
	public function capture_author( $data ) {
		$this->author_email = wp_unslash( $data['bbp_anonymous_email'] ?? '' );

		return $data;
	}
}
