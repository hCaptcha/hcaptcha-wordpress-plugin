<?php
/**
 * DownloadManagerTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\DownloadManager;

use HCaptcha\DownloadManager\DownloadManager;
use HCaptcha\DownloadManager\Register;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use ReflectionClass;
use ReflectionException;
use WPDM\Package\PackageController;

/**
 * Test DownloadManager class.
 *
 * @group download-manager
 */
class DownloadManagerTest extends HCaptchaPluginWPTestCase {

	/**
	 * Plugin relative path.
	 *
	 * @var string
	 */
	protected static $plugin = 'download-manager/download-manager.php';

	/**
	 * Download Manager redirects and exits from its activated_plugin callback.
	 *
	 * @var string[]
	 */
	protected static array $plugin_silent_activation = [ 'download-manager/download-manager.php' ];

	/**
	 * Hooks to replay after loading Download Manager.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [ 'init' ];

	/**
	 * Register Download Manager's post type after the WordPress test bootstrap.
	 *
	 * @var bool
	 */
	protected static bool $force_plugin_load_hooks = true;

	/**
	 * Test init_hooks().
	 *
	 * @return void
	 */
	public function test_init_hooks(): void {
		$subject = new DownloadManager();

		self::assertSame( 10, has_filter( 'wdm_before_fetch_template', [ $subject, 'filter_template_vars' ] ) );
		self::assertSame( 10, has_filter( 'wpdm_download_link', [ $subject, 'add_hcaptcha' ] ) );
		self::assertSame( 10, has_action( 'wpdm_onstart_download', [ $subject, 'verify' ] ) );
		self::assertSame( 20, has_action( 'wp_head', [ $subject, 'print_inline_styles' ] ) );
	}

	/**
	 * Preparing a hidden download column must not register unused forms.
	 */
	public function test_table_widget_registration(): void {
		$subject = new DownloadManager();
		$tag     = 'wpdm_all_packages';
		$link    = '<a class="wpdm-download-link" href="/?wpdmdl=12">Download</a>';
		$vars    = [ 'ID' => 12 ];
		$count   = did_action( 'hcap_register_form' );

		$subject->begin_table( false, $tag );
		$subject->add_hcaptcha( $link, $vars );
		self::assertSame( '<table></table>', $subject->render_table_widgets( '<table></table>', $tag ) );
		self::assertSame( $count, did_action( 'hcap_register_form' ) );

		$subject->begin_table( false, $tag );
		$html = $subject->add_hcaptcha( $link, $vars );
		self::assertSame( $count, did_action( 'hcap_register_form' ) );
		self::assertSame( 1, substr_count( $subject->render_table_widgets( $html, $tag ), '<h-captcha' ) );
		self::assertSame( $count + 1, did_action( 'hcap_register_form' ) );

		$subject->begin_table( 'Cached table', $tag );
		self::assertStringContainsString( '<h-captcha', $subject->add_hcaptcha( $link, $vars ) );
	}

	/**
	 * Keep the first locked row and the package title searchable without indexing the disclosure.
	 */
	public function test_table_search(): void {
		$subject = new DownloadManager();
		$atts    = [
			'jstable' => '1',
			'cols'    => 'title,download_link|update_date',
		];
		$notice  = '<p class="hcaptcha-invisible-disclosure">Privacy Policy</p>';
		$date    = '<td class="__dt_col_1">Date</td>';
		$table   = '<td class="__dt_col_0">Locked</td>' . $date .
			'<td class="__dt_col_0"><a>Title &amp; text</a>' . $notice . '<button>Download</button></td>';
		$html    = $subject->filter_table_search( $table, 'wpdm_all_packages', $atts );

		self::assertStringContainsString( 'data-search="Locked"', $html );
		self::assertStringContainsString( 'data-search="Title &amp; text Download"', $html );
		self::assertStringContainsString( $date, $html );
		self::assertStringContainsString( $notice, $html );
		self::assertSame( $table, $subject->filter_table_search( $table, 'wpdm_package', $atts ) );
		self::assertSame( $table, $subject->filter_table_search( $table, 'wpdm_all_packages', [] ) );
	}

	/**
	 * Convert just the native download link, preserving its label and the surrounding controls.
	 *
	 * @dataProvider download_link_provider
	 *
	 * @param string $anchor Native link.
	 */
	public function test_add_hcaptcha( string $anchor ): void {
		$subject = new DownloadManager();
		$before  = '<a href="/details">Details</a>';
		$after   = '<a href="/category">Category</a>';
		$html    = $subject->add_hcaptcha( $before . $anchor . $after, [ 'ID' => '0012' ] );
		$widget  = HCaptcha::widget_id_value(
			[
				'source'  => [ static::$plugin ],
				'form_id' => 12,
			]
		);

		self::assertStringStartsWith( $before . '<form method="post" action="/?wpdmdl=12&#038;refresh=123"', $html );
		self::assertStringEndsWith( '<button type="submit" class="wpdm-download-link btn"><i></i> Download</button></form>' . $after, $html );
		self::assertSame( 1, substr_count( $html, '<h-captcha' ) );
		self::assertStringContainsString( 'value="' . $widget . '"', $html );
	}

	/**
	 * Masked and plain link formats emitted by Download Manager.
	 *
	 * @return array
	 */
	public function download_link_provider(): array {
		return [
			'masked' => [ '<a class="wpdm-download-link download-on-click btn" href="#" data-downloadurl="/?wpdmdl=12&amp;refresh=123"><i></i> Download</a>' ],
			'plain'  => [ "<a href='/?wpdmdl=12&refresh=123' class='wpdm-download-link btn'><i></i> Download</a>" ],
		];
	}

	/**
	 * Keep native locks, inactive links and package metadata intact.
	 */
	public function test_skip_non_download_controls(): void {
		$subject = new DownloadManager();
		$locked  = '<a href="#unlock" class="wpdm-download-link wpdm-download-locked" data-package="12">Unlock</a><div id="unlock"></div>';
		$vars    = [
			'ID'                     => 12,
			'download_link'          => $locked,
			'download_link_popup'    => '<a class="wpdm-download-link" href="#">Unavailable</a>',
			'download_link_extended' => '<a class="wpdm-download-link" href="/?wpdmdl=12">Download</a>',
			'page_link'              => '<a href="/package">Details</a>',
		];

		self::assertSame( $vars, $subject->filter_template_vars( $vars, '[page_link] [download_link] [download_link_popup]' ) );
		self::assertSame( $vars['download_link_extended'], $subject->add_hcaptcha( $vars['download_link_extended'], [] ) );
	}

	/**
	 * Template variables and links returned as null by another filter pass through.
	 */
	public function test_filters_accept_null(): void {
		$subject = new DownloadManager();

		self::assertSame( [], $subject->filter_template_vars( null, '[download_link]' ) );
		self::assertSame( '', $subject->add_hcaptcha( null, [ 'ID' => 12 ] ) );
	}

	/**
	 * The signed widget follows native package data even when the URL contains a different ID.
	 */
	public function test_add_hcaptcha_uses_native_package_id(): void {
		$subject = new DownloadManager();
		$link    = '<a class="wpdm-download-link" href="/?wpdmdl=121">Download</a>';
		$html    = $subject->add_hcaptcha( $link, [ 'ID' => '0012' ] );
		$widget  = HCaptcha::widget_id_value(
			[
				'source'  => [ static::$plugin ],
				'form_id' => 12,
			]
		);

		self::assertStringContainsString( 'value="' . $widget . '"', $html );
	}

	/**
	 * Reject package data without an ID.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_get_package_id_without_package_data(): void {
		$subject = new DownloadManager();
		$method  = $this->set_method_accessibility( $subject, 'get_package_id' );

		self::assertSame( 0, $method->invoke( $subject, null ) );
		self::assertSame( 0, $method->invoke( $subject, [] ) );
	}

	/**
	 * Test hCaptcha in native page and card templates with both link formats.
	 *
	 * @dataProvider package_template_provider
	 *
	 * @param string $template Template filename.
	 * @param string $type     Page or link template.
	 * @param int    $mask     Whether Download Manager masks the link.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_live_package_template( string $template, string $type, int $mask ): void {
		update_option( '__wpdm_mask_dlink', $mask );

		$package_id = PackageController::create(
			[
				'post_title'   => 'Live Download',
				'post_content' => 'Download Manager package content.',
				'post_status'  => 'publish',
				'template'     => 'link-template-panel.php',
				'files'        => [ 'live-download.txt' ],
				'access'       => [ 'guest' ],
			]
		);
		new DownloadManager();
		$controller = new ReflectionClass( PackageController::class );
		$html       = WPDM()->package->fetchTemplate( $template, $package_id, $type );

		self::assertTrue( is_plugin_active( static::$plugin ) );
		self::assertSame( 'wpdmpro', get_post_type( $package_id ) );
		self::assertStringStartsWith(
			wp_normalize_path( WP_PLUGIN_DIR . '/download-manager/' ),
			wp_normalize_path( (string) $controller->getFileName() )
		);
		self::assertSame( 1, substr_count( $html, '<h-captcha' ) );
		self::assertSame( 1, preg_match( '~<form method="post" action="([^"]+)"[^>]*>.*?<button type="submit"[^>]*>.*?</button></form>~s', $html, $form ) );
		self::assertStringContainsString( 'name="hcaptcha_download_manager_nonce"', $html );
		self::assertStringContainsString( 'wpdmdl=' . $package_id, $form[1] );
	}

	/**
	 * Native download templates and link masking settings.
	 *
	 * @return array
	 */
	public function package_template_provider(): array {
		return [
			'page, masked'         => [ 'page-template-default.php', 'page', 1 ],
			'page, plain'          => [ 'page-template-default.php', 'page', 0 ],
			'default card, masked' => [ 'link-template-default.php', 'link', 1 ],
			'default card, plain'  => [ 'link-template-default.php', 'link', 0 ],
			'glass card, masked'   => [ 'link-template-glass.php', 'link', 1 ],
			'glass card, plain'    => [ 'link-template-glass.php', 'link', 0 ],
		];
	}

	/**
	 * Test verify().
	 */
	public function test_verify(): void {
		$form_id = 3220;

		$this->prepare_verify_post( 'hcaptcha_download_manager_nonce', 'hcaptcha_download_manager' );
		$this->prepare_widget_id( $form_id );

		$_GET['wpdmdl'] = $form_id;

		$subject = new DownloadManager();

		$subject->verify( [ 'ID' => $form_id ] );
	}

	/**
	 * Test verify() not verified.
	 *
	 * @noinspection PhpUnusedParameterInspection*/
	public function test_verify_not_verified(): void {
		$die_arr  = [];
		$expected = [
			'The hCaptcha is invalid.',
			'hCaptcha error',
			[
				'back_link' => true,
				'response'  => 303,
			],
		];

		$form_id = 3220;

		$this->prepare_verify_post( 'hcaptcha_download_manager_nonce', 'hcaptcha_download_manager', false );
		$this->prepare_widget_id( $form_id );

		$_GET['wpdmdl'] = $form_id;

		$subject = new DownloadManager();

		add_filter(
			'wp_die_handler',
			static function ( $name ) use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$subject->verify( [ 'ID' => $form_id ] );

		self::assertSame( $expected, $die_arr );
	}

	/**
	 * Test verify() with missing hCaptcha widget id.
	 *
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function test_verify_missing_widget_id(): void {
		$die_arr  = [];
		$expected = [
			'Bad hCaptcha signature!',
			'hCaptcha error',
			[
				'back_link' => true,
				'response'  => 303,
			],
		];

		$_GET['wpdmdl'] = 3220;

		$this->prepare_verify_post( 'hcaptcha_download_manager_nonce', 'hcaptcha_download_manager' );

		$subject = new DownloadManager();

		add_filter(
			'wp_die_handler',
			static function ( $name ) use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$subject->verify( [ 'ID' => 3220 ] );

		self::assertSame( $expected, $die_arr );
	}

	/**
	 * A different package's signed exemption cannot authorize a native download.
	 *
	 * @return void
	 * @noinspection PhpArrayIsAlwaysEmptyInspection
	 * @noinspection PhpUnusedLocalVariableInspection
	 */
	public function test_verify_rejects_other_package_exemption_for_malformed_query(): void {
		$source  = HCaptcha::get_class_source( DownloadManager::class );
		$exempt  = static function ( $protect, $form_source, $form_id ) use ( $source ) {
			return $source === $form_source && 121 === $form_id ? false : $protect;
		};
		$die_arr = [];

		$this->prepare_verify_post( 'hcaptcha_download_manager_nonce', 'hcaptcha_download_manager', null );
		$this->prepare_widget_id( 121 );

		add_filter( 'hcap_protect_form', $exempt, 10, 3 );
		add_filter(
			'wp_die_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		try {
			$subject = new DownloadManager();

			foreach ( [ '12<br>1', '12%201' ] as $query_id ) {
				$_GET['wpdmdl'] = $query_id;
				$die_arr        = [];

				$subject->verify( [ 'ID' => 12 ] );

				self::assertSame( 'Bad hCaptcha signature!', $die_arr[0] ?? null, $query_id );
			}
		} finally {
			remove_filter( 'hcap_protect_form', $exempt );
		}
	}

	/**
	 * The native package's own exemption remains valid without remote proof.
	 *
	 * @return void
	 */
	public function test_verify_accepts_native_package_exemption(): void {
		$source  = HCaptcha::get_class_source( DownloadManager::class );
		$exempt  = static function ( $protect, $form_source, $form_id ) use ( $source ) {
			return $source === $form_source && 121 === $form_id ? false : $protect;
		};
		$die_arr = [];

		$this->prepare_verify_post( 'hcaptcha_download_manager_nonce', 'hcaptcha_download_manager', null );
		$this->prepare_widget_id( 121 );

		$_GET['wpdmdl'] = '12<br>1';

		add_filter( 'hcap_protect_form', $exempt, 10, 3 );
		add_filter(
			'wp_die_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		try {
			$subject = new DownloadManager();
			$subject->verify( [ 'ID' => '00121' ] );

			self::assertSame( [], $die_arr );
		} finally {
			remove_filter( 'hcap_protect_form', $exempt );
		}
	}

	/**
	 * Invalid native package data must fail closed even with a valid exemption.
	 *
	 * @return void
	 */
	public function test_verify_rejects_invalid_native_package_id(): void {
		$die_arr = [];

		$this->prepare_verify_post( 'hcaptcha_download_manager_nonce', 'hcaptcha_download_manager', null );
		$this->prepare_widget_id( 121 );
		$_GET['wpdmdl'] = '12<br>1';

		add_filter( 'hcap_protect_form', '__return_false' );
		add_filter(
			'wp_die_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		try {
			$subject = new DownloadManager();
			$subject->verify( [ 'ID' => '12<br>1' ] );

			self::assertSame( 'Bad hCaptcha signature!', $die_arr[0] ?? null );
		} finally {
			remove_filter( 'hcap_protect_form', '__return_false' );
		}
	}

	/**
	 * Prepare hCaptcha widget id.
	 *
	 * @param int $form_id Form id.
	 *
	 * @return void
	 */
	private function prepare_widget_id( int $form_id ): void {
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'download-manager/download-manager.php' ],
				'form_id' => $form_id,
			]
		);
	}

	/**
	 * Test print_inline_styles().
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 * @noinspection CssUnresolvedCustomProperty
	 */
	public function test_print_inline_styles(): void {
		$subject = new DownloadManager();

		ob_start();

		$subject->print_inline_styles();
		$css = (string) ob_get_clean();

		self::assertStringContainsString( '<style>', $css );
		self::assertStringContainsString( '.hcaptcha-download-manager', $css );
		self::assertStringContainsString( '.col-6:has(.hcaptcha-download-manager .h-captcha[data-size="normal"])', $css );
		self::assertMatchesRegularExpression( '/min-width:\s*min\(100%,\s*332px\)/', $css );
		self::assertStringContainsString( 'margin-bottom', $css );
		self::assertStringContainsString( '--color-primary', $css );
	}

	/** The registration form gets the script that renews the challenge after a refusal. */
	public function test_registration_script(): void {
		new Register();

		self::assertFalse( wp_script_is( 'hcaptcha-download-manager' ) );

		ob_start();
		do_action( 'wpdm_register_form' );
		$output = (string) ob_get_clean();

		self::assertStringContainsString( 'name="hcaptcha_download_manager_register_nonce"', $output );
		self::assertTrue( wp_script_is( 'hcaptcha-download-manager' ) );
	}

	/** Unverified registrations stop before the Download Manager session write. */
	public function test_registration_before_session(): void {
		$subject = new Register();
		self::assertSame( 9, has_action( 'init', [ $subject, 'verify_before_session' ] ) );
		$subject->verify_before_session();

		$_POST['wpdm_reg'] = [ 'user_login' => 'subscriber' ];
		$this->expectException( \WPDieException::class );
		$subject->verify_before_session();
	}
}
