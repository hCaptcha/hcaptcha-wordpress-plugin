<?php
/**
 * WPDiscuz detector.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Detects native wpDiscuz reCAPTCHA settings.
 */
class WPDiscuzDetector extends AbstractDetector {
	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'wpdiscuz/class.WpdiscuzCore.php';
	}

	/**
	 * Get the source plugin name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'wpDiscuz';
	}

	/**
	 * Check whether wpDiscuz is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( $this->get_source_plugin() ) && function_exists( 'wpDiscuz' );
	}

	/**
	 * Detect enabled comment and subscription reCAPTCHA.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$captcha = $this->get_recaptcha_options();

		if ( '' === trim( (string) ( $captcha['siteKey'] ?? '' ) ) || '' === trim( (string) ( $captcha['secretKey'] ?? '' ) ) ) {
			return [];
		}

		$results = [];

		if ( ! empty( $captcha['showForGuests'] ) || ! empty( $captcha['showForUsers'] ) ) {
			$results[] = $this->build_result( 'recaptcha', 'wpdiscuz_comment_form', DetectionResult::CONFIDENCE_HIGH );
		}

		if ( ! empty( $captcha['isShowOnSubscribeForm'] ) && $this->has_subscription_bar() ) {
			$results[] = $this->build_result( 'recaptcha', 'wpdiscuz_subscribe_form', DetectionResult::CONFIDENCE_HIGH );
		}

		return $results;
	}

	/**
	 * Check whether any published form allows subscriptions.
	 */
	private function has_subscription_bar(): bool {
		$enabled = false;

		$this->each_post(
			[
				'post_type'   => 'wpdiscuz_form',
				'post_status' => 'publish',
			],
			static function ( int $post_id ) use ( &$enabled ): bool {
				$options = get_post_meta( $post_id, 'wpdiscuz_form_general_options', true );
				// wpDiscuz enables the bar by default on forms saved before this switch existed.
				$enabled = (bool) (int) ( $options['show_subscription_bar'] ?? 1 );

				return $enabled;
			},
			true
		);

		return $enabled;
	}

	/**
	 * Get the current wpDiscuz reCAPTCHA settings.
	 *
	 * @return array
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	protected function get_recaptcha_options(): array {
		if ( ! function_exists( 'wpDiscuz' ) ) {
			return [];
		}

		$wpdiscuz = wpDiscuz();
		$options  = $wpdiscuz->options ?? null;
		$captcha  = $options->recaptcha ?? null;

		return is_array( $captcha ) ? $captcha : [];
	}
}
