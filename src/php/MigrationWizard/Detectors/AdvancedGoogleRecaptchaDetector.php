<?php
/**
 * AdvancedGoogleRecaptchaDetector class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;

/**
 * Class AdvancedGoogleRecaptchaDetector.
 *
 * Detects reCAPTCHA usage from the "Advanced Google reCAPTCHA" plugin.
 * Plugin slug: advanced-google-recaptcha/advanced-google-recaptcha.php.
 * Options stored in: 'wpcaptcha_options'.
 */
class AdvancedGoogleRecaptchaDetector extends AbstractDetector {

	/**
	 * Plugin option name.
	 */
	private const OPTION_NAME = 'wpcaptcha_options';

	/**
	 * Surface map: a plugin option key => normalized surface ids.
	 *
	 * One native switch can cover several forms. The login switch also adds the CAPTCHA to
	 * the WooCommerce and Easy Digital Downloads login forms and checks every wp_signon().
	 * The lost password switch also covers WooCommerce, and the checkout switch covers Pay for Order.
	 */
	public const SURFACE_MAP = [
		'captcha_show_wp_comment'       => 'wp_comment',
		'captcha_show_login'            => [ 'wp_login', 'wc_login', 'edd_login' ],
		'captcha_show_wp_lost_password' => [ 'wp_lost_password', 'wc_lost_password' ],
		'captcha_show_wp_registration'  => 'wp_register',
		'captcha_show_bp_registration'  => 'buddypress_registration',
		'captcha_show_edd_registration' => 'edd_register',
		'captcha_show_woo_checkout'     => [ 'wc_checkout', 'wc_order_pay' ],
		'captcha_show_woo_registration' => 'wc_register',
	];

	/**
	 * Surfaces that exist only while their plugin is loaded: surface id => plugin main class.
	 */
	private const PLUGIN_SURFACES = [
		'wc_login'         => 'WooCommerce',
		'wc_lost_password' => 'WooCommerce',
		'wc_register'      => 'WooCommerce',
		'wc_checkout'      => 'WooCommerce',
		'wc_order_pay'     => 'WooCommerce',
		'edd_login'        => 'Easy_Digital_Downloads',
		'edd_register'     => 'Easy_Digital_Downloads',
	];

	/**
	 * Get the forms that each native switch protects on this site.
	 *
	 * @return array<string, string[]>
	 */
	public static function get_surface_map(): array {
		$map = [];

		foreach ( self::SURFACE_MAP as $option_key => $surfaces ) {
			$map[ $option_key ] = array_values(
				array_filter(
					(array) $surfaces,
					static function ( string $surface ): bool {
						return ! isset( self::PLUGIN_SURFACES[ $surface ] ) || class_exists( self::PLUGIN_SURFACES[ $surface ], false );
					}
				)
			);
		}

		return $map;
	}

	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'advanced-google-recaptcha/advanced-google-recaptcha.php';
	}

	/**
	 * Get the source plugin display name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'Advanced Google reCAPTCHA';
	}

	/**
	 * Check if this detector is applicable.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( $this->get_source_plugin() );
	}

	/**
	 * Run detection.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$options = get_option( self::OPTION_NAME, [] );
		$results = [];

		if ( ! is_array( $options ) || empty( $options ) ) {
			return $results;
		}

		$captcha_type = $options['captcha'] ?? 'disabled';

		if ( ! in_array( $captcha_type, [ 'recaptchav2', 'recaptchav3' ], true ) ) {
			return $results;
		}

		foreach ( self::get_surface_map() as $option_key => $surfaces ) {
			if ( empty( $options[ $option_key ] ) || 1 !== (int) $options[ $option_key ] ) {
				continue;
			}

			foreach ( $surfaces as $surface_id ) {
				$results[] = $this->build_result(
					'recaptcha',
					$surface_id,
					DetectionResult::CONFIDENCE_HIGH
				);
			}
		}

		return $results;
	}
}
