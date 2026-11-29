<?php
/**
 * Really Simple CAPTCHA detector.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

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
		$form_ids = get_posts(
			[
				'post_type'      => 'wpcf7_contact_form',
				'post_status'    => [ 'publish', 'private' ],
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			]
		);

		foreach ( $form_ids as $form_id ) {
			$form = get_post_meta( (int) $form_id, '_form', true );

			if ( ! is_string( $form ) || false === strpos( $form, '[captchac' ) || false === strpos( $form, '[captchar' ) ) {
				continue;
			}

			return [
				$this->build_result(
					'really_simple_captcha',
					'cf7_replace_rsc',
					DetectionResult::CONFIDENCE_HIGH,
					'Contact Form 7 contains Really Simple CAPTCHA tags. Check each form after replacement.'
				),
			];
		}

		return [];
	}
}
