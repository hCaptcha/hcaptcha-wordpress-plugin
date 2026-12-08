<?php
/**
 * DonorDashboardTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\GiveWP;

use HCaptcha\GiveWP\DonorDashboard;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use WP_REST_Request;
use WP_REST_Response;

/** Test donor dashboard email access protection. */
class DonorDashboardTest extends HCaptchaWPTestCase {
	/** The verifier must only intercept the email access route. */
	public function test_unrelated_route_is_untouched(): void {
		$subject = new DonorDashboard();
		$request = new WP_REST_Request( 'POST', '/give-api/v2/donor-dashboard/login' );

		self::assertNull( $subject->verify( null, null, $request ) );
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

	/** Missing CAPTCHA must also block routes matched by WordPress regardless of case. */
	public function test_case_variant_email_access_requires_captcha(): void {
		$subject = new DonorDashboard();

		foreach ( [ '/give-api/v2/donor-dashboard/Verify-Email', '/GIVE-API/V2/DONOR-DASHBOARD/VERIFY-EMAIL' ] as $route ) {
			$request = new WP_REST_Request( 'POST', $route );
			$request->set_param( 'email', 'reader@example.com' );

			$result = $subject->verify( null, null, $request );

			self::assertInstanceOf( WP_REST_Response::class, $result, $route );
			self::assertSame( 'invalid_hcaptcha', $result->get_data()['body_response']['error'], $route );
		}
	}
}
