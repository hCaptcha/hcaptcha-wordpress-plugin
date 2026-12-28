<?php
/**
 * Multisite wpForo registration tests.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Multisite;

use HCaptcha\WPForo\Register;
use lucatume\WPBrowser\TestCase\WPTestCase;

/** Verify the profile before a direct network signup. */
class WPForoRegisterTest extends WPTestCase {
	/** A multisite signup can finish without firing registration_errors. */
	public function test_multisite_profile_requires_verification(): void {
		self::assertTrue( is_multisite() );
		$subject = new Register();
		$profile = [
			'user_login' => 'visitor',
			'user_email' => 'visitor@example.com',
		];
		self::assertSame( $profile, $subject->verify_multisite_signup( $profile ) );
		add_action(
			'wpforo_action_registration',
			static function () use ( &$profile ) {
				$profile = apply_filters( 'wpforo_create_profile', $profile );
			}
		);
		do_action( 'wpforo_action_registration' );

		self::assertSame( hcap_get_error_messages()['bad-signature'], $profile['error'] );
	}
}
