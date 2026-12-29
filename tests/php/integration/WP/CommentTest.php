<?php
/**
 * CommentFormTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpLanguageLevelInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\WP;

use HCaptcha\Blocksy\ProductReview;
use HCaptcha\Divi\Comment as DiviComment;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use HCaptcha\WP\Comment;
use Mockery;
use ReflectionException;
use tad\FunctionMocker\FunctionMocker;
use WP_Comment;
use WP_Error;
use WP_REST_Request;

/**
 * Test the comment form.
 *
 * @group wp-comment
 * @group wp
 */
class CommentTest extends HCaptchaWPTestCase {
	/** The policy must see the address WordPress stores after unslashing comment input. */
	public function test_policy_comment_email_normalization(): void {
		$post_id = self::factory()->post->create();
		$comment = [
			'comment_post_ID'      => $post_id,
			'comment_author'       => 'Reader',
			'comment_author_email' => wp_slash( "o'hara@disposable.test" ),
			'comment_author_url'   => '',
			'comment_content'      => 'Hello',
			'comment_author_IP'    => '127.0.0.1',
			'comment_agent'        => '',
		];
		$subject = new Comment();
		$entry   = $this->set_method_accessibility( $subject, 'get_entry' )->invoke( $subject, $comment );
		self::assertSame( [ "o'hara@disposable.test" ], \HCaptcha\Helpers\EntryData::get_emails( $entry ) );
	}


	/**
	 * Classes loaded before the test.
	 *
	 * @var array
	 */
	private array $loaded_classes = [];

	/**
	 * Set up the test.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->loaded_classes = $this->get_protected_property( hcaptcha(), 'loaded_classes' );
	}

	/**
	 * Tear down the test.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function tearDown(): void {
		$this->set_protected_property( hcaptcha(), 'loaded_classes', $this->loaded_classes );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		unset( $GLOBALS['current_screen'], $GLOBALS['et_pb_comments_print'], $_GET['rest_route'] );

		parent::tearDown();
	}

	/**
	 * Test constructor and init_hooks().
	 *
	 * @param bool $active Active flag.
	 *
	 * @dataProvider dp_test_constructor_and_init_hooks
	 */
	public function test_constructor_and_init_hooks( bool $active ): void {
		if ( $active ) {
			update_option( 'hcaptcha_settings', [ 'wp_status' => 'comment' ] );
		}

		hcaptcha()->init_hooks();

		$subject = new Comment();

		self::assertSame( 10, has_filter( 'comment_form_submit_field', [ $subject, 'add_captcha' ] ) );
		self::assertSame( -PHP_INT_MAX, has_filter( 'preprocess_comment', [ $subject, 'verify' ] ) );
		self::assertSame( 20, has_filter( 'pre_comment_approved', [ $subject, 'pre_comment_approved' ] ) );
		self::assertSame( 10, has_filter( 'rest_preprocess_comment', [ $subject, 'verify_rest_comment' ] ) );
		$blocksy = new ProductReview();
		self::assertSame( 10, has_filter( 'rest_preprocess_comment', [ $blocksy, 'verify_rest_comment' ] ) );
	}

	/**
	 * REST comments require a challenge bound to the target post.
	 *
	 * @return void
	 */
	public function test_rest_comment_requires_post_bound_captcha(): void {
		new Comment();
		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'subscriber' ] ) );

		$first_post  = $this->factory()->post->create( [ 'comment_status' => 'open' ] );
		$second_post = $this->factory()->post->create( [ 'comment_status' => 'open' ] );
		$request     = new WP_REST_Request( 'POST', '/wp/v2/comments' );

		$request->set_body_params(
			[
				'post'    => $second_post,
				'content' => 'REST comment without hCaptcha.',
			]
		);

		$response = rest_get_server()->dispatch( $request );

		self::assertSame( 400, $response->get_status(), wp_json_encode( $response->get_data() ) );
		self::assertSame( 'invalid_hcaptcha', $response->get_data()['code'] );

		$this->prepare_verify_post( 'hcaptcha_comment_nonce', 'hcaptcha_comment' );
		$request->set_body_params(
			[
				'post'                   => $second_post,
				'content'                => 'REST comment with a wrong post hCaptcha.',
				'hcaptcha_comment_nonce' => wp_create_nonce( 'hcaptcha_comment' ),
				'h-captcha-response'     => 'some response',
				'hcaptcha-widget-id'     => HCaptcha::widget_id_value(
					[
						'source'  => [ 'WordPress' ],
						'form_id' => $first_post,
					]
				),
			]
		);

		$response = rest_get_server()->dispatch( $request );

		self::assertSame( 400, $response->get_status(), wp_json_encode( $response->get_data() ) );
		self::assertSame( 'invalid_hcaptcha', $response->get_data()['code'] );

		$request->set_body_params(
			[
				'post'    => $second_post,
				'content' => 'REST comment without proof from this request.',
			]
		);
		$response = rest_get_server()->dispatch( $request );

		self::assertSame( 400, $response->get_status() );
		self::assertSame( 'invalid_hcaptcha', $response->get_data()['code'] );
	}

	/**
	 * Native REST note creation and unrelated REST routes are left alone.
	 *
	 * @return void
	 */
	public function test_rest_comment_verifier_skips_other_rest_workflows(): void {
		$subject = new Comment();
		$comment = [ 'comment_post_ID' => 0 ];
		$request = new WP_REST_Request( 'POST', '/wp/v2/comments' );
		$request->set_param( 'type', 'note' );

		self::assertSame( $comment, $subject->verify_rest_comment( $comment, $request ) );

		$request = new WP_REST_Request( 'POST', '/activitypub/1.0/inbox' );

		self::assertSame( $comment, $subject->verify_rest_comment( $comment, $request ) );
	}

	/**
	 * Every path that WordPress matches to the comments route is verified.
	 *
	 * @return void
	 */
	public function test_rest_comment_verifier_matches_route_like_wordpress(): void {
		$subject = new Comment();
		$post_id = $this->factory()->post->create( [ 'comment_status' => 'open' ] );

		foreach ( [ '/wp/v2/Comments', "/wp/v2/comments\n" ] as $route ) {
			$result = $subject->verify_rest_comment( [ 'comment_post_ID' => $post_id ], new WP_REST_Request( 'POST', $route ) );

			self::assertInstanceOf( WP_Error::class, $result, $route );
			self::assertSame( 'invalid_hcaptcha', $result->get_error_code(), $route );
		}

		self::assertSame( [], $subject->verify_rest_comment( [], new WP_REST_Request( 'POST', '/wp/v2/comments/5' ) ) );
	}

	/**
	 * A matching REST challenge permits comment creation from JSON input.
	 *
	 * @return void
	 */
	public function test_rest_comment_accepts_matching_json_captcha(): void {
		new Comment();
		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$post_id = $this->factory()->post->create( [ 'comment_status' => 'open' ] );

		$this->prepare_verify_post( 'hcaptcha_comment_nonce', 'hcaptcha_comment' );

		$request = new WP_REST_Request( 'POST', '/wp/v2/comments' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				[
					'post'                   => $post_id,
					'content'                => 'REST comment with hCaptcha.',
					'hcaptcha_comment_nonce' => wp_create_nonce( 'hcaptcha_comment' ),
					'h-captcha-response'     => 'some response',
					'hcap_hp_test'           => '',
					'hcap_hp_sig'            => wp_create_nonce( 'hcap_hp_test' ),
					'hcap_fst_token'         => 'test_token',
					'hcaptcha-widget-id'     => HCaptcha::widget_id_value(
						[
							'source'  => [ 'WordPress' ],
							'form_id' => $post_id,
						]
					),
				]
			)
		);

		$response = rest_get_server()->dispatch( $request );

		self::assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
		self::assertSame( $post_id, (int) get_comment( $response->get_data()['id'] )->comment_post_ID );
	}

	/**
	 * Data provider for test_constructor_and_init_hooks().
	 *
	 * @return array
	 */
	public function dp_test_constructor_and_init_hooks(): array {
		return [
			[ true ],
			[ false ],
		];
	}

	/**
	 * Test get_signature().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 */
	public function test_get_signature(): void {
		$subject         = new Comment();
		$form_id         = 123;
		$hcaptcha_shown  = true;
		$expected_output = 'some-signature-output';

		$this->set_protected_property( $subject, 'form_id', $form_id );
		$this->set_protected_property( $subject, 'hcaptcha_shown', $hcaptcha_shown );

		FunctionMocker::replace(
			'\\HCaptcha\\Helpers\\HCaptcha::get_signature',
			static function ( string $class_name, $fid, bool $shown ) use ( $form_id, $hcaptcha_shown, $expected_output ) {
				// Ensure CommentBase delegates correctly.
				self::assertSame( Comment::class, $class_name );
				self::assertSame( $form_id, $fid );
				self::assertSame( $hcaptcha_shown, $shown );

				return $expected_output;
			}
		);

		self::assertSame( $expected_output, $subject->get_signature() );
	}

	/**
	 * Test display_signature().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 */
	public function test_display_signature(): void {
		$subject        = new Comment();
		$form_id        = 456;
		$hcaptcha_shown = false;
		$echo_output    = 'display-signature-output';

		$this->set_protected_property( $subject, 'form_id', $form_id );
		$this->set_protected_property( $subject, 'hcaptcha_shown', $hcaptcha_shown );

		FunctionMocker::replace(
			'\\HCaptcha\\Helpers\\HCaptcha::display_signature',
			static function ( string $class_name, $fid, bool $shown ) use ( $form_id, $hcaptcha_shown, $echo_output ) {
				// Ensure CommentBase delegates correctly and echo a known string.
				self::assertSame( Comment::class, $class_name );
				self::assertSame( $form_id, $fid );
				self::assertSame( $hcaptcha_shown, $shown );

				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo $echo_output;
			}
		);

		ob_start();
		$subject->display_signature();
		self::assertSame( $echo_output, ob_get_clean() );

		// WordPress passes an empty string to an action without arguments.
		ob_start();
		$subject->display_signature( '' );
		self::assertSame( $echo_output, ob_get_clean() );
	}

	/**
	 * Test add_captcha().
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_add_captcha(): void {
		$form_id      = 1;
		$submit_field =
			'<p class="form-submit"><input name="submit" type="submit" id="submit" class="submit et_pb_button" value="Submit Comment" />' .
			"<input type='hidden' name='comment_post_ID' value='$form_id' id='comment_post_ID' />" .
			"<input type='hidden' name='comment_parent' id='comment_parent' value='0' />" .
			'</p>';

		$expected =
			$this->get_hcap_form(
				[
					'action' => 'hcaptcha_comment',
					'name'   => 'hcaptcha_comment_nonce',
					'sign'   => 'comment',
					'id'     => [
						'source'  => [ 'WordPress' ],
						'form_id' => $form_id,
					],
				]
			) .
			$submit_field;

		$subject = Mockery::mock( Comment::class )->makePartial();
		$this->set_protected_property( $subject, 'active', true );

		// Test when hCaptcha plugin is active.
		self::assertSame( $expected, $subject->add_captcha( $submit_field, [] ) );
	}

	/**
	 * AJAX submission uses the comment integration's own verification.
	 */
	public function test_add_captcha_with_ajax_submission(): void {
		update_option(
			'hcaptcha_settings',
			[
				'wp_status'  => 'comment',
				'ajax_forms' => [ 'on' ],
			]
		);

		hcaptcha()->init_hooks();

		$submit_field = '<input type="submit" value="Submit Comment" />' .
			"<input type='hidden' name='comment_post_ID' value='42' id='comment_post_ID' />";
		$output       = ( new Comment() )->add_captcha( $submit_field, [] );

		self::assertStringContainsString( 'data-ajax="true"', $output );
		self::assertStringContainsString( 'data-auto="false"', $output );
	}
	/**
	 * Test add_captcha() with built-in form interaction.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_add_captcha_with_form_interaction(): void {
		$form_id      = 1;
		$submit_field =
			'<p class="form-submit"><input name="submit" type="submit" id="submit" class="submit" value="Submit Comment" />' .
			"<input type='hidden' name='comment_post_ID' value='$form_id' id='comment_post_ID' />" .
			"<input type='hidden' name='comment_parent' id='comment_parent' value='0' />" .
			'</p>';

		add_filter( 'hcap_delay_api_event', '__return_true' );

		try {
			$subject = Mockery::mock( Comment::class )->makePartial();
			$this->set_protected_property( $subject, 'active', true );

			$output = $subject->add_captcha( $submit_field, [] );

			self::assertStringContainsString(
				'class="h-captcha hcaptcha-api-delayed"',
				$output
			);
		} finally {
			remove_filter( 'hcap_delay_api_event', '__return_true' );
		}
	}


	/**
	 * Test add_captcha() when not active.
	 *
	 * The form gets only the signatures, which tell every comment integration that there is no widget.
	 */
	public function test_add_captcha_when_NOT_active(): void {
		$form_id      = 1;
		$submit_field =
			'<p class="form-submit"><input name="submit" type="submit" id="submit" class="submit et_pb_button" value="Submit Comment" />' .
			"<input type='hidden' name='comment_post_ID' value='$form_id' id='comment_post_ID' />" .
			"<input type='hidden' name='comment_parent' id='comment_parent' value='0' />" .
			'</p>';
		$expected     =
			HCaptcha::get_signature( ProductReview::class, $form_id, false ) .
			HCaptcha::get_signature( Comment::class, $form_id, false ) .
			$submit_field;

		new ProductReview();

		self::assertSame( $expected, ( new Comment() )->add_captcha( $submit_field, [] ) );
		self::assertFalse( hcaptcha()->form_shown );
	}

	/**
	 * Other comment forms work without hCaptcha when only Divi comments are protected.
	 *
	 * @param string $post_type    Post type.
	 * @param bool   $with_reviews Whether product reviews are protected.
	 * @param bool   $after_module Whether the form follows the Comments module of Divi on the page.
	 *
	 * @throws ReflectionException ReflectionException.
	 *
	 * @dataProvider dp_test_form_without_widget
	 */
	public function test_form_without_widget( string $post_type, bool $with_reviews, bool $after_module ): void {
		$this->load_comment_classes( array_merge( [ DiviComment::class, Comment::class ], $with_reviews ? [ ProductReview::class ] : [] ) );

		if ( $after_module ) {
			$GLOBALS['et_pb_comments_print'] = false; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		}

		$form = $this->get_comment_form( $post_type, $after_module );

		self::assertInstanceOf( WP_Comment::class, $this->send_comment_form( $form ) );
		self::assertStringNotContainsString( '<h-captcha', $form );
		self::assertStringNotContainsString( 'name="hcaptcha-widget-id"', $form );
	}

	/**
	 * Data provider for test_form_without_widget().
	 *
	 * @return array
	 */
	public function dp_test_form_without_widget(): array {
		return [
			'post'                                => [ 'post', false, false ],
			'post, product reviews are protected' => [ 'post', true, false ],
			'product'                             => [ 'product', false, false ],
			'product, form after the Divi module' => [ 'product', false, true ],
		];
	}

	/**
	 * The form of the Divi Comments module requires hCaptcha. Its widget comes from the Divi integration, when it is on.
	 *
	 * @param bool $wp_active   Whether WordPress comments are protected.
	 * @param bool $divi_active Whether Divi comments are protected.
	 *
	 * @throws ReflectionException ReflectionException.
	 *
	 * @dataProvider dp_test_divi_form
	 */
	public function test_divi_form( bool $wp_active, bool $divi_active ): void {
		hcaptcha()->settings()->set( 'wp_status', $wp_active ? [ 'comment' ] : [] );
		$this->load_comment_classes( $divi_active ? [ DiviComment::class, Comment::class ] : [ Comment::class ] );

		$form = $this->get_comment_form( 'post', true );

		self::assertSame( $divi_active ? 0 : 1, substr_count( $form, '<h-captcha' ) );
		self::assertWPError( $this->send_comment_form( $form ) );
		self::assertInstanceOf( WP_Comment::class, $this->send_comment_form( $form, true ) );
	}

	/**
	 * Data provider for test_divi_form().
	 *
	 * @return array
	 */
	public function dp_test_divi_form(): array {
		return [
			'only Divi comments are protected'      => [ false, true ],
			'only WordPress comments are protected' => [ true, false ],
			'both are protected'                    => [ true, true ],
		];
	}

	/**
	 * Load classes of comment integrations.
	 *
	 * @param string[] $classes Class names.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	private function load_comment_classes( array $classes ): void {
		$loaded_classes = array_diff_key( $this->loaded_classes, array_flip( [ DiviComment::class, Comment::class, ProductReview::class ] ) );

		foreach ( $classes as $class ) {
			$loaded_classes[ $class ] = new $class();
		}

		$this->set_protected_property( hcaptcha(), 'loaded_classes', $loaded_classes );
	}

	/**
	 * Get the comment form of a new post.
	 *
	 * @param string $post_type Post type.
	 * @param bool   $is_divi   Whether the form has the submit button of Divi.
	 *
	 * @return string
	 */
	private function get_comment_form( string $post_type, bool $is_divi = false ): string {
		$post_id = self::factory()->post->create(
			[
				'post_type'      => $post_type,
				'comment_status' => 'open',
			]
		);

		ob_start();
		comment_form( $is_divi ? [ 'id_submit' => 'et_pb_submit' ] : [], $post_id );

		return (string) ob_get_clean();
	}

	/**
	 * Send the comment form, as the page does.
	 *
	 * @param string $form   Comment form.
	 * @param bool   $solved Whether the visitor has solved hCaptcha.
	 *
	 * @return WP_Comment|WP_Error
	 */
	private function send_comment_form( string $form, bool $solved = false ) {
		preg_match_all( '/<input[^>]+?name=["\']([^"\']+)["\'][^>]+?value=["\']([^"\']*)["\']/', $form, $fields );

		$data  = array_merge(
			array_combine( $fields[1], $fields[2] ),
			[
				'author'  => 'Author',
				'email'   => 'author@example.com',
				'comment' => wp_generate_password(),
			]
		);
		$_POST = $data;

		hcaptcha()->has_result = false;

		if ( $solved ) {
			$this->prepare_verify_request( 'some response' );
		}

		// Notifications look up the domain of the visitor.
		add_filter( 'notify_moderator', '__return_false' );
		add_filter( 'notify_post_author', '__return_false' );

		return wp_handle_comment_submission( $data );
	}

	/**
	 * Test verify().
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_verify(): void {
		$comment_data = [
			'comment_post_ID'      => 5,
			'comment_author'       => 'Some author',
			'comment_author_email' => 'author@some.com',
			'comment_author_url'   => 'https://some.com/author',
			'comment_content'      => 'https://some.com/author',
			'comment_author_IP'    => '7.7.7.7',
			'comment_agent'        => 'some agent',
		];

		$this->prepare_verify_post_html( 'hcaptcha_comment_nonce', 'hcaptcha_comment' );
		$this->prepare_widget_id( (int) $comment_data['comment_post_ID'] );

		$checked_form_id = null;

		FunctionMocker::replace(
			'\HCaptcha\Helpers\HCaptcha::check_signature',
			static function ( $class_name, $form_id ) use ( &$checked_form_id ) {
				$checked_form_id = $form_id;

				return null;
			}
		);

		$subject = new Comment();

		self::assertSame( $comment_data, $subject->verify( $comment_data ) );
		self::assertSame( $comment_data['comment_post_ID'], $checked_form_id );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::assertFalse( isset( $_POST['h-captcha-response'], $_POST['g-recaptcha-response'] ) );
		self::assertNull( $this->get_protected_property( $subject, 'result' ) );
	}

	/**
	 * Test verify() in admin.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_verify_in_admin(): void {
		$comment_data = [ 'some comment data' ];

		set_current_screen( 'edit-post' );

		$subject = new Comment();

		self::assertSame( $comment_data, $subject->verify( $comment_data ) );
		self::assertNull( $this->get_protected_property( $subject, 'result' ) );
	}

	/**
	 * A query-derived AJAX flag must not exempt the core comment handler.
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_verify_native_comment_script_with_ajax_flag(): void {
		$comment_data = [ 'comment_post_ID' => 5 ];
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preserve the test server's filesystem path.
		$old_script = $_SERVER['SCRIPT_FILENAME'] ?? null;
		$calls      = 0;

		add_filter( 'wp_doing_ajax', '__return_true' );
		FunctionMocker::replace(
			'\\HCaptcha\\Helpers\\HCaptcha::check_signature',
			static function () use ( &$calls ): bool {
				++$calls;

				return false;
			}
		);

		try {
			$_SERVER['SCRIPT_FILENAME'] = ABSPATH . 'wp-comments-post.php';
			$native                     = new Comment();
			self::assertSame( $comment_data, $native->verify( $comment_data ) );
			self::assertSame( hcap_get_error_messages()['bad-signature'], $this->get_protected_property( $native, 'result' ) );
			self::assertSame( 1, $calls );

			$_SERVER['SCRIPT_FILENAME'] = ABSPATH . 'wp-admin/admin-ajax.php';
			$ajax                       = new Comment();
			self::assertSame( $comment_data, $ajax->verify( $comment_data ) );
			self::assertNull( $this->get_protected_property( $ajax, 'result' ) );
			self::assertSame( 1, $calls );
		} finally {
			remove_filter( 'wp_doing_ajax', '__return_true' );
			if ( null === $old_script ) {
				unset( $_SERVER['SCRIPT_FILENAME'] );
			} else {
				$_SERVER['SCRIPT_FILENAME'] = $old_script;
			}
		}
	}

	/**
	 * Test verify() in REST.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_verify_in_rest(): void {
		$comment_data = [ 'some comment data' ];

		$_SERVER['REQUEST_URI'] = '/wp-json/activitypub/1.0/inbox';

		add_filter(
			'rest_url',
			static function () {
				return '/wp-json/activitypub/';
			}
		);

		$subject = new Comment();

		self::assertSame( $comment_data, $subject->verify( $comment_data ) );
		self::assertNull( $this->get_protected_property( $subject, 'result' ) );
	}

	/**
	 * Test verify() not verified.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_verify_not_verified(): void {
		$comment_data = [
			'comment_post_ID'      => 5,
			'comment_author'       => 'Some author',
			'comment_author_email' => 'author@some.com',
			'comment_author_url'   => 'https://some.com/author',
			'comment_content'      => 'https://some.com/author',
			'comment_author_IP'    => '7.7.7.7',
			'comment_agent'        => 'some agent',
		];
		$expected     = 'The hCaptcha is invalid.';

		$this->prepare_verify_post_html( 'hcaptcha_comment_nonce', 'hcaptcha_comment', false );
		$this->prepare_widget_id( (int) $comment_data['comment_post_ID'] );

		FunctionMocker::replace( '\HCaptcha\Helpers\HCaptcha::check_signature' );

		$subject = new Comment();

		self::assertSame( $comment_data, $subject->verify( $comment_data ) );
		self::assertSame( $expected, $this->get_protected_property( $subject, 'result' ) );
	}

	/**
	 * Test verify() when widget id is bad.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_verify_bad_widget_id(): void {
		$comment_data = [
			'comment_post_ID'      => 5,
			'comment_author'       => 'Some author',
			'comment_author_email' => 'author@some.com',
			'comment_author_url'   => 'https://some.com/author',
			'comment_content'      => 'https://some.com/author',
			'comment_author_IP'    => '7.7.7.7',
			'comment_agent'        => 'some agent',
		];
		$expected     = 'Bad hCaptcha signature!';

		$this->prepare_verify_post_html( 'hcaptcha_comment_nonce', 'hcaptcha_comment' );
		$this->prepare_widget_id(
			(int) $comment_data['comment_post_ID'],
			[
				'source'  => [ 'woocommerce/woocommerce.php' ],
				'form_id' => (int) $comment_data['comment_post_ID'],
			]
		);

		FunctionMocker::replace( '\HCaptcha\Helpers\HCaptcha::check_signature' );

		$subject = new Comment();

		self::assertSame( $comment_data, $subject->verify( $comment_data ) );
		self::assertSame( $expected, $this->get_protected_property( $subject, 'result' ) );
	}

	/**
	 * Test verify() when the signature is valid (HCaptcha::check_signature returns true).
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_verify_signature_valid_returns_early(): void {
		$comment_data = [
			'comment_post_ID'      => 5,
			'comment_author'       => 'Some author',
			'comment_author_email' => 'author@some.com',
			'comment_author_url'   => 'https://some.com/author',
			'comment_content'      => 'https://some.com/author',
			'comment_author_IP'    => '7.7.7.7',
			'comment_agent'        => 'some agent',
		];

		// Prepare POST so that captcha fields exist; they should remain after early return.
		$this->prepare_verify_post_html( 'hcaptcha_comment_nonce', 'hcaptcha_comment' );

		FunctionMocker::replace(
			'\\HCaptcha\\Helpers\\HCaptcha::check_signature',
			static function () {
				return true;
			}
		);

		$subject = new Comment();

		self::assertSame( $comment_data, $subject->verify( $comment_data ) );

		// Since we returned early, POST captcha fields must still be present.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::assertTrue( isset( $_POST['h-captcha-response'] ) || isset( $_POST['g-recaptcha-response'] ) );
		self::assertTrue( $this->get_protected_property( $subject, 'result' ) );
	}

	/**
	 * Test verify() when the signature is invalid (HCaptcha::check_signature returns false).
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_verify_signature_invalid_sets_bad_signature(): void {
		$comment_data = [
			'comment_post_ID'      => 5,
			'comment_author'       => 'Some author',
			'comment_author_email' => 'author@some.com',
			'comment_author_url'   => 'https://some.com/author',
			'comment_content'      => 'https://some.com/author',
			'comment_author_IP'    => '7.7.7.7',
			'comment_agent'        => 'some agent',
		];
		$expected     = hcap_get_error_messages()['bad-signature'];

		// Prepare POST so that captcha fields exist; they should remain after early return.
		$this->prepare_verify_post_html( 'hcaptcha_comment_nonce', 'hcaptcha_comment' );

		FunctionMocker::replace(
			'\\HCaptcha\\Helpers\\HCaptcha::check_signature',
			static function () {
				return false;
			}
		);

		$subject = new Comment();

		self::assertSame( $comment_data, $subject->verify( $comment_data ) );
		self::assertSame( $expected, $this->get_protected_property( $subject, 'result' ) );

		// Since we returned early, POST captcha fields must still be present.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::assertTrue( isset( $_POST['h-captcha-response'] ) || isset( $_POST['g-recaptcha-response'] ) );
	}

	/**
	 * Test pre_comment_approved().
	 *
	 * @return void
	 */
	public function test_pre_comment_approved(): void {
		$approved     = 1;
		$comment_data = [ 'some comment data' ];

		$subject = new Comment();

		self::assertSame( $approved, $subject->pre_comment_approved( $approved, $comment_data ) );
	}

	/**
	 * Test pre_comment_approved() when not verified.
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_pre_comment_approved_when_not_verified(): void {
		$approved      = 1;
		$comment_data  = [ 'some comment data' ];
		$error_message = '<strong>hCaptcha error:</strong> The hCaptcha is invalid.';
		$expected      = new WP_Error();

		$expected->add( 'invalid_hcaptcha', $error_message, 400 );

		$subject = new Comment();

		$this->set_protected_property( $subject, 'result', $error_message );

		self::assertEquals( $expected, $subject->pre_comment_approved( $approved, $comment_data ) );
	}

	/**
	 * Prepare widget id.
	 *
	 * @param int   $form_id Form id.
	 * @param array $id      The hCaptcha widget id.
	 */
	private function prepare_widget_id( int $form_id, array $id = [] ): void {
		$id = $id ?: [
			'source'  => [ 'WordPress' ],
			'form_id' => $form_id,
		];

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $id );
	}

	/** A signed handoff cannot outlive the review verifier or its approval hook. */
	public function test_review_delegation_requires_active_owner(): void {
		$id      = self::factory()->post->create( [ 'post_type' => 'product' ] );
		$data    = [
			'comment_post_ID'      => $id,
			'comment_author'       => 'Reviewer',
			'comment_author_email' => 'reviewer@example.org',
			'comment_author_url'   => '',
			'comment_content'      => 'Review',
			'comment_agent'        => '',
		];
		$review  = new ProductReview();
		$subject = new Comment();
		$this->set_protected_property( $subject, 'active', true );
		$loaded = $this->get_protected_property( hcaptcha(), 'loaded_classes' );

		try {
			$this->set_protected_property( hcaptcha(), 'loaded_classes', [ ProductReview::class => $review ] + $loaded );

			foreach ( [ Comment::class, ProductReview::class ] as $class ) {
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				$name           = HCaptcha::HCAPTCHA_SIGNATURE . '-' . base64_encode( $class );
				$_POST[ $name ] = $this->get_encoded_signature( $class, HCaptcha::get_class_source( $class ), $id, ProductReview::class === $class );
			}

			$subject->verify( $data );
			self::assertTrue( $subject->pre_comment_approved( true, $data ) );

			// The review verifier skips AJAX requests.
			add_filter( 'wp_doing_ajax', '__return_true' );
			$subject->verify_submission( $data );
			self::assertWPError( $subject->pre_comment_approved( true, $data ) );
			remove_filter( 'wp_doing_ajax', '__return_true' );

			remove_filter( 'preprocess_comment', [ $review, 'verify' ], - PHP_INT_MAX );
			$subject->verify( $data );
			self::assertWPError( $subject->pre_comment_approved( true, $data ) );

			$this->set_protected_property( hcaptcha(), 'loaded_classes', array_diff_key( $loaded, [ ProductReview::class => true ] ) );
			$subject->verify( $data );
			self::assertWPError( $subject->pre_comment_approved( true, $data ) );
		} finally {
			$this->set_protected_property( hcaptcha(), 'loaded_classes', $loaded );
		}
	}
}
