<?php
/**
 * PasswordProtectedTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\WP;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use HCaptcha\WP\PasswordProtected;
use WP_Post;

/**
 * Class PasswordProtectedTest.
 *
 * @group wp-password-protected
 * @group wp
 */
class PasswordProtectedTest extends HCaptchaWPTestCase {

	/**
	 * Tear down the test.
	 */
	public function tearDown(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		unset( $_SERVER['REQUEST_URI'], $_GET['action'], $_POST['post_password'] );

		parent::tearDown();
	}

	/**
	 * Test constructor and init_hooks().
	 */
	public function test_constructor_and_init_hooks(): void {
		$subject = new PasswordProtected();

		self::assertSame(
			PHP_INT_MAX,
			has_filter( 'the_password_form', [ $subject, 'add_captcha' ] )
		);
		self::assertSame(
			10,
			has_action( 'login_form_postpass', [ $subject, 'verify' ] )
		);
	}

	/**
	 * Preserve auth cookie decisions when WordPress passes session context.
	 */
	public function test_clear_proof_preserves_cookie_decision_with_session_context(): void {
		$subject = new PasswordProtected();

		self::assertTrue( $subject->clear_proof_if_allowed( true, 1 ) );
		self::assertFalse( $subject->clear_proof_if_allowed( false, 0, 0, 1 ) );
	}

	/**
	 * Test add_captcha().
	 */
	public function test_add_captcha(): void {
		$this->open_page_with_references();

		$output = '<p class="post-password-message">This content is password protected. Please enter a password to view.</p>
	<form action="https://test.test/wp-login.php?action=postpass" class="post-password-form" method="post">
	<label class="post-password-form__label" for="pwbox-2478">Password</label><input class="post-password-form__input" name="post_password" id="pwbox-2478" type="password" spellcheck="false" size="20" /><input type="submit" class="post-password-form__submit" name="Submit" value="Enter" /></form>
	';

		$post = new WP_Post( (object) [] );

		$search    = '</form>';
		$args      = [
			'action' => 'hcaptcha_password_protected',
			'name'   => 'hcaptcha_password_protected_nonce',
			'id'     => [
				'source'  => [ 'WordPress' ],
				'form_id' => 'password_protected',
			],
		];
		$hcap_form = $this->get_hcap_form( $args );
		$replace   = $hcap_form . $search;
		$expected  = str_replace( $search, $replace, $output );

		$subject = new PasswordProtected();

		self::assertSame( $expected, $subject->add_captcha( $output, $post ) );
	}

	/**
	 * Test verify().
	 */
	public function test_verify(): void {
		$_POST['post_password'] = '123';

		$this->prepare_verify_post( 'hcaptcha_password_protected_nonce', 'hcaptcha_password_protected' );
		$this->prepare_widget_id();

		$subject = new PasswordProtected();

		$subject->verify();
	}

	/**
	 * Test verify() not verified.
	 *
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function test_verify_not_verified(): void {
		$die_arr                = [];
		$expected               = [
			'The hCaptcha is invalid.',
			'hCaptcha',
			[
				'back_link' => true,
				'response'  => 303,
			],
		];
		$_POST['post_password'] = '123';

		$this->prepare_verify_post( 'hcaptcha_password_protected_nonce', 'hcaptcha_password_protected', false );
		$this->prepare_widget_id();

		$subject = new PasswordProtected();

		add_filter(
			'wp_die_handler',
			static function ( $name ) use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$subject->verify();

		self::assertSame( $expected, $die_arr );
	}

	/**
	 * Test verify() when widget id is bad.
	 *
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function test_verify_bad_widget_id(): void {
		$die_arr                = [];
		$expected               = [
			'Bad hCaptcha signature!',
			'hCaptcha',
			[
				'back_link' => true,
				'response'  => 303,
			],
		];
		$_POST['post_password'] = '123';

		$this->prepare_verify_post( 'hcaptcha_password_protected_nonce', 'hcaptcha_password_protected' );
		$this->prepare_widget_id(
			[
				'source'  => [ 'woocommerce/woocommerce.php' ],
				'form_id' => 'password_protected',
			]
		);

		$subject = new PasswordProtected();

		add_filter(
			'wp_die_handler',
			static function ( $name ) use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$subject->verify();

		self::assertSame( $expected, $die_arr );
	}

	/**
	 * Prepare widget id.
	 *
	 * @param array $id The hCaptcha widget id.
	 */
	private function prepare_widget_id( array $id = [] ): void {
		$id = $id ?: [
			'source'  => [ 'WordPress' ],
			'form_id' => 'password_protected',
		];

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $id );
	}

	/** Only the rejected request loses its matched route before Allow is computed. */
	public function test_clear_denied_route(): void {
		$subject = new PasswordProtected();
		$request = new \WP_REST_Request( 'GET', '/wp/v2/posts/1' );
		$request->set_param( 'password', 'example' );
		$handler = [ 'callback' => [ new \WP_REST_Posts_Controller( 'post' ), 'get_item' ] ];
		$error   = $subject->reject_rest_password( null, $handler, $request );
		self::assertWPError( $error );
		$response = rest_convert_error_to_response( $error );
		$response->set_matched_route( '/wp/v2/posts/1' );
		$subject->clear_denied_route( $response, null, clone $request );
		self::assertNotEmpty( $response->get_matched_route() );
		$subject->clear_denied_route( $response, null, $request );
		self::assertSame( '', $response->get_matched_route() );
		self::assertSame( 403, $response->get_status() );
	}
}
