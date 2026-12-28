<?php
/**
 * BaseTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\EssentialBlocks;

use HCaptcha\EssentialBlocks\Form;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use Mockery;
use ReflectionClass;
use ReflectionException;
use WP_Block;
use WP_Block_Type_Registry;

/**
 * Class FormTest
 *
 * @group essential-blocks
 * @group essential-blocks-form
 */
class FormTest extends HCaptchaPluginWPTestCase {
	/**
	 * Native reCAPTCHA children disappear before Essential Blocks renders them.
	 */
	public function test_native_recaptcha_block_is_removed(): void {
		$subject = new Form();
		$block   = [
			'blockName'   => 'essential-blocks/form',
			'innerBlocks' => [
				[
					'blockName' => 'essential-blocks/form-input',
					'innerHTML' => '<input>',
				],
				[
					'blockName' => 'essential-blocks/form-recaptcha',
					'innerHTML' => '<div>native</div>',
				],
			],
		];

		$filtered = $subject->disable_native_recaptcha_block( $block );

		self::assertSame( $block['innerBlocks'][0], $filtered['innerBlocks'][0] );
		self::assertSame( 'core/html', $filtered['innerBlocks'][1]['blockName'] );
		self::assertSame( '', $filtered['innerBlocks'][1]['innerHTML'] );
	}

	/**
	 * A parsed block returned as null by another filter passes through.
	 */
	public function test_disable_native_recaptcha_block_accepts_null(): void {
		self::assertSame( [], ( new Form() )->disable_native_recaptcha_block( null ) );
	}

	/**
	 * Fall back to the form element ID when the submit button has no native ID.
	 */
	public function test_get_form_id_without_native_submit_button(): void {
		$subject = new Form();
		$method  = $this->set_method_accessibility( $subject, 'get_form_id_from_block_content' );

		self::assertSame( 'fallback', $method->invoke( $subject, '<form id="fallback"></form>' ) );
		self::assertSame( '0', $method->invoke( $subject, '<div>no form</div>' ) );
	}

	/**
	 * Plugin relative path.
	 *
	 * @var string
	 */
	protected static $plugin = 'essential-blocks/essential-blocks.php';

	/**
	 * Hooks to replay after loading Essential Blocks.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [
		'plugins_loaded',
		'init',
	];

	/**
	 * Register Essential Blocks after the WordPress test bootstrap.
	 *
	 * @var bool
	 */
	protected static bool $force_plugin_load_hooks = true;

	/**
	 * Test init_hooks().
	 *
	 * @param bool $frontend Whether the request is on the frontend.
	 *
	 * @return void
	 * @dataProvider dp_test_init_hooks
	 */
	public function test_init_hooks( bool $frontend ): void {
		if ( ! $frontend ) {
			add_filter( 'wp_doing_ajax', '__return_true' );
		}

		$subject = new Form();

		self::assertTrue( hcaptcha()->settings()->is_on( 'recaptcha_compat_off' ) );

		self::assertSame( 9, has_action( 'wp_ajax_eb_form_submit', [ $subject, 'verify' ] ) );
		self::assertSame( 9, has_action( 'wp_ajax_nopriv_eb_form_submit', [ $subject, 'verify' ] ) );

		if ( $frontend ) {
			self::assertSame( 10, has_filter( 'render_block', [ $subject, 'add_hcaptcha' ] ) );
			self::assertSame( 10, has_action( 'wp_head', [ $subject, 'print_inline_styles' ] ) );
			self::assertFalse( has_action( 'wp_print_footer_scripts', [ $subject, 'enqueue_scripts' ] ) );
		} else {
			self::assertFalse( has_filter( 'render_block', [ $subject, 'add_hcaptcha' ] ) );
			self::assertFalse( has_action( 'wp_head', [ $subject, 'print_inline_styles' ] ) );
			self::assertFalse( has_action( 'wp_print_footer_scripts', [ $subject, 'enqueue_scripts' ] ) );
		}
	}

	/**
	 * Data provider for test_init_hooks().
	 *
	 * @return array
	 */
	public function dp_test_init_hooks(): array {
		return [
			[ true ],
			[ false ],
		];
	}

	/**
	 * Test add_hcaptcha().
	 *
	 * @param string $content  The content to filter.
	 * @param array  $block    The block attributes.
	 * @param string $expected The expected filtered content.
	 *
	 * @return void
	 * @dataProvider dp_test_add_hcaptcha
	 */
	public function test_add_hcaptcha( string $content, array $block, string $expected ): void {
		$instance = Mockery::mock( WP_Block::class )->makePartial();

		$args = [
			'action' => 'hcaptcha_essential_blocks',
			'name'   => 'hcaptcha_essential_blocks_nonce',
			'id'     => [
				'source'  => [ 'essential-blocks/essential-blocks.php' ],
				'form_id' => 'eb-form-xmouf',
			],
		];

		$hcap_form = $this->get_hcap_form( $args );
		$expected  = str_replace( '{hcaptcha}', $hcap_form . "\n", $expected );

		$subject = new Form();

		self::assertSame( $expected, $subject->add_hcaptcha( $content, $block, $instance ) );
	}

	/**
	 * Test hCaptcha in a form rendered by the live Essential Blocks block.
	 *
	 * @return void
	 */
	public function test_live_form_block(): void {
		$subject = new Form();
		$class   = new ReflectionClass( \EssentialBlocks\Blocks\Form::class );
		$content = '<!-- wp:essential-blocks/form {"blockId":"eb-form-live","formId":"live-form","formType":"contact_form"} -->' .
			'<input type="email" name="email" />' .
			'<!-- /wp:essential-blocks/form -->';
		$html    = do_blocks( $content );

		self::assertTrue( is_plugin_active( static::$plugin ) );
		self::assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'essential-blocks/form' ) );
		self::assertStringStartsWith(
			wp_normalize_path( WP_PLUGIN_DIR . '/essential-blocks/' ),
			wp_normalize_path( (string) $class->getFileName() )
		);
		self::assertStringContainsString( '<form id="live-form"', $html );
		self::assertStringContainsString( 'class="btn btn-primary eb-form-submit-button"', $html );
		self::assertStringContainsString( 'data-id="eb-form-live"', $html );
		self::assertStringContainsString( 'name="hcaptcha_essential_blocks_nonce"', $html );
		self::assertSame( 9, has_action( 'wp_print_footer_scripts', [ $subject, 'enqueue_scripts' ] ) );
		self::assertSame( 10, has_filter( 'render_block', [ $subject, 'add_hcaptcha' ] ) );
	}

	/**
	 * Data provider for test_add_hcaptcha().
	 *
	 * @return array
	 */
	public function dp_test_add_hcaptcha(): array {
		return [
			'Not an essential blocks form' => [
				'<div class="example-block"></div>',
				[ 'blockName' => 'core/paragraph' ],
				'<div class="example-block"></div>',
			],
			'Essential Blocks Form'        => [
				'<form id="ebf-faf933" class="example-form"><div class="eb-form-submit>Submit</div><button type="submit" class="eb-form-submit-button" data-id="eb-form-xmouf">Send</button></form>',
				[ 'blockName' => 'essential-blocks/form' ],
				'<form id="ebf-faf933" class="example-form">{hcaptcha}<div class="eb-form-submit>Submit</div><button type="submit" class="eb-form-submit-button" data-id="eb-form-xmouf">Send</button></form>',
			],
		];
	}

	/**
	 * Test verify().
	 *
	 * @return void
	 */
	public function test_verify(): void {
		$this->prepare_verify_post( 'hcaptcha_essential_blocks_nonce', 'hcaptcha_essential_blocks' );

		$form_id = 'eb-form-xmouf';

		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$form_data['h-captcha-response']              = $_POST['h-captcha-response'];
		$form_data['hcaptcha_essential_blocks_nonce'] = $_POST['hcaptcha_essential_blocks_nonce'];
		$form_data[ HCaptcha::HCAPTCHA_WIDGET_ID ]    = $this->get_widget_id( $form_id );
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash

		unset( $_POST['h-captcha-response'], $_POST['hcaptcha_essential_blocks_nonce'] );

		$_POST['form_id']   = $form_id;
		$_POST['form_data'] = wp_json_encode( $form_data );

		$subject = new Form();

		$subject->verify();
	}

	/**
	 * Test verify() when not verified.
	 *
	 * @return void
	 */
	public function test_verify_not_verified(): void {
		$die_arr  = [];
		$expected = [
			'',
			'',
			[ 'response' => null ],
		];

		$this->prepare_verify_post( 'hcaptcha_essential_blocks_nonce', 'hcaptcha_essential_blocks', false );

		$form_id = 'eb-form-xmouf';

		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$form_data['h-captcha-response']              = $_POST['h-captcha-response'];
		$form_data['hcaptcha_essential_blocks_nonce'] = $_POST['hcaptcha_essential_blocks_nonce'];
		$form_data[ HCaptcha::HCAPTCHA_WIDGET_ID ]    = $this->get_widget_id( $form_id );
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash

		unset( $_POST['h-captcha-response'], $_POST['hcaptcha_essential_blocks_nonce'] );

		$_POST['form_id']   = $form_id;
		$_POST['form_data'] = wp_json_encode( $form_data );

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$subject = new Form();

		ob_start();
		$subject->verify();
		$json = ob_get_clean();

		self::assertSame( '{"success":false,"data":"The hCaptcha is invalid."}', $json );
		self::assertSame( $expected, $die_arr );
	}

	/**
	 * Test get_entry().
	 *
	 * @return void
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_get_entry(): void {
		$subject = new Form();
		$method  = $this->set_method_accessibility( $subject, 'get_entry' );

		$form_data = [
			'hcap_fst_token'                  => 'token',
			'first-name'                      => 'Melany',
			'last-name'                       => 'Doe',
			'subject'                         => 'Subject',
			'hcap_hp_ICPZEfGu4px3'            => '',
			'email'                           => 'your.email+fakedata80629@gmail.com',
			'message'                         => 'Message',
			'hcaptcha-widget-id'              => 'widget-id',
			'h-captcha-response'              => 'response',
			'hcaptcha_essential_blocks_nonce' => 'nonce',
			'_wp_http_referer'                => '/essential-blocks/',
			'hcap_hp_sig'                     => 'sig',
		];

		$actual = $method->invoke( $subject, $form_data, 'eb-form-xmouf' );

		self::assertSame(
			[
				'nonce_name'         => 'hcaptcha_essential_blocks_nonce',
				'nonce_action'       => 'hcaptcha_essential_blocks',
				'h-captcha-response' => 'response',
				'post_data'          => $form_data,
				'data'               => [
					'first-name' => 'Melany',
					'last-name'  => 'Doe',
					'subject'    => 'Subject',
					'message'    => 'Message',
				],
				'expected_id'        => [
					'source'  => [ 'essential-blocks/essential-blocks.php' ],
					'form_id' => 'eb-form-xmouf',
				],
				'email_addresses'    => [],
			],
			$actual
		);
	}

	/**
	 * Test print_inline_styles().
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	public function test_print_inline_styles(): void {
		$subject = new Form();

		ob_start();

		$subject->print_inline_styles();
		$css = (string) ob_get_clean();

		self::assertStringContainsString( '<style>', $css );
		self::assertStringContainsString( '.wp-block-essential-blocks-form', $css );
		self::assertStringContainsString( 'margin', $css );
		self::assertStringContainsString( '.form-layout-inline', $css );
		self::assertMatchesRegularExpression( '/flex-wrap:\s*wrap/', $css );
		self::assertMatchesRegularExpression( '/flex-shrink:\s*0/', $css );
	}

	/**
	 * Test add_type_module().
	 *
	 * @return void
	 */
	public function test_add_type_module(): void {
		$subject = new Form();

		// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript
		$tag = '<script src="/assets/js/hcaptcha-essential-blocks.js"></script>';

		self::assertSame( $tag, $subject->add_type_module( $tag, 'other-handle', '' ) );
		self::assertStringContainsString(
			'type="module"',
			$subject->add_type_module( $tag, 'hcaptcha-essential-blocks', '' )
		);
	}

	/**
	 * Test enqueue_scripts().
	 *
	 * @return void
	 */
	public function test_enqueue_scripts(): void {
		$subject = Mockery::mock( Form::class )->makePartial();

		$subject->enqueue_scripts();

		self::assertTrue( wp_script_is( 'hcaptcha-essential-blocks' ) );
		self::assertContains( 'wp-hooks', wp_scripts()->registered['hcaptcha-essential-blocks']->deps );
	}

	/**
	 * Get hCaptcha widget id.
	 *
	 * @param string $form_id Form id.
	 *
	 * @return string
	 */
	private function get_widget_id( string $form_id ): string {
		return HCaptcha::widget_id_value(
			[
				'source'  => [ 'essential-blocks/essential-blocks.php' ],
				'form_id' => $form_id,
			]
		);
	}
	/**
	 * Apply email policy to trusted stored Essential Blocks fields.
	 *
	 * @param bool $blocked Whether the trusted email is disposable.
	 *
	 * @dataProvider dp_sec063_email_policy
	 * @noinspection PhpUndefinedConstantInspection
	 */
	public function test_sec063_typed_email_policy( bool $blocked ): void {
		global $wpdb;
		$this->prepare_verify_request( 'sec063-challenge' );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		set_transient( 'hcaptcha_disposable_email_blocklist', [ 'sec063-disposable.test' => true ] );
		// The fixture uses the native plugin settings table.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			ESSENTIAL_BLOCKS_FORM_SETTINGS_TABLE,
			[
				'block_id'     => 'sec063',
				'title'        => 'Email policy',
				'fields'       => maybe_serialize(
					[
						'billing_address' => (object) [
							'type'  => 'email',
							'label' => 'Payment contact',
						],
						'contact_address' => (object) [
							'type'  => 'email',
							'label' => 'Другой адрес',
						],
						'email'           => (object) [
							'type'  => 'text',
							'label' => 'Other',
						],
					]
				),
				'form_options' => '',
				'settings'     => '',
				'created_by'   => 0,
				'updated_at'   => current_time( 'mysql' ),
			]
		);
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $this->get_widget_id( 'sec063' );
		$subject                               = new Form();
		$entry                                 = $this->set_method_accessibility( $subject, 'get_entry' )->invoke(
			$subject,
			[
				'billing_address' => $blocked ? 'person@sec063-disposable.test' : 'person@example.com',
				'contact_address' => 'reader@example.com',
				'email'           => 'spoof@sec063-disposable.test',
			],
			'sec063'
		);

		self::assertSame( $blocked ? 'Please use a permanent email address.' : null, API::verify_request( null, $entry ) );
	}
	/**
	 * Exercise both policy rejection and permanent address acceptance.
	 *
	 * @return array
	 */
	public function dp_sec063_email_policy(): array {
		return [
			'disposable' => [ true ],
			'permanent'  => [ false ],
		];
	}

	/** Match the key used by the submission handler. */
	public function test_native_form_key(): void {
		$subject          = new Form();
		$_POST['form_id'] = 'Form%20Key';

		self::assertSame( 'form20key', $this->set_method_accessibility( $subject, 'get_form_id' )->invoke( $subject ) );
	}
}
