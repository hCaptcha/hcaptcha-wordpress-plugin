<?php
/**
 * Really Simple CAPTCHA detector.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\CF7\CF7;
use HCaptcha\MigrationWizard\DetectionResult;
use WPCF7_ContactForm;

/**
 * Detects Really Simple CAPTCHA tags in Contact Form 7 forms.
 */
class ReallySimpleCaptchaDetector extends AbstractDetector {
	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'really-simple-captcha/really-simple-captcha.php';
	}

	/**
	 * Get the source plugin name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'Really Simple CAPTCHA';
	}

	/**
	 * Check whether both required plugins are active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( $this->get_source_plugin() )
			&& $this->is_plugin_active( 'contact-form-7/wp-contact-form-7.php' );
	}

	/**
	 * Detect saved forms containing both Really Simple CAPTCHA tags.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		if ( ! function_exists( 'wpcf7_contact_form' ) ) {
			return [];
		}

		$found = false;

		$this->each_post(
			[
				'post_type'   => 'wpcf7_contact_form',
				'post_status' => [ 'publish', 'private' ],
			],
			static function ( int $form_id ) use ( &$found ): bool {
				$form  = wpcf7_contact_form( $form_id );
				$found = $form instanceof WPCF7_ContactForm
					&& CF7::has_rsc_tag( $form, 'captchac' )
					&& CF7::has_rsc_tag( $form, 'captchar' );

				return $found;
			},
			true
		);

		if ( ! $found ) {
			return [];
		}

		return [
			$this->build_result(
				'really_simple_captcha',
				'cf7_replace_rsc',
				DetectionResult::CONFIDENCE_HIGH,
				__( 'Contact Form 7 contains Really Simple CAPTCHA tags. Check each form after replacement.', 'hcaptcha-for-forms-and-more' )
			),
		];
	}
}
