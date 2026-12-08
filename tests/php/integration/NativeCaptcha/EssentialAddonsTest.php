<?php
/**
 * EssentialAddonsTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\NativeCaptcha;

use HCaptcha\NativeCaptcha\EssentialAddons;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;

/**
 * Test per-form masking of Essential Addons CAPTCHA switches.
 */
class EssentialAddonsTest extends HCaptchaWPTestCase {
	/**
	 * Protected register settings are masked without changing saved widget data.
	 *
	 * @noinspection JsonEncodingApiUsageInspection
	 */
	public function test_widget_data_is_masked_only_for_protected_form(): void {
		$post_id = $this->factory()->post->create();
		$data    = [
			[
				'widgetType' => 'eael-login-register',
				'settings'   => [
					'enable_login_recaptcha'    => 'yes',
					'enable_register_recaptcha' => 'yes',
					'enable_cloudflare_turnstile_on_register' => 'yes',
				],
			],
		];
		$json    = wp_json_encode( $data );
		update_post_meta( $post_id, '_elementor_data', wp_slash( $json ) );
		hcaptcha()->settings()->set( 'essential_addons_status', [ 'register' ] );
		new EssentialAddons();

		$masked = json_decode( get_post_meta( $post_id, '_elementor_data', true ), true );
		self::assertSame( '', $masked[0]['settings']['enable_register_recaptcha'] );
		self::assertSame( '', $masked[0]['settings']['enable_cloudflare_turnstile_on_register'] );
		self::assertSame( 'yes', $masked[0]['settings']['enable_login_recaptcha'] );

		set_current_screen( 'post' );
		try {
			self::assertSame( $data, json_decode( get_post_meta( $post_id, '_elementor_data', true ), true ) );
		} finally {
			unset( $GLOBALS['current_screen'] );
		}
	}
}
