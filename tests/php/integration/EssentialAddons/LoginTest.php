<?php
/**
 * LoginTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\EssentialAddons;

use Elementor\Plugin as ElementorPlugin;
use Essential_Addons_Elementor\Classes\Bootstrap;
use Essential_Addons_Elementor\Elements\Login_Register as EssentialAddonsLoginRegister;
use HCaptcha\EssentialAddons\Login;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\WC\WooCommerceTestCase;
use Mockery;
use ReflectionClass;
use tad\FunctionMocker\FunctionMocker;

/**
 * Class LoginTest
 *
 * @group essential-addons
 * @group essential-addons-login
 */
class LoginTest extends WooCommerceTestCase {
	/**
	 * Plugin relative paths.
	 *
	 * @var string[]
	 */
	protected static $plugin = [
		'woocommerce/woocommerce.php',
		'elementor/elementor.php',
		'essential-addons-for-elementor-lite/essential_adons_elementor.php',
	];

	/**
	 * Test that live Elementor and Essential Addons plugins are loaded.
	 *
	 * @return void
	 */
	public function test_live_plugins_are_loaded(): void {
		$elementor_file        = wp_normalize_path( ( new ReflectionClass( ElementorPlugin::class ) )->getFileName() );
		$essential_addons_file = wp_normalize_path( ( new ReflectionClass( EssentialAddonsLoginRegister::class ) )->getFileName() );

		self::assertTrue( is_plugin_active( 'elementor/elementor.php' ) );
		self::assertTrue( is_plugin_active( 'essential-addons-for-elementor-lite/essential_adons_elementor.php' ) );
		self::assertStringStartsWith( wp_normalize_path( WP_PLUGIN_DIR . '/elementor/' ), $elementor_file );
		self::assertStringStartsWith(
			wp_normalize_path( WP_PLUGIN_DIR . '/essential-addons-for-elementor-lite/' ),
			$essential_addons_file
		);
		self::assertInstanceOf( Bootstrap::class, Bootstrap::instance() );
	}

	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		unset( $_POST['page_id'], $_POST['widget_id'], $_SERVER['HTTP_REFERER'] );

		parent::tearDown();
	}

	/**
	 * Test init_hooks().
	 *
	 * @return void
	 */
	public function test_init_hooks(): void {
		$subject = Mockery::mock( Login::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$subject->init_hooks();

		self::assertSame( 10, has_action( 'hcap_signature', [ $subject, 'display_signature' ] ) );
		self::assertSame( PHP_INT_MAX, has_action( 'login_form', [ $subject, 'display_signature' ] ) );
		self::assertSame( PHP_INT_MAX, has_filter( 'login_form_middle', [ $subject, 'add_signature' ] ) );
		self::assertSame( PHP_INT_MAX, has_filter( 'wp_authenticate_user', [ $subject, 'check_signature' ] ) );
		self::assertSame( 100, has_filter( 'authenticate', [ $subject, 'hide_login_error' ] ) );

		self::assertSame( 10, has_action( 'wp_login', [ $subject, 'login' ] ) );
		self::assertSame( PHP_INT_MIN, has_action( 'wp_login_failed', [ $subject, 'login_failed' ] ) );

		self::assertSame( 0, has_action( 'hcap_delay_api', [ $subject, 'delay_api' ] ) );

		self::assertSame(
			10,
			has_action( 'eael/login-register/before-login-footer', [ $subject, 'add_login_hcaptcha' ] )
		);
		self::assertSame( 10, has_action( 'eael/login-register/before-login', [ $subject, 'verify' ] ) );

		self::assertSame( 0, has_filter( 'hcap_print_hcaptcha_scripts', [ $subject, 'print_hcaptcha_scripts' ] ) );

		self::assertSame( 9, has_action( 'wp_print_footer_scripts', [ $subject, 'enqueue_scripts' ] ) );
	}

	/**
	 * Test add_login_hcaptcha().
	 *
	 * @return void
	 * @noinspection PhpParamsInspection
	 */
	public function test_add_login_hcaptcha(): void {
		$widget   = $this->get_login_register_widget();
		$args     = [
			'action' => 'hcaptcha_login',
			'name'   => 'hcaptcha_login_nonce',
			'id'     => [
				'source'  => [
					'essential-addons-elementor/essential_adons_elementor.php',
					'essential-addons-for-elementor-lite/essential_adons_elementor.php',
				],
				'form_id' => 'login',
			],
		];
		$expected = $this->get_hcap_form( $args );

		$subject = new Login();

		ob_start();

		$subject->add_login_hcaptcha( $widget );

		self::assertSame( $expected, ob_get_clean() );
	}

	/**
	 * Test add_login_hcaptcha() with built-in form interaction.
	 *
	 * @return void
	 * @noinspection PhpParamsInspection
	 */
	public function test_add_login_hcaptcha_with_form_interaction(): void {
		$widget  = $this->get_login_register_widget();
		$subject = new Login();
		$level   = ob_get_level();

		add_filter( 'hcap_delay_api_event', '__return_true' );

		try {
			ob_start();
			$subject->add_login_hcaptcha( $widget );
			$actual = (string) ob_get_clean();
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}

			remove_filter( 'hcap_delay_api_event', '__return_true' );
		}

		self::assertStringContainsString( 'class="h-captcha hcaptcha-api-delayed"', $actual );
	}

	/**
	 * Test verify().
	 *
	 * @return void
	 */
	public function test_verify(): void {
		$post      = [ 'some post data' ];
		$settings  = [ 'some Elementor widget settings' ];
		$bootstrap = Bootstrap::instance();

		$this->prepare_verify_post( 'hcaptcha_login_nonce', 'hcaptcha_login' );
		$this->prepare_widget_id();

		$subject = new Login();

		$subject->verify( $post, $settings, $bootstrap );
	}

	/**
	 * Test verify() when the login limit is not exceeded.
	 *
	 * @return void
	 */
	public function test_verify_when_login_limit_is_not_exceeded(): void {
		$post      = [ 'some post data' ];
		$settings  = [ 'some Elementor widget settings' ];
		$bootstrap = Bootstrap::instance();

		add_filter( 'hcap_login_limit_exceeded', '__return_false' );

		$subject = new Login();

		$subject->verify( $post, $settings, $bootstrap );
	}

	/**
	 * Test verify() when not verified.
	 *
	 * @param bool $has_referer Has referer.
	 *
	 * @return void
	 * @dataProvider dp_test_verify_not_verified
	 */
	public function test_verify_not_verified( bool $has_referer ): void {
		$post          = [ 'some post data' ];
		$settings      = [ 'some Elementor widget settings' ];
		$bootstrap     = Bootstrap::instance();
		$widget_id     = 'some_id';
		$error_message = 'The hCaptcha is invalid.';
		$referer       = 'some-referer';
		$die_arr       = [];
		$setcookie     = [];
		$redirect      = false;
		$expected      = [
			'',
			'',
			[ 'response' => null ],
		];

		$_POST['widget_id'] = $widget_id;

		if ( $has_referer ) {
			$_SERVER['HTTP_REFERER'] = $referer;
		}

		$this->prepare_verify_post(
			'hcaptcha_login_nonce',
			'hcaptcha_login',
			false
		);
		$this->prepare_widget_id(
			[
				'source'  => [],
				'form_id' => 'login',
			]
		);

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);
		add_filter(
			'wp_redirect',
			static function () use ( &$redirect ) {
				$redirect = true;

				return false;
			}
		);

		FunctionMocker::replace(
			'setcookie',
			static function ( $name, $value ) use ( &$setcookie ) {
				$setcookie = [ $name, $value ];
			}
		);

		$subject = Mockery::mock( Login::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'exit' )->with()->once();

		ob_start();
		$subject->verify( $post, $settings, $bootstrap );
		$json = ob_get_clean();

		self::assertSame( $expected, $die_arr );
		self::assertSame( '{"success":false,"data":"' . $error_message . '"}', $json );
		self::assertSame( 'eael_login_error_' . $widget_id, $setcookie[0] );
		self::assertSame( $error_message, $setcookie[1] );
		self::assertTrue( $redirect );
	}

	/**
	 * Data provider for test_verify_not_verified().
	 *
	 * @return array
	 */
	public function dp_test_verify_not_verified(): array {
		return [
			[ false ],
			[ true ],
		];
	}

	/**
	 * Test that a non-AJAX CAPTCHA rejection stops native login processing.
	 *
	 * @param bool $has_referer Whether the request has a Referer header.
	 * @param bool $has_page    Whether the native form page is supplied.
	 *
	 * @return void
	 * @dataProvider dp_test_verify_not_verified_without_ajax
	 */
	public function test_verify_not_verified_without_ajax( bool $has_referer, bool $has_page ): void {
		$page_id       = $this->factory()->post->create( [ 'post_type' => 'page' ] );
		$page_url      = get_permalink( $page_id );
		$post          = [];
		$widget_id     = 'some_id';
		$error_message = 'The hCaptcha is invalid.';
		$setcookie     = [];
		$redirect_url  = '';

		$_POST['widget_id'] = $widget_id;

		if ( $has_page ) {
			$post['page_id']  = $page_id;
			$_POST['page_id'] = $page_id;
		}

		if ( $has_referer ) {
			$_SERVER['HTTP_REFERER'] = $page_url;
		}

		$this->prepare_verify_post( 'hcaptcha_login_nonce', 'hcaptcha_login', false );
		$this->prepare_widget_id(
			[
				'source'  => [],
				'form_id' => 'login',
			]
		);

		add_filter( 'hcap_login_limit_exceeded', '__return_true' );
		add_filter( 'wp_doing_ajax', '__return_false' );
		add_filter(
			'wp_redirect',
			static function ( $location ) use ( &$redirect_url ) {
				$redirect_url = $location;

				return false;
			}
		);

		FunctionMocker::replace(
			'setcookie',
			static function ( $name, $value ) use ( &$setcookie ) {
				$setcookie = [ $name, $value ];
			}
		);

		$subject = Mockery::mock( Login::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'exit' )->with()->once();

		$subject->verify( $post, [], Bootstrap::instance() );

		self::assertSame( [ 'eael_login_error_' . $widget_id, $error_message ], $setcookie );
		self::assertSame( $has_referer || $has_page ? $page_url : home_url( '/' ), $redirect_url );
	}

	/**
	 * Data provider for non-AJAX CAPTCHA rejections.
	 *
	 * @return array
	 */
	public function dp_test_verify_not_verified_without_ajax(): array {
		return [
			'headerless form page'     => [ false, true ],
			'headerless home fallback' => [ false, false ],
			'referer'                  => [ true, true ],
		];
	}

	/**
	 * Test verify() when widget id is bad.
	 *
	 * @return void
	 */
	public function test_verify_bad_widget_id(): void {
		$post          = [ 'some post data' ];
		$settings      = [ 'some Elementor widget settings' ];
		$bootstrap     = Bootstrap::instance();
		$widget_id     = 'some_id';
		$error_message = 'Bad hCaptcha signature!';
		$die_arr       = [];
		$setcookie     = [];
		$expected      = [
			'',
			'',
			[ 'response' => null ],
		];

		$_POST['widget_id'] = $widget_id;

		$this->prepare_verify_post( 'hcaptcha_login_nonce', 'hcaptcha_login' );
		$this->prepare_widget_id(
			[
				'source'  => [ 'WordPress' ],
				'form_id' => 'login',
			]
		);

		add_filter( 'wp_doing_ajax', '__return_true' );
		// The test handler returns from wp_die(), so prevent the fallback from sending headers.
		add_filter( 'wp_redirect', '__return_false' );
		add_filter(
			'wp_die_ajax_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		FunctionMocker::replace(
			'setcookie',
			static function ( $name, $value ) use ( &$setcookie ) {
				$setcookie = [ $name, $value ];
			}
		);

		$subject = Mockery::mock( Login::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'exit' )->with()->once();

		ob_start();
		$subject->verify( $post, $settings, $bootstrap );
		$json = ob_get_clean();

		self::assertSame( $expected, $die_arr );
		self::assertSame( '{"success":false,"data":"' . $error_message . '"}', $json );
		self::assertSame( 'eael_login_error_' . $widget_id, $setcookie[0] );
		self::assertSame( $error_message, $setcookie[1] );
	}

	/**
	 * Get the live Essential Addons login/register widget.
	 *
	 * @return EssentialAddonsLoginRegister
	 */
	private function get_login_register_widget(): EssentialAddonsLoginRegister {
		$widgets_manager = ElementorPlugin::instance()->widgets_manager;
		$widget          = $widgets_manager->get_widget_types( 'eael-login-register' );

		if ( ! $widget ) {
			Bootstrap::instance()->register_elements( $widgets_manager );
			$widget = $widgets_manager->get_widget_types( 'eael-login-register' );
		}

		self::assertInstanceOf( EssentialAddonsLoginRegister::class, $widget );

		return $widget;
	}

	/**
	 * Prepare hCaptcha widget id.
	 *
	 * @param array $id The hCaptcha widget id.
	 *
	 * @return void
	 */
	private function prepare_widget_id( array $id = [] ): void {
		$id = $id ?: [
			'source'  => [
				'essential-addons-elementor/essential_adons_elementor.php',
				'essential-addons-for-elementor-lite/essential_adons_elementor.php',
			],
			'form_id' => 'login',
		];

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $id );
	}
}
