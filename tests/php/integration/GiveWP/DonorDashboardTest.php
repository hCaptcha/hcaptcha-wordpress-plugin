<?php
/**
 * DonorDashboardTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\GiveWP;

use HCaptcha\GiveWP\DonorDashboard;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use WP_REST_Request;
use WP_REST_Response;

/** Test donor dashboard email access protection. */
class DonorDashboardTest extends HCaptchaPluginWPTestCase {
	/** Localized HTML must not include request-derived nonce referer markup. */
	public function test_policy_localized_widget_omits_referer(): void {
		$subject = new DonorDashboard();
		add_filter( 'give_get_option_email_access', '__return_true' );
		$_GET['give-embed']     = 'donor-dashboard';
		$_SERVER['REQUEST_URI'] = '/?give-embed=donor-dashboard&value=&quot; data-policy-marker=&quot;yes';
		$subject->enqueue_scripts();
		$data = wp_scripts()->get_data( 'hcaptcha-give-wp-donor-dashboard', 'data' );
		self::assertStringContainsString( 'hcaptcha_give_wp_donor_dashboard_nonce', $data );
		self::assertStringNotContainsString( '_wp_http_referer', $data );
		self::assertStringNotContainsString( 'data-policy-marker', $data );
		wp_dequeue_script( 'hcaptcha-give-wp-donor-dashboard' );
		wp_deregister_script( 'hcaptcha-give-wp-donor-dashboard' );
	}


	/**
	 * GiveWP provides the email access settings API.
	 *
	 * @var string
	 */
	protected static $plugin = 'give/give.php';

	/** No widget or scripts are needed when the dashboard has no email form. */
	public function test_disabled_email_access(): void {
		new DonorDashboard();
		add_filter( 'give_get_option_email_access', '__return_false' );

		$_GET['give-embed']    = 'donor-dashboard';
		hcaptcha()->form_shown = false;
		ob_start();
		do_action( 'give_embed_head' );
		$dashboard = ob_get_clean();

		self::assertStringNotContainsString( 'hcaptcha-api-delayed', $dashboard );
		self::assertFalse( hcaptcha()->form_shown );
		self::assertFalse( wp_script_is( 'hcaptcha-give-wp-donor-dashboard' ) );
	}

	/** Reserve widget space only in the donor dashboard iframe. */
	public function test_dashboard_embed_styles(): void {
		new DonorDashboard();
		add_filter( 'give_get_option_email_access', '__return_true' );

		$_GET['give-embed'] = 'donation-form';
		ob_start();
		do_action( 'give_embed_head' );
		$other = ob_get_clean();

		$_GET['give-embed'] = 'donor-dashboard';
		ob_start();
		do_action( 'give_embed_head' );
		$dashboard = ob_get_clean();

		self::assertStringNotContainsString( 'hcaptcha-api-delayed', $other );
		self::assertStringContainsString( 'hcaptcha-api-delayed', $dashboard );
		self::assertStringContainsString( '.h-captcha[data-size="normal"]', $dashboard );
	}

	/** The verifier must only intercept the email access route. */
	public function test_unrelated_route_is_untouched(): void {
		$subject = new DonorDashboard();
		$request = new WP_REST_Request( 'POST', '/give-api/v2/donor-dashboard/login' );

		self::assertNull( $subject->verify( null, null, $request ) );
	}

	/** The shared setting remains enabled outside the dashboard callback. */
	public function test_legacy_email_access_keeps_native_captcha(): void {
		$subject = new DonorDashboard();
		$request = new WP_REST_Request( 'POST', '/give-api/v2/donor-dashboard/verify-email' );
		$hook    = 'give_get_option_enable_recaptcha';

		self::assertSame( 'enabled', apply_filters( $hook, 'enabled' ) );

		$subject->before_email_callback( null, [], $request );
		try {
			self::assertSame( 'disabled', apply_filters( $hook, 'enabled' ) );
		} finally {
			$subject->after_email_callback( null, [], $request );
		}

		self::assertSame( 'enabled', apply_filters( $hook, 'enabled' ) );
	}

	/** Missing CAPTCHA must stop the route before GiveWP sends email. */
	public function test_missing_captcha_blocks_email_access(): void {
		$subject = new DonorDashboard();
		$request = new WP_REST_Request( 'POST', '/give-api/v2/donor-dashboard/verify-email' );
		$request->set_param( 'email', 'reader@example.com' );

		$result = $subject->verify( null, null, $request );

		self::assertInstanceOf( WP_REST_Response::class, $result );
		self::assertSame( 'invalid_hcaptcha', $result->get_data()['body_response']['error'] );
	}

	/** Missing CAPTCHA must also block every path that WordPress matches to the route. */
	public function test_case_variant_email_access_requires_captcha(): void {
		$subject = new DonorDashboard();
		$routes  = [
			'/give-api/v2/donor-dashboard/Verify-Email',
			'/GIVE-API/V2/DONOR-DASHBOARD/VERIFY-EMAIL',
			// The route pattern ends with $, which also matches before a trailing newline.
			"/give-api/v2/donor-dashboard/verify-email\n",
		];

		self::assertSame( 1, preg_match( '@^/give-api/v2/donor-dashboard/verify-email$@i', "/give-api/v2/donor-dashboard/verify-email\n" ) );

		foreach ( $routes as $route ) {
			$request = new WP_REST_Request( 'POST', $route );
			$request->set_param( 'email', 'reader@example.com' );

			$result = $subject->verify( null, null, $request );

			self::assertInstanceOf( WP_REST_Response::class, $result, $route );
			self::assertSame( 'invalid_hcaptcha', $result->get_data()['body_response']['error'], $route );
		}
	}
}
