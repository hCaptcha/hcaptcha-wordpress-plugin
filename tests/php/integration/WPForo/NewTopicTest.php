<?php
/**
 * NewTopicTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpLanguageLevelInspection */
/** @noinspection PhpUndefinedClassInspection */
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedFunctionInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\WPForo;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use HCaptcha\WPForo\NewTopic;
use tad\FunctionMocker\FunctionMocker;
use wpforo\classes\Notices;

/**
 * Test NewTopic class.
 *
 * @group wpforo
 */
class NewTopicTest extends HCaptchaPluginWPTestCase {
	/** Native topic edits must not bypass the challenge shown in the editor. */
	public function test_native_topic_edit_filter(): void {
		new NewTopic();
		$data = [
			'topicid' => 21,
			'title'   => 'Edited topic',
			'body'    => 'Edited text',
		];
		self::assertFalse( apply_filters( 'wpforo_edit_topic_data_filter', $data ) );

		$this->prepare_verify_post( 'hcaptcha_wpforo_new_topic_nonce', 'hcaptcha_wpforo_new_topic' );
		$this->prepare_new_topic_identity();
		hcaptcha()->has_result = false;
		self::assertSame( $data, apply_filters( 'wpforo_edit_topic_data_filter', $data ) );
	}

	/**
	 * Plugin relative path.
	 *
	 * @var string
	 */
	protected static $plugin = 'wpforo/wpforo.php';

	/**
	 * Set up test.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function setUp(): void {
		set_current_screen( 'edit-post' );

		parent::setUp();

		hcaptcha()->settings()->set( 'honeypot', 'on' );
		hcaptcha()->settings()->set( 'set_min_submit_time', 'on' );
		hcaptcha()->settings()->set( 'wpforo_status', [ 'new_topic', 'reply' ] );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );

		WPF()->notice = new Notices();
	}

	/**
	 * Tear down the test.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function tearDown(): void {
		WPF()->session_token = '';
		WPF()->notice->clear();
		WPF()->session_token = '';

		parent::tearDown();
	}

	/**
	 * Test add_captcha().
	 */
	public function test_add_captcha(): void {
		$topic    = 2;
		$args     = [
			'action' => 'hcaptcha_wpforo_new_topic',
			'name'   => 'hcaptcha_wpforo_new_topic_nonce',
			'id'     => [
				'source'  => [ 'wpforo/wpforo.php' ],
				'form_id' => 'new_topic',
			],
		];
		$expected = $this->get_hcap_form( $args );

		new NewTopic();

		ob_start();

		do_action( NewTopic::ADD_CAPTCHA_HOOK, $topic );

		$output = (string) ob_get_clean();

		self::assertSame( $expected, $output );
		self::assertStringContainsString( 'name="hcap_hp_test"', $output );
		self::assertStringContainsString( 'name="hcap_hp_sig"', $output );
	}

	/**
	 * Test verify().
	 */
	public function test_verify(): void {
		$data    = [ 'some data' ];
		$subject = new NewTopic();

		$this->prepare_verify_post( 'hcaptcha_wpforo_new_topic_nonce', 'hcaptcha_wpforo_new_topic' );
		$this->prepare_new_topic_identity();

		WPF()->session_token = '23';

		self::assertSame( '', WPF()->notice->get_notices() );
		self::assertEquals( $data, $subject->verify( $data ) );
		self::assertSame( '', WPF()->notice->get_notices() );
	}

	/**
	 * Test verify() when not verified.
	 */
	public function test_verify_not_verified(): void {
		$expected = '<p class="error">The hCaptcha is invalid.</p>';
		$subject  = new NewTopic();

		$this->prepare_verify_post( 'hcaptcha_wpforo_new_topic_nonce', 'hcaptcha_wpforo_new_topic', false );
		$this->prepare_new_topic_identity();

		FunctionMocker::replace( 'wpforo_is_ajax', true );

		WPF()->session_token = '23';

		self::assertSame( '', WPF()->notice->get_notices() );
		self::assertFalse( $subject->verify( [] ) );

		WPF()->session_token = '';

		self::assertSame( $expected, WPF()->notice->get_notices() );
	}

	/**
	 * Test verify() with a filled honeypot.
	 */
	public function test_verify_filled_honeypot(): void {
		$subject = new NewTopic();

		$this->prepare_verify_post( 'hcaptcha_wpforo_new_topic_nonce', 'hcaptcha_wpforo_new_topic' );

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'wpforo/wpforo.php' ],
				'form_id' => 'new_topic',
			]
		);
		$_POST['hcap_hp_test']                 = 'bot';

		FunctionMocker::replace( 'wpforo_is_ajax', true );

		WPF()->session_token = '23';

		self::assertFalse( $subject->verify( [] ) );

		WPF()->session_token = '';

		self::assertSame( '<p class="error">Anti-spam check failed.</p>', WPF()->notice->get_notices() );
	}

	/**
	 * Prepare the fixed identity rendered by the new topic form.
	 */
	private function prepare_new_topic_identity(): void {
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'wpforo/wpforo.php' ],
				'form_id' => 'new_topic',
			]
		);
	}

	/**
	 * Test print_hcaptcha_scripts().
	 *
	 * @return void
	 */
	public function test_print_hcaptcha_scripts(): void {
		$subject = new NewTopic();

		self::assertFalse( $subject->print_hcaptcha_scripts( false ) );
		self::assertTrue( $subject->print_hcaptcha_scripts( true ) );

		apply_filters( 'wpforo_template', [] );

		$current = WPF()->current_object;

		try {
			foreach ( [ 'tags', '404', 'topic', 'forum' ] as $template ) {
				WPF()->current_object['template'] = $template;
				WPF()->current_object['is_404']   = '404' === $template;

				self::assertSame( in_array( $template, [ 'topic', 'forum' ], true ), $subject->print_hcaptcha_scripts( false ) );
				self::assertTrue( $subject->print_hcaptcha_scripts( true ) );
			}
		} finally {
			WPF()->current_object = $current;
		}
	}

	/**
	 * Test enqueue_scripts().
	 *
	 * @return void
	 */
	public function test_enqueue_scripts(): void {
		$subject = new NewTopic();

		self::assertFalse( wp_script_is( 'hcaptcha-wpforo' ) );

		$subject->enqueue_scripts();

		self::assertTrue( wp_script_is( 'hcaptcha-wpforo' ) );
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
	#wpforo #wpforo-wrap div .h-captcha {
		position: relative;
		display: block;
		margin-bottom: 2rem;
		padding: 0;
		clear: both;
	}

	#wpforo #wpforo-wrap.wpft-topic div .h-captcha,
	#wpforo #wpforo-wrap.wpft-forum div .h-captcha {
		margin: 0 -20px;
	}
CSS;
		$expected = "<style>\n$expected\n</style>\n";

		$subject = new NewTopic();

		ob_start();

		$subject->print_inline_styles();

		self::assertSame( $expected, ob_get_clean() );

		// Test when styles are already shown.
		ob_start();

		$subject->print_inline_styles();

		self::assertSame( '', ob_get_clean() );
	}

	/**
	 * Check normalized native guest email through the production API.
	 *
	 * @dataProvider dp_test_native_email_policy
	 *
	 * @param string $email   Native guest address.
	 * @param bool   $blocked Whether disposal policy rejects it.
	 */
	public function test_native_email_policy( string $email, bool $blocked ): void {
		add_filter(
			'hcap_disposable_email_domains',
			static function (): array {
				return [ 'disposable.example' => true ];
			}
		);
		$_POST['email'] = 'safe@example.com';
		$this->prepare_verify_post( 'hcaptcha_wpforo_new_topic_nonce', 'hcaptcha_wpforo_new_topic' );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		hcaptcha()->settings()->set( 'wpforo_status', [ 'new_topic', 'reply' ] );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
		self::assertTrue( hcaptcha()->settings()->is_on( 'disposable_email' ) );
		$this->prepare_new_topic_identity();
		FunctionMocker::replace( 'wpforo_is_ajax', true );
		$data                = [ 'email' => $email ];
		WPF()->session_token = 'sec063-native-email';

		$result              = ( new NewTopic() )->verify( $data );
		WPF()->session_token = '';

		self::assertSame( $blocked ? false : $data, $result );
		self::assertSame( $blocked ? '<p class="error">' . hcap_get_error_messages()['disposable-email'] . '</p>' : '', WPF()->notice->get_notices() );
	}

	/**
	 * Native guest address controls.
	 *
	 * @return array
	 */
	public function dp_test_native_email_policy(): array {
		return [
			'disposable guest' => [ 'user@disposable.example', true ],
			'permanent guest'  => [ 'safe@example.com', false ],
			'email-free data'  => [ '', false ],
		];
	}
}
