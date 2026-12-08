<?php
/**
 * Native CAPTCHA option coordination.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\NativeCaptcha;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\MigrationWizard\Detectors\AdvancedGoogleRecaptchaDetector;
use HCaptcha\MigrationWizard\Detectors\AdvancedNoCaptchaDetector;
use HCaptcha\MigrationWizard\Detectors\ClassifiedListingDetector;
use HCaptcha\MigrationWizard\Detectors\GoogleCaptchaProDetector;
use HCaptcha\MigrationWizard\Detectors\RecaptchaWooDetector;
use HCaptcha\MigrationWizard\Detectors\SimpleTurnstileDetector;
use HCaptcha\MigrationWizard\Detectors\TutorLMSDetector;
use HCaptcha\MigrationWizard\Detectors\WPForoDetector;
use HCaptcha\MigrationWizard\SurfaceMapping;
use JsonException;

/**
 * Mask native CAPTCHA switches on forms protected by hCaptcha.
 */
class OptionFilter {
	/**
	 * Native options whose value is a CAPTCHA site key or a form switch.
	 */
	private const SCALAR_OPTIONS = [
		'coblocks_google_recaptcha_site_key'    => [ 'coblocks_form' ],
		'themeisle_google_captcha_api_site_key' => [ 'otter_form' ],
		'uag_recaptcha_site_key_v2'             => [ 'spectra_form' ],
		'uag_recaptcha_site_key_v3'             => [ 'spectra_form' ],
		'__wpdm_recaptcha_loginform'            => [ 'download_manager_login' ],
		'__wpdm_recaptcha_regform'              => [ 'download_manager_register' ],
	];

	/**
	 * Register option filters without changing stored settings.
	 */
	public function __construct() {
		add_filter( 'option_wpcaptcha_options', [ $this, 'filter_advanced_google' ] );
		add_filter( 'option_c4wp_admin_options', [ $this, 'filter_advanced_nocaptcha' ] );
		add_filter( 'option_gglcptch_options', [ $this, 'filter_google_captcha' ] );
		add_filter( 'option_cwginstocksettings', [ $this, 'filter_back_in_stock' ] );
		add_filter( 'option_rtcl_misc_settings', [ $this, 'filter_classified_listing' ] );
		add_filter( 'option_edd_settings', [ $this, 'filter_edd' ] );
		add_filter( 'option_hf_settings', [ $this, 'filter_html_forms' ] );
		add_filter( 'option__fluentform_reCaptcha_details', [ $this, 'filter_fluent_captcha' ] );
		add_filter( 'option__fluentform_turnstile_details', [ $this, 'filter_fluent_captcha' ] );
		add_filter( 'option_tutor_option', [ $this, 'filter_tutor' ] );
		add_filter( 'option_wpforo_recaptcha', [ $this, 'filter_wpforo' ] );
		add_filter( 'option_awsm_jobs_enable_captcha', [ $this, 'filter_job_provider' ] );
		add_filter( 'option_awsm_jobs_enable_recaptcha', [ $this, 'filter_job_legacy_recaptcha' ] );
		add_filter( 'option_ivole_review_forms', [ $this, 'filter_review_forms' ] );
		add_filter( 'option_ivole_enable_captcha', [ $this, 'filter_review_legacy_captcha' ] );
		add_filter( 'option_ivole_qna_enable_captcha', [ $this, 'filter_qa_captcha' ] );
		add_filter( 'option_sdm_advanced_options', [ $this, 'filter_simple_download' ] );
		add_filter( 'option_password_protected_recaptcha', [ $this, 'filter_password_protected' ] );
		add_filter( 'option_give_settings', [ $this, 'filter_give' ] );
		add_filter( 'option_woocommerce_ppcp-recaptcha_settings', [ $this, 'filter_paypal_payments' ] );
		add_filter( 'option_wpsc-recaptcha-settings', [ $this, 'filter_supportcandy' ] );
		add_filter( 'option_wppb_manage_fields', [ $this, 'filter_profile_builder' ] );
		add_filter( 'option_fusion_options', [ $this, 'filter_avada' ] );
		add_filter( 'get_post_metadata', [ $this, 'filter_download_lock' ], 10, 5 );
		add_filter( 'fl_builder_node_settings', [ $this, 'filter_beaver_builder' ], 10, 2 );

		foreach ( self::SCALAR_OPTIONS as $option => $surfaces ) {
			add_filter(
				'option_' . $option,
				function ( $value ) use ( $surfaces ) {
					return $this->mask_toggle( $value, $surfaces, '' );
				}
			);
		}

		foreach ( SimpleTurnstileDetector::TOGGLE_MAP as $option => $surfaces ) {
			// Paying for an existing order is not protected by the WooCommerce checkout integration.
			if ( 'cfturnstile_woo_checkout_pay' === $option ) {
				continue;
			}

			add_filter(
				'option_' . $option,
				function ( $value ) use ( $surfaces ) {
					return $this->mask_toggle( $value, (array) $surfaces, '0' );
				}
			);
		}

		foreach ( RecaptchaWooDetector::SURFACE_MAP as $option => $surfaces ) {
			add_filter(
				'option_' . $option,
				function ( $value ) use ( $surfaces ) {
					return $this->mask_toggle( $value, (array) $surfaces, '0' );
				}
			);
		}
	}

	/**
	 * Mask Advanced Google reCAPTCHA form switches.
	 *
	 * @param mixed $options Native options.
	 * @return mixed
	 */
	public function filter_advanced_google( $options ) {
		return $this->mask_flags( $options, AdvancedGoogleRecaptchaDetector::SURFACE_MAP );
	}

	/**
	 * Mask Advanced noCaptcha form switches.
	 *
	 * @param mixed $options Native options.
	 * @return mixed
	 */
	public function filter_advanced_nocaptcha( $options ) {
		if (
			! isset( $options['enabled_forms'] ) ||
			! is_array( $options['enabled_forms'] ) ||
			! is_array( $options ) ||
			! $this->should_filter()
		) {
			return $options;
		}

		foreach ( AdvancedNoCaptchaDetector::SURFACE_MAP as $form => $surface ) {
			if ( $this->is_enabled( $surface ) ) {
				$options['enabled_forms'] = array_values( array_diff( $options['enabled_forms'], [ $form ] ) );
			}
		}

		return $options;
	}

	/**
	 * Mask BestWebSoft reCAPTCHA form switches, including Pro surfaces.
	 *
	 * @param mixed $options Native options.
	 * @return mixed
	 */
	public function filter_google_captcha( $options ) {
		return $this->mask_flags( $options, ( new GoogleCaptchaProDetector() )->get_surface_map() );
	}

	/**
	 * Disable both native providers on protected stock notification forms.
	 *
	 * @param mixed $options Native options.
	 * @return mixed
	 */
	public function filter_back_in_stock( $options ) {
		if ( ! is_array( $options ) || ! $this->should_filter() || ! $this->is_enabled( 'back_in_stock_form' ) ) {
			return $options;
		}

		$options['enable_recaptcha'] = 0;
		$options['enable_turnstile'] = 0;

		return $options;
	}

	/**
	 * Remove protected Classified Listing forms from native reCAPTCHA.
	 *
	 * @param mixed $options Native options.
	 * @return mixed
	 */
	public function filter_classified_listing( $options ) {
		if ( ! is_array( $options['recaptcha_forms'] ?? null ) || ! is_array( $options ) || ! $this->should_filter() ) {
			return $options;
		}

		foreach ( ClassifiedListingDetector::SURFACE_MAP as $form => $surface ) {
			if ( $this->is_enabled( $surface ) ) {
				$options['recaptcha_forms'] = array_values( array_diff( $options['recaptcha_forms'], [ $form ] ) );
			}
		}

		return $options;
	}

	/**
	 * Disable native EDD CAPTCHA only when every affected account form is protected.
	 *
	 * @param mixed $options Native options.
	 * @return mixed
	 */
	public function filter_edd( $options ) {
		if ( ! is_array( $options ) || ! $this->should_filter() ) {
			return $options;
		}

		$checkout_enabled = in_array( $options['recaptcha_checkout'] ?? '', [ 'always', 'guests' ], true );

		if ( $this->is_enabled( 'edd_checkout' ) ) {
			$options['recaptcha_checkout'] = '';
		}

		if ( ! $this->all_enabled( [ 'edd_register', 'edd_lost_password' ] ) || ( $checkout_enabled && ! $this->is_enabled( 'edd_checkout' ) ) ) {
			return $options;
		}

		$options['captcha_provider']     = '';
		$options['recaptcha_site_key']   = '';
		$options['recaptcha_secret_key'] = '';
		$options['turnstile_site_key']   = '';
		$options['turnstile_secret_key'] = '';

		return $options;
	}

	/**
	 * Disable global HTML Forms reCAPTCHA on protected forms.
	 *
	 * @param mixed $options Native options.
	 * @return mixed
	 */
	public function filter_html_forms( $options ) {
		if ( is_array( $options ) && $this->should_filter() && $this->is_enabled( 'html_forms_form' ) ) {
			$options['google_recaptcha'] = [];
		}

		return $options;
	}

	/**
	 * Prevent Fluent Forms from enqueuing another provider on protected forms.
	 *
	 * @param mixed $options Native provider settings.
	 * @return mixed
	 */
	public function filter_fluent_captcha( $options ) {
		return $this->mask_toggle( $options, [ 'fluent_form' ], [] );
	}

	/**
	 * Remove protected Tutor LMS locations from native reCAPTCHA.
	 *
	 * @param mixed $options Native options.
	 * @return mixed
	 */
	public function filter_tutor( $options ) {
		if ( ! is_array( $options['spam_protection_location'] ?? null ) || ! is_array( $options ) || ! $this->should_filter() ) {
			return $options;
		}

		foreach ( TutorLMSDetector::LOCATIONS as $location => $surfaces ) {
			if ( ! $this->all_enabled( $surfaces ) ) {
				continue;
			}

			unset( $options['spam_protection_location'][ $location ] );

			foreach ( $options['spam_protection_location'] as $key => $value ) {
				if ( $location === $value ) {
					unset( $options['spam_protection_location'][ $key ] );
				}
			}
		}

		return $options;
	}

	/**
	 * Mask wpForo reCAPTCHA on protected forum forms.
	 *
	 * @param mixed $options Native options.
	 * @return mixed
	 */
	public function filter_wpforo( $options ) {
		return $this->mask_flags( $options, WPForoDetector::SURFACE_MAP );
	}

	/**
	 * Disable the WP Job Openings provider on protected application forms.
	 *
	 * @param mixed $provider Native provider.
	 * @return mixed
	 */
	public function filter_job_provider( $provider ) {
		return $this->mask_toggle( $provider, [ 'wp_job_openings_form' ], 'none' );
	}

	/**
	 * Disable the legacy WP Job Openings reCAPTCHA switch.
	 *
	 * @param mixed $enabled Native switch.
	 * @return mixed
	 */
	public function filter_job_legacy_recaptcha( $enabled ) {
		return $this->mask_toggle( $enabled, [ 'wp_job_openings_form' ], 'disable' );
	}

	/**
	 * Mask the native provider on the protected review form.
	 *
	 * @param mixed $forms Review form settings.
	 * @return mixed
	 */
	public function filter_review_forms( $forms ) {
		if ( ! is_array( $forms ) || ! $this->should_filter() || ! $this->is_enabled( 'customer_reviews_review' ) ) {
			return $forms;
		}

		if ( isset( $forms[0]['captcha'] ) && is_array( $forms[0]['captcha'] ) ) {
			$forms[0]['captcha']['type'] = '';
		}

		return $forms;
	}

	/**
	 * Mask legacy CAPTCHA on the protected review form.
	 *
	 * @param mixed $enabled Native switch.
	 * @return mixed
	 */
	public function filter_review_legacy_captcha( $enabled ) {
		return $this->mask_toggle( $enabled, [ 'customer_reviews_review' ], 'no' );
	}

	/**
	 * Mask reCAPTCHA on the protected Q&A form.
	 *
	 * @param mixed $enabled Native switch.
	 * @return mixed
	 */
	public function filter_qa_captcha( $enabled ) {
		return $this->mask_toggle( $enabled, [ 'customer_reviews_qa' ], 'no' );
	}

	/**
	 * Disable both native reCAPTCHA versions for protected downloads.
	 *
	 * @param mixed $options Native settings.
	 * @return mixed
	 */
	public function filter_simple_download( $options ) {
		if ( ! is_array( $options ) || ! $this->should_filter() || ! $this->is_enabled( 'simple_download_form' ) ) {
			return $options;
		}

		$options['recaptcha_enable']    = 'off';
		$options['recaptcha_v3_enable'] = 'off';

		return $options;
	}

	/**
	 * Disable Password Protected's native reCAPTCHA on its protected form.
	 *
	 * @param mixed $options Native settings.
	 * @return mixed
	 */
	public function filter_password_protected( $options ) {
		if ( is_array( $options ) && $this->should_filter() && $this->is_enabled( 'password_protected_form' ) ) {
			$options['enable'] = false;
		}

		return $options;
	}

	/**
	 * Disable GiveWP reCAPTCHA for protected donor dashboard access.
	 *
	 * @param mixed $options Native settings.
	 * @return mixed
	 */
	public function filter_give( $options ) {
		if ( is_array( $options ) && $this->should_filter() && $this->is_enabled( 'give_wp_donor_dashboard' ) ) {
			$options['enable_recaptcha'] = 'disabled';
		}

		return $options;
	}

	/**
	 * Disable PayPal Payments reCAPTCHA on protected payment buttons.
	 *
	 * @param mixed $options Native settings.
	 * @return mixed
	 */
	public function filter_paypal_payments( $options ) {
		if ( is_array( $options ) && $this->should_filter() && $this->is_enabled( 'paypal_payments_button' ) ) {
			$options['enabled'] = 'no';
		}

		return $options;
	}

	/**
	 * Disable SupportCandy's shared provider when all portal forms are protected.
	 *
	 * @param mixed $options Native settings.
	 * @return mixed
	 */
	public function filter_supportcandy( $options ) {
		$surfaces = [ 'supportcandy_form', 'supportcandy_login', 'supportcandy_register', 'supportcandy_profile', 'supportcandy_upload' ];

		if ( is_array( $options ) && $this->should_filter() && $this->all_enabled( $surfaces ) ) {
			$options['captcha-provider'] = '';
		}

		return $options;
	}

	/**
	 * Remove protected Profile Builder locations from saved CAPTCHA fields at runtime.
	 *
	 * @param mixed $fields Saved Profile Builder fields.
	 * @return mixed
	 */
	public function filter_profile_builder( $fields ) {
		if ( ! is_array( $fields ) || ! $this->should_filter() ) {
			return $fields;
		}

		$locations = [
			'pb_login'                    => 'profile_builder_login',
			'pb_register'                 => 'profile_builder_register',
			'pb_recover_password'         => 'profile_builder_lost_pass',
			'default_wp_login'            => 'wp_login',
			'default_wp_register'         => 'wp_register',
			'default_wp_recover_password' => 'wp_lost_password',
			'default_wp_comments'         => 'wp_comment',
		];

		foreach ( $fields as $index => $field ) {
			$fields[ $index ] = $this->mask_profile_field( $field, $locations );
		}

		return $fields;
	}

	/**
	 * Mask protected locations in one Profile Builder CAPTCHA field.
	 *
	 * @param mixed $field     Field settings.
	 * @param array $locations Form locations and surfaces.
	 * @return mixed
	 */
	private function mask_profile_field( $field, array $locations ) {
		if ( ! is_array( $field ) || ! in_array( $field['field'] ?? '', [ 'reCAPTCHA', 'Turnstile' ], true ) ) {
			return $field;
		}

		$prefix = 'Turnstile' === $field['field'] ? 'turnstile' : 'captcha';

		foreach ( [ $prefix . '-pb-forms', $prefix . '-wp-forms' ] as $option ) {
			if ( ! is_string( $field[ $option ] ?? null ) ) {
				continue;
			}

			foreach ( $locations as $form => $surface ) {
				if ( $this->is_enabled( $surface ) ) {
					$field[ $option ] = str_replace( $form, '', $field[ $option ] );
				}
			}
		}

		return $field;
	}

	/**
	 * Disable Avada login and comment reCAPTCHA for protected forms.
	 *
	 * @param mixed $options Fusion theme settings.
	 * @return mixed
	 */
	public function filter_avada( $options ) {
		if ( ! is_array( $options ) || ! $this->should_filter() ) {
			return $options;
		}

		if ( $this->all_enabled( [ 'avada_login', 'avada_lost_password', 'avada_register' ] ) ) {
			$options['recaptcha_login_form'] = 0;
		}

		if ( $this->is_enabled( 'wp_comment' ) ) {
			$options['recaptcha_comment_form'] = 0;
		}

		return $options;
	}

	/**
	 * Disable Download Manager's package CAPTCHA lock when downloads use hCaptcha.
	 *
	 * @param mixed  $value     Short-circuited metadata value.
	 * @param int    $object_id Package ID.
	 * @param string $meta_key  Meta key.
	 * @param bool   $single    Whether one value is requested.
	 * @param string $meta_type Metadata type.
	 *
	 * @return mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function filter_download_lock( $value, int $object_id, string $meta_key, bool $single, string $meta_type ) {
		if (
			'__wpdm_captcha_lock' !== $meta_key ||
			( defined( 'REST_REQUEST' ) && REST_REQUEST ) ||
			! $this->should_filter() ||
			! $this->is_enabled( 'download_manager_button' )
		) {
			return $value;
		}

		return $single ? '' : [];
	}

	/**
	 * Disable reCAPTCHA on protected Beaver Builder form modules at runtime.
	 *
	 * @param mixed $settings Module settings.
	 * @param mixed $node     Module node.
	 * @return mixed
	 */
	public function filter_beaver_builder( $settings, $node ) {
		if ( ! is_object( $node ) || ! is_object( $settings ) || ! $this->should_filter() ) {
			return $settings;
		}

		$surfaces = [
			'contact-form'   => 'beaver_builder_contact',
			'subscribe-form' => 'beaver_builder_subscribe',
		];
		$type     = $settings->type ?? '';

		if ( ! isset( $surfaces[ $type ] ) || ! $this->is_enabled( $surfaces[ $type ] ) ) {
			return $settings;
		}

		$settings                       = clone $settings;
		$settings->recaptcha_site_key   = '';
		$settings->recaptcha_secret_key = '';
		$settings->recaptcha_toggle     = 'hide';
		$settings->show_recaptcha       = 'hide';

		return $settings;
	}

	/**
	 * Mask flags in a native plugin's option array.
	 *
	 * @param mixed $options Native options.
	 * @param array $map     Option key to surface mapping.
	 * @return mixed
	 */
	private function mask_flags( $options, array $map ) {
		if ( ! is_array( $options ) || ! $this->should_filter() ) {
			return $options;
		}

		foreach ( $map as $key => $surfaces ) {
			if ( array_key_exists( $key, $options ) && $this->all_enabled( (array) $surfaces ) ) {
				$options[ $key ] = 0;
			}
		}

		return $options;
	}

	/**
	 * Mask one native plugin switch.
	 *
	 * @param mixed $value    Original switch value.
	 * @param array $surfaces Protected surfaces.
	 * @param mixed $disabled Disabled value expected by the native plugin.
	 * @return mixed
	 */
	private function mask_toggle( $value, array $surfaces, $disabled ) {
		return $this->should_filter() && $this->all_enabled( $surfaces ) ? $disabled : $value;
	}

	/**
	 * Check that every form selected by a shared switch is protected.
	 *
	 * @param array $surfaces Surface identifiers.
	 * @return bool
	 */
	private function all_enabled( array $surfaces ): bool {
		foreach ( $surfaces as $surface ) {
			if ( ! $this->is_enabled( $surface ) ) {
				return false;
			}
		}

		return (bool) $surfaces;
	}

	/**
	 * Check whether hCaptcha protects a surface.
	 *
	 * @param string $surface Surface identifier.
	 * @return bool
	 */
	private function is_enabled( string $surface ): bool {
		$mapping  = SurfaceMapping::get( $surface );
		$settings = hcaptcha()->settings();

		if ( ! $mapping || ! $settings || ! $settings->is( $mapping[0], $mapping[1] ) ) {
			return false;
		}

		// Before the login threshold, hCaptcha does not protect every attempt.
		if ( 'login' === $mapping[1] && 0 < (int) $settings->get( 'login_limit' ) ) {
			return false;
		}

		if ( ! is_admin() || ! wp_doing_ajax() ) {
			return true;
		}

		return HCaptcha::get_status_source( $mapping[0] ) === $this->get_ajax_widget_source();
	}

	/**
	 * Get the signed hCaptcha widget's source for an AJAX submission.
	 *
	 * @return array
	 */
	private function get_ajax_widget_source(): array {
		$value = $this->get_ajax_widget_id_value();

		if ( ! HCaptcha::is_valid_widget_id_value( $value ) ) {
			return [];
		}

		try {
			$id = json_decode(
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The signed widget ID uses base64 to encode its source.
				base64_decode( explode( '-', $value, 2 )[0], true ) ?: '',
				true,
				512,
				JSON_THROW_ON_ERROR
			);
		} catch ( JsonException $e ) {
			$id = null;
		}

		return is_array( $id ) && is_array( $id['source'] ?? null ) ? $id['source'] : [];
	}

	/**
	 * Read the widget ID from a direct or serialized AJAX form submission.
	 *
	 * @return mixed
	 */
	private function get_ajax_widget_id_value() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only routing check; the caller validates the signature.
		if ( isset( $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preserve the signed value for validation.
			return wp_unslash( $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only routing check; the caller validates the signature.
		$data = isset( $_POST['data'] ) ? wp_unslash( $_POST['data'] ) : null;

		if ( ! is_string( $data ) ) {
			return null;
		}

		parse_str( $data, $fields );

		return $fields[ HCaptcha::HCAPTCHA_WIDGET_ID ] ?? null;
	}

	/**
	 * Preserve native settings on admin screens.
	 *
	 * @return bool
	 */
	private function should_filter(): bool {
		if ( ! is_admin() ) {
			return true;
		}

		return wp_doing_ajax() && HCaptcha::is_valid_widget_id_value( $this->get_ajax_widget_id_value() );
	}
}
