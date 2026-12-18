<?php
/**
 * ContactForm7AddonTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\Tests\Integration\NativeCaptcha;

use HCaptcha\NativeCaptcha\ContactForm7Addon;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use ReflectionProperty;
use WPCF7_ContactForm;

/**
 * Verify competing Contact Form 7 tags are neutralized in auto mode.
 */
class ContactForm7AddonTest extends HCaptchaPluginWPTestCase {
	/**
	 * Plugin relative path.
	 *
	 * @var string
	 */
	protected static $plugin = 'contact-form-7/wp-contact-form-7.php';

	/**
	 * The add-on's validator must be removed with its tag output.
	 *
	 * @noinspection PhpUndefinedFunctionInspection*/
	public function test_disables_addon_in_auto_mode(): void {
		hcaptcha()->settings()->set( 'cf7_status', [ 'form' ] );
		add_filter( 'wpcf7_validate_cf7sr_recaptcha', 'cf7sr_verify_recaptcha', 20 );

		( new ContactForm7Addon() )->disable_other_captcha();

		self::assertFalse( has_filter( 'wpcf7_validate_cf7sr_recaptcha', 'cf7sr_verify_recaptcha' ) );
		self::assertSame( '', wpcf7_replace_all_form_tags( '[cf7sr_recaptcha]' ) );
	}

	/**
	 * Embedded hCaptcha suppresses the add-on only in its own CF7 form.
	 */
	public function test_embed_mode_suppresses_addon_per_form(): void {
		hcaptcha()->settings()->set( 'cf7_status', [ 'embed' ] );
		add_filter( 'wpcf7_validate_cf7sr_recaptcha', 'cf7sr_verify_recaptcha', 20 );
		$subject = new ContactForm7Addon();
		$subject->disable_other_captcha();

		self::assertFalse( has_filter( 'wpcf7_validate_cf7sr_recaptcha', 'cf7sr_verify_recaptcha' ) );
		self::assertSame( 20, has_filter( 'wpcf7_validate_cf7sr_recaptcha', [ $subject, 'validate_other_captcha' ] ) );

		$form = WPCF7_ContactForm::get_template();
		$form->set_properties( [ 'form' => '[cf7-hcaptcha][cf7sr_recaptcha]' ] );
		$current = new ReflectionProperty( WPCF7_ContactForm::class, 'current' );
		$current->setValue( null, $form );

		try {
			self::assertSame( '', $subject->render_other_captcha( (object) [ 'type' => 'cf7sr_recaptcha' ] ) );
		} finally {
			$current->setValue( null, null );
		}
	}
}
