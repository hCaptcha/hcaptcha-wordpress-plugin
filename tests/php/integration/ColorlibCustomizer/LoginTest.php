<?php
/**
 * Colorlib native login protection tests.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\ColorlibCustomizer;

use HCaptcha\ColorlibCustomizer\Login;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use HCaptcha\WP\Login as WPLogin;

/** Test the styled native login form through WordPress authentication. */
class LoginTest extends HCaptchaWPTestCase {
	/** Leave no native login-dispatch markers in unrelated plugin lifecycle tests. */
	public function tearDown(): void {
		unset( $GLOBALS['wp_actions']['login_init'], $GLOBALS['wp_actions']['login_form_login'], $GLOBALS['wp_filters']['login_link_separator'] );
		parent::tearDown();
	}

	/**
	 * Verify the styled native form under each combination of its two settings.
	 *
	 * @param bool $native   Native WP protection setting.
	 * @param bool $colorlib Colorlib protection setting.
	 * @param bool $required Whether this native form requires a proof.
	 * @dataProvider dp_native_login_settings
	 */
	public function test_colorlib_native_login_requires_challenge( bool $native, bool $colorlib, bool $required ): void {
		hcaptcha()->settings()->set( 'wp_status', $native ? [ 'login' ] : [] );
		hcaptcha()->settings()->set( 'colorlib_customizer_status', $colorlib ? [ 'login' ] : [] );
		hcaptcha()->settings()->set( 'login_limit', 0 );
		new Login();
		$subject = new WPLogin();
		$user    = self::factory()->user->create_and_get();
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Reproduce the native login dispatcher.
		$GLOBALS['wp_actions']['login_init']           = 1;
		$GLOBALS['wp_actions']['login_form_login']     = 1;
		$GLOBALS['wp_filters']['login_link_separator'] = 1;
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
		preg_match( '/value="([^"]+)"/', HCaptcha::get_signature( WPLogin::class, 'wp-login', true ), $match );
		$_POST[ HCaptcha::get_signature_name( WPLogin::class ) ] = html_entity_decode( $match[1], ENT_QUOTES );

		if ( ! $required ) {
			self::assertSame( $user, $subject->check_signature( $user, 'password' ) );

			return;
		}
		self::assertWPError( $subject->check_signature( $user, 'password' ) );
		$this->prepare_verify_post( 'hcaptcha_login_nonce', 'hcaptcha_login' );
		hcaptcha()->settings()->set( 'wp_status', $native ? [ 'login' ] : [] );
		hcaptcha()->settings()->set( 'colorlib_customizer_status', $colorlib ? [ 'login' ] : [] );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'WordPress' ],
				'form_id' => 'login',
			]
		);
		hcaptcha()->has_result                 = false;
		self::assertSame( $user, $subject->check_signature( $user, 'password' ) );
	}

	/** Native and styled login controls protect the same form. */
	public function dp_native_login_settings(): array {
		return [
			'neither'       => [ false, false, false ],
			'Colorlib only' => [ false, true, true ],
			'native only'   => [ true, false, true ],
			'both'          => [ true, true, true ],
		];
	}
}
