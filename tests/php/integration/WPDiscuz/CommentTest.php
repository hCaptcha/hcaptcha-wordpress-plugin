<?php
/**
 * CommentTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\Tests\Integration\WPDiscuz;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use HCaptcha\WP\Comment as WPComment;
use HCaptcha\WPDiscuz\Comment;
use Mockery;
use tad\FunctionMocker\FunctionMocker;
use WP_Error;
use WP_REST_Request;
use function function_exists;

/**
 * Test Comment class.
 *
 * @group wpdiscuz
 */
class CommentTest extends HCaptchaWPTestCase {

	/**
	 * The wpDiscuz core class mock.
	 *
	 * @var Mockery\MockInterface|WpdiscuzCore
	 */
	private $wp_discuz;

	/**
	 * Setup test.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		hcaptcha()->settings()->set( 'honeypot', 'on' );
		hcaptcha()->settings()->set( 'set_min_submit_time', 'on' );
		hcaptcha()->settings()->set( 'wpdiscuz_status', [ 'comment_form' ] );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );

		$options                  = Mockery::mock( 'WpdiscuzOptions' );
		$options->recaptcha       = [
			'siteKey'               => 'some site key',
			'showForGuests'         => 1,
			'showForUsers'          => 1,
			'isShowOnSubscribeForm' => 1,
		];
		$this->wp_discuz          = Mockery::mock( 'WpdiscuzCore' );
		$this->wp_discuz->options = $options;

		FunctionMocker::replace(
			'function_exists',
			static function ( $function_name ) {
				return 'wpDiscuz' === $function_name || function_exists( $function_name );
			}
		);
		FunctionMocker::replace( 'wpDiscuz', $this->wp_discuz );
	}

	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		unset( $_GET['action'], $_POST['action'], $_POST['h-captcha-response'], $_POST['g-recaptcha-response'], $_REQUEST['action'] );

		parent::tearDown();
	}

	/**
	 * Test init_hooks().
	 *
	 * @return void
	 */
	public function test_init_hooks(): void {
		$subject = new Comment();

		self::assertSame( 11, has_action( 'wp_enqueue_scripts', [ $subject, 'enqueue_scripts' ] ) );

		self::assertSame( 10, has_action( 'wpdiscuz_submit_button_before', [ $subject, 'add_hcaptcha' ] ) );
		self::assertSame( 9, has_filter( 'preprocess_comment', [ $subject, 'verify' ] ) );
		self::assertSame( 10, has_filter( 'rest_preprocess_comment', [ $subject, 'verify_rest_comment' ] ) );
		self::assertSame( 20, has_action( 'wp_head', [ $subject, 'print_inline_styles' ] ) );
	}

	/**
	 * Test init_hooks() without wpDiscuz.
	 *
	 * @return void
	 */
	public function test_init_hooks_without_wpdiscuz(): void {
		FunctionMocker::replace(
			'function_exists',
			static function ( $function_name ) {
				return ! ( 'wpDiscuz' === $function_name ) && function_exists( $function_name );
			}
		);

		$subject = new Comment();

		self::assertFalse( has_action( 'wp_enqueue_scripts', [ $subject, 'enqueue_scripts' ] ) );
	}

	/**
	 * Test block_recaptcha().
	 *
	 * @return void
	 * @noinspection PhpUndefinedFieldInspection
	 */
	public function test_block_recaptcha(): void {
		// Ensure initial values come from setUp().
		self::assertSame( 'some site key', $this->wp_discuz->options->recaptcha['siteKey'] );
		self::assertSame( 1, $this->wp_discuz->options->recaptcha['showForGuests'] );
		self::assertSame( 1, $this->wp_discuz->options->recaptcha['showForUsers'] );

		$subject = new Comment();

		// Call method under test.
		$subject->block_recaptcha();

		$wpd_recaptcha = (array) $this->wp_discuz->options->recaptcha;

		self::assertSame( 'some site key', $wpd_recaptcha['siteKey'] );
		self::assertSame( 0, $wpd_recaptcha['showForGuests'] );
		self::assertSame( 0, $wpd_recaptcha['showForUsers'] );
		self::assertSame( 1, $wpd_recaptcha['isShowOnSubscribeForm'] );
	}

	/**
	 * Test block_recaptcha() when wpDiscuz options are not set (null).
	 * This covers the early return branch in Base::block_recaptcha.
	 */
	public function test_block_recaptcha_without_options(): void {
		$core = Mockery::mock( 'WpdiscuzCore' );

		$core->options = null; // Simulate missing options.

		// Ensure the plugin thinks wpDiscuz exists and returns our core with null options.
		FunctionMocker::replace(
			'function_exists',
			static function ( $function_name ) {
				return 'wpDiscuz' === $function_name || function_exists( $function_name );
			}
		);
		FunctionMocker::replace( 'wpDiscuz', $core );

		$subject = new Comment();

		// Check before call.
		self::assertNull( $core->options );

		// Call method; it should return early and not throw/notices.
		$subject->block_recaptcha();

		// Still null, nothing modified.
		self::assertNull( $core->options );
	}

	/**
	 * Test enqueue_scripts().
	 *
	 * @return void
	 */
	public function test_enqueue_scripts(): void {
		self::assertFalse( wp_script_is( 'wpdiscuz-google-recaptcha', 'registered' ) );
		self::assertFalse( wp_script_is( 'wpdiscuz-google-recaptcha' ) );

		wp_enqueue_script(
			'wpdiscuz-google-recaptcha',
			'https://domain.tld/api.js',
			[],
			'1.0',
			true
		);

		self::assertTrue( wp_script_is( 'wpdiscuz-google-recaptcha', 'registered' ) );
		self::assertTrue( wp_script_is( 'wpdiscuz-google-recaptcha' ) );

		$subject = new Comment();

		$subject->enqueue_scripts();

		self::assertTrue( wp_script_is( 'wpdiscuz-google-recaptcha', 'registered' ) );
		self::assertTrue( wp_script_is( 'wpdiscuz-google-recaptcha' ) );
		self::assertTrue( wp_script_is( 'hcaptcha-wpdiscuz-comment' ) );
	}

	/**
	 * The feedback form uses the post selected by wpDiscuz.
	 */
	public function test_inline_feedback_challenge(): void {
		$subject = new Comment();
		$fields  = $subject->add_inline_captcha( 'existing', 17 );
		$widget  = HCaptcha::widget_id_value(
			[
				'source'  => HCaptcha::get_class_source( Comment::class ),
				'form_id' => 17,
			]
		);
		self::assertSame( 10, has_filter( 'wpdiscuz_after_feedback_form_fields', [ $subject, 'add_inline_captcha' ] ) );
		self::assertStringStartsWith( 'existing', $fields );
		self::assertStringContainsString( $widget, $fields );
	}

	/**
	 * Test add_captcha().
	 *
	 * @return void
	 */
	public function test_add_captcha(): void {
		$args      = [
			'id' => [
				'source'  => [ 'wpdiscuz/class.WpdiscuzCore.php' ],
				'form_id' => 0,
			],
		];
		$hcap_form = $this->get_hcap_form( $args );
		$subject   = new Comment();

		ob_start();
		$subject->add_hcaptcha();
		$result = ob_get_clean();

		self::assertStringContainsString( $hcap_form, $result );
		self::assertSame( 1, substr_count( $result, 'name="hcaptcha-widget-id"' ) );
		self::assertStringContainsString( 'name="hcap_hp_test"', $result );
		self::assertStringContainsString( 'name="hcap_hp_sig"', $result );
	}

	/**
	 * Test verify().
	 *
	 * @return void
	 */
	public function test_verify(): void {
		$comment_data      = [ 'comment_post_ID' => 5 ];
		$hcaptcha_response = 'some response';

		$_POST['action']    = 'wpdAddComment';
		$_REQUEST['action'] = 'wpdAddComment';

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'preprocess_comment', [ $this->wp_discuz, 'validateRecaptcha' ] );

		$this->prepare_verify_request( $hcaptcha_response );
		$this->prepare_comment_identity();

		$subject = new Comment();

		self::assertSame( $comment_data, $this->verify_in( 'wp_ajax_nopriv_wpdAddComment', $subject, $comment_data ) );
		self::assertFalse( has_filter( 'preprocess_comment', [ $this->wp_discuz, 'validateRecaptcha' ] ) );
	}

	/**
	 * Test verify() when not wpd action.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function test_verify_when_not_wpd_action(): void {
		$comment_data = [ 'some comment data' ];

		$subject = new Comment();

		self::assertSame( $comment_data, $subject->verify( $comment_data ) );

		$_POST['action']    = 'wpdAddComment';
		$_REQUEST['action'] = 'wpdAddComment';

		add_filter( 'wp_doing_ajax', '__return_true' );

		$subject = new Comment();

		// The raw action alone does not select the verifier; the dispatched hook does.
		self::assertSame( $comment_data, $subject->verify( $comment_data ) );
		self::assertSame( $comment_data, $this->verify_in( 'wp_ajax_some-action', $subject, $comment_data ) );
	}

	/**
	 * Test verify() rejects a missing CAPTCHA on every hook that adds a wpDiscuz comment.
	 *
	 * @dataProvider dp_test_verify_not_verified
	 *
	 * @param string $hook Dispatched hook.
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function test_verify_not_verified( string $hook ): void {
		$comment_data      = [ 'comment_post_ID' => 5 ];
		$hcaptcha_response = 'some response';
		$die_arr           = [];
		$expected          = [
			'Please complete the hCaptcha.',
			'',
			[],
		];

		// The wpDiscuz dispatcher trims the action, so a padded one still adds the comment.
		$_POST['action']    = 'wpdAddComment ';
		$_REQUEST['action'] = 'wpdAddComment ';

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'preprocess_comment', [ $this->wp_discuz, 'validateRecaptcha' ] );

		$this->prepare_verify_request( $hcaptcha_response, false );
		$this->prepare_comment_identity();

		unset( $_POST['h-captcha-response'], $_POST['g-recaptcha-response'] );

		add_filter(
			'wp_die_ajax_handler',
			static function ( $name ) use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$subject = new Comment();

		$this->verify_in( $hook, $subject, $comment_data );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::assertFalse( isset( $_POST['h-captcha-response'], $_POST['g-recaptcha-response'] ) );
		self::assertSame( $expected, $die_arr );
		self::assertFalse( has_filter( 'preprocess_comment', [ $this->wp_discuz, 'validateRecaptcha' ] ) );
	}

	/**
	 * Hooks that add a wpDiscuz comment.
	 *
	 * @return array
	 */
	public function dp_test_verify_not_verified(): array {
		return [
			'admin-ajax user'     => [ 'wp_ajax_wpdAddComment' ],
			'admin-ajax guest'    => [ 'wp_ajax_nopriv_wpdAddComment' ],
			'wpDiscuz AJAX user'  => [ 'wpdiscuz_wpdAddComment' ],
			'wpDiscuz AJAX guest' => [ 'wpdiscuz_nopriv_wpdAddComment' ],
			'inline user'         => [ 'wp_ajax_wpdAddInlineComment' ],
			'inline guest'        => [ 'wp_ajax_nopriv_wpdAddInlineComment' ],
			'inline native user'  => [ 'wpdiscuz_wpdAddInlineComment' ],
			'inline native guest' => [ 'wpdiscuz_nopriv_wpdAddInlineComment' ],
		];
	}

	/**
	 * Test malformed AJAX actions are not treated as wpDiscuz submissions.
	 *
	 * @dataProvider dp_test_malformed_action
	 *
	 * @param mixed $action Malformed action.
	 */
	public function test_verify_with_malformed_action( $action ): void {
		$comment_data       = [ 'comment_post_ID' => 5 ];
		$_POST['action']    = 'wpdAddComment';
		$_REQUEST['action'] = $action;

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'preprocess_comment', [ $this->wp_discuz, 'validateRecaptcha' ] );

		self::assertSame( $comment_data, ( new Comment() )->verify( $comment_data ) );
		self::assertNotFalse( has_filter( 'preprocess_comment', [ $this->wp_discuz, 'validateRecaptcha' ] ) );
	}

	/**
	 * Malformed WordPress AJAX action selectors.
	 *
	 * @return array
	 */
	public function dp_test_malformed_action(): array {
		return [
			'array'  => [ [ 'wpdAddComment' ] ],
			'object' => [ (object) [ 'action' => 'wpdAddComment' ] ],
		];
	}

	/**
	 * Test a filled honeypot blocks comment processing.
	 *
	 * @return void
	 */
	public function test_filled_honeypot_is_rejected(): void {
		$comment_data      = [ 'comment_post_ID' => 5 ];
		$hcaptcha_response = 'some response';
		$die_arr           = [];

		$_POST['action']    = 'wpdAddComment';
		$_REQUEST['action'] = 'wpdAddComment';

		add_filter( 'wp_doing_ajax', '__return_true' );
		$this->prepare_verify_request( $hcaptcha_response );
		$this->prepare_comment_identity();
		$_POST['hcap_hp_test'] = 'bot';

		add_filter(
			'wp_die_ajax_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$this->verify_in( 'wp_ajax_nopriv_wpdAddComment', new Comment(), $comment_data );

		self::assertSame( [ 'Anti-spam check failed.', '', [] ], $die_arr );
	}

	/**
	 * Run verify() inside a dispatched hook.
	 *
	 * @param string  $hook         Hook name.
	 * @param Comment $subject      Verifier.
	 * @param array   $comment_data Comment data.
	 *
	 * @return mixed
	 */
	private function verify_in( string $hook, Comment $subject, array $comment_data ) {
		$result   = null;
		$callback = static function () use ( $subject, $comment_data, &$result ) {
			$result = $subject->verify( $comment_data );
		};

		add_action( $hook, $callback );

		try {
			do_action( $hook ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Third-party hook.
		} finally {
			remove_action( $hook, $callback );
		}

		return $result;
	}

	/**
	 * Comments without a native post ID still reject another post's widget.
	 */
	public function test_missing_post_id_rejects_foreign_widget(): void {
		$die_arr            = [];
		$_POST['action']    = 'wpdAddComment';
		$_REQUEST['action'] = 'wpdAddComment';

		add_filter( 'wp_doing_ajax', '__return_true' );
		$this->prepare_verify_request( 'some response' );
		$this->prepare_comment_identity();
		add_filter(
			'wp_die_ajax_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$this->verify_in( 'wp_ajax_nopriv_wpdAddComment', new Comment(), [ 'comment_post_ID' => 0 ] );

		self::assertSame( [ hcap_get_error_messages()['bad-signature'], '', [] ], $die_arr );
	}

	/**
	 * Prepare the widget rendered for the comment's native post target.
	 */
	private function prepare_comment_identity(): void {
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'wpdiscuz/class.WpdiscuzCore.php' ],
				'form_id' => 5,
			]
		);
	}

	/**
	 * Test print_inline_styles().
	 *
	 * @return void
	 */
	public function test_print_inline_styles(): void {
		$expected = '.wpd-field-hcaptcha{min-width:302px}.wpd-field-hcaptcha .h-captcha{margin-left:auto}';
		$expected = "<style>\n$expected\n</style>\n";

		$subject = new Comment();

		ob_start();

		$subject->print_inline_styles();

		self::assertSame( $expected, ob_get_clean() );
	}

	/**
	 * Check native comment email rather than an arbitrary submitted alias.
	 *
	 * @dataProvider dp_test_native_email_policy
	 *
	 * @param string $email   Native comment author email.
	 * @param bool   $blocked Whether disposal policy rejects it.
	 */
	public function test_native_email_policy( string $email, bool $blocked ): void {
		add_filter(
			'hcap_disposable_email_domains',
			static function (): array {
				return [ 'disposable.example' => true ];
			}
		);
		$_POST['action']    = 'wpdAddComment';
		$_REQUEST['action'] = 'wpdAddComment';
		$_POST['email']     = 'safe@example.com';
		add_filter( 'wp_doing_ajax', '__return_true' );
		$this->prepare_verify_post( 'unused_nonce', 'unused_action' );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		hcaptcha()->settings()->set( 'wpdiscuz_status', [ 'comment_form' ] );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
		self::assertTrue( hcaptcha()->settings()->is_on( 'disposable_email' ) );
		$this->prepare_comment_identity();
		$die_message = '';
		add_filter(
			'wp_die_ajax_handler',
			static function () use ( &$die_message ) {
				return static function ( $message ) use ( &$die_message ): void {
					$die_message = $message;
				};
			}
		);
		$data = [
			'comment_post_ID'      => 5,
			'comment_author_email' => $email,
		];

		$result = $this->verify_in( 'wp_ajax_nopriv_wpdAddComment', new Comment(), $data );

		self::assertSame( $blocked ? hcap_get_error_messages()['disposable-email'] : '', $die_message );
		if ( ! $blocked ) {
			self::assertSame( $data, $result );
		}
	}

	/**
	 * Native comment email controls.
	 *
	 * @return array
	 */
	public function dp_test_native_email_policy(): array {
		return [
			'disposable author' => [ 'user@disposable.example', true ],
			'permanent author'  => [ 'safe@example.com', false ],
			'email-free data'   => [ '', false ],
		];
	}

	/** Only posts using a wpDiscuz form require its proof at the core endpoint. */
	public function test_core_submission_for_wpdiscuz_post(): void {
		$forms = Mockery::mock();
		$forms->shouldReceive( 'getPostFormID' )->with( 5 )->andReturn( 10 );
		$forms->shouldReceive( 'getPostFormID' )->with( 6 )->andReturn( 0 );
		$this->wp_discuz->wpdiscuzForm = $forms;
		$_SERVER['SCRIPT_FILENAME']    = ABSPATH . 'wp-comments-post.php';
		hcaptcha()->settings()->set( 'wp_status', [] );
		$subject = new Comment();
		$other   = [ 'comment_post_ID' => 6 ];
		self::assertSame( $other, $subject->verify( $other ) );
		$this->expectException( \WPDieException::class );
		$subject->verify( [ 'comment_post_ID' => 5 ] );
	}

	/**
	 * The comment form of the theme gets a widget when wpDiscuz does not replace it, as on a static front page.
	 *
	 * @param bool $has_form   Whether wpDiscuz has a form for the post.
	 * @param bool $wp_loaded  Whether the class for WordPress comments is loaded.
	 * @param bool $wp_active  Whether WordPress comments are protected.
	 * @param bool $is_wpdiscuz Whether the widget belongs to wpDiscuz.
	 *
	 * @dataProvider dp_test_theme_form
	 */
	public function test_theme_form( bool $has_form, bool $wp_loaded, bool $wp_active, bool $is_wpdiscuz ): void {
		$post_id = $this->factory()->post->create();
		$forms   = Mockery::mock();

		$forms->shouldReceive( 'getPostFormID' )->with( $post_id )->andReturn( $has_form ? 10 : 0 );

		$this->wp_discuz->wpdiscuzForm = $forms;

		$this->prepare_verify_request( 'some response' );
		hcaptcha()->settings()->set( 'wpdiscuz_status', [ 'comment_form' ] );
		hcaptcha()->settings()->set( 'wp_status', $wp_active ? [ 'comment' ] : [] );

		// The class for WordPress comments is also loaded by other integrations, only to sign the form.
		$classes = $this->get_protected_property( hcaptcha(), 'loaded_classes' );
		unset( $classes[ WPComment::class ] );

		if ( $wp_loaded ) {
			$classes[ WPComment::class ] = new WPComment();
		}

		$this->set_protected_property( hcaptcha(), 'loaded_classes', $classes );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );

		$subject = new Comment();

		self::assertSame( 9, has_filter( 'comment_form_submit_field', [ $subject, 'add_core_captcha' ] ) );

		ob_start();
		comment_form( [], $post_id );
		$form      = ob_get_clean();
		$widget_id = HCaptcha::widget_id_value(
			[
				'source'  => [ 'wpdiscuz/class.WpdiscuzCore.php' ],
				'form_id' => $post_id,
			]
		);

		self::assertSame( (int) ( $is_wpdiscuz || $wp_active ), substr_count( $form, 'name="hcaptcha-widget-id"' ) );
		self::assertSame( (int) ( $is_wpdiscuz || $wp_active ), substr_count( $form, '<h-captcha' ) );
		self::assertSame( (int) $is_wpdiscuz, substr_count( $form, $widget_id ) );

		if ( ! $is_wpdiscuz ) {
			return;
		}

		// Send the form.
		$_SERVER['SCRIPT_FILENAME'] = ABSPATH . 'wp-comments-post.php';

		preg_match_all( '/<input[^>]+?name="(hcaptcha-widget-id|hcaptcha-signature[^"]*)"[^>]+?value="([^"]*)"/s', $form, $fields );

		foreach ( $fields[1] as $key => $name ) {
			$_POST[ $name ] = $fields[2][ $key ];
		}

		$comment = [
			'comment_post_ID'      => $post_id,
			'comment_author'       => 'Author',
			'comment_author_email' => 'author@example.com',
			'comment_author_url'   => '',
			'comment_content'      => 'Some comment',
			'comment_type'         => 'comment',
			'user_id'              => 0,
		];

		$comment_id = wp_new_comment( $comment, true );

		self::assertIsInt( $comment_id );

		// Without a response, the visitor gets an error page with a way back.
		unset( $_POST['h-captcha-response'], $_POST['g-recaptcha-response'] );
		hcaptcha()->has_result = false;
		$die_args              = [];

		add_filter(
			'wp_die_handler',
			static function () use ( &$die_args ) {
				return static function ( ...$args ) use ( &$die_args ) {
					$die_args = $args;
				};
			}
		);

		$subject->verify( $comment );

		self::assertSame( [ 'Please complete the hCaptcha.', '' ], array_slice( $die_args, 0, 2 ) );
		self::assertSame( 400, $die_args[2]['response'] );
		self::assertTrue( $die_args[2]['back_link'] );
	}

	/**
	 * Data provider for test_theme_form().
	 *
	 * @return array
	 */
	public function dp_test_theme_form(): array {
		return [
			'wpDiscuz has a form'                  => [ true, false, false, true ],
			'other post'                           => [ false, false, false, false ],
			'WordPress comments are protected'     => [ true, true, true, false ],
			'WordPress comments are signed only'   => [ true, true, false, true ],
			'other post, comments are signed only' => [ false, true, false, false ],
		];
	}

	/**
	 * Comments sent via REST to posts with a wpDiscuz form require its proof.
	 */
	public function test_rest_comment(): void {
		$forms = Mockery::mock();
		$forms->shouldReceive( 'getPostFormID' )->with( 5 )->andReturn( 10 );
		$forms->shouldReceive( 'getPostFormID' )->with( 6 )->andReturn( 0 );
		$this->wp_discuz->wpdiscuzForm = $forms;

		new Comment();
		wp_set_current_user( $this->factory()->user->create() );

		self::assertSame( [ 'comment_post_ID' => 6 ], $this->preprocess_rest_comment( 6 ) );
		self::assertSame( [], $this->preprocess_rest_comment( null ) );

		$error = $this->preprocess_rest_comment( 5 );

		self::assertWPError( $error );
		self::assertSame( 'invalid_hcaptcha', $error->get_error_code() );
		self::assertSame( 400, $error->get_error_data()['status'] );

		$this->prepare_verify_post( 'hcaptcha_nonce', 'hcaptcha_action' );
		$this->prepare_comment_identity();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$form  = $_POST;
		$_POST = [];

		self::assertSame( [ 'comment_post_ID' => 5 ], $this->preprocess_rest_comment( 5, $form ) );

		// Moderators can reply from applications.
		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'editor' ] ) );
		hcaptcha()->has_result = false;

		self::assertSame( [ 'comment_post_ID' => 5 ], $this->preprocess_rest_comment( 5 ) );
	}

	/**
	 * Older versions of wpDiscuz give the form of a post in another way.
	 */
	public function test_rest_comment_with_old_wpdiscuz(): void {
		// phpcs:disable WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid, Squiz.Commenting
		$this->wp_discuz->wpdiscuzForm = new class() {
			private int $form_id = 0;

			public function getForm( $post_id ): self {
				$this->form_id = 5 === $post_id ? 10 : 0;

				return $this;
			}

			public function getFormID(): int {
				return $this->form_id;
			}
		};
		// phpcs:enable WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid, Squiz.Commenting

		new Comment();

		self::assertWPError( $this->preprocess_rest_comment( 5 ) );
		self::assertSame( [ 'comment_post_ID' => 6 ], $this->preprocess_rest_comment( 6 ) );
	}

	/**
	 * Preprocess a comment as the WordPress REST API does.
	 *
	 * @param int|null $post_id Post ID.
	 * @param array    $form    Form fields.
	 *
	 * @return array|WP_Error
	 */
	private function preprocess_rest_comment( ?int $post_id, array $form = [] ) {
		$request = new WP_REST_Request( 'POST', '/wp/v2/comments' );

		$request->set_body_params( $form );

		return apply_filters( 'rest_preprocess_comment', $post_id ? [ 'comment_post_ID' => $post_id ] : [], $request );
	}
}
