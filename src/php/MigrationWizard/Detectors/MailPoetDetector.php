<?php
/**
 * MailPoetDetector class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Class MailPoetDetector.
 *
 * Detects reCAPTCHA and Turnstile usage configured in MailPoet.
 * MailPoet stores captcha settings in its own '{prefix}mailpoet_settings' table
 * (not in wp_options). The 'captcha' row contains a serialized array with tokens
 * for the available providers, including previously selected ones.
 */
class MailPoetDetector extends AbstractDetector {

	/**
	 * MailPoet plugin slug.
	 */
	private const PLUGIN_SLUG = 'mailpoet/mailpoet.php';

	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return self::PLUGIN_SLUG;
	}

	/**
	 * Get the source plugin display name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'MailPoet';
	}

	/**
	 * Check if this detector is applicable.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( self::PLUGIN_SLUG );
	}

	/**
	 * Run detection.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$captcha = $this->get_captcha_settings();

		if ( ! is_array( $captcha ) ) {
			return [];
		}

		$type = $captcha['type'] ?? null;

		switch ( $type ) {
			case 'recaptcha':
				$prefix   = 'recaptcha';
				$provider = 'recaptcha';
				$notes    = __( 'MailPoet has reCAPTCHA v2 keys configured.', 'hcaptcha-for-forms-and-more' );
				break;
			case 'recaptcha-invisible':
				$prefix   = 'recaptcha_invisible';
				$provider = 'recaptcha';
				$notes    = __( 'MailPoet has invisible reCAPTCHA keys configured.', 'hcaptcha-for-forms-and-more' );
				break;
			case 'turnstile':
				$prefix   = 'turnstile';
				$provider = 'turnstile';
				$notes    = __( 'MailPoet has Turnstile keys configured.', 'hcaptcha-for-forms-and-more' );
				break;
			default:
				return [];
		}

		$site_key   = trim( (string) ( $captcha[ $prefix . '_site_token' ] ?? '' ) );
		$secret_key = trim( (string) ( $captcha[ $prefix . '_secret_token' ] ?? '' ) );

		if ( '' === $site_key || '' === $secret_key ) {
			return [];
		}

		return [
			$this->build_result( $provider, 'mailpoet_form', DetectionResult::CONFIDENCE_HIGH, $notes ),
		];
	}

	/**
	 * Get captcha settings from MailPoet's own settings table.
	 *
	 * @return array|null
	 */
	private function get_captcha_settings(): ?array {
		global $wpdb;

		$table = esc_sql( $wpdb->prefix . 'mailpoet_settings' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$value = $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT value FROM $table WHERE name = %s",
				'captcha'
			)
		);

		if ( null === $value ) {
			return null;
		}

		$captcha = maybe_unserialize( $value );

		return is_array( $captcha ) ? $captcha : null;
	}
}
