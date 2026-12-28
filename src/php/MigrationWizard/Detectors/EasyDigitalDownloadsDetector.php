<?php
/**
 * Easy Digital Downloads detector.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use EDD\Checkout\Validator;
use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detects the native reCAPTCHA or Turnstile provider on EDD forms.
 */
class EasyDigitalDownloadsDetector extends AbstractDetector {
	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'easy-digital-downloads/easy-digital-downloads.php';
	}

	/**
	 * Get the source name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'Easy Digital Downloads';
	}

	/**
	 * Check whether EDD is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( $this->get_source_plugin() );
	}

	/**
	 * Detect protected checkout and account forms.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$options = get_option( 'edd_settings', [] );

		if ( ! is_array( $options ) ) {
			return [];
		}

		$provider = $options['captcha_provider'] ?? '';

		// EDD retains reCAPTCHA as the provider for older installations with keys.
		if ( '' === $provider && ! empty( $options['recaptcha_site_key'] )
			&& ! empty( $options['recaptcha_secret_key'] ) ) {
			$provider = 'recaptcha';
		}

		if (
			empty( $options[ $provider . '_secret_key' ] )
			|| empty( $options[ $provider . '_site_key' ] )
			|| ! in_array( $provider, [ 'recaptcha', 'turnstile' ], true )
		) {
			return [];
		}

		$results = [
			$this->build_result( $provider, 'edd_register', DetectionResult::CONFIDENCE_HIGH ),
			$this->build_result( $provider, 'edd_lost_password', DetectionResult::CONFIDENCE_HIGH ),
		];

		if (
			in_array( $options['recaptcha_checkout'] ?? '', [ 'always', 'guests' ], true )
			&& $this->supports_checkout_captcha( (int) ( $options['purchase_page'] ?? 0 ) )
		) {
			$results[] = $this->build_result( $provider, 'edd_checkout', DetectionResult::CONFIDENCE_HIGH );
		}

		return $results;
	}

	/**
	 * EDD retains the checkout switch when the block is replaced by the legacy shortcode.
	 *
	 * @param int $page_id Configured checkout page.
	 * @noinspection PhpUndefinedClassInspection
	 */
	private function supports_checkout_captcha( int $page_id ): bool {
		if ( $page_id <= 0 ) {
			return false;
		}

		if ( is_callable( [ Validator::class, 'get_checkout_type' ] ) ) {
			return in_array( Validator::get_checkout_type( $page_id ), [ 'block', 'elementor' ], true );
		}

		return has_block( 'edd/checkout', $page_id );
	}
}
