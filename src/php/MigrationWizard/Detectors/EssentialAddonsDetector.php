<?php
/**
 * EssentialAddonsDetector class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\DetectionResult;
use JsonException;

/**
 * Detects CAPTCHA enabled in saved Essential Addons Login | Register widgets.
 */
class EssentialAddonsDetector extends AbstractDetector {
	/**
	 * Get the source plugin slug.
	 *
	 * @return string
	 */
	public function get_source_plugin(): string {
		return 'essential-addons-for-elementor-lite/essential_adons_elementor.php';
	}

	/**
	 * Get the source name.
	 *
	 * @return string
	 */
	public function get_source_name(): string {
		return 'Essential Addons for Elementor';
	}

	/**
	 * Check whether either Essential Addons edition is active.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		return $this->is_plugin_active( $this->get_source_plugin() )
			|| $this->is_plugin_active( 'essential-addons-elementor/essential_adons_elementor.php' );
	}

	/**
	 * Detect configured CAPTCHA in published Elementor documents.
	 *
	 * @return DetectionResult[]
	 */
	public function detect(): array {
		$has_recaptcha = get_option( 'eael_recaptcha_sitekey' ) || get_option( 'eael_recaptcha_sitekey_v3' );
		$has_turnstile = get_option( 'eael_cloudflare_turnstile_sitekey' ) && get_option( 'eael_cloudflare_turnstile_secretkey' );

		if ( ! $has_recaptcha && ! $has_turnstile ) {
			return [];
		}

		$found = [];

		$this->each_post(
			[
				'post_type'   => array_merge( get_post_types( [ 'exclude_from_search' => false ] ), [ 'elementor_library' ] ),
				'post_status' => [ 'publish', 'private' ],
				'meta_key'    => '_elementor_data', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Querying indexed meta keys only.
			],
			function ( int $post_id ) use ( &$found ): void {
				try {
					$data = json_decode( (string) get_post_meta( $post_id, '_elementor_data', true ), true, 512, JSON_THROW_ON_ERROR );
				} catch ( JsonException $e ) {
					$data = null;
				}

				if ( is_array( $data ) ) {
					$this->collect_widgets( $data, $found );
				}
			},
			true
		);

		$results = [];

		foreach ( $found as $provider => $surfaces ) {
			foreach ( array_keys( $surfaces ) as $surface ) {
				$results[] = $this->build_result( $provider, $surface, DetectionResult::CONFIDENCE_MEDIUM );
			}
		}

		return $results;
	}

	/**
	 * Inspect Elementor elements recursively.
	 *
	 * @param array $elements Elementor elements.
	 * @param array $found    Detected surfaces by provider.
	 *
	 * @return void
	 */
	private function collect_widgets( array $elements, array &$found ): void {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( 'eael-login-register' === ( $element['widgetType'] ?? '' ) ) {
				$this->collect_protection( (array) ( $element['settings'] ?? [] ), $found );
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$this->collect_widgets( $element['elements'], $found );
			}
		}
	}

	/**
	 * Match enabled widget protection to the hCaptcha form surfaces.
	 *
	 * @param array $settings Widget settings.
	 * @param array $found    Detected surfaces by provider.
	 *
	 * @return void
	 */
	private function collect_protection( array $settings, array &$found ): void {
		$this->collect_recaptcha( $settings, $found );
		$this->collect_turnstile( $settings, $found );
	}

	/**
	 * Inspect the widget's reCAPTCHA settings.
	 *
	 * @param array $settings Widget settings.
	 * @param array $found    Detected surfaces by provider.
	 *
	 * @return void
	 */
	private function collect_recaptcha( array $settings, array &$found ): void {
		if ( 'yes' !== ( $settings['enable_login_register_recaptcha'] ?? 'yes' ) ) {
			return;
		}

		$version = $settings['login_register_recaptcha_version'] ?? 'v2';
		$key     = 'v3' === $version ? 'eael_recaptcha_sitekey_v3' : 'eael_recaptcha_sitekey';

		if ( ! get_option( $key ) ) {
			return;
		}

		if ( $this->has_login_form( $settings ) && $this->is_recaptcha_enabled( $settings, $version, 'login' ) ) {
			$found['recaptcha']['essential_addons_login'] = true;
		}

		if ( $this->has_registration_form( $settings ) && $this->is_recaptcha_enabled( $settings, $version, 'register' ) ) {
			$found['recaptcha']['essential_addons_register'] = true;
		}

		if ( $this->has_lost_password_form( $settings )
			&& $this->is_recaptcha_enabled( $settings, $version, 'lostpassword' ) ) {
			$found['recaptcha']['essential_addons_lost_pass'] = true;
		}
	}

	/**
	 * Check the form's reCAPTCHA switch.
	 *
	 * @param array  $settings Widget settings.
	 * @param string $version  reCAPTCHA version.
	 * @param string $form     Widget form.
	 * @return bool
	 */
	private function is_recaptcha_enabled( array $settings, string $version, string $form ): bool {
		return 'v3' === $version || 'yes' === ( $settings[ 'enable_' . $form . '_recaptcha' ] ?? '' );
	}

	/**
	 * Inspect the widget's Turnstile settings.
	 *
	 * @param array $settings Widget settings.
	 * @param array $found    Detected surfaces by provider.
	 *
	 * @return void
	 */
	private function collect_turnstile( array $settings, array &$found ): void {
		if (
			'yes' === ( $settings['enable_cloudflare_turnstile'] ?? '' ) &&
			get_option( 'eael_cloudflare_turnstile_sitekey' ) &&
			get_option( 'eael_cloudflare_turnstile_secretkey' )
		) {
			if ( $this->has_login_form( $settings ) && 'yes' === ( $settings['enable_cloudflare_turnstile_on_login'] ?? '' ) ) {
				$found['turnstile']['essential_addons_login'] = true;
			}

			if ( $this->has_registration_form( $settings ) && 'yes' === ( $settings['enable_cloudflare_turnstile_on_register'] ?? '' ) ) {
				$found['turnstile']['essential_addons_register'] = true;
			}

			if ( $this->has_lost_password_form( $settings )
				&& 'yes' === ( $settings['enable_cloudflare_turnstile_on_lostpassword'] ?? '' ) ) {
				$found['turnstile']['essential_addons_lost_pass'] = true;
			}
		}
	}

	/**
	 * Match the login visibility rules of the Login / Register widget.
	 *
	 * @param array $settings Widget settings.
	 * @return bool
	 */
	private function has_login_form( array $settings ): bool {
		// When registration is disabled, the widget defaults its login link to "no".
		$login_link = $settings['show_login_link'] ?? ( get_option( 'users_can_register' ) ? 'yes' : 'no' );

		return 'login' === ( $settings['default_form_type'] ?? 'login' )
			|| 'yes' === $login_link
			|| 'yes' === ( $settings['show_login_link_lostpassword'] ?? 'yes' );
	}

	/**
	 * Match the registration visibility rules of the Login / Register widget.
	 *
	 * @param array $settings Widget settings.
	 * @return bool
	 */
	private function has_registration_form( array $settings ): bool {
		return get_option( 'users_can_register' ) &&
			( 'register' === ( $settings['default_form_type'] ?? 'login' ) || 'yes' === ( $settings['show_register_link'] ?? 'yes' ) );
	}

	/**
	 * Check whether the widget can display its own recovery form.
	 *
	 * @param array $settings Widget settings.
	 * @return bool
	 */
	private function has_lost_password_form( array $settings ): bool {
		return 'lostpassword' === ( $settings['default_form_type'] ?? 'login' )
			|| ( 'yes' === ( $settings['show_lost_password'] ?? 'yes' )
				&& 'form' === ( $settings['lost_password_link_type'] ?? 'default' ) );
	}
}
