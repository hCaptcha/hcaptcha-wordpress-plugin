<?php
/**
 * FormTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\Spectra;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Spectra\Form;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use Mockery;
use ReflectionException;
use ReflectionMethod;
use RuntimeException;
use UAGB_Forms;
use WP_Block;
use tad\FunctionMocker\FunctionMocker;

/**
 * Test Form class.
 *
 * @group spectra
 */
class FormTest extends HCaptchaPluginWPTestCase {

	/**
	 * Spectra plugin entry file.
	 *
	 * @var string
	 */
	protected static $plugin = 'ultimate-addons-for-gutenberg/ultimate-addons-for-gutenberg.php';

	/**
	 * Hooks to replay after loading Spectra.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [
		'plugins_loaded',
		'init',
	];

	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		unset( $_POST, $_REQUEST['nonce'] );

		parent::tearDown();
	}

	/**
	 * Test init_hooks().
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_init_hooks(): void {
		$subject = new Form();

		self::assertTrue( is_plugin_active( static::$plugin ) );
		self::assertTrue( class_exists( 'UAGB_Loader', false ) );
		self::assertTrue( class_exists( 'UAGB_Forms', false ) );
		self::assertArrayHasKey( 'uagb/forms', uagb_block()->get_blocks() );
		self::assertSame(
			10,
			has_action( 'wp_ajax_nopriv_uagb_process_forms', [ UAGB_Forms::get_instance(), 'process_forms' ] )
		);
		self::assertSame( 9, has_filter( 'wp_ajax_uagb_process_forms', [ $subject, 'process_ajax' ] ) );
		self::assertSame( 9, has_filter( 'wp_ajax_nopriv_uagb_process_forms', [ $subject, 'process_ajax' ] ) );

		self::assertSame( 10, has_action( 'render_block', [ $subject, 'render_block' ] ) );
		self::assertSame( 20, has_action( 'wp_head', [ $subject, 'print_inline_styles' ] ) );
		self::assertSame( 0, has_filter( 'hcap_print_hcaptcha_scripts', [ $subject, 'print_hcaptcha_scripts' ] ) );
		self::assertSame( 9, has_action( 'wp_print_footer_scripts', [ $subject, 'enqueue_scripts' ] ) );
	}

	/**
	 * Test init_hooks() not on the frontend.
	 *
	 * @return void
	 */
	public function test_init_hooks_not_on_frontend(): void {
		add_filter( 'wp_doing_ajax', '__return_true' );

		$subject = new Form();

		self::assertSame( 9, has_filter( 'wp_ajax_uagb_process_forms', [ $subject, 'process_ajax' ] ) );
		self::assertSame( 9, has_filter( 'wp_ajax_nopriv_uagb_process_forms', [ $subject, 'process_ajax' ] ) );

		self::assertFalse( has_action( 'render_block', [ $subject, 'render_block' ] ) );
		self::assertFalse( has_action( 'wp_head', [ $subject, 'print_inline_styles' ] ) );
		self::assertFalse( has_filter( 'hcap_print_hcaptcha_scripts', [ $subject, 'print_hcaptcha_scripts' ] ) );
		self::assertFalse( has_action( 'wp_print_footer_scripts', [ $subject, 'enqueue_scripts' ] ) );
	}

	/**
	 * Test render_block().
	 *
	 * @return void
	 */
	public function test_render_block(): void {
		$placeholder = '===hcaptcha placeholder===';
		$form_id     = 'f89cebda';
		$block       = [
			'blockName' => 'some block',
		];
		$instance    = Mockery::mock( WP_Block::class );
		$template    = <<<HTML
<div class="wp-block-uagb-forms uagb-forms__outer-wrap uagb-block-f89cebda uagb-forms__medium-btn">
	<form class="uagb-forms-main-form" method="post" autocomplete="on" name="uagb-form-f89cebda">
		<div class="wp-block-uagb-forms-name uagb-forms-name-wrap uagb-forms-field-set uagb-block-046ed4b7">
			<div class="uagb-forms-name-label required uagb-forms-input-label" id="046ed4b7">First Name</div>
			<input type="text" placeholder="John" required class="uagb-forms-name-input uagb-forms-input"
				   name="046ed4b7" autocomplete="given-name"/></div>
		<div class="wp-block-uagb-forms-name uagb-forms-name-wrap uagb-forms-field-set uagb-block-75b30804">
			<div class="uagb-forms-name-label required uagb-forms-input-label" id="75b30804">Last Name</div>
			<input type="text" placeholder="Doe" required class="uagb-forms-name-input uagb-forms-input" name="75b30804"
				   autocomplete="family-name"/></div>
		<div class="wp-block-uagb-forms-email uagb-forms-email-wrap uagb-forms-field-set uagb-block-9f2177c9">
			<div class="uagb-forms-email-label  uagb-forms-input-label" id="9f2177c9">Email</div>
			<input type="email" class="uagb-forms-email-input uagb-forms-input" placeholder="example@mail.com"
				   name="9f2177c9" autocomplete="email"/></div>
		<div class="wp-block-uagb-forms-textarea uagb-forms-textarea-wrap uagb-forms-field-set uagb-block-147f2552">
			<div class="uagb-forms-textarea-label required uagb-forms-input-label" id="147f2552">Message</div>
			<textarea required class="uagb-forms-textarea-input uagb-forms-input" rows="4"
					  placeholder="Enter your message" name="147f2552" autocomplete="off"></textarea></div>
		<div class="uagb-forms-form-hidden-data"><input type="hidden" class="uagb_forms_form_label"
														value="Spectra Form"/><input type="hidden"
																					 class="uagb_forms_form_id"
																					 value="uagb-form-f89cebda"/></div>
		<div class="uagb-form-reacaptcha-error-f89cebda"></div>
		$placeholder<div class="uagb-forms-main-submit-button-wrap wp-block-button">
			<button class="uagb-forms-main-submit-button wp-block-button__link">
				<div class="uagb-forms-main-submit-button-text">Submit</div>
			</button>
		</div>
	</form>
	<div class="uagb-forms-success-message-f89cebda uagb-forms-submit-message-hide"><span>The form has been submitted successfully!</span>
	</div>
	<div class="uagb-forms-failed-message-f89cebda uagb-forms-submit-message-hide"><span>There has been some error while submitting the form. Please verify all form fields again.</span>
	</div>
</div>
HTML;

		$subject = new Form();

		$content = 'some content';

		// Ignore non-form blocks.
		self::assertSame( $content, $subject->render_block( $content, $block, $instance ) );

		$content = str_replace( $placeholder, 'uagb-forms-recaptcha', $template );
		$block   = [
			'blockName' => 'uagb/forms',
			'attrs'     => [
				'block_id' => $form_id,
			],
		];

		// Stale markup alone cannot delegate verification.
		self::assertStringContainsString( 'hcaptcha_spectra_form_nonce', $subject->render_block( $content, $block, $instance ) );

		$args     = [
			'action' => 'hcaptcha_spectra_form',
			'name'   => 'hcaptcha_spectra_form_nonce',
			'id'     => [
				'source'  => [ 'ultimate-addons-for-gutenberg/ultimate-addons-for-gutenberg.php' ],
				'form_id' => $form_id,
			],
		];
		$hcaptcha = $this->get_hcap_form( $args );

		$content  = str_replace( $placeholder, '', $template );
		$expected = str_replace( $placeholder, $hcaptcha, $template );

		self::assertSame( $expected, $subject->render_block( $content, $block, $instance ) );
		$subject->render_block( 'uagb-forms-recaptcha', $block, $instance );
		self::assertTrue( $subject->print_hcaptcha_scripts( false ) );

		add_filter( 'hcap_delay_api_event', '__return_true' );

		$actual = $subject->render_block( $content, $block, $instance );

		remove_filter( 'hcap_delay_api_event', '__return_true' );

		self::assertStringContainsString( 'class="h-captcha hcaptcha-api-delayed"', $actual );
	}

	/**
	 * Test hCaptcha in a form rendered from a live Spectra block.
	 *
	 * @return void
	 */
	public function test_live_spectra_form(): void {
		$block_id = 'f89cebda';

		new Form();

		$output = do_blocks( $this->get_spectra_form_content( $block_id ) );

		self::assertStringContainsString( 'class="wp-block-uagb-forms ', $output );
		self::assertStringContainsString( 'name="uagb-form-' . $block_id . '"', $output );
		self::assertStringContainsString( 'class="uagb_forms_form_id" value="uagb-form-' . $block_id . '"', $output );
		self::assertStringContainsString( '<h-captcha', $output );
		self::assertStringContainsString( 'name="hcaptcha_spectra_form_nonce"', $output );
		self::assertStringContainsString( 'name="hcaptcha-widget-id"', $output );
		self::assertLessThan( strpos( $output, '<button type="submit"' ), strpos( $output, '<h-captcha' ) );
	}

	/**
	 * Test process_ajax().
	 *
	 * @return void
	 */
	public function test_process_ajax(): void {
		$block_id          = 'f89cebda';
		$nonce_field_name  = 'hcaptcha_spectra_form_nonce';
		$nonce_action_name = 'hcaptcha_spectra_form';
		$hcaptcha_response = 'some response';
		$form_data         = wp_json_encode(
			[
				'h-captcha-response' => $hcaptcha_response,
				$nonce_field_name    => wp_create_nonce( $nonce_action_name ),
				'hcaptcha-widget-id' => $this->get_widget_id( $block_id ),
				'First Name'         => 'John',
				'Last Name'          => 'Doe',
				'Email'              => 'john@example.com',
				'Message'            => 'Hello world',
				'hcap_hp_test'       => '',
				'hcap_hp_sig'        => wp_create_nonce( 'hcap_hp_test' ),
			]
		);

		$post_content = <<<HTML
<!-- wp:group -->
<div class="wp-block-group">
<!-- wp:uagb/forms {"block_id":"$block_id","labelAlignment":"left","variationSelected":true} -->
<div class="wp-block-uagb-forms uagb-forms__outer-wrap uagb-block-$block_id">
	<form class="uagb-forms-main-form" method="post" name="uagb-form-$block_id">
		<!-- wp:core/paragraph -->
		<p>Some intro text</p>
		<!-- /wp:core/paragraph -->

		<!-- wp:uagb/forms-phone {"block_id":"aaa11111","phoneRequired":false,"name":"Phone"} -->
		<div class="wp-block-uagb-forms-phone uagb-forms-phone-wrap uagb-forms-field-set uagb-block-aaa11111">
			<div class="uagb-forms-phone-label uagb-forms-input-label">Phone</div>
			<input type="tel" name="aaa11111"/></div>
		<!-- /wp:uagb/forms-phone -->

		<!-- wp:uagb/forms-name {"block_id":"046ed4b7","nameRequired":true,"name":"First Name"} -->
		<div class="wp-block-uagb-forms-name uagb-forms-name-wrap uagb-forms-field-set uagb-block-046ed4b7">
			<div class="uagb-forms-name-label required uagb-forms-input-label">First Name</div>
			<input type="text" name="046ed4b7"/></div>
		<!-- /wp:uagb/forms-name -->

		<!-- wp:uagb/forms-name {"block_id":"75b30804","nameRequired":true,"name":"Last Name"} -->
		<div class="wp-block-uagb-forms-name uagb-forms-name-wrap uagb-forms-field-set uagb-block-75b30804">
			<div class="uagb-forms-name-label required uagb-forms-input-label">Last Name</div>
			<input type="text" name="75b30804"/></div>
		<!-- /wp:uagb/forms-name -->

		<!-- wp:uagb/forms-email {"block_id":"9f2177c9"} -->
		<div class="wp-block-uagb-forms-email uagb-forms-email-wrap uagb-forms-field-set uagb-block-9f2177c9">
			<div class="uagb-forms-email-label uagb-forms-input-label">Email</div>
			<input type="email" name="9f2177c9"/></div>
		<!-- /wp:uagb/forms-email -->

		<!-- wp:uagb/forms-textarea {"block_id":"147f2552","textareaRequired":true} -->
		<div class="wp-block-uagb-forms-textarea uagb-forms-textarea-wrap uagb-forms-field-set uagb-block-147f2552">
			<div class="uagb-forms-textarea-label required uagb-forms-input-label">Message</div>
			<textarea name="147f2552"></textarea></div>
		<!-- /wp:uagb/forms-textarea -->
	</form>
</div>
<!-- /wp:uagb/forms -->
</div>
<!-- /wp:group -->
HTML;

		$post_id = wp_insert_post(
			[
				'post_content' => $post_content,
				'post_status'  => 'publish',
			]
		);

		$spectra_nonce      = wp_create_nonce( 'uagb_forms_ajax_nonce' );
		$_POST['post_id']   = $post_id;
		$_POST['block_id']  = $block_id;
		$_POST['form_data'] = $form_data;
		$_POST['nonce']     = $spectra_nonce;
		$_REQUEST['nonce']  = $spectra_nonce;

		$this->prepare_verify_request( $hcaptcha_response );

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'pre_wp_mail', '__return_true' );

		$die_arr   = null;
		$submitted = false;

		add_filter(
			'wp_die_ajax_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);
		add_action(
			'uagb_form_success',
			static function () use ( &$submitted ) {
				$submitted = true;
			}
		);

		$subject      = new Form();
		$spectra_form = UAGB_Forms::get_instance();

		self::assertSame( 9, has_action( 'wp_ajax_nopriv_uagb_process_forms', [ $subject, 'process_ajax' ] ) );
		self::assertSame( 10, has_action( 'wp_ajax_nopriv_uagb_process_forms', [ $spectra_form, 'process_forms' ] ) );

		ob_start();

		do_action( 'wp_ajax_nopriv_uagb_process_forms' );

		$output = ob_get_clean();

		remove_filter( 'pre_wp_mail', '__return_true' );

		self::assertSame(
			wp_json_encode(
				[
					'success' => true,
					'data'    => 200,
				]
			),
			$output
		);
		self::assertSame( [ '', '', [ 'response' => null ] ], $die_arr );
		self::assertTrue( $submitted );
	}

	/**
	 * Test process_ajax() when widget id is bad.
	 *
	 * @return void
	 * @noinspection JsonEncodingApiUsageInspection
	 */
	public function test_process_ajax_bad_widget_id(): void {
		$block_id          = 'f89cebda';
		$nonce_field_name  = 'hcaptcha_spectra_form_nonce';
		$nonce_action_name = 'hcaptcha_spectra_form';
		$hcaptcha_response = 'some response';
		$form_data         = wp_json_encode(
			[
				'h-captcha-response' => $hcaptcha_response,
				$nonce_field_name    => wp_create_nonce( $nonce_action_name ),
				'hcaptcha-widget-id' => $this->get_widget_id(
					$block_id,
					[
						'source'  => [ 'WordPress' ],
						'form_id' => $block_id,
					]
				),
			]
		);
		$response          = [
			'success' => false,
			'data'    => 'Bad hCaptcha signature!',
		];
		$expected          = [
			'',
			'',
			[ 'response' => null ],
		];

		$post_id = wp_insert_post( [ 'post_content' => 'some content' ] );

		$_POST['post_id']   = $post_id;
		$_POST['block_id']  = $block_id;
		$_POST['form_data'] = $form_data;

		$this->prepare_verify_request( $hcaptcha_response );

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$subject = Mockery::mock( Form::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'has_recaptcha' )->andReturn( false );

		ob_start();

		$subject->process_ajax();

		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		self::assertSame( json_encode( $response ), ob_get_clean() );

		self::assertSame( $expected, $die_arr );
	}

	/**
	 * Test process_ajax() when not verified.
	 *
	 * @return void
	 * @noinspection JsonEncodingApiUsageInspection
	 */
	public function test_process_ajax_when_not_verified(): void {
		$block_id          = 'f89cebda';
		$nonce_field_name  = 'hcaptcha_spectra_form_nonce';
		$nonce_action_name = 'hcaptcha_spectra_form';
		$hcaptcha_response = 'some response';
		$form_data         = wp_json_encode(
			[
				'h-captcha-response' => $hcaptcha_response,
				$nonce_field_name    => wp_create_nonce( $nonce_action_name ),
				'hcaptcha-widget-id' => $this->get_widget_id( $block_id ),
			]
		);
		$response          = [
			'success' => false,
			'data'    => 'The hCaptcha is invalid.',
		];
		$expected          = [
			'',
			'',
			[ 'response' => null ],
		];

		$post_id = wp_insert_post( [ 'post_content' => 'some content' ] );

		$_POST['post_id']   = $post_id;
		$_POST['block_id']  = $block_id;
		$_POST['form_data'] = $form_data;

		$this->prepare_verify_request( $hcaptcha_response, false );

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$subject = Mockery::mock( Form::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'has_recaptcha' )->andReturn( false );

		ob_start();

		$subject->process_ajax();

		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		self::assertSame( json_encode( $response ), ob_get_clean() );

		self::assertSame( $expected, $die_arr );
	}

	/**
	 * Test process_ajax() when block id is missing.
	 *
	 * @return void
	 * @noinspection JsonEncodingApiUsageInspection
	 */
	public function test_process_ajax_missing_block_id(): void {
		$block_id          = 'f89cebda';
		$nonce_field_name  = 'hcaptcha_spectra_form_nonce';
		$nonce_action_name = 'hcaptcha_spectra_form';
		$hcaptcha_response = 'some response';
		$form_data         = wp_json_encode(
			[
				'h-captcha-response' => $hcaptcha_response,
				$nonce_field_name    => wp_create_nonce( $nonce_action_name ),
				'hcaptcha-widget-id' => $this->get_widget_id( $block_id ),
			]
		);
		$response          = [
			'success' => false,
			'data'    => 'Bad hCaptcha signature!',
		];
		$expected          = [
			'',
			'',
			[ 'response' => null ],
		];

		$post_id = wp_insert_post( [ 'post_content' => 'some content' ] );

		$_POST['post_id']   = $post_id;
		$_POST['form_data'] = $form_data;

		$this->prepare_verify_request( $hcaptcha_response );

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$subject = Mockery::mock( Form::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'has_recaptcha' )->andReturn( false );

		ob_start();

		$subject->process_ajax();

		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		self::assertSame( json_encode( $response ), ob_get_clean() );

		self::assertSame( $expected, $die_arr );
	}

	/**
	 * Test process_ajax() when has recaptcha.
	 *
	 * @return void
	 */
	public function test_process_ajax_when_has_recaptcha(): void {
		$subject = Mockery::mock( Form::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'has_recaptcha' )->andReturn( true );

		$subject->process_ajax();
	}

	/**
	 * Test print_inline_styles().
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	public function test_print_inline_styles(): void {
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
	.uagb-forms-main-form .h-captcha {
		margin-bottom: 20px;
	}
CSS;
		$expected = "<style>\n$expected\n</style>\n";

		$subject = new Form();

		// Show styles.
		ob_start();

		$subject->print_inline_styles();

		self::assertSame( $expected, ob_get_clean() );

		// No output if already shown.
		ob_start();

		$subject->print_inline_styles();

		self::assertSame( '', ob_get_clean() );
	}

	/**
	 * Test print_hcaptcha_scripts().
	 *
	 * @return void
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_print_hcaptcha_scripts(): void {
		$subject = new Form();

		self::assertFalse( $subject->print_hcaptcha_scripts( false ) );
		self::assertTrue( $subject->print_hcaptcha_scripts( true ) );
	}

	/**
	 * Test enqueue_scripts().
	 */
	public function test_enqueue_scripts(): void {
		$subject = new Form();

		self::assertFalse( wp_script_is( 'hcaptcha-spectra' ) );

		$subject->enqueue_scripts();

		self::assertTrue( wp_script_is( 'hcaptcha-spectra' ) );
	}

	/**
	 * Test add_type_module().
	 *
	 * @return void
	 */
	public function test_add_type_module(): void {
		$subject = new Form();

		// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript
		$tag = '<script src="/assets/js/hcaptcha-spectra.js"></script>';

		self::assertSame( $tag, $subject->add_type_module( $tag, 'other-handle', '' ) );
		self::assertStringContainsString(
			'type="module"',
			$subject->add_type_module( $tag, 'hcaptcha-spectra', '' )
		);
	}

	/**
	 * Test has_recaptcha().
	 *
	 * @return void
	 */
	public function test_has_recaptcha(): void {
		$block_id              = 'f89cebda';
		$recaptcha_placeholder = '=== recaptcha placeholder ===';
		$template              = <<<HTML
<!-- wp:uagb/forms {"block_id":"$block_id",$recaptcha_placeholder"labelAlignment":"left","fieldBorderTopWidth":1,"fieldBorderLeftWidth":1,"fieldBorderRightWidth":1,"fieldBorderBottomWidth":1,"fieldBorderTopLeftRadius":3,"fieldBorderTopRightRadius":3,"fieldBorderBottomLeftRadius":3,"fieldBorderBottomRightRadius":3,"fieldBorderStyle":"solid","fieldBorderColor":"#BDBDBD","checkBoxToggleBorderTopWidth":1,"checkBoxToggleBorderLeftWidth":1,"checkBoxToggleBorderRightWidth":1,"checkBoxToggleBorderBottomWidth":1,"checkBoxToggleBorderTopLeftRadius":3,"checkBoxToggleBorderTopRightRadius":3,"checkBoxToggleBorderBottomLeftRadius":3,"checkBoxToggleBorderBottomRightRadius":3,"checkBoxToggleBorderStyle":"solid","checkBoxToggleBorderColor":"#BDBDBD","btnBorderTopLeftRadius":3,"btnBorderTopRightRadius":3,"btnBorderBottomLeftRadius":3,"btnBorderBottomRightRadius":3,"variationSelected":true} -->
<div class="wp-block-uagb-forms uagb-forms__outer-wrap uagb-block-$block_id uagb-forms__medium-btn">
	<form class="uagb-forms-main-form" method="post" autocomplete="on" name="uagb-form-$block_id">
		<!-- wp:uagb/forms-name {"block_id":"046ed4b7","nameRequired":true,"name":"First Name","placeholder":"John","autocomplete":"given-name"} -->
		<div class="wp-block-uagb-forms-name uagb-forms-name-wrap uagb-forms-field-set uagb-block-046ed4b7">
			<div class="uagb-forms-name-label required uagb-forms-input-label" id="046ed4b7">First Name</div>
			<input type="text" placeholder="John" required class="uagb-forms-name-input uagb-forms-input"
				   name="046ed4b7" autocomplete="given-name"/></div>
		<!-- /wp:uagb/forms-name -->

		<!-- wp:uagb/forms-name {"block_id":"75b30804","nameRequired":true,"name":"Last Name","placeholder":"Doe","autocomplete":"family-name"} -->
		<div class="wp-block-uagb-forms-name uagb-forms-name-wrap uagb-forms-field-set uagb-block-75b30804">
			<div class="uagb-forms-name-label required uagb-forms-input-label" id="75b30804">Last Name</div>
			<input type="text" placeholder="Doe" required class="uagb-forms-name-input uagb-forms-input" name="75b30804"
				   autocomplete="family-name"/></div>
		<!-- /wp:uagb/forms-name -->

		<!-- wp:uagb/forms-email {"block_id":"9f2177c9"} -->
		<div class="wp-block-uagb-forms-email uagb-forms-email-wrap uagb-forms-field-set uagb-block-9f2177c9">
			<div class="uagb-forms-email-label  uagb-forms-input-label" id="9f2177c9">Email</div>
			<input type="email" class="uagb-forms-email-input uagb-forms-input" placeholder="example@mail.com"
				   name="9f2177c9" autocomplete="email"/></div>
		<!-- /wp:uagb/forms-email -->

		<!-- wp:uagb/forms-textarea {"block_id":"147f2552","textareaRequired":true} -->
		<div class="wp-block-uagb-forms-textarea uagb-forms-textarea-wrap uagb-forms-field-set uagb-block-147f2552">
			<div class="uagb-forms-textarea-label required uagb-forms-input-label" id="147f2552">Message</div>
			<textarea required class="uagb-forms-textarea-input uagb-forms-input" rows="4"
					  placeholder="Enter your message" name="147f2552" autocomplete="off"></textarea></div>
		<!-- /wp:uagb/forms-textarea -->
		<div class="uagb-forms-form-hidden-data"><input type="hidden" class="uagb_forms_form_label"
														value="Spectra Form"/><input type="hidden"
																					 class="uagb_forms_form_id"
																					 value="uagb-form-$block_id"/></div>
		<div class="uagb-form-reacaptcha-error-$block_id"></div>
		<div class="uagb-forms-main-submit-button-wrap wp-block-button">
			<button class="uagb-forms-main-submit-button wp-block-button__link">
				<div class="uagb-forms-main-submit-button-text">Submit</div>
			</button>
		</div>
	</form>
	<div class="uagb-forms-success-message-$block_id uagb-forms-submit-message-hide"><span>The form has been submitted successfully!</span>
	</div>
	<div class="uagb-forms-failed-message-$block_id uagb-forms-submit-message-hide"><span>There has been some error while submitting the form. Please verify all form fields again.</span>
	</div>
</div>
<!-- /wp:uagb/forms -->
HTML;

		$subject = Mockery::mock( Form::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		self::assertFalse( $subject->has_recaptcha() );

		$post_content      = str_replace( $recaptcha_placeholder, '', $template );
		$post_id           = wp_insert_post( [ 'post_content' => $post_content ] );
		$_POST['post_id']  = $post_id;
		$_POST['block_id'] = $block_id;

		self::assertFalse( $subject->has_recaptcha() );

		$post_content     = str_replace( $recaptcha_placeholder, '"reCaptchaEnable":"true",', $template );
		$post_id          = wp_insert_post( [ 'post_content' => $post_content ] );
		$_POST['post_id'] = $post_id;

		self::assertFalse( $subject->has_recaptcha() );
		wp_publish_post( $post_id );
		self::assertFalse( $subject->has_recaptcha() );

		foreach ( [ 'v2', 'v3' ] as $type ) {
			$attrs = [
				'block_id'        => $block_id,
				'reCaptchaEnable' => true,
				'reCaptchaType'   => $type,
			];
			$block = [
				'blockName' => 'uagb/forms',
				'attrs'     => $attrs,
			];
			$html  = '<div class="uagb-forms-main-submit-button-wrap"></div>';
			$data  = str_replace( $recaptcha_placeholder, '"reCaptchaEnable":true,"reCaptchaType":"' . $type . '",', $template );
			wp_update_post(
				[
					'ID'           => $post_id,
					'post_content' => $data,
				]
			);
			$instance = new WP_Block( $block );

			self::assertFalse( $subject->has_recaptcha() );
			self::assertStringContainsString( 'hcaptcha_spectra_form_nonce', $subject->render_block( $html, $block, $instance ) );
			update_option( 'uag_recaptcha_site_key_' . $type, 'site' );
			self::assertFalse( $subject->has_recaptcha() );
			update_option( 'uag_recaptcha_secret_key_' . $type, 'secret' );
			self::assertTrue( $subject->has_recaptcha() );
			self::assertSame( $html, $subject->render_block( $html, $block, $instance ) );
		}
	}

	/**
	 * Get widget id.
	 *
	 * @param string $form_id Form id.
	 * @param array  $id      Widget id.
	 *
	 * @return string
	 */
	private function get_widget_id( string $form_id, array $id = [] ): string {
		$id = $id ?: [
			'source'  => [ 'ultimate-addons-for-gutenberg/ultimate-addons-for-gutenberg.php' ],
			'form_id' => $form_id,
		];

		return HCaptcha::widget_id_value( $id );
	}

	/**
	 * Get saved content of a Spectra form block.
	 *
	 * Spectra forms are static Gutenberg blocks, so their frontend markup is saved in post content.
	 *
	 * @param string $block_id Block ID.
	 *
	 * @return string
	 */
	private function get_spectra_form_content( string $block_id ): string {
		return <<<HTML
<!-- wp:uagb/forms {"block_id":"$block_id","labelAlignment":"left","variationSelected":true} -->
<div class="wp-block-uagb-forms uagb-forms__outer-wrap uagb-block-$block_id">
	<form class="uagb-forms-main-form" method="post" autocomplete="on" name="uagb-form-$block_id">
		<!-- wp:uagb/forms-name {"block_id":"046ed4b7","nameRequired":true,"name":"First Name"} -->
		<div class="wp-block-uagb-forms-name uagb-forms-name-wrap uagb-forms-field-set uagb-block-046ed4b7">
			<div class="uagb-forms-name-label required uagb-forms-input-label">First Name</div>
			<input type="text" name="046ed4b7" />
		</div>
		<!-- /wp:uagb/forms-name -->
		<div class="uagb-forms-form-hidden-data">
			<input type="hidden" class="uagb_forms_form_label" value="Spectra Form" />
			<input type="hidden" class="uagb_forms_form_id" value="uagb-form-$block_id" />
		</div>
		<div class="uagb-form-reacaptcha-error-$block_id"></div>
		<div class="uagb-forms-main-submit-button-wrap wp-block-button">
			<button type="submit" class="uagb-forms-main-submit-button wp-block-button__link">
				<div class="uagb-forms-main-submit-button-text">Submit</div>
			</button>
		</div>
	</form>
	<div class="uagb-forms-success-message-$block_id uagb-forms-submit-message-hide">
		<span>The form has been submitted successfully!</span>
	</div>
	<div class="uagb-forms-failed-message-$block_id uagb-forms-submit-message-hide">
		<span>There has been some error while submitting the form. Please verify all form fields again.</span>
	</div>
</div>
<!-- /wp:uagb/forms -->
HTML;
	}
	/**
	 * Apply email policy to all stored email blocks despite localized labels.
	 *
	 * @param bool $blocked Whether the trusted email is disposable.
	 * @dataProvider dp_sec063_email_policy
	 */
	public function test_sec063_typed_email_policy( bool $blocked ): void {
		$this->prepare_verify_request( 'sec063-challenge' );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		set_transient( 'hcaptcha_disposable_email_blocklist', [ 'sec063-disposable.test' => true ] );
		$post_id                               = $this->factory()->post->create(
			[ 'post_content' => '<!-- wp:uagb/forms {"block_id":"sec063"} --><!-- wp:uagb/forms-email {"block_id":"one"} --><div class="uagb-forms-email-label" id="one">Payment contact</div><input type="email" name="one" /><!-- /wp:uagb/forms-email --><!-- wp:uagb/forms-email {"block_id":"two"} --><div class="uagb-forms-email-label" id="two">Другой адрес</div><input type="email" name="two" /><!-- /wp:uagb/forms-email --><!-- wp:uagb/forms-name {"block_id":"three"} --><div class="uagb-forms-name-label" id="three">email</div><input type="text" name="three" /><!-- /wp:uagb/forms-name --><!-- /wp:uagb/forms -->' ]
		);
		$_POST['post_id']                      = $post_id;
		$_POST['block_id']                     = 'sec063';
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $this->get_widget_id( 'sec063' );
		$data                                  = [
			'Payment contact' => $blocked ? 'person@sec063-disposable.test' : 'person@example.com',
			'Другой адрес'    => 'reader@example.com',
			'email'           => 'spoof@sec063-disposable.test',
		];
		$subject                               = new Form();
		$entry                                 = $this->set_method_accessibility( $subject, 'get_entry' )->invoke( $subject, $data );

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

	/**
	 * Compare actual AJAX email policy with the native sender's accepted address.
	 *
	 * @param string $raw_email Posted native email input.
	 * @param string $email     Native normalized address.
	 * @param bool   $blocked   Whether native address is disposable.
	 * @dataProvider dp_sec063_native_email_normalization
	 * @return void
	 */
	public function test_sec063_native_email_normalization( string $raw_email, string $email, bool $blocked ): void {
		$this->prepare_verify_post( 'hcaptcha_spectra_form_nonce', 'hcaptcha_spectra_form' );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		self::assertTrue( hcaptcha()->settings()->is_on( 'disposable_email' ) );
		set_transient( 'hcaptcha_disposable_email_blocklist', [ 'sec063-disposable.test' => true ] );
		$post_id                               = $this->factory()->post->create(
			[ 'post_content' => '<!-- wp:uagb/forms {"block_id":"sec063-normalization"} --><!-- wp:uagb/forms-email {"block_id":"one"} --><div class="uagb-forms-email-label" id="one">Email</div><input type="email" name="one" /><!-- /wp:uagb/forms-email --><!-- /wp:uagb/forms -->' ]
		);
		$_POST['post_id']                      = $post_id;
		$_POST['block_id']                     = 'sec063-normalization';
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $this->get_widget_id( 'sec063-normalization' );
		$data                                  = [
			'Email'                       => $raw_email,
			// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- Preserve transport just created by the fixture helper.
			'h-captcha-response'          => $_POST['h-captcha-response'],
			'hcaptcha_spectra_form_nonce' => $_POST['hcaptcha_spectra_form_nonce'],
			HCaptcha::HCAPTCHA_WIDGET_ID  => $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ],
			// phpcs:enable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
		];
		$native_headers = [];
		$mail_capture   = static function ( $pre, array $args ) use ( &$native_headers ) {
			$native_headers = $args['headers'];
			throw new RuntimeException( 'sec063-native-spectra-before-mail' );
		};
		add_filter( 'pre_wp_mail', $mail_capture, PHP_INT_MAX, 2 );
		try {
			UAGB_Forms::get_instance()->send_email( '', $data, [ 'afterSubmitToEmail' => 'recipient@example.com' ] );
			self::fail( 'Native mail boundary was not reached.' );
		} catch ( RuntimeException $error ) {
			self::assertSame( 'sec063-native-spectra-before-mail', $error->getMessage() );
		} finally {
			remove_filter( 'pre_wp_mail', $mail_capture, PHP_INT_MAX );
		}
		self::assertContains( 'Reply-To: ' . $email, $native_headers );

		$api_result     = 'verification did not run';
		$policy_emails  = [];
		$result_capture = static function ( $result ) use ( &$api_result ) {
			$api_result = $result;
			return $result;
		};
		$email_capture  = static function ( $disposable, $checked ) use ( &$policy_emails ) {
			$policy_emails[] = $checked;
			return $disposable;
		};
		add_filter( 'hcap_verify_request', $result_capture, PHP_INT_MAX );
		add_filter( 'hcap_is_disposable_email', $email_capture, PHP_INT_MAX, 2 );
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function () {};
			}
		);
		$_POST['form_data'] = wp_slash( wp_json_encode( $data ) );
		$subject            = new Form();
		ob_start();
		try {
			$subject->process_ajax();
		} finally {
			ob_end_clean();
			remove_filter( 'hcap_verify_request', $result_capture, PHP_INT_MAX );
			remove_filter( 'hcap_is_disposable_email', $email_capture, PHP_INT_MAX );
		}
		self::assertSame( $blocked ? 'Please use a permanent email address.' : null, $api_result );
		self::assertSame( [ $email ], $policy_emails );
	}

	/**
	 * Native HTML insertion normalization and ordinary address controls.
	 *
	 * @return array
	 */
	public function dp_sec063_native_email_normalization(): array {
		return [
			'disposable with HTML insertion' => [ 'person@sec063-disposab<l>e.test', 'person@sec063-disposable.test', true ],
			'permanent with HTML insertion'  => [ 'reader@examp<l>e.com', 'reader@example.com', false ],
			'ordinary disposable'            => [ 'person@sec063-disposable.test', 'person@sec063-disposable.test', true ],
			'ordinary permanent'             => [ 'reader@example.com', 'reader@example.com', false ],
		];
	}
	/**
	 * Apply email policy in native reusable, widget and active-theme template locations.
	 *
	 * @param string $location Native form location.
	 * @param bool   $blocked Whether the submitted address is disposable.
	 * @dataProvider dp_sec063_native_locations
	 */
	public function test_sec063_native_location_policy( string $location, bool $blocked ): void {
		$this->prepare_verify_request( 'sec063-challenge' );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		set_transient( 'hcaptcha_disposable_email_blocklist', [ 'sec063-disposable.test' => true ] );
		$content = '<!-- wp:uagb/forms {"block_id":"sec063-location"} --><!-- wp:uagb/forms-email {"block_id":"one"} --><div class="uagb-forms-email-label" id="one">Адрес</div><input type="email" name="one" /><!-- /wp:uagb/forms-email --><!-- wp:uagb/forms-name {"block_id":"two"} --><div class="uagb-forms-name-label" id="two">email</div><input type="text" name="two" /><!-- /wp:uagb/forms-name --><!-- /wp:uagb/forms -->';
		$post_id = $this->factory()->post->create();
		if ( in_array( $location, [ 'reusable', 'reusable-cycle' ], true ) ) {
			$reference = $this->factory()->post->create(
				[
					'post_type'    => 'wp_block',
					'post_content' => $content,
				]
			);

			if ( 'reusable-cycle' === $location ) {
				wp_update_post(
					[
						'ID'           => $reference,
						'post_content' => '<!-- wp:block {"ref":' . $reference . '} /-->' . $content,
					]
				);
			}
			wp_update_post(
				[
					'ID'           => $post_id,
					'post_content' => '<!-- wp:block {"ref":' . $reference . '} /-->',
				]
			);
		} elseif ( 'widget' === $location ) {
			update_option( 'widget_block', [ 5 => [ 'content' => $content ] ] );
		} elseif ( 'nested' === $location ) {
			$content = str_replace(
				[ '<!-- wp:uagb/forms-email', '<!-- /wp:uagb/forms -->' ],
				[ '<!-- wp:group --><!-- wp:uagb/forms-email', '<!-- /wp:group --><!-- /wp:uagb/forms -->' ],
				$content
			);
			wp_update_post(
				[
					'ID'           => $post_id,
					'post_content' => $content,
				]
			);
		} elseif ( 'template-part' === $location ) {
			switch_theme( 'twentytwentyfive' );
			$template_id = $this->factory()->post->create(
				[
					'post_type'    => 'wp_template_part',
					'post_name'    => 'sec063-part',
					'post_status'  => 'publish',
					'post_content' => $content,
				]
			);
			wp_set_object_terms( $template_id, get_stylesheet(), 'wp_theme' );
			wp_update_post(
				[
					'ID'           => $post_id,
					'post_content' => '<!-- wp:template-part {"slug":"sec063-part"} /-->',
				]
			);
			$subject = new Form();
			$form    = $this->set_method_accessibility( $subject, 'get_form' )->invoke(
				$subject,
				parse_blocks( '<!-- wp:template-part {"slug":"sec063-part"} /-->' ),
				'sec063-location'
			);
			self::assertSame( 'uagb/forms', $form['blockName'] ?? '' );
		} else {
			switch_theme( 'twentytwentyfive' );
			self::assertTrue( wp_is_block_theme() );
			$template_id = $this->factory()->post->create(
				[
					'post_type'    => 'wp_template',
					'post_name'    => 'sec063-email',
					'post_status'  => 'publish',
					'post_content' => $content,
				]
			);
			wp_set_object_terms( $template_id, get_stylesheet(), 'wp_theme' );
			// The native handler gives a matching active-theme template precedence over page content.
			wp_update_post(
				[
					'ID'           => $post_id,
					'post_content' => str_replace( 'uagb/forms-email', 'uagb/forms-name', $content ),
				]
			);
		}
		$_POST['post_id']                      = $post_id;
		$_POST['block_id']                     = 'sec063-location';
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $this->get_widget_id( 'sec063-location' );
		$subject                               = new Form();
		$entry                                 = $this->set_method_accessibility( $subject, 'get_entry' )->invoke(
			$subject,
			[
				'Адрес' => $blocked ? 'person@sec063-disposable.test' : 'reader@example.com',
				'email' => 'spoof@sec063-disposable.test',
			]
		);
		self::assertSame( $blocked ? 'Please use a permanent email address.' : null, API::verify_request( null, $entry ) );
	}

	/**
	 * Supported native form locations and block/allow controls.
	 *
	 * @return array
	 */
	public function dp_sec063_native_locations(): array {
		return [
			'reusable blocked'       => [ 'reusable', true ],
			'reusable allowed'       => [ 'reusable', false ],
			'reusable cycle blocked' => [ 'reusable-cycle', true ],
			'reusable cycle allowed' => [ 'reusable-cycle', false ],
			'nested blocked'         => [ 'nested', true ],
			'nested allowed'         => [ 'nested', false ],
			'template part blocked'  => [ 'template-part', true ],
			'template part allowed'  => [ 'template-part', false ],
			'widget blocked'         => [ 'widget', true ],
			'widget allowed'         => [ 'widget', false ],
			'template blocked'       => [ 'template', true ],
			'template allowed'       => [ 'template', false ],
		];
	}

	/**
	 * Apply email policy to a stored post returned by native advanced hook rules.
	 *
	 * @param bool $blocked Whether the accepted address is disposable.
	 * @dataProvider dp_sec063_email_policy
	 */
	public function test_sec063_advanced_hook_email_policy( bool $blocked ): void {
		$this->prepare_verify_request( 'sec063-challenge' );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		set_transient( 'hcaptcha_disposable_email_blocklist', [ 'sec063-disposable.test' => true ] );
		$hook_post                             = $this->factory()->post->create(
			[ 'post_content' => '<!-- wp:uagb/forms {"block_id":"sec063-hook"} --><!-- wp:uagb/forms-email {"block_id":"one"} --><div class="uagb-forms-email-label" id="one">Адрес</div><input type="email" name="one" /><!-- /wp:uagb/forms-email --><!-- /wp:uagb/forms -->' ]
		);
		$_POST['post_id']                      = $this->factory()->post->create();
		$_POST['block_id']                     = 'sec063-hook';
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $this->get_widget_id( 'sec063-hook' );
		$subject                               = Mockery::mock( Form::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_astra_post_ids' )->once()->andReturn( [ -1, $hook_post ] );
		$method = new ReflectionMethod( Form::class, 'get_entry' );
		$method->setAccessible( true );
		$entry = $method->invoke(
			$subject,
			[
				'Адрес' => $blocked ? 'person@sec063-disposable.test' : 'reader@example.com',
				'email' => 'spoof@sec063-disposable.test',
			]
		);

		self::assertSame( $blocked ? 'Please use a permanent email address.' : null, API::verify_request( null, $entry ) );
	}

	/**
	 * Nested forms and non-content controls cannot become submitted fields.
	 */
	public function test_collect_fields_skips_nested_form_and_submit_control(): void {
		$subject = new Form();
		$method  = $this->set_method_accessibility( $subject, 'collect_fields' );
		$blocks  = [
			[
				'blockName'   => 'uagb/forms',
				'innerBlocks' => [ [ 'blockName' => 'uagb/forms-email' ] ],
			],
			[ 'blockName' => 'uagb/forms-submit' ],
		];

		self::assertSame( [], $method->invoke( $subject, $blocks ) );
	}

	/**
	 * A template outside the active theme cannot supply submitted form fields.
	 */
	public function test_theme_form_ignores_unassigned_template(): void {
		switch_theme( 'twentytwentyfive' );
		$this->factory()->post->create(
			[
				'post_type'    => 'wp_template',
				'post_status'  => 'publish',
				'post_name'    => 'hcap-other-theme',
				'post_content' => '<!-- wp:uagb/forms {"block_id":"hcap-other-theme"} /-->',
			]
		);

		$subject = new Form();
		$method  = $this->set_method_accessibility( $subject, 'get_theme_form' );

		self::assertSame( [], $method->invoke( $subject, 'hcap-other-theme', '' ) );
	}

	/**
	 * A template part reference already visited does not recurse forever.
	 */
	public function test_template_form_skips_visited_reference(): void {
		switch_theme( 'twentytwentyfive' );
		$post_id = $this->factory()->post->create(
			[
				'post_type'    => 'wp_template_part',
				'post_status'  => 'publish',
				'post_name'    => 'hcap-visited-part',
				'post_content' => '<!-- wp:uagb/forms {"block_id":"hcap-visited"} /-->',
			]
		);
		wp_set_object_terms( $post_id, get_stylesheet(), 'wp_theme' );

		$subject = new Form();
		$method  = $this->set_method_accessibility( $subject, 'get_template_form' );

		self::assertSame( [], $method->invoke( $subject, 'hcap-visited-part', 'hcap-visited', [ $post_id ] ) );
	}

	/**
	 * Astra's selected hook posts are reduced to their post IDs.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @group process-isolation-php74
	 */
	public function test_astra_post_ids_from_native_target_rules(): void {
		if ( class_exists( 'Astra_Target_Rules_Fields' ) ) {
			self::markTestSkipped( 'The installed Astra target rules are not replaced by a test double.' );
		}

		define( 'ASTRA_ADVANCED_HOOKS_POST_TYPE', 'astra-advanced-hook' );
		$rules = Mockery::mock();
		$rules->shouldReceive( 'get_posts_by_conditions' )
			->with(
				'astra-advanced-hook',
				[
					'location'  => 'ast-advanced-hook-location',
					'exclusion' => 'ast-advanced-hook-exclusion',
					'users'     => 'ast-advanced-hook-users',
				]
			)
			->twice()
			->andReturn( [ 42 => true ], null );
		Mockery::mock( 'alias:Astra_Target_Rules_Fields' )
			->shouldReceive( 'get_instance' )
			->twice()
			->andReturn( $rules );

		$subject = new Form();
		$method  = $this->set_method_accessibility( $subject, 'get_astra_post_ids' );
		self::assertSame( [ 42 ], $method->invoke( $subject ) );
		self::assertSame( [], $method->invoke( $subject ) );
	}

	/** Use the native numeric selector. */
	public function test_native_post_selector(): void {
		$subject          = new Form();
		$_POST['post_id'] = '123%204';

		self::assertSame( 123, $this->set_method_accessibility( $subject, 'get_post_id' )->invoke( $subject ) );
	}

	/** The fixed Reply-To is consumed even without a configured email field. */
	public function test_native_reply_to(): void {
		$subject           = new Form();
		$_POST['post_id']  = $this->factory()->post->create(
			[ 'post_content' => '<!-- wp:uagb/forms {"block_id":"ordinary"} --><form></form><!-- /wp:uagb/forms -->' ]
		);
		$_POST['block_id'] = 'ordinary';
		$entry             = $this->set_method_accessibility( $subject, 'get_entry' )->invoke( $subject, [], [ 'Email' => 'reader@example.org' ] );

		self::assertSame( [ 'reader@example.org' ], $entry['email_addresses'] );
	}
}
