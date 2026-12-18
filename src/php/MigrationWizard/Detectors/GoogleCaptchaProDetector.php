<?php
/**
 * GoogleCaptchaProDetector class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

/**
 * Detects supported reCAPTCHA by BestWebSoft Pro forms.
 */
class GoogleCaptchaProDetector extends GoogleCaptchaDetector {
	/**
	 * Get the Pro plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'google-captcha-pro/google-captcha-pro.php';
	}

	/**
	 * Get the Pro plugin name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'reCaptcha by BestWebSoft Pro';
	}

	/**
	 * Check whether the Pro plugin is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( $this->get_source_plugin() );
	}

	/**
	 * Include the Pro form settings documented by BestWebSoft.
	 *
	 * @return array
	 */
	public function get_surface_map(): array {
		return array_merge(
			parent::get_surface_map(),
			[
				'cf7'                       => [ 'cf7_form', 'cf7_embed' ],
				'jetpack_contact_form'      => 'jetpack_form',
				'sbscrbr'                   => 'subscriber_form',
				'bbpress_new_topic_form'    => 'bbpress_new_topic',
				'bbpress_reply_form'        => 'bbpress_reply',
				'buddypress_register'       => 'buddypress_registration',
				'buddypress_group'          => 'buddypress_create_group',
				'woocommerce_login'         => 'wc_login',
				'woocommerce_register'      => 'wc_register',
				'woocommerce_lost_password' => 'wc_lost_password',
				'woocommerce_checkout'      => 'wc_checkout',
				'wpforo_new_topic_form'     => 'wpforo_new_topic',
				'wpforo_reply_form'         => 'wpforo_reply',
			]
		);
	}
}
