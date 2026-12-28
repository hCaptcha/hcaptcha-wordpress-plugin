<?php
/**
 * LearnPress login tests.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\LearnPress;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\LearnPress\Checkout;
use HCaptcha\LearnPress\Login;
use HCaptcha\LearnPress\Register;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use WP_Error;
use WP_REST_Request;

/**
 * Test LearnPress JWT login verification.
 *
 * @group learn-press
 */
class LoginTest extends HCaptchaWPTestCase {

	/**
	 * Only a challenge supplied by the current token request can authorize login.
	 */
	public function test_jwt_login_verification(): void {
		foreach ( [ '/learnpress/v1/token', '/lp/v2/auth/token' ] as $route ) {
			$this->check_issuer( $route );
		}
	}

	/**
	 * Exercise both credential issuers without accepting the outer request's proof.
	 *
	 * @param string $route Token route.
	 */
	private function check_issuer( string $route ): void {
		$subject = new Login();
		$request = new WP_REST_Request( 'POST', $route );
		$prior   = new WP_Error( 'earlier_error' );
		self::assertSame( 10, has_filter( 'rest_request_before_callbacks', [ $subject, 'verify_token_request' ] ) );
		self::assertSame( $prior, $subject->verify_token_request( $prior, [], $request ) );
		self::assertNull( $subject->verify_token_request( null, [], new WP_REST_Request( 'POST', $route . '/validate' ) ) );

		$this->prepare_verify_post( 'hcaptcha_login_nonce', 'hcaptcha_login' );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'learnpress/learnpress.php' ],
				'form_id' => 'login',
			]
		);
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Check isolation from the signed outer form fixture.
		$original = $_POST;
		$result   = $subject->verify_token_request( null, [], $request );
		self::assertWPError( $result );
		self::assertSame( 'invalid_hcaptcha', $result->get_error_code() );
		self::assertSame( $original, $_POST );

		$request->set_body_params( $original );
		self::assertNull( $subject->verify_token_request( null, [], $request ) );
		self::assertSame( $original, $_POST );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * The site owner can let a trusted application in with the documented filter.
	 *
	 * @param string $form_id   Form allowed by the site owner.
	 * @param bool   $logged_in Whether the application has already got a token of the user.
	 * @param array  $allowed   Routes open to the application.
	 *
	 * @dataProvider dp_test_trusted_application
	 */
	public function test_trusted_application( string $form_id, bool $logged_in, array $allowed ): void {
		$forms = [];

		add_filter(
			'hcap_protect_form',
			static function ( $value, $source, $id ) use ( $form_id, &$forms ) {
				$forms[] = [ $source, $id ];

				return $id !== $form_id && $value;
			},
			10,
			3
		);

		if ( $logged_in ) {
			wp_set_current_user( $this->factory()->user->create() );
		}

		$login    = new Login();
		$register = new Register();
		$checkout = new Checkout();
		$source   = [ 'learnpress/learnpress.php' ];
		$routes   = [
			'/learnpress/v1/token'                        => [ [ $login, 'verify_token_request' ], 'login' ],
			'/lp/v2/auth/token'                           => [ [ $login, 'verify_token_request' ], 'login' ],
			'/learnpress/v1/token/register'               => [ [ $register, 'verify_rest' ], 'register' ],
			'/learnpress/v1/checkout'                     => [ [ $checkout, 'verify_rest' ], 'checkout' ],
			'/learnpress/v1/checkout/paypal/create-order' => [ [ $checkout, 'verify_rest' ], 'checkout' ],
		];
		$open     = [];

		foreach ( $routes as $route => [ $callback, $id ] ) {
			$forms  = [];
			$result = $callback( null, [], new WP_REST_Request( 'POST', $route ) );

			self::assertContains( [ $source, $id ], $forms );

			if ( null === $result ) {
				$open[] = $route;
				continue;
			}

			self::assertSame( 'invalid_hcaptcha', $result->get_error_code() );
		}

		self::assertSame( $allowed, $open );

		// Other requests do not concern the owner's filter.
		$forms = [];

		self::assertNull( $login->verify_token_request( null, [], new WP_REST_Request( 'POST', '/wp/v2/posts' ) ) );
		self::assertNull( $register->verify_rest( null, [], new WP_REST_Request( 'POST', '/wp/v2/posts' ) ) );
		self::assertSame( [], $forms );
	}

	/**
	 * Data provider for test_trusted_application().
	 *
	 * @return array
	 */
	public function dp_test_trusted_application(): array {
		$login    = [ '/learnpress/v1/token', '/lp/v2/auth/token' ];
		$checkout = [ '/learnpress/v1/checkout', '/learnpress/v1/checkout/paypal/create-order' ];

		return [
			'nothing allowed'            => [ '', false, [] ],
			'nothing allowed, logged in' => [ '', true, [] ],
			'login'                      => [ 'login', false, $login ],
			'registration'               => [ 'register', false, [ '/learnpress/v1/token/register' ] ],
			'checkout, logged in'        => [ 'checkout', true, $checkout ],
		];
	}

	/**
	 * Honor the configured login threshold.
	 */
	public function test_jwt_login_below_threshold(): void {
		add_filter( 'hcap_login_limit_exceeded', '__return_false' );
		$request = new WP_REST_Request( 'POST', '/learnpress/v1/token' );
		self::assertNull( ( new Login() )->verify_token_request( null, [], $request ) );
		$request->set_route( '/lp/v2/auth/token' );
		self::assertNull( ( new Login() )->verify_token_request( null, [], $request ) );
	}
}
