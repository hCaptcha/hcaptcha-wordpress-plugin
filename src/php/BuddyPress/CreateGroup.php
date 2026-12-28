<?php
/**
 * 'CreateGroup' class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\BuddyPress;

use BP_Groups_Group;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use WP_Error;
use WP_REST_Request;

/**
 * Class Create Group.
 */
class CreateGroup {

	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_bp_create_group';

	/**
	 * Nonce name.
	 */
	private const NAME = 'hcaptcha_bp_create_group_nonce';

	/**
	 * Class constructor.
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
		add_action( 'bp_after_group_details_creation_step', [ $this, 'add_captcha' ] );
		add_action( 'groups_group_before_save', [ $this, 'verify' ] );
		add_filter( 'bp_rest_groups_create_item_permissions_check', [ $this, 'verify_rest' ], 10, 2 );
		add_action( 'wp_head', [ $this, 'print_inline_styles' ], 20 );
	}

	/**
	 * Add captcha to the group form.
	 *
	 * @return void
	 */
	public function add_captcha(): void {
		echo '<div class="hcap_buddypress_group_form">';

		$args = [
			'action' => self::ACTION,
			'name'   => self::NAME,
			'id'     => [
				'source'  => HCaptcha::get_class_source( __CLASS__ ),
				'form_id' => 'create_group',
			],
		];

		HCaptcha::form_display( $args );

		echo '</div>';
	}

	/**
	 * Verify group form captcha.
	 *
	 * @param BP_Groups_Group $bp_group BuddyPress group.
	 *
	 * @return bool
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function verify( BP_Groups_Group $bp_group ): bool {
		if ( ! bp_is_group_creation_step( 'group-details' ) ) {
			return false;
		}

		$error_message = API::verify( $this->get_entry( $bp_group ) );

		if ( null !== $error_message ) {
			bp_core_add_message( $error_message, 'error' );
			bp_core_redirect(
				bp_get_root_url() . '/' . bp_get_groups_root_slug() . '/create/step/group-details/'
			);

			return false;
		}

		return true;
	}

	/**
	 * Verify a BuddyPress REST group before it is created.
	 *
	 * @param bool|WP_Error   $permission Previous permission result.
	 * @param WP_REST_Request $request    Group creation request.
	 *
	 * @return bool|WP_Error
	 */
	public function verify_rest( $permission, WP_REST_Request $request ) {
		$id = $this->get_expected_id();

		if (
			true !== $permission ||
			current_user_can( 'bp_moderate' ) ||
			/** This filter is documented in src/php/Helpers/HCaptcha.php. */
			! apply_filters( 'hcap_protect_form', true, $id['source'], $id['form_id'] )
		) {
			return $permission;
		}

		$post_data = $request->get_params();
		$entry     = EntryData::with_emails(
			[
				'data'               => EntryData::from_array(
					$post_data,
					[
						'name'        => 'name',
						'description' => 'description',
					]
				),
				'h-captcha-response' => is_string( $post_data['h-captcha-response'] ?? null ) ? $post_data['h-captcha-response'] : '',
			],
			[]
		);
		$error     = API::verify_post_data( self::NAME, self::ACTION, $post_data, $id, $entry );

		return null === $error ? true : new WP_Error( 'hcaptcha_bp_rest_group', $error, [ 'status' => 400 ] );
	}

	/**
	 * Get entry.
	 *
	 * @param BP_Groups_Group $bp_group BuddyPress group.
	 *
	 * @return array
	 */
	private function get_entry( BP_Groups_Group $bp_group ): array {
		return [
			'nonce_name'         => self::NAME,
			'nonce_action'       => self::ACTION,
			'h-captcha-response' => Request::filter_input( INPUT_POST, 'h-captcha-response' ),
			'data'               => $this->get_data( $bp_group ),
			'expected_id'        => $this->get_expected_id(),
		];
	}

	/**
	 * Get expected hCaptcha widget id.
	 *
	 * @return array
	 */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'create_group',
		];
	}

	/**
	 * Get data for anti-spam checks.
	 *
	 * @param BP_Groups_Group $bp_group BuddyPress group.
	 *
	 * @return array
	 */
	private function get_data( BP_Groups_Group $bp_group ): array {
		$data = EntryData::from_post( [] );

		foreach ( [ 'name', 'description', 'date_created' ] as $field ) {
			$value = $bp_group->$field ?? '';

			if ( ! $value ) {
				continue;
			}

			$data[ $field ] = $value;
		}

		return $data;
	}

	/**
	 * Print inline styles.
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	public function print_inline_styles(): void {
		/* language=CSS */
		$css = '
	#buddypress .h-captcha {
		margin-top: 15px;
	}
';
		HCaptcha::css_display( $css );
	}
}
