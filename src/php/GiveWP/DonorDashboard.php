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
use WP_REST_Request;
use WP_REST_Response;

/** Protects the donor dashboard email access request. */
class DonorDashboard {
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
	}

	/** Load the widget in GiveWP's dashboard iframe. */
	public function enqueue_scripts(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only embed selection.
		$embed = isset( $_GET['give-embed'] ) ? sanitize_text_field( wp_unslash( $_GET['give-embed'] ) ) : '';

		if ( 'donor-dashboard' !== $embed ) {
			return;
		}

		$widget = HCaptcha::form(
			[
				'action' => self::ACTION,
				'name'   => self::NONCE,
				'id'     => $this->get_expected_id(),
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
		if ( null !== $result || 'POST' !== $request->get_method() || 0 !== strcasecmp( '/give-api/v2/donor-dashboard/verify-email', $request->get_route() ) ) {
			return $result;
		}

		$params = $request->get_params();
		$error  = API::verify_post_data(
			self::NONCE,
			self::ACTION,
			$params,
			$this->get_expected_id(),
			[ 'data' => EntryData::from_array( $params, [ 'email' => 'email' ] ) ]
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

	/** Get the signed form identity. */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'donor_dashboard',
		];
	}
}
