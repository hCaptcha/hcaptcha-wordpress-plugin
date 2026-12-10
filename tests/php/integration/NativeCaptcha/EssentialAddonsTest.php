<?php
/**
 * EssentialAddonsTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\NativeCaptcha;

use HCaptcha\EssentialAddons\Login;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\NativeCaptcha\EssentialAddons;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use tad\FunctionMocker\FunctionMocker;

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

	/**
	 * Metadata reads with a null key or flag from other code pass through the widget data filter.
	 *
	 * @noinspection JsonEncodingApiUsageInspection
	 */
	public function test_widget_data_filter_accepts_loose_meta_arguments(): void {
		$post_id = $this->factory()->post->create();
		$data    = [
			[
				'widgetType' => 'eael-login-register',
				'settings'   => [ 'enable_register_recaptcha' => 'yes' ],
			],
		];
		update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
		hcaptcha()->settings()->set( 'essential_addons_status', [ 'register' ] );
		$subject = new EssentialAddons();

		self::assertNull( $subject->filter_elementor_data( null, $post_id, null, null, 'post' ) );
		self::assertNull( $subject->filter_elementor_data( null, $post_id, '_elementor_data', null, 'post' ) );

		$masked = json_decode( $subject->filter_elementor_data( null, $post_id, '_elementor_data', 1, 'post' ), true );

		self::assertSame( '', $masked[0]['settings']['enable_register_recaptcha'] );
	}

	/**
	 * Widget content returned as null by another filter passes through the markup filter.
	 */
	public function test_widget_content_filter_accepts_null(): void {
		self::assertSame( '', ( new EssentialAddons() )->filter_widget_content( null, null ) );
	}

	/**
	 * A signed login submission is not checked against the register reCAPTCHA switch.
	 *
	 * @noinspection JsonEncodingApiUsageInspection
	 */
	public function test_login_submission_masks_register_recaptcha_check(): void {
		$post_id = $this->factory()->post->create();
		$data    = [
			[
				'widgetType' => 'eael-login-register',
				'settings'   => [
					'enable_login_recaptcha'           => 'yes',
					'enable_register_recaptcha'        => 'yes',
					'login_register_recaptcha_version' => 'v3',
				],
			],
		];
		update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
		hcaptcha()->settings()->set( 'essential_addons_status', [ 'login' ] );
		hcaptcha()->settings()->set( 'login_limit', 0 );

		$loaded_classes = $this->get_protected_property( hcaptcha(), 'loaded_classes' );
		$original       = $loaded_classes;

		$loaded_classes[ Login::class ] = new Login();

		$this->set_protected_property( hcaptcha(), 'loaded_classes', $loaded_classes );

		$_POST['eael-login-submit']            = '1';
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => HCaptcha::get_class_source( Login::class ),
				'form_id' => 'login',
			]
		);

		try {
			new EssentialAddons();

			$settings = json_decode( get_post_meta( $post_id, '_elementor_data', true ), true )[0]['settings'];

			self::assertSame( '', $settings['enable_login_recaptcha'] );
			self::assertSame( '', $settings['enable_register_recaptcha'] );
			self::assertSame( 'v2', $settings['login_register_recaptcha_version'] );

			// A register submission keeps its own reCAPTCHA when only the login is migrated.
			unset( $_POST['eael-login-submit'] );
			$_POST['eael-register-submit'] = '1';

			$settings = json_decode( get_post_meta( $post_id, '_elementor_data', true ), true )[0]['settings'];

			self::assertSame( 'yes', $settings['enable_register_recaptcha'] );
		} finally {
			$this->set_protected_property( hcaptcha(), 'loaded_classes', $original );
		}
	}

	/**
	 * REST, WP-CLI, and cron requests read the saved widget data, so they cannot save it masked.
	 *
	 * @noinspection JsonEncodingApiUsageInspection
	 */
	public function test_widget_data_is_not_masked_outside_page_requests(): void {
		$post_id = $this->factory()->post->create();
		$data    = [
			[
				'widgetType' => 'eael-login-register',
				'settings'   => [ 'enable_register_recaptcha' => 'yes' ],
			],
		];
		update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
		hcaptcha()->settings()->set( 'essential_addons_status', [ 'register' ] );
		new EssentialAddons();

		FunctionMocker::replace( '\HCaptcha\Helpers\Request::is_frontend', false );

		self::assertSame( $data, json_decode( get_post_meta( $post_id, '_elementor_data', true ), true ) );
	}
}
