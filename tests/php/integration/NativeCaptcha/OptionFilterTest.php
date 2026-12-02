<?php
/**
 * OptionFilterTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\NativeCaptcha;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\NativeCaptcha\OptionFilter;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;

/**
 * Test that native CAPTCHA settings are masked only for protected forms.
 */
class OptionFilterTest extends HCaptchaWPTestCase {
	/**
	 * Native settings remain stored while protected forms see disabled switches.
	 */
	public function test_native_settings_are_masked_without_being_saved(): void {
		$settings = [
			'wp_job_openings_status'  => [ 'form' ],
			'customer_reviews_status' => [ 'review' ],
		];

		update_option( 'awsm_jobs_enable_captcha', 'turnstile' );
		update_option( 'ivole_review_forms', [ [ 'captcha' => [ 'type' => 'recaptcha' ] ] ] );
		update_option( 'hcaptcha_settings', $settings );
		hcaptcha()->init_hooks();

		new OptionFilter();

		self::assertSame( 'none', get_option( 'awsm_jobs_enable_captcha' ) );
		self::assertSame( '', get_option( 'ivole_review_forms' )[0]['captcha']['type'] );

		set_current_screen( 'settings_page_wp-job-openings' );

		try {
			self::assertSame( 'turnstile', get_option( 'awsm_jobs_enable_captcha' ) );
			self::assertSame( 'recaptcha', get_option( 'ivole_review_forms' )[0]['captcha']['type'] );
		} finally {
			unset( $GLOBALS['current_screen'] );
		}
	}

	/**
	 * Shared Turnstile switches stay on until every mapped surface is protected.
	 */
	public function test_shared_switch_preserves_unprotected_forms(): void {
		update_option( 'cfturnstile_cf7_all', '1' );
		hcaptcha()->settings()->set( 'cf7_status', [ 'form' ] );
		new OptionFilter();

		self::assertSame( '1', get_option( 'cfturnstile_cf7_all' ) );

		hcaptcha()->settings()->set( 'cf7_status', [ 'form', 'embed' ] );

		self::assertSame( '0', get_option( 'cfturnstile_cf7_all' ) );
	}

	/** Order payment keeps native Turnstile when hCaptcha covers only checkout. */
	public function test_order_pay_toggle_is_not_masked_by_checkout(): void {
		update_option( 'cfturnstile_woo_checkout_pay', '1' );
		update_option( 'cfturnstile_woo_checkout', '1' );
		hcaptcha()->settings()->set( 'woocommerce_status', [ 'checkout' ] );
		new OptionFilter();

		self::assertSame( '1', get_option( 'cfturnstile_woo_checkout_pay' ) );
		self::assertSame( '0', get_option( 'cfturnstile_woo_checkout' ) );
	}

	/** Native login CAPTCHA remains active until hCaptcha protects every attempt. */
	public function test_login_limit_preserves_native_login_captcha(): void {
		update_option( 'cfturnstile_login', '1' );
		update_option( 'cfturnstile_woo_login', '1' );
		update_option( 'cfturnstile_register', '1' );
		update_option( 'rcfwc_login', '1' );
		hcaptcha()->settings()->set( 'wp_status', [ 'login', 'register' ] );
		hcaptcha()->settings()->set( 'woocommerce_status', [ 'login' ] );
		hcaptcha()->settings()->set( 'login_limit', '3' );
		new OptionFilter();

		self::assertSame( '1', get_option( 'cfturnstile_login' ) );
		self::assertSame( '1', get_option( 'cfturnstile_woo_login' ) );
		self::assertSame( '1', get_option( 'rcfwc_login' ) );
		self::assertSame( '0', get_option( 'cfturnstile_register' ) );
	}

	/** Without a login threshold, hCaptcha replaces native login CAPTCHA as configured. */
	public function test_zero_login_limit_masks_native_login_captcha(): void {
		update_option( 'cfturnstile_login', '1' );
		update_option( 'cfturnstile_woo_login', '1' );
		update_option( 'rcfwc_login', '1' );
		hcaptcha()->settings()->set( 'wp_status', [ 'login' ] );
		hcaptcha()->settings()->set( 'woocommerce_status', [ 'login' ] );
		hcaptcha()->settings()->set( 'login_limit', '0' );
		new OptionFilter();

		self::assertSame( '0', get_option( 'cfturnstile_login' ) );
		self::assertSame( '0', get_option( 'cfturnstile_woo_login' ) );
		self::assertSame( '0', get_option( 'rcfwc_login' ) );
	}

	/**
	 * Native administration settings are not masked.
	 */
	public function test_native_admin_settings_are_visible(): void {
		update_option( 'awsm_jobs_enable_captcha', 'recaptcha' );
		hcaptcha()->settings()->set( 'wp_job_openings_status', [ 'form' ] );
		new OptionFilter();

		set_current_screen( 'settings_page_wp-job-openings' );

		try {
			self::assertSame( 'recaptcha', get_option( 'awsm_jobs_enable_captcha' ) );
		} finally {
			unset( $GLOBALS['current_screen'] );
		}
	}

	/**
	 * Download package CAPTCHA lock is hidden only while hCaptcha protects downloads.
	 */
	public function test_download_lock_is_masked_at_runtime(): void {
		$post_id = $this->factory()->post->create();
		update_post_meta( $post_id, '__wpdm_captcha_lock', '1' );
		hcaptcha()->settings()->set( 'download_manager_status', [ 'button' ] );
		new OptionFilter();

		self::assertSame( '', get_post_meta( $post_id, '__wpdm_captcha_lock', true ) );

		set_current_screen( 'post' );

		try {
			self::assertSame( '1', get_post_meta( $post_id, '__wpdm_captcha_lock', true ) );
		} finally {
			unset( $GLOBALS['current_screen'] );
		}
	}

	/**
	 * AJAX requests cannot disable native CAPTCHA with an invented widget ID.
	 */
	public function test_ajax_requires_signed_widget_id(): void {
		update_option( 'awsm_jobs_enable_captcha', 'recaptcha' );
		hcaptcha()->settings()->set( 'wp_job_openings_status', [ 'form' ] );
		new OptionFilter();

		set_current_screen( 'admin-ajax.php' );
		add_filter( 'wp_doing_ajax', '__return_true' );

		try {
			$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = 'invented-widget';
			self::assertSame( 'recaptcha', get_option( 'awsm_jobs_enable_captcha' ) );

			$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( [ 'source' => [ 'wpforms/wpforms.php' ] ] );
			self::assertSame( 'recaptcha', get_option( 'awsm_jobs_enable_captcha' ) );

			$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( [ 'source' => [ 'wp-job-openings/wp-job-openings.php' ] ] );
			self::assertSame( 'none', get_option( 'awsm_jobs_enable_captcha' ) );
		} finally {
			unset( $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ], $GLOBALS['current_screen'] );
			remove_filter( 'wp_doing_ajax', '__return_true' );
		}
	}

	/**
	 * Serialized AJAX fields use the same signed widget source as direct fields.
	 */
	public function test_ajax_accepts_serialized_widget_id(): void {
		update_option( 'awsm_jobs_enable_captcha', 'recaptcha' );
		hcaptcha()->settings()->set( 'wp_job_openings_status', [ 'form' ] );
		new OptionFilter();

		set_current_screen( 'admin-ajax.php' );
		add_filter( 'wp_doing_ajax', '__return_true' );

		try {
			$_POST['data'] = http_build_query(
				[
					HCaptcha::HCAPTCHA_WIDGET_ID => HCaptcha::widget_id_value( [ 'source' => [ 'wp-job-openings/wp-job-openings.php' ] ] ),
				]
			);
			self::assertSame( 'none', get_option( 'awsm_jobs_enable_captcha' ) );

			$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = 'invented-widget';
			self::assertSame( 'recaptcha', get_option( 'awsm_jobs_enable_captcha' ) );
		} finally {
			unset( $_POST['data'], $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ], $GLOBALS['current_screen'] );
			remove_filter( 'wp_doing_ajax', '__return_true' );
		}
	}

	/**
	 * Beaver Builder settings are changed only for the protected module.
	 */
	public function test_beaver_builder_module_settings_are_masked(): void {
		hcaptcha()->settings()->set( 'beaver_builder_status', [ 'contact' ] );
		$filter   = new OptionFilter();
		$settings = (object) [
			'type'                 => 'contact-form',
			'recaptcha_toggle'     => 'show',
			'recaptcha_site_key'   => 'site-key',
			'recaptcha_secret_key' => 'secret-key',
		];

		$masked = $filter->filter_beaver_builder( $settings, (object) [ 'type' => 'module' ] );

		self::assertSame( 'hide', $masked->recaptcha_toggle );
		self::assertSame( '', $masked->recaptcha_site_key );
		self::assertSame( 'show', $settings->recaptcha_toggle );

		$settings->type = 'subscribe-form';

		self::assertSame( $settings, $filter->filter_beaver_builder( $settings, (object) [ 'type' => 'module' ] ) );
	}
}
