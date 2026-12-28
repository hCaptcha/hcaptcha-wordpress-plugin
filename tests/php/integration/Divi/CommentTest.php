<?php
/**
 * CommentTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\Divi;

use HCaptcha\Divi\Comment;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use HCaptcha\WP\Comment as WPComment;

/**
 * Class CommentTest.
 *
 * @group divi
 */
class CommentTest extends HCaptchaPluginWPTestCase {

	/**
	 * Theme stylesheet slug.
	 *
	 * @var string
	 */
	protected static string $theme = 'Divi';

	/**
	 * Live Divi shortcode modules used by the test.
	 *
	 * @var array<string, string>
	 */
	protected static array $theme_shortcode_classes = [
		'et_pb_comments' => 'ET_Builder_Module_Comments',
	];

	/**
	 * Expected incorrect usage notices caused by the late theme load.
	 *
	 * @var string[]
	 */
	protected static array $theme_expected_incorrect_usage = [ "add_theme_support( 'title-tag' )" ];

	/**
	 * Test constructor and init_hooks().
	 *
	 * @return void
	 */
	public function test_constructor_and_init_hooks(): void {
		$subject = new Comment();
		$html    = '<form><button name="submit" id="et_pb_submit"></button></form>';
		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress block name.
		$output = apply_filters( 'render_block_divi/comments', $html );
		self::assertSame( 1, substr_count( $subject->add_captcha( $output ), 'name="hcaptcha_comment_nonce"' ) );

		self::assertTrue( function_exists( 'et_setup_builder' ) );
		self::assertNotFalse( has_action( 'init', 'et_setup_builder' ) );
		self::assertTrue( class_exists( 'ET_Builder_Module_Comments' ) );
		self::assertTrue( shortcode_exists( 'et_pb_comments' ) );
		self::assertSame( 10, has_filter( Comment::TAG . '_shortcode_output', [ $subject, 'add_captcha' ] ) );
	}

	/**
	 * The page address stays intact in the widget inserted into the comment form.
	 */
	public function test_add_captcha_on_page_with_references(): void {
		$this->open_page_with_references();

		$button = '<button name="submit" id="et_pb_submit"></button>';
		$output = ( new Comment() )->add_captcha( "<form>$button</form>" );

		self::assertStringContainsString( wp_referer_field( false ), $output );
		self::assertStringEndsWith( "\n$button</form>", $output );
	}

	/**
	 * Test the live Divi Comments module.
	 *
	 * @return void
	 */
	public function test_live_comments_module(): void {
		$post_id = $this->factory()->post->create(
			[
				'post_status'    => 'publish',
				'comment_status' => 'open',
			]
		);

		$this->go_to( get_permalink( $post_id ) );
		update_option( 'hcaptcha_settings', [ 'divi_status' => [ 'comment' ] ] );
		hcaptcha()->init_hooks();

		new Comment();

		self::assertTrue( shortcode_exists( 'et_pb_comments' ) );

		$output = do_shortcode( '[et_pb_comments][/et_pb_comments]' );

		self::assertStringContainsString( 'et_pb_comments_module', $output );
		self::assertStringContainsString( 'id="commentform"', $output );
		self::assertStringContainsString( '<h-captcha', $output );
		self::assertStringContainsString( 'name="hcaptcha_comment_nonce"', $output );
		self::assertStringContainsString( "name='comment_post_ID' value='$post_id'", $output );
	}

	/**
	 * The form of the Comments module always has one widget, another form only when WordPress comments are protected.
	 *
	 * @param bool $wp_active   Whether WordPress comments are protected.
	 * @param bool $divi_active Whether Divi comments are protected.
	 *
	 * @return void
	 *
	 * @dataProvider dp_test_live_forms_on_same_page
	 */
	public function test_live_forms_on_same_page( bool $wp_active, bool $divi_active ): void {
		$post_id = $this->factory()->post->create( [ 'comment_status' => 'open' ] );
		$classes = $this->get_protected_property( hcaptcha(), 'loaded_classes' );

		$this->go_to( get_permalink( $post_id ) );
		update_option(
			'hcaptcha_settings',
			[
				'wp_status'   => $wp_active ? [ 'comment' ] : [],
				'divi_status' => $divi_active ? [ 'comment' ] : [],
			]
		);
		hcaptcha()->init_hooks();

		$comment_classes = array_merge(
			$divi_active ? [ Comment::class => new Comment() ] : [],
			[ WPComment::class => new WPComment() ]
		);
		$this->set_protected_property( hcaptcha(), 'loaded_classes', $comment_classes + array_diff_key( $classes, [ Comment::class => true ] ) );

		$module = do_shortcode( '[et_pb_comments][/et_pb_comments]' );

		// Divi leaves its submit button to the next forms.
		ob_start();
		comment_form( [], $post_id );
		$form = ob_get_clean();

		$this->set_protected_property( hcaptcha(), 'loaded_classes', $classes );

		self::assertSame( 1, substr_count( $module, '<h-captcha' ) );
		self::assertStringContainsString( HCaptcha::get_signature( WPComment::class, $post_id, true ), $module );
		self::assertStringContainsString( 'id="et_pb_submit"', $form );
		self::assertSame( (int) $wp_active, substr_count( $form, '<h-captcha' ) );
		self::assertStringContainsString( HCaptcha::get_signature( WPComment::class, $post_id, $wp_active ), $form );
	}

	/**
	 * Data provider for test_live_forms_on_same_page().
	 *
	 * @return array
	 */
	public function dp_test_live_forms_on_same_page(): array {
		return [
			'only Divi comments are protected'      => [ false, true ],
			'only WordPress comments are protected' => [ true, false ],
			'both are protected'                    => [ true, true ],
		];
	}

	/**
	 * Test add_captcha() when the output is not a string.
	 *
	 * @return void
	 */
	public function test_add_captcha_when_output_is_not_a_string(): void {
		$output = [ 'some string' ];

		$subject = new Comment();

		self::assertSame( $output, $subject->add_captcha( $output, Comment::TAG ) );
	}

	/**
	 * Test add_captcha() when the output already has hCaptcha.
	 *
	 * @return void
	 */
	public function test_add_captcha_when_output_has_hcaptcha(): void {
		$output = 'some output with h-captcha attr';

		$subject = new Comment();

		self::assertSame( $output, $subject->add_captcha( $output, Comment::TAG ) );
	}

	/**
	 * Test add_captcha() in the live Divi frontend builder state.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_add_captcha_in_frontend_builder(): void {
		$output  = 'some string';
		$subject = new class() extends Comment {
			/** Simulate the frontend builder without changing Divi's static state. */
			protected function is_frontend_builder(): bool {
				return true;
			}
		};

		self::assertSame( $output, $subject->add_captcha( $output, Comment::TAG ) );
	}
}
