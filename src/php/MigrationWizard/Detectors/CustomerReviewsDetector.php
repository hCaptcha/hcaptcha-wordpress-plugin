<?php
/**
 * Customer Reviews for WooCommerce detector.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detects CAPTCHA on Customer Reviews review and Q&A forms.
 */
class CustomerReviewsDetector extends AbstractDetector {
	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'customer-reviews-woocommerce/ivole.php';
	}

	/**
	 * Get the source plugin name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'Customer Reviews for WooCommerce';
	}

	/**
	 * Check whether the plugin is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( $this->get_source_plugin() );
	}

	/**
	 * Detect enabled CAPTCHA on supported forms.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$results = [];
		$review  = $this->get_review_provider();

		if ( '' !== $review ) {
			$results[] = $this->build_result( $review, 'customer_reviews_review', DetectionResult::CONFIDENCE_HIGH );
		}

		$type = get_option( 'ivole_qna_captcha_type', false );
		if ( false === $type ) {
			$type = 'yes' === get_option( 'ivole_qna_enable_captcha', 'no' ) ? 'recaptcha3' : '';
		}

		if ( in_array( $type, [ 'turnstile', 'recaptcha2', 'recaptcha3' ], true )
			&& $this->has_key( get_option( 'ivole_qna_captcha_site_key', '' ) )
			&& $this->has_key( get_option( 'ivole_qna_captcha_secret_key', '' ) ) ) {
			$provider  = 'turnstile' === $type ? 'turnstile' : 'recaptcha';
			$results[] = $this->build_result( $provider, 'customer_reviews_qa', DetectionResult::CONFIDENCE_HIGH );
		}

		return $results;
	}

	/**
	 * Determine the configured review CAPTCHA provider.
	 *
	 * @return string
	 */
	private function get_review_provider(): string {
		$forms = get_option( 'ivole_review_forms', [] );

		if ( is_array( $forms ) && isset( $forms[0]['captcha'] ) && is_array( $forms[0]['captcha'] ) ) {
			$captcha = $forms[0]['captcha'];
			$type    = $captcha['type'] ?? '';

			if ( ! $this->has_key( $captcha['site_key'] ?? '' ) || ! $this->has_key( $captcha['secret_key'] ?? '' ) ) {
				return '';
			}

			if ( 'turnstile' === $type ) {
				return 'turnstile';
			}

			return in_array( $type, [ 'recaptcha2', 'recaptcha3' ], true ) ? 'recaptcha' : '';
		}

		if ( 'yes' === get_option( 'ivole_enable_captcha', 'no' )
			&& $this->has_key( get_option( 'ivole_captcha_site_key', '' ) )
			&& $this->has_key( get_option( 'ivole_captcha_secret_key', '' ) ) ) {
			return 'recaptcha';
		}

		return '';
	}

	/**
	 * Check whether a CAPTCHA credential is present.
	 *
	 * @param mixed $key Credential.
	 * @return bool
	 */
	private function has_key( $key ): bool {
		return is_scalar( $key ) && '' !== trim( (string) $key );
	}
}
