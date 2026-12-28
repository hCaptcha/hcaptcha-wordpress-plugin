<?php
/**
 * SupportCandy portal class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\SupportCandy;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use WP_Error;
use WP_REST_Request;
use WPSC_Current_User;
use WPSC_Functions;

/** Protects SupportCandy login, registration, profile and uploads. */
class Portal {
	/** Script handle. */
	private const HANDLE = 'hcaptcha-support-candy-portal';

	/** Native action and hCaptcha action by surface. */
	private const FORMS = [
		'login'    => [ 'wpsc_default_login', 'hcaptcha_support_candy_login' ],
		'register' => [ 'wpsc_authenticate_registration', 'hcaptcha_support_candy_register' ],
		'profile'  => [ 'wpsc_set_my_profile', 'hcaptcha_support_candy_profile' ],
		'upload'   => [ 'wpsc_file_upload', 'hcaptcha_support_candy_upload' ],
	];

	/** Constructor. */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_scripts' ] );

		if ( $this->enabled( 'upload' ) ) {
			add_filter( 'rest_dispatch_request', [ $this, 'verify_attachment' ], 10, 3 );
			add_action( 'wp_ajax_wpsc_tinymce_upload_file', [ $this, 'verify' ], 0 );
			add_action( 'wp_ajax_nopriv_wpsc_tinymce_upload_file', [ $this, 'verify' ], 0 );
		}

		foreach ( self::FORMS as $surface => $form ) {
			if ( ! $this->enabled( $surface ) ) {
				continue;
			}

			add_action( 'wp_ajax_' . $form[0], [ $this, 'verify' ], 0 );
			add_action( 'wp_ajax_nopriv_' . $form[0], [ $this, 'verify' ], 0 );
		}
	}

	/**
	 * Load widgets for the SupportCandy portal.
	 *
	 * @param string|mixed $hook Current admin page hook, when in the dashboard.
	 *
	 * @return void
	 */
	public function enqueue_scripts( $hook = '' ): void {
		$hook = (string) $hook;

		if ( ! class_exists( WPSC_Functions::class ) ) {
			return;
		}

		if ( is_admin() ? false === strpos( $hook, 'wpsc-' ) : ! $this->is_scripts_page() ) {
			return;
		}

		if ( $this->enabled( 'upload' ) ) {
			HCaptcha::enqueue_form_upload();
		}

		$widgets = [];

		foreach ( self::FORMS as $surface => $form ) {
			if ( $this->enabled( $surface ) ) {
				$widgets[ $surface ] = HCaptcha::form(
					[
						'action' => $form[1],
						'name'   => $form[1] . '_nonce',
						'id'     => $this->get_expected_id( $surface ),
					]
				);
			}
		}

		if ( ! $widgets && ! $this->enabled( 'form' ) ) {
			return;
		}

		// In the dashboard the new ticket form arrives via AJAX without a shortcode.
		if ( ! $widgets && is_admin() ) {
			hcaptcha()->form_shown = true;
		}

		$min = hcap_min_suffix();
		wp_enqueue_script( self::HANDLE, HCAPTCHA_URL . "/assets/js/hcaptcha-support-candy-portal$min.js", [ 'jquery', 'hcaptcha', 'wp-hooks' ], HCAPTCHA_VERSION, true );
		wp_localize_script( self::HANDLE, 'HCaptchaSupportCandyPortal', [ 'widgets' => $widgets ] );
	}

	/**
	 * Whether SupportCandy loads its scripts on the current front-end page.
	 *
	 * @return bool
	 */
	private function is_scripts_page(): bool {
		// SupportCandy 3.5.0 and older have no page setting and load their scripts on every page.
		if ( ! $this->has_scripts_page_setting() ) {
			return true;
		}

		return WPSC_Functions::is_load_scripts_page();
	}

	/**
	 * Whether SupportCandy can tell the pages that load its scripts (SupportCandy 3.5.1 and newer).
	 *
	 * @return bool
	 */
	protected function has_scripts_page_setting(): bool {
		return method_exists( WPSC_Functions::class, 'is_load_scripts_page' );
	}

	/** Verify before SupportCandy accepts a portal action. */
	public function verify(): void {
		$hook = str_replace( 'wpsc_tinymce_upload_file', 'wpsc_file_upload', current_action() );

		foreach ( self::FORMS as $surface => $form ) {
			if ( ! $this->enabled( $surface ) || ! in_array( $hook, [ 'wp_ajax_' . $form[0], 'wp_ajax_nopriv_' . $form[0] ], true ) ) {
				continue;
			}

			$entry = [
				'data'     => EntryData::from_post(
					[
						'username' => 'username',
						'email'    => 'register' === $surface ? 'email_address' : 'email',
						'name'     => 'name',
					]
				),
				'keep_fst' => 'upload' === $surface,
			];
			$error = API::verify_post( $form[1] . '_nonce', $form[1], $this->get_expected_id( $surface ), $entry );

			if ( null !== $error ) {
				wp_send_json_error( $error, 400 );
			}

			return;
		}
	}

	/**
	 * Check the corresponding integration setting.
	 *
	 * @param string $surface Surface name.
	 *
	 * @return bool
	 */
	private function enabled( string $surface ): bool {
		return hcaptcha()->settings()->is( 'supportcandy_status', $surface );
	}

	/**
	 * Get the signed form identity.
	 *
	 * @param string $surface Surface name.
	 *
	 * @return array
	 */
	private function get_expected_id( string $surface ): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => $surface,
		];
	}

	/**
	 * Check attachment creation after the native permission callback.
	 *
	 * @param mixed           $result  Existing dispatch result.
	 * @param WP_REST_Request $request Authorized request.
	 * @param string          $route   Matched route.
	 *
	 * @return mixed
	 */
	public function verify_attachment( $result, WP_REST_Request $request, string $route ) {
		if ( null !== $result || 'POST' !== $request->get_method() || '/supportcandy/v2/attachments' !== $route ) {
			return $result;
		}

		// Agents reply to customers from applications, which have no widget.
		if ( WPSC_Current_User::$current_user->is_agent ?? false ) {
			return null;
		}

		$action = self::FORMS['upload'][1];
		$error  = API::verify_post_data( $action . '_nonce', $action, $request->get_params(), $this->get_expected_id( 'upload' ) );

		return null === $error ? null : new WP_Error( 'hcaptcha', $error, [ 'status' => 403 ] );
	}
}
