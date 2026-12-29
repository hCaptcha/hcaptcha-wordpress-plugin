<?php
/**
 * GiveWP donor dashboard verification class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\GiveWP;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use WP_REST_Request;
use WP_REST_Response;

/** Protects the donor dashboard email access request. */
class DonorDashboard {
	/** REST route for the dashboard's email access form. */
	private const EMAIL_ROUTE = '/give-api/v2/donor-dashboard/verify-email';

	/** GiveWP setting filter shared with legacy email access. */
	private const RECAPTCHA_FILTER = 'give_get_option_enable_recaptcha';

	/** Nonce action. */
	private const ACTION = 'hcaptcha_give_wp_donor_dashboard';

	/** Nonce name. */
	private const NONCE = 'hcaptcha_give_wp_donor_dashboard_nonce';

	/** Script handle. */
	private const HANDLE = 'hcaptcha-give-wp-donor-dashboard';

	/** Constructor. */
	public function __construct() {
		// GiveWP removes queued scripts at priority 2 and prints them at priority 9.
		add_action( 'give_embed_head', [ $this, 'enqueue_scripts' ], 7 );
		add_filter( 'rest_pre_dispatch', [ $this, 'verify' ], 10, 3 );
		add_filter( self::RECAPTCHA_FILTER, [ $this, 'filter_embed_recaptcha' ] );
		add_filter( 'rest_request_before_callbacks', [ $this, 'before_email_callback' ], 10, 3 );
		add_filter( 'rest_request_after_callbacks', [ $this, 'after_email_callback' ], 10, 3 );
	}

	/** Load the widget in GiveWP's dashboard iframe. */
	public function enqueue_scripts(): void {
		if ( ! $this->is_dashboard_embed() ) {
			return;
		}

		// The dashboard iframe uses give_embed_head instead of wp_head.
		hcaptcha()->print_inline_styles();

		$widget = HCaptcha::form(
			[
				'nonce_referer' => false,
				'action'        => self::ACTION,
				'name'          => self::NONCE,
				'id'            => $this->get_expected_id(),
			]
		);
		$min    = hcap_min_suffix();

		wp_enqueue_script(
			self::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-givewp-donor-dashboard$min.js",
			[ 'give-donor-dashboards-app', 'hcaptcha', 'wp-api-fetch' ],
			HCAPTCHA_VERSION,
			true
		);

		wp_localize_script( self::HANDLE, 'HCaptchaGiveWPDonorDashboard', [ 'widget' => $widget ] );
	}

	/**
	 * Verify the REST email access request before GiveWP sends a message.
	 *
	 * @param mixed           $result  Prior dispatch result.
	 * @param mixed           $server  REST server.
	 * @param WP_REST_Request $request Request.
	 *
	 * @return mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function verify( $result, $server, WP_REST_Request $request ) {
		if ( null !== $result || ! $this->is_email_request( $request ) ) {
			return $result;
		}

		$params = $request->get_params();
		$email  = is_string( $params['email'] ?? null ) ? give_clean( $params['email'] ) : '';
		$error  = API::verify_post_data(
			self::NONCE,
			self::ACTION,
			$params,
			$this->get_expected_id(),
			EntryData::with_emails( [ 'data' => EntryData::from_array( $params, [ 'email' => 'email' ] ) ], [ $email ] )
		);

		if ( null === $error ) {
			return null;
		}

		return new WP_REST_Response(
			[
				'status'        => 400,
				'response'      => 'error',
				'body_response' => [
					'error'   => 'invalid_hcaptcha',
					'message' => $error,
				],
			]
		);
	}

	/**
	 * Disable the native widget while GiveWP builds the dashboard iframe.
	 *
	 * @param mixed $enabled Native setting.
	 * @return mixed
	 */
	public function filter_embed_recaptcha( $enabled ) {
		return doing_action( 'give_embed_head' ) && $this->is_dashboard_embed() ? 'disabled' : $enabled;
	}

	/**
	 * Disable native verification for the dashboard callback after hCaptcha verification.
	 *
	 * @param mixed           $response Prior REST response.
	 * @param array           $handler  Selected REST handler.
	 * @param WP_REST_Request $request  REST request.
	 * @return mixed
	 */
	public function before_email_callback( $response, array $handler, WP_REST_Request $request ) {
		if ( $this->is_email_request( $request ) ) {
			add_filter( self::RECAPTCHA_FILTER, [ $this, 'disable_recaptcha' ] );
		}

		return $response;
	}

	/**
	 * Restore the native option after the dashboard callback.
	 *
	 * @param mixed           $response REST response.
	 * @param array           $handler  Selected REST handler.
	 * @param WP_REST_Request $request  REST request.
	 * @return mixed
	 */
	public function after_email_callback( $response, array $handler, WP_REST_Request $request ) {
		if ( $this->is_email_request( $request ) ) {
			remove_filter( self::RECAPTCHA_FILTER, [ $this, 'disable_recaptcha' ] );
		}

		return $response;
	}

	/** Disable the native CAPTCHA for the dashboard REST callback. */
	public function disable_recaptcha(): string {
		return 'disabled';
	}

	/** Whether the donor dashboard iframe offers the email access form. */
	private function is_dashboard_embed(): bool {
		return 'donor-dashboard' === Request::filter_input( INPUT_GET, 'give-embed' )
			&& give_is_setting_enabled( give_get_option( 'email_access' ) );
	}

	/**
	 * Check whether this is GiveWP's dashboard email access request.
	 *
	 * The route is matched as WP_REST_Server matches it. Its pattern also matches a path
	 * with a trailing newline, so an exact comparison would let such a request skip hCaptcha.
	 *
	 * @param WP_REST_Request $request REST request.
	 */
	private function is_email_request( WP_REST_Request $request ): bool {
		return 'POST' === $request->get_method() && 1 === preg_match( '@^' . self::EMAIL_ROUTE . '$@i', $request->get_route() );
	}

	/** Get the signed form identity. */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'donor_dashboard',
		];
	}
}
