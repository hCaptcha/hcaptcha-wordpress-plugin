<?php
/**
 * Native CAPTCHA option coordination.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\NativeCaptcha;

use HCaptcha\DownloadManager\Login;
use HCaptcha\DownloadManager\Register;
use HCaptcha\EasyDigitalDownloads;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use HCaptcha\MigrationWizard\Detectors\AdvancedGoogleRecaptchaDetector;
use HCaptcha\MigrationWizard\Detectors\AdvancedNoCaptchaDetector;
use HCaptcha\MigrationWizard\Detectors\ClassifiedListingDetector;
use HCaptcha\MigrationWizard\Detectors\GoogleCaptchaProDetector;
use HCaptcha\MigrationWizard\Detectors\RecaptchaWooDetector;
use HCaptcha\MigrationWizard\Detectors\SimpleTurnstileDetector;
use HCaptcha\MigrationWizard\Detectors\TutorLMSDetector;
use HCaptcha\MigrationWizard\Detectors\WPForoDetector;
use HCaptcha\MigrationWizard\SurfaceMapping;
use HCaptcha\WC\Checkout;
use HCaptcha\WC\OrderPay;
use HCaptcha\WooCommercePayPalPayments\Button;
use HCaptcha\WP\Comment;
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
		// Download Manager checks these on every WordPress login and registration, not only its own forms.
		'__wpdm_recaptcha_loginform'            => [ 'download_manager_login', 'wp_login' ],
		'__wpdm_recaptcha_regform'              => [ 'download_manager_register', 'wp_register' ],
	];

	/**
	 * WordPress forms that hCaptcha verifies only on wp-login.php.
	 */
	private const WP_LOGIN_FORMS = [ 'login', 'register', 'lost_pass' ];

	/**
	 * Integrations that verify account forms only in the handlers of their own plugins.
	 */
	private const OWN_HANDLER_STATUSES = [ 'woocommerce_status', 'wpforo_status' ];

	/**
	 * Whether the filters of every instance are bypassed to read a stored value.
	 *
	 * @var bool
	 */
	private static bool $reading_raw = false;

	/**
	 * Whether Download Manager is rendering its own login form.
	 *
	 * @var bool
	 */
	private bool $download_manager_login_form = false;

	/**
	 * Whether Download Manager is rendering its own registration form.
	 *
	 * @var bool
	 */
	private bool $download_manager_register_form = false;

	/**
	 * Register option filters without changing stored settings.
	 */
	public function __construct() {
		$this->filter_option( 'wpcaptcha_options', [ $this, 'filter_advanced_google' ] );
		$this->filter_option( 'c4wp_admin_options', [ $this, 'filter_advanced_nocaptcha' ] );
		if ( is_multisite() ) {
			add_filter( 'site_option_c4wp_admin_options', [ $this, 'filter_advanced_nocaptcha' ] );
			add_filter( 'pre_update_site_option_c4wp_admin_options', [ $this, 'restore_masked_option' ], PHP_INT_MAX, 3 );
		}
		$this->filter_option( 'gglcptch_options', [ $this, 'filter_google_captcha' ] );
		$this->filter_option( 'cwginstocksettings', [ $this, 'filter_back_in_stock' ] );
		$this->filter_option( 'rtcl_misc_settings', [ $this, 'filter_classified_listing' ] );
		$this->filter_option( 'edd_settings', [ $this, 'filter_edd' ] );
		$this->filter_option( 'hf_settings', [ $this, 'filter_html_forms' ] );
		$this->filter_option( '_fluentform_reCaptcha_details', [ $this, 'filter_fluent_captcha' ] );
		$this->filter_option( '_fluentform_turnstile_details', [ $this, 'filter_fluent_captcha' ] );
		$this->filter_option( 'tutor_option', [ $this, 'filter_tutor' ] );
		// wpForo keeps the options it read in a file cache, so they are masked only after that.
		add_filter( 'wpforo_get_option', [ $this, 'filter_wpforo' ], PHP_INT_MIN, 2 );
		add_filter( 'pre_update_option_wpforo_recaptcha', [ $this, 'restore_wpforo' ], PHP_INT_MAX, 2 );
		$this->filter_option( 'awsm_jobs_enable_captcha', [ $this, 'filter_job_provider' ] );
		$this->filter_option( 'awsm_jobs_enable_recaptcha', [ $this, 'filter_job_legacy_recaptcha' ] );
		$this->filter_option( 'ivole_review_forms', [ $this, 'filter_review_forms' ] );
		$this->filter_option( 'ivole_enable_captcha', [ $this, 'filter_review_legacy_captcha' ] );
		$this->filter_option( 'ivole_qna_captcha_type', [ $this, 'filter_qa_captcha_type' ] );
		$this->filter_option( 'ivole_qna_enable_captcha', [ $this, 'filter_qa_captcha' ] );
		$this->filter_option( 'sdm_advanced_options', [ $this, 'filter_simple_download' ] );
		$this->filter_option( 'password_protected_recaptcha', [ $this, 'filter_password_protected' ] );
		$this->filter_option( 'woocommerce_ppcp-recaptcha_settings', [ $this, 'filter_paypal_payments' ] );
		$this->filter_option( 'wpsc-recaptcha-settings', [ $this, 'filter_supportcandy' ] );
		$this->filter_option( 'wppb_manage_fields', [ $this, 'filter_profile_builder' ] );
		$this->filter_option( 'fusion_options', [ $this, 'filter_avada' ] );
		add_filter( 'get_post_metadata', [ $this, 'filter_download_lock' ], 10, 5 );
		add_filter( 'fl_builder_node_settings', [ $this, 'filter_beaver_builder' ], 10, 2 );

		foreach ( self::SCALAR_OPTIONS as $option => $surfaces ) {
			$this->filter_option(
				$option,
				function ( $value ) use ( $surfaces ) {
					return $this->mask_toggle( $value, $surfaces, '' );
				}
			);
		}

		// Download Manager invokes core form hooks inside its own templates. Its
		// filters let us suppress only the native challenge on the protected form.
		add_action( 'wpdm_login_form', [ $this, 'begin_download_manager_login_form' ], PHP_INT_MAX );
		add_action( 'login_form', [ $this, 'end_download_manager_login_form' ], PHP_INT_MAX );
		add_filter( 'signin_form_captcha', [ $this, 'filter_download_manager_login_captcha' ] );
		add_action( 'wpdm_register_form', [ $this, 'begin_download_manager_register_form' ], PHP_INT_MAX );
		add_action( 'register_form', [ $this, 'end_download_manager_register_form' ], PHP_INT_MAX );
		add_filter( 'signup_form_captcha', [ $this, 'filter_download_manager_register_captcha' ] );

		foreach ( SimpleTurnstileDetector::TOGGLE_MAP as $option => $surfaces ) {
			$this->filter_option(
				$option,
				function ( $value ) use ( $surfaces ) {
					return $this->mask_toggle( $value, (array) $surfaces, '0' );
				}
			);
		}

		add_action( 'login_init', [ $this, 'remove_turnstile_login_hooks' ] );

		if ( $this->should_filter() && $this->is_enabled( 'wp_login' ) ) {
			remove_filter( 'login_form_middle', 'cfturnstile_wp_login_form_field', 20 );
		}

		add_action( 'init', [ $this, 'remove_turnstile_order_pay_hooks' ] );

		foreach ( RecaptchaWooDetector::SURFACE_MAP as $option => $surfaces ) {
			$this->filter_option(
				$option,
				function ( $value ) use ( $surfaces ) {
					return $this->mask_toggle( $value, (array) $surfaces, '0' );
				}
			);
		}
	}

	/**
	 * Mask reads of a native option and keep the stored value if the masked one is saved back.
	 *
	 * @param string   $option   Option name.
	 * @param callable $callback Option filter.
	 *
	 * @return void
	 */
	private function filter_option( string $option, callable $callback ): void {
		add_filter( 'option_' . $option, $callback );
		add_filter( 'pre_update_option_' . $option, [ $this, 'restore_masked_option' ], PHP_INT_MAX, 3 );
	}

	/**
	 * Keep the stored native settings when code saves back the masked values it read.
	 *
	 * Native plugins update their options with the values they read, for example after
	 * their own update. Masked switches would then be turned off for good.
	 *
	 * @param mixed  $value     New option value.
	 * @param mixed  $old_value Option value read in this request, masked.
	 * @param string $option    Option name.
	 *
	 * @return mixed
	 */
	public function restore_masked_option( $value, $old_value, string $option ) {
		self::$reading_raw = true;

		try {
			$raw = 0 === strpos( current_filter(), 'pre_update_site_option_' ) ? get_site_option( $option ) : get_option( $option );
		} finally {
			self::$reading_raw = false;
		}

		return $this->restore_masked_value( $value, $old_value, $raw );
	}

	/**
	 * Restore only masked leaves while keeping deliberate sibling edits.
	 *
	 * @param mixed $value  New value being saved.
	 * @param mixed $masked Value the native plugin read.
	 * @param mixed $raw    Stored value before masking.
	 * @return mixed
	 */
	private function restore_masked_value( $value, $masked, $raw ) {
		if ( $this->is_same_value( $masked, $raw ) ) {
			return $value;
		}

		if ( $this->is_same_value( $value, $masked ) ) {
			return $raw;
		}

		if ( ! is_array( $value ) || ! is_array( $masked ) || ! is_array( $raw ) ) {
			return $value;
		}

		foreach ( $masked as $key => $member ) {
			if ( array_key_exists( $key, $raw ) && array_key_exists( $key, $value ) ) {
				$value[ $key ] = $this->restore_masked_value( $value[ $key ], $member, $raw[ $key ] );
			}
		}

		return $value;
	}

	/**
	 * Compare option values, treating scalars by their string form.
	 *
	 * @param mixed $first  First value.
	 * @param mixed $second Second value.
	 *
	 * @return bool
	 */
	private function is_same_value( $first, $second ): bool {
		if ( is_scalar( $first ) && is_scalar( $second ) ) {
			return (string) $first === (string) $second;
		}

		return $first === $second;
	}

	/** Check the order verifier after integration modules have loaded. */
	public function remove_turnstile_order_pay_hooks(): void {
		if ( $this->should_filter() && $this->is_enabled( 'wc_order_pay' ) ) {
			remove_action( 'woocommerce_pay_order_before_submit', 'cfturnstile_field_checkout' );
			remove_action( 'woocommerce_before_pay_action', 'cfturnstile_woo_checkout_pay_check' );
		}
	}

	/** Remove Turnstile callbacks registered before the option filters were installed. */
	public function remove_turnstile_login_hooks(): void {
		if ( $this->is_enabled( 'wp_login' ) ) {
			remove_action( 'login_form', 'cfturnstile_field_login' );
			remove_filter( 'authenticate', 'cfturnstile_wp_login_check', 21 );
		}

		if ( $this->is_enabled( 'wp_register' ) ) {
			remove_action( 'register_form', 'cfturnstile_field_register' );
			remove_filter( 'registration_errors', 'cfturnstile_wp_register_check' );
		}

		if ( $this->is_enabled( 'wp_lost_password' ) ) {
			remove_action( 'lostpassword_form', 'cfturnstile_field_reset' );
			remove_action( 'lostpassword_post', 'cfturnstile_wp_reset_check' );
		}
	}

	/**
	 * Mask Advanced Google reCAPTCHA form switches.
	 *
	 * @param mixed $options Native options.
	 * @return mixed
	 */
	public function filter_advanced_google( $options ) {
		return $this->mask_flags( $options, AdvancedGoogleRecaptchaDetector::get_surface_map() );
	}

	/**
	 * Mask Advanced noCaptcha form switches.
	 *
	 * @param mixed $options Native options.
	 * @return mixed
	 */
	public function filter_advanced_nocaptcha( $options ) {
		if ( ! is_array( $options ) || ! $this->should_filter() ) {
			return $options;
		}

		foreach ( $options as $key => $forms ) {
			if ( ! is_array( $forms ) || 0 !== strpos( (string) $key, 'enabled_forms' ) ) {
				continue;
			}

			foreach ( AdvancedNoCaptchaDetector::SURFACE_MAP as $form => $surface ) {
				if ( in_array( $form, $forms, true ) && $this->is_enabled( $surface ) ) {
					$options[ $key ] = array_values( array_diff( $options[ $key ], [ $form ] ) );
				}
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
	 * @param mixed        $options Native options.
	 * @param string|mixed $option  Option name.
	 * @return mixed
	 */
	public function filter_wpforo( $options, $option = '' ) {
		if ( 'wpforo_recaptcha' !== $option || ! is_array( $options ) ) {
			return $options;
		}

		$stored = (array) get_option( 'wpforo_recaptcha', [] );
		$stored = array_map( 'boolval', array_intersect_key( $stored, WPForoDetector::SURFACE_MAP ) );
		$cached = array_map( 'boolval', array_intersect_key( $options, $stored ) );

		// hCaptcha 5.6.0 masked the stored option, so the file cache can still hold the masked switches.
		if ( array_diff_assoc( $stored, $cached ) ) {
			$options = array_merge( $options, $stored );

			add_action( 'wpforo_after_init_base_classes', [ $this, 'clean_wpforo_cache' ] );
		}

		return $this->mask_flags( $options, WPForoDetector::SURFACE_MAP, false );
	}

	/**
	 * Remove cached wpForo options, so that wpForo reads the stored ones in the next request.
	 *
	 * @return void
	 */
	public function clean_wpforo_cache(): void {
		$wpforo = function_exists( 'WPF' ) ? WPF() : null;
		$folder = $wpforo->folders['cache']['dir'] ?? '';
		$cache  = $wpforo->cache ?? null;

		if ( $folder && is_callable( [ $cache, 'clean_files' ] ) ) {
			$cache->clean_files( $folder . '/item/option' );
		}
	}

	/**
	 * Keep the stored wpForo switches when code saves back the masked ones it read.
	 *
	 * @param mixed $value     New option value.
	 * @param mixed $old_value Stored option value.
	 * @return mixed
	 */
	public function restore_wpforo( $value, $old_value ) {
		$masked = $this->mask_flags( $old_value, WPForoDetector::SURFACE_MAP, false );

		return $this->restore_masked_value( $value, $masked, $old_value );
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
	 * Mask the CAPTCHA of any provider on the protected Q&A form.
	 *
	 * @param mixed $type Native CAPTCHA type.
	 * @return mixed
	 */
	public function filter_qa_captcha_type( $type ) {
		return $this->mask_toggle( $type, [ 'customer_reviews_qa' ], '' );
	}

	/**
	 * Mask reCAPTCHA on the protected Q&A form in versions without the CAPTCHA type.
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
	 * Disable PayPal Payments reCAPTCHA on protected payment buttons.
	 *
	 * @param mixed $options Native settings.
	 * @return mixed
	 */
	public function filter_paypal_payments( $options ) {
		$button = hcaptcha()->get( Button::class );

		return $button instanceof Button && $this->should_filter() ? $button->disable_recaptcha( $options ) : $options;
	}

	/**
	 * Disable SupportCandy's shared provider when all portal forms are protected.
	 *
	 * @param mixed $options Native settings.
	 * @return mixed
	 */
	public function filter_supportcandy( $options ) {
		$surfaces = [ 'supportcandy_form', 'supportcandy_login', 'supportcandy_register', 'supportcandy_profile' ];

		// SupportCandy validates file uploads only with reCAPTCHA v3. Match the
		// migration wizard's surface list before hiding its shared provider.
		if ( is_array( $options ) && 'google-recaptcha' === ( $options['captcha-provider'] ?? '' ) && 3 === (int) ( $options['recaptcha-version'] ?? 0 ) ) {
			$surfaces[] = 'supportcandy_upload';
		}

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
	 * @param mixed        $value     Short-circuited metadata value.
	 * @param int          $object_id Package ID.
	 * @param string|mixed $meta_key  Meta key.
	 * @param bool|mixed   $single    Whether one value is requested.
	 * @param string       $meta_type Metadata type.
	 *
	 * @return mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function filter_download_lock( $value, int $object_id, $meta_key, $single, string $meta_type ) {
		$meta_key = (string) $meta_key;
		$single   = (bool) $single;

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
	 * @param mixed    $options  Native options.
	 * @param array    $map      Option key to surface mapping.
	 * @param int|bool $disabled Disabled value expected by the native plugin.
	 * @return mixed
	 */
	private function mask_flags( $options, array $map, $disabled = 0 ) {
		if ( ! is_array( $options ) || ! $this->should_filter() ) {
			return $options;
		}

		foreach ( $map as $key => $surfaces ) {
			if ( array_key_exists( $key, $options ) && $this->all_enabled( (array) $surfaces ) ) {
				$options[ $key ] = $disabled;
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

	/** Mark the next core login hook as part of Download Manager's form. */
	public function begin_download_manager_login_form(): void {
		$this->download_manager_login_form = true;
	}

	/** Clear the Download Manager login form marker after native hooks run. */
	public function end_download_manager_login_form(): void {
		$this->download_manager_login_form = false;
	}

	/** Mark the next core registration hook as part of Download Manager's form. */
	public function begin_download_manager_register_form(): void {
		$this->download_manager_register_form = true;
	}

	/** Clear the Download Manager registration marker after native hooks run. */
	public function end_download_manager_register_form(): void {
		$this->download_manager_register_form = false;
	}

	/**
	 * Disable Download Manager's native login challenge only where hCaptcha verifies.
	 *
	 * @param mixed $enabled Native CAPTCHA setting.
	 * @return mixed
	 */
	public function filter_download_manager_login_captcha( $enabled ) {
		if ( ! $this->should_filter() ) {
			return $enabled;
		}

		if ( $this->is_wp_login_page() ) {
			return $this->is_enabled( 'wp_login' ) ? false : $enabled;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read-only form routing; the hCaptcha verifier checks this submission.
		$dm_request = isset( $_POST['wpdm_login'] );

		return ( ( $this->download_manager_login_form && doing_action( 'login_form' ) ) || $dm_request ) && $this->is_enabled( 'download_manager_login' ) ? false : $enabled;
	}

	/**
	 * Disable Download Manager's native registration challenge only where hCaptcha verifies.
	 *
	 * @param mixed $enabled Native CAPTCHA setting.
	 * @return mixed
	 */
	public function filter_download_manager_register_captcha( $enabled ) {
		if ( ! $this->should_filter() ) {
			return $enabled;
		}

		if ( $this->is_wp_login_page() ) {
			return $this->is_enabled( 'wp_register' ) ? false : $enabled;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read-only form routing; the hCaptcha verifier checks this submission.
		$dm_request = isset( $_POST['wpdm_reg'] );

		return ( ( $this->download_manager_register_form && doing_action( 'register_form' ) ) || $dm_request ) && $this->is_enabled( 'download_manager_register' ) ? false : $enabled;
	}

	/**
	 * Let an integration keep the native CAPTCHA of a form that hCaptcha does not verify in this request.
	 *
	 * @param array $surfaces Protected surfaces controlled by the native switch.
	 * @return bool
	 */
	private function should_mask( array $surfaces ): bool {
		/**
		 * Filters whether a native CAPTCHA setting is masked in this read.
		 *
		 * @param bool     $mask     Whether to mask the native setting.
		 * @param string[] $surfaces Protected surfaces controlled by the setting.
		 */
		return (bool) apply_filters( 'hcap_mask_native_captcha', true, $surfaces );
	}

	/**
	 * Check that every form selected by a shared switch is protected.
	 *
	 * @param array $surfaces Surface identifiers.
	 * @return bool
	 */
	private function all_enabled( array $surfaces ): bool {
		foreach ( $surfaces as $surface ) {
			if ( ! $this->has_protection( $surface ) ) {
				return false;
			}
		}

		return $surfaces && $this->should_mask( $surfaces );
	}

	/**
	 * Check whether hCaptcha protects a surface.
	 *
	 * @param string $surface Surface identifier.
	 * @return bool
	 */
	private function is_enabled( string $surface ): bool {
		return $this->all_enabled( [ $surface ] );
	}

	/**
	 * Check the integration and request before consulting the shared mask filter.
	 *
	 * @param string $surface Surface identifier.
	 * @return bool
	 */
	private function has_protection( string $surface ): bool {
		// Cron and WP-CLI read and save native settings; they do not render or check CAPTCHA.
		if ( self::$reading_raw || Request::is_cli() || wp_doing_cron() ) {
			return false;
		}

		$mapping  = SurfaceMapping::get( $surface );
		$settings = hcaptcha()->settings();

		if ( ! $mapping || ! $settings || ! $settings->is( $mapping[0], $mapping[1] ) ) {
			return false;
		}

		if ( ! $this->has_verifier( $surface ) ) {
			return false;
		}

		if ( in_array( $mapping[1], self::WP_LOGIN_FORMS, true ) && ! $this->is_account_form_verified( $mapping[0], $mapping[1] ) ) {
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
	 * Check that hCaptcha verifies a login, registration or lost password form sent to the requested page.
	 *
	 * @param string $status Status option of the integration.
	 * @param string $form   Form name in the status option.
	 *
	 * @return bool
	 */
	private function is_account_form_verified( string $status, string $form ): bool {
		// Native login, registration and lost password switches cover every form that uses
		// the core hooks, but hCaptcha verifies only the wp-login.php forms.
		if ( 'wp_status' === $status ) {
			return $this->is_wp_login_page();
		}

		// Native plugins recognize these forms by a posted field on any page. On wp-login.php,
		// WordPress processes the request itself, so its own form must be protected.
		if ( in_array( $status, self::OWN_HANDLER_STATUSES, true ) && $this->is_wp_login_page() ) {
			return hcaptcha()->settings()->is( 'wp_status', $form );
		}

		return true;
	}

	/**
	 * Confirm that the selected integration actually handles the native submission.
	 *
	 * @param string $surface Surface identifier.
	 */
	private function has_verifier( string $surface ): bool {
		if ( 'wp_comment' === $surface ) {
			return $this->is_comment_verified();
		}

		$verifiers = [
			'wc_checkout'               => [ Checkout::class, 'woocommerce_checkout_process' ],
			'wc_order_pay'              => [ OrderPay::class, 'woocommerce_before_pay_action' ],
			'download_manager_login'    => [ Login::class, 'wp_authenticate_user' ],
			'download_manager_register' => [ Register::class, 'registration_errors' ],
			// EDD Pro uses the same settings, but the integration is not loaded with it.
			'edd_checkout'              => [ EasyDigitalDownloads\Checkout::class, 'edd_errors' ],
			'edd_login'                 => [ EasyDigitalDownloads\Login::class, 'edd_user_login' ],
			'edd_lost_password'         => [ EasyDigitalDownloads\LostPassword::class, 'edd_user_lost_password' ],
			'edd_register'              => [ EasyDigitalDownloads\Register::class, 'edd_errors' ],
		];

		if ( ! isset( $verifiers[ $surface ] ) ) {
			return true;
		}

		[ $class, $hook ] = $verifiers[ $surface ];
		$module           = hcaptcha()->get( $class );

		return $module && false !== has_filter( $hook, [ $module, 'verify' ] );
	}

	/**
	 * Check that hCaptcha verifies comments created in this request.
	 *
	 * @return bool
	 */
	private function is_comment_verified(): bool {
		if ( Comment::is_native_comment_submission() ) {
			return true;
		}

		if ( ! wp_doing_ajax() ) {
			return ! $this->is_custom_rest_route();
		}

		$comment = hcaptcha()->get( Comment::class );

		if (
			! $comment ||
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only checking that the form fields are sent directly.
			! isset( $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] ) ||
			HCaptcha::get_status_source( 'wp_status' ) !== $this->get_ajax_widget_source()
		) {
			return false;
		}

		// A theme sends the comment form with its own script. Verify it instead of the native CAPTCHA.
		add_filter( 'preprocess_comment', [ $comment, 'verify_submission' ], 1 - PHP_INT_MAX );

		return true;
	}

	/**
	 * Whether WordPress serves a REST route other than the comments one, which hCaptcha verifies.
	 *
	 * @return bool
	 */
	private function is_custom_rest_route(): bool {
		// WordPress prefers these variables to the route in the address.
		$route = Request::filter_input( INPUT_POST, 'rest_route' ) ?: Request::filter_input( INPUT_GET, 'rest_route' );

		if ( $route ) {
			return ! is_string( $route ) || ! preg_match( '@^/wp/v2/comments/?$@i', $route );
		}

		$path = (string) wp_parse_url( add_query_arg( [] ), PHP_URL_PATH );

		return Request::is_rest() && ! preg_match( '@/' . preg_quote( rest_get_url_prefix(), '@' ) . '/wp/v2/comments/?$@i', $path );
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
	 * Whether the request is served by wp-login.php.
	 *
	 * @return bool
	 */
	private function is_wp_login_page(): bool {
		return 'wp-login.php' === ( $GLOBALS['pagenow'] ?? '' ) && ! wp_doing_ajax();
	}

	/**
	 * Preserve native settings on admin screens, in cron and in WP-CLI.
	 *
	 * @return bool
	 */
	private function should_filter(): bool {
		if ( self::$reading_raw || Request::is_cli() || wp_doing_cron() ) {
			return false;
		}

		if ( ! is_admin() ) {
			return true;
		}

		return wp_doing_ajax() && HCaptcha::is_valid_widget_id_value( $this->get_ajax_widget_id_value() );
	}
}
