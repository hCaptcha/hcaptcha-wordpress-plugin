<?php
/**
 * The Form class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\FormidableForms;

use FrmAppHelper;
use FrmField;
use FrmForm;
use FrmSettings;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use stdClass;

/**
 * Class Form.
 */
class Form {

	/**
	 * Verify action.
	 */
	private const ACTION = 'hcaptcha_formidable_forms';

	/**
	 * Verify nonce.
	 */
	private const NONCE = 'hcaptcha_formidable_forms_nonce';

	/**
	 * Admin script handle.
	 */
	private const ADMIN_HANDLE = 'admin-formidable-forms';

	/**
	 * Script localization object.
	 */
	private const OBJECT = 'HCaptchaFormidableFormsObject';

	/**
	 * The hCaptcha field id.
	 *
	 * @var int|string
	 */
	protected $hcaptcha_field_id;

	/**
	 * Class constructor.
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
		add_filter( 'option_frm_options', [ $this, 'get_option' ], 10, 2 );
		add_filter( 'frm_replace_shortcodes', [ $this, 'add_hcaptcha' ], 10, 3 );
		add_filter( 'frm_is_field_hidden', [ $this, 'prevent_native_validation' ], 20, 3 );
		add_filter( 'frm_validate_entry', [ $this, 'verify' ], 10, 3 );
		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
		add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
	}

	/**
	 * Use this plugin setting for hCaptcha in Formidable Forms.
	 *
	 * @param mixed|FrmSettings $value  Value of option.
	 * @param string            $option Option name.
	 *
	 * @return mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function get_option( $value, string $option ) {
		if ( ! $value || ! is_a( $value, FrmSettings::class ) ) {
			return $value;
		}

		$settings = hcaptcha()->settings();
		$active   = $value->active_captcha ?? '';

		$replace = $settings &&
			in_array( $active, [ 'recaptcha', 'turnstile' ], true ) &&
			$settings->is( 'formidable_forms_status', 'form' ) &&
			$this->is_protected_request();

		if ( 'hcaptcha' !== $active && ! $replace ) {
			return $value;
		}

		// Formidable displays these options to settings delegates. API::verify() owns the secret.
		$value                   = clone $value;
		$value->active_captcha   = 'hcaptcha';
		$value->hcaptcha_pubkey  = $settings ? $settings->get_site_key() : '';
		$value->hcaptcha_privkey = '';

		return $value;
	}

	/**
	 * Keep the builder's native CAPTCHA settings visible in administration.
	 *
	 * @return bool
	 */
	private function is_protected_request(): bool {
		if ( ! is_admin() ) {
			return true;
		}

		if ( ! wp_doing_ajax() ) {
			return false;
		}

		$id = HCaptcha::decode_id_info();

		return $id['valid'] && HCaptcha::get_status_source( 'formidable_forms_status' ) === $id['id']['source'];
	}

	/**
	 * Filter field HTML being created and add hCaptcha.
	 *
	 * @param string|mixed $html  HTML code of the field.
	 * @param array        $field Field.
	 * @param array        $atts  Attributes.
	 *
	 * @return string|mixed
	 */
	public function add_hcaptcha( $html, array $field, array $atts ) {
		if ( 'captcha' !== $field['type'] ) {
			return $html;
		}

		$frm_settings = FrmAppHelper::get_settings();

		if ( 'hcaptcha' !== $frm_settings->active_captcha ) {
			return $html;
		}

		if ( ! preg_match( '#<div\s+id="([^"]+)"\s+class="[^"]*\bh-captcha\b[^"]*"[^>]*></div>#', (string) $html, $m ) ) {
			return $html;
		}

		[ $captcha_div, $div_id ] = (array) $m;

		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => [
				'source'  => HCaptcha::get_class_source( static::class ),
				'form_id' => (int) $atts['form']->id,
			],
		];

		$form = preg_replace(
			'#class="([^"]*\bh-captcha\b[^"]*)"#',
			'id="' . $div_id . '"class="$1"',
			HCaptcha::form( $args )
		);

		return str_replace( $captcha_div, $form, (string) $html );
	}

	/**
	 * Prevent native validation.
	 *
	 * @param bool|mixed $is_field_hidden Whether the field is hidden.
	 * @param stdClass   $field           Field.
	 * @param array      $post            wp_unslash( $_POST ) content.
	 *
	 * @return bool|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function prevent_native_validation( $is_field_hidden, stdClass $field, array $post ): bool {
		if ( 'captcha' !== $field->type ) {
			return $is_field_hidden;
		}

		$frm_settings = FrmAppHelper::get_settings();

		if ( 'recaptcha' === $frm_settings->active_captcha ) {
			return $is_field_hidden;
		}

		$this->hcaptcha_field_id = $field->id;

		// Prevent validation of hCaptcha in Formidable Forms.
		return true;
	}

	/**
	 * Verify.
	 *
	 * @param array|mixed $errors        Errors data.
	 * @param array       $values        Value data of the form.
	 * @param array       $validate_args Custom arguments. Contains `exclude` and `posted_fields`.
	 *
	 * @return array|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function verify( $errors, array $values, array $validate_args ) {
		$error_message = API::verify( $this->get_entry( $values, $validate_args ) );

		if ( null === $error_message ) {
			return $errors;
		}

		$errors = (array) $errors;

		$field_id                      = $this->hcaptcha_field_id ?: 1;
		$errors[ 'field' . $field_id ] = $error_message;

		return $errors;
	}

	/**
	 * Get entry.
	 *
	 * @param array $values        Form data.
	 * @param array $validate_args Custom arguments.
	 *
	 * @return array
	 */
	private function get_entry( array $values, array $validate_args ): array {
		$form_id = $values['form_id'] ?? 0;
		$form    = FrmForm::getOne( $form_id );

		$entry = [
			'nonce_name'         => self::NONCE,
			'nonce_action'       => self::ACTION,
			'h-captcha-response' => $values['h-captcha-response'] ?? '',
			'form_date_gmt'      => $form->created_at ?? null,
			'expected_id'        => $this->get_expected_id( (int) $form_id ),
		];

		$fields        = $validate_args['posted_fields'] ?? [];
		$entry['data'] = $this->get_data( $fields, $values );

		return $entry;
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
	 * Get data.
	 *
	 * @param array $fields Form fields.
	 * @param array $values Form values.
	 *
	 * @return array
	 */
	private function get_data( array $fields, array $values ): array {
		$data = [];
		$name = [];

		foreach ( $fields as $field ) {
			if ( EntryData::is_sensitive_field( (string) $field->type ) || EntryData::is_sensitive_field( (string) $field->name ) ) {
				continue;
			}

			$field_id = $field->id;
			$val      = $values['item_meta'][ $field_id ] ?? '';
			if ( 'email' === $field->type ) {
				if ( is_array( $val ) && 1 === count( $val ) && isset( $val[0] ) ) {
					$val = reset( $val );
				}
				if ( is_scalar( $val ) ) {
					$val = trim( (string) $val );
				}
			}

			if ( null === $val || '' === $val ) {
				continue;
			}

			if ( 'name' === $field->type ) {
				$val    = implode( ' ', (array) $val );
				$name[] = $val;
			}

			if ( 'email' === $field->type ) {
				$data['email'] = $val;
			}

			EntryData::add_field( $data, (string) $field->name, $val, (string) $field_id );
		}

		EntryData::add_name( $data, $name );

		return $data;
	}

	/**
	 * Dequeue hCaptcha script by Formidable Forms.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		wp_dequeue_script( 'captcha-api' );
		wp_deregister_script( 'captcha-api' );
	}

	/**
	 * Enqueue script in admin.
	 *
	 * @return void
	 */
	public function admin_enqueue_scripts(): void {
		if ( ! $this->is_formidable_forms_admin_page() ) {
			return;
		}

		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::ADMIN_HANDLE,
			constant( 'HCAPTCHA_URL' ) . "/assets/js/admin-formidable-forms$min.js",
			[ 'jquery' ],
			constant( 'HCAPTCHA_VERSION' ),
			true
		);

		$notice = HCaptcha::get_hcaptcha_plugin_notice();

		wp_localize_script(
			self::ADMIN_HANDLE,
			self::OBJECT,
			[
				'noticeLabel'       => $notice['label'],
				'noticeDescription' => $notice['description'],
			]
		);
	}

	/**
	 * Whether we are on the Formidable Forms admin pages.
	 *
	 * @return bool
	 */
	protected function is_formidable_forms_admin_page(): bool {
		if ( ! is_admin() ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! $screen ) {
			// @codeCoverageIgnoreStart
			return false;
			// @codeCoverageIgnoreEnd
		}

		$formidable_forms_admin_pages = [
			'formidable_page_formidable-settings',
		];

		return in_array( $screen->id, $formidable_forms_admin_pages, true );
	}
}
