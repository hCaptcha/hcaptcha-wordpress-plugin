<?php
/**
 * Base class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\WPForo;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;

/**
 * Class Base.
 */
abstract class Base {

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
		add_action( static::ADD_CAPTCHA_HOOK, [ $this, 'add_captcha' ], 99 );
		add_filter( static::VERIFY_HOOK, [ $this, 'verify' ] );
		add_filter( static::EDIT_HOOK, [ $this, 'verify' ] );
		add_filter( 'hcap_print_hcaptcha_scripts', [ $this, 'print_hcaptcha_scripts' ], 0 );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
		add_action( 'wp_head', [ $this, 'print_inline_styles' ], 20 );
	}

	/**
	 * Add captcha to the new topic form.
	 *
	 * @param array|int $topic Topic info.
	 */
	public function add_captcha( $topic ): void {
		$form_id = 0;

		if ( current_action() === Reply::ADD_CAPTCHA_HOOK ) {
			$form_id = (int) $topic['topicid'];
		}

		if ( current_action() === NewTopic::ADD_CAPTCHA_HOOK ) {
			$form_id = 'new_topic';
		}

		$args = [
			'action' => static::ACTION,
			'name'   => static::NAME,
			'id'     => $this->get_id( $form_id ),
		];

		HCaptcha::form_display( $args );
	}

	/**
	 * Verify a new topic captcha.
	 *
	 * @param mixed $data Data.
	 *
	 * @return mixed|bool
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function verify( $data ) {
		$form_id = 0;

		if ( NewTopic::ADD_CAPTCHA_HOOK === static::ADD_CAPTCHA_HOOK ) {
			$form_id = 'new_topic';
		} elseif ( isset( $data['topicid'] ) && is_scalar( $data['topicid'] ) && (int) $data['topicid'] > 0 ) {
			$form_id = (int) $data['topicid'];
		}

		$expected_id = $this->get_id( $form_id );

		$error_message = API::verify_post(
			static::NAME,
			static::ACTION,
			$expected_id,
			EntryData::with_emails( [ 'data' => EntryData::from_array( is_array( $data ) ? $data : [], [] ) ], [ $data['email'] ?? '' ] )
		);

		if ( null !== $error_message ) {
			// The default attachment filter runs later even when the post data is false.
			unset( $_FILES['attachfile'] );
			WPF()->notice->add( $error_message, 'error' );

			return false;
		}

		return $data;
	}

	/**
	 * Get the widget identity for a topic form.
	 *
	 * @param int|string $form_id Form ID.
	 *
	 * @return array
	 */
	private function get_id( $form_id ): array {
		return [
			'source'  => HCaptcha::get_class_source( static::class ),
			'form_id' => $form_id,
		];
	}

	/**
	 * Keep the SDK available for dynamic wpForo forms except on tags and error pages.
	 *
	 * @param bool|mixed $status Print scripts status.
	 *
	 * @return bool
	 */
	public function print_hcaptcha_scripts( $status ): bool {
		if ( $status || ! did_filter( 'wpforo_template' ) ) {
			return (bool) $status;
		}

		$current = function_exists( 'WPF' ) ? WPF()->current_object : [];

		return empty( $current['is_404'] ) && ! in_array( $current['template'] ?? '', [ 'tags', '404' ], true );
	}

	/**
	 * Enqueue WPForo script.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		$min = hcap_min_suffix();

		wp_enqueue_script(
			'hcaptcha-wpforo',
			HCAPTCHA_URL . "/assets/js/hcaptcha-wpforo$min.js",
			[ 'jquery', 'wpforo-frontend-js', 'hcaptcha' ],
			HCAPTCHA_VERSION,
			true
		);
	}

	/**
	 * Print inline styles.
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	public function print_inline_styles(): void {
		static $style_shown;

		if ( $style_shown ) {
			return;
		}

		$style_shown = true;

		/* language=CSS */
		$css = '
	#wpforo #wpforo-wrap div .h-captcha {
		position: relative;
		display: block;
		margin-bottom: 2rem;
		padding: 0;
		clear: both;
	}

	#wpforo #wpforo-wrap.wpft-topic div .h-captcha,
	#wpforo #wpforo-wrap.wpft-forum div .h-captcha {
		margin: 0 -20px;
	}
';

		HCaptcha::css_display( $css );
	}
}
