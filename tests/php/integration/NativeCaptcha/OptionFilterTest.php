<?php
/**
 * OptionFilterTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\NativeCaptcha;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\NativeCaptcha\OptionFilter;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use tad\FunctionMocker\FunctionMocker;

/**
 * Test that native CAPTCHA settings are masked only for protected forms.
 */
class OptionFilterTest extends HCaptchaWPTestCase {
	/**
	 * Serve the request from wp-login.php.
	 *
	 * @return void
	 */
	private function on_wp_login_page(): void {
		$GLOBALS['pagenow'] = 'wp-login.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Native settings remain stored while protected forms see disabled switches.
	 */
	public function test_native_settings_are_masked_without_being_saved(): void {
		$settings = [
			'wp_job_openings_status'  => [ 'form' ],
			'customer_reviews_status' => [ 'review' ],
		];

		update_option( 'awsm_jobs_enable_captcha', 'turnstile' );
		update_option( 'ivole_review_forms', [ [ 'captcha' => [ 'type' => 'recaptcha' ] ] ] );
		update_option( 'hcaptcha_settings', $settings );
		hcaptcha()->init_hooks();

		new OptionFilter();

		self::assertSame( 'none', get_option( 'awsm_jobs_enable_captcha' ) );
		self::assertSame( '', get_option( 'ivole_review_forms' )[0]['captcha']['type'] );

		set_current_screen( 'settings_page_wp-job-openings' );

		try {
			self::assertSame( 'turnstile', get_option( 'awsm_jobs_enable_captcha' ) );
			self::assertSame( 'recaptcha', get_option( 'ivole_review_forms' )[0]['captcha']['type'] );
		} finally {
			unset( $GLOBALS['current_screen'] );
		}
	}

	/**
	 * Shared Turnstile switches stay on until every mapped surface is protected.
	 */
	public function test_shared_switch_preserves_unprotected_forms(): void {
		update_option( 'cfturnstile_cf7_all', '1' );
		hcaptcha()->settings()->set( 'cf7_status', [ 'form' ] );
		new OptionFilter();

		self::assertSame( '1', get_option( 'cfturnstile_cf7_all' ) );

		hcaptcha()->settings()->set( 'cf7_status', [ 'form', 'embed' ] );

		self::assertSame( '0', get_option( 'cfturnstile_cf7_all' ) );
	}

	/** Load real verifier callbacks for the surfaces under test. */
	private function load_verifiers(): void {
		$load = $this->set_method_accessibility( hcaptcha(), 'load' );

		foreach ( [ \HCaptcha\WC\Checkout::class, \HCaptcha\WC\OrderPay::class, \HCaptcha\DownloadManager\Login::class, \HCaptcha\DownloadManager\Register::class ] as $class ) {
			$load->invoke( hcaptcha(), $class );
		}
	}

	/** The Button setting alone never suppresses native card checkout protection. */
	public function test_paypal_checkout_preserves_native_captcha(): void {
		$option = 'woocommerce_ppcp-recaptcha_settings';
		$native = [ 'enabled' => 'yes' ];
		update_option( $option, $native );
		hcaptcha()->settings()->set( 'paypal_payments_status', [ 'button' ] );
		new OptionFilter();
		self::assertSame( $native, get_option( $option ) );

		$class = \HCaptcha\WooCommercePayPalPayments\Button::class;
		$this->set_method_accessibility( hcaptcha(), 'load' )->invoke( hcaptcha(), $class );
		$module = hcaptcha()->get( $class );
		self::assertSame( $native, get_option( $option ) );
		hcaptcha()->settings()->set( 'woocommerce_status', [ 'checkout' ] );
		self::assertSame( $native, get_option( $option ) );

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp_current_filter'][] = 'wc_ajax_ppc-create-order';
		try {
			self::assertSame( $native, get_option( $option ) );
			$this->set_protected_property( $module, 'order_verified', true );
			self::assertSame( [ 'enabled' => 'no' ], get_option( $option ) );
		} finally {
			array_pop( $GLOBALS['wp_current_filter'] );
		}
		self::assertSame( $native, get_option( $option ) );
	}

	/** Order payment keeps native Turnstile when hCaptcha covers only checkout. */
	public function test_order_pay_toggle_is_not_masked_by_checkout(): void {
		$this->load_verifiers();
		update_option( 'cfturnstile_woo_checkout_pay', '1' );
		update_option( 'cfturnstile_woo_checkout', '1' );
		add_action( 'woocommerce_pay_order_before_submit', 'cfturnstile_field_checkout' );
		add_action( 'woocommerce_before_pay_action', 'cfturnstile_woo_checkout_pay_check' );
		hcaptcha()->settings()->set( 'woocommerce_status', [ 'checkout' ] );
		new OptionFilter();

		self::assertSame( '1', get_option( 'cfturnstile_woo_checkout_pay' ) );
		self::assertSame( '0', get_option( 'cfturnstile_woo_checkout' ) );
		self::assertSame( 10, has_action( 'woocommerce_pay_order_before_submit', 'cfturnstile_field_checkout' ) );
		self::assertSame( 10, has_action( 'woocommerce_before_pay_action', 'cfturnstile_woo_checkout_pay_check' ) );

		hcaptcha()->settings()->set( 'woocommerce_status', [ 'order_pay' ] );
		( new OptionFilter() )->remove_turnstile_order_pay_hooks();

		self::assertSame( '0', get_option( 'cfturnstile_woo_checkout_pay' ) );
		self::assertSame( '1', get_option( 'cfturnstile_woo_checkout' ) );
		self::assertFalse( has_action( 'woocommerce_pay_order_before_submit', 'cfturnstile_field_checkout' ) );
		self::assertFalse( has_action( 'woocommerce_before_pay_action', 'cfturnstile_woo_checkout_pay_check' ) );
	}

	/** Native login CAPTCHA remains active until hCaptcha protects every attempt. */
	public function test_login_limit_preserves_native_login_captcha(): void {
		update_option( 'cfturnstile_login', '1' );
		update_option( 'cfturnstile_woo_login', '1' );
		update_option( 'cfturnstile_register', '1' );
		update_option( 'rcfwc_login', '1' );
		hcaptcha()->settings()->set( 'wp_status', [ 'login', 'register' ] );
		hcaptcha()->settings()->set( 'woocommerce_status', [ 'login' ] );
		hcaptcha()->settings()->set( 'login_limit', '3' );
		$this->on_wp_login_page();
		new OptionFilter();

		self::assertSame( '1', get_option( 'cfturnstile_login' ) );
		self::assertSame( '1', get_option( 'cfturnstile_woo_login' ) );
		self::assertSame( '1', get_option( 'rcfwc_login' ) );
		self::assertSame( '0', get_option( 'cfturnstile_register' ) );
	}

	/** Without a login threshold, hCaptcha replaces native login CAPTCHA as configured. */
	public function test_zero_login_limit_masks_native_login_captcha(): void {
		update_option( 'cfturnstile_login', '1' );
		update_option( 'cfturnstile_woo_login', '1' );
		update_option( 'rcfwc_login', '1' );
		hcaptcha()->settings()->set( 'wp_status', [ 'login' ] );
		hcaptcha()->settings()->set( 'woocommerce_status', [ 'login' ] );
		hcaptcha()->settings()->set( 'login_limit', '0' );
		$this->on_wp_login_page();
		new OptionFilter();

		self::assertSame( '0', get_option( 'cfturnstile_login' ) );
		self::assertSame( '0', get_option( 'cfturnstile_woo_login' ) );
		self::assertSame( '0', get_option( 'rcfwc_login' ) );
	}

	/** WP Captcha's shared switches stay on until every form they protect uses hCaptcha. */
	public function test_wp_captcha_shared_switches_preserve_commerce_forms(): void {
		FunctionMocker::replace(
			'class_exists',
			static function ( string $class_name ): bool {
				return in_array( $class_name, [ 'WooCommerce', 'Easy_Digital_Downloads' ], true );
			}
		);
		update_option(
			'wpcaptcha_options',
			[
				'captcha_show_login'            => 1,
				'captcha_show_wp_lost_password' => 1,
				'captcha_show_woo_checkout'     => 1,
			]
		);
		hcaptcha()->settings()->set( 'wp_status', [ 'login', 'lost_pass' ] );
		hcaptcha()->settings()->set( 'woocommerce_status', [ 'checkout' ] );
		hcaptcha()->settings()->set( 'easy_digital_downloads_status', [] );
		hcaptcha()->settings()->set( 'login_limit', '0' );
		$this->on_wp_login_page();
		new OptionFilter();

		$options = get_option( 'wpcaptcha_options' );

		self::assertSame( 1, $options['captcha_show_login'] );
		self::assertSame( 1, $options['captcha_show_wp_lost_password'] );
		self::assertSame( 1, $options['captcha_show_woo_checkout'] );

		hcaptcha()->settings()->set( 'woocommerce_status', [ 'login', 'lost_pass', 'checkout', 'order_pay' ] );
		hcaptcha()->settings()->set( 'easy_digital_downloads_status', [ 'login' ] );

		self::assertSame( 1, get_option( 'wpcaptcha_options' )['captcha_show_woo_checkout'] );
		$this->load_verifiers();
		$options = get_option( 'wpcaptcha_options' );

		self::assertSame( 0, $options['captcha_show_login'] );
		self::assertSame( 0, $options['captcha_show_wp_lost_password'] );
		self::assertSame( 0, $options['captcha_show_woo_checkout'] );
	}

	/** Without WooCommerce and Easy Digital Downloads, WP Captcha's login switch covers WordPress only. */
	public function test_wp_captcha_login_switch_without_commerce_plugins(): void {
		FunctionMocker::replace( 'class_exists', false );
		update_option( 'wpcaptcha_options', [ 'captcha_show_login' => 1 ] );
		hcaptcha()->settings()->set( 'wp_status', [ 'login' ] );
		hcaptcha()->settings()->set( 'login_limit', '0' );
		$this->on_wp_login_page();
		new OptionFilter();

		self::assertSame( 0, get_option( 'wpcaptcha_options' )['captcha_show_login'] );
	}

	/** Turnstile callbacks can already be registered when hCaptcha initializes. */
	public function test_migration_removes_previously_registered_turnstile_callbacks(): void {
		add_action( 'login_form', 'cfturnstile_field_login' );
		add_filter( 'authenticate', 'cfturnstile_wp_login_check', 21 );
		add_action( 'register_form', 'cfturnstile_field_register' );
		add_filter( 'registration_errors', 'cfturnstile_wp_register_check' );
		hcaptcha()->settings()->set( 'wp_status', [ 'login', 'register' ] );
		hcaptcha()->settings()->set( 'login_limit', '0' );
		$this->on_wp_login_page();

		new OptionFilter();
		do_action( 'login_init' );

		self::assertFalse( has_action( 'login_form', 'cfturnstile_field_login' ) );
		self::assertFalse( has_filter( 'authenticate', 'cfturnstile_wp_login_check' ) );
		self::assertFalse( has_action( 'register_form', 'cfturnstile_field_register' ) );
		self::assertFalse( has_filter( 'registration_errors', 'cfturnstile_wp_register_check' ) );
	}

	/**
	 * Native WordPress login switches cover every login, so they are masked only on wp-login.php.
	 */
	public function test_core_login_switches_are_masked_only_on_wp_login_page(): void {
		update_option(
			'gglcptch_options',
			[
				'login_form'    => 1,
				'comments_form' => 1,
			]
		);
		hcaptcha()->settings()->set( 'wp_status', [ 'login', 'comment' ] );
		hcaptcha()->settings()->set( 'login_limit', '0' );
		new OptionFilter();

		// A theme or plugin login form outside wp-login.php is not verified by hCaptcha.
		$GLOBALS['pagenow'] = 'index.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$options            = get_option( 'gglcptch_options' );

		self::assertSame( 1, $options['login_form'] );
		self::assertSame( 0, $options['comments_form'] );

		$this->on_wp_login_page();

		self::assertSame( 0, get_option( 'gglcptch_options' )['login_form'] );

		add_filter( 'wp_doing_ajax', '__return_true' );

		try {
			self::assertSame( 1, get_option( 'gglcptch_options' )['login_form'] );
		} finally {
			remove_filter( 'wp_doing_ajax', '__return_true' );
		}
	}

	/**
	 * Download Manager checks its login and registration reCAPTCHA on every WordPress form.
	 */
	public function test_download_manager_switches_need_wordpress_forms(): void {
		$this->load_verifiers();
		update_option( '__wpdm_recaptcha_loginform', '1' );
		update_option( '__wpdm_recaptcha_regform', '1' );
		hcaptcha()->settings()->set( 'download_manager_status', [ 'login', 'register' ] );
		hcaptcha()->settings()->set( 'login_limit', '0' );
		$this->on_wp_login_page();
		new OptionFilter();

		self::assertSame( '1', get_option( '__wpdm_recaptcha_loginform' ) );
		self::assertSame( '1', get_option( '__wpdm_recaptcha_regform' ) );

		hcaptcha()->settings()->set( 'wp_status', [ 'login', 'register' ] );

		self::assertSame( '', get_option( '__wpdm_recaptcha_loginform' ) );
		self::assertSame( '', get_option( '__wpdm_recaptcha_regform' ) );
	}

	/** Download Manager's own frontend hooks must not add a second challenge. */
	public function test_download_manager_frontend_forms_mask_their_native_captcha(): void {
		update_option( '__wpdm_recaptcha_loginform', '1' );
		update_option( '__wpdm_recaptcha_regform', '1' );
		hcaptcha()->settings()->set( 'download_manager_status', [ 'login', 'register' ] );
		hcaptcha()->settings()->set( 'login_limit', '0' );
		$GLOBALS['pagenow']  = 'index.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$_POST['wpdm_login'] = [];
		new OptionFilter();
		self::assertTrue( apply_filters( 'signin_form_captcha', true ) );
		unset( $_POST['wpdm_login'] );
		$this->load_verifiers();
		$login_native    = null;
		$register_native = null;
		add_action(
			'login_form',
			static function () use ( &$login_native ) {
				$login_native = apply_filters( 'signin_form_captcha', true );
			},
			20
		);
		add_action(
			'register_form',
			static function () use ( &$register_native ) {
				$register_native = apply_filters( 'signup_form_captcha', true );
			},
			20
		);

		new OptionFilter();

		self::assertSame( '1', get_option( '__wpdm_recaptcha_loginform' ) );
		self::assertSame( '1', get_option( '__wpdm_recaptcha_regform' ) );
		ob_start();
		do_action( 'wpdm_login_form' );
		do_action( 'login_form' );
		do_action( 'wpdm_register_form' );
		do_action( 'register_form' );
		ob_end_clean();

		self::assertFalse( $login_native );
		self::assertFalse( $register_native );
		self::assertTrue( apply_filters( 'signin_form_captcha', true ) );
		self::assertTrue( apply_filters( 'signup_form_captcha', true ) );

		$_POST['wpdm_login'] = [];
		$_POST['wpdm_reg']   = [];
		self::assertFalse( apply_filters( 'signin_form_captcha', true ) );
		self::assertFalse( apply_filters( 'signup_form_captcha', true ) );
		unset( $_POST['wpdm_login'], $_POST['wpdm_reg'] );

		$this->on_wp_login_page();
		self::assertTrue( apply_filters( 'signin_form_captcha', true ) );
		self::assertTrue( apply_filters( 'signup_form_captcha', true ) );

		hcaptcha()->settings()->set( 'wp_status', [ 'login', 'register' ] );
		self::assertFalse( apply_filters( 'signin_form_captcha', true ) );
		self::assertFalse( apply_filters( 'signup_form_captcha', true ) );
	}

	/** SupportCandy upload needs protection only when its native provider checks uploads. */
	public function test_supportcandy_shared_provider_matches_migration_surfaces(): void {
		update_option( 'wpsc-recaptcha-settings', [ 'captcha-provider' => 'cloudflare-turnstile' ] );
		hcaptcha()->settings()->set( 'supportcandy_status', [ 'form', 'login', 'register', 'profile' ] );
		new OptionFilter();

		self::assertSame( '', get_option( 'wpsc-recaptcha-settings' )['captcha-provider'] );

		update_option(
			'wpsc-recaptcha-settings',
			[
				'captcha-provider'  => 'google-recaptcha',
				'recaptcha-version' => 3,
			]
		);
		self::assertSame( 'google-recaptcha', get_option( 'wpsc-recaptcha-settings' )['captcha-provider'] );

		hcaptcha()->settings()->set( 'supportcandy_status', [ 'form', 'login', 'register', 'profile', 'upload' ] );
		self::assertSame( '', get_option( 'wpsc-recaptcha-settings' )['captcha-provider'] );
	}

	/**
	 * Masked values that native code saves back do not replace the stored settings.
	 */
	public function test_masked_values_saved_back_keep_stored_settings(): void {
		update_option(
			'gglcptch_options',
			[
				'comments_form' => 1,
				'plugin_option' => 'old',
			]
		);
		update_option( 'cfturnstile_comment', '1' );
		hcaptcha()->settings()->set( 'wp_status', [ 'comment' ] );
		new OptionFilter();

		$options = get_option( 'gglcptch_options' );

		self::assertSame( 0, $options['comments_form'] );
		self::assertSame( '0', get_option( 'cfturnstile_comment' ) );

		// The native plugin saves what it read, with one setting of its own changed.
		$options['plugin_option'] = 'new';
		update_option( 'gglcptch_options', $options );
		update_option( 'cfturnstile_comment', get_option( 'cfturnstile_comment' ) );

		set_current_screen( 'options-general' );

		try {
			self::assertSame(
				[
					'comments_form' => 1,
					'plugin_option' => 'new',
				],
				get_option( 'gglcptch_options' )
			);
			self::assertSame( '1', get_option( 'cfturnstile_comment' ) );
		} finally {
			unset( $GLOBALS['current_screen'] );
		}
	}

	/** A sibling edit must not persist a masked nested CAPTCHA setting. */
	public function test_nested_native_settings_restore_masked_leaves(): void {
		update_option(
			'ivole_review_forms',
			[
				[
					'title'   => 'old',
					'captcha' => [ 'type' => 'recaptcha' ],
				],
			]
		);
		hcaptcha()->settings()->set( 'customer_reviews_status', [ 'review' ] );
		new OptionFilter();

		$forms = get_option( 'ivole_review_forms' );
		self::assertSame( '', $forms[0]['captcha']['type'] );
		$forms[0]['title'] = 'new';
		update_option( 'ivole_review_forms', $forms );

		set_current_screen( 'options-general' );
		try {
			$saved = get_option( 'ivole_review_forms' );
			self::assertSame( 'new', $saved[0]['title'] );
			self::assertSame( 'recaptcha', $saved[0]['captcha']['type'] );
		} finally {
			unset( $GLOBALS['current_screen'] );
		}
	}

	/**
	 * Cron reads native settings as stored.
	 */
	public function test_cron_reads_stored_settings(): void {
		update_option( 'cfturnstile_comment', '1' );
		hcaptcha()->settings()->set( 'wp_status', [ 'comment' ] );
		new OptionFilter();

		self::assertSame( '0', get_option( 'cfturnstile_comment' ) );

		add_filter( 'wp_doing_cron', '__return_true' );

		try {
			self::assertSame( '1', get_option( 'cfturnstile_comment' ) );
		} finally {
			remove_filter( 'wp_doing_cron', '__return_true' );
		}
	}

	/**
	 * Native administration settings are not masked.
	 */
	public function test_native_admin_settings_are_visible(): void {
		update_option( 'awsm_jobs_enable_captcha', 'recaptcha' );
		hcaptcha()->settings()->set( 'wp_job_openings_status', [ 'form' ] );
		new OptionFilter();

		set_current_screen( 'settings_page_wp-job-openings' );

		try {
			self::assertSame( 'recaptcha', get_option( 'awsm_jobs_enable_captcha' ) );
		} finally {
			unset( $GLOBALS['current_screen'] );
		}
	}

	/**
	 * Download package CAPTCHA lock is hidden only while hCaptcha protects downloads.
	 */
	public function test_download_lock_is_masked_at_runtime(): void {
		$post_id = $this->factory()->post->create();
		update_post_meta( $post_id, '__wpdm_captcha_lock', '1' );
		hcaptcha()->settings()->set( 'download_manager_status', [ 'button' ] );
		new OptionFilter();

		self::assertSame( '', get_post_meta( $post_id, '__wpdm_captcha_lock', true ) );

		set_current_screen( 'post' );

		try {
			self::assertSame( '1', get_post_meta( $post_id, '__wpdm_captcha_lock', true ) );
		} finally {
			unset( $GLOBALS['current_screen'] );
		}
	}

	/**
	 * Metadata reads with a null key or flag from other code pass through the download lock filter.
	 */
	public function test_download_lock_accepts_loose_meta_arguments(): void {
		$post_id = $this->factory()->post->create();
		hcaptcha()->settings()->set( 'download_manager_status', [ 'button' ] );
		$subject = new OptionFilter();

		self::assertNull( $subject->filter_download_lock( null, $post_id, null, null, 'post' ) );
		self::assertSame( '', $subject->filter_download_lock( null, $post_id, '__wpdm_captcha_lock', 1, 'post' ) );
		self::assertSame( [], $subject->filter_download_lock( null, $post_id, '__wpdm_captcha_lock', null, 'post' ) );
	}

	/**
	 * AJAX requests cannot disable native CAPTCHA with an invented widget ID.
	 */
	public function test_ajax_requires_signed_widget_id(): void {
		update_option( 'awsm_jobs_enable_captcha', 'recaptcha' );
		hcaptcha()->settings()->set( 'wp_job_openings_status', [ 'form' ] );
		new OptionFilter();

		set_current_screen( 'admin-ajax.php' );
		add_filter( 'wp_doing_ajax', '__return_true' );

		try {
			$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = 'invented-widget';
			self::assertSame( 'recaptcha', get_option( 'awsm_jobs_enable_captcha' ) );

			$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( [ 'source' => [ 'wpforms/wpforms.php' ] ] );
			self::assertSame( 'recaptcha', get_option( 'awsm_jobs_enable_captcha' ) );

			$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( [ 'source' => [ 'wp-job-openings/wp-job-openings.php' ] ] );
			self::assertSame( 'none', get_option( 'awsm_jobs_enable_captcha' ) );
		} finally {
			unset( $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ], $GLOBALS['current_screen'] );
			remove_filter( 'wp_doing_ajax', '__return_true' );
		}
	}

	/**
	 * Serialized AJAX fields use the same signed widget source as direct fields.
	 */
	public function test_ajax_accepts_serialized_widget_id(): void {
		update_option( 'awsm_jobs_enable_captcha', 'recaptcha' );
		hcaptcha()->settings()->set( 'wp_job_openings_status', [ 'form' ] );
		new OptionFilter();

		set_current_screen( 'admin-ajax.php' );
		add_filter( 'wp_doing_ajax', '__return_true' );

		try {
			$_POST['data'] = http_build_query(
				[
					HCaptcha::HCAPTCHA_WIDGET_ID => HCaptcha::widget_id_value( [ 'source' => [ 'wp-job-openings/wp-job-openings.php' ] ] ),
				]
			);
			self::assertSame( 'none', get_option( 'awsm_jobs_enable_captcha' ) );

			$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = 'invented-widget';
			self::assertSame( 'recaptcha', get_option( 'awsm_jobs_enable_captcha' ) );
		} finally {
			unset( $_POST['data'], $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ], $GLOBALS['current_screen'] );
			remove_filter( 'wp_doing_ajax', '__return_true' );
		}
	}

	/**
	 * Beaver Builder settings are changed only for the protected module.
	 */
	public function test_beaver_builder_module_settings_are_masked(): void {
		hcaptcha()->settings()->set( 'beaver_builder_status', [ 'contact' ] );
		$filter   = new OptionFilter();
		$settings = (object) [
			'type'                 => 'contact-form',
			'recaptcha_toggle'     => 'show',
			'recaptcha_site_key'   => 'site-key',
			'recaptcha_secret_key' => 'secret-key',
		];

		$masked = $filter->filter_beaver_builder( $settings, (object) [ 'type' => 'module' ] );

		self::assertSame( 'hide', $masked->recaptcha_toggle );
		self::assertSame( '', $masked->recaptcha_site_key );
		self::assertSame( 'show', $settings->recaptcha_toggle );

		$settings->type = 'subscribe-form';

		self::assertSame( $settings, $filter->filter_beaver_builder( $settings, (object) [ 'type' => 'module' ] ) );
	}
}
