<?php
/**
 * WaitlistTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\Blocksy;

use Blocksy\Plugin;
use HCaptcha\Blocksy\Waitlist;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use ReflectionClass;
use ReflectionException;
use WP_Error;

/**
 * Test Waitlist class.
 *
 * @group blocksy
 */
class WaitlistTest extends HCaptchaPluginWPTestCase {

	/**
	 * WooCommerce and Blocksy Companion entry files.
	 *
	 * @var string[]
	 */
	protected static $plugin = [
		'woocommerce/woocommerce.php',
		'blocksy-companion/blocksy-companion.php',
	];

	/**
	 * Skip installation side effects when loading WooCommerce.
	 *
	 * @var string[]
	 */
	protected static array $plugin_silent_activation = [ 'woocommerce/woocommerce.php' ];

	/**
	 * Avoid running WooCommerce's installer in a partially bootstrapped theme.
	 */
	protected function before_load_test_plugins(): void {
		// In this fixture the theme is loaded before WooCommerce.
		if ( ! blocksy_manager()->woocommerce ) {
			add_action( 'woocommerce_loaded', [ blocksy_manager(), 'boot_woocommerce_integration' ] );
		}

		$plugin = get_plugin_data( WP_PLUGIN_DIR . '/woocommerce/woocommerce.php', false, false );
		update_option( 'woocommerce_version', $plugin['Version'] );
	}

	/**
	 * Blocksy theme stylesheet.
	 *
	 * @var string
	 */
	protected static string $theme = 'blocksy';

	/**
	 * Hooks to replay after loading the plugins.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [
		'plugins_loaded',
		'init',
	];

	/**
	 * Optional incorrect usage notice raised by the live plugin.
	 *
	 * @var string[]
	 */
	protected static array $plugin_optional_incorrect_usage = [ "add_theme_support( 'title-tag' )" ];

	/**
	 * Test that the live Blocksy stack is loaded for the waitlist integration.
	 *
	 * @return void
	 */
	public function test_live_blocksy_stack_is_loaded(): void {
		$theme_file  = wp_normalize_path( ( new ReflectionClass( 'Blocksy_Screen_Manager' ) )->getFileName() );
		$plugin_file = wp_normalize_path( ( new ReflectionClass( Plugin::class ) )->getFileName() );

		self::assertTrue( is_plugin_active( 'woocommerce/woocommerce.php' ) );
		self::assertTrue( is_plugin_active( 'blocksy-companion/blocksy-companion.php' ) );
		self::assertSame( 'blocksy', get_stylesheet() );
		self::assertStringStartsWith( wp_normalize_path( get_theme_root() . '/blocksy/' ), $theme_file );
		self::assertStringStartsWith( wp_normalize_path( WP_PLUGIN_DIR . '/blocksy-companion/' ), $plugin_file );
	}

	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		unset( $_POST );

		parent::tearDown();
	}

	/**
	 * Test constructor and init_hooks().
	 *
	 * @return void
	 */
	public function test_constructor_and_init_hooks(): void {
		$subject = new Waitlist();

		self::assertSame(
			10,
			has_action( 'blocksy:ext:woocommerce-extra:waitlist:subscribe:fields', [ $subject, 'render_field' ] )
		);
		self::assertSame(
			10,
			has_filter( 'blocksy:ext:woocommerce-extra:waitlist:subscribe:validate', [ $subject, 'verify' ] )
		);
		self::assertSame( 10, has_action( 'wp_head', [ $subject, 'print_inline_styles' ] ) );
		self::assertSame( 9, has_action( 'wp_print_footer_scripts', [ $subject, 'enqueue_scripts' ] ) );
		self::assertSame( 10, has_filter( 'script_loader_tag', [ $subject, 'add_type_module' ] ) );
	}

	/**
	 * Another plugin can lose the value of the script filter.
	 *
	 * @return void
	 */
	public function test_needs_scripts(): void {
		$subject = new Waitlist();

		self::assertFalse( $subject->needs_scripts( null ) );
		self::assertTrue( $subject->needs_scripts( true ) );
	}

	/**
	 * A product in stock has no subscription form and must not schedule the SDK.
	 */
	public function test_empty_waitlist_layer(): void {
		$hook = 'blocksy:woocommerce:product:custom:layer';
		remove_all_actions( $hook );
		new Waitlist();
		hcaptcha()->form_shown = false;

		ob_start();
		do_action( $hook, [ 'id' => 'product_waitlist' ] );
		$output = ob_get_clean();

		self::assertSame( '', $output );
		self::assertFalse( hcaptcha()->form_shown );
	}

	/**
	 * The subscription form has one widget with any version of Blocksy Companion.
	 *
	 * @param string $layer_id Layer ID.
	 * @param bool   $action   Whether the form has the action for its fields. Older versions do not have it.
	 * @param int    $expected Expected number of widgets.
	 *
	 * @dataProvider dp_test_waitlist_layer
	 */
	public function test_waitlist_layer( string $layer_id, bool $action, int $expected ): void {
		$hook   = 'blocksy:woocommerce:product:custom:layer';
		$fields = 'blocksy:ext:woocommerce-extra:waitlist:subscribe:fields';
		$button = '<button class="ct-button" type="submit"><span>Join Waitlist</span></button>';

		remove_all_actions( $hook );
		remove_all_actions( $fields );
		new Waitlist();

		add_action(
			$hook,
			static function () use ( $action, $fields, $button ) {
				echo '<form class="ct-product-waitlist-form"><input type="email" name="email">';

				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Test fixture.
				echo $button;

				if ( $action ) {
					do_action( $fields ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Third-party hook.
				}

				echo '</form><button class="ct-button unsubscribe" type="submit">Unsubscribe</button>';
			}
		);

		ob_start();
		do_action( $hook, [ 'id' => $layer_id ] ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Third-party hook.
		$output = ob_get_clean();

		self::assertSame( $expected, substr_count( $output, '<h-captcha' ) );
		self::assertSame( $expected, substr_count( $output, 'name="hcaptcha_blocksy_waitlist_nonce"' ) );
		self::assertSame( 1, substr_count( $output, $button ) );

		if ( $expected ) {
			self::assertLessThan( strpos( $output, '</form>' ), strpos( $output, '<h-captcha' ) );
		}
	}

	/**
	 * Data provider for test_waitlist_layer().
	 *
	 * @return array
	 */
	public function dp_test_waitlist_layer(): array {
		return [
			'current version' => [ 'product_waitlist', true, 1 ],
			'older version'   => [ 'product_waitlist', false, 1 ],
			'other layer'     => [ 'some_other', false, 0 ],
		];
	}

	/**
	 * Every call to the common subscription template gets an independent field.
	 */
	public function test_shared_waitlist_fields(): void {
		$hook = 'blocksy:ext:woocommerce-extra:waitlist:subscribe:fields';
		remove_all_actions( $hook );
		new Waitlist();

		foreach ( [ 'product', 'quick-view', 'shortcode' ] as $location ) {
			ob_start();
			do_action( $hook );
			$output = ob_get_clean();

			self::assertSame( 1, substr_count( $output, 'name="hcaptcha_blocksy_waitlist_nonce"' ), $location );
		}
	}

	/**
	 * Test verify().
	 *
	 * @return void
	 */
	public function test_verify(): void {
		$product_id = 42;
		$email      = 'test@example.com';

		$this->prepare_verify_post( 'hcaptcha_blocksy_waitlist_nonce', 'hcaptcha_blocksy_waitlist' );
		$this->prepare_widget_id();

		$_POST['product_id'] = $product_id;
		$_POST['email']      = $email;

		$subject = new Waitlist();

		$result = $subject->verify( null, $product_id, $email );

		self::assertNull( $result );
	}

	/**
	 * Test verify() when not verified.
	 *
	 * @return void
	 */
	public function test_verify_not_verified(): void {
		$product_id = 42;
		$email      = 'test@example.com';

		$this->prepare_verify_post( 'hcaptcha_blocksy_waitlist_nonce', 'hcaptcha_blocksy_waitlist', false );
		$this->prepare_widget_id();

		$_POST['product_id'] = $product_id;
		$_POST['email']      = $email;

		$subject = new Waitlist();

		$result = $subject->verify( null, $product_id, $email );

		self::assertInstanceOf( WP_Error::class, $result );
	}

	/**
	 * Test verify() with existing WP_Error.
	 *
	 * @return void
	 */
	public function test_verify_with_existing_wp_error(): void {
		$product_id = 42;
		$email      = 'test@example.com';
		$existing   = new WP_Error( 'some_error', 'Some error' );

		$this->prepare_verify_post( 'hcaptcha_blocksy_waitlist_nonce', 'hcaptcha_blocksy_waitlist', false );
		$this->prepare_widget_id();

		$_POST['product_id'] = $product_id;
		$_POST['email']      = $email;

		$subject = new Waitlist();

		$result = $subject->verify( $existing, $product_id, $email );

		self::assertInstanceOf( WP_Error::class, $result );
		self::assertNotEmpty( $result->get_error_messages( 'hcaptcha_error' ) );
		self::assertNotEmpty( $result->get_error_messages( 'some_error' ) );
	}

	/**
	 * Test verify() with a non-null, non-WP_Error value.
	 *
	 * @return void
	 */
	public function test_verify_with_non_standard_value(): void {
		$product_id = 42;
		$email      = 'test@example.com';

		$this->prepare_verify_post( 'hcaptcha_blocksy_waitlist_nonce', 'hcaptcha_blocksy_waitlist' );
		$this->prepare_widget_id();

		$_POST['product_id'] = $product_id;
		$_POST['email']      = $email;

		$subject = new Waitlist();

		// Pass a non-null, non-WP_Error value — should be reset to null.
		$result = $subject->verify( 'some_string', $product_id, $email );

		self::assertNull( $result );
	}

	/**
	 * Test verify() when widget id is missing.
	 *
	 * @return void
	 */
	public function test_verify_missing_widget_id(): void {
		$product_id = 42;
		$email      = 'test@example.com';

		$this->prepare_verify_post( 'hcaptcha_blocksy_waitlist_nonce', 'hcaptcha_blocksy_waitlist' );

		$_POST['product_id'] = $product_id;
		$_POST['email']      = $email;

		$subject = new Waitlist();

		$result = $subject->verify( null, $product_id, $email );

		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 'Bad hCaptcha signature!', $result->get_error_message( 'hcaptcha_error' ) );
	}

	/**
	 * Test get_entry().
	 *
	 * @return void
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_get_entry(): void {
		$product_id = wp_insert_post(
			[
				'post_title'  => 'Test Product',
				'post_status' => 'publish',
				'post_type'   => 'product',
			]
		);

		$_POST['product_id'] = (string) $product_id;

		$subject = new Waitlist();
		$method  = $this->set_method_accessibility( $subject, 'get_entry' );

		$form_data = [
			'h-captcha-response' => 'some-response',
			'email'              => 'test@example.com',
			'product_id'         => (string) $product_id,
			// Additional form field must be preserved.
			'some_other_field'   => 'value',
		];

		$actual = $method->invoke( $subject, $form_data, $product_id, 'native@example.com' );

		self::assertSame( 'hcaptcha_blocksy_waitlist_nonce', $actual['nonce_name'] );
		self::assertSame( 'hcaptcha_blocksy_waitlist', $actual['nonce_action'] );
		self::assertSame( 'some-response', $actual['h-captcha-response'] );
		self::assertNotNull( $actual['form_date_gmt'] );
		self::assertSame( 'native@example.com', $actual['data']['email'] );
		self::assertSame( [ 'native@example.com' ], $actual['email_addresses'] );
		self::assertSame( (string) $product_id, $actual['data']['product_id'] );
		self::assertSame(
			[
				'source'  => HCaptcha::get_class_source( Waitlist::class ),
				'form_id' => 'waitlist',
			],
			$actual['expected_id']
		);
		self::assertSame( 'value', $actual['data']['some_other_field'] );
	}

	/**
	 * Prepare hCaptcha widget id.
	 *
	 * @param array $id Widget id.
	 *
	 * @return void
	 * @noinspection PhpSameParameterValueInspection
	 */
	private function prepare_widget_id( array $id = [] ): void {
		$id = array_merge(
			[
				'source'  => HCaptcha::get_class_source( Waitlist::class ),
				'form_id' => 'waitlist',
			],
			$id
		);

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $id );
	}

	/**
	 * Test add_type_module().
	 *
	 * @return void
	 */
	public function test_add_type_module(): void {
		$subject = new Waitlist();

		// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript
		$tag = '<script src="/assets/js/hcaptcha-blocksy.js"></script>';

		self::assertSame( $tag, $subject->add_type_module( $tag, 'other-handle', '' ) );
		self::assertStringContainsString(
			'type="module"',
			$subject->add_type_module( $tag, 'hcaptcha-blocksy', '' )
		);
	}

	/**
	 * Test enqueue_scripts().
	 *
	 * @return void
	 */
	public function test_enqueue_scripts(): void {
		wp_dequeue_script( 'hcaptcha-blocksy' );
		hcaptcha()->form_shown = false;

		$subject = new Waitlist();

		$subject->enqueue_scripts();
		self::assertFalse( wp_script_is( 'hcaptcha-blocksy' ) );

		hcaptcha()->form_shown = true;

		$subject->enqueue_scripts();
		self::assertTrue( wp_script_is( 'hcaptcha-blocksy' ) );
	}

	/**
	 * Test print_inline_styles().
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	public function test_print_inline_styles(): void {
		$subject = new Waitlist();

		ob_start();

		$subject->print_inline_styles();

		$output = ob_get_clean();

		self::assertStringContainsString( '.ct-product-waitlist-form input[type="email"]', $output );
		self::assertStringContainsString( '.ct-product-waitlist-form h-captcha', $output );
		self::assertStringContainsString( '.ct-product-waitlist-form button', $output );
	}
}
