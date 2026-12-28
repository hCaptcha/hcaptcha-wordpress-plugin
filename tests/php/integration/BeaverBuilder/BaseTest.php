<?php
/**
 * BaseTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\BeaverBuilder;

use FLBuilderModule;
use HCaptcha\BeaverBuilder\Base;
use HCaptcha\BeaverBuilder\Subscribe;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use Mockery;
use tad\FunctionMocker\FunctionMocker;

/**
 * Class BaseTest
 *
 * @group beaver-builder
 * @group beaver-builder-base
 */
class BaseTest extends HCaptchaPluginWPTestCase {

	/**
	 * Plugin relative path.
	 *
	 * @var string
	 */
	protected static $plugin = 'bb-plugin/fl-builder.php';

	/**
	 * Hooks to replay after loading Beaver Builder.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [
		'plugins_loaded',
		'init',
	];

	/**
	 * Load Beaver Builder modules after the WordPress test bootstrap.
	 *
	 * @var bool
	 */
	protected static bool $force_plugin_load_hooks = true;

	/** Preserve the inline row and the stacked form's original focus order. */
	public function test_subscribe_layouts(): void {
		$module       = Mockery::mock( FLBuilderModule::class );
		$module->slug = 'subscribe-form';
		$subject      = new Subscribe();
		$button       = '<div class="fl-form-button"><div><a>Subscribe</a></div></div>';
		$success      = '<div class="fl-form-success-message"></div>';

		foreach ( [ 'inline', 'stacked' ] as $layout ) {
			$html   = '<div class="fl-subscribe-form fl-subscribe-form-' . $layout . '">' . $button . $success . '</div>';
			$out    = $subject->add_subscribe_captcha( $html, $module );
			$widget = strpos( $out, 'name="hcaptcha-widget-id"' );

			self::assertSame( 1, substr_count( $out, 'name="hcaptcha-widget-id"' ) );
			self::assertStringContainsString( $button, $out );
			self::assertSame( 'inline' === $layout, $widget > strpos( $out, $button ) );
			self::assertLessThan( strpos( $out, $success ), $widget );
		}
	}

	/**
	 * Rendering an enclosing feed must not reprocess a nested subscription.
	 */
	public function test_subscribe_in_feed(): void {
		$module       = Mockery::mock( FLBuilderModule::class );
		$module->slug = 'subscribe-form';
		$subject      = new Subscribe();
		$html         = '<div class="fl-subscribe-form fl-form"><div class="fl-form-button"></div></div>';
		$inner        = $subject->add_subscribe_captcha( $html, $module );
		self::assertSame( 1, substr_count( $inner, 'name="hcaptcha-widget-id"' ) );
		$module->slug = 'post-grid';
		self::assertSame( $inner, $subject->add_subscribe_captcha( $inner, $module ) );
	}

	/**
	 * Test init_hooks().
	 *
	 * @return void
	 */
	public function test_init_hooks(): void {
		$subject = Mockery::mock( Base::class )->makePartial();

		$subject->init_hooks();

		self::assertSame( 9, has_action( 'wp_print_footer_scripts', [ $subject, 'enqueue_scripts' ] ) );
		self::assertSame( 10, has_filter( 'script_loader_tag', [ $subject, 'add_type_module' ] ) );
	}

	/**
	 * Test add_hcap_form().
	 *
	 * @return void
	 */
	public function test_add_hcap_form(): void {
		$button    = '<div class="fl-button-wrap some"><button class="fl-button">Submit</button></div>';
		$out       = 'some output ' . $button . ' more output';
		$args      = [
			'action' => 'hcaptcha_login',
			'name'   => 'hcaptcha_login_nonce',
			'id'     => [
				'source'  => [],
				'form_id' => 'login',
			],
		];
		$hcap_form = $this->get_hcap_form( $args );
		$hcaptcha  = '<div class="fl-input-group fl-hcaptcha">' . $hcap_form . '</div>';
		$expected  = 'some output ' . $hcaptcha . $button . ' more output';

		$subject = Mockery::mock( Base::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		self::assertSame( $expected, $subject->add_hcap_form( $out, null ) );
	}

	/**
	 * Test enqueue_scripts().
	 *
	 * @return void
	 */
	public function test_enqueue_scripts(): void {
		$subject = Mockery::mock( Base::class )->makePartial();

		$subject->enqueue_scripts();

		self::assertFalse( wp_script_is( 'hcaptcha-beaver-builder' ) );

		hcaptcha()->form_shown = true;

		$subject->enqueue_scripts();

		self::assertTrue( wp_script_is( 'hcaptcha-beaver-builder' ) );
	}

	/**
	 * Tests add_type_module().
	 *
	 * @return void
	 * @noinspection JSUnresolvedLibraryURL
	 */
	public function test_add_type_module(): void {
		// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript
		$tag      = '<script src="https://test.test/a.js">some</script>';
		$expected = '<script type="module" src="https://test.test/a.js">some</script>';
		// phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedScript

		$subject = Mockery::mock( Base::class )->makePartial();

		// Wrong tag.
		self::assertSame( $tag, $subject->add_type_module( $tag, 'some-handle', '' ) );

		// Beaver Builder tag.
		self::assertSame( $expected, $subject->add_type_module( $tag, 'hcaptcha-beaver-builder', '' ) );
	}

	/** The subscription handler checks the same address as the native module. */
	public function test_subscribe_mailbox(): void {
		$_POST['email'] = wp_slash( "reader@exam\0ple.com" );
		$addresses      = [];
		FunctionMocker::replace(
			'\\HCaptcha\\Helpers\\API::verify_post',
			static function ( $name, $action, $id, $entry ) use ( &$addresses ) {
				$addresses = $entry['email_addresses'];

				return null;
			}
		);
		( new Subscribe() )->verify();

		self::assertSame( [ 'reader@exam0ple.com' ], $addresses );
	}
}
