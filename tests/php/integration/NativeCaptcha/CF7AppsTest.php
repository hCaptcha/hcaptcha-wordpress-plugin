<?php
/**
 * CF7AppsTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\NativeCaptcha;

use HCaptcha\NativeCaptcha\CF7Apps;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;

/**
 * Test the CF7 Apps widget markup filter.
 */
class CF7AppsTest extends HCaptchaWPTestCase {
	/**
	 * Without CF7 Apps verifying its tag, the stale widget is removed and the rest is kept.
	 */
	public function test_disabled_app_widget_is_removed(): void {
		$field = '<span class="wpcf7-form-control-wrap cf7apps-hcaptcha" data-name="cf7apps-hcaptcha"><input type="hidden" name="cf7apps-hcaptcha" /></span>';
		$html  = '<p>Name</p><div class="h-captcha" data-sitekey="key"></div>' . $field;

		self::assertSame( '<p>Name</p>', ( new CF7Apps() )->prepare_widgets( $html ) );
	}

	/**
	 * Form elements returned as null by another filter pass through.
	 */
	public function test_prepare_widgets_accepts_null(): void {
		self::assertSame( '', ( new CF7Apps() )->prepare_widgets( null ) );
	}
}
