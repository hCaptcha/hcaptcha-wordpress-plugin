<?php
/**
 * Mailchimp Procaptcha coordination.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\NativeCaptcha;

use HCaptcha\MigrationWizard\SurfaceMapping;
use MC4WP_Procaptcha;

/**
 * Disable Mailchimp's Procaptcha on forms protected by hCaptcha.
 */
class MailchimpProcaptcha {
	/**
	 * Register after integrations have installed their hooks.
	 */
	public function __construct() {
		add_action( 'init', [ $this, 'disable_other_captcha' ], 100 );
	}

	/**
	 * Remove Procaptcha output, script, and validation without changing its settings.
	 */
	public function disable_other_captcha(): void {
		$mapping = SurfaceMapping::get( 'mailchimp_form' );

		if (
			! class_exists( '\MC4WP_Procaptcha' ) ||
			! $mapping ||
			! hcaptcha()->settings()->is( $mapping[0], $mapping[1] )
		) {
			return;
		}

		$procaptcha = MC4WP_Procaptcha::get_instance();

		remove_filter( 'mc4wp_form_messages', [ $procaptcha, 'register_error_message' ] );
		remove_action( 'mc4wp_form_content', [ $procaptcha, 'inject_captcha_element' ] );
		remove_filter( 'mc4wp_form_errors', [ $procaptcha, 'validate_form' ] );
		remove_filter( 'script_loader_tag', [ $procaptcha, 'maybe_add_type_module_attribute' ] );
		remove_action( 'wp_print_footer_scripts', [ $procaptcha, 'maybe_enqueue_captcha_js' ], 9 );
	}
}
