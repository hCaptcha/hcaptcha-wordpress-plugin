<?php
/**
 * DonationTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\GiveWP;

use Give\Onboarding\DefaultFormFactory;
use HCaptcha\GiveWP\Form;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use WPDieException;

/**
 * Test native donations through legacy forms, which need several requests with the same hCaptcha response.
 *
 * @group givewp
 */
class DonationTest extends HCaptchaPluginWPTestCase {

	/**
	 * GiveWP action which checks the form via AJAX.
	 */
	private const CHECK = 'wp_ajax_nopriv_give_process_donation';

	/**
	 * GiveWP action which creates a PayPal order.
	 */
	private const PAYPAL_ORDER = 'wp_ajax_nopriv_give_paypal_commerce_create_order';

	/**
	 * GiveWP action of the native form.
	 */
	private const DONATION = 'give_purchase';

	/**
	 * Plugin relative path.
	 *
	 * @var string
	 */
	protected static $plugin = 'give/give.php';

	/**
	 * Hooks to replay after loading GiveWP.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [
		'plugins_loaded',
		'init',
	];

	/**
	 * Force lifecycle hook replay after WPTestCase resets action counters.
	 *
	 * @var bool
	 */
	protected static bool $force_plugin_load_hooks = true;

	/**
	 * Optional late-bootstrap notice emitted by GiveWP's lifecycle container.
	 *
	 * @var string[]
	 */
	protected static array $plugin_optional_incorrect_usage = [
		'_lw_harbor_instance_registry',
	];

	/**
	 * Request state before each test.
	 *
	 * @var array
	 */
	private array $request = [];

	/**
	 * Fields of the donation form.
	 *
	 * @var array
	 */
	private array $form = [];

	/**
	 * Set up the test.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function setUp(): void {
		parent::setUp();

		// phpcs:ignore WordPress.Security.NonceVerification -- Preserve test request globals.
		$this->request = [ $_GET, $_POST, $_REQUEST, $_COOKIE ];
		$_GET          = [];
		$_POST         = [];
		$_REQUEST      = [];

		add_filter( 'send_auth_cookies', '__return_false' );
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'give_is_gateway_active', '__return_true' );
		add_filter( 'give_spam', '__return_false' );

		$form_id = ( new DefaultFormFactory() )->make();

		$this->prepare_verify_post( 'hcaptcha_give_wp_form_nonce', 'hcaptcha_give_wp_form' );
		$this->accept_response_once();
		hcaptcha()->settings()->set( 'give_wp_status', [ 'form' ] );
		hcaptcha()->settings()->set( 'honeypot', 'on' );
		hcaptcha()->settings()->set( 'set_min_submit_time', 'on' );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );

		new Form();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$this->form = $_POST + [
			HCaptcha::HCAPTCHA_WIDGET_ID => HCaptcha::widget_id_value(
				[
					'source'  => [ self::$plugin ],
					'form_id' => $form_id,
				]
			),
			'give-form-id'               => (string) $form_id,
			'give-form-hash'             => wp_create_nonce( 'give_donation_form_nonce_' . $form_id ),
			'give-price-id'              => '1',
			'give-amount'                => '25.00',
			'give-gateway'               => 'manual',
			'payment-mode'               => 'manual',
			'give_first'                 => 'Donor',
			'give_last'                  => 'Smith',
			'give_email'                 => 'donor@example.com',
		];
	}

	/**
	 * Tear down the test.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function tearDown(): void {
		give_clear_errors();
		wp_set_current_user( 0 );
		[ $_GET, $_POST, $_REQUEST, $_COOKIE ] = $this->request;

		parent::tearDown();
	}

	/**
	 * GiveWP checks the form via AJAX, and then sends it again with the same response to process the donation.
	 */
	public function test_donation_after_ajax_check(): void {
		self::assertTrue( $this->send_form( self::CHECK ) );
		self::assertTrue( $this->send_form( self::DONATION ) );
		self::assertSame( 1, $this->siteverify );

		// The response has been spent.
		hcaptcha()->settings()->set( 'set_min_submit_time', [] );

		self::assertFalse( $this->send_form( self::DONATION ) );
		self::assertFalse( $this->send_form( self::CHECK ) );
		self::assertFalse( $this->send_form( self::DONATION ) );
		self::assertSame( 4, $this->siteverify );
	}

	/**
	 * Only the AJAX check lets GiveWP use the response again.
	 */
	public function test_donation_without_ajax_check(): void {
		hcaptcha()->settings()->set( 'set_min_submit_time', [] );

		self::assertTrue( $this->send_form( self::DONATION ) );
		self::assertFalse( $this->send_form( self::DONATION ) );
		self::assertSame( 2, $this->siteverify );
	}

	/**
	 * GiveWP uses the same response three times when the donor pays with PayPal.
	 */
	public function test_paypal_order_after_ajax_check(): void {
		$this->form = array_merge(
			$this->form,
			[
				'give-gateway' => 'paypal-commerce',
				'payment-mode' => 'paypal-commerce',
			]
		);

		self::assertTrue( $this->send_form( self::CHECK ) );
		self::assertTrue( $this->send_form( self::PAYPAL_ORDER ) );
		self::assertTrue( $this->send_form( self::DONATION, [ 'payPalOrderId' => 'SOME-ORDER' ] ) );
		self::assertSame( 1, $this->siteverify );

		// The response has been spent.
		hcaptcha()->settings()->set( 'set_min_submit_time', [] );

		self::assertFalse( $this->send_form( self::PAYPAL_ORDER ) );
		self::assertFalse( $this->send_form( self::DONATION, [ 'payPalOrderId' => 'SOME-ORDER' ] ) );
		self::assertSame( 2, $this->siteverify );
	}

	/**
	 * GiveWP creates an account while it processes the donation.
	 */
	public function test_registration(): void {
		$fields = [
			'give-purchase-var'            => 'needs-to-register',
			'give_create_account'          => 'on',
			'give-form-user-register-hash' => wp_create_nonce( 'give_form_create_user_nonce_' . $this->form['give-form-id'] ),
		];

		self::assertTrue( $this->send_form( self::CHECK, $fields ) );
		self::assertFalse( email_exists( 'donor@example.com' ) );
		self::assertTrue( $this->send_form( self::DONATION, $fields ) );
		self::assertSame( email_exists( 'donor@example.com' ), get_current_user_id() );
		self::assertSame( 1, $this->siteverify );
	}

	/**
	 * GiveWP checks the password via AJAX, and logs in the donor while it processes the donation.
	 */
	public function test_login(): void {
		$fields  = [
			'give-purchase-var' => 'needs-to-login',
			'give_user_login'   => 'give_donor',
			'give_user_pass'    => 'Donor-password-1',
		];
		$user_id = self::factory()->user->create(
			[
				'user_login' => 'give_donor',
				'user_pass'  => 'Donor-password-1',
			]
		);

		self::assertTrue( $this->send_form( self::CHECK, $fields ) );
		self::assertSame( 0, get_current_user_id() );
		self::assertTrue( $this->send_form( self::DONATION, $fields ) );
		self::assertSame( $user_id, get_current_user_id() );
		self::assertSame( 1, $this->siteverify );
	}

	/**
	 * A rejected form gets no grant, otherwise one response would allow to try two passwords.
	 */
	public function test_rejected_login(): void {
		$fields = [
			'give-purchase-var' => 'needs-to-login',
			'give_user_login'   => 'give_donor',
			'give_user_pass'    => 'Wrong-password-1',
		];

		hcaptcha()->settings()->set( 'set_min_submit_time', [] );

		self::assertFalse( $this->send_form( self::CHECK, $fields ) );
		self::assertSame( 1, $this->siteverify );
		self::assertFalse( $this->send_form( self::DONATION, $fields ) );
		self::assertSame( 2, $this->siteverify );
	}

	/**
	 * A request which can log in the donor or create an account is not a mere check, so it gets no grant.
	 *
	 * @param array $fields Additional fields.
	 *
	 * @dataProvider dp_test_not_check
	 */
	public function test_not_check( array $fields ): void {
		hcaptcha()->settings()->set( 'set_min_submit_time', [] );

		$this->send_form( self::CHECK, $fields );

		self::assertSame( 1, $this->siteverify );
		self::assertFalse( $this->send_form( self::DONATION ) );
		self::assertSame( 2, $this->siteverify );
	}

	/**
	 * Data provider for test_not_check().
	 *
	 * @return array
	 */
	public function dp_test_not_check(): array {
		return [
			'login button'        => [ [ 'give_login_submit' => 'Login' ] ],
			'GiveWP can register' => [ [ 'give_ajax' => '0' ] ],
		];
	}

	/**
	 * Send the donation form to GiveWP in a new request.
	 *
	 * @param string $hook   GiveWP action which receives the form.
	 * @param array  $fields Additional fields.
	 *
	 * @return bool Whether GiveWP has accepted the form.
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function send_form( string $hook, array $fields = [] ): bool {
		$check    = [
			'action'    => 'give_process_donation',
			'give_ajax' => 'true',
		];
		$_POST    = array_merge( $this->form, self::CHECK === $hook ? $check : [], $fields );
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$accepted = false;
		$actions  = $GLOBALS['wp_current_filter'];
		$accept   = static function () use ( &$accepted ) {
			$accepted = true;

			throw new WPDieException( 'The request is over.' );
		};
		$stop     = static function () {
			throw new WPDieException( 'The request is over.' );
		};

		hcaptcha()->has_result = false;
		give_clear_errors();
		add_action( 'give_checkout_before_gateway', $accept );
		add_action( self::PAYPAL_ORDER, $accept, 1 );
		add_filter( 'wp_die_ajax_handler', $stop, 0 );
		ob_start();

		try {
			do_action( $hook );
		} catch ( WPDieException $e ) {
			self::assertSame( 'The request is over.', $e->getMessage() );
		} finally {
			$accepted = 'success' === ob_get_clean() || $accepted;

			remove_action( 'give_checkout_before_gateway', $accept );
			remove_action( self::PAYPAL_ORDER, $accept, 1 );
			remove_filter( 'wp_die_ajax_handler', $stop, 0 );
			$GLOBALS['wp_current_filter'] = $actions; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		return $accepted;
	}
}
