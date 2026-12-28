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
		$load    = $this->set_method_accessibility( hcaptcha(), 'load' );
		$classes = [
			\HCaptcha\WC\Checkout::class,
			\HCaptcha\WC\OrderPay::class,
			\HCaptcha\DownloadManager\Login::class,
			\HCaptcha\DownloadManager\Register::class,
			\HCaptcha\EasyDigitalDownloads\Checkout::class,
			\HCaptcha\EasyDigitalDownloads\Login::class,
			\HCaptcha\EasyDigitalDownloads\LostPassword::class,
			\HCaptcha\EasyDigitalDownloads\Register::class,
		];

		foreach ( $classes as $class ) {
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
	 * WooCommerce and wpForo verify only their own forms, but native plugins recognize these forms on wp-login.php as well.
	 *
	 * @param string $status  Status option of the integration.
	 * @param string $form    Form name in the status options.
	 * @param string $option  Native option.
	 * @param mixed  $value   Stored value of the native option.
	 * @param mixed  $masked  Masked value of the native option.
	 *
	 * @dataProvider dp_test_own_account_form_switches_on_wp_login_page
	 */
	public function test_own_account_form_switches_on_wp_login_page( string $status, string $form, string $option, $value, $masked ): void {
		update_option( $option, $value );
		hcaptcha()->settings()->set( $status, [ $form ] );
		hcaptcha()->settings()->set( 'wp_status', [] );
		hcaptcha()->settings()->set( 'login_limit', '0' );
		new OptionFilter();

		$GLOBALS['pagenow'] = 'index.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		self::assertSame( $masked, $this->read_native_option( $option ) );

		$this->on_wp_login_page();

		self::assertSame( $value, $this->read_native_option( $option ) );

		// Protection of another WordPress form does not count.
		hcaptcha()->settings()->set( 'wp_status', array_values( array_diff( [ 'login', 'register', 'lost_pass' ], [ $form ] ) ) );

		self::assertSame( $value, $this->read_native_option( $option ) );

		hcaptcha()->settings()->set( 'wp_status', [ $form ] );

		self::assertSame( $masked, $this->read_native_option( $option ) );
	}

	/**
	 * Read an option as its plugin does.
	 *
	 * @param string $option Option name.
	 *
	 * @return mixed
	 */
	private function read_native_option( string $option ) {
		$value = get_option( $option );

		return 'wpforo_recaptcha' === $option ? apply_filters( 'wpforo_get_option', $value, $option, [], true ) : $value;
	}

	/**
	 * Data provider for test_own_account_form_switches_on_wp_login_page().
	 *
	 * @return array
	 */
	public function dp_test_own_account_form_switches_on_wp_login_page(): array {
		return [
			'Turnstile, WooCommerce login'         => [ 'woocommerce_status', 'login', 'cfturnstile_woo_login', '1', '0' ],
			'Turnstile, WooCommerce lost password' => [ 'woocommerce_status', 'lost_pass', 'cfturnstile_woo_reset', '1', '0' ],
			'4WP, WooCommerce login'               => [
				'woocommerce_status',
				'login',
				'c4wp_admin_options',
				[ 'enabled_forms' => [ 'comment', 'wc_login' ] ],
				[ 'enabled_forms' => [ 'comment' ] ],
			],
			'4WP, WooCommerce lost password'       => [
				'woocommerce_status',
				'lost_pass',
				'c4wp_admin_options',
				[ 'enabled_forms' => [ 'comment', 'wc_lost_password' ] ],
				[ 'enabled_forms' => [ 'comment' ] ],
			],
			'wpForo login'                         => [
				'wpforo_status',
				'login',
				'wpforo_recaptcha',
				[ 'wpf_login_form' => true ],
				[ 'wpf_login_form' => false ],
			],
			'wpForo registration'                  => [
				'wpforo_status',
				'register',
				'wpforo_recaptcha',
				[ 'wpf_reg_form' => true ],
				[ 'wpf_reg_form' => false ],
			],
			'wpForo lost password'                 => [
				'wpforo_status',
				'lost_pass',
				'wpforo_recaptcha',
				[ 'wpf_lostpass_form' => true ],
				[ 'wpf_lostpass_form' => false ],
			],
		];
	}

	/**
	 * The Avada login form is sent to wp-login.php and is verified there without the WordPress forms.
	 */
	public function test_avada_switch_does_not_need_wordpress_forms(): void {
		update_option( 'fusion_options', [ 'recaptcha_login_form' => 1 ] );
		hcaptcha()->settings()->set( 'avada_status', [ 'login', 'lost_pass', 'register' ] );
		hcaptcha()->settings()->set( 'wp_status', [] );
		hcaptcha()->settings()->set( 'login_limit', '0' );
		$this->on_wp_login_page();
		new OptionFilter();

		self::assertSame( 0, get_option( 'fusion_options' )['recaptcha_login_form'] );
	}

	/**
	 * EDD switches stay on when the EDD integration is not loaded, for example with EDD Pro.
	 */
	public function test_edd_switches_need_loaded_integration(): void {
		$settings   = [
			'captcha_provider'     => 'turnstile',
			'recaptcha_checkout'   => 'always',
			'recaptcha_site_key'   => 'some site key',
			'recaptcha_secret_key' => 'some secret key',
			'turnstile_site_key'   => 'some site key',
			'turnstile_secret_key' => 'some secret key',
			'currency'             => 'USD',
		];
		$turnstiles = [ 'cfturnstile_edd_checkout', 'cfturnstile_edd_login', 'cfturnstile_edd_register' ];

		update_option( 'edd_settings', $settings );

		foreach ( $turnstiles as $turnstile ) {
			update_option( $turnstile, '1' );
		}

		hcaptcha()->settings()->set( 'easy_digital_downloads_status', [ 'checkout', 'login', 'lost_pass', 'register' ] );
		hcaptcha()->settings()->set( 'login_limit', '0' );
		new OptionFilter();

		self::assertSame( $settings, get_option( 'edd_settings' ) );

		foreach ( $turnstiles as $turnstile ) {
			self::assertSame( '1', get_option( $turnstile ), $turnstile );
		}

		$this->load_verifiers();

		self::assertSame(
			array_merge( array_fill_keys( array_keys( $settings ), '' ), [ 'currency' => 'USD' ] ),
			get_option( 'edd_settings' )
		);

		foreach ( $turnstiles as $turnstile ) {
			self::assertSame( '0', get_option( $turnstile ), $turnstile );
		}
	}

	/**
	 * The comment switch stays on for REST routes where hCaptcha does not verify comments.
	 *
	 * @param string $uri      Requested address.
	 * @param array  $get      GET variables.
	 * @param array  $post     POST variables.
	 * @param int    $expected Expected value of the switch.
	 *
	 * @dataProvider dp_test_comment_switch_in_rest
	 */
	public function test_comment_switch_in_rest( string $uri, array $get, array $post, int $expected ): void {
		$request_uri = $_SERVER['REQUEST_URI'] ?? ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$script_name = $_SERVER['SCRIPT_NAME'] ?? ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'gglcptch_options', [ 'comments_form' => 1 ] );
		hcaptcha()->settings()->set( 'wp_status', [ 'comment' ] );
		new OptionFilter();

		$_SERVER['REQUEST_URI'] = $uri;
		$_SERVER['SCRIPT_NAME'] = '/index.php';
		$_GET                   = $get;
		$_POST                  = $post;

		try {
			self::assertSame( $expected, get_option( 'gglcptch_options' )['comments_form'] );
		} finally {
			$_SERVER['REQUEST_URI'] = $request_uri;
			$_SERVER['SCRIPT_NAME'] = $script_name;
			$_GET                   = [];
		}
	}

	/**
	 * Data provider for test_comment_switch_in_rest().
	 *
	 * @return array
	 */
	public function dp_test_comment_switch_in_rest(): array {
		$core   = [ 'rest_route' => '/wp/v2/comments' ];
		$custom = [ 'rest_route' => '/some-theme/v1/comments' ];

		return [
			'page'                          => [ '/some-post/', [], [], 0 ],
			'comments route'                => [ '/wp-json/wp/v2/comments', [], [], 0 ],
			'comments route with a slash'   => [ '/wp-json/wp/v2/comments/', [], [], 0 ],
			'comments route in GET'         => [ '/?rest_route=/wp/v2/comments', $core, [], 0 ],
			'custom route'                  => [ '/wp-json/some-theme/v1/comments', [], [], 1 ],
			'custom route with core ending' => [ '/wp-json/some-theme/wp/v2/comments', [], [], 1 ],
			'custom route in GET'           => [ '/?rest_route=/some-theme/v1/comments', $custom, [], 1 ],
			'custom route in POST'          => [ '/', [], $custom, 1 ],
			'custom route in GET and path'  => [ '/wp-json/wp/v2/comments?rest_route=/some-theme/v1/comments', $custom, [], 1 ],
			'several routes in GET'         => [ '/wp-json/wp/v2/comments', [ 'rest_route' => [ '/wp/v2/comments' ] ], [], 1 ],
		];
	}

	/**
	 * A theme can send the comment form with its own script. Without the native CAPTCHA, hCaptcha verifies the comment.
	 */
	public function test_comment_sent_in_ajax_is_verified(): void {
		$post_id = $this->factory()->post->create();
		$data    = [
			'comment_post_ID'      => $post_id,
			'comment_author'       => 'Some author',
			'comment_author_email' => 'author@example.com',
			'comment_author_url'   => '',
			'comment_content'      => 'Some comment',
			'comment_type'         => 'comment',
			'comment_parent'       => 0,
			'user_id'              => 0,
		];

		update_option( 'gglcptch_options', [ 'comments_form' => 1 ] );
		$this->prepare_verify_post( 'hcaptcha_comment_nonce', 'hcaptcha_comment' );
		hcaptcha()->settings()->set( 'wp_status', [ 'comment' ] );
		$this->set_method_accessibility( hcaptcha(), 'load' )->invoke( hcaptcha(), \HCaptcha\WP\Comment::class );
		new OptionFilter();

		// Get the hidden fields that the script sends with the form.
		$form = apply_filters( 'comment_form_submit_field', '<input name="comment_post_ID" value="' . $post_id . '">', [] );

		preg_match_all( '/name="(hcaptcha-(?:widget-id|signature-[^"]+))"\s+value="([^"]+)"/', $form, $matches, PREG_SET_ORDER );

		$fields = array_column( $matches, 2, 1 );

		self::assertCount( 2, $fields );

		$fields['h-captcha-response'] = 'some response';

		$send_form = static function () use ( $fields ) {
			foreach ( $fields as $name => $value ) {
				$_POST[ $name ] = $value;
			}
		};

		set_current_screen( 'admin-ajax.php' );
		add_filter( 'wp_doing_ajax', '__return_true' );

		try {
			// Without fields of the comment form, the native CAPTCHA verifies the comment.
			self::assertSame( 1, get_option( 'gglcptch_options' )['comments_form'] );

			$_POST['data'] = http_build_query( $fields );

			self::assertSame( 1, get_option( 'gglcptch_options' )['comments_form'] );

			unset( $_POST['data'] );

			$send_form();

			// The hCaptcha of another form is not accepted.
			$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
				[
					'source'  => [ 'WordPress' ],
					'form_id' => 'login',
				]
			);

			self::assertSame( 0, get_option( 'gglcptch_options' )['comments_form'] );
			self::assertWPError( wp_new_comment( $data, true ) );

			$send_form();

			self::assertIsInt( wp_new_comment( $data, true ) );
		} finally {
			unset( $GLOBALS['current_screen'] );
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
	 * Customer Reviews stores the CAPTCHA type of its questions form in a separate option.
	 *
	 * @param string $type Native CAPTCHA type.
	 *
	 * @dataProvider dp_test_question_captcha_type
	 */
	public function test_question_captcha_type( string $type ): void {
		update_option( 'ivole_qna_captcha_type', $type );
		update_option( 'ivole_qna_enable_captcha', 'yes' );
		hcaptcha()->settings()->set( 'customer_reviews_status', [ 'review' ] );
		new OptionFilter();

		self::assertSame( $type, get_option( 'ivole_qna_captcha_type' ) );
		self::assertSame( 'yes', get_option( 'ivole_qna_enable_captcha' ) );

		hcaptcha()->settings()->set( 'customer_reviews_status', [ 'q&a' ] );

		self::assertSame( '', get_option( 'ivole_qna_captcha_type' ) );
		self::assertSame( 'no', get_option( 'ivole_qna_enable_captcha' ) );

		// The native plugin saves back what it has read.
		update_option( 'ivole_qna_captcha_type', get_option( 'ivole_qna_captcha_type' ) );
		set_current_screen( 'admin-ajax.php' );

		try {
			self::assertSame( $type, get_option( 'ivole_qna_captcha_type' ) );

			// A question is sent by AJAX with the signed widget.
			add_filter( 'wp_doing_ajax', '__return_true' );
			self::assertSame( $type, get_option( 'ivole_qna_captcha_type' ) );

			$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
				[
					'source'  => [ 'customer-reviews-woocommerce/ivole.php' ],
					'form_id' => 'q&a',
				]
			);
			self::assertSame( '', get_option( 'ivole_qna_captcha_type' ) );
		} finally {
			unset( $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ], $GLOBALS['current_screen'] );
			remove_filter( 'wp_doing_ajax', '__return_true' );
		}
	}

	/**
	 * Data provider for test_question_captcha_type().
	 *
	 * @return array
	 */
	public function dp_test_question_captcha_type(): array {
		return [
			'turnstile'  => [ 'turnstile' ],
			'hcaptcha'   => [ 'hcaptcha' ],
			'recaptcha2' => [ 'recaptcha2' ],
			'recaptcha3' => [ 'recaptcha3' ],
		];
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
