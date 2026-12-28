<?php
/**
 * The Form class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Avada;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use HCaptcha\Helpers\Utils;

/**
 * Class Form.
 */
class Form {

	/**
	 * Script handle.
	 */
	private const HANDLE = 'hcaptcha-avada';

	/**
	 * Form id.
	 *
	 * @var int
	 */
	private int $form_id = 0;

	/**
	 * Whether Avada manages separate steps in this form.
	 *
	 * @var bool
	 */
	private bool $has_steps = false;

	/**
	 * Form constructor.
	 */
	public function __construct() {
		$this->init_hooks();
	}

	/**
	 * Add hooks.
	 *
	 * @return void
	 */
	public function init_hooks(): void {
		add_action( 'fusion_form_after_open', [ $this, 'form_after_open' ], 10, 2 );
		add_filter( 'fusion_builder_form_submission_data', [ $this, 'submission_data' ] );
		add_action( 'fusion_element_form_content', [ $this, 'add_hcaptcha' ], 10, 2 );
		add_filter( 'fusion_form_demo_mode', [ $this, 'verify' ] );
		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
	}

	/**
	 * Store form id after form open.
	 *
	 * @param array|mixed $args   Argument.
	 * @param array       $params Parameters.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function form_after_open( $args, array $params ): void {
		$this->form_id   = isset( $params['id'] ) ? (int) $params['id'] : 0;
		$this->has_steps = ! empty( $params['steps'] );
	}

	/**
	 * Filter submission data.
	 *
	 * @param array|mixed $data Submission data.
	 *
	 * @return array
	 */
	public function submission_data( $data ): array {
		$data = (array) $data;

		$hp_name = API::get_hp_name( $data['data'] );

		unset(
			$data['data']['hcaptcha-widget-id'],
			$data['data']['h-captcha-response'],
			$data['data']['g-recaptcha-response'],
			$data['data']['hcap_fst_token'],
			$data['data'][ $hp_name ],
			$data['data']['hcap_hp_sig']
		);

		return $data;
	}

	/**
	 * Filters the Avada Form button and adds hcaptcha.
	 *
	 * @param string|mixed $html Button html.
	 * @param array        $args Arguments.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_hcaptcha( $html, array $args ): string {
		$html = is_scalar( $html ) ? (string) $html : '';

		// Find the last occurrence of the 'submit' button.
		// There are several submit buttons on a multistep form.
		$last_pos = strrpos( $html, '<button type="submit"' );

		if ( false === $last_pos ) {
			return $html;
		}

		// Split the HTML into two parts at the position of the last 'submit' button.
		// Alternate submit columns may be hidden at different breakpoints.
		if ( ! $this->has_steps && strpos( $html, '<button type="submit"' ) !== $last_pos ) {
			$end = strpos( $html, '</form>', $last_pos );
			if ( false !== $end ) {
				$last_pos = $end;
			}
		}

		$first_part  = substr( $html, 0, $last_pos );
		$second_part = substr( $html, $last_pos );

		$hcap_args = [
			'id' => $this->get_expected_id( $this->form_id ),
		];

		$hcaptcha = HCaptcha::form( $hcap_args );

		return $first_part . $hcaptcha . $second_part;
	}

	/**
	 * Verify request.
	 *
	 * @param bool|mixed $demo_mode Demo mode.
	 *
	 * @return bool|mixed|void
	 * @noinspection ForgottenDebugOutputInspection
	 */
	public function verify( $demo_mode ) {

		// Nonce is checked by Avada.
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$serialized = wp_unslash( $_POST['formData'] ?? '' );
		parse_str( is_string( $serialized ) ? $serialized : '', $form_data );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		// Avada selects the submitted form from this field, not from formData keys.
		$form_id = Request::filter_input( INPUT_POST, 'form_id' );
		$form_id = is_string( $form_id ) ? absint( $form_id ) : 0;

		$result = $form_id
			? API::verify( $this->get_entry( $form_data, $form_id ) )
			: hcap_get_error_messages()['bad-signature'];

		if ( null === $result ) {
			return $demo_mode;
		}

		wp_die(
			wp_json_encode(
				[
					'status' => 'error',
					'info'   => [ 'hcaptcha' => $result ],
				]
			)
		);
	}

	/**
	 * Enqueue scripts.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		if ( ! hcaptcha()->form_shown ) {
			return;
		}

		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-avada$min.js",
			[ 'jquery', 'hcaptcha' ],
			HCAPTCHA_VERSION,
			true
		);
	}

	/**
	 * Get entry.
	 *
	 * @param array $form_data Form data.
	 * @param int   $form_id   Form ID selected by Avada's submission handler.
	 *
	 * @return array
	 */
	private function get_entry( array $form_data, int $form_id ): array {
		$form = get_post( $form_id );

		$entry = [
			'h-captcha-response' => $form_data['h-captcha-response'] ?? '',
			'form_date_gmt'      => $form->post_modified_gmt ?? null,
			'post_data'          => $form_data,
			'data'               => [],
			'expected_id'        => $this->get_expected_id( $form_id ),
		];

		$field_types = Utils::json_decode_arr( Request::filter_input( INPUT_POST, 'field_types' ) );

		foreach ( $form_data as $key => $value ) {
			$type = $field_types[ $key ] ?? '';

			if ( ! is_string( $type ) || ! EntryData::is_content_field_type( $type ) || EntryData::is_sensitive_field( (string) $key ) ) {
				continue;
			}

			EntryData::add_field( $entry['data'], (string) $key, $value );
		}

		// Use the pure native value sanitizer only for the email projection.
		$sanitize = is_callable( [ 'Fusion_Builder_Form_Helper', 'fusion_form_sanitize' ] )
			? [ 'Fusion_Builder_Form_Helper', 'fusion_form_sanitize' ]
			: 'sanitize_textarea_field';

		return EntryData::with_emails( $entry, $this->get_emails( $form->post_content ?? '', map_deep( $form_data, $sanitize ) ) );
	}

	/**
	 * Read email controls from the saved form, including custom names.
	 *
	 * @param string $content   Saved shortcodes.
	 * @param array  $form_data Submitted values.
	 * @return array
	 */
	private function get_emails( string $content, array $form_data ): array {
		$emails  = [];
		$content = $this->expand_globals( $content );
		$regex   = get_shortcode_regex( [ 'fusion_form_email' ] );
		preg_match_all( '/' . $regex . '/s', $content, $matches, PREG_SET_ORDER );

		foreach ( $matches as $match ) {
			if ( '[' === $match[1] && ']' === $match[6] ) {
				continue;
			}

			$attrs = shortcode_parse_atts( $match[3] );
			$name  = str_replace( [ ' ', '.' ], '_', $attrs['name'] ?? $attrs['label'] ?? '' );

			foreach ( (array) ( $form_data[ $name ] ?? [] ) as $email ) {
				if ( is_string( $email ) ) {
					$emails[] = trim( $email );
				}
			}
		}

		return $emails;
	}

	/**
	 * Get expected hCaptcha widget id.
	 *
	 * @param int $form_id Form id.
	 *
	 * @return array
	 */
	private function get_expected_id( int $form_id ): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => $form_id,
		];
	}

	/**
	 * Follow saved global references once per element without executing any shortcodes.
	 *
	 * @param string $content Saved form.
	 */
	private function expand_globals( string $content ): string {
		$pending = [ $content ];
		$seen    = [];
		$regex   = get_shortcode_regex( [ 'fusion_global' ] );

		while ( $pending ) {
			$source = array_pop( $pending );
			preg_match_all( '/' . $regex . '/s', $source, $matches, PREG_SET_ORDER );
			foreach ( $matches as $match ) {
				$attrs = shortcode_parse_atts( $match[3] );
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML filter.
				$id = (int) apply_filters( 'wpml_object_id', $attrs['id'] ?? 0, 'fusion_element', true );
				if ( ! $id || isset( $seen[ $id ] ) || '[' === $match[1] ) {
					continue;
				}

				$seen[ $id ] = true;
				$post        = get_post( $id );
				if ( $post ) {
					$pending[] = $post->post_content;
					$content  .= "\n" . $post->post_content;
				}
			}
		}

		return $content;
	}
}
