<?php
/**
 * Base class file.
 *
 * @package hcaptcha-wp
 */

//phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\Brizy;

use Brizy_Editor_Project;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Utils;
use WP_Post;

/**
 * Class Base.
 */
abstract class Base {

	/**
	 * Whether a Brizy submit container received a widget on this page.
	 *
	 * @var bool
	 */
	private bool $form_shown = false;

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
	protected function init_hooks(): void {
		add_filter( static::ADD_CAPTCHA_HOOK, [ $this, 'add_captcha' ], 10, 4 );
		add_filter( static::VERIFY_HOOK, [ $this, 'verify' ] );
		add_action( 'wp_head', [ $this, 'print_inline_styles' ], 20 );
		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
		add_filter( 'script_loader_tag', [ $this, 'add_type_module' ], 10, 3 );
	}

	/**
	 * Add captcha to the form.
	 *
	 * @param string|mixed         $content Content of the current post.
	 * @param Brizy_Editor_Project $project Brizy project.
	 * @param WP_Post|null         $post    Post, or null for a popup.
	 * @param string               $type    Type of the content.
	 *
	 * @return string|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_captcha( $content, Brizy_Editor_Project $project, ?WP_Post $post, string $type = '' ) {
		if ( 'body' !== $type ) {
			return $content;
		}

		$content = (string) $content;
		if ( hcaptcha()->settings()->is_on( 'disposable_email' ) && false !== strpos( $content, 'data-brz-form-id' ) ) {
			// Brizy stores integrations on the form object, but field types only in the rendered markup.
			$content = preg_replace_callback( '~<form\s+([^>]+)>(.*?)</form>~is', [ $this, 'sign_email_fields' ], $content ) ?? $content;
		}

		$args = [
			'action' => static::ACTION,
			'name'   => static::NAME,
			'id'     => $this->get_expected_id(),
		];

		return preg_replace_callback(
			'~<div\s+([^>]*brz-forms2__item-button[^>]*)>~i',
			function ( array $matches ) use ( $args ): string {
				$attributes = wp_kses_hair( $matches[1], wp_allowed_protocols() );
				$classes    = preg_split( '/\s+/', $attributes['class']['value'] ?? '' );

				if ( ! in_array( 'brz-forms2__item-button', $classes, true ) ) {
					return $matches[0];
				}

				$widget           = HCaptcha::form( $args );
				$this->form_shown = $this->form_shown || '' !== $widget;

				return '<div class="brz-forms2 brz-forms2__item">' . $widget . '</div>' . $matches[0];
			},
			$content
		) ?? $content;
	}

	/**
	 * Bind native email field names to this Brizy form, including forms without email fields.
	 *
	 * @param array $matches Form markup and attributes.
	 *
	 * @return string
	 */
	private function sign_email_fields( array $matches ): string {
		$attributes = wp_kses_hair( $matches[1], wp_allowed_protocols() );
		$form_id    = $attributes['data-brz-form-id']['value'] ?? '';

		if ( '' === $form_id ) {
			return $matches[0];
		}

		$names = [];
		preg_match_all( '~<input\s+([^>]+)>~i', $matches[2], $inputs );
		foreach ( $inputs[1] as $input ) {
			$field = wp_kses_hair( $input, wp_allowed_protocols() );
			$name  = $field['name']['value'] ?? '';
			if ( '' !== $name && ( 'email' === strtolower( $field['type']['value'] ?? '' ) || 'email' === strtolower( $field['data-brz-type']['value'] ?? '' ) ) ) {
				$names[] = wp_specialchars_decode( $name, ENT_QUOTES );
			}
		}

		$payload = bin2hex( wp_json_encode( $names ) );
		$hash    = hash_hmac( 'sha256', 'brizy|' . $form_id . '|' . $payload, wp_salt() );

		return '<form data-hcap-brizy-fields="' . esc_attr( $hash . '.' . $payload ) . '" ' . $matches[1] . '>' . $matches[2] . '</form>';
	}

	/**
	 * Reject missing or mismatched field definitions when the email policy is enabled.
	 *
	 * @param mixed $form Brizy form loaded by the native handler.
	 *
	 * @return array|null
	 */
	private function email_fields( $form ): ?array {
		if ( ! hcaptcha()->settings()->is_on( 'disposable_email' ) ) {
			return [];
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The field list is authenticated below.
		$value = isset( $_POST['hcap_brizy_fields'] ) ? sanitize_text_field( wp_unslash( $_POST['hcap_brizy_fields'] ) ) : '';
		if ( ! is_object( $form ) || ! is_callable( [ $form, 'getId' ] ) || false === strpos( $value, '.' ) ) {
			return null;
		}

		[ $hash, $payload ] = explode( '.', $value, 2 );
		$expected           = hash_hmac( 'sha256', 'brizy|' . $form->getId() . '|' . $payload, wp_salt() );

		return hash_equals( $expected, $hash ) ? Utils::json_decode_arr( hex2bin( $payload ) ) : null;
	}

	/**
	 * Read the same submission as Brizy without altering encoded addresses.
	 *
	 * @return array
	 */
	private function submitted_fields(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Individual fields are selected below.
		$data = wp_unslash( $_REQUEST['data'] ?? $_POST['data'] ?? '' );

		return is_string( $data ) ? Utils::json_decode_arr( $data ) : [];
	}

	/**
	 * Verify captcha.
	 *
	 * @param mixed $form Brizy form.
	 *
	 * @return mixed
	 */
	public function verify( $form ) {
		$post_data    = [];
		$email_fields = $this->email_fields( $form );
		$emails       = [];

		foreach ( $this->submitted_fields() as $item ) {
			if ( ! isset( $item['name'], $item['value'] ) || ! is_string( $item['name'] ) ) {
				continue;
			}

			if ( is_string( $item['value'] ) && in_array( $item['name'], $email_fields ?? [], true ) ) {
				$emails[] = sanitize_text_field( $item['value'] );
			}

			$item['value'] = map_deep( $item['value'], 'sanitize_text_field' );
			if ( 'g-recaptcha-response' === $item['name'] ) {
				$post_data['h-captcha-response'] = $post_data['h-captcha-response'] ?? $item['value'];

				continue;
			}

			$post_data[ $item['name'] ] = $item['value'];
		}

		$error_message = null === $email_fields
			? hcap_get_error_messages()['bad-signature']
			: API::verify_post_data( static::NAME, static::ACTION, $post_data, $this->get_expected_id(), EntryData::with_emails( [], $emails ) );

		if ( null !== $error_message ) {
			wp_send_json_error(
				[
					'code'    => 400,
					'message' => $error_message,
				],
				200
			);
		}

		return $form;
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
	.brz-forms2.brz-forms2__item .h-captcha {
		margin-bottom: 0;
	}
';

		HCaptcha::css_display( $css );
	}

	/**
	 * Enqueue Brizy script.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		if ( ! $this->form_shown || ! hcaptcha()->form_shown ) {
			return;
		}

		$min = hcap_min_suffix();

		wp_enqueue_script(
			static::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-brizy$min.js",
			[ 'jquery', 'wp-hooks' ],
			HCAPTCHA_VERSION,
			true
		);
	}

	/**
	 * Add the type="module" attribute to the script tag.
	 *
	 * @param string|mixed $tag    Script tag.
	 * @param string       $handle Script handle.
	 * @param string       $src    Script source.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_type_module( $tag, string $handle, string $src ): string {
		$tag = (string) $tag;

		if ( static::HANDLE !== $handle ) {
			return $tag;
		}

		return HCaptcha::add_type_module( $tag );
	}

	/**
	 * Get the expected form identity.
	 *
	 * @return array
	 */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( static::class ),
			'form_id' => 'form',
		];
	}
}
