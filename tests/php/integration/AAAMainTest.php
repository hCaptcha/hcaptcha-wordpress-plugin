<?php
/**
 * MainTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpLanguageLevelInspection */
/** @noinspection PhpUndefinedClassInspection */
/** @noinspection CssUnresolvedCustomProperty */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration;

use HCaptcha\Abilities\Abilities;
use HCaptcha\Admin\AdminNotices;
use HCaptcha\Admin\CommandPalette;
use HCaptcha\Admin\MaxMindDb;
use HCaptcha\Admin\Privacy;
use HCaptcha\Admin\SupportModal;
use HCaptcha\Admin\WhatsNew;
use HCaptcha\AntiSpam\DisposableEmail;
use HCaptcha\AutoVerify\AutoVerify;
use HCaptcha\BBPress\NewTopic;
use HCaptcha\BBPress\Reply;
use HCaptcha\BuddyPress\CreateGroup;
use HCaptcha\CF7\Admin;
use HCaptcha\CF7\CF7;
use HCaptcha\CF7\ReallySimpleCaptcha;
use HCaptcha\CLI\Commands;
use HCaptcha\Divi\Contact;
use HCaptcha\Divi\EmailOptin;
use HCaptcha\DownloadManager\DownloadManager;
use HCaptcha\FluentForm\Form;
use HCaptcha\Helpers\FormSubmitTime;
use HCaptcha\Main;
use HCaptcha\ElementorPro\HCaptchaHandler;
use HCaptcha\NF\NF;
use HCaptcha\NativeCaptcha\Brevo as NativeBrevo;
use HCaptcha\NativeCaptcha\ContactForm7Addon;
use HCaptcha\NativeCaptcha\EssentialAddons;
use HCaptcha\NativeCaptcha\MailchimpProcaptcha;
use HCaptcha\NativeCaptcha\MailPoet as NativeMailPoet;
use HCaptcha\NativeCaptcha\OptionFilter;
use HCaptcha\Quform\Quform;
use HCaptcha\Sendinblue\Sendinblue;
use HCaptcha\Settings\AntiSpamPage;
use HCaptcha\Settings\PluginSettingsBase;
use HCaptcha\Settings\Settings;
use HCaptcha\Settings\SettingsStorage;
use HCaptcha\WC\Checkout;
use HCaptcha\WC\OrderTracking;
use HCaptcha\WCWishlists\CreateList;
use HCaptcha\WP\Comment;
use HCaptcha\WP\Login;
use HCaptcha\WP\LoginOut;
use HCaptcha\WP\LostPassword;
use HCaptcha\WP\PasswordProtected;
use HCaptcha\WP\Register;
use HCaptcha\WPDiscuz\Subscribe;
use JsonException;
use Mockery;
use ReflectionClass;
use ReflectionException;
use RuntimeException;
use tad\FunctionMocker\FunctionMocker;
use HCaptcha\Admin\PluginStats;
use HCaptcha\Admin\Events\Events;
use WP_CLI;
use WP_Textdomain_Registry;
use function function_exists;

require_once __DIR__ . '/CLI/WPCLI.php';

/**
 * Test Main class.
 *
 * @group main
 *
 * @group bp
 * @group subscriber
 */
class AAAMainTest extends HCaptchaWPTestCase {

	/**
	 * Test authenticated XML-RPC setting.
	 *
	 * @param bool $disabled Whether authenticated XML-RPC is disabled.
	 *
	 * @dataProvider dp_test_authenticated_xml_rpc_setting
	 * @return void
	 */
	public function test_authenticated_xml_rpc_setting( bool $disabled ): void {
		update_option(
			PluginSettingsBase::OPTION_NAME,
			[ AntiSpamPage::DISABLE_XML_RPC_AUTH => $disabled ? [ 'on' ] : [] ]
		);

		FunctionMocker::replace( 'HCaptcha\Helpers\Request::is_xml_rpc', true );

		$subject = new Main();
		$subject->init_hooks();

		self::assertSame( ! $disabled, apply_filters( 'xmlrpc_enabled', true ) );
		self::assertFalse( has_action( 'plugins_loaded', [ $subject, 'load_modules' ] ) );

		remove_filter( 'xmlrpc_enabled', '__return_false', PHP_INT_MAX );
	}

	/**
	 * Data provider for test_authenticated_xml_rpc_setting().
	 *
	 * @return array[]
	 */
	public function dp_test_authenticated_xml_rpc_setting(): array {
		return [
			'enabled'  => [ true ],
			'disabled' => [ false ],
		];
	}

	/**
	 * Form submissions through XML-RPC still need their integration verifiers.
	 *
	 * @param array $scenario Request source and integration.
	 *
	 * @dataProvider dp_test_xml_rpc_form_request_sources
	 */
	public function test_xml_rpc_form_request_loads_modules( array $scenario ): void {
		update_option( 'hcaptcha_settings', [ $scenario['setting'] => [ 'login' ] ] );
		FunctionMocker::replace( 'HCaptcha\Helpers\Request::is_xml_rpc', true );
		add_filter( 'hcap_activate', '__return_true' );
		$plugin_filter = static function () use ( $scenario ): array {
			return [ $scenario['plugin'] ];
		};
		add_filter( 'pre_option_active_plugins', $plugin_filter );

		if ( 'post' === $scenario['source'] ) {
			$_POST['login'] = 'Log in';
		} else {
			$_GET['edd_action'] = 'user_login';
		}

		try {
			$subject = new Main();
			$subject->init_hooks();

			self::assertSame( Main::LOAD_PRIORITY + 10, has_action( 'plugins_loaded', [ $subject, 'load_modules' ] ) );
			self::assertInstanceOf( FormSubmitTime::class, $subject->get( FormSubmitTime::class ) );
			self::assertInstanceOf( Events::class, $subject->get( Events::class ) );
			self::assertSame( -PHP_INT_MAX + 1, has_filter( 'hcap_blacklist_ip', [ $subject->get( Abilities::class ), 'block_offender' ] ) );

			$subject->load_modules();
			$component = $subject->get( $scenario['component'] );
			self::assertInstanceOf( $scenario['component'], $component );
			self::assertSame( $scenario['priority'], has_action( $scenario['hook'], [ $component, 'verify' ] ) );

			// Later module tests track classes already included in this PHP process.
			self::$included_components[] = $this->normalize_path( ( new ReflectionClass( $component ) )->getFileName() );
		} finally {
			unset( $_POST['login'], $_GET['edd_action'] );
			remove_filter( 'pre_option_active_plugins', $plugin_filter );
			remove_filter( 'hcap_activate', '__return_true' );
		}
	}

	/**
	 * Request sources that can dispatch forms during XML-RPC bootstrap.
	 *
	 * @return array
	 */
	public function dp_test_xml_rpc_form_request_sources(): array {
		return [
			'post' => [
				[
					'source'    => 'post',
					'setting'   => 'woocommerce_status',
					'plugin'    => 'woocommerce/woocommerce.php',
					'component' => \HCaptcha\WC\Login::class,
					'hook'      => 'woocommerce_process_login_errors',
					'priority'  => 10,
				],
			],
			'get'  => [
				[
					'source'    => 'get',
					'setting'   => 'easy_digital_downloads_status',
					'plugin'    => 'easy-digital-downloads/easy-digital-downloads.php',
					'component' => \HCaptcha\EasyDigitalDownloads\Login::class,
					'hook'      => 'edd_user_login',
					'priority'  => 9,
				],
			],
		];
	}

	/**
	 * Included components in test_load_modules().
	 *
	 * @var array
	 */
	private static array $included_components = [];

	/**
	 * GeoIP test country map.
	 *
	 * @var array<string, string>
	 * @noinspection PhpPropertyOnlyWrittenInspection
	 */
	private static array $geoip_country_by_ip = [];

	/**
	 * Initialize GeoIP Reader mock once per process.
	 *
	 * @return void
	 */
	private function init_geoip_reader_mock(): void {
		$reader = Mockery::mock( 'overload:HCaptcha\Vendors\GeoIp2\Database\Reader' );

		$reader->shouldReceive( 'country' )->andReturnUsing(
			static function ( string $ip ) {
				if ( '__throw__' === ( self::$geoip_country_by_ip[ $ip ] ?? '' ) ) {
					throw new RuntimeException( 'Reader error.' );
				}

				return (object) [
					'country' => (object) [
						'isoCode' => self::$geoip_country_by_ip[ $ip ] ?? '',
					],
				];
			}
		);
		$reader->shouldReceive( 'close' )->andReturnNull();
	}

	/**
	 * Tear down the test.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function tearDown(): void {
		$hcaptcha = hcaptcha();

		$loaded_classes = $this->get_protected_property( $hcaptcha, 'loaded_classes' );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing
		unset(
			$GLOBALS['current_user'],
			$GLOBALS['current_screen'],
			$loaded_classes[ HCaptchaHandler::class ],
			$_SERVER['REQUEST_URI'],
			$_GET['post'],
			$_GET['action'],
			$_GET['elementor-preview'],
			$_POST['action']
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing

		$this->set_protected_property( $hcaptcha, 'loaded_classes', $loaded_classes );

		delete_option( 'hcaptcha_settings' );

		wp_dequeue_script( 'hcaptcha-fst' );
		wp_deregister_script( 'hcaptcha-fst' );

		$hcaptcha->form_shown = false;

		// Reset the enqueue state for the hcaptcha script so later tests see it as not yet enqueued.
		wp_dequeue_script( Main::HANDLE );

		WP_CLI::reset();

		parent::tearDown();
	}

	/**
	 * Test init().
	 *
	 * @return void
	 */
	public function test_init(): void {
		$hcaptcha = hcaptcha();

		// The plugin was loaded by codeception.
		self::assertSame( Main::LOAD_PRIORITY, has_action( 'plugins_loaded', [ $hcaptcha, 'init_hooks' ] ) );

		remove_action( 'plugins_loaded', [ $hcaptcha, 'init_hooks' ], Main::LOAD_PRIORITY );

		self::assertFalse( has_action( 'plugins_loaded', [ $hcaptcha, 'init_hooks' ] ) );

		$hcaptcha->init();

		self::assertSame( Main::LOAD_PRIORITY, has_action( 'plugins_loaded', [ $hcaptcha, 'init_hooks' ] ) );
	}

	/**
	 * Test initialization on an XML-RPC request.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_init_on_xml_rpc(): void {
		FunctionMocker::replace( 'HCaptcha\\Helpers\\Request::is_xml_rpc', true );

		$subject = new Main();
		$subject->init();

		self::assertSame( Main::LOAD_PRIORITY, has_action( 'plugins_loaded', [ $subject, 'init_hooks' ] ) );
		self::assertSame( [], $this->get_protected_property( $subject, 'loaded_classes' ) );
	}

	/**
	 * Test that Tutor LMS Pro is the preferred module source.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_tutor_modules_prefer_pro(): void {
		$subject = new Main();
		$this->set_protected_property( $subject, 'active', false );
		$subject->load_modules();

		foreach ( [ 'Tutor Checkout', 'Tutor Login', 'Tutor LostPassword', 'Tutor Register' ] as $module_name ) {
			self::assertSame(
				[ 'tutor-pro/tutor-pro.php', 'tutor/tutor.php' ],
				$subject->modules[ $module_name ][1]
			);
		}
	}

	/**
	 * Lost-password protection supports both Essential Addons plugin variants.
	 */
	public function test_essential_addons_lost_password_supports_pro(): void {
		$subject = new Main();
		$this->set_protected_property( $subject, 'active', false );
		$subject->load_modules();

		self::assertSame(
			[
				'essential-addons-elementor/essential_adons_elementor.php',
				'essential-addons-for-elementor-lite/essential_adons_elementor.php',
			],
			$subject->modules['Essential Addons Lost Password'][1]
		);
	}

	/**
	 * Test init_hooks() registers WP-CLI commands.
	 *
	 * @return void
	 */
	public function test_init_hooks_registers_wp_cli_command(): void {
		WP_CLI::reset();

		FunctionMocker::replace( '\HCaptcha\Helpers\Request::is_cli', true );

		$subject = new Main();
		$subject->init_hooks();

		do_action( 'cli_init' );

		self::assertSame( Commands::class, WP_CLI::$commands['hcaptcha'] ?? null );
	}

	/**
	 * Test init() and init_hooks().
	 *
	 * @param boolean        $logged_in                   User is logged in.
	 * @param string         $hcaptcha_off_when_logged_in Option 'hcaptcha_off_when_logged_in' is set.
	 * @param boolean|string $allowlisted                 Whether IP is allowlisted.
	 * @param boolean        $hcaptcha_active             Plugin should be active.
	 *
	 * @dataProvider dp_test_init
	 * @throws ReflectionException ReflectionException.
	 * @noinspection PhpUnitTestsInspection
	 */
	public function test_init_and_init_hooks( bool $logged_in, string $hcaptcha_off_when_logged_in, $allowlisted, bool $hcaptcha_active ): void {
		global $current_user;

		$hcaptcha = hcaptcha();

		update_option(
			'hcaptcha_settings',
			[
				'site_key'           => 'some site key',
				'secret_key'         => 'some secret key',
				'off_when_logged_in' => 'on' === $hcaptcha_off_when_logged_in ? [ 'on' ] : [],
			]
		);

		// Init plugin to update settings.
		do_action( 'plugins_loaded' );

		add_filter(
			'hcap_whitelist_ip',
			static function () use ( $allowlisted ) {
				return $allowlisted;
			}
		);

		// The plugin was loaded by codeception.
		self::assertTrue(
			in_array(
				$this->normalize_path( ABSPATH . 'wp-includes/pluggable.php' ),
				$this->normalize_path( get_included_files() ),
				true
			)
		);

		self::assertSame( Main::LOAD_PRIORITY, has_action( 'plugins_loaded', [ $hcaptcha, 'init_hooks' ] ) );
		self::assertSame( Main::LOAD_PRIORITY + 10, has_action( 'plugins_loaded', [ $hcaptcha, 'load_modules' ] ) );

		self::assertSame( 10, has_filter( 'wp_resource_hints', [ $hcaptcha, 'prefetch_hcaptcha_dns' ] ) );
		self::assertSame( 10, has_filter( 'wp_headers', [ $hcaptcha, 'csp_headers' ] ) );
		self::assertSame( 10, has_action( 'wp_head', [ $hcaptcha, 'print_inline_styles' ] ) );
		self::assertSame( 10, has_action( 'login_head', [ $hcaptcha, 'login_head' ] ) );
		self::assertSame( 0, has_action( 'wp_print_footer_scripts', [ $hcaptcha, 'print_footer_scripts' ] ) );

		self::assertInstanceOf( AutoVerify::class, $this->get_protected_property( $hcaptcha, 'auto_verify' ) );

		unset( $current_user );

		if ( $logged_in ) {
			wp_set_current_user( 1 );
		}

		$subject = new Main();
		$subject->init_hooks();

		self::assertSame(
			Main::LOAD_PRIORITY + 10,
			has_action( 'plugins_loaded', [ $subject, 'load_modules' ] )
		);
		self::assertSame(
			-PHP_INT_MAX,
			has_filter(
				'hcap_whitelist_ip',
				[ $subject, 'allowlist_ip' ]
			)
		);

		if ( $hcaptcha_active ) {
			self::assertSame( 10, has_filter( 'wp_resource_hints', [ $subject, 'prefetch_hcaptcha_dns' ] ) );
			self::assertSame( 10, has_filter( 'wp_headers', [ $subject, 'csp_headers' ] ) );
			self::assertSame( 10, has_action( 'wp_head', [ $subject, 'print_inline_styles' ] ) );
			self::assertSame( 10, has_action( 'login_head', [ $subject, 'login_head' ] ) );
			self::assertSame( 0, has_action( 'wp_print_footer_scripts', [ $subject, 'print_footer_scripts' ] ) );

			self::assertInstanceOf( AutoVerify::class, $this->get_protected_property( $subject, 'auto_verify' ) );
		} else {
			self::assertFalse( has_filter( 'wp_resource_hints', [ $subject, 'prefetch_hcaptcha_dns' ] ) );
			self::assertFalse( has_filter( 'wp_headers', [ $subject, 'csp_headers' ] ) );
			self::assertFalse( has_action( 'wp_head', [ $subject, 'print_inline_styles' ] ) );
			self::assertFalse( has_action( 'login_head', [ $subject, 'login_head' ] ) );
			self::assertFalse( has_action( 'wp_print_footer_scripts', [ $subject, 'print_footer_scripts' ] ) );

			self::assertNull( $this->get_protected_property( $subject, 'auto_verify' ) );
		}
	}

	/**
	 * Data provider for test_init().
	 *
	 * @return array[]
	 */
	public function dp_test_init(): array {
		return [
			'not logged in, not set, not allowlisted' => [ false, 'off', false, true ],
			'not logged in, set, not allowlisted'     => [ false, 'on', false, true ],
			'logged in, not set, not allowlisted'     => [ true, 'off', false, true ],
			'logged in, set, not allowlisted'         => [ true, 'on', false, false ],
			'not logged in, not set, allowlisted'     => [ false, 'off', true, false ],
			'not logged in, set, allowlisted'         => [ false, 'on', true, false ],
			'logged in, not set, allowlisted'         => [ true, 'off', true, false ],
			'logged in, set, allowlisted'             => [ true, 'on', true, false ],
		];
	}

	/**
	 * Test init() and init_hooks() on the Elementor Pro edit page.
	 *
	 * @param string  $elementor_pro_status Option 'elementor_pro_status' is set.
	 * @param array   $server               $_SERVER variable.
	 * @param array   $get                  $_GET variable.
	 * @param array   $post                 $_POST variable.
	 * @param boolean $hcaptcha_active      Plugin should be active.
	 *
	 * @dataProvider dp_test_init_and_init_hooks_on_elementor_pro_edit_page
	 * @noinspection PhpUnitTestsInspection
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_init_and_init_hooks_on_elementor_pro_edit_page(
		string $elementor_pro_status,
		array $server,
		array $get,
		array $post,
		bool $hcaptcha_active
	): void {
		global $current_user;

		add_filter(
			'hcap_whitelist_ip',
			static function () {
				return true;
			}
		);

		unset( $current_user );
		wp_set_current_user( 1 );

		if ( isset( $get['post'] ) ) {
			$get['post']           = self::factory()->post->create();
			$server['REQUEST_URI'] = wp_parse_url( admin_url( 'post.php' ), PHP_URL_PATH );
		}
		if ( isset( $get['preview_id'] ) ) {
			$get['preview_id']    = self::factory()->post->create();
			$get['preview_nonce'] = wp_create_nonce( 'post_preview_' . $get['preview_id'] );
		}
		if ( 'elementor_ajax' === ( $post['action'] ?? '' ) ) {
			$post['_nonce'] = wp_create_nonce( 'elementor_ajax' );
		}

		if ( 'on' === $elementor_pro_status ) {
			update_option( 'hcaptcha_settings', [ 'elementor_pro_status' => [ 'on' ] ] );
		} else {
			update_option( 'hcaptcha_settings', [ 'elementor_pro_status' => [] ] );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing
		$_SERVER = array_merge( $_SERVER, $server );
		$_GET    = array_merge( $_GET, $get );
		$_POST   = array_merge( $_POST, $post );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing

		$subject = new Main();
		$subject->init_hooks();

		self::assertSame(
			Main::LOAD_PRIORITY + 10,
			has_action( 'plugins_loaded', [ $subject, 'load_modules' ] )
		);
		self::assertSame(
			-PHP_INT_MAX,
			has_filter(
				'hcap_whitelist_ip',
				[ $subject, 'allowlist_ip' ]
			)
		);

		if ( $hcaptcha_active ) {
			self::assertSame( 10, has_filter( 'wp_resource_hints', [ $subject, 'prefetch_hcaptcha_dns' ] ) );
			self::assertSame( 10, has_filter( 'wp_headers', [ $subject, 'csp_headers' ] ) );
			self::assertSame( 10, has_action( 'wp_head', [ $subject, 'print_inline_styles' ] ) );
			self::assertSame( 10, has_action( 'login_head', [ $subject, 'login_head' ] ) );
			self::assertSame( 0, has_action( 'wp_print_footer_scripts', [ $subject, 'print_footer_scripts' ] ) );

			self::assertInstanceOf( AutoVerify::class, $this->get_protected_property( $subject, 'auto_verify' ) );
		} else {
			self::assertFalse( has_filter( 'wp_resource_hints', [ $subject, 'prefetch_hcaptcha_dns' ] ) );
			self::assertFalse( has_filter( 'wp_headers', [ $subject, 'csp_headers' ] ) );
			self::assertFalse( has_action( 'wp_head', [ $subject, 'print_inline_styles' ] ) );
			self::assertFalse( has_action( 'login_head', [ $subject, 'login_head' ] ) );
			self::assertFalse( has_action( 'wp_print_footer_scripts', [ $subject, 'print_footer_scripts' ] ) );

			self::assertNull( $this->get_protected_property( $subject, 'auto_verify' ) );
		}
	}

	/**
	 * Data provider for test_init_and_init_hooks_on_elementor_pro_edit_page().
	 *
	 * @return array
	 */
	public function dp_test_init_and_init_hooks_on_elementor_pro_edit_page(): array {
		return [
			'elementor option off' => [
				'off',
				[],
				[],
				[],
				false,
			],
			'request1'             => [
				'on',
				[ 'REQUEST_URI' => '/wp-admin/post.php?post=23&action=elementor' ],
				[
					'post'   => 23,
					'action' => 'elementor',
				],
				[],
				true,
			],
			'request2'             => [
				'on',
				[],
				[
					'preview_id'    => 23,
					'preview_nonce' => 'some',
					'preview'       => true,
				],
				[],
				true,
			],
			'request3'             => [
				'on',
				[],
				[],
				[ 'action' => 'elementor_ajax' ],
				true,
			],
			'other request'        => [
				'on',
				[],
				[],
				[ 'action' => 'some_ajax' ],
				false,
			],
		];
	}

	/**
	 * Test init_hooks() on a cron request.
	 *
	 * @return void
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_init_hooks_on_cron(): void {
		add_filter( 'wp_doing_cron', '__return_true' );
		$_GET = [ 'doing_wp_cron' => '1' ];

		$subject = new Main();

		$subject->init_hooks();

		$loaded_classes = $this->get_protected_property( $subject, 'loaded_classes' );

		self::assertTrue( class_exists( Settings::class, false ) );
		self::assertArrayHasKey( PluginStats::class, $loaded_classes );
		self::assertSame( 10, has_action( 'hcap_send_plugin_stats', [ $loaded_classes[ PluginStats::class ], 'send_plugin_stats' ] ) );

		// Action Scheduler runs these scheduled actions from WP-Cron too.
		self::assertSame( 10, has_action( 'action_scheduler_ensure_recurring_actions', [ $subject, 'register_recurring_actions' ] ) );
		self::assertFalse( has_action( 'plugins_loaded', [ $subject, 'load_modules' ] ) );
		self::assertSame( 10, has_action( MaxMindDb::UPDATE_ACTION, [ $loaded_classes[ MaxMindDb::class ], 'update_db' ] ) );
		self::assertSame( 10, has_action( DisposableEmail::UPDATE_ACTION, [ $loaded_classes[ DisposableEmail::class ], 'update_blocklist' ] ) );
		self::assertSame( 10, has_action( Events::CLEANUP_ACTION, [ Events::class, 'cleanup_trash' ] ) );

		$_GET['form'] = 'example';
		$subject      = new Main();
		$subject->init_hooks();
		self::assertSame( Main::LOAD_PRIORITY + 10, has_action( 'plugins_loaded', [ $subject, 'load_modules' ] ) );
		self::assertInstanceOf( FormSubmitTime::class, $subject->get( FormSubmitTime::class ) );
		$_GET = [];
	}

	/**
	 * Test prefetch_hcaptcha_dns().
	 */
	public function test_prefetch_hcaptcha_dns(): void {
		$urls     = [
			'//s.w.org',
		];
		$expected = [
			'//s.w.org',
			'https://js.hcaptcha.com',
		];

		$subject = new Main();

		self::assertSame( $urls, $subject->prefetch_hcaptcha_dns( $urls, 'some-type' ) );
		self::assertSame( $expected, $subject->prefetch_hcaptcha_dns( $urls, 'dns-prefetch' ) );

		add_filter( 'hcap_print_hcaptcha_scripts', '__return_false' );

		self::assertSame( $urls, $subject->prefetch_hcaptcha_dns( $urls, 'some-type' ) );
		self::assertSame( $urls, $subject->prefetch_hcaptcha_dns( $urls, 'dns-prefetch' ) );
	}

	/**
	 * Test that DNS prefetch follows the filtered API source.
	 */
	public function test_prefetch_hcaptcha_dns_with_custom_api_src(): void {
		$api_src_filter = static function (): string {
			return 'https://cdn.example.com/1/api.js';
		};

		add_filter( 'hcap_api_src', $api_src_filter );

		try {
			$subject = new Main();

			self::assertSame(
				[ 'https://cdn.example.com' ],
				$subject->prefetch_hcaptcha_dns( [], 'dns-prefetch' )
			);
		} finally {
			remove_filter( 'hcap_api_src', $api_src_filter );
		}
	}

	/**
	 * Test csp_headers().
	 *
	 * @param string $license         License level.
	 * @param bool   $allow_unsafe_js Whether unsafe JavaScript sources should be allowed.
	 *
	 * @dataProvider dp_test_csp_headers
	 *
	 * @return void
	 */
	public function test_csp_headers( string $license, bool $allow_unsafe_js ): void {
		$headers    = [
			'some_header' => 'some header content',
		];
		$expected   = $headers;
		$hcap_src   = 'https://hcaptcha.com https://*.hcaptcha.com';
		$script_src = $allow_unsafe_js ? "'unsafe-inline' 'unsafe-eval' $hcap_src" : $hcap_src;

		$expected['Content-Security-Policy'] =
			"script-src $script_src; " .
			"frame-src $hcap_src; " .
			"style-src $hcap_src; " .
			"connect-src $hcap_src; " .
			"default-src 'self'";

		$settings = Mockery::mock( Settings::class );
		$settings->shouldReceive( 'get_license' )->with()->once()->andReturn( $license );

		$subject = new Main();
		$this->set_protected_property( $subject, 'settings', $settings );

		// The 'hcap_add_csp_headers' filter is not added.
		self::assertSame( $headers, $subject->csp_headers( $headers ) );

		add_filter(
			'hcap_add_csp_headers',
			static function ( $add, $h ) use ( &$headers ) {
				return $h === $headers;
			},
			10,
			2
		);

		// The 'Content-Security-Policy' key is not in headers.
		self::assertSame( $headers, $subject->csp_headers( $headers ) );

		$headers = [
			'some_header'             => 'some header content',
			'Content-Security-Policy' => "default-src 'self'",
		];

		// The 'Content-Security-Policy' key is in headers.
		self::assertSame( $expected, $subject->csp_headers( $headers ) );
	}

	/**
	 * Data provider for test_csp_headers().
	 *
	 * @return array[]
	 */
	public function dp_test_csp_headers(): array {
		return [
			'Free'       => [ 'free', false ],
			'Pro'        => [ 'pro', false ],
			'Enterprise' => [ 'enterprise', true ],
		];
	}

	/**
	 * Test CSP parsing retains the restrictions a browser actually enforces.
	 *
	 * @dataProvider dp_test_parse_csp
	 *
	 * @param string $policy   Serialized policy.
	 * @param array  $expected Effective directives.
	 */
	public function test_parse_csp( string $policy, array $expected ): void {
		$subject = new Main();
		$parse   = $this->set_method_accessibility( $subject, 'parse_csp' );

		self::assertSame( $expected, $parse->invoke( $subject, $policy ) );
	}

	/**
	 * CSP parsing cases.
	 *
	 * @return array
	 */
	public function dp_test_parse_csp(): array {
		return [
			'valueless restrictions'      => [
				'sandbox; upgrade-insecure-requests; img-src; object-src; future-directive',
				[
					'sandbox'                   => [],
					'upgrade-insecure-requests' => [],
					'img-src'                   => [],
					'object-src'                => [],
					'future-directive'          => [],
				],
			],
			'first duplicate wins'        => [
				"script-src 'none'; script-src *",
				[ 'script-src' => [ "'none'" ] ],
			],
			'case insensitive duplicate'  => [
				"ScRiPt-SrC 'self'; SCRIPT-SRC *",
				[ 'script-src' => [ "'self'" ] ],
			],
			'empty first duplicate'       => [
				'img-src; IMG-SRC *',
				[ 'img-src' => [] ],
			],
			'ASCII whitespace'            => [
				" \tFRAME-SRC\t'self'  https://good.example\f;\r\n sandbox\t ",
				[
					'frame-src' => [ "'self'", 'https://good.example' ],
					'sandbox'   => [],
				],
			],
			'reporting and trusted types' => [
				"report-uri /csp; require-trusted-types-for 'script'; trusted-types app",
				[
					'report-uri'                => [ '/csp' ],
					'require-trusted-types-for' => [ "'script'" ],
					'trusted-types'             => [ 'app' ],
				],
			],
			'empty separators'            => [ '; ;', [] ],
		];
	}

	/**
	 * Test CSP augmentation keeps separate policies and unrelated headers.
	 */
	public function test_csp_headers_preserve_policy_intersection(): void {
		add_filter( 'hcap_add_csp_headers', '__return_true' );
		$subject = new Main();
		$headers = [
			'X-Test'                  => 'unchanged',
			'content-security-policy' => "script-src 'self'; sandbox",
			'Content-Security-Policy' => "script-src 'none'; SCRIPT-SRC *; img-src",
		];
		$result  = $subject->csp_headers( $headers );
		$parse   = $this->set_method_accessibility( $subject, 'parse_csp' );
		$parts   = explode( ', ', $result['Content-Security-Policy'] );

		self::assertSame( 'unchanged', $result['X-Test'] );
		self::assertArrayNotHasKey( 'content-security-policy', $result );
		self::assertCount( 2, $parts );
		$first  = $parse->invoke( $subject, $parts[0] );
		$second = $parse->invoke( $subject, $parts[1] );

		self::assertSame( [], $first['sandbox'] );
		self::assertSame( [], $second['img-src'] );
		self::assertContains( "'self'", $first['script-src'] );
		self::assertNotContains( "'self'", $second['script-src'] );
		self::assertNotContains( '*', $second['script-src'] );
		self::assertContains( 'https://hcaptcha.com', $second['script-src'] );
	}

	/**
	 * Test CSP augmentation does not union a serialized policy list.
	 */
	public function test_csp_headers_preserve_serialized_policy_list(): void {
		add_filter( 'hcap_add_csp_headers', '__return_true' );
		$subject = new Main();
		$result  = $subject->csp_headers( [ 'Content-Security-Policy' => "script-src 'self', script-src 'none'" ] );
		$parts   = explode( ', ', $result['Content-Security-Policy'] );

		self::assertCount( 2, $parts );
		self::assertStringContainsString( "'self'", $parts[0] );
		self::assertStringNotContainsString( "'self'", $parts[1] );
		self::assertStringContainsString( "'none'", $parts[1] );
	}

	/**
	 * Empty policy members must not impose new restrictions on allowed sources.
	 */
	public function test_csp_headers_ignore_empty_policy_members(): void {
		add_filter( 'hcap_add_csp_headers', '__return_true' );
		$subject = new Main();
		$policy  = "script-src https://cdn.example, ,\t";
		$plain   = $subject->csp_headers( [ 'Content-Security-Policy' => 'script-src https://cdn.example' ] );
		$result  = $subject->csp_headers( [ 'Content-Security-Policy' => ', ,' . $policy ] );

		self::assertSame( $plain, $result );
		self::assertSame(
			[ 'Content-Security-Policy' => '' ],
			$subject->csp_headers( [ 'Content-Security-Policy' => ", ,\t,\r\n" ] )
		);
	}

	/**
	 * The directive filter receives each independent policy as an array.
	 */
	public function test_csp_headers_filter_each_policy(): void {
		add_filter( 'hcap_add_csp_headers', '__return_true' );
		$seen = [];
		add_filter(
			'hcap_csp_headers',
			static function ( array $directives ) use ( &$seen ): array {
				$seen[]       = $directives;
				$directives[] = "object-src 'none'";

				return $directives;
			}
		);
		$result = ( new Main() )->csp_headers( [ 'Content-Security-Policy' => "script-src 'self', script-src 'none'" ] );

		self::assertCount( 2, $seen );
		self::assertStringContainsString( "'self'", $seen[0][0] );
		self::assertStringNotContainsString( "'self'", $seen[1][0] );
		self::assertSame( 2, substr_count( $result['Content-Security-Policy'], "object-src 'none'" ) );
	}

	/**
	 * Test print_inline_styles().
	 *
	 * @param string|false $custom_themes Custom themes option value.
	 * @param int          $delay         Delay showing hCaptcha.
	 *
	 * @dataProvider dp_test_print_inline_styles
	 * @noinspection CssUnusedSymbol
	 */
	public function test_print_inline_styles( $custom_themes, int $delay ): void {
		$license       = 'pro';
		$color         = 'on' === $custom_themes
			? '#555555'
			: 'initial';
		$bg            = 'on' === $custom_themes
			? '#f0f0f0'
			: 'initial';
		$config_params = 'on' === $custom_themes
			? [
				'theme' => [
					'palette'   => [
						'text' => [
							'body' => $color,
						],
					],
					'component' => [
						'checkbox' => [
							'main' => [
								'fill' => $bg,
							],
						],
					],
				],
			]
			: [];
		$load_msg      = 'If you see this message, hCaptcha failed to load due to site errors.';

		try {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			$encoded_params = json_encode( $config_params, JSON_THROW_ON_ERROR );
		} catch ( JsonException $e ) {
			$encoded_params = '';
		}

		update_option(
			'hcaptcha_settings',
			[
				'custom_themes' => $custom_themes ? [ $custom_themes ] : [],
				'config_params' => $encoded_params,
				'license'       => $license,
				'delay'         => $delay,
			]
		);

		$div_logo_url       = HCAPTCHA_URL . '/assets/images/hcaptcha-div-logo.svg';
		$div_logo_url_white = HCAPTCHA_URL . '/assets/images/hcaptcha-div-logo-white.svg';

		FunctionMocker::replace(
			'defined',
			static function ( $constant_name ) {
				return 'SCRIPT_DEBUG' === $constant_name;
			}
		);

		FunctionMocker::replace(
			'constant',
			static function ( $name ) {
				return 'SCRIPT_DEBUG' === $name;
			}
		);

		add_filter(
			'hcap_mode',
			static function () {
				return 'live';
			}
		);

		$expected = <<<CSS
	.h-captcha {
		position: relative;
		display: block;
		margin-bottom: 2rem;
		padding: 0;
		clear: both;
	}

	.h-captcha[data-size="normal"] {
		width: 302px;
		height: 76px;
	}

	.h-captcha[data-size="compact"] {
		width: 158px;
		height: 138px;
	}

	.h-captcha[data-size="invisible"] {
		display: none;
	}

	.h-captcha iframe {
		z-index: 1;
	}

	.h-captcha::before {
		content: "";
		display: block;
		position: absolute;
		top: 0;
		left: 0;
		background: url( $div_logo_url ) no-repeat;
		border: 1px solid transparent;
		border-radius: 4px;
		box-sizing: border-box;
	}

	.h-captcha::after {
		content: "$load_msg";
	    font-family: -apple-system, system-ui, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen, Ubuntu, "Helvetica Neue", Arial, sans-serif;
	    font-size: 10px;
	    font-weight: 500;
		position: absolute;
		top: 0;
		bottom: 0;
		left: 0;
		right: 0;
		box-sizing: border-box;
		color: var(--hcaptcha-error-color, #bf1722);
		opacity: 0;
	}

	html:not(:has(#hcaptcha-api)) .h-captcha.hcaptcha-api-delayed:not(:has(iframe))::after {
		content: "hCaptcha is waiting to load.";
		color: var(--hcaptcha-wait-color, #555);
		opacity: 1;
	}

	html:has(#hcaptcha-api) .h-captcha:not(:has(iframe))::after {
		animation: hcap-msg-fade-in .3s ease forwards;
		animation-delay: 2s;
	}
	
	.h-captcha:has(iframe)::after {
		animation: none;
		opacity: 0;
	}
	
	@keyframes hcap-msg-fade-in {
		to { opacity: 1; }
	}

	.h-captcha[data-size="normal"]::before {
		width: 302px;
		height: 76px;
		background-position: 93.8% 28%;
	}

	.h-captcha[data-size="normal"]::after {
		width: 302px;
	    height: 76px;
	    display: flex;
	    flex-wrap: wrap;
	    align-content: center;
        line-height: normal;
	    padding: 0 75px 0 10px;
	}

	.h-captcha[data-size="compact"]::before {
		width: 158px;
		height: 138px;
		background-position: 49.9% 78.8%;
	}

	.h-captcha[data-size="compact"]::after {
		width: 158px;
		height: 138px;
		text-align: center;
		line-height: normal;
		padding: 24px 10px 10px 10px;
	}

	.h-captcha[data-theme="light"]::before,
	body.is-light-theme .h-captcha[data-theme="auto"]::before,
	.h-captcha[data-theme="auto"]::before {
		background-color: #fafafa;
		border: 1px solid #e0e0e0;
	}

	.h-captcha[data-theme="dark"]::before,
	body.is-dark-theme .h-captcha[data-theme="auto"]::before,
	html.wp-dark-mode-active .h-captcha[data-theme="auto"]::before,
	html.drdt-dark-mode .h-captcha[data-theme="auto"]::before {
		background-image: url( $div_logo_url_white );
		background-repeat: no-repeat;
		background-color: #333;
		border: 1px solid #f5f5f5;
	}

	.h-captcha[data-theme="dark"]::after,
	body.is-dark-theme .h-captcha[data-theme="auto"]::after,
	html.wp-dark-mode-active .h-captcha[data-theme="auto"]::after,
	html.drdt-dark-mode .h-captcha[data-theme="auto"]::after {
		--hcaptcha-error-color: #ff9999;
		--hcaptcha-wait-color: #f5f5f5;
	}

	@media (prefers-color-scheme: dark) {
		body:not(.is-light-theme) .h-captcha[data-theme="auto"]::after {
			--hcaptcha-error-color: #ff9999;
			--hcaptcha-wait-color: #f5f5f5;
		}

		.h-captcha[data-theme="auto"]::before {
			background-image: url( http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/hcaptcha-div-logo-white.svg );
			background-repeat: no-repeat;
			background-color: #333;
			border: 1px solid #f5f5f5;			
		}
	}

	.h-captcha[data-theme="custom"]::before {
		background-color: $bg;
	}

	.h-captcha[data-size="invisible"]::before,
	.h-captcha[data-size="invisible"]::after {
		display: none;
	}

	.h-captcha iframe {
		position: relative;
	}

	div[style*="z-index: 2147483647"] div[style*="border-width: 11px"][style*="position: absolute"][style*="pointer-events: none"] {
		border-style: none;
	}

	p.hcaptcha-invisible-disclosure {
		padding: 0.5rem;
		margin-bottom: 2rem !important;
	}

	.h-captcha[data-theme="light"] + p.hcaptcha-invisible-disclosure,
	body.is-light-theme .h-captcha[data-theme="auto"] + p.hcaptcha-invisible-disclosure,
	.h-captcha[data-theme="auto"] + p.hcaptcha-invisible-disclosure {
		color: #333;
		background-color: #fafafa;
		border: 1px solid #e0e0e0;
	}

	.h-captcha[data-theme="dark"] + p.hcaptcha-invisible-disclosure,
	body.is-dark-theme .h-captcha[data-theme="auto"] + p.hcaptcha-invisible-disclosure,
	html.wp-dark-mode-active .h-captcha[data-theme="auto"] + p.hcaptcha-invisible-disclosure,
	html.drdt-dark-mode .h-captcha[data-theme="auto"] + p.hcaptcha-invisible-disclosure {
		color: #f5f5f5;
		background-color: #333;
		border: 1px solid #f5f5f5;
	}

	body.is-light-theme .h-captcha[data-theme="auto"] + p.hcaptcha-invisible-disclosure a {
		color: inherit;
	}

	.h-captcha[data-theme="dark"] + p.hcaptcha-invisible-disclosure a,
	body.is-dark-theme .h-captcha[data-theme="auto"] + p.hcaptcha-invisible-disclosure a,
	html.wp-dark-mode-active .h-captcha[data-theme="auto"] + p.hcaptcha-invisible-disclosure a,
	html.drdt-dark-mode .h-captcha[data-theme="auto"] + p.hcaptcha-invisible-disclosure a {
		color: #f5f5f5;
	}

	@media (prefers-color-scheme: dark) {
		.h-captcha[data-theme="auto"] + p.hcaptcha-invisible-disclosure {
			color: #f5f5f5;
			background-color: #333;
			border: 1px solid #f5f5f5;
		}

		.h-captcha[data-theme="auto"] + p.hcaptcha-invisible-disclosure a {
			color: #f5f5f5;
		}
	}

	.h-captcha[data-theme="custom"] + p.hcaptcha-invisible-disclosure,
	.h-captcha[data-theme="custom"] + p.hcaptcha-invisible-disclosure a {
		color: $color;
		background-color: $bg;
	}
CSS;

		$expected = "<style>\n$expected\n</style>\n";

		$subject = new Main();

		$subject->init_hooks();

		ob_start();

		$subject->print_inline_styles();

		self::assertSame( $expected, ob_get_clean() );
	}

	/**
	 * Data provider for test_print_inline_styles().
	 *
	 * @return array
	 */
	public function dp_test_print_inline_styles(): array {
		return [
			[ false, -100 ],
			[ 'on', 0 ],
		];
	}

	/**
	 * Test print_inline_styles() when prohibited.
	 *
	 * @return void
	 */
	public function test_print_inline_styles_when_prohibited(): void {
		add_filter( 'hcap_print_hcaptcha_scripts', '__return_false' );

		$subject = new Main();

		$subject->init_hooks();

		ob_start();

		$subject->print_inline_styles();

		self::assertSame( '', ob_get_clean() );
	}

	/**
	 * Test print_inline_styles() when the delay API event is set.
	 *
	 * @return void
	 */
	public function test_print_inline_styles_with_delay_api_event(): void {
		$delay_api_event_filter = static function () {
			return 'hcap:load-api';
		};

		add_filter( 'hcap_delay_api_event', $delay_api_event_filter );
		update_option(
			'hcaptcha_settings',
			[
				'delay' => 0,
			]
		);

		try {
			$subject = new Main();

			$subject->init_hooks();

			ob_start();

			$subject->print_inline_styles();

			$styles = ob_get_clean();

			self::assertStringContainsString(
				'html:not(:has(#hcaptcha-api)) .h-captcha.hcaptcha-api-delayed:not(:has(iframe))::after{content:"hCaptcha is waiting to load.";color:var(--hcaptcha-wait-color,#555);opacity:1}',
				$styles
			);
			self::assertStringContainsString(
				'html:has(#hcaptcha-api) .h-captcha:not(:has(iframe))::after{animation:hcap-msg-fade-in .3s ease forwards;animation-delay:2s}',
				$styles
			);
			self::assertStringContainsString( 'If you see this message', $styles );
			self::assertStringNotContainsString( 'visibility:hidden', $styles );
		} finally {
			remove_filter( 'hcap_delay_api_event', $delay_api_event_filter );
		}
	}

	/**
	 * Test login_head().
	 *
	 * @noinspection CssUnusedSymbol
	 */
	public function test_login_head(): void {
		FunctionMocker::replace(
			'defined',
			static function ( $constant_name ) {
				return 'SCRIPT_DEBUG' === $constant_name;
			}
		);

		FunctionMocker::replace(
			'constant',
			static function ( $name ) {
				return 'SCRIPT_DEBUG' === $name;
			}
		);

		$expected = <<<'CSS'
	@media (max-width: 349px) {
		.h-captcha {
			display: flex;
			justify-content: center;
		}
		.h-captcha[data-size="normal"] {
			scale: calc(270 / 302);
		    transform: translate(-20px, 0);
		}
	}

	@media (min-width: 350px) {
		body #login {
			width: 350px;
			box-sizing: content-box;
		}
	}
CSS;

		$expected = "<style>\n$expected\n</style>\n";

		$subject = new Main();

		ob_start();

		$subject->login_head();

		self::assertSame( $expected, ob_get_clean() );
	}

	/**
	 * Test login_head() when prohibited.
	 *
	 * @return void
	 */
	public function test_login_head_when_prohibited(): void {
		add_filter( 'hcap_print_hcaptcha_scripts', '__return_false' );

		$subject = new Main();

		ob_start();

		$subject->login_head();

		self::assertSame( '', ob_get_clean() );
	}

	/**
	 * Test get_api_url().
	 *
	 * @param string $api_host API host.
	 * @param string $expected Expected value.
	 *
	 * @return void
	 * @dataProvider dp_test_get_api_url
	 */
	public function test_get_api_url( string $api_host, string $expected ): void {
		// Seed previously approved hosts independently of the current user's permissions.
		SettingsStorage::update(
			[
				'api_host' => $api_host,
			]
		);

		$subject = new Main();

		$subject->init_hooks();

		self::assertSame( $expected, $subject->get_api_url() );
	}

	/**
	 * Data provider for test_get_api_url().
	 *
	 * @return array
	 * @noinspection HttpUrlsUsage
	 */
	public function dp_test_get_api_url(): array {
		return [
			[ '', 'https://js.hcaptcha.com/1/api.js' ],
			[ ' ', 'https://js.hcaptcha.com/1/api.js' ],
			[ 'cn1.hcaptcha.com', 'https://cn1.hcaptcha.com/1/api.js' ],
			[ 'http://cn1.hcaptcha.com', 'https://cn1.hcaptcha.com/1/api.js' ],
			[ 'https://cn1.hcaptcha.com', 'https://cn1.hcaptcha.com/1/api.js' ],
			[ 'https://captcha.customer.example/', 'https://captcha.customer.example/1/api.js' ],
			[ "x'+alert(document.domain)+'", 'https://js.hcaptcha.com/1/api.js' ],
			[ 'https://js.hcaptcha.com@attacker.example', 'https://js.hcaptcha.com/1/api.js' ],
			[ 'captcha.customer.example/path', 'https://js.hcaptcha.com/1/api.js' ],
		];
	}

	/**
	 * Test get_api_src().
	 *
	 * @return void
	 */
	public function test_get_api_src(): void {
		// Seed previously approved hosts independently of the current user's permissions.
		SettingsStorage::update(
			[
				'recaptcha_compat_off' => [ 'on' ],
				'custom_themes'        => [ 'on' ],
				'asset_host'           => 'assets-cn1.hcaptcha.com',
				'endpoint'             => 'cn1.hcaptcha.com',
				'host'                 => 'cn1.hcaptcha.com',
				'image_host'           => 'imgs-cn1.hcaptcha.com',
				'report_api'           => 'reportapi-cn1.hcaptcha.com',
				'sentry'               => 'cn1.hcaptcha.com',
				'mode'                 => 'live',
				'license'              => 'pro',
			]
		);

		$expected = 'https://js.hcaptcha.com/1/api.js?onload=hCaptchaOnLoad&render=explicit&recaptchacompat=off&custom=true&assethost=https%3A%2F%2Fassets-cn1.hcaptcha.com&endpoint=https%3A%2F%2Fcn1.hcaptcha.com&host=https%3A%2F%2Fcn1.hcaptcha.com&imghost=https%3A%2F%2Fimgs-cn1.hcaptcha.com&reportapi=https%3A%2F%2Freportapi-cn1.hcaptcha.com&sentry=https%3A%2F%2Fcn1.hcaptcha.com';

		$subject = new Main();

		$subject->init_hooks();

		self::assertSame( $expected, $subject->get_api_src() );
	}

	/**
	 * Test get_verify_url().
	 *
	 * @param string $backend  Backend.
	 * @param string $expected Expected value.
	 *
	 * @return void
	 * @dataProvider dp_test_get_verify_url
	 */
	public function test_get_verify_url( string $backend, string $expected ): void {
		SettingsStorage::update( [ 'backend' => $backend ] );

		$subject = new Main();

		$subject->init_hooks();

		self::assertSame( $expected, $subject->get_verify_url() );
	}

	/**
	 * Data provider for test_get_verify_url().
	 *
	 * @return array
	 * @noinspection HttpUrlsUsage
	 */
	public function dp_test_get_verify_url(): array {
		return [
			[ '', 'https://api.hcaptcha.com/siteverify' ],
			[ ' ', 'https://api.hcaptcha.com/siteverify' ],
			[ 'cn1.hcaptcha.com', 'https://cn1.hcaptcha.com/siteverify' ],
			[ 'http://cn1.hcaptcha.com', 'https://cn1.hcaptcha.com/siteverify' ],
			[ 'https://cn1.hcaptcha.com', 'https://cn1.hcaptcha.com/siteverify' ],
		];
	}

	/**
	 * Test get_check_site_config_url().
	 *
	 * @param string $backend  Backend.
	 * @param string $expected Expected value.
	 *
	 * @return void
	 * @dataProvider dp_test_get_check_site_config_url
	 */
	public function test_get_check_site_config_url( string $backend, string $expected ): void {
		SettingsStorage::update( [ 'backend' => $backend ] );

		$subject = new Main();

		$subject->init_hooks();

		self::assertSame( $expected, $subject->get_check_site_config_url() );
	}

	/**
	 * Data provider for test_get_check_site_config_url().
	 *
	 * @return array
	 * @noinspection HttpUrlsUsage
	 */
	public function dp_test_get_check_site_config_url(): array {
		return [
			[ '', 'https://api.hcaptcha.com/checksiteconfig' ],
			[ ' ', 'https://api.hcaptcha.com/checksiteconfig' ],
			[ 'cn1.hcaptcha.com', 'https://cn1.hcaptcha.com/checksiteconfig' ],
			[ 'http://cn1.hcaptcha.com', 'https://cn1.hcaptcha.com/checksiteconfig' ],
			[ 'https://cn1.hcaptcha.com', 'https://cn1.hcaptcha.com/checksiteconfig' ],
		];
	}

	/**
	 * WordPress resolves adapter dependencies in the head even for footer scripts.
	 */
	public function test_register_script_before_adapters(): void {
		add_filter( 'hcap_activate', '__return_true' );
		$subject = new Main();
		$subject->init_hooks();
		wp_deregister_script( Main::HANDLE );
		self::assertSame( 0, has_action( 'wp_enqueue_scripts', [ $subject, 'register_script' ] ) );
		self::assertSame( 0, has_action( 'admin_enqueue_scripts', [ $subject, 'register_script' ] ) );
		self::assertSame( 0, has_action( 'login_enqueue_scripts', [ $subject, 'register_script' ] ) );

		$subject->register_script();
		self::assertTrue( wp_script_is( Main::HANDLE, 'registered' ) );
		self::assertFalse( wp_script_is( Main::HANDLE ) );
		wp_enqueue_script( 'hcaptcha-test-adapter', '/test.js', [ Main::HANDLE ], '1.0', true );
		$subject->form_shown = false;
		ob_start();
		$subject->print_footer_scripts();
		ob_end_clean();
		self::assertFalse( wp_script_is( 'hcaptcha-test-adapter' ) );
	}

	/**
	 * Test print_footer_scripts().
	 *
	 * @param string|false $compat              Compat option value.
	 * @param string|false $language            Language option value.
	 * @param string|false $custom_themes       Compat option value.
	 * @param string       $expected_script_src Expected script source.
	 *
	 * @dataProvider dp_test_print_footer_scripts
	 * @noinspection BadExpressionStatementJS
	 */
	public function test_print_footer_scripts( $compat, $language, $custom_themes, string $expected_script_src ): void {
		FunctionMocker::replace(
			'defined',
			static function ( $constant_name ) {
				return 'SCRIPT_DEBUG' === $constant_name;
			}
		);

		FunctionMocker::replace(
			'constant',
			static function ( $name ) {
				return 'SCRIPT_DEBUG' === $name;
			}
		);

		$hcaptcha = hcaptcha();

		$hcaptcha->form_shown = true;
		$encoded_script_src   = str_replace( '&', '\\u0026', $expected_script_src );

		$expected_scripts = "
	( () => {
		'use strict';

		let loaded = false,
			scrolled = false,
			timerId;

		function load() {
			if ( loaded ) {
				return;
			}

			loaded = true;
			clearTimeout( timerId );

			window.removeEventListener( 'touchstart', load );
			document.body.removeEventListener( 'mouseenter', load );
			document.body.removeEventListener( 'click', load );
			window.removeEventListener( 'keydown', load );
			window.removeEventListener( 'scroll', scrollHandler );

			const t = document.getElementsByTagName( 'script' )[0];
			const s = document.createElement( 'script' );
			s.type  = 'text/javascript';
			s.id = 'hcaptcha-api';

			// noinspection JSAnnotator
			const scriptArgs = {\"src\":\"$encoded_script_src\"};
			for ( const [ key, value ] of Object.entries( scriptArgs ) ) {
				if ( 'data' === key ) {
					for ( const [ dataKey, dataValue ] of Object.entries( value ) ) {
						s.setAttribute( 'data-' + dataKey, dataValue );
					}
					continue;
				}
				s[ key ] = value;
			}
			s.async = true;
			t.parentNode.insertBefore( s, t );
		}

		function scrollHandler() {
			if ( ! scrolled ) {
				// Ignore the first scroll event, which can be on page load.
				scrolled = true;
				return;
			}

			load();
		}

		document.addEventListener( 'hCaptchaBeforeAPI', function() {
			// noinspection JSAnnotator
			const delay = -100;

			if ( delay >= 0 ) {
				timerId = setTimeout( load, delay );
			}

			const options = { passive: true };

			window.addEventListener( 'touchstart', load, options );
			document.body.addEventListener( 'mouseenter', load );
			document.body.addEventListener( 'click', load );
			window.addEventListener( 'keydown', load );
			window.addEventListener( 'scroll', scrollHandler, options );
		} );
	} )();
";

		$expected_scripts = "<script>$expected_scripts</script>\n";

		$site_key      = 'some site key';
		$secret_key    = 'some secret key';
		$theme         = 'light';
		$size          = 'normal';
		$language      = $language ?: 'en';
		$params        = [
			'sitekey' => $site_key,
			'theme'   => $theme,
			'size'    => $size,
			'hl'      => $language,
		];
		$config_params = 'on' === $custom_themes ? [ 'theme' => [ 'some theme' ] ] : [];
		$params        = array_merge( $params, $config_params );

		try {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			$encoded_params = json_encode( $params, JSON_THROW_ON_ERROR );
		} catch ( JsonException $e ) {
			$encoded_params = '';
		}

		try {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			$encoded_config_params = json_encode( $config_params, JSON_THROW_ON_ERROR );
		} catch ( JsonException $e ) {
			$encoded_config_params = '';
		}

		$expected_inline = 'var HCaptchaMainObject = ' . wp_json_encode( [ 'params' => $encoded_params ] ) . ';';

		update_option(
			'hcaptcha_settings',
			[
				'recaptcha_compat_off' => $compat ? [ $compat ] : [],
				'language'             => $language,
				'site_key'             => $site_key,
				'secret_key'           => $secret_key,
				'mode'                 => 'live',
				'theme'                => $theme,
				'size'                 => $size,
				'custom_themes'        => $custom_themes ? [ $custom_themes ] : [],
				'config_params'        => $encoded_config_params,
				'delay'                => -100,
				'license'              => 'pro',
			]
		);

		wp_deregister_script( 'hcaptcha' );

		$hcaptcha->init_hooks();

		ob_start();
		do_action( 'wp_print_footer_scripts' );
		$scripts = ob_get_clean();

		self::assertTrue( wp_script_is( 'hcaptcha' ) );

		$script = wp_scripts()->registered['hcaptcha'];
		self::assertSame( HCAPTCHA_URL . '/assets/js/apps/hcaptcha.js', $script->src );
		self::assertSame( [ 'wp-hooks' ], $script->deps );
		self::assertSame( HCAPTCHA_VERSION, $script->ver );
		self::assertSame( [ 'group' => 1 ], $script->extra );
		self::assertNotFalse( strpos( $scripts, $expected_inline ) );

		self::assertNotFalse( strpos( $scripts, $expected_scripts ) );
	}

	/**
	 * Test print_footer_scripts when blocked by filter.
	 *
	 * @return void
	 */
	public function test_print_footer_script_when_blocked_by_filter(): void {
		add_filter( 'hcap_activate', '__return_true' );
		add_filter( 'hcap_print_hcaptcha_scripts', '__return_false' );

		$subject = new Main();

		$subject->init_hooks();

		ob_start();
		do_action( 'wp_print_footer_scripts' );
		$scripts = ob_get_clean();

		self::assertNotFalse( strpos( $scripts, 'var HCaptchaMainObject = ' ) );
		self::assertFalse( strpos( $scripts, 'api.js' ) );
	}

	/**
	 * Test print_footer_scripts() without settings.
	 *
	 * @return void
	 */
	public function test_print_footer_scripts_without_settings(): void {
		$subject = new Main();

		$subject->form_shown = true;

		ob_start();
		$subject->print_footer_scripts();
		$scripts = ob_get_clean();

		self::assertSame( '', $scripts );
		self::assertFalse( wp_script_is( Main::HANDLE ) );
	}

	/**
	 * Test print_footer_scripts() when the delay API selector is set.
	 *
	 * @return void
	 */
	public function test_print_footer_scripts_with_delay_api_selector(): void {
		$selector = '.hcaptcha-widget';

		add_filter(
			'hcap_delay_api_selector',
			static function () use ( $selector ) {
				return $selector;
			}
		);

		$hcaptcha = hcaptcha();

		$hcaptcha->form_shown = true;

		$hcaptcha->init_hooks();

		ob_start();
		do_action( 'wp_print_footer_scripts' );
		$scripts = ob_get_clean();

		// Inline object must still be present.
		self::assertNotFalse( strpos( $scripts, 'var HCaptchaMainObject = ' ) );

		// Inline loader script must be present with selector, IntersectionObserver, and both script URLs.
		self::assertNotFalse( strpos( $scripts, $selector ) );
		self::assertNotFalse( strpos( $scripts, 'IntersectionObserver' ) );
		self::assertNotFalse( strpos( $scripts, 'hcaptcha.js' ) );
		self::assertNotFalse( strpos( $scripts, 'hooks' ) );
	}

	/**
	 * Test print_footer_scripts() with built-in form interaction.
	 *
	 * @return void
	 */
	public function test_print_footer_scripts_with_form_interaction(): void {
		$delay_api_event_filter = static function () {
			return true;
		};

		add_filter( 'hcap_delay_api_event', $delay_api_event_filter );

		try {
			$hcaptcha = hcaptcha();

			$hcaptcha->form_shown = true;

			$hcaptcha->init_hooks();

			ob_start();
			do_action( 'wp_print_footer_scripts' );
			$scripts = ob_get_clean();

			self::assertNotFalse( strpos( $scripts, 'var HCaptchaMainObject = ' ) );
			self::assertNotFalse( strpos( $scripts, '"formInteractionEvent":"hCaptchaFormInteraction"' ) );
			self::assertNotFalse( strpos( $scripts, 'const delayApiEvent="hCaptchaFormInteraction";' ) );
			self::assertNotFalse(
				strpos(
					$scripts,
					"document.addEventListener('hCaptchaBeforeAPI',function(){document.addEventListener(delayApiEvent,load)})"
				)
			);
			self::assertNotFalse( strpos( $scripts, 'api.js' ) );
			self::assertFalse( strpos( $scripts, 'setTimeout' ) );
			self::assertFalse( strpos( $scripts, 'touchstart' ) );
			self::assertFalse( strpos( $scripts, 'mouseenter' ) );
			self::assertFalse( strpos( $scripts, 'keydown' ) );
			self::assertFalse( strpos( $scripts, 'scrollHandler' ) );
		} finally {
			remove_filter( 'hcap_delay_api_event', $delay_api_event_filter );
		}
	}

	/**
	 * Test print_footer_scripts() with a custom delay API event.
	 *
	 * @return void
	 */
	public function test_print_footer_scripts_with_custom_delay_api_event(): void {
		$delay_api_event        = 'hcap-load-api';
		$delay_api_event_filter = static function () use ( $delay_api_event ) {
			return $delay_api_event;
		};

		add_filter( 'hcap_delay_api_event', $delay_api_event_filter );

		try {
			$hcaptcha = hcaptcha();

			$hcaptcha->form_shown = true;

			$hcaptcha->init_hooks();

			ob_start();
			do_action( 'wp_print_footer_scripts' );
			$scripts = ob_get_clean();

			self::assertNotFalse( strpos( $scripts, 'var HCaptchaMainObject = ' ) );
			self::assertFalse( strpos( $scripts, '"formInteractionEvent"' ) );
			self::assertNotFalse( strpos( $scripts, 'const delayApiEvent="hcap-load-api";' ) );
			self::assertNotFalse(
				strpos(
					$scripts,
					"document.addEventListener('hCaptchaBeforeAPI',function(){document.addEventListener(delayApiEvent,load)})"
				)
			);
			self::assertNotFalse( strpos( $scripts, 'api.js' ) );
			self::assertFalse( strpos( $scripts, 'setTimeout' ) );
		} finally {
			remove_filter( 'hcap_delay_api_event', $delay_api_event_filter );
		}
	}

	/**
	 * Data provider for test_print_footer_scripts().
	 *
	 * @return array
	 */
	public function dp_test_print_footer_scripts(): array {
		return [
			'no options'         => [
				false,
				false,
				false,
				'https://js.hcaptcha.com/1/api.js?onload=hCaptchaOnLoad&render=explicit',
			],
			'empty options'      => [
				'',
				'',
				'',
				'https://js.hcaptcha.com/1/api.js?onload=hCaptchaOnLoad&render=explicit',
			],
			'compat only'        => [
				'on',
				false,
				false,
				'https://js.hcaptcha.com/1/api.js?onload=hCaptchaOnLoad&render=explicit&recaptchacompat=off',
			],
			'language only'      => [
				false,
				'ru',
				false,
				'https://js.hcaptcha.com/1/api.js?onload=hCaptchaOnLoad&render=explicit',
			],
			'custom themes only' => [
				false,
				false,
				'on',
				'https://js.hcaptcha.com/1/api.js?onload=hCaptchaOnLoad&render=explicit&custom=true',
			],
			'all options'        => [
				'on',
				'ru',
				'on',
				'https://js.hcaptcha.com/1/api.js?onload=hCaptchaOnLoad&render=explicit&recaptchacompat=off&custom=true',
			],
		];
	}

	/**
	 * Test allow_honeypot_and_fst().
	 *
	 * @return void
	 */
	public function test_allow_honeypot_and_fst(): void {
		$source  = [ 'contact-form-7/wp-contact-form-7.php' ];
		$form_id = 177;

		$subject = new Main();

		$subject->init_hooks();
		$subject->load_modules();

		self::assertSame( 'on', hcaptcha()->settings()->get( 'honeypot' ) );
		self::assertSame( 'on', hcaptcha()->settings()->get( 'set_min_submit_time' ) );

		self::assertTrue( $subject->allow_honeypot_and_fst( true, $source, $form_id ) );

		self::assertSame( 'on', hcaptcha()->settings()->get( 'honeypot' ) );
		self::assertSame( 'on', hcaptcha()->settings()->get( 'set_min_submit_time' ) );

		self::assertFalse( $subject->allow_honeypot_and_fst( true, [ 'unsupported source' ], $form_id ) );

		\HCaptcha\Helpers\HCaptcha::form( [ 'id' => [ 'source' => [ 'unsupported source' ] ] ] );

		self::assertSame( 'on', hcaptcha()->settings()->get( 'honeypot' ) );
		self::assertSame( 'on', hcaptcha()->settings()->get( 'set_min_submit_time' ) );
	}

	/**
	 * Test denylist_ip().
	 *
	 * @param mixed        $denylisted_ips Settings.
	 * @param string|false $client_ip      Client IP.
	 * @param bool         $expected       Expected result.
	 *
	 * @dataProvider dp_test_denylist_ip
	 * @return void
	 */
	public function test_denylist_ip( $denylisted_ips, $client_ip, bool $expected ): void {
		update_option( 'hcaptcha_settings', [ 'blacklisted_ips' => $denylisted_ips ] );

		$subject = new Main();

		$subject->init_hooks();

		self::assertSame( $expected, $subject->denylist_ip( false, $client_ip ) );
	}

	/**
	 * Data provider for test_denylist_ip().
	 *
	 * @return array
	 */
	public function dp_test_denylist_ip(): array {
		return [
			'IPv6 outside IPv4 range'     => [ '38.0.0.0-38.255.255.255', '2600::1', false ],
			'numeric packed outsider'     => [ '49.101.49.48-49.101.49.48', '49.48.69.57', false ],
			'numeric packed endpoint'     => [ '49.101.49.48-49.101.49.48', '49.101.49.48', true ],
			'no settings, local ip'       => [ '', false, false ],
			'some ips, local ip'          => [ " 4444444.777.2 \r\n 220.45.45.1 \r\n", false, false ],
			'some ips, not matching ip'   => [ " 4444444.777.2 \r\n 220.45.45.1 \r\n", '220.45.45.2', false ],
			'some ips, matching ip'       => [ " 4444444.777.2 \r\n 220.45.45.1 \r\n", '220.45.45.1', true ],
			'some ips, matching wrong ip' => [ " 4444444.777.2 \r\n 220.45.45.1 \r\n", '4444444.777.2', false ],
			'with local, local ip'        => [ " 4444444.777.2 \r\n 220.45.45.1 \r\n127.0.0.1\r\n", '127.0.0.1', true ],
		];
	}

	/**
	 * Test allowlist_ip().
	 *
	 * @param mixed        $allowlisted_ips Settings.
	 * @param string|false $client_ip       Client IP.
	 * @param bool         $expected        Expected result.
	 *
	 * @dataProvider dp_test_allowlist_ip
	 * @return void
	 */
	public function test_allowlist_ip( $allowlisted_ips, $client_ip, bool $expected ): void {
		update_option( 'hcaptcha_settings', [ 'whitelisted_ips' => $allowlisted_ips ] );

		$subject = new Main();

		$subject->init_hooks();

		self::assertSame( $expected, $subject->allowlist_ip( false, $client_ip ) );
	}

	/**
	 * Data provider for test_allowlist_ip().
	 *
	 * @return array
	 */
	public function dp_test_allowlist_ip(): array {
		return [
			'IPv6 outside IPv4 range'     => [ '38.0.0.0-38.255.255.255', '2600::1', false ],
			'numeric packed outsider'     => [ '49.101.49.48-49.101.49.48', '49.48.69.57', false ],
			'numeric packed endpoint'     => [ '49.101.49.48-49.101.49.48', '49.101.49.48', true ],
			'no settings, local ip'       => [ '', false, false ],
			'some ips, local ip'          => [ " 4444444.777.2 \r\n 220.45.45.1 \r\n", false, false ],
			'some ips, not matching ip'   => [ " 4444444.777.2 \r\n 220.45.45.1 \r\n", '220.45.45.2', false ],
			'some ips, matching ip'       => [ " 4444444.777.2 \r\n 220.45.45.1 \r\n", '220.45.45.1', true ],
			'some ips, matching wrong ip' => [ " 4444444.777.2 \r\n 220.45.45.1 \r\n", '4444444.777.2', false ],
			'with local, local ip'        => [ " 4444444.777.2 \r\n 220.45.45.1 \r\n127.0.0.1\r\n", '127.0.0.1', true ],
		];
	}

	/**
	 * Test country code normalization and reader failures.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_get_client_country_code(): void {
		$client_ip = '203.0.113.40';
		$error_ip  = '203.0.113.41';

		self::$geoip_country_by_ip = [
			$client_ip => ' us ',
			$error_ip  => '__throw__',
		];
		$this->init_geoip_reader_mock();

		$maxmind_db_path_filter = static function () {
			return __FILE__;
		};
		add_filter( 'hcap_maxmind_db_path', $maxmind_db_path_filter );

		try {
			$subject = new Main();
			$method  = $this->set_method_accessibility( $subject, 'get_client_country_code' );

			self::assertSame( 'US', $method->invoke( $subject, $client_ip ) );
			self::assertSame( '', $method->invoke( $subject, $error_ip ) );
		} finally {
			remove_filter( 'hcap_maxmind_db_path', $maxmind_db_path_filter );
			self::$geoip_country_by_ip = [];
		}
	}

	/**
	 * Test denylist by country.
	 *
	 * @param array  $denylisted_countries Settings.
	 * @param string $country              Country code.
	 * @param bool   $expected             Expected result.
	 *
	 * @dataProvider        dp_test_denylist_country
	 * @return void
	 */
	public function test_denylist_country( array $denylisted_countries, string $country, bool $expected ): void {
		update_option( 'hcaptcha_settings', [ 'blacklisted_countries' => $denylisted_countries ] );
		$this->init_geoip_reader_mock();

		$client_ip = '203.0.113.10';

		self::$geoip_country_by_ip = [ $client_ip => $country ];

		$maxmind_db_path_filter = static function () {
			return __FILE__;
		};

		add_filter(
			'hcap_maxmind_db_path',
			$maxmind_db_path_filter
		);

		try {
			$subject = new Main();

			$subject->init_hooks();

			self::assertSame( $expected, $subject->denylist_ip( false, $client_ip ) );
		} finally {
			remove_filter( 'hcap_maxmind_db_path', $maxmind_db_path_filter );
			self::$geoip_country_by_ip = [];
		}
	}

	/**
	 * Data provider for test_denylist_country().
	 *
	 * @return array
	 */
	public function dp_test_denylist_country(): array {
		return [
			'empty countries'             => [ [], 'US', false ],
			'not matching country'        => [ [ 'US', 'DE' ], 'FR', false ],
			'matching country'            => [ [ 'US', 'DE' ], 'US', true ],
			'matching lower case country' => [ [ 'US', 'DE' ], 'de', true ],
			'invalid country code'        => [ [ 'US', 'DE' ], 'USA', false ],
		];
	}

	/**
	 * Test allowlist by country.
	 *
	 * @param array  $allowlisted_countries Settings.
	 * @param string $country               Country code.
	 * @param bool   $expected              Expected result.
	 *
	 * @dataProvider dp_test_allowlist_country
	 * @return void
	 */
	public function test_allowlist_country( array $allowlisted_countries, string $country, bool $expected ): void {
		update_option( 'hcaptcha_settings', [ 'whitelisted_countries' => $allowlisted_countries ] );
		$this->init_geoip_reader_mock();

		$client_ip = '203.0.113.20';

		self::$geoip_country_by_ip = [ $client_ip => $country ];

		$maxmind_db_path_filter = static function () {
			return __FILE__;
		};

		add_filter(
			'hcap_maxmind_db_path',
			$maxmind_db_path_filter
		);

		try {
			$subject = new Main();

			$subject->init_hooks();

			self::assertSame( $expected, $subject->allowlist_ip( false, $client_ip ) );
		} finally {
			remove_filter( 'hcap_maxmind_db_path', $maxmind_db_path_filter );
			self::$geoip_country_by_ip = [];
		}
	}

	/**
	 * Test denylist by country without a client IP.
	 *
	 * @return void
	 */
	public function test_denylist_country_without_client_ip(): void {
		update_option( 'hcaptcha_settings', [ 'blacklisted_countries' => [ 'US' ] ] );

		$subject = new Main();

		$subject->init_hooks();

		self::assertFalse( $subject->denylist_ip( false, false ) );
	}

	/**
	 * Test denylist by country without a MaxMind DB path.
	 *
	 * @return void
	 */
	public function test_denylist_country_without_maxmind_db_path(): void {
		update_option( 'hcaptcha_settings', [ 'blacklisted_countries' => [ 'US' ] ] );

		FunctionMocker::replace( 'is_readable', false );

		$maxmind_db_path_filter = static function () {
			return __DIR__ . '/missing-country.mmdb';
		};

		add_filter(
			'hcap_maxmind_db_path',
			$maxmind_db_path_filter
		);

		try {
			$subject = new Main();

			$subject->init_hooks();

			self::assertFalse( $subject->denylist_ip( false, '203.0.113.30' ) );
		} finally {
			remove_filter( 'hcap_maxmind_db_path', $maxmind_db_path_filter );
		}
	}

	/**
	 * Data provider for test_allowlist_country().
	 *
	 * @return array
	 */
	public function dp_test_allowlist_country(): array {
		return [
			'empty countries'             => [ [], 'US', false ],
			'not matching country'        => [ [ 'US', 'DE' ], 'FR', false ],
			'matching country'            => [ [ 'US', 'DE' ], 'US', true ],
			'matching lower case country' => [ [ 'US', 'DE' ], 'de', true ],
			'invalid country code'        => [ [ 'US', 'DE' ], 'USA', false ],
		];
	}

	/**
	 * Test print_footer_scripts() when form NOT shown.
	 */
	public function test_print_footer_scripts_when_form_NOT_shown(): void {
		$site_key = 'some key';

		update_option( 'hcaptcha_settings', [ 'site_key' => $site_key ] );

		$hcaptcha = hcaptcha();

		$hcaptcha->init_hooks();

		ob_start();
		do_action( 'wp_print_footer_scripts' );
		$scripts = ob_get_clean();

		self::assertNotFalse( strpos( $scripts, 'var HCaptchaMainObject = ' ) );
		self::assertFalse( strpos( $scripts, '<style>' ) );
		self::assertFalse( strpos( $scripts, 'api.js' ) );
	}

	/**
	 * Test register_recurring_actions() without Action Scheduler.
	 *
	 * @return void
	 */
	public function test_register_recurring_actions_without_action_scheduler(): void {
		FunctionMocker::replace(
			'function_exists',
			static function ( string $function_name ): bool {
				if ( 'as_schedule_recurring_action' === $function_name ) {
					return false;
				}

				return function_exists( $function_name );
			}
		);

		$subject = new Main();
		$subject->register_recurring_actions();

		self::assertNull( $subject->settings() );
	}

	/**
	 * The daily scheduler check must restore a missing cleanup action exactly once under WP-Cron.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_cron_restores_statistics_cleanup(): void {
		require_once HCAPTCHA_PATH . '/vendor/woocommerce/action-scheduler/action-scheduler.php';

		$hook = 'action_scheduler_ensure_recurring_actions';
		remove_all_actions( $hook );
		add_filter( 'wp_doing_cron', '__return_true' );
		update_option( 'hcaptcha_settings', [ 'statistics' => [ 'on' ] ] );

		try {
			$subject = new Main();
			$subject->init_hooks();
			as_unschedule_all_actions( Events::CLEANUP_ACTION, [], 'hcaptcha' );
			self::assertFalse( as_next_scheduled_action( Events::CLEANUP_ACTION, [], 'hcaptcha' ) );

			do_action( $hook );
			do_action( $hook );

			$pending = as_get_scheduled_actions(
				[
					'hook'   => Events::CLEANUP_ACTION,
					'group'  => 'hcaptcha',
					'status' => 'pending',
				],
				'ids'
			);
			self::assertCount( 1, $pending );
		} finally {
			remove_filter( 'wp_doing_cron', '__return_true' );
			as_unschedule_all_actions( Events::CLEANUP_ACTION, [], 'hcaptcha' );
			as_unschedule_all_actions( MaxMindDb::UPDATE_ACTION, [], 'hcaptcha' );
		}
	}

	/**
	 * Test register_recurring_actions().
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_register_recurring_actions(): void {
		require_once HCAPTCHA_PATH . '/vendor/woocommerce/action-scheduler/action-scheduler.php';

		if (
			! function_exists( 'as_schedule_recurring_action' ) ||
			! function_exists( 'as_unschedule_all_actions' ) ||
			! function_exists( 'as_next_scheduled_action' )
		) {
			self::markTestSkipped( 'Action Scheduler is not available.' );
		}

		as_unschedule_all_actions( MaxMindDb::UPDATE_ACTION, [], 'hcaptcha' );
		as_unschedule_all_actions( Events::CLEANUP_ACTION, [], 'hcaptcha' );

		$timezone = static fn(): string => 'Asia/Kathmandu';
		add_filter( 'pre_option_timezone_string', $timezone );

		try {
			update_option(
				'hcaptcha_settings',
				[
					'statistics'  => [ 'on' ],
					'maxmind_key' => 'configured',
				]
			);

			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, 15 * DAY_IN_SECONDS, MaxMindDb::UPDATE_ACTION, [], 'hcaptcha', true );

			$subject = new Main();
			$subject->init_hooks();
			$subject->register_recurring_actions();

			$maxmind_scheduled = as_next_scheduled_action( MaxMindDb::UPDATE_ACTION, [], 'hcaptcha' );
			$cleanup_scheduled = as_next_scheduled_action( Events::CLEANUP_ACTION, [], 'hcaptcha' );

			self::assertIsInt( $maxmind_scheduled );
			self::assertGreaterThan( time(), $maxmind_scheduled );
			$subject->register_recurring_actions();
			$actions = as_get_scheduled_actions(
				[
					'hook'   => MaxMindDb::UPDATE_ACTION,
					'status' => 'pending',
					'group'  => 'hcaptcha',
				]
			);
			self::assertCount( 1, $actions );
			self::assertSame( WEEK_IN_SECONDS, (int) reset( $actions )->get_schedule()->get_recurrence() );
			self::assertSame( $maxmind_scheduled, as_next_scheduled_action( MaxMindDb::UPDATE_ACTION, [], 'hcaptcha' ) );
			self::assertIsInt( $cleanup_scheduled );
			self::assertSame( current_datetime()->modify( 'tomorrow 06:00' )->getTimestamp(), $cleanup_scheduled );
			self::assertGreaterThan( time(), $cleanup_scheduled );

			update_option( 'hcaptcha_settings', [ 'statistics' => [] ] );

			$subject = new Main();
			$subject->init_hooks();
			$subject->register_recurring_actions();

			self::assertFalse( as_next_scheduled_action( MaxMindDb::UPDATE_ACTION, [], 'hcaptcha' ) );
			self::assertFalse( as_next_scheduled_action( Events::CLEANUP_ACTION, [], 'hcaptcha' ) );
		} finally {
			remove_filter( 'pre_option_timezone_string', $timezone );
			as_unschedule_all_actions( MaxMindDb::UPDATE_ACTION, [], 'hcaptcha' );
			as_unschedule_all_actions( Events::CLEANUP_ACTION, [], 'hcaptcha' );
		}
	}

	/**
	 * Test load_modules().
	 *
	 * @param array $module Module to load.
	 *
	 * @dataProvider dp_test_load_modules
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_load_modules( array $module ): void {
		$this->skip_mocked_gravity_forms_module_test( $module );

		[ $option_name, $option_value ] = $module[0];

		update_option(
			'hcaptcha_settings',
			[ $option_name => [ $option_value ] ]
		);

		$activate = false;

		add_filter(
			'hcap_activate',
			static function () use ( &$activate ) {
				return $activate;
			}
		);

		$subject = new Main();
		$subject->init_hooks();

		// Test with hCaptcha plugin not active.
		$subject->load_modules();

		$expected_loaded_classes = [
			MaxMindDb::class,
			DisposableEmail::class,
			Events::class,
			PluginStats::class,
			AdminNotices::class,
			Privacy::class,
			SupportModal::class,
			WhatsNew::class,
			CommandPalette::class,
			Abilities::class,
		];
		$loaded_classes          = $this->get_protected_property( $subject, 'loaded_classes' );

		self::assertSame( $expected_loaded_classes, array_keys( $loaded_classes ) );

		// Activate hCaptcha.
		$activate = true;
		$subject->init_hooks();
		array_push(
			$expected_loaded_classes,
			OptionFilter::class,
			NativeBrevo::class,
			NativeMailPoet::class,
			EssentialAddons::class,
			ContactForm7Addon::class,
			MailchimpProcaptcha::class
		);

		$plugin_path = '';
		$template    = '';
		$module1_arr = (array) $module[1];

		if (
			$module[1] &&
			false !== strpos( implode( ' ', $module1_arr ), '.php' )
		) {
			$plugin_path = $module1_arr[0];
		}

		if (
			$module[1] &&
			false === strpos( implode( ' ', $module1_arr ), '.php' )
		) {
			$template = $module1_arr[0];
		}

		$component = (array) $module[2];
		$component = isset( $module[3] ) ? (array) $module[3] : $component;

		$loaded_classes = $this->get_protected_property( $subject, 'loaded_classes' );

		self::assertSame( $expected_loaded_classes, array_keys( $loaded_classes ) );

		array_walk(
			$component,
			function ( &$value ) use ( &$expected_loaded_classes ) {
				if ( false === strpos( $value, '.php' ) ) {
					if ( ! class_exists( $value, false ) ) {
						$expected_loaded_classes[] = $value;
					}

					$value = str_replace( 'HCaptcha\\', HCAPTCHA_PATH . '/src/php/', $value );

					$value .= '.php';
				} else {
					$value = HCAPTCHA_INC . '/' . $value;
				}

				$value = $this->normalize_path( $value );
			}
		);

		$this->check_component_loaded( $component );

		// Test with a supported plugin not active.
		$subject->load_modules();

		if ( ! $module[1] ) {
			self::$included_components = array_unique( array_merge( self::$included_components, $component ) );
		}

		$this->check_component_loaded( $component );

		if ( $plugin_path ) {
			add_filter(
				'pre_option_active_plugins',
				static function () use ( &$plugin_path ) {
					return [ $plugin_path ];
				},
				10,
				3
			);
		}

		if ( $template ) {
			add_filter(
				'template',
				static function () use ( $template ) {
					return $template;
				},
				20
			);
		}

		// Test with a supported plugin active.
		$subject->load_modules();

		self::$included_components = array_unique( array_merge( self::$included_components, $component ) );
		$this->check_component_loaded( $component );

		$loaded_classes = $this->get_protected_property( $subject, 'loaded_classes' );

		self::assertSame( $expected_loaded_classes, array_keys( $loaded_classes ) );

		foreach ( $loaded_classes as $class_name => $loaded_class ) {
			self::assertInstanceOf( $class_name, $loaded_class );
			self::assertSame( $loaded_class, $subject->get( $class_name ) );
		}
	}

	/**
	 * Skip the mocked Gravity Forms module test superseded by live integration tests.
	 *
	 * @param array $module Module to load.
	 */
	private function skip_mocked_gravity_forms_module_test( array $module ): void {
		if ( 'gravityforms/gravityforms.php' === $module[1] ) {
			self::markTestSkipped( 'Covered by the live Gravity Forms integration tests.' );
		}
	}

	/**
	 * Data provider for test_load_modules().
	 *
	 * @return array
	 * @noinspection PhpFullyQualifiedNameUsageInspection
	 */
	public function dp_test_load_modules(): array {
		// Return modules similar to those defined in the Main class.
		// If $module[3] is set, it contains the expected value.
		$modules = [
			'Comment Form'                      => [
				[ 'wp_status', 'comment' ],
				'',
				Comment::class,
			],
			'Login Form'                        => [
				[ 'wp_status', 'login' ],
				'',
				[ Login::class, LoginOut::class ],
			],
			'Lost Password Form'                => [
				[ 'wp_status', 'lost_pass' ],
				'',
				LostPassword::class,
			],
			'Post/Page Password Form'           => [
				[ 'wp_status', 'password_protected' ],
				'',
				PasswordProtected::class,
			],
			'Register Form'                     => [
				[ 'wp_status', 'register' ],
				'',
				Register::class,
			],
			'ACF Extended Form'                 => [
				[ 'acfe_status', 'form' ],
				[ 'acf-extended-pro/acf-extended.php', 'acf-extended/acf-extended.php' ],
				\HCaptcha\ACFE\Form::class,
			],
			'Asgaros Form'                      => [
				[ 'asgaros_status', 'form' ],
				'asgaros-forum/asgaros-forum.php',
				\HCaptcha\Asgaros\Form::class,
			],
			'Avada Form'                        => [
				[ 'avada_status', 'form' ],
				'Avada',
				[ \HCaptcha\Avada\Form::class ],
			],
			'Back In Stock Notifier Form'       => [
				[ 'back_in_stock_notifier_status', 'form' ],
				'back-in-stock-notifier-for-woocommerce/cwginstocknotifier.php',
				\HCaptcha\BackInStockNotifier\Form::class,
			],
			'bbPress Login Form'                => [
				[ 'bbp_status', 'login' ],
				'bbpress/bbpress.php',
				[ \HCaptcha\BBPress\Login::class ],
			],
			'bbPress Lost Password Form'        => [
				[ 'bbp_status', 'lost_pass' ],
				'bbpress/bbpress.php',
				[ \HCaptcha\BBPress\LostPassword::class ],
			],
			'bbPress New Topic'                 => [
				[ 'bbp_status', 'new_topic' ],
				'bbpress/bbpress.php',
				NewTopic::class,
			],
			'bbPress Register Form'             => [
				[ 'bbp_status', 'register' ],
				'bbpress/bbpress.php',
				[ \HCaptcha\BBPress\Register::class ],
			],
			'bbPress Reply'                     => [
				[ 'bbp_status', 'reply' ],
				'bbpress/bbpress.php',
				Reply::class,
			],
			'Beaver Builder Contact Form'       => [
				[ 'beaver_builder_status', 'contact' ],
				'bb-plugin/fl-builder.php',
				\HCaptcha\BeaverBuilder\Contact::class,
			],
			'Beaver Builder Login Form'         => [
				[ 'beaver_builder_status', 'login' ],
				'bb-plugin/fl-builder.php',
				[ \HCaptcha\BeaverBuilder\Login::class, Login::class ],
			],
			'Brizy Form'                        => [
				[ 'brizy_status', 'form' ],
				'brizy/brizy.php',
				[ \HCaptcha\Brizy\Form::class ],
			],
			'BuddyPress Create Group'           => [
				[ 'bp_status', 'create_group' ],
				'buddypress/bp-loader.php',
				CreateGroup::class,
			],
			'BuddyPress Register'               => [
				[ 'bp_status', 'registration' ],
				'buddypress/bp-loader.php',
				\HCaptcha\BuddyPress\Register::class,
			],
			'Classified Listing Contact'        => [
				[ 'classified_listing_status', 'contact' ],
				'classified-listing/classified-listing.php',
				\HCaptcha\ClassifiedListing\Contact::class,
			],
			'Classified Listing Login'          => [
				[ 'classified_listing_status', 'login' ],
				'classified-listing/classified-listing.php',
				\HCaptcha\ClassifiedListing\Login::class,
			],
			'Classified Listing Lost Password'  => [
				[ 'classified_listing_status', 'lost_pass' ],
				'classified-listing/classified-listing.php',
				\HCaptcha\ClassifiedListing\LostPassword::class,
			],
			'Classified Listing Register'       => [
				[ 'classified_listing_status', 'register' ],
				'classified-listing/classified-listing.php',
				\HCaptcha\ClassifiedListing\Register::class,
			],
			'Colorlib Customizer Login'         => [
				[ 'colorlib_customizer_status', 'login' ],
				'colorlib-login-customizer/colorlib-login-customizer.php',
				[
					\HCaptcha\ColorlibCustomizer\Login::class,
					Login::class,
					LoginOut::class,
				],
			],
			'Colorlib Customizer Lost Password' => [
				[ 'colorlib_customizer_status', 'lost_pass' ],
				'colorlib-login-customizer/colorlib-login-customizer.php',
				[ \HCaptcha\ColorlibCustomizer\LostPassword::class, LostPassword::class ],
			],
			'Colorlib Customizer Register'      => [
				[ 'colorlib_customizer_status', 'register' ],
				'colorlib-login-customizer/colorlib-login-customizer.php',
				[ \HCaptcha\ColorlibCustomizer\Register::class, Register::class ],
			],
			'Contact Form 7'                    => [
				[ 'cf7_status', 'form' ],
				'contact-form-7/wp-contact-form-7.php',
				[ CF7::class, Admin::class, ReallySimpleCaptcha::class ],
			],
			'Divi Comment Form'                 => [
				[ 'divi_status', 'comment' ],
				'Divi',
				[ \HCaptcha\Divi\Comment::class, Comment::class ],
				[ \HCaptcha\Divi\Comment::class, \HCaptcha\Divi\Login::class ],
			],
			'Divi Contact Form'                 => [
				[ 'divi_status', 'contact' ],
				'Divi',
				Contact::class,
			],
			'Divi Email Optin Form'             => [
				[ 'divi_status', 'email_optin' ],
				'Divi',
				EmailOptin::class,
			],
			'Divi Login Form'                   => [
				[ 'divi_status', 'login' ],
				'Divi',
				\HCaptcha\Divi\Login::class,
			],
			'Download Manager'                  => [
				[ 'download_manager_status', 'button' ],
				'download-manager/download-manager.php',
				DownloadManager::class,
			],
			'Easy Digital Downloads Checkout'   => [
				[ 'easy_digital_downloads_status', 'checkout' ],
				'easy-digital-downloads/easy-digital-downloads.php',
				\HCaptcha\EasyDigitalDownloads\Checkout::class,
			],
			'Elementor Pro Form'                => [
				[ 'elementor_pro_status', 'form' ],
				'elementor-pro/elementor-pro.php',
				[ HCaptchaHandler::class, \HCaptcha\ElementorPro\Login::class ],
			],
			'Elementor Pro Login'               => [
				[ 'elementor_pro_status', null ],
				'elementor-pro/elementor-pro.php',
				\HCaptcha\ElementorPro\Login::class,
			],
			'Fluent Forms'                      => [
				[ 'fluent_status', 'form' ],
				'fluentform/fluentform.php',
				Form::class,
			],
			'Formidable Forms'                  => [
				[ 'formidable_forms_status', 'form' ],
				'formidable/formidable.php',
				\HCaptcha\FormidableForms\Form::class,
			],
			'Forminator'                        => [
				[ 'forminator_status', 'form' ],
				'forminator/forminator.php',
				\HCaptcha\Forminator\Form::class,
			],
			'GiveWP'                            => [
				[ 'give_wp_status', 'form' ],
				'give/give.php',
				\HCaptcha\GiveWP\Form::class,
			],
			'Gravity Forms'                     => [
				[ 'gravity_status', null ],
				'gravityforms/gravityforms.php',
				[ \HCaptcha\GravityForms\Form::class, \HCaptcha\GravityForms\Field::class ],
			],
			'Jetpack'                           => [
				[ 'jetpack_status', 'contact' ],
				'jetpack/jetpack.php',
				\HCaptcha\Jetpack\Form::class,
			],
			'Kadence Form'                      => [
				[ 'kadence_status', 'form' ],
				'kadence-blocks/kadence-blocks.php',
				\HCaptcha\Kadence\Form::class,
			],
			'Kadence Advanced Form'             => [
				[ 'kadence_status', 'advanced_form' ],
				'kadence-blocks/kadence-blocks.php',
				\HCaptcha\Kadence\AdvancedForm::class,
			],
			'LearnDash Login Form'              => [
				[ 'learn_dash_status', 'login' ],
				'sfwd-lms/sfwd_lms.php',
				\HCaptcha\LearnDash\Login::class,
			],
			'LearnDash Lost Password Form'      => [
				[ 'learn_dash_status', 'lost_pass' ],
				'sfwd-lms/sfwd_lms.php',
				\HCaptcha\LearnDash\LostPassword::class,
			],
			'LearnDash Registration Form'       => [
				[ 'learn_dash_status', 'register' ],
				'sfwd-lms/sfwd_lms.php',
				\HCaptcha\LearnDash\Register::class,
			],
			'MailChimp'                         => [
				[ 'mailchimp_status', 'form' ],
				'mailchimp-for-wp/mailchimp-for-wp.php',
				\HCaptcha\Mailchimp\Form::class,
			],
			'MemberPress Login'                 => [
				[ 'memberpress_status', 'login' ],
				'memberpress/memberpress.php',
				[ \HCaptcha\MemberPress\Login::class, Login::class ],
			],
			'MemberPress Register'              => [
				[ 'memberpress_status', 'register' ],
				'memberpress/memberpress.php',
				\HCaptcha\MemberPress\Register::class,
			],
			'MetForm'                           => [
				[ 'metform_status', 'form' ],
				'metform/metform.php',
				\HCaptcha\MetForm\Form::class,
			],
			'Ninja Forms'                       => [
				[ 'ninja_status', 'form' ],
				'ninja-forms/ninja-forms.php',
				NF::class,
			],
			'Otter Blocks'                      => [
				[ 'otter_status', 'form' ],
				'otter-blocks/otter-blocks.php',
				\HCaptcha\Otter\Form::class,
			],
			'Passster Protect'                  => [
				[ 'passster_status', 'protect' ],
				'content-protector/content-protector.php',
				\HCaptcha\Passster\Protect::class,
			],
			'Profile Builder Login'             => [
				[ 'profile_builder_status', 'login' ],
				'profile-builder/index.php',
				\HCaptcha\ProfileBuilder\Login::class,
			],
			'Profile Builder Register'          => [
				[ 'profile_builder_status', 'register' ],
				'profile-builder/index.php',
				\HCaptcha\ProfileBuilder\Register::class,
			],
			'Profile Builder Recover Password'  => [
				[ 'profile_builder_status', 'lost_pass' ],
				'profile-builder/index.php',
				\HCaptcha\ProfileBuilder\LostPassword::class,
			],
			'Quform'                            => [
				[ 'quform_status', 'form' ],
				'quform/quform.php',
				Quform::class,
			],
			'Sendinblue'                        => [
				[ 'sendinblue_status', 'form' ],
				'mailin/sendinblue.php',
				Sendinblue::class,
			],
			'Subscriber'                        => [
				[ 'subscriber_status', 'form' ],
				'subscriber/subscriber.php',
				\HCaptcha\Subscriber\Form::class,
			],
			'Support Candy Form'                => [
				[ 'supportcandy_status', 'form' ],
				'supportcandy/supportcandy.php',
				[ \HCaptcha\SupportCandy\Portal::class, \HCaptcha\SupportCandy\Form::class ],
			],
			'Theme My Login Login'              => [
				[ 'theme_my_login_status', 'login' ],
				'theme-my-login/theme-my-login.php',
				\HCaptcha\ThemeMyLogin\Login::class,
			],
			'Theme My Login LostPassword'       => [
				[ 'theme_my_login_status', 'lost_pass' ],
				'theme-my-login/theme-my-login.php',
				\HCaptcha\ThemeMyLogin\LostPassword::class,
			],
			'Theme My Login Register'           => [
				[ 'theme_my_login_status', 'register' ],
				'theme-my-login/theme-my-login.php',
				\HCaptcha\ThemeMyLogin\Register::class,
			],
			'Ultimate Member Login'             => [
				[ 'ultimate_member_status', 'login' ],
				'ultimate-member/ultimate-member.php',
				\HCaptcha\UM\Login::class,
			],
			'Ultimate Member LostPassword'      => [
				[ 'ultimate_member_status', 'lost_pass' ],
				'ultimate-member/ultimate-member.php',
				\HCaptcha\UM\LostPassword::class,
			],
			'Ultimate Member Register'          => [
				[ 'ultimate_member_status', 'register' ],
				'ultimate-member/ultimate-member.php',
				\HCaptcha\UM\Register::class,
			],
			'UsersWP Forgot Password'           => [
				[ 'users_wp_status', 'forgot' ],
				'userswp/userswp.php',
				\HCaptcha\UsersWP\ForgotPassword::class,
			],
			'UsersWP Login'                     => [
				[ 'users_wp_status', 'login' ],
				'userswp/userswp.php',
				\HCaptcha\UsersWP\Login::class,
			],
			'UsersWP Register'                  => [
				[ 'users_wp_status', 'register' ],
				'userswp/userswp.php',
				\HCaptcha\UsersWP\Register::class,
			],
			'WooCommerce Checkout'              => [
				[ 'woocommerce_status', 'checkout' ],
				'woocommerce/woocommerce.php',
				Checkout::class,
			],
			'WooCommerce Add Payment Method'    => [
				[ 'woocommerce_status', 'add_payment_method' ],
				'woocommerce/woocommerce.php',
				\HCaptcha\WC\AddPaymentMethod::class,
			],
			'WooCommerce Login'                 => [
				[ 'woocommerce_status', 'login' ],
				'woocommerce/woocommerce.php',
				\HCaptcha\WC\Login::class,
			],
			'WooCommerce Lost Password'         => [
				[ 'woocommerce_status', 'lost_pass' ],
				'woocommerce/woocommerce.php',
				[ LostPassword::class, \HCaptcha\WC\LostPassword::class ],
			],
			'WooCommerce Pay for Order'         => [
				[ 'woocommerce_status', 'order_pay' ],
				'woocommerce/woocommerce.php',
				\HCaptcha\WC\OrderPay::class,
			],
			'WooCommerce Order Tracking'        => [
				[ 'woocommerce_status', 'order_tracking' ],
				'woocommerce/woocommerce.php',
				OrderTracking::class,
			],
			'WooCommerce Order Withdrawal'      => [
				[ 'woocommerce_status', 'order_withdrawal' ],
				'woocommerce/woocommerce.php',
				\HCaptcha\WC\OrderWithdrawal::class,
			],
			'WooCommerce Register'              => [
				[ 'woocommerce_status', 'register' ],
				'woocommerce/woocommerce.php',
				\HCaptcha\WC\Register::class,
			],
			'WooCommerce PayPal Payments'       => [
				[ 'paypal_payments_status', 'button' ],
				'woocommerce-paypal-payments/woocommerce-paypal-payments.php',
				\HCaptcha\WooCommercePayPalPayments\Button::class,
			],
			'WooCommerce Wishlists'             => [
				[ 'woocommerce_wishlists_status', 'create_list' ],
				'woocommerce-wishlists/woocommerce-wishlists.php',
				CreateList::class,
			],
			'Wordfence Login'                   => [
				[ 'wordfence_status', null ],
				[ 'wordfence/wordfence.php', 'wordfence-login-security/wordfence-login-security.php' ],
				\HCaptcha\Wordfence\General::class,
			],
			'WPForms Lite'                      => [
				[ 'wpforms_status', 'lite' ],
				'wpforms-lite/wpforms.php',
				\HCaptcha\WPForms\Form::class,
			],
			'WPForms Pro'                       => [
				[ 'wpforms_status', 'pro' ],
				'wpforms/wpforms.php',
				\HCaptcha\WPForms\Form::class,
			],
			'wpDiscuz Comment'                  => [
				[ 'wpdiscuz_status', 'comment_form' ],
				'wpdiscuz/class.WpdiscuzCore.php',
				\HCaptcha\WPDiscuz\Comment::class,
			],
			'wpDiscuz Subscribe'                => [
				[ 'wpdiscuz_status', 'subscribe_form' ],
				'wpdiscuz/class.WpdiscuzCore.php',
				Subscribe::class,
			],
			'wpForo New Topic'                  => [
				[ 'wpforo_status', 'new_topic' ],
				'wpforo/wpforo.php',
				\HCaptcha\WPForo\NewTopic::class,
			],
			'wpForo Reply'                      => [
				[ 'wpforo_status', 'reply' ],
				'wpforo/wpforo.php',
				\HCaptcha\WPForo\Reply::class,
			],
		];

		array_walk(
			$modules,
			static function ( &$value ) {
				$value = [ $value ];
			}
		);

		return $modules;
	}

	/**
	 * Test is_plugin_active().
	 *
	 * @return void
	 */
	public function test_is_plugin_active(): void {
		$plugin = 'some-plugin/some-plugin.php';

		add_filter(
			'pre_option_active_plugins',
			static function () use ( $plugin, &$active ) {
				return $active ? [ $plugin ] : false;
			}
		);

		$subject = new Main();

		$active = false;

		// Single site, not active.
		self::assertFalse( $subject->is_plugin_active( $plugin ) );

		$active = true;

		// Single site, active.
		self::assertTrue( $subject->is_plugin_active( $plugin ) );
	}

	/**
	 * Test load_textdomain().
	 */
	public function test_load_textdomain(): void {
		$subject = new Main();
		$subject->init_hooks();

		$locale = 'en_US';

		$default_domain = 'default';
		$default_mofile = WP_LANG_DIR . "/$locale.mo";

		$override_filter_params = [];

		add_filter(
			'override_load_textdomain',
			static function ( $override, $domain, $mofile ) use ( &$override_filter_params ) {
				$override_filter_params[] = [ $override, $domain, $mofile ];

				return $override;
			},
			Main::LOAD_PRIORITY,
			3
		);

		$saved_wp_textdomain_registry      = $GLOBALS['wp_textdomain_registry'] ?? null;
		$GLOBALS['wp_textdomain_registry'] = new WP_Textdomain_Registry();

		self::assertFalse( $GLOBALS['wp_textdomain_registry']->get( 'hcaptcha-for-forms-and-more', 'ko_KR' ) );

		$GLOBALS['wp_textdomain_registry'] = new WP_Textdomain_Registry();

		$subject->load_textdomain();

		self::assertNotEmpty( $GLOBALS['wp_textdomain_registry']->get( 'hcaptcha-for-forms-and-more', 'ko_KR' ) );

		$GLOBALS['wp_textdomain_registry'] = $saved_wp_textdomain_registry;

		self::assertFalse( $override_filter_params[0][0] );
		self::assertSame( $default_domain, $override_filter_params[0][1] );
		self::assertSame( $default_mofile, $override_filter_params[0][2] );
	}

	/**
	 * Convert a Windows path to Linux style to make tests OS-independent.
	 *
	 * @param string|string[] $path Path.
	 *
	 * @return string|string[]
	 */
	private function normalize_path( $path ) {
		return str_replace( '\\', '/', $path );
	}

	/**
	 * Check that a component is loaded.
	 *
	 * @param array $component Component.
	 */
	public function check_component_loaded( array $component ): void {
		$intersect = array_intersect( $component, $this->normalize_path( get_included_files() ) );
		$included  = array_intersect( $component, self::$included_components );
		self::assertSame( $included, $intersect );
	}

	/**
	 * XML-RPC cannot submit the comment challenge. Those who manage the comments can reply from applications.
	 *
	 * @return void
	 */
	public function test_xml_rpc_comment_protection(): void {
		$settings = [
			'site_key'   => 'some site key',
			'secret_key' => 'some secret key',
			'wp_status'  => [],
		];
		$methods  = [ 'wp.newComment' => 'new' ];
		$author   = $this->factory()->user->create( [ 'role' => 'author' ] );
		$post_id  = $this->factory()->post->create( [ 'post_author' => $author ] );

		FunctionMocker::replace( 'HCaptcha\Helpers\Request::is_xml_rpc', true );
		add_filter( 'wp_is_comment_flood', '__return_false', PHP_INT_MAX );

		update_option( PluginSettingsBase::OPTION_NAME, $settings );
		( new Main() )->init_hooks();
		wp_set_current_user( $this->factory()->user->create() );

		self::assertSame( '', $this->add_comment( $post_id ) );

		update_option( PluginSettingsBase::OPTION_NAME, array_merge( $settings, [ 'wp_status' => [ 'comment' ] ] ) );
		( new Main() )->init_hooks();

		self::assertSame( $methods, apply_filters( 'xmlrpc_methods', $methods ) );
		self::assertSame( 'invalid_hcaptcha', $this->add_comment( $post_id ) );

		foreach ( [ 0, $this->factory()->user->create( [ 'role' => 'author' ] ) ] as $user_id ) {
			wp_set_current_user( $user_id );
			self::assertSame( 'invalid_hcaptcha', $this->add_comment( $post_id ) );
		}

		foreach ( [ 1, $author ] as $user_id ) {
			wp_set_current_user( $user_id );
			self::assertSame( '', $this->add_comment( $post_id ) );
		}
	}

	/**
	 * XML-RPC cannot submit the comment challenge of an integration.
	 *
	 * @param string $option          Option name.
	 * @param string $form            Protected form.
	 * @param string $plugin_or_theme Plugin or theme with the form.
	 * @param bool   $is_for_products Whether only product reviews are protected.
	 *
	 * @dataProvider dp_test_xml_rpc_comment_of_integration
	 */
	public function test_xml_rpc_comment_of_integration( string $option, string $form, string $plugin_or_theme, bool $is_for_products ): void {
		$active   = false;
		$settings = [
			'site_key'   => 'some site key',
			'secret_key' => 'some secret key',
			$option      => [ $form ],
		];

		register_post_type( 'product' );

		$post_id = $this->factory()->post->create();
		$product = $this->factory()->post->create( [ 'post_type' => 'product' ] );

		FunctionMocker::replace( 'HCaptcha\Helpers\Request::is_xml_rpc', true );
		add_filter( 'wp_is_comment_flood', '__return_false', PHP_INT_MAX );
		add_filter(
			'pre_option_active_plugins',
			static function () use ( $plugin_or_theme, &$active ) {
				return $active ? [ $plugin_or_theme ] : [];
			}
		);
		add_filter(
			'template',
			static function ( $template ) use ( $plugin_or_theme, &$active ) {
				return $active ? $plugin_or_theme : $template;
			}
		);

		update_option( PluginSettingsBase::OPTION_NAME, $settings );
		( new Main() )->init_hooks();
		wp_set_current_user( $this->factory()->user->create() );

		self::assertSame( '', $this->add_comment( $product ) );

		$active = true;

		self::assertSame( $is_for_products ? '' : 'invalid_hcaptcha', $this->add_comment( $post_id ) );
		self::assertSame( 'invalid_hcaptcha', $this->add_comment( $product ) );
		self::assertSame( '', $this->add_comment( $product, 'pingback' ) );

		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'editor' ] ) );

		self::assertSame( '', $this->add_comment( $product ) );

		remove_all_filters( 'pre_comment_approved' );
		update_option( PluginSettingsBase::OPTION_NAME, array_merge( $settings, [ 'off_when_logged_in' => [ 'on' ] ] ) );
		( new Main() )->init_hooks();
		wp_set_current_user( $this->factory()->user->create() );

		self::assertSame( '', $this->add_comment( $product ) );
	}

	/**
	 * Data provider for test_xml_rpc_comment_of_integration().
	 *
	 * @return array
	 */
	public function dp_test_xml_rpc_comment_of_integration(): array {
		return [
			'Blocksy'          => [ 'blocksy_status', 'product_review', 'blocksy', true ],
			'Customer Reviews' => [ 'customer_reviews_status', 'review', 'customer-reviews-woocommerce/ivole.php', true ],
			'Divi'             => [ 'divi_status', 'comment', 'Divi', false ],
			'Divi Builder'     => [ 'divi_builder_status', 'comment', 'divi-builder/divi-builder.php', false ],
			'Extra'            => [ 'extra_status', 'comment', 'Extra', false ],
			'wpDiscuz'         => [ 'wpdiscuz_status', 'comment_form', 'wpdiscuz/class.WpdiscuzCore.php', false ],
		];
	}

	/**
	 * Add a comment of the current user, as XML-RPC does.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $type    Comment type.
	 *
	 * @return string Error code.
	 */
	private function add_comment( int $post_id, string $type = '' ): string {
		$result = wp_new_comment(
			[
				'comment_post_ID'      => $post_id,
				'comment_author'       => 'Some name',
				'comment_author_email' => 'user@example.com',
				'comment_author_url'   => '',
				'comment_content'      => wp_generate_password(),
				'comment_type'         => $type,
				'user_id'              => get_current_user_id(),
			],
			true
		);

		return is_wp_error( $result ) ? (string) $result->get_error_code() : '';
	}
}
