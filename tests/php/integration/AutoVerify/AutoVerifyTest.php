<?php
/**
 * AutoVerifyTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpLanguageLevelInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\AutoVerify;

use HCaptcha\AutoVerify\AutoVerify;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use Mockery;
use ReflectionException;
use WP_Query;

/**
 * Test AutoVerify class.
 *
 * @group auto-verify
 */
class AutoVerifyTest extends HCaptchaWPTestCase {

	/**
	 * Tear down the test.
	 */
	public function tearDown(): void {
		unset(
			$_SERVER['REQUEST_METHOD'],
			$_GET['pagename'],
			$_GET['p'],
			$_GET['page_id'],
			$_GET['rest_route'],
			$_GET['name'],
			$_GET['post_type'],
			$_GET['attachment_id'],
			$_GET['subpost_id'],
			$GLOBALS['current_screen']
		);
		delete_transient( AutoVerify::TRANSIENT );
		wp_dequeue_script( AutoVerify::HANDLE );
		wp_deregister_script( AutoVerify::HANDLE );

		parent::tearDown();
	}

	/**
	 * Test init() and init_hooks().
	 */
	public function test_init_and_init_hooks(): void {
		$subject = new AutoVerify();
		$subject->init();

		self::assertSame( -PHP_INT_MAX, has_action( 'init', [ $subject, 'verify' ] ) );
		self::assertSame( 10, has_filter( 'hcap_form_args', [ $subject, 'add_default_id' ] ) );
		self::assertSame( PHP_INT_MAX, has_filter( 'the_content', [ $subject, 'content_filter' ] ) );
		self::assertSame(
			PHP_INT_MAX,
			has_filter( 'widget_block_content', [ $subject, 'widget_block_content_filter' ] )
		);
		self::assertSame( 10, has_action( 'hcap_auto_verify_register', [ $subject, 'content_filter' ] ) );
	}

	/**
	 * Uninstall cleanup deletes persisted registrations and the legacy transient.
	 */
	public function test_delete_all_removes_stored_forms(): void {
		$name = 'hcaptcha_auto_verify_form_cleanup_test';
		add_option( $name, [ 'form' => true ], '', 'no' );
		set_transient( AutoVerify::TRANSIENT, [ 'legacy' => true ] );

		AutoVerify::delete_all();

		self::assertFalse( get_option( $name ) );
		self::assertFalse( get_transient( AutoVerify::TRANSIENT ) );
	}

	/**
	 * Auto forms receive a normalized widget ID while ordinary forms retain their arguments.
	 */
	public function test_auto_form_arguments_and_registration(): void {
		$subject = new AutoVerify();
		self::assertSame( [ 'auto' => false ], $subject->add_default_id( [ 'auto' => false ] ) );
		$subject->register_hcaptcha( 'invalid' );

		$args = $subject->add_default_id(
			[
				'auto'     => true,
				'ajax'     => true,
				'honeypot' => 'yes',
			]
		);
		self::assertTrue( $args['id']['honeypot'] );
		self::assertSame( [ AutoVerify::class ], $args['id']['source'] );
		$subject->register_hcaptcha( $args );
		$subject->enqueue_scripts();

		self::assertTrue( wp_script_is( AutoVerify::HANDLE ) );
		self::assertStringContainsString( 'hcaptcha-auto-verify', wp_scripts()->registered[ AutoVerify::HANDLE ]->src );
		self::assertStringContainsString( 'HCaptchaAutoVerifyObject', wp_scripts()->registered[ AutoVerify::HANDLE ]->extra['data'] );
	}

	/**
	 * Empty auto registry does not enqueue a script.
	 */
	public function test_enqueue_scripts_without_ajax_form(): void {
		$subject = new AutoVerify();
		$subject->enqueue_scripts();

		self::assertFalse( wp_script_is( AutoVerify::HANDLE ) );
	}

	/**
	 * Numeric references and sibling registrations retain their expected values.
	 */
	public function test_numeric_reference_and_sibling_registration(): void {
		$subject = new AutoVerify();
		$decode  = $this->set_method_accessibility( $subject, 'decode_numeric_reference' );
		self::assertSame( '©', $decode->invoke( $subject, '&#xA9;' ) );

		$forms  = [ 'action' => [ [ 'id' => 1 ], [ 'id' => 2 ] ] ];
		$remove = $this->set_method_accessibility( $subject, 'remove_registered_form' );
		$args   = [ &$forms, 'action', $forms['action'], 0 ];
		$remove->invokeArgs( $subject, $args );
		self::assertSame( [ [ 'id' => 2 ] ], $forms['action'] );
	}

	/**
	 * Rendered content cannot take over core login, even with a pre-upgrade registration.
	 */
	public function test_content_cannot_own_login(): void {
		$id = $this->factory()->post->create( [ 'post_status' => 'publish' ] );
		$this->go_to( get_permalink( $id ) );
		$subject = new AutoVerify();
		$subject->init();
		$content = str_replace( '<form method="post">', '<form method="post" action="/wp-login.php">', $this->get_test_content() );
		apply_filters( 'the_content', $content );
		self::assertSame( [], $this->get_registered_action_forms( '/wp-login.php' ) );

		$old = [
			'source' => 'post:' . $id,
			'args'   => [ 'auto' => true ],
		];
		update_option( 'hcaptcha_auto_verify_form_' . hash( 'sha256', '/wp-login.php' ), [ $old ] );
		$_SERVER['REQUEST_URI']    = '/wp-login.php';
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = [ 'log' => 'member' ];
		$subject->verify();
		self::assertSame( [ 'log' => 'member' ], $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/** Removing the source form or post retires its previous registration. */
	public function test_registration_follows_source_content(): void {
		$content = $this->get_test_content();
		$id      = $this->factory()->post->create(
			[
				'post_status'  => 'publish',
				'post_content' => $content,
			]
		);
		$this->go_to( get_permalink( $id ) );
		$subject = new AutoVerify();
		$subject->init();
		$key = $this->set_method_accessibility( $subject, 'get_target_key' )->invoke( $subject, get_permalink( $id ) );
		$get = $this->set_method_accessibility( $subject, 'get_registered_form' );
		apply_filters( 'the_content', $content );
		self::assertSame( [], $get->invoke( $subject, $key ) );
		wp_update_post(
			[
				'ID'           => $id,
				'post_content' => 'Removed.',
			]
		);
		self::assertNull( $get->invoke( $subject, $key ) );
		wp_delete_post( $id, true );
		self::assertNull( $get->invoke( $subject, $key ) );
	}

	/**
	 * Test content_filter().
	 */
	public function test_content_filter(): void {
		$request_uri = $this->get_test_request_uri();
		$content     = $this->get_test_content();

		$_SERVER['REQUEST_URI'] = $request_uri;

		$expected = $this->get_test_registered_forms();

		$subject = new AutoVerify();

		$subject->init();

		self::assertFalse( get_transient( $subject::TRANSIENT ) );
		apply_filters( 'the_content', $content );
		$path = array_key_first( $expected );
		self::assertSame( $expected[ $path ], $this->get_registered_action_forms( $path ) );
		self::assertFalse( get_transient( $subject::TRANSIENT ) );
	}

	/**
	 * Browser-equivalent form actions must protect the actual submission endpoint.
	 *
	 * @dataProvider dp_test_html_form_actions_verify_actual_target
	 *
	 * @param string $opening          Form opening tag.
	 * @param string $target           Browser submission path.
	 * @param bool   $valid_submission Whether hCaptcha data is valid.
	 */
	public function test_html_form_actions_verify_actual_target( string $opening, string $target, bool $valid_submission = false ): void {
		$_SERVER['REQUEST_URI'] = '/render/contact/';
		$subject                = new AutoVerify();
		$subject->init();
		$content = str_replace(
			[ '<form method="post">', '</form>' ],
			[ $opening, '</FORM >' ],
			$this->get_test_content()
		);
		do_action( 'hcap_auto_verify_register', do_shortcode( $content ) );
		$forms = $this->get_registered_action_forms( $target );

		self::assertCount( 1, $forms );
		self::assertSame( [], $this->get_registered_action_forms( '/wrong' ) );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = $target;
		$_POST                     = [ 'test_input' => 'value' ];

		if ( $valid_submission ) {
			$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $forms[0]['widget_id'];
			$args                                  = $forms[0]['args'];
			$_POST[ $args['name'] ]                = wp_create_nonce( $args['action'] );
			$this->prepare_verify_request( 'some response' );
		}

		$submitted = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$die_arr   = [];
		add_filter(
			'wp_die_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);
		$subject->verify();

		if ( $valid_submission ) {
			self::assertSame( [], $die_arr );
			self::assertTrue( hcaptcha()->has_result );
			self::assertSame( $submitted, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		} else {
			self::assertSame( 'Bad hCaptcha signature!', $die_arr[0] ?? null );
			self::assertSame( 403, $die_arr[2]['response'] ?? null );
			self::assertSame( [], $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
	}

	/**
	 * Form action syntax and ordinary submission controls.
	 *
	 * @return array
	 * @noinspection HtmlUnknownTarget
	 * @noinspection HtmlUnknownAnchorTarget
	 * @noinspection HtmlUnknownAttribute
	 */
	public function dp_test_html_form_actions_verify_actual_target(): array {
		return [
			'single quotes'         => [ "<form action='/submit/' method='post'>", '/submit' ],
			'unquoted'              => [ '<form action=/submit/ method=post>', '/submit' ],
			'uppercase attribute'   => [ '<form ACTION="/submit/" method=post>', '/submit' ],
			'ASCII whitespace'      => [ "<FORM\naction\t=\f'/submit/' method=post>", '/submit' ],
			'quoted tag end'        => [ '<form title="quoted > action=/wrong" action="/submit/" method=post>', '/submit' ],
			'data action decoy'     => [ '<form data-action="/wrong" action="/submit/" method=post>', '/submit' ],
			'quoted action decoy'   => [ '<form title=\'action="/wrong"\' action="/submit/" method=post>', '/submit' ],
			'first duplicate'       => [ '<form action="/submit/" ACTION="/wrong" method=post>', '/submit' ],
			'first empty duplicate' => [ '<form action="" action="/wrong" method=post>', '/render/contact' ],
			'bare action'           => [ '<form action method=post>', '/render/contact' ],
			'no action'             => [ '<form method=post>', '/render/contact' ],
			'data action only'      => [ '<form data-action="/wrong" method=post>', '/render/contact' ],
			'descendant action'     => [ '<form method=post><input action="/wrong">', '/render/contact' ],
			'entities'              => [ '<form action="&#47;submit&#47;" method=post>', '/submit' ],
			'no semicolon numeric'  => [ '<form action="&#47submit" method=post>', '/submit' ],
			'no semicolon hex'      => [ '<form action="&#x2fsubmit" method=post>', '/submit' ],
			'relative path'         => [ '<form action="submit/" method=post>', '/render/contact/submit' ],
			'dot relative path'     => [ '<form action="./submit/" method=post>', '/render/contact/submit' ],
			'parent relative path'  => [ '<form action="../submit/" method=post>', '/render/submit' ],
			'root dot segments'     => [ '<form action="/render/../submit/" method=post>', '/submit' ],
			'absolute dot segments' => [ '<form action="https://test.test/render/../submit/" method=post>', '/submit' ],
			'empty before parent'   => [ '<form action="/a//../submit" method=post>', '/a/submit' ],
			'encoded slash parent'  => [ '<form action="/a%2Fb/../submit" method=post>', '/submit' ],
			'encoded dot parent'    => [ '<form action="/a/%2e%2e/submit" method=post>', '/submit' ],
			'zero action'           => [ '<form action="0" method=post>', '/render/contact/0' ],
			'schemeless URL'        => [ '<form action="//test.test/submit/" method=post>', '/submit' ],
			'origin only'           => [ '<form action="https://test.test" method=post>', '/' ],
			'schemeless origin'     => [ '<form action="//test.test" method=post>', '/' ],
			'fragment action'       => [ '<form action="#submit" method=post>', '/render/contact' ],
			'valid single quotes'   => [ "<form action='/submit/' method='post'>", '/submit', true ],
			'valid uppercase'       => [ '<FORM ACTION="/submit/" method=post>', '/submit', true ],
		];
	}

	/**
	 * Dot segments in a request must not bypass a registered login-script form.
	 *
	 * @dataProvider dp_test_login_request_dot_segments
	 *
	 * @param string $request_uri Request URI.
	 * @param bool   $is_protected Whether the registered form owns the path.
	 * @param bool   $with_widget_id Whether the request includes the public form widget ID.
	 */
	public function test_login_request_dot_segments( string $request_uri, bool $is_protected = true, bool $with_widget_id = false ): void {
		$old_script_name = array_intersect_key( $_SERVER, [ 'SCRIPT_NAME' => true ] );

		try {
			$_SERVER['REQUEST_URI'] = '/render/contact/';
			$subject                = new AutoVerify();
			$subject->init();
			$content = str_replace(
				'<form method="post">',
				'<form action="/wp-login.php?action=lostpassword" method="post">',
				$this->get_test_content()
			);
			do_action( 'hcap_auto_verify_register', do_shortcode( $content ) );
			$forms = $this->get_registered_action_forms( '/wp-login.php' );
			self::assertCount( 1, $forms );

			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_SERVER['REQUEST_URI']    = $request_uri;
			$_SERVER['SCRIPT_NAME']    = '/wp-login.php';
			$_POST                     = [ 'test_input' => 'value' ];

			if ( $with_widget_id ) {
				$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $forms[0]['widget_id'];
			}

			$die_arr = [];
			add_filter(
				'wp_die_handler',
				static function () use ( &$die_arr ) {
					return static function ( $message, $title, $args ) use ( &$die_arr ) {
						$die_arr = [ $message, $title, $args ];
					};
				}
			);

			$subject->verify();

			if ( $is_protected ) {
				$expected_error = $with_widget_id ? 'Please complete the hCaptcha.' : 'Bad hCaptcha signature!';
				self::assertSame( $expected_error, $die_arr[0] ?? null );
				self::assertSame( 403, $die_arr[2]['response'] ?? null );
				self::assertSame( [], $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			} else {
				self::assertSame( [], $die_arr );
				self::assertSame( [ 'test_input' => 'value' ], $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			}
		} finally {
			unset( $_SERVER['SCRIPT_NAME'] );
			$_SERVER += $old_script_name;
		}
	}

	/**
	 * Login-script request aliases and an unrelated path.
	 *
	 * @return array
	 */
	public function dp_test_login_request_dot_segments(): array {
		return [
			'ordinary'             => [ '/wp-login.php?action=lostpassword' ],
			'dot segment'          => [ '/./wp-login.php?action=lostpassword' ],
			'dot with widget'      => [ '/./wp-login.php?action=lostpassword', true, true ],
			'parent segment'       => [ '/login/../wp-login.php?action=lostpassword' ],
			'encoded dot'          => [ '/%2e/wp-login.php?action=lostpassword' ],
			'encoded parent'       => [ '/login/%2e%2e/wp-login.php?action=lostpassword' ],
			'encoded slash dot'    => [ '/%2F./wp-login.php?action=lostpassword' ],
			'encoded slash parent' => [ '/login%2F../wp-login.php?action=lostpassword' ],
			'unrelated path'       => [ '/other/./wp-login.php?action=lostpassword', false ],
		];
	}

	/**
	 * Raw text and unrelated forms must not change the protected form's target.
	 */
	public function test_html_form_extraction_ignores_raw_text(): void {
		$subject = new AutoVerify();
		$subject->init();
		$_SERVER['REQUEST_URI'] = '/render/contact/';
		$content                = do_shortcode( $this->get_test_content() );
		$content                = str_replace(
			'<form method="post">',
			'<form action="/submit/" method="post"><script>const end = "</form>";</script><textarea name="note">&lt;form&gt; </form></textarea><!-- </form> -->',
			$content
		);
		$content                = '<form action="/wrong" method="post"><input name="unrelated"></form>' . $content;
		do_action( 'hcap_auto_verify_register', $content );

		self::assertCount( 1, $this->get_registered_action_forms( '/submit' ) );
		self::assertSame( [], $this->get_registered_action_forms( '/wrong' ) );
	}

	/**
	 * Attribute entities retain browser decoding and never decode a reference twice.
	 *
	 * @dataProvider dp_test_decode_action_attribute
	 *
	 * @param string $value    Attribute source.
	 * @param string $expected Browser attribute value.
	 */
	public function test_decode_action_attribute( string $value, string $expected ): void {
		$subject = new AutoVerify();
		$method  = $this->set_method_accessibility( $subject, 'decode_action_attribute' );

		self::assertSame( $expected, $method->invoke( $subject, $value ) );
	}

	/**
	 * Browser attribute character reference boundaries.
	 *
	 * @return array
	 */
	public function dp_test_decode_action_attribute(): array {
		return [
			[ '&#47submit', '/submit' ],
			[ '&#x2fsubmit', '/submit' ],
			[ '&#0000047;submit', '/submit' ],
			[ '&amp;#47;', '&#47;' ],
			[ '&#38;amp;', '&amp;' ],
			[ '&amp/', '&/' ],
			[ '&amp=1', '&amp=1' ],
			[ '&ampnext', '&ampnext' ],
			[ '&eacute/', 'é/' ],
			[ '&COPY/', '©/' ],
			[ '&sol/', '&sol/' ],
			[ '&sol;', '/' ],
			[ '&#0;', "\xef\xbf\xbd" ],
			[ '&#xD800;', "\xef\xbf\xbd" ],
			[ '&#1114112;', "\xef\xbf\xbd" ],
			[ '&#128;', '€' ],
			[ '&#x1F600;', '😀' ],
		];
	}

	/**
	 * Entity decoding and actionless fallback preserve query selectors after ampersands.
	 *
	 * @noinspection HtmlUnknownAnchorTarget
	 */
	public function test_html_form_actions_preserve_query_selectors(): void {
		$page_id = $this->factory()->post->create( [ 'post_type' => 'page' ] );
		$subject = new AutoVerify();
		$subject->init();
		$_SERVER['REQUEST_URI'] = '/?tracking=1&page_id=' . $page_id;
		$method                 = $this->set_method_accessibility( $subject, 'get_form_action' );
		$expected               = 'post:' . $page_id . ':/';

		self::assertSame( $expected, $method->invoke( $subject, '<form>' ) );
		self::assertSame( $expected, $method->invoke( $subject, '<form action="/?tracking=1&amp;page_id=' . $page_id . '">' ) );
		self::assertSame( $expected, $method->invoke( $subject, '<form action="#fragment">' ) );
		self::assertSame( '/', $method->invoke( $subject, '<form action="/?tracking=1&amp;amp;page_id=' . $page_id . '">' ) );
	}

	/**
	 * Nested form fields in an action URL do not interfere with its page ID.
	 */
	public function test_form_action_resolves_page_with_array_fields(): void {
		$page_id = $this->factory()->post->create( [ 'post_type' => 'page' ] );
		$action  = add_query_arg(
			[
				'page_id'    => $page_id,
				'attachment' => [ [ 'caption' => 'Slide' ] ],
			],
			'/'
		);
		$content = str_replace( '<form method="post">', '<form method="post" action="' . esc_url( $action ) . '">', $this->get_test_content() );
		$subject = new AutoVerify();
		$subject->init();
		do_action( 'hcap_auto_verify_register', do_shortcode( $content ) );

		self::assertCount( 1, $this->get_registered_action_forms( 'post:' . $page_id . ':/' ) );
	}

	/**
	 * An actionless form on a query route must not claim unrelated home requests.
	 *
	 * @noinspection PhpArrayWriteIsNotUsedInspection
	 */
	public function test_query_route_form_does_not_claim_home(): void {
		$page_id = $this->factory()->post->create(
			[
				'post_type'   => 'page',
				'post_status' => 'publish',
			]
		);
		$subject = new AutoVerify();
		$subject->init();

		$_SERVER['REQUEST_URI'] = '/?page_id=' . $page_id . '&preview=true';
		$_GET['page_id']        = (string) $page_id;
		apply_filters( 'the_content', $this->get_test_content() );

		$target_key  = 'post:' . $page_id . ':/';
		$option_name = 'hcaptcha_auto_verify_form_' . hash( 'sha256', $target_key );

		self::assertCount( 1, get_option( $option_name ) );
		self::assertFalse( get_option( 'hcaptcha_auto_verify_form_' . hash( 'sha256', '/' ), false ) );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = '/';
		$_POST['foo']              = 'bar';
		unset( $_GET['page_id'] );
		$subject->verify();

		self::assertSame( [ 'foo' => 'bar' ], $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		$_SERVER['REQUEST_URI'] = '/?page_id=' . $page_id . '&utm_source=test';
		$_GET['page_id']        = (string) $page_id;
		$_POST                  = [ 'test_input' => 'value' ];
		$die_arr                = [];

		add_filter(
			'wp_die_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$subject->verify();

		self::assertSame( 'Bad hCaptcha signature!', $die_arr[0] ?? null );
		self::assertSame( 403, $die_arr[2]['response'] ?? null );
	}

	/**
	 * Equivalent plain permalink routes must verify the page's registered form.
	 *
	 * @param string $registration_path Registration path.
	 * @param string $request_path      Submission path.
	 * @param string $query             Page selector query.
	 * @param bool   $explicit_action   Whether the form has an explicit action.
	 * @param bool   $valid_submission  Whether the submission has valid hCaptcha data.
	 * @param string $home_path         Home URL subdirectory.
	 * @param bool   $post_selector     Whether the page selector is submitted in POST.
	 * @param string $post_type         Protected post type.
	 *
	 * @dataProvider dp_test_plain_permalink_aliases_verify_registered_form
	 */
	public function test_plain_permalink_aliases_verify_registered_form(
		string $registration_path,
		string $request_path,
		string $query,
		bool $explicit_action = false,
		bool $valid_submission = false,
		string $home_path = '',
		bool $post_selector = false,
		string $post_type = 'page'
	): void {
		$old_structure   = (string) get_option( 'permalink_structure' );
		$old_home        = get_option( 'home' );
		$old_script_name = array_intersect_key( $_SERVER, [ 'SCRIPT_NAME' => true ] );

		try {
			$_SERVER['SCRIPT_NAME'] = '/index.php';
			$this->set_permalink_structure();
			update_option( 'home', untrailingslashit( $old_home ) . $home_path );
			$page_id  = $this->factory()->post->create(
				[
					'post_type'   => $post_type,
					'post_status' => 'publish',
					'post_name'   => 'protected-auto-form',
				]
			);
			$other_id = $this->factory()->post->create( [ 'post_type' => 'page' ] );
			$subject  = new AutoVerify();
			$subject->init();

			$selector               = 'post' === $post_type ? 'p' : 'page_id';
			$registration_uri       = $home_path . $registration_path . '?' . $selector . '=' . $page_id;
			$_SERVER['REQUEST_URI'] = $home_path . '/?' . $selector . '=' . $page_id;
			$_GET                   = [ $selector => (string) $page_id ];
			$content                = $this->get_test_content();

			if ( $explicit_action || '/index.php' === $registration_path ) {
				$content = str_replace( '<form method="post">', '<form method="post" action="' . $registration_uri . '">', $content );
			}

			apply_filters( 'the_content', $content );
			$target_key = 'post:' . $page_id . ':' . ( untrailingslashit( $home_path . $registration_path ) ?: '/' );
			$forms      = $this->get_registered_action_forms( $target_key );
			self::assertCount( 1, $forms );

			$query = str_replace( [ '{id}', '{other_id}' ], [ (string) $page_id, (string) $other_id ], $query );
			parse_str( $query, $query_vars );
			$_GET                      = $post_selector ? [] : $query_vars;
			$_POST                     = [ 'test_input' => 'value' ];
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_SERVER['REQUEST_URI']    = $home_path . $request_path . ( $post_selector ? '' : '?' . $query );

			if ( $post_selector ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$_POST = array_merge( $_POST, $query_vars );
			}

			$page_query = new WP_Query( $query_vars );
			self::assertSame( $page_id, $page_query->get_queried_object_id() );

			if ( $valid_submission ) {
				$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $forms[0]['widget_id'];
				$args                                  = $forms[0]['args'];
				$_POST[ $args['name'] ]                = wp_create_nonce( $args['action'] );
				$this->prepare_verify_request( 'some response' );
			}

			$submitted_post = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$die_arr        = [];
			add_filter(
				'wp_die_handler',
				static function () use ( &$die_arr ) {
					return static function ( $message, $title, $args ) use ( &$die_arr ) {
						$die_arr = [ $message, $title, $args ];
					};
				}
			);

			$subject->verify();

			if ( $valid_submission ) {
				self::assertSame( [], $die_arr );
				self::assertTrue( hcaptcha()->has_result );
				self::assertSame( $submitted_post, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			} else {
				self::assertSame( 403, $die_arr[2]['response'] ?? null );
				self::assertSame( [], $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			}
		} finally {
			update_option( 'home', $old_home );
			$this->set_permalink_structure( $old_structure );
			unset( $_SERVER['SCRIPT_NAME'] );
			$_SERVER += $old_script_name;
		}
	}

	/**
	 * Data provider for plain permalink registration and submission aliases.
	 *
	 * @return array
	 */
	public function dp_test_plain_permalink_aliases_verify_registered_form(): array {
		return [
			'root to index'          => [ '/', '/index.php', 'page_id={id}' ],
			'root to fresh path'     => [ '/', '/fresh-path', 'page_id={id}' ],
			'login-shaped alias'     => [ '/', '/wp-login.php', 'page_id={id}' ],
			'index to root'          => [ '/index.php', '/', 'page_id={id}' ],
			'index to fresh path'    => [ '/index.php', '/fresh-path', 'page_id={id}' ],
			'explicit root action'   => [ '/', '/index.php', 'page_id={id}', true ],
			'explicit index action'  => [ '/index.php', '/fresh-path', 'page_id={id}', true ],
			'post selector'          => [ '/', '/fresh-path', 'p={id}', false, false, '', false, 'post' ],
			'page slug selector'     => [ '/', '/fresh-path', 'pagename=protected-auto-form' ],
			'encoded selector'       => [ '/', '/fresh-path', '%70age_id={id}' ],
			'encoded post selector'  => [ '/', '/fresh-path', '%70={id}', false, false, '', false, 'post' ],
			'preceding parameter'    => [ '/', '/fresh-path', 'tracking=1&page_id={id}' ],
			'zero page selector'     => [ '/', '/fresh-path', 'page_id=0&p={id}', false, false, '', false, 'post' ],
			'negative page selector' => [ '/', '/fresh-path', 'page_id=-{id}' ],
			'numeric prefix'         => [ '/', '/fresh-path', 'page_id={id}suffix' ],
			'HTML numeric suffix'    => [ '/', '/fresh-path', 'page_id={id}%3Cbr%3E1' ],
			'percent numeric suffix' => [ '/', '/fresh-path', 'page_id={id}%25201' ],
			'encoded slug value'     => [ '/', '/fresh-path', 'pagename=%2570rotected-auto-form' ],
			'name selector'          => [ '/', '/fresh-path', 'post_type=page&name=protected-auto-form' ],
			'post type list'         => [ '/', '/fresh-path', 'post_type[]=post&post_type[]=page&name=protected-auto-form' ],
			'post name selector'     => [ '/', '/fresh-path', 'name=protected-auto-form', false, false, '', false, 'post' ],
			'attachment ID alias'    => [ '/', '/fresh-path', 'attachment_id={id}&post_type=page' ],
			'subpost ID alias'       => [ '/', '/fresh-path', 'subpost_id={id}&post_type=page' ],
			'name overrides path'    => [ '/', '/fresh-path', 'post_type=page&name=protected-auto-form&pagename=missing-page' ],
			'page takes precedence'  => [ '/', '/fresh-path', 'post_type=page&p={other_id}&page_id={id}' ],
			'POST page selector'     => [ '/', '/fresh-path', 'page_id={id}', false, false, '', true ],
			'POST slug selector'     => [ '/', '/fresh-path', 'pagename=protected-auto-form', false, false, '', true ],
			'subdirectory root'      => [ '/', '/index.php', 'page_id={id}', false, false, '/blog' ],
			'subdirectory index'     => [ '/index.php', '/fresh-path', 'page_id={id}', false, false, '/blog' ],
			'valid root form'        => [ '/', '/index.php', 'page_id={id}', false, true ],
			'valid index form'       => [ '/index.php', '/fresh-path', 'page_id={id}', false, true ],
		];
	}

	/**
	 * An explicit root action on a query page still targets the home route.
	 */
	public function test_explicit_home_action_on_query_page(): void {
		$page_id = $this->factory()->post->create(
			[
				'post_type'   => 'page',
				'post_status' => 'publish',
			]
		);
		$subject = new AutoVerify();
		$subject->init();

		$_SERVER['REQUEST_URI'] = '/?page_id=' . $page_id;
		$_GET['page_id']        = (string) $page_id;
		$content                = str_replace( '<form method="post">', '<form method="post" action="/">', $this->get_test_content() );
		apply_filters( 'the_content', $content );

		self::assertSame( [], $this->get_registered_action_forms( '/' ) );
		self::assertSame( [], $this->get_registered_action_forms( 'post:' . $page_id . ':/' ) );
	}

	/**
	 * A real home form still protects posts to its path with query parameters.
	 *
	 * @noinspection PhpArrayWriteIsNotUsedInspection
	 */
	public function test_home_registration_protects_query_route(): void {
		$page_id = $this->factory()->post->create();
		$forms   = $this->get_test_registered_forms();
		$form    = $forms[ array_key_first( $forms ) ][0];

		$form['trusted'] = true;
		update_option( 'hcaptcha_auto_verify_form_' . hash( 'sha256', '/' ), [ $form ], false );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = '/?p=' . $page_id;
		$_GET['p']                 = (string) $page_id;
		$_POST                     = [ 'foo' => 'bar' ];

		$subject = new AutoVerify();

		self::assertSame( [], $this->set_method_accessibility( $subject, 'get_registered_form_for_request' )->invoke( $subject ) );
	}

	/**
	 * Adding a page selector to another endpoint cannot bypass its protection.
	 */
	public function test_page_selector_does_not_change_other_action(): void {
		$subject = new AutoVerify();
		$method  = $this->set_method_accessibility( $subject, 'get_target_key' );

		self::assertSame( '/form', $method->invoke( $subject, '/form/?p=123' ) );
		self::assertSame( '/form', $method->invoke( $subject, '/form/?page_id=123' ) );
		self::assertSame( 'post:123:/', $method->invoke( $subject, '/?p=123' ) );
	}

	/**
	 * A legacy Brevo registration must only apply to Brevo submissions.
	 *
	 * @noinspection PhpArrayWriteIsNotUsedInspection
	 */
	public function test_legacy_brevo_home_registration_ignores_other_posts(): void {
		$registered_form              = $this->get_test_registered_forms();
		$form                         = $registered_form[ array_key_first( $registered_form ) ][0];
		$form['args']['id']['source'] = [ 'mailin/sendinblue.php' ];
		$option_name                  = 'hcaptcha_auto_verify_form_' . hash( 'sha256', '/' );
		$subject                      = new AutoVerify();

		update_option( $option_name, [ $form ], false );
		$_POST = [ 'edd_action' => 'activate_license' ];

		self::assertNull( $this->set_method_accessibility( $subject, 'get_registered_form' )->invoke( $subject, '/' ) );

		$_POST['sib_form_action'] = 'subscribe_form_submit';

		self::assertSame( [], $this->set_method_accessibility( $subject, 'get_registered_form' )->invoke( $subject, '/' ) );
	}

	/**
	 * A LearnDash registration of an older version must not lock the WordPress login.
	 *
	 * @noinspection PhpArrayWriteIsNotUsedInspection
	 */
	public function test_legacy_learn_dash_registration_does_not_lock_login(): void {
		$path  = '/wp-login.php';
		$forms = $this->get_test_registered_forms();
		$form  = $forms[ array_key_first( $forms ) ][0];

		$form['trusted']    = true;
		$form['args']['id'] = [
			'source'  => [ 'sfwd-lms/sfwd_lms.php' ],
			'form_id' => 'lost_password',
		];
		update_option( 'hcaptcha_auto_verify_form_' . hash( 'sha256', $path ), [ $form ], false );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = $path;
		$_POST                     = [
			'log' => 'admin',
			'pwd' => 'password',
		];

		$subject = new AutoVerify();
		$method  = $this->set_method_accessibility( $subject, 'get_registered_form_for_request' );

		self::assertNull( $method->invoke( $subject ) );

		// A subsequent request still protects other trusted registrations after the stored settings change.
		$form['args']['id']['form_id'] = 'other';
		update_option( 'hcaptcha_auto_verify_form_' . hash( 'sha256', $path ), [ $form ], false );
		$subject = new AutoVerify();

		self::assertSame( [], $method->invoke( $subject ) );
	}

	/**
	 * Query variants must share one registration and leave stable options untouched.
	 */
	public function test_non_post_registration_ignores_query_variants(): void {
		$subject = new AutoVerify();
		$subject->init();
		$path   = '/empty-search';
		$option = 'hcaptcha_auto_verify_form_' . hash( 'sha256', $path );
		foreach ( [ 'first', 'second', 'third' ] as $variant ) {
			$_SERVER['REQUEST_URI'] = $path . '/?s=no-results&variant=' . $variant;
			apply_filters( 'the_content', $this->get_test_content() );
			$rows = $this->get_registered_action_forms( $path );
			self::assertSame( [ $path ], wp_list_pluck( $rows, 'source' ) );
		}
		self::assertSame( 0, did_action( 'update_option_' . $option ) );

		$old            = $rows[0];
		$old['source'] .= '/?old=1';
		update_option( $option, [ $old, $rows[0] ], false );
		apply_filters( 'the_content', $this->get_test_content() );
		self::assertSame( $rows, $this->get_registered_action_forms( $path ) );
	}

	/**
	 * Rendering several forms persists them without creating a transient.
	 */
	public function test_content_filter_does_not_write_transient(): void {
		$content = $this->get_test_content();
		$subject = new AutoVerify();

		$subject->init();

		$_SERVER['REQUEST_URI'] = '/path-one';
		apply_filters( 'the_content', $content );
		$_SERVER['REQUEST_URI'] = '/path-two';
		apply_filters( 'the_content', $content );

		self::assertCount( 1, $this->get_registered_action_forms( '/path-one' ) );
		self::assertCount( 1, $this->get_registered_action_forms( '/path-two' ) );
		self::assertFalse( get_transient( AutoVerify::TRANSIENT ) );
	}

	/**
	 * Test widget_block_content_filter().
	 */
	public function test_widget_block_content_filter(): void {
		$wp_widget_block = Mockery::mock( 'WP_Widget_Block' );

		$request_uri = $this->get_test_request_uri();
		$content     = $this->get_test_content();

		$_SERVER['REQUEST_URI'] = $request_uri;

		$expected = $this->get_test_registered_forms();

		$subject = new AutoVerify();

		$subject->init();

		self::assertFalse( get_transient( $subject::TRANSIENT ) );
		apply_filters( 'widget_block_content', $content, [], $wp_widget_block );
		$path = array_key_first( $expected );
		self::assertSame( $expected[ $path ], $this->get_registered_action_forms( $path ) );
		self::assertFalse( get_transient( $subject::TRANSIENT ) );
	}

	/**
	 * Test content_filter() with an action containing host.
	 */
	public function test_content_filter_with_action(): void {
		$request_uri = $this->get_test_request_uri();
		$content     = $this->get_test_content();
		$content     = str_replace(
			'<form method="post">',
			'<form action="http://test.test' . $request_uri . '" method="post">',
			$content
		);

		$_SERVER['REQUEST_URI'] = $request_uri;

		$expected = $this->get_test_registered_forms();

		$subject = new AutoVerify();

		$subject->init();

		self::assertFalse( get_transient( $subject::TRANSIENT ) );
		apply_filters( 'the_content', $content );
		$path = array_key_first( $expected );
		self::assertSame( $expected[ $path ], $this->get_registered_action_forms( $path ) );
		self::assertFalse( get_transient( $subject::TRANSIENT ) );
	}

	/**
	 * Test content_filter() when form action cannot be determined.
	 */
	public function test_content_filter_without_form_action(): void {
		$content = $this->get_test_content();

		$_SERVER['REQUEST_URI'] = '';

		$subject = new AutoVerify();

		$subject->init();

		self::assertFalse( get_transient( $subject::TRANSIENT ) );
		apply_filters( 'the_content', $content );
		self::assertFalse( get_transient( $subject::TRANSIENT ) );
	}

	/**
	 * Test content_filter() in admin.
	 */
	public function test_content_filter_in_admin(): void {
		set_current_screen( 'some-screen' );

		$content = $this->get_test_content();

		$subject = new AutoVerify();

		self::assertFalse( get_transient( $subject::TRANSIENT ) );
		self::assertSame( $content, $subject->content_filter( $content ) );
		self::assertFalse( get_transient( $subject::TRANSIENT ) );
	}

	/**
	 * Test content_filter() in ajax.
	 */
	public function test_content_filter_in_ajax(): void {
		$content = $this->get_test_content();

		$subject = new AutoVerify();

		add_filter(
			'wp_doing_ajax',
			static function () {
				return true;
			}
		);

		self::assertFalse( get_transient( $subject::TRANSIENT ) );
		self::assertSame( $content, $subject->content_filter( $content ) );
		self::assertFalse( get_transient( $subject::TRANSIENT ) );
	}

	/**
	 * Test verify_form() when not POST request.
	 */
	public function test_verify_form_when_not_post(): void {
		$subject = new AutoVerify();
		$subject->verify();

		$_SERVER['REQUEST_METHOD'] = 'GET';
		$subject->verify();
	}

	/**
	 * Test verify_form() when no $_SERVER['REQUEST_URI'] defined.
	 */
	public function test_verify_form_when_no_request_uri(): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';

		unset( $_SERVER['REQUEST_URI'] );

		$subject = new AutoVerify();
		$subject->verify();
	}

	/**
	 * Test verify_form() when no forms are registered.
	 */
	public function test_verify_form_when_no_forms_are_registered(): void {
		$request_uri = $this->get_test_request_uri();

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = $request_uri;

		$subject = new AutoVerify();
		$subject->verify();
	}

	/**
	 * AutoVerify leaves MetaSlider's slide fields available to its save handler.
	 */
	public function test_verify_preserves_nested_attachment_fields(): void {
		$slides                    = [ 42 => [ 'caption' => 'Slide' ] ];
		$_POST                     = [ 'attachment' => $slides ];
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = '/slideshow-editor';

		$subject = new AutoVerify();
		$subject->verify();

		self::assertSame( [ 'attachment' => $slides ], $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Test verify_form() when forms on another uri are registered.
	 */
	public function test_verify_form_when_forms_on_another_uri_are_registered(): void {
		$request_uri = $this->get_test_request_uri();

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = $request_uri;

		$registered_forms             = $this->get_test_registered_forms();
		$registered_forms['some_uri'] = $registered_forms[ untrailingslashit( wp_parse_url( $request_uri, PHP_URL_PATH ) ) ];
		unset( $registered_forms[ untrailingslashit( wp_parse_url( $request_uri, PHP_URL_PATH ) ) ] );

		set_transient( AutoVerify::TRANSIENT, $registered_forms );

		$subject = new AutoVerify();
		$subject->verify();
	}

	/**
	 * A rendered form remains protected without a transient entry.
	 */
	public function test_verify_form_without_transient_entry(): void {
		$subject = new AutoVerify();
		$subject->init();

		$_SERVER['REQUEST_URI'] = '/path-one';
		apply_filters( 'the_content', $this->get_test_content() );

		self::assertFalse( get_transient( AutoVerify::TRANSIENT ) );
		self::assertCount( 1, $this->get_registered_action_forms( '/path-one' ) );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = '/path-one';
		$_POST['test_input']       = 'some input';

		$die_arr = [];
		add_filter(
			'wp_die_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$subject->verify();

		self::assertSame( 403, $die_arr[2]['response'] ?? null );
		self::assertSame( [], $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Rendering a matching form on another page cannot remove its registration.
	 */
	public function test_non_owner_render_cannot_remove_registration(): void {
		$subject = new AutoVerify();
		$subject->init();

		$_SERVER['REQUEST_URI'] = '/victim';
		apply_filters( 'the_content', $this->get_test_content() );

		$registered_forms = $this->get_registered_action_forms( '/victim' );
		$widget_id        = $registered_forms[0]['widget_id'];
		$attacker_form    = '<form method="post" action="/victim" class="h-captcha">' .
			'<input type="hidden" name="hcaptcha-widget-id" value="' . esc_attr( $widget_id ) . '">' .
			'<input type="text" name="test_input"></form>';

		$_SERVER['REQUEST_URI'] = '/attacker';

		$attacker = new AutoVerify();
		$attacker->content_filter( $attacker_form );
		self::assertCount( 1, $this->get_registered_action_forms( '/victim' ) );
		$attacker->content_filter( str_replace( '<input type="hidden" name="hcaptcha-widget-id" value="' . esc_attr( $widget_id ) . '">', '', $attacker_form ) );

		self::assertSame( $registered_forms, $this->get_registered_action_forms( '/victim' ) );
	}

	/**
	 * Distinct pages using plain permalinks cannot remove each other's forms.
	 */
	public function test_non_owner_plain_permalink_cannot_remove_registration(): void {
		$victim_id   = $this->factory()->post->create( [ 'post_type' => 'page' ] );
		$attacker_id = $this->factory()->post->create( [ 'post_type' => 'page' ] );
		$subject     = new AutoVerify();
		$subject->init();

		$_SERVER['REQUEST_URI'] = '/?page_id=' . $victim_id;
		apply_filters( 'the_content', $this->get_test_content() );

		$registered_forms = $this->get_registered_action_forms( 'post:' . $victim_id . ':/' );
		$attacker_form    = '<form method="post" action="/?page_id=' . $victim_id . '" class="h-captcha">' .
			'<input type="text" name="test_input"></form>';

		$_SERVER['REQUEST_URI'] = '/?page_id=' . $attacker_id;
		( new AutoVerify() )->content_filter( $attacker_form );

		self::assertSame( $registered_forms, $this->get_registered_action_forms( 'post:' . $victim_id . ':/' ) );
	}

	/**
	 * An auto form on another page cannot replace the original registration.
	 */
	public function test_non_owner_auto_form_cannot_replace_registration(): void {
		$subject = new AutoVerify();
		$subject->init();

		$_SERVER['REQUEST_URI'] = '/victim';
		apply_filters( 'the_content', $this->get_test_content() );

		$registered_forms = $this->get_registered_action_forms( '/victim' );
		$victim_form      = $registered_forms[0];
		$attacker_form    = '<form method="post" action="/victim" class="h-captcha">' .
			'<input type="hidden" name="hcaptcha-widget-id" value="' . esc_attr( $victim_form['widget_id'] ) . '">' .
			'<input type="text" name="test_input"></form>';

		$_SERVER['REQUEST_URI'] = '/attacker';

		$attacker = new AutoVerify();
		$attacker->register_hcaptcha( $victim_form['args'] );
		$attacker->content_filter( $attacker_form );
		delete_transient( AutoVerify::TRANSIENT );

		$_POST['test_input']         = 'some input';
		$_POST['hcaptcha-widget-id'] = $victim_form['widget_id'];
		$actual                      = $this->set_method_accessibility( $subject, 'get_registered_form' )->invoke( $subject, '/victim' );

		self::assertSame( $victim_form, $actual );
	}

	/**
	 * The source page can stop auto-verifying a form it registered.
	 */
	public function test_owner_render_can_remove_registration(): void {
		$subject = new AutoVerify();
		$subject->init();

		$_SERVER['REQUEST_URI'] = '/victim';
		apply_filters( 'the_content', $this->get_test_content() );

		$registered_forms = $this->get_registered_action_forms( '/victim' );
		$widget_id        = $registered_forms[0]['widget_id'];
		$regular_form     = '<form method="post" action="/victim" class="h-captcha">' .
			'<input type="hidden" name="hcaptcha-widget-id" value="' . esc_attr( $widget_id ) . '">' .
			'<input type="text" name="test_input"></form>';

		( new AutoVerify() )->content_filter( $regular_form );

		self::assertSame( [], $this->get_registered_action_forms( '/victim' ) );
		self::assertNull( $this->set_method_accessibility( $subject, 'get_registered_form' )->invoke( $subject, '/victim' ) );
	}

	/**
	 * A pre-upgrade transient entry is replaced, then removable by its source.
	 */
	public function test_legacy_registration_is_replaced_on_render(): void {
		$request_uri      = $this->get_test_request_uri();
		$registered_forms = $this->get_test_registered_forms();
		$path             = array_key_first( $registered_forms );
		$widget_id        = $registered_forms[ $path ][0]['widget_id'];

		unset( $registered_forms[ $path ][0]['source'] );
		set_transient( AutoVerify::TRANSIENT, $registered_forms );

		$_SERVER['REQUEST_URI'] = $request_uri;

		$subject = new AutoVerify();
		$subject->init();
		apply_filters( 'the_content', $this->get_test_content() );

		$updated = $this->get_registered_action_forms( $path );
		self::assertCount( 1, $updated );
		self::assertSame( $path, $updated[0]['source'] );
		self::assertFalse( get_transient( AutoVerify::TRANSIENT ) );

		$regular_form = '<form method="post" class="h-captcha">' .
			'<input type="hidden" name="hcaptcha-widget-id" value="' . esc_attr( $widget_id ) . '">' .
			'<input type="text" name="test_input"></form>';
		( new AutoVerify() )->content_filter( $regular_form );
		delete_transient( AutoVerify::TRANSIENT );

		self::assertNull( $this->set_method_accessibility( $subject, 'get_registered_form' )->invoke( $subject, $path ) );
	}

	/**
	 * Migrating one legacy action preserves other transient registrations.
	 */
	public function test_legacy_registration_preserves_other_actions(): void {
		$registered_forms           = $this->get_test_registered_forms();
		$path                       = array_key_first( $registered_forms );
		$registered_forms['/other'] = $registered_forms[ $path ];
		set_transient( AutoVerify::TRANSIENT, $registered_forms );

		$_SERVER['REQUEST_URI'] = $this->get_test_request_uri();
		$subject                = new AutoVerify();
		$subject->init();
		apply_filters( 'the_content', $this->get_test_content() );

		self::assertCount( 1, $this->get_registered_action_forms( $path ) );
		self::assertSame( [ '/other' => $registered_forms['/other'] ], get_transient( AutoVerify::TRANSIENT ) );
	}

	/**
	 * A valid submission still succeeds after the transient entry disappears.
	 */
	public function test_verify_form_succeeds_without_transient_entry(): void {
		$subject = new AutoVerify();
		$subject->init();

		$_SERVER['REQUEST_URI'] = '/valid-form';
		apply_filters( 'the_content', $this->get_test_content() );
		delete_transient( AutoVerify::TRANSIENT );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$expected_post             = [
			'test_input'         => 'some input',
			'hcap_hp_test'       => '',
			'hcap_hp_sig'        => wp_create_nonce( 'hcap_hp_test' ),
			'hcaptcha-widget-id' => $this->get_test_widget_id(),
			'hcaptcha_nonce'     => $this->get_test_nonce(),
			'h-captcha-response' => 'some response',
			'hcap_fst_token'     => 'test_token',
		];

		$_POST = $expected_post;

		$this->prepare_verify_request( 'some response' );
		$subject->verify();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::assertSame( $expected_post, $_POST );
		self::assertTrue( hcaptcha()->has_result );
	}

	/**
	 * Array-named inputs must reach CAPTCHA verification after form registration.
	 *
	 * @param array  $inputs   Registered input names.
	 * @param string $query    Encoded submission.
	 * @param string $response CAPTCHA response.
	 * @param string $error    Expected verification error.
	 *
	 * @dataProvider dp_test_verify_form_with_array_inputs
	 */
	public function test_verify_form_with_array_inputs( array $inputs, string $query, string $response, string $error ): void {
		$_SERVER['REQUEST_URI'] = '/array-form';
		$subject                = new AutoVerify();
		$subject->init();
		$content = '<form method="post">';

		foreach ( $inputs as $input ) {
			$content .= '<input type="text" name="' . esc_attr( $input ) . '">';
		}

		apply_filters( 'the_content', $content . '[hcaptcha auto="true"]</form>' );
		$form = $this->get_registered_action_forms( '/array-form' )[0];

		self::assertSame( $inputs, $form['inputs'] );
		parse_str( $query, $post );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = $post + [
			HCaptcha::HCAPTCHA_WIDGET_ID => $form['widget_id'],
			'hcaptcha_nonce'             => wp_create_nonce( 'hcaptcha_action' ),
			'hcap_hp_test'               => '',
			'hcap_hp_sig'                => wp_create_nonce( 'hcap_hp_test' ),
		];
		$this->prepare_verify_request( $response );
		$submitted   = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$die_message = '';
		add_filter(
			'wp_die_handler',
			static function () use ( &$die_message ) {
				return static function ( $message ) use ( &$die_message ) {
					$die_message = $message;
				};
			}
		);
		$subject->verify();

		self::assertSame( $error, $die_message );

		if ( '' === $error ) {
			self::assertTrue( API::get_siteverify_response()['success'] );
			self::assertSame( $submitted, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		} else {
			self::assertSame( [], $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
	}

	/**
	 * Successful and rejected submissions with PHP array field names.
	 *
	 * @return array
	 */
	public function dp_test_verify_form_with_array_inputs(): array {
		return [
			'contact form'             => [
				[ 'contact[name]', 'contact[email]' ],
				'contact[name]=User&contact[email]=user@example.com',
				'some response',
				'',
			],
			'nested lists'             => [
				[ 'contact[emails][]', 'contacts[][name]' ],
				'contact[emails][]=user@example.com&contacts[2][name]=User',
				'some response',
				'',
			],
			'missing sibling'          => [
				[ 'contact[name]', 'contact[email]' ],
				'contact[name]=User',
				'some response',
				'Bad hCaptcha signature!',
			],
			'wrong widget'             => [
				[ 'contact[email]' ],
				'contact[email]=user@example.com&hcaptcha-widget-id=other-widget-id',
				'some response',
				'Bad hCaptcha signature!',
			],
			'missing CAPTCHA response' => [
				[ 'contact[email]' ],
				'contact[email]=user@example.com',
				'',
				'Please complete the hCaptcha.',
			],
		];
	}

	/**
	 * Default auto-verified forms do not require unsupported timing protection.
	 *
	 * @param bool $ajax      Whether the form uses AJAX submission.
	 * @param bool $logged_in Whether the submitter is logged in.
	 *
	 * @dataProvider dp_test_default_shortcode_with_global_fst
	 */
	public function test_default_shortcode_with_global_fst( bool $ajax, bool $logged_in ): void {
		$settings                        = (array) get_option( 'hcaptcha_settings', [] );
		$settings['set_min_submit_time'] = [ 'on' ];
		$settings['min_submit_time']     = '0';
		update_option( 'hcaptcha_settings', $settings );
		$this->prepare_verify_request( 'some response' );

		wp_set_current_user( $logged_in ? $this->factory()->user->create() : 0 );
		$_POST                     = [];
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI']    = '/default-auto-form';
		$subject                   = new AutoVerify();
		$subject->init();
		$shortcode = '[hcaptcha auto="true"' . ( $ajax ? ' ajax="true"' : '' ) . ']';
		$content   = '<form method="post"><input type="text" name="test_input">' . $shortcode . '</form>';

		apply_filters( 'the_content', $content );
		$form = $this->get_registered_action_forms( '/default-auto-form' )[0];

		self::assertSame( [ AutoVerify::class ], $form['args']['id']['source'] );
		self::assertFalse( HCaptcha::allow_honeypot_and_fst( $form['args']['id'] ) );
		self::assertTrue( hcaptcha()->settings()->is_on( 'set_min_submit_time' ) );
		self::assertSame( [ 'on' ], get_option( 'hcaptcha_settings' )['set_min_submit_time'] );

		// Reload persisted settings as a new submission request would.
		$this->prepare_verify_request( 'some response' );
		remove_filter( 'hcap_verify_fst_token', '__return_true' );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = [
			'test_input'         => 'some input',
			'hcaptcha-widget-id' => $form['widget_id'],
			'hcaptcha_nonce'     => wp_create_nonce( 'hcaptcha_action' ),
			'h-captcha-response' => 'some response',
		];
		$expected_post             = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$die_message               = null;
		$die_handler               = static function () use ( &$die_message ) {
			return static function ( $message ) use ( &$die_message ) {
				$die_message = $message;
			};
		};
		add_filter( 'wp_die_handler', $die_handler );
		add_filter( 'wp_die_ajax_handler', $die_handler );

		self::assertTrue( hcaptcha()->settings()->is_on( 'set_min_submit_time' ) );
		$subject->verify();

		self::assertNull( $die_message );
		self::assertTrue( API::get_siteverify_response()['success'] );
		self::assertSame( $expected_post, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Data provider for default shortcode submissions with globally enabled FST.
	 *
	 * @return array
	 */
	public function dp_test_default_shortcode_with_global_fst(): array {
		return [
			'guest POST'     => [ false, false ],
			'guest AJAX'     => [ true, false ],
			'logged-in POST' => [ false, true ],
		];
	}

	/**
	 * Test verify_form() when the widget id is missing.
	 */
	public function test_verify_form_when_widget_id_is_missing(): void {
		$this->assert_missing_widget_id_is_rejected(
			$this->get_test_request_uri(),
			$this->get_test_registered_forms()
		);
	}

	/**
	 * Test verify_form() with duplicate leading slashes.
	 */
	public function test_verify_form_with_duplicate_leading_slashes(): void {
		$this->assert_missing_widget_id_is_rejected(
			'//' . ltrim( $this->get_test_request_uri(), '/' ),
			$this->get_test_registered_forms()
		);
	}

	/**
	 * Test verify_form() with a query-variable route.
	 *
	 * @param string $query_var Query variable.
	 *
	 * @dataProvider dp_test_verify_form_with_query_var_route
	 */
	public function test_verify_form_with_query_var_route( string $query_var ): void {
		$page_id = $this->factory()->post->create(
			[
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_name'   => 'hcaptcha-arbitrary-form',
			]
		);

		$query_value = 'page_id' === $query_var ? (string) $page_id : 'hcaptcha-arbitrary-form';

		$subject        = new AutoVerify();
		$canonical_path = $this->set_method_accessibility( $subject, 'get_target_key' )->invoke( $subject, get_permalink( $page_id ) );

		$registered_forms = $this->get_test_registered_forms();
		$action_forms     = $registered_forms[ array_key_first( $registered_forms ) ];

		$action_forms[0]['source'] = 'post:' . $page_id;
		$_GET[ $query_var ]        = $query_value;

		$this->assert_missing_widget_id_is_rejected(
			'/index.php?' . $query_var . '=' . $query_value,
			[ $canonical_path => $action_forms ]
		);
	}

	/**
	 * Data provider for test_verify_form_with_query_var_route().
	 *
	 * @return array
	 */
	public function dp_test_verify_form_with_query_var_route(): array {
		return [
			'page ID'   => [ 'page_id' ],
			'page name' => [ 'pagename' ],
		];
	}

	/**
	 * Test verify_form() rejects a request with an omitted registered input.
	 *
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function test_verify_form_when_registered_input_is_omitted(): void {
		$request_uri = $this->get_test_request_uri();

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = $request_uri;
		$_GET['rest_route']        = '/x';

		$_POST['hcap_hp_test'] = '';
		$_POST['hcap_hp_sig']  = wp_create_nonce( 'hcap_hp_test' );
		$this->prepare_widget_id();

		$die_arr    = [];
		$error_info = null;
		$expected   = [
			'Bad hCaptcha signature!',
			'hCaptcha',
			[
				'back_link' => true,
				'response'  => 403,
			],
		];

		set_transient( AutoVerify::TRANSIENT, $this->get_test_registered_forms() );

		add_filter(
			'wp_die_handler',
			static function ( $name ) use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);
		add_filter(
			'hcap_verify_request',
			static function ( $result, $deprecated, $info ) use ( &$error_info ) {
				$error_info = $info;

				return $result;
			},
			PHP_INT_MAX,
			3
		);

		$subject = new AutoVerify();
		$subject->verify();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::assertSame( [], $_POST );

		self::assertSame( $expected, $die_arr );
		self::assertSame( [ 'bad-signature' ], $error_info->codes );
		self::assertSame( [], $error_info->expected_id );
	}

	/**
	 * Test verify_form() defers an unmatched request to a dedicated verifier.
	 *
	 * @return void
	 */
	public function test_verify_form_defers_unmatched_request(): void {
		$request_uri = $this->get_test_request_uri();

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = $request_uri;
		$_POST['test_input']       = 'some input';

		set_transient( AutoVerify::TRANSIENT, $this->get_test_registered_forms() );
		add_filter( 'hcap_auto_verify_unmatched_form', '__return_null' );

		$subject = new AutoVerify();
		$subject->verify();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::assertSame( [ 'test_input' => 'some input' ], $_POST );
	}

	/**
	 * Test verify_form() when verify is successful.
	 */
	public function test_verify_form_when_success(): void {
		$request_uri       = $this->get_test_request_uri();
		$hcaptcha_response = 'some response';
		$expected          = [
			'test_input'         => 'some input',
			'hcap_hp_test'       => '',
			'hcap_hp_sig'        => wp_create_nonce( 'hcap_hp_test' ),
			'hcaptcha-widget-id' => $this->get_test_widget_id(),
			'hcaptcha_nonce'     => $this->get_test_nonce(),
			'h-captcha-response' => $hcaptcha_response,
			'hcap_fst_token'     => 'test_token',
		];

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = $request_uri;

		$_POST['test_input']   = 'some input';
		$_POST['hcap_hp_test'] = '';
		$_POST['hcap_hp_sig']  = wp_create_nonce( 'hcap_hp_test' );
		$this->prepare_widget_id();

		set_transient( AutoVerify::TRANSIENT, $this->get_test_registered_forms() );

		$this->prepare_verify_request( $hcaptcha_response );

		$subject = new AutoVerify();
		$subject->verify();

		$_POST[ HCAPTCHA_NONCE ] = $this->get_test_nonce();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::assertSame( $expected, $_POST );
	}

	/**
	 * Test verify_form() in admin.
	 */
	public function test_verify_form_in_admin(): void {
		set_current_screen( 'some-screen' );

		$subject = new AutoVerify();
		$subject->verify();
	}

	/**
	 * Test verify_form() in ajax.
	 */
	public function test_verify_form_in_ajax(): void {
		add_filter(
			'wp_doing_ajax',
			static function () {
				return true;
			}
		);

		$subject = new AutoVerify();
		$subject->verify();
	}

	/**
	 * Test verify_form() in the REST, case 3 and 4.
	 */
	public function test_verify_form_in_rest_case_3_and_4(): void {
		$old_wp_rewrite = $GLOBALS['wp_rewrite'];
		$request_uri    = rest_url();

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp_rewrite'] = null;

		try {
			$_SERVER['REQUEST_URI'] = $request_uri;
			$subject                = new AutoVerify();
			$subject->verify();
		} finally {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$GLOBALS['wp_rewrite'] = $old_wp_rewrite;
		}
	}

	/**
	 * Test get_entry().
	 *
	 * @return void
	 * @throws ReflectionException Reflection exception.
	 * @noinspection PhpArrayWriteIsNotUsedInspection
	 */
	public function test_get_entry(): void {
		$subject = new AutoVerify();
		$method  = $this->set_method_accessibility( $subject, 'get_entry' );

		$_POST = [
			'hcap_fst_token'     => 'token',
			'test_input'         => 'some input',
			'hcap_hp_test'       => '',
			'hcaptcha-widget-id' => 'widget-id',
			'h-captcha-response' => 'response',
			'hcaptcha_nonce'     => 'nonce',
			'_wp_http_referer'   => '/some-path/',
			'hcap_hp_sig'        => 'sig',
		];

		$expected_id = [
			'source'  => [ AutoVerify::class ],
			'form_id' => 0,
		];
		$actual      = $method->invoke( $subject, 'hcaptcha_nonce', 'hcaptcha_action', $expected_id );

		self::assertSame(
			[
				'nonce_name'         => 'hcaptcha_nonce',
				'nonce_action'       => 'hcaptcha_action',
				'h-captcha-response' => 'response',
				'data'               => [
					'test_input' => 'some input',
				],
				'expected_id'        => $expected_id,
			],
			$actual
		);
	}

	/**
	 * Assert that a missing widget ID is rejected.
	 *
	 * @param string $request_uri     Request URI.
	 * @param array  $registered_forms Registered forms.
	 */
	private function assert_missing_widget_id_is_rejected( string $request_uri, array $registered_forms ): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = $request_uri;

		$_POST['test_input'] = 'some input';

		set_transient( AutoVerify::TRANSIENT, $registered_forms );

		$die_arr  = [];
		$expected = [
			'Bad hCaptcha signature!',
			'hCaptcha',
			[
				'back_link' => true,
				'response'  => 403,
			],
		];

		add_filter(
			'wp_die_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$subject = new AutoVerify();
		$subject->verify();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::assertSame( [], $_POST );

		self::assertSame( $expected, $die_arr );
	}

	/**
	 * Get persisted registrations for one action.
	 *
	 * @param string $action Form action.
	 *
	 * @return array
	 */
	private function get_registered_action_forms( string $action ): array {
		return (array) get_option( 'hcaptcha_auto_verify_form_' . hash( 'sha256', $action ), [] );
	}

	/**
	 * A trusted actionless renderer cannot give another request path ownership.
	 *
	 * @param string $attribute Empty action representation.
	 * @dataProvider dp_audit_actionless
	 */
	public function test_audit_trusted_actionless_owner( string $attribute ): void {
		$this->set_permalink_structure( '/%postname%/' );
		$id = self::factory()->post->create(
			[
				'post_type' => 'page',
				'post_name' => 'trusted-owner',
			]
		);
		$this->go_to( get_permalink( $id ) );
		$subject = new AutoVerify();
		$subject->init();
		$content = apply_filters( 'the_content', str_replace( '<form method="post">', '<form method="post"' . $attribute . '>', $this->get_test_content() ) );
		self::assertCount( 1, $this->get_registered_action_forms( '/trusted-owner' ) );
		$_SERVER['REQUEST_URI'] = '/unrelated-handler/?page_id=' . $id;
		do_action( 'hcap_auto_verify_register', $content );
		self::assertSame( [], $this->get_registered_action_forms( '/unrelated-handler' ) );
		self::assertCount( 1, $this->get_registered_action_forms( '/trusted-owner' ) );
	}

	/**
	 * Browser-equivalent empty action attributes.
	 *
	 * @return array[]
	 */
	public function dp_audit_actionless(): array {
		return [
			'absent' => [ '' ],
			'spaces' => [ ' action="   "' ],
			'tab'    => [ " action=\"\t\"" ],
		];
	}

	/** Explicit targets of a trusted integration remain supported. */
	public function test_audit_trusted_explicit_target(): void {
		$subject = new AutoVerify();
		$subject->init();
		$_SERVER['REQUEST_URI'] = '/render-widget/';
		$content                = apply_filters( 'the_content', $this->get_test_content() );
		$content                = str_replace( '<form method="post">', '<form method="post" action="/shared-handler/">', $content );
		do_action( 'hcap_auto_verify_register', $content );
		self::assertCount( 1, $this->get_registered_action_forms( '/shared-handler' ) );
	}

	/** Bare index.php still submits the configured static front page's form. */
	public function test_audit_static_front_index_alias(): void {
		$id = self::factory()->post->create( [ 'post_type' => 'page' ] );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $id );
		$this->go_to( home_url( '/' ) );
		$subject = new AutoVerify();
		$subject->init();
		apply_filters( 'the_content', $this->get_test_content() );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = [ 'test_input' => 'value' ];
		$lookup                    = $this->set_method_accessibility( $subject, 'get_registered_form_for_request' );
		$_SERVER['REQUEST_URI']    = '/';
		self::assertIsArray( $lookup->invoke( $subject ) );
		$_SERVER['REQUEST_URI'] = '/index.php';
		self::assertIsArray( $lookup->invoke( $subject ) );
		$_SERVER['REQUEST_URI'] = '/index.php/';
		self::assertIsArray( $lookup->invoke( $subject ) );
		$_POST = [ 'unrelated_action' => 'value' ];
		self::assertNull( $lookup->invoke( $subject ) );
	}

	/** The earliest init verification must retain a CPT's saved ownership. */
	public function test_audit_unregistered_post_type(): void {
		$this->set_permalink_structure( '/%postname%/' );
		register_post_type(
			'hcap_early',
			[
				'public'  => true,
				'rewrite' => [ 'slug' => 'early-forms' ],
			]
		);
		flush_rewrite_rules( false );
		$id  = self::factory()->post->create(
			[
				'post_type' => 'hcap_early',
				'post_name' => 'contact',
			]
		);
		$url = get_permalink( $id );
		$this->go_to( $url );
		$subject = new AutoVerify();
		$subject->init();
		apply_filters( 'the_content', $this->get_test_content() );
		$lookup                    = $this->set_method_accessibility( $subject, 'get_registered_form_for_request' );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = [ 'test_input' => 'value' ];
		self::assertIsArray( $lookup->invoke( $subject ) );
		unregister_post_type( 'hcap_early' );
		self::assertIsArray( $lookup->invoke( $subject ) );
	}

	/**
	 * Retry native selector aliases as soon as the CPT registers, before its form handler.
	 *
	 * @param string $selector Native selector.
	 * @param bool   $body Select through the request body.
	 * @param bool   $valid Valid challenge control.
	 * @dataProvider dp_audit_cpt_aliases
	 */
	public function test_audit_cpt_init_alias( string $selector, bool $body, bool $valid ): void {
		$this->set_permalink_structure( '/%postname%/' );
		$definition = [
			'public'  => true,
			'rewrite' => [ 'slug' => 'early-forms' ],
		];
		register_post_type( 'hcap_early', $definition );
		flush_rewrite_rules( false );
		$id = self::factory()->post->create(
			[
				'post_type' => 'hcap_early',
				'post_name' => 'contact',
			]
		);
		$this->go_to( get_permalink( $id ) );
		$subject = Mockery::mock( AutoVerify::class )->makePartial();
		// A valid signed widget can identify and verify the form before its CPT becomes available.
		$subject->shouldReceive( 'verify' )->times( $valid ? 1 : 2 )->passthru();
		$subject->init();
		apply_filters( 'the_content', $this->get_test_content() );
		$form = $this->get_registered_action_forms( '/early-forms/contact' )[0];
		unregister_post_type( 'hcap_early' );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = '/index.php';
		$_GET                      = [];
		$_POST                     = [ 'test_input' => 'value' ];
		$selectors                 = [
			$selector   => (string) $id,
			'post_type' => 'hcap_early',
		];
		if ( $body ) {
			$_POST += $selectors;
		} else {
			$_GET                    = $selectors;
			$_SERVER['REQUEST_URI'] .= '?' . http_build_query( $selectors );
		}
		if ( $valid ) {
			$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $form['widget_id'];
			$_POST[ $form['args']['name'] ]        = wp_create_nonce( $form['args']['action'] );
			$this->prepare_verify_request( 'valid-cpt-alias' );
		}
		$status  = 0;
		$handled = 0;
		add_filter(
			'wp_die_handler',
			static function () use ( &$status ) {
				return static function ( $message, $title, $args ) use ( &$status ) {
					$status = $args['response'];
				};
			}
		);
		$previous                     = $GLOBALS['wp_filter']['init'];
		$GLOBALS['wp_filter']['init'] = new \WP_Hook(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate the native lifecycle under test.
		try {
			add_action( 'init', [ $subject, 'verify' ], -PHP_INT_MAX );
			add_action(
				'init',
				static function () {
					register_post_type( 'hcap_other_first', [ 'public' => true ] );
					register_post_type( 'hcap_other_second', [ 'public' => true ] );
				},
				5
			);
			add_action(
				'init',
				static function () use ( $definition ) {
					register_post_type( 'hcap_early', $definition );
				},
				10
			);
			add_action(
				'init',
				static function () {
					register_post_type( 'hcap_other_last', [ 'public' => true ] );
				},
				15
			);
			add_action(
				'init',
				static function () use ( &$handled ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Simulate the native side effect after the security gate.
					if ( ! empty( $_POST['test_input'] ) ) {
						++$handled;
					} },
				20
			);
			do_action( 'init' );
			self::assertSame( $valid ? 0 : 403, $status );
			self::assertSame( $valid ? 1 : 0, $handled );
			self::assertFalse( has_action( 'registered_post_type', [ $subject, 'verify_post_type' ] ) );
		} finally {
			$GLOBALS['wp_filter']['init'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the site's hooks.
			unregister_post_type( 'hcap_early' );
			unregister_post_type( 'hcap_other_first' );
			unregister_post_type( 'hcap_other_second' );
			unregister_post_type( 'hcap_other_last' );
		}
	}

	/**
	 * Native query and body selectors with a valid form control for each.
	 *
	 * @return array[]
	 */
	public function dp_audit_cpt_aliases(): array {
		return [
			'GET post'        => [ 'p', false, false ],
			'GET page'        => [ 'page_id', false, false ],
			'POST post'       => [ 'p', true, false ],
			'valid GET post'  => [ 'p', false, true ],
			'valid GET page'  => [ 'page_id', false, true ],
			'valid POST post' => [ 'p', true, true ],
		];
	}

	/** A deferred lookup must leave an unrelated POST available to its native handler. */
	public function test_audit_cpt_retry_preserves_other_post(): void {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = '/unrelated-handler';
		$_GET                      = [];
		$_POST                     = [ 'unrelated_action' => 'original-value' ];
		$subject                   = Mockery::mock( AutoVerify::class )->makePartial();
		$subject->shouldReceive( 'verify' )->once()->passthru();
		$subject->init();
		$subject->verify();
		self::assertFalse( has_action( 'registered_post_type', [ $subject, 'verify_post_type' ] ) );
		register_post_type( 'hcap_unrelated', [ 'public' => true ] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Assert the original request remains available to its handler.
		self::assertSame( [ 'unrelated_action' => 'original-value' ], $_POST );
		unregister_post_type( 'hcap_unrelated' );
	}

	/** Native visual Text widgets run a different output filter than block widgets. */
	public function test_audit_classic_text_widget(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$id = self::factory()->post->create(
			[
				'post_type' => 'page',
				'post_name' => 'text-widget',
			]
		);
		$this->go_to( get_permalink( $id ) );
		$subject = new AutoVerify();
		$subject->init();
		$widget = new \WP_Widget_Text();
		ob_start();
		$widget->widget(
			[
				'before_widget' => '',
				'after_widget'  => '',
			],
			[
				'title'  => '',
				'text'   => $this->get_test_content(),
				'filter' => true,
				'visual' => true,
			]
		);
		$html = ob_get_clean();
		self::assertStringContainsString( 'hcaptcha-widget-id', $html );
		self::assertCount( 1, $this->get_registered_action_forms( '/text-widget' ) );
	}

	/** Missing arbitrary action paths must not accumulate shared negative-cache keys. */
	public function test_audit_missing_path_cache(): void {
		$subject = new AutoVerify();
		$subject->init();
		$_SERVER['REQUEST_URI'] = '/registered-control';
		apply_filters( 'the_content', $this->get_test_content() );
		$_POST  = [ 'test_input' => 'value' ];
		$lookup = $this->set_method_accessibility( $subject, 'get_registered_form' );
		self::assertIsArray( $lookup->invoke( $subject, '/registered-control' ) );
		$before = (array) wp_cache_get( 'notoptions', 'options' );
		foreach ( range( 1, 25 ) as $index ) {
			self::assertNull( $lookup->invoke( $subject, '/unregistered-probe-' . $index ) );
		}
		$after = (array) wp_cache_get( 'notoptions', 'options' );
		self::assertSame( $before, $after );
	}

	/** WordPress strips the site's directory prefix without a case distinction. */
	public function test_audit_site_directory_case(): void {
		$previous = get_option( 'home' );
		update_option( 'home', untrailingslashit( $previous ) . '/blog' );
		try {
			$subject = new AutoVerify();
			$path    = $this->set_method_accessibility( $subject, 'get_path' );
			self::assertSame( '/blog/Contact', $path->invoke( $subject, '/blog/Contact' ) );
			self::assertSame( '/blog/Contact', $path->invoke( $subject, '/BLOG/Contact' ) );
			self::assertSame( '/blog/Contact', $path->invoke( $subject, '/bLoG/Contact' ) );
			self::assertSame( '/blogger/Contact', $path->invoke( $subject, '/blogger/Contact' ) );
		} finally {
			update_option( 'home', $previous );
		}
	}

	/**
	 * Get test request URI.
	 *
	 * @return string
	 */
	private function get_test_request_uri(): string {
		return '/hcaptcha-arbitrary-form/?some_argument=22';
	}

	/**
	 * Get test nonce.
	 *
	 * @return string
	 */
	private function get_test_nonce(): string {
		return '5e9f1e63ed';
	}

	/**
	 * Prepare widget id.
	 */
	private function prepare_widget_id(): void {
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $this->get_test_widget_id();
	}

	/**
	 * Get test widget id.
	 *
	 * @return string
	 */
	private function get_test_widget_id(): string {
		return HCaptcha::widget_id_value(
			[
				'source'  => [ AutoVerify::class ],
				'form_id' => 0,
			]
		);
	}

	/**
	 * Get test content.
	 *
	 * @return string
	 */
	private function get_test_content(): string {
		return '
<form method="post">
	<input type="text" name="test_input" id="test_input">
	<input type="submit" value="Send">
	[hcaptcha auto="true"]
</form>

<form role="search" method="get" action="http://test.test/"
	  class="wp-block-search__button-outside wp-block-search__text-button wp-block-search">
	<label for="wp-block-search__input-1" class="wp-block-search__label">Search</label>
	<div class="wp-block-search__inside-wrapper">
		<input type="search" id="wp-block-search__input-1"
			   class="wp-block-search__input" name="s" value="" placeholder=""
			   required/>
		<button type="submit" class="wp-block-search__button ">Search</button>
	</div>
</form>
';
	}

	/**
	 * Get registered forms.
	 *
	 * @return string[][][]
	 */
	private function get_test_registered_forms(): array {
		$source      = $this->get_test_request_uri();
		$request_uri = wp_parse_url( $source, PHP_URL_PATH );
		$args        = [
			'auto'          => true,
			'action'        => 'hcaptcha_action',
			'name'          => 'hcaptcha_nonce',
			'sign'          => '',
			'ajax'          => false,
			'force'         => false,
			'theme'         => 'light',
			'size'          => 'normal',
			'widget_params' => [],
			'id'            => [
				'source'  => [ AutoVerify::class ],
				'form_id' => 0,
			],
			'protect'       => true,
			'mandatory'     => false,
			'nonce_referer' => true,
		];

		return [
			untrailingslashit( $request_uri ) =>
				[
					[
						'inputs'    => [
							'test_input',
						],
						'args'      => $args,
						'widget_id' => $this->get_test_widget_id(),
						'source'    => untrailingslashit( $request_uri ),
					],
				],
		];
	}

	/** Unknown widget paths cannot grow storage or displace previously protected forms. */
	public function test_widget_path_budget(): void {
		global $wp_query;

		$subject = new AutoVerify();
		$subject->init();
		$content                = $this->get_test_content();
		$_SERVER['REQUEST_URI'] = '/known-search';
		apply_filters( 'the_content', $content );
		self::assertCount( 1, $this->get_registered_action_forms( '/known-search' ) );

		$old                    = $wp_query->is_404;
		$wp_query->is_404       = true;
		$_SERVER['REQUEST_URI'] = '/missing-search';
		apply_filters( 'the_content', $content );
		$wp_query->is_404 = $old;
		self::assertEmpty( $this->get_registered_action_forms( '/missing-search' ) );

		update_option( 'hcaptcha_auto_verify_form_paths', array_fill( 0, 256, true ), false );
		$_SERVER['REQUEST_URI'] = '/new-search';
		apply_filters( 'the_content', $content );
		self::assertEmpty( $this->get_registered_action_forms( '/new-search' ) );
		self::assertCount( 1, $this->get_registered_action_forms( '/known-search' ) );
	}

	/**
	 * Test a form on a page without a post with different answers of the database to the request of a lock.
	 *
	 * @param string $answer     SQL query giving the answer.
	 * @param int    $registered Number of registered forms.
	 *
	 * @dataProvider dp_test_widget_path_lock
	 */
	public function test_widget_path_lock( string $answer, int $registered ): void {
		add_filter(
			'query',
			static function ( $query ) use ( $answer ) {
				return false === strpos( $query, 'GET_LOCK' ) ? $query : $answer;
			}
		);

		$subject = new AutoVerify();
		$subject->init();

		$_SERVER['REQUEST_URI'] = '/known-search';
		apply_filters( 'the_content', $this->get_test_content() );

		self::assertCount( $registered, $this->get_registered_action_forms( '/known-search' ) );
	}

	/**
	 * Data provider for test_widget_path_lock().
	 *
	 * @return array
	 */
	public static function dp_test_widget_path_lock(): array {
		return [
			'acquired'                  => [ 'SELECT 1', 1 ],
			'taken by another request'  => [ 'SELECT 0', 0 ],
			'error'                     => [ 'SELECT NULL', 1 ],
			'SQLite, without the locks' => [ "SELECT '1=1'", 1 ],
		];
	}

	/**
	 * A form in a widget on a list of posts is verified, wherever it is sent.
	 *
	 * @param string $request_uri Address that the form is sent to.
	 * @param string $widget_id   Submitted widget ID, empty for the ID of the form.
	 * @param string $response    Submitted hCaptcha response.
	 * @param string $expected    Expected error message.
	 *
	 * @dataProvider dp_test_widget_on_list_of_posts
	 */
	public function test_widget_on_list_of_posts( string $request_uri, string $widget_id, string $response, string $expected ): void {
		$category = self::factory()->category->create( [ 'slug' => 'some-category' ] );

		self::factory()->post->create_many( 2, [ 'post_category' => [ $category ] ] );
		wp_set_current_user( self::factory()->user->create() );
		$this->go_to( get_category_link( $category ) );

		$subject = new AutoVerify();

		$subject->init();

		$form = apply_filters(
			'widget_block_content',
			'<form method="post"><input type="text" name="email">[hcaptcha auto="true" name="some_name" action="some_action"]</form>',
			[],
			Mockery::mock( 'WP_Widget_Block' )
		);

		self::assertSame( 1, preg_match( '/name="hcaptcha-widget-id"\s+value="(.+?)"/', $form, $matches ) );

		if ( $response ) {
			$this->prepare_verify_request( $response );
		}

		$_SERVER['REQUEST_METHOD']   = 'POST';
		$_SERVER['REQUEST_URI']      = $request_uri;
		$_POST['email']              = 'visitor@test.test';
		$_POST['hcaptcha-widget-id'] = $widget_id ?: $matches[1];

		$post    = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$message = '';

		add_filter(
			'wp_die_handler',
			static function () use ( &$message ) {
				return static function ( $error ) use ( &$message ) {
					$message = $error;
				};
			}
		);

		$subject->verify();

		self::assertSame( $expected, $message );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::assertSame( $expected ? [] : $post, $_POST );
	}

	/**
	 * Data provider for test_widget_on_list_of_posts().
	 *
	 * @return array
	 */
	public function dp_test_widget_on_list_of_posts(): array {
		$empty = 'Please complete the hCaptcha.';
		$other = HCaptcha::widget_id_value( [ 'source' => [ 'some/plugin.php' ] ] );

		return [
			'the same list'            => [ '/category/some-category/', '', '', $empty ],
			'search results'           => [ '/?s=text', '', '', $empty ],
			'404 page'                 => [ '/missing/page/', '', '', $empty ],
			'solved'                   => [ '/category/some-category/', '', 'some response', '' ],
			'widget of another plugin' => [ '/category/some-category/', $other, '', '' ],
			'forged widget'            => [ '/category/some-category/', 'some-id', '', '' ],
		];
	}

	/** Only the configured front page may claim the plain home action. */
	public function test_static_front_page_registration(): void {
		$content = $this->get_test_content();
		$page    = self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_content' => $content,
			]
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page );
		$this->go_to( home_url( '/' ) );
		$subject = new AutoVerify();
		$subject->init();
		apply_filters( 'the_content', $content );
		self::assertCount( 1, $this->get_registered_action_forms( '/' ) );

		$owns = $this->set_method_accessibility( $subject, 'owns_action' );
		self::assertFalse( $owns->invoke( $subject, 'post:' . $page, '/wp-login.php' ) );
		self::assertFalse( $owns->invoke( $subject, 'post:' . self::factory()->post->create(), '/' ) );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = [ 'test_input' => 'value' ];
		$status                    = 0;
		add_filter(
			'wp_die_handler',
			static function () use ( &$status ) {
				return static function ( $message, $title, $args ) use ( &$status ) {
					$status = $args['response'];
				};
			}
		);
		$subject->verify();
		self::assertSame( 403, $status );

		update_option( 'show_on_front', 'posts' );
		self::assertFalse( $owns->invoke( $subject, 'post:' . $page, '/' ) );
	}

	/**
	 * A form on the static front page must not claim requests of other handlers to the site address.
	 *
	 * @param string $form     Form fields.
	 * @param string $query    Request query.
	 * @param array  $post     Submitted data.
	 * @param array  $files    Uploaded files.
	 * @param string $source   Source of the submitted widget, if any.
	 * @param int    $expected Expected response code, 0 when the request is not claimed.
	 *
	 * @dataProvider dp_test_static_front_page_requests
	 * @noinspection PhpArrayWriteIsNotUsedInspection
	 */
	public function test_static_front_page_requests( string $form, string $query, array $post, array $files, string $source, int $expected ): void {
		$content = '<form method="post" name="contact">' . $form . '[hcaptcha auto="true"]</form>';
		$page    = self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_content' => $content,
			]
		);

		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page );
		$this->go_to( home_url( '/' ) );

		$subject = new AutoVerify();

		$subject->init();
		apply_filters( 'the_content', $content );
		self::assertCount( 1, $this->get_registered_action_forms( '/' ) );

		if ( $source ) {
			$post['hcaptcha-widget-id'] = HCaptcha::widget_id_value(
				[
					'source'  => [ $source ],
					'form_id' => $page,
				]
			);
			$post['h-captcha-response'] = 'some response';
		}

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = '/?' . $query;
		$_POST                     = $post;
		$_FILES                    = $files;
		$status                    = 0;

		wp_parse_str( $query, $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		add_filter(
			'wp_die_handler',
			static function () use ( &$status ) {
				return static function ( $message, $title, $args ) use ( &$status ) {
					$status = $args['response'];
				};
			}
		);

		$subject->verify();

		$_GET   = [];
		$_FILES = [];

		self::assertSame( $expected, $status );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::assertSame( $expected ? [] : $post, $_POST );
	}

	/**
	 * Data provider for test_static_front_page_requests().
	 *
	 * @return array
	 */
	public function dp_test_static_front_page_requests(): array {
		$form     = '
<input type="hidden" name="contact_action" value="send">
<input type="text" name="contact[email]">
<textarea name=\'your message\'></textarea>
<select name=topic><option>1</option></select>
<input type="file" name="docs[]">
<button name="send_contact">Send</button>
';
		$checkout = [
			'billing_email'                      => 'buyer@test.test',
			'woocommerce-process-checkout-nonce' => 'nonce',
			'_wp_http_referer'                   => '/checkout/',
		];

		return [
			'WooCommerce AJAX'                      => [ $form, 'wc-ajax=add_to_cart', [ 'product_id' => '5' ], [], '', 0 ],
			'WooCommerce checkout with own widget'  => [ $form, 'wc-ajax=checkout', $checkout, [], 'woocommerce/woocommerce.php', 0 ],
			'WooCommerce API with a JSON body'      => [ $form, 'wc-api=webhook', [], [], '', 0 ],
			'Gravity Forms upload'                  => [ $form, 'gf_page=upload', [ 'form_id' => '1' ], [ 'file' => [ 'name' => 'a.txt' ] ], '', 0 ],
			'Hidden field'                          => [ $form, '', [ 'contact_action' => 'send' ], [], '', 403 ],
			'Part of an array field'                => [ $form, '', [ 'contact' => [ 'name' => 'some' ] ], [], '', 403 ],
			'Textarea'                              => [ $form, '', [ 'your_message' => 'some' ], [], '', 403 ],
			'Select'                                => [ $form, '', [ 'topic' => '1' ], [], '', 403 ],
			'Button'                                => [ $form, '', [ 'send_contact' => '' ], [], '', 403 ],
			'File'                                  => [ $form, '', [], [ 'docs' => [ 'name' => [ 'a.txt' ] ] ], '', 403 ],
			'Field in the query'                    => [ $form, 'topic=1', [], [], '', 403 ],
			'Field with WooCommerce AJAX parameter' => [ $form, 'wc-ajax=add_to_cart', [ 'topic' => '1' ], [], '', 403 ],
			'Field with a widget of another form'   => [ $form, '', [ 'topic' => '1' ], [], 'woocommerce/woocommerce.php', 403 ],
			'Widget without fields'                 => [ $form, '', [], [], AutoVerify::class, 403 ],
			'Form without named fields'             => [ '<button>Like</button>', 'wc-ajax=add_to_cart', [ 'product_id' => '5' ], [], '', 403 ],
		];
	}
}
