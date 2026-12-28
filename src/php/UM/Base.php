<?php
/**
 * Base class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\UM;

use HCaptcha\Abstracts\LoginBase;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;

/**
 * Class Base
 */
abstract class Base extends LoginBase {

	/**
	 * Field key.
	 */
	protected const KEY = 'hcaptcha';

	/**
	 * UM action.
	 */
	protected const UM_ACTION = '';

	/**
	 * Priority relative to Ultimate Member's native validation.
	 */
	protected const VERIFY_PRIORITY = 10;

	/**
	 * UM mode.
	 */
	protected const UM_MODE = '';

	/**
	 * Field key.
	 *
	 * @var string
	 */
	private string $key;

	/**
	 * UM mode.
	 *
	 * @var string
	 */
	private string $um_mode;

	/**
	 * The hCaptcha action.
	 *
	 * @var string
	 */
	private string $hcaptcha_action;

	/**
	 * The hCaptcha nonce.
	 *
	 * @var string
	 */
	private string $hcaptcha_nonce;

	/**
	 * Form id.
	 *
	 * @var int
	 */
	protected int $form_id = 0;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->key             = self::KEY;
		$this->um_mode         = static::UM_MODE;
		$this->hcaptcha_action = "hcaptcha_um_$this->um_mode";
		$this->hcaptcha_nonce  = "hcaptcha_um_{$this->um_mode}_nonce";

		parent::__construct();
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	protected function init_hooks(): void {
		$mode = static::UM_MODE;

		add_action( "um_main_{$mode}_fields", [ $this, 'set_form_id' ] );
		add_filter( 'um_get_form_fields', [ $this, 'add_um_captcha' ], 100 );
		add_filter( "um_{$this->key}_form_edit_field", [ $this, 'display_captcha' ], 10, 2 );
		add_action( static::UM_ACTION, [ $this, 'verify' ], static::VERIFY_PRIORITY, 2 );
	}

	/**
	 * Set form id.
	 *
	 * @param array|mixed $args Arguments.
	 *
	 * @return void
	 */
	public function set_form_id( $args ): void {
		$args = (array) $args;

		$this->form_id = isset( $args['form_id'] ) ? (int) $args['form_id'] : 0;
	}

	/**
	 * Add hCaptcha to form fields.
	 *
	 * @param array|mixed $fields Form fields.
	 *
	 * @return array|mixed
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function add_um_captcha( $fields ) {
		$um = UM();

		if ( static::UM_MODE !== $um->fields()->set_mode ) {
			return $fields;
		}

		$fields       = $fields ? (array) $fields : [];
		$max_position = 0;
		$in_row       = '_um_row_1';
		$in_sub_row   = '0';
		$in_column    = '1';
		$in_group     = '';

		foreach ( $fields as $field ) {
			if ( ! isset( $field['position'] ) ) {
				continue;
			}

			if ( $field['position'] <= $max_position ) {
				continue;
			}

			$max_position = $field['position'];
			$in_row       = $field['in_row'];
			$in_sub_row   = $field['in_sub_row'];
			$in_column    = $field['in_column'];
			$in_group     = $field['in_group'];
		}

		$fields[ self::KEY ] = [
			'title'        => __( 'hCaptcha', 'hcaptcha-for-forms-and-more' ),
			'metakey'      => self::KEY,
			'type'         => self::KEY,
			'label'        => __( 'hCaptcha', 'hcaptcha-for-forms-and-more' ),
			'required'     => 0,
			'public'       => 0,
			'editable'     => 0,
			'account_only' => true,
			'position'     => (string) ( $max_position + 1 ),
			'in_row'       => $in_row,
			'in_sub_row'   => $in_sub_row,
			'in_column'    => $in_column,
			'in_group'     => $in_group,
		];

		return $fields;
	}

	/**
	 * Display hCaptcha.
	 *
	 * @param string|mixed $output Output.
	 * @param string       $mode   Mode.
	 *
	 * @return string|mixed
	 * @noinspection PhpUndefinedFunctionInspection
	 * @noinspection PhpUndefinedConstantInspection
	 */
	public function display_captcha( $output, string $mode ) {
		if ( $this->um_mode !== $mode || '' !== $output ) {
			return $output;
		}

		$output = "<div class=\"um-field um-field-$this->key\">";

		$args = [
			'action' => $this->hcaptcha_action,
			'name'   => $this->hcaptcha_nonce,
			'id'     => [
				'source'  => HCaptcha::get_class_source( static::class ),
				'form_id' => $this->form_id ?: $mode,
			],
		];

		$output .= HCaptcha::form( $args );
		$output .= '</div>';

		$um = UM();

		$fields = $um->fields();

		if ( $fields->is_error( self::KEY ) ) {
			if ( version_compare( UM_VERSION, '2.7.0', '<' ) ) {
				// @codeCoverageIgnoreStart
				$output .= $fields->field_error( $fields->show_error( self::KEY ) );
				// @codeCoverageIgnoreEnd
			} else {
				$output .= $fields->field_error( $fields->show_error( self::KEY ), self::KEY );
			}
		}

		return $output;
	}

	/**
	 * Verify hCaptcha.
	 *
	 * @param array|mixed $submitted_data Submitted data.
	 * @param array       $form_data      Form data.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function verify( $submitted_data, array $form_data = [] ): void {
		$submitted_data = (array) $submitted_data;

		$um = UM();

		if ( isset( $form_data['mode'] ) && $this->um_mode !== $form_data['mode'] ) {
			return;
		}

		$error_message = API::verify( $this->get_entry( $submitted_data ) );

		if ( null === $error_message ) {
			return;
		}

		$um->form()->add_error( self::KEY, $error_message );
	}

	/**
	 * Get entry.
	 *
	 * @param array $submitted_data Submitted form fields.
	 *
	 * @return array
	 */
	private function get_entry( array $submitted_data ): array {
		$form_id   = $this->get_submitted_form_id();
		$field_map = [
			'username' => [ 'username', 'user_login', "username-$form_id" ],
		];

		if ( 'register' === $this->um_mode ) {
			$field_map['email']      = [ 'user_email', "user_email-$form_id" ];
			$field_map['first_name'] = [ 'first_name', "first_name-$form_id" ];
			$field_map['last_name']  = [ 'last_name', "last_name-$form_id" ];
		} else {
			$field_map['username'][] = 'user_email';
			$field_map['username'][] = "user_email-$form_id";
		}

		$entry = [
			'nonce_name'   => $this->hcaptcha_nonce,
			'nonce_action' => $this->hcaptcha_action,
			'data'         => EntryData::from_array( $submitted_data, $field_map ),
			'expected_id'  => $this->get_expected_id( $form_id ),
		];

		if ( 'register' === $this->um_mode ) {
			// Ultimate Member uses an email-valued username before user_email for the account address.
			$username = $submitted_data['username'] ?? '';
			$email    = is_string( $username ) && is_email( $username )
				? $username
				: ( $submitted_data['user_email'] ?? '' );

			return EntryData::with_emails( $entry, [ $email ] );
		}

		// The email policy must not stop the owner of an existing account.
		return 'password' === $this->um_mode ? EntryData::with_emails( $entry, [] ) : $entry;
	}

	/**
	 * Get expected hCaptcha widget id.
	 *
	 * @param int $submitted_form_id Submitted form id.
	 *
	 * @return array
	 */
	protected function get_expected_id( int $submitted_form_id = 0 ): array {
		return [
			'source'  => HCaptcha::get_class_source( static::class ),
			'form_id' => $submitted_form_id ?: $this->form_id ?: $this->um_mode,
		];
	}

	/**
	 * Get submitted form id.
	 *
	 * @return int
	 */
	private function get_submitted_form_id(): int {
		return absint( Request::filter_input( INPUT_POST, 'form_id' ) );
	}
}
