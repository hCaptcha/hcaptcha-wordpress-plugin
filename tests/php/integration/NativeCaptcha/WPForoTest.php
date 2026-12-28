<?php
/**
 * WPForoTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */
/** @noinspection PhpUndefinedFunctionInspection */
/** @noinspection PhpUndefinedNamespaceInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\NativeCaptcha;

use HCaptcha\NativeCaptcha\OptionFilter;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use wpforo\classes\Cache;

/**
 * Test masking of the wpForo reCAPTCHA switches, which wpForo keeps in a file cache.
 *
 * @group wpforo
 */
class WPForoTest extends HCaptchaPluginWPTestCase {

	/**
	 * Plugin relative path.
	 *
	 * @var string
	 */
	protected static $plugin = 'wpforo/wpforo.php';

	/**
	 * Default reCAPTCHA settings of wpForo.
	 */
	private const DEFAULTS = [
		'site_key'       => '',
		'theme'          => 'light',
		'topic_editor'   => true,
		'post_editor'    => true,
		'wpf_login_form' => true,
		'login_form'     => false,
	];

	/**
	 * Cache folder of the test.
	 *
	 * @var string
	 */
	private string $cache_dir;

	/**
	 * Set up test.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		$this->cache_dir = get_temp_dir() . uniqid( 'hcap-wpforo-', true );

		WPF()->folders = [ 'cache' => [ 'dir' => $this->cache_dir ] ];
		WPF()->cache   = new Cache();

		update_option(
			'wpforo_recaptcha',
			[
				'site_key'       => 'some site key',
				'theme'          => 'light',
				'topic_editor'   => true,
				'post_editor'    => false,
				'wpf_login_form' => true,
			]
		);

		hcaptcha()->settings()->set( 'wpforo_status', [ 'new_topic', 'reply' ] );

		// Tests create their own instance, so remove the one loaded with the plugin.
		remove_all_filters( 'wpforo_get_option' );
		remove_all_filters( 'pre_update_option_wpforo_recaptcha' );
	}

	/**
	 * Tear down test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		WPF()->cache->clean_files( $this->cache_dir . '/item/option' );

		foreach ( [ '/item/option', '/item', '' ] as $folder ) {
			if ( is_dir( $this->cache_dir . $folder ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove the folder created by the test.
				rmdir( $this->cache_dir . $folder );
			}
		}

		WPF()->folders = [];
		WPF()->cache   = null;

		unset( $GLOBALS['current_screen'] );

		parent::tearDown();
	}

	/**
	 * Test that wpForo does not cache the masked switches.
	 *
	 * @return void
	 */
	public function test_masked_switches_are_not_cached(): void {
		new OptionFilter();

		// The first read creates the cache file, the second one uses it.
		foreach ( [ 'stored', 'cached' ] as $source ) {
			$options = $this->read_options();

			self::assertFalse( $options['topic_editor'], $source );
			self::assertFalse( $options['post_editor'], $source );
			self::assertTrue( $options['wpf_login_form'], $source );
			self::assertSame( 'some site key', $options['site_key'], $source );
		}

		// hCaptcha does not protect the forum anymore.
		hcaptcha()->settings()->set( 'wpforo_status', [] );

		$options = $this->read_options();

		self::assertTrue( $options['topic_editor'] );
		self::assertFalse( $options['post_editor'] );
	}

	/**
	 * Test that switches cached with the mask of hCaptcha 5.6.0 are replaced with the stored ones.
	 *
	 * @return void
	 */
	public function test_switches_masked_in_cache_are_restored(): void {
		$mask = static function ( $options ) {
			$options['topic_editor'] = 0;

			return $options;
		};

		add_filter( 'option_wpforo_recaptcha', $mask );

		self::assertFalse( $this->read_options()['topic_editor'] );

		remove_filter( 'option_wpforo_recaptcha', $mask );

		$subject = new OptionFilter();

		// The settings page shows the stored values.
		set_current_screen( 'toplevel_page_wpforo-overview' );

		self::assertTrue( $this->read_options()['topic_editor'] );
		self::assertSame( 10, has_action( 'wpforo_after_init_base_classes', [ $subject, 'clean_wpforo_cache' ] ) );

		$subject->clean_wpforo_cache();

		// Without hCaptcha, wpForo reads the stored values again.
		remove_filter( 'wpforo_get_option', [ $subject, 'filter_wpforo' ], PHP_INT_MIN );

		self::assertTrue( $this->read_options()['topic_editor'] );
	}

	/**
	 * Test that the cache with the stored switches is not cleaned.
	 *
	 * @return void
	 */
	public function test_valid_cache_is_not_cleaned(): void {
		$subject = new OptionFilter();

		$this->read_options();
		$this->read_options();

		self::assertFalse( has_action( 'wpforo_after_init_base_classes', [ $subject, 'clean_wpforo_cache' ] ) );
	}

	/**
	 * Test that masked switches saved back do not replace the stored ones.
	 *
	 * @return void
	 */
	public function test_masked_switches_saved_back_keep_stored_settings(): void {
		new OptionFilter();

		$options                   = $this->read_options();
		$options['theme']          = 'dark';
		$options['wpf_login_form'] = false;

		update_option( 'wpforo_recaptcha', $options );

		$stored = get_option( 'wpforo_recaptcha' );

		self::assertTrue( $stored['topic_editor'] );
		self::assertFalse( $stored['post_editor'] );
		self::assertFalse( $stored['wpf_login_form'] );
		self::assertSame( 'dark', $stored['theme'] );
	}

	/**
	 * Test that other wpForo options are not changed.
	 *
	 * @return void
	 */
	public function test_other_options(): void {
		$options = [ 'topic_editor' => true ];

		new OptionFilter();

		self::assertSame( $options, apply_filters( 'wpforo_get_option', $options, 'wpforo_general', [], true ) );
		self::assertFalse( apply_filters( 'wpforo_get_option', false, 'wpforo_recaptcha', null, true ) );
	}

	/**
	 * Read the reCAPTCHA settings as wpForo does.
	 *
	 * @return array
	 */
	private function read_options(): array {
		return wpforo_get_option( 'wpforo_recaptcha', self::DEFAULTS );
	}
}
