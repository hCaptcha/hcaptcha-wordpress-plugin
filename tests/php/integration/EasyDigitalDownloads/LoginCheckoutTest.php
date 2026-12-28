<?php
/**
 * LoginCheckoutTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\EasyDigitalDownloads;

use HCaptcha\EasyDigitalDownloads\Checkout;
use HCaptcha\EasyDigitalDownloads\Login;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use tad\FunctionMocker\FunctionMocker;
use RuntimeException;

/**
 * Test the Easy Digital Downloads checkout login integration.
 *
 * @group easy-digital-downloads
 */
class LoginCheckoutTest extends HCaptchaWPTestCase {
	/**
	 * Set up the test.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function setUp(): void {
		parent::setUp();

		hcaptcha()->settings()->set( 'easy_digital_downloads_status', [ 'login' ] );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
		if ( function_exists( 'edd_clear_errors' ) ) {
			edd_clear_errors();
		}
	}

	/** The checkout login adapter must be present before the first AJAX switch. */
	public function test_checkout_registration_with_login_link(): void {
		$subject = new Login();
		FunctionMocker::replace( '\HCaptcha\EasyDigitalDownloads\edd_get_option', 'both' );
		hcaptcha()->form_shown = false;
		do_action( 'edd_register_fields_before' );
		self::assertTrue( hcaptcha()->form_shown );
		self::assertTrue( wp_script_is( 'hcaptcha-easy-digital-downloads' ) );
		self::assertSame( 0, $subject->delay_api( 2000 ) );
	}

	/**
	 * The native checkout login hook displays its own challenge.
	 */
	public function test_checkout_login_form_contains_hcaptcha(): void {
		$subject = new Login();
		ob_start();
		do_action( 'edd_checkout_login_fields_after' );
		$output = (string) ob_get_clean();

		self::assertStringContainsString( 'hcaptcha_easy_digital_downloads_login_nonce', $output );
		self::assertStringContainsString( 'name="hcaptcha-widget-id"', $output );
		self::assertTrue( wp_script_is( 'hcaptcha-easy-digital-downloads' ) );
		self::assertSame( 0, $subject->delay_api( 2000 ) );
	}

	/**
	 * Native checkout login routes reject a password attempt without proof.
	 *
	 * @dataProvider dp_checkout_login_routes
	 *
	 * @param string $hook Native route action.
	 * @param array  $post Native login markers.
	 */
	public function test_checkout_login_requires_hcaptcha( string $hook, array $post ): void {
		foreach ( $post as $key => $value ) {
			$_POST[ $key ] = $value;
		}

		$subject = new Login();
		self::assertSame( 9, has_action( $hook, [ $subject, 'verify_checkout_login' ] ) );
		$result = $this->verify_on_hook( $subject, $hook );

		self::assertTrue( $result['blocked'] ?? false );
		self::assertStringContainsString( hcap_get_error_messages()['bad-signature'], $result['message'] ?? '' );
	}

	/**
	 * Checkout alone must stop login before EDD can issue an auth cookie.
	 *
	 * @dataProvider dp_checkout_login_routes
	 *
	 * @param string $hook Native route action.
	 * @param array  $post Native login markers.
	 */
	public function test_checkout_only_login( string $hook, array $post ): void {
		hcaptcha()->settings()->set( 'easy_digital_downloads_status', [ 'checkout' ] );
		$_POST   = $post;
		$subject = new Checkout();
		self::assertSame( 9, has_action( $hook, [ $subject, 'verify_checkout_login' ] ) );
		$blocked = $this->verify_on_hook( $subject, $hook );
		self::assertTrue( $blocked['blocked'] ?? false );

		$this->prepare_verify_post( 'hcaptcha_easy_digital_downloads_register_nonce', 'hcaptcha_easy_digital_downloads_register' );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'easy-digital-downloads/easy-digital-downloads.php' ],
				'form_id' => 'checkout',
			]
		);
		self::assertFalse( $this->verify_on_hook( $subject, $hook )['blocked'] ?? false );
	}

	/**
	 * A valid checkout login challenge reaches native password authentication.
	 */
	public function test_checkout_login_accepts_valid_hcaptcha(): void {
		$this->prepare_verify_post( 'hcaptcha_easy_digital_downloads_login_nonce', 'hcaptcha_easy_digital_downloads_login' );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'easy-digital-downloads/easy-digital-downloads.php' ],
				'form_id' => 'login',
			]
		);
		$verification_count                    = did_filter( 'hcap_verify_request' );

		$subject = new Login();
		$result  = $this->verify_on_hook( $subject, 'wp_ajax_nopriv_edd_process_checkout_login' );

		self::assertSame( [], $result );
		self::assertSame( $verification_count + 1, did_filter( 'hcap_verify_request' ) );
	}

	/**
	 * When checkout protection is enabled, the login reuses its form challenge.
	 */
	public function test_checkout_login_uses_existing_checkout_challenge(): void {
		$this->prepare_verify_post( 'hcaptcha_easy_digital_downloads_register_nonce', 'hcaptcha_easy_digital_downloads_register' );
		hcaptcha()->settings()->set( 'easy_digital_downloads_status', [ 'login', 'checkout' ] );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'easy-digital-downloads/easy-digital-downloads.php' ],
				'form_id' => 'checkout',
			]
		);
		$subject                               = new Login();
		ob_start();
		do_action( 'edd_checkout_login_fields_after' );
		$login_output = (string) ob_get_clean();
		ob_start();
		$checkout = new Checkout();
		$checkout->add_captcha();
		self::assertFalse( has_action( 'edd_purchase', [ $subject, 'verify_checkout_login' ] ) );
		$checkout_output    = (string) ob_get_clean();
		$verification_count = did_filter( 'hcap_verify_request' );
		$result             = $this->verify_on_hook( $checkout, 'wp_ajax_nopriv_edd_process_checkout_login' );

		self::assertStringNotContainsString( 'hcaptcha-widget-id', $login_output );
		self::assertStringContainsString( 'hcaptcha-widget-id', $checkout_output );
		self::assertSame( [], $result );
		self::assertSame( $verification_count + 1, did_filter( 'hcap_verify_request' ) );
		$_POST['action'] = 'edd_process_checkout';
		self::assertSame( [], ( new Checkout() )->verify( [] ) );
	}

	/**
	 * The standalone login widget cannot replace a required checkout challenge.
	 */
	public function test_checkout_login_rejects_other_form_proof(): void {
		$this->prepare_verify_post( 'hcaptcha_easy_digital_downloads_login_nonce', 'hcaptcha_easy_digital_downloads_login' );
		hcaptcha()->settings()->set( 'easy_digital_downloads_status', [ 'login', 'checkout' ] );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'easy-digital-downloads/easy-digital-downloads.php' ],
				'form_id' => 'login',
			]
		);
		$result                                = $this->verify_on_hook( new Checkout(), 'wp_ajax_nopriv_edd_process_checkout_login' );

		self::assertTrue( $result['blocked'] ?? false );
		self::assertStringContainsString( hcap_get_error_messages()['bad-signature'], $result['message'] ?? '' );
	}

	/**
	 * A purchase without its login submit control does not require a login challenge.
	 */
	public function test_purchase_without_login_submit_skips_login_challenge(): void {
		$subject            = new Login();
		$verification_count = did_filter( 'hcap_verify_request' );
		$result             = $this->verify_on_hook( $subject, 'edd_purchase' );

		self::assertSame( [], $result );
		self::assertSame( $verification_count, did_filter( 'hcap_verify_request' ) );
	}

	/**
	 * Checkout login entrypoints and their native markers.
	 *
	 * @return array
	 */
	public function dp_checkout_login_routes(): array {
		return [
			'AJAX login'              => [ 'wp_ajax_nopriv_edd_process_checkout_login', [] ],
			'purchase form'           => [ 'edd_purchase', [ 'edd_login_submit' => 'Log in' ] ],
			'AJAX purchase'           => [ 'wp_ajax_nopriv_edd_process_checkout', [ 'edd_login_submit' => 'Log in' ] ],
			'purchase required login' => [ 'edd_purchase', [ 'edd-purchase-var' => 'needs-to-login' ] ],
		];
	}

	/**
	 * Verify under a native EDD action while capturing a rejected request.
	 *
	 * @param Login|Checkout $subject Login or checkout integration.
	 * @param string         $hook    Native route action.
	 *
	 * @return array
	 * @throws RuntimeException When another callback fails.
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function verify_on_hook( $subject, string $hook ): array {
		$result        = [];
		$die_handler   = static function () use ( &$result ): callable {
			return static function ( $message, $title, $args ) use ( &$result ): void {
				$result = [
					'blocked'  => true,
					'message'  => $message,
					'response' => $args['response'] ?? null,
				];
			};
		};
		$stop_ajax     = static function () use ( &$result ): void {
			$result['blocked'] = true;
			throw new RuntimeException( 'hcaptcha-checkout-login-stopped' );
		};
		$stop_redirect = static function () use ( &$result ) {
			$result['blocked'] = true;
			throw new RuntimeException( 'hcaptcha-checkout-login-stopped' );
		};
		add_filter( 'wp_die_handler', $die_handler );
		add_filter( 'wp_die_ajax_handler', $die_handler );
		add_action( 'edd_ajax_checkout_errors', $stop_ajax, PHP_INT_MAX );
		add_filter( 'wp_redirect', $stop_redirect, PHP_INT_MAX );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate the native EDD action around the verifier.
		$GLOBALS['wp_current_filter'][] = $hook;
		ob_start();
		try {
			$subject->verify_checkout_login();
		} catch ( RuntimeException $exception ) {
			if ( 'hcaptcha-checkout-login-stopped' !== $exception->getMessage() ) {
				throw $exception;
			}
		} finally {
			$output = (string) ob_get_clean();
			if ( $output ) {
				$result['message'] = ( $result['message'] ?? '' ) . $output;
			}
			if ( function_exists( 'edd_get_errors' ) ) {
				$errors = (array) edd_get_errors();
				if ( $errors ) {
					$result['message'] = ( $result['message'] ?? '' ) . implode( ' ', $errors );
				}
			}
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the native action stack after the verifier.
			array_pop( $GLOBALS['wp_current_filter'] );
			remove_filter( 'wp_die_handler', $die_handler );
			remove_filter( 'wp_die_ajax_handler', $die_handler );
			remove_action( 'edd_ajax_checkout_errors', $stop_ajax, PHP_INT_MAX );
			remove_filter( 'wp_redirect', $stop_redirect, PHP_INT_MAX );
		}

		return $result;
	}
}
