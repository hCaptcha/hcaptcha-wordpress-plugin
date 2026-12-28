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

namespace HCaptcha\Tests\Integration\CoBlocks;

use CoBlocks_Form;
use HCaptcha\CoBlocks\Form;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use Mockery;
use ReflectionClass;
use WP_Block;
use WP_Block_Type_Registry;

/**
 * Test Form class.
 *
 * @group coblocks
 */
class FormTest extends HCaptchaPluginWPTestCase {

	/**
	 * CoBlocks plugin entry file.
	 *
	 * @var string
	 */
	protected static $plugin = 'coblocks/class-coblocks.php';

	/**
	 * Hooks to replay after loading CoBlocks.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [
		'plugins_loaded',
		'init',
	];

	/**
	 * Test a form rendered by the live CoBlocks block callbacks.
	 *
	 * @return void
	 */
	public function test_live_coblocks_form(): void {
		$plugin_file = wp_normalize_path( ( new ReflectionClass( CoBlocks_Form::class ) )->getFileName() );
		$document    = '<!-- wp:coblocks/form --><!-- wp:coblocks/field-submit-button {"submitButtonText":"Subscribe"} /--><!-- /wp:coblocks/form -->';

		new Form();

		$output = do_blocks( $document );

		self::assertTrue( is_plugin_active( static::$plugin ) );
		self::assertStringStartsWith( wp_normalize_path( WP_PLUGIN_DIR . '/coblocks/' ), $plugin_file );
		self::assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'coblocks/form' ) );
		self::assertStringContainsString( 'class="coblocks-form"', $output );
		self::assertStringContainsString( '>Subscribe</button>', $output );
		self::assertStringContainsString( '<h-captcha', $output );
		self::assertStringContainsString( 'name="hcaptcha_coblocks_nonce"', $output );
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
	 * Test init_hooks().
	 *
	 * @return void
	 */
	public function test_init_hooks(): void {
		$subject = new Form();

		self::assertSame( 10, has_action( 'render_block', [ $subject, 'add_hcaptcha' ] ) );
		self::assertSame( 10, has_action( 'render_block_data', [ $subject, 'render_block_data' ] ) );
		self::assertSame( 10, has_action( 'wp_head', [ $subject, 'print_inline_styles' ] ) );
	}

	/**
	 * CoBlocks replaces a submitted form with a success message.
	 */
	public function test_submitted_form_does_not_schedule_sdk(): void {
		$subject = new Form();
		ob_start();
		( new CoBlocks_Form() )->success_message( [ 'successText' => 'Sent' ] );
		$message               = ob_get_clean();
		$block                 = [ 'blockName' => 'coblocks/form' ];
		hcaptcha()->form_shown = false;

		self::assertSame( $message, $subject->add_hcaptcha( $message, $block, new WP_Block( $block ) ) );
		self::assertFalse( hcaptcha()->form_shown );
	}

	/**
	 * Test add_hcaptcha().
	 *
	 * @return void
	 */
	public function test_add_hcaptcha(): void {
		$placeholder = '===hcaptcha placeholder===';
		$form_id     = '5509c11f003ddee1ee47fbb0a2ffb7b47b57434c';
		$block       = [
			'blockName' => 'some block',
		];
		$instance    = Mockery::mock( WP_Block::class );
		$template    = <<<HTML
<div class="coblocks-form" id="$form_id">
	<form action="https://test.test/coblocks/#$form_id" method="post">
		<div class="wp-block-coblocks-form"><label class="coblocks-label">Name</label>
			<input type="hidden" name="field-name[label]" value="Name">
			<input type="hidden" id="name-field-id" name="name-field-id" class="coblocks-name-field-id"
				   value="field-name"/>
			<input type="text" id="name" name="field-name[value]" class="coblocks-field coblocks-field--name"/>
			<label class="coblocks-label">Email <span class="required">&#042;</span></label>
			<input type="hidden" name="field-email[label]" value="Email">
			<input type="hidden" id="email-field-id" name="email-field-id" class="coblocks-email-field-id"
				   value="field-email"/>
			<input type="email" id="email" aria-label="Email" name="field-email[value]"
				   class="coblocks-field coblocks-field--email" required/>
			<label class="coblocks-label">Message <span class="required">&#042;</span></label>
			<input type="hidden" name="field-message[label]" value="Message">
			<textarea name="field-message[value]" aria-label="Message" id="message"
					  class="coblocks-field coblocks-textarea" rows="20" required>
			</textarea>
			<div class="coblocks-form__submit wp-block-button">
				$placeholder<button type="submit" class="wp-block-button__link" style="">Contact Us</button>
				<input type="hidden" id="form-submit" name="form-submit" value="0a5367f3bd"/>
				<input type="hidden" name="_wp_http_referer" value="/coblocks/"/>
				<input type="hidden" name="action" value="coblocks-form-submit">
			</div>
		</div>
		<input class="coblocks-field verify" aria-label="Enter your email address to verify" type="email"
			   name="coblocks-verify-email" autocomplete="off" placeholder="Email" tabindex="-1">
		<input type="hidden" name="form-hash" value="$form_id">
	</form>
</div>
HTML;

		$subject = new Form();

		$content = 'some content';

		// Ignore non-form blocks.
		self::assertSame( $content, $subject->add_hcaptcha( $content, $block, $instance ) );

		$block = [
			'blockName' => 'coblocks/form',
		];

		$args     = [
			'action' => 'hcaptcha_coblocks',
			'name'   => 'hcaptcha_coblocks_nonce',
			'id'     => [
				'source'  => [ 'coblocks/class-coblocks.php' ],
				'form_id' => $form_id,
			],
		];
		$hcaptcha = $this->get_hcap_form( $args );

		$content  = str_replace( $placeholder, '', $template );
		$expected = str_replace( $placeholder, $hcaptcha . "\n", $template );

		self::assertSame( $expected, $subject->add_hcaptcha( $content, $block, $instance ) );
	}

	/**
	 * Test render_block_data().
	 *
	 * @return void
	 */
	public function test_render_block_data(): void {
		$parsed_block = [
			'blockName' => 'some',
			'attrs'     => [ 'some' ],
		];
		$source_block = [
			'blockName' => 'coblocks/form',
			'attrs'     => [ 'some' ],
		];

		$subject = new Form();

		self::assertFalse( has_action( 'coblocks_before_form_submit', [ $subject, 'before_form_submit' ] ) );

		// Ignore other blocks.
		$subject->render_block_data( $parsed_block, $source_block );

		self::assertFalse( has_action( 'coblocks_before_form_submit', [ $subject, 'before_form_submit' ] ) );

		// Ignore for coblocks/form if no POST data.
		$parsed_block['blockName'] = 'coblocks/form';

		$subject->render_block_data( $parsed_block, $source_block );

		self::assertFalse( has_action( 'coblocks_before_form_submit', [ $subject, 'before_form_submit' ] ) );

		// Add action for coblocks/form.
		$_POST['action'] = 'coblocks-form-submit';

		$subject->render_block_data( $parsed_block, $source_block );

		self::assertSame( 10, has_action( 'coblocks_before_form_submit', [ $subject, 'before_form_submit' ] ) );

		// Do not add action for coblocks/form if already added.
		remove_action( 'coblocks_before_form_submit', [ $subject, 'before_form_submit' ] );

		$subject->render_block_data( $parsed_block, $source_block );

		self::assertFalse( has_action( 'coblocks_before_form_submit', [ $subject, 'before_form_submit' ] ) );
	}

	/**
	 * Test before_form_submit().
	 *
	 * @return void
	 */
	public function test_before_form_submit(): void {
		$post = [ 'some' ];
		$atts = [ 'some' ];

		$subject = new Form();

		$subject->before_form_submit( $post, $atts );

		self::assertSame( 10, has_filter( 'pre_option_coblocks_google_recaptcha_site_key', '__return_true' ) );
		self::assertSame( 10, has_filter( 'pre_option_coblocks_google_recaptcha_secret_key', '__return_true' ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		self::assertSame( 'hcaptcha_token', $_POST['g-recaptcha-token'] );

		self::assertSame( 10, has_filter( 'pre_http_request', [ $subject, 'verify' ] ) );
	}

	/**
	 * Test verify().
	 *
	 * @return void
	 */
	public function test_verify(): void {
		$form_id     = '5509c11f003ddee1ee47fbb0a2ffb7b47b57434c';
		$verify_url  = CoBlocks_Form::GCAPTCHA_VERIFY_URL;
		$response    = [ 'some response' ];
		$parsed_args = [
			'body' => [
				'response' => 'some response',
			],
		];
		$url         = 'some url';
		$expected    = [
			'body'     => '{"success":true}',
			'response' =>
				[
					'code'    => 200,
					'message' => 'OK',
				],
		];

		$this->prepare_verify_post( 'hcaptcha_coblocks_nonce', 'hcaptcha_coblocks' );
		$_POST['form-hash'] = $form_id;
		$this->prepare_widget_id( $form_id );

		// Add form field data to cover foreach in get_entry().
		$_POST['field-name']    = [
			'label' => 'Name',
			'value' => 'John Doe',
		];
		$_POST['field-email']   = [
			'label' => 'Email',
			'value' => 'john@example.com',
		];
		$_POST['field-message'] = [
			'label' => 'Message',
			'value' => 'Hello World',
		];

		// Non-matching key (no 'field-' prefix) — covers first continue.
		$_POST['other-key'] = [
			'label' => 'Other',
			'value' => 'other',
		];

		// Hidden fields are not submitted content.
		$_POST['field-hidden'] = [
			'label' => 'Hidden',
			'value' => 'internal value',
		];

		$subject = new Form();

		add_filter( 'pre_http_request', [ $subject, 'verify' ] );

		// Wrong url.
		self::assertSame( $response, $subject->verify( $response, $parsed_args, $url ) );
		self::assertSame( 10, has_filter( 'pre_http_request', [ $subject, 'verify' ] ) );

		// Wrong token.
		$url = $verify_url;

		self::assertSame( $response, $subject->verify( $response, $parsed_args, $url ) );
		self::assertSame( 10, has_filter( 'pre_http_request', [ $subject, 'verify' ] ) );

		// Process verification.
		$parsed_args['body']['response'] = 'hcaptcha_token';

		self::assertSame( $expected, $subject->verify( $response, $parsed_args, $url ) );
		self::assertFalse( has_filter( 'pre_http_request', [ $subject, 'verify' ] ) );
	}

	/**
	 * The disposable-email policy checks the field CoBlocks selected for Reply-To.
	 *
	 * @dataProvider dp_test_sender_email_policy
	 *
	 * @param string|null $email_field_id Submitted native sender selector.
	 * @param array       $fields         Submitted form fields.
	 * @param string      $sender_email   Expected native sender address.
	 * @param bool        $blocked        Whether the policy should reject the form.
	 */
	public function test_sender_email_policy( ?string $email_field_id, array $fields, string $sender_email, bool $blocked ): void {
		$form_id = '5509c11f003ddee1ee47fbb0a2ffb7b47b57434c';
		$this->prepare_verify_post( 'hcaptcha_coblocks_nonce', 'hcaptcha_coblocks' );
		$this->prepare_widget_id( $form_id );
		$_POST['form-hash'] = $form_id;

		if ( null !== $email_field_id ) {
			$_POST['email-field-id'] = $email_field_id;
		}

		foreach ( $fields as $key => $field ) {
			// The native form nonce is checked when the handler processes this test submission.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$_POST[ $key ] = $field;
		}

		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		add_filter(
			'hcap_disposable_email_domains',
			static function (): array {
				return [ 'disposable.example' => true ];
			}
		);

		$seen = [];
		add_filter(
			'hcap_is_disposable_email',
			static function ( bool $disposable, string $email ) use ( &$seen ): bool {
				$seen[] = $email;

				return $disposable;
			},
			10,
			2
		);

		$subject = new Form();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$subject->before_form_submit( $_POST, [] );

		// Native CoBlocks removes this selector before its reCAPTCHA request.
		unset( $_POST['email-field-id'] );

		$response = $subject->verify(
			false,
			[ 'body' => [ 'response' => 'hcaptcha_token' ] ],
			CoBlocks_Form::GCAPTCHA_VERIFY_URL
		);

		self::assertSame( [ $sender_email ], $seen );
		self::assertSame( wp_json_encode( [ 'success' => ! $blocked ] ), $response['body'] );
	}

	/**
	 * Sender IDs, labels, and extra fields must not change the selected address.
	 *
	 * @return array
	 */
	public function dp_test_sender_email_policy(): array {
		return [
			'forged sensitive label'  => [
				'field-email',
				[
					'field-email' => [
						'label' => 'password',
						'value' => 'user@disposable.example',
					],
				],
				'user@disposable.example',
				true,
			],
			'custom email label'      => [
				'field-email-address',
				[
					'field-email-address' => [
						'label' => 'Email Address',
						'value' => 'user@disposable.example',
					],
				],
				'user@disposable.example',
				true,
			],
			'forged later alias'      => [
				'field-email',
				[
					'field-email'      => [
						'label' => 'Email',
						'value' => 'user@disposable.example',
					],
					'fake-field-email' => [
						'label' => 'Other',
						'value' => 'safe@example.com',
					],
				],
				'user@disposable.example',
				true,
			],
			'non-email suffix'        => [
				'field-contact-address',
				[
					'field-contact-address' => [
						'label' => 'Contact',
						'value' => 'user@disposable.example',
					],
				],
				'user@disposable.example',
				true,
			],
			'native default selector' => [
				null,
				[
					'field-email' => [
						'label' => 'Email',
						'value' => 'user@disposable.example',
					],
				],
				'user@disposable.example',
				true,
			],
			'html suffix in sender'   => [
				null,
				[
					'field-email' => [
						'label' => 'Email',
						'value' => 'user@disposable.example<br>',
					],
				],
				'user@disposable.example',
				true,
			],
			'encoded newline sender'  => [
				null,
				[
					'field-email' => [
						'label' => 'Email',
						'value' => 'user@disposable.example%0A',
					],
				],
				'user@disposable.example',
				true,
			],
			'allowed html suffix'     => [
				null,
				[
					'field-email' => [
						'label' => 'Email',
						'value' => 'safe@example.com<br>',
					],
				],
				'safe@example.com',
				false,
			],
			'allowed native sender'   => [
				'field-contact-address',
				[
					'field-contact-address' => [
						'label' => 'Contact',
						'value' => 'safe@example.com',
					],
					'field-email'           => [
						'label' => 'Email',
						'value' => 'user@disposable.example',
					],
				],
				'safe@example.com',
				false,
			],
		];
	}

	/**
	 * Test verify() when not verified.
	 *
	 * @return void
	 */
	public function test_verify_not_verified(): void {
		$form_id     = '5509c11f003ddee1ee47fbb0a2ffb7b47b57434c';
		$verify_url  = CoBlocks_Form::GCAPTCHA_VERIFY_URL;
		$response    = [ 'some response' ];
		$parsed_args = [
			'body' => [
				'response' => 'hcaptcha_token',
			],
		];
		$url         = $verify_url;
		$expected    = [
			'body'     => '{"success":false}',
			'response' =>
				[
					'code'    => 200,
					'message' => 'OK',
				],
		];

		$this->prepare_verify_post( 'hcaptcha_coblocks_nonce', 'hcaptcha_coblocks', false );
		$_POST['form-hash'] = $form_id;
		$this->prepare_widget_id( $form_id );

		$subject = new Form();

		add_filter( 'pre_http_request', [ $subject, 'verify' ] );

		// Process verification.
		$parsed_args['body']['response'] = 'hcaptcha_token';

		self::assertSame( $expected, $subject->verify( $response, $parsed_args, $url ) );
		self::assertFalse( has_filter( 'pre_http_request', [ $subject, 'verify' ] ) );
	}

	/**
	 * Test verify() when widget id is missing.
	 *
	 * @return void
	 */
	public function test_verify_missing_widget_id(): void {
		$form_id     = '5509c11f003ddee1ee47fbb0a2ffb7b47b57434c';
		$verify_url  = CoBlocks_Form::GCAPTCHA_VERIFY_URL;
		$response    = [ 'some response' ];
		$parsed_args = [
			'body' => [
				'response' => 'hcaptcha_token',
			],
		];
		$url         = $verify_url;
		$expected    = [
			'body'     => '{"success":false}',
			'response' =>
				[
					'code'    => 200,
					'message' => 'OK',
				],
		];

		$this->prepare_verify_post( 'hcaptcha_coblocks_nonce', 'hcaptcha_coblocks' );
		$_POST['form-hash'] = $form_id;

		$subject = new Form();

		add_filter( 'pre_http_request', [ $subject, 'verify' ] );

		self::assertSame( $expected, $subject->verify( $response, $parsed_args, $url ) );
		self::assertFalse( has_filter( 'pre_http_request', [ $subject, 'verify' ] ) );

		$block    = [
			'blockName' => 'coblocks/form',
		];
		$instance = Mockery::mock( WP_Block::class );
		$content  = '<div class="coblocks-form" id="' . $form_id . '"><button type="submit" class="wp-block-button__link">Contact Us</button></div>';

		self::assertStringContainsString(
			'<div class="h-captcha-error">Bad hCaptcha signature!</div>',
			$subject->add_hcaptcha( $content, $block, $instance )
		);
	}

	/**
	 * Prepare hCaptcha widget id.
	 *
	 * @param int|string $form_id Form id.
	 * @param array      $id      Widget id.
	 *
	 * @return void
	 * @noinspection PhpSameParameterValueInspection
	 */
	private function prepare_widget_id( $form_id, array $id = [] ): void {
		$id = array_merge(
			[
				'source'  => [ 'coblocks/class-coblocks.php' ],
				'form_id' => $form_id,
			],
			$id
		);

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $id );
	}

	/**
	 * Test print_inline_styles().
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	public function test_print_inline_styles(): void {
		$subject = new Form();

		// Show styles.
		ob_start();

		$subject->print_inline_styles();

		$output = ob_get_clean();

		self::assertStringContainsString( '.wp-block-coblocks-form .h-captcha-error', $output );
		self::assertStringContainsString( '.wp-block-coblocks-form .h-captcha', $output );
	}
}
