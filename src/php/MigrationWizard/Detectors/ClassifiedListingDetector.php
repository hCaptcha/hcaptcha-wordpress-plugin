<?php
/**
 * Classified Listing detector.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detects native reCAPTCHA on Classified Listing forms.
 */
class ClassifiedListingDetector extends AbstractDetector {
	/**
	 * Native form setting to hCaptcha surface mapping.
	 */
	public const SURFACE_MAP = [
		'login'        => 'classified_login',
		'registration' => 'classified_register',
		'listing'      => 'classified_listing',
		'contact'      => 'classified_contact',
		'report_abuse' => 'classified_report_abuse',
	];
	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'classified-listing/classified-listing.php';
	}

	/**
	 * Get the source name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'Classified Listing';
	}

	/**
	 * Check whether Classified Listing is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( $this->get_source_plugin() );
	}

	/**
	 * Detect enabled reCAPTCHA forms with configured keys.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$options = get_option( 'rtcl_misc_settings', [] );

		if ( ! is_array( $options ) || empty( $options['recaptcha_site_key'] )
			|| empty( $options['recaptcha_secret_key'] ) || ! is_array( $options['recaptcha_forms'] ?? null ) ) {
			return [];
		}

		$single   = get_option( 'rtcl_single_listing_settings', [] );
		$switches = [
			'contact'      => 'has_contact_form',
			'report_abuse' => 'has_report_abuse',
		];
		$results  = [];

		foreach ( self::SURFACE_MAP as $form => $surface ) {
			if ( isset( $switches[ $form ] ) && 'yes' !== ( $single[ $switches[ $form ] ] ?? null ) ) {
				continue;
			}

			if ( in_array( $form, $options['recaptcha_forms'], true ) ) {
				$results[] = $this->build_result( 'recaptcha', $surface, DetectionResult::CONFIDENCE_HIGH );
			}
		}

		return $results;
	}
}
