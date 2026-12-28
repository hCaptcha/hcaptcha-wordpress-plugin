<?php
/**
 * CheckoutNoticeTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\EasyDigitalDownloads;

use EDD\Utils\Messages;
use HCaptcha\EasyDigitalDownloads\Checkout;
use HCaptcha\EasyDigitalDownloads\Gateway;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;

/**
 * Verify that native EDD checkout displays a CAPTCHA rejection.
 *
 * @group easy-digital-downloads
 * @group easy-digital-downloads-checkout
 */
class CheckoutNoticeTest extends HCaptchaPluginWPTestCase {

	/**
	 * Native plugin entry file.
	 *
	 * @var string
	 */
	protected static $plugin = 'easy-digital-downloads/easy-digital-downloads.php';

	/**
	 * Replay EDD's deferred bootstrap after test setup.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [ 'plugins_loaded' ];

	/**
	 * Restore plugin callbacks after WordPress resets test hooks.
	 *
	 * @var bool
	 */
	protected static bool $force_plugin_load_hooks = true;

	/**
	 * Request state before each test.
	 *
	 * @var array
	 */
	private array $request = [];

	/**
	 * Prepare isolated EDD messages and request fields.
	 */
	public function setUp(): void {
		parent::setUp();

		// phpcs:ignore WordPress.Security.NonceVerification -- Preserve test request globals.
		$this->request = [ $_GET, $_POST, $_REQUEST ];
		$_GET          = [];
		$_POST         = [];
		$_REQUEST      = [];
		Messages::clear();
	}

	/**
	 * Restore native messages and request fields.
	 */
	public function tearDown(): void {
		Messages::clear();
		[ $_GET, $_POST, $_REQUEST ] = $this->request;

		parent::tearDown();
	}

	/**
	 * A CAPTCHA-only rejection must be visible in EDD's checkout form.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_captcha_rejection_is_visible(): void {
		$_POST['action']    = 'edd_process_checkout';
		$_POST['edd_email'] = 'buyer@example.com';

		$errors = ( new Checkout() )->verify( [] );

		self::assertSame( [ 'bad-signature' => hcap_get_error_messages()['bad-signature'] ], $errors );
		self::assertSame( $errors, Messages::get_by_type( 'error' ) );

		ob_start();
		edd_print_errors();
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'edd-alert-error', $html );
		self::assertStringContainsString( 'edd_error_bad-signature', $html );
		self::assertSame( [], Messages::get_by_type( 'error' ) );
	}

	/**
	 * Other EDD requests must not create a checkout CAPTCHA notice.
	 */
	public function test_unrelated_request_has_no_checkout_notice(): void {
		$_POST['action'] = 'edd_apply_discount';

		self::assertSame( [], ( new Checkout() )->verify( [] ) );
		self::assertSame( [], Messages::get_by_type( 'error' ) );
	}

	/** A resolved account can differ from the guest field in the gateway request. */
	public function test_gateway_resolved_user(): void {
		$this->prepare_verify_post( 'hcaptcha_easy_digital_downloads_register_nonce', 'hcaptcha_easy_digital_downloads_register' );
		hcaptcha()->settings()->set( 'easy_digital_downloads_status', [ 'checkout' ] );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
		self::assertTrue( hcaptcha()->settings()->is_on( 'disposable_email' ) );
		set_transient( 'hcaptcha_disposable_email_blocklist', [ 'blocked.test' => true ] );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'easy-digital-downloads/easy-digital-downloads.php' ],
				'form_id' => 'checkout',
			]
		);
		$request                               = new \WP_REST_Request( 'POST', '/edd/v3/fastlane/process-payment' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( [ 'form_data' => [ 'edd_email' => 'buyer@example.org' ] ] ) );
		$user = [ 'user_email' => 'buyer@blocked.test' ];
		edd_clear_errors();
		self::assertNull( Gateway::verify_rest( null, $request, $request->get_route() ) );
		self::assertTrue( \HCaptcha\Helpers\API::get_siteverify_response()['success'] ?? false );
		self::assertTrue( has_action( 'edd_checkout_user_error_checks' ) );
		do_action( 'edd_checkout_user_error_checks', $user, [], [] );
		self::assertSame( hcap_get_error_messages()['disposable-email'], edd_get_errors()['hcaptcha'] );
		apply_filters( 'rest_request_after_callbacks', null, [], $request );
		edd_clear_errors();
		do_action( 'edd_checkout_user_error_checks', $user, [], [] );
		self::assertEmpty( edd_get_errors() );
	}
}
