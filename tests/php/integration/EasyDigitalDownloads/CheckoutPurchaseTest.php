<?php
/**
 * CheckoutPurchaseTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\EasyDigitalDownloads;

use EDD\Actions\Router;
use EDD\Utils\Messages;
use EDD\Utils\Tokenizer;
use HCaptcha\EasyDigitalDownloads\Checkout;
use HCaptcha\EasyDigitalDownloads\CheckoutGrant;
use HCaptcha\EasyDigitalDownloads\Gateway;
use HCaptcha\EasyDigitalDownloads\Login;
use HCaptcha\Helpers\HCaptcha;
use WPDieException;

/**
 * Test native EDD purchases, which need one or two requests with the same hCaptcha response.
 *
 * @group easy-digital-downloads
 * @group easy-digital-downloads-checkout
 */
class CheckoutPurchaseTest extends EasyDigitalDownloadsTestCase {

	/**
	 * EDD action of the classic purchase form.
	 */
	private const PURCHASE = 'edd_purchase';

	/**
	 * EDD action of the Stripe purchase form with the card fields.
	 */
	private const STRIPE = 'wp_ajax_nopriv_edds_process_purchase_form';

	/**
	 * Native callback after Stripe confirms the card payment.
	 */
	private const STRIPE_FINAL = 'wp_ajax_nopriv_edds_create_payment';

	/**
	 * EDD action of Apple Pay and Google Pay on a product page.
	 */
	private const WALLET = 'wp_ajax_nopriv_edds_prb_ajax_process_checkout';

	/**
	 * EDD action of the Stripe gateway.
	 */
	private const GATEWAY = 'edd_gateway_stripe';

	/**
	 * EDD action of the purchase link which sends the buyer right to the gateway.
	 */
	private const DIRECT = 'edd_straight_to_gateway';

	/**
	 * EDD action which updates the started Stripe payment.
	 */
	private const UPDATE = 'wp_ajax_nopriv_edds_update_intent';

	/**
	 * Field which makes EDD check the form without a purchase.
	 */
	private const AJAX_CHECK = [ 'edd_ajax' => 'true' ];

	/**
	 * Request state before each test.
	 *
	 * @var array
	 */
	private array $request = [];

	/**
	 * Fields of the purchase form.
	 *
	 * @var array
	 */
	private array $form = [];

	/**
	 * User whose cookie the browser has.
	 *
	 * @var int
	 */
	private int $user_id = 0;

	/**
	 * Download in the cart.
	 *
	 * @var int
	 */
	private int $download_id = 0;

	/**
	 * Address where EDD redirects the last request.
	 *
	 * @var string
	 */
	private string $redirect = '';

	/**
	 * Output of the last request.
	 *
	 * @var string
	 */
	private string $response = '';

	/**
	 * Set up the test.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function setUp(): void {
		parent::setUp();
		CheckoutGrant::delete_all();

		// phpcs:ignore WordPress.Security.NonceVerification -- Preserve test request globals.
		$this->request = [ $_GET, $_POST, $_REQUEST, $_COOKIE ];
		$_GET          = [];
		$_POST         = [];
		$_REQUEST      = [];

		Messages::clear();
		add_filter( 'send_auth_cookies', '__return_false' );
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'edd_get_option_gateways',
			static function () {
				return [
					'manual' => 1,
					'stripe' => 1,
				];
			}
		);

		$this->download_id = self::factory()->post->create( [ 'post_type' => 'download' ] );

		update_post_meta( $this->download_id, 'edd_price', '10.00' );
		edd_add_to_cart( $this->download_id );
	}

	/**
	 * Tear down the test.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function tearDown(): void {
		CheckoutGrant::delete_all();
		edd_empty_cart();
		Messages::clear();
		wp_set_current_user( 0 );
		[ $_GET, $_POST, $_REQUEST, $_COOKIE ] = $this->request;

		parent::tearDown();
	}

	/**
	 * EDD checks the form via AJAX, and then sends it again with the same response to process the purchase.
	 *
	 * @param string $hook EDD action which processes the purchase.
	 *
	 * @dataProvider dp_test_purchase_after_ajax_check
	 */
	public function test_purchase_after_ajax_check( string $hook ): void {
		$this->prepare_form();

		self::assertTrue( $this->send_form( self::PURCHASE, self::AJAX_CHECK ) );
		self::assertTrue( $this->send_form( $hook ) );
		self::assertSame( 1, $this->siteverify );

		// The response has been spent.
		hcaptcha()->settings()->set( 'set_min_submit_time', [] );

		self::assertFalse( $this->send_form( $hook ) );
		self::assertFalse( $this->send_form( self::PURCHASE, self::AJAX_CHECK ) );
		self::assertFalse( $this->send_form( $hook ) );
		self::assertSame( 4, $this->siteverify );
	}

	/**
	 * Data provider for test_purchase_after_ajax_check().
	 *
	 * @return array
	 */
	public function dp_test_purchase_after_ajax_check(): array {
		return [
			'native form'        => [ self::PURCHASE ],
			'Stripe card fields' => [ self::STRIPE ],
		];
	}

	/**
	 * Only the AJAX check lets EDD use the response again.
	 *
	 * @param string $hook   EDD action which processes the purchase.
	 * @param array  $fields Additional fields.
	 *
	 * @dataProvider dp_test_purchase_without_ajax_check
	 */
	public function test_purchase_without_ajax_check( string $hook, array $fields = [] ): void {
		$this->prepare_form();
		hcaptcha()->settings()->set( 'set_min_submit_time', [] );

		self::assertTrue( $this->send_form( $hook, $fields ) );
		self::assertFalse( $this->send_form( $hook, $fields ) );
		self::assertFalse( $this->send_form( self::PURCHASE ) );
		self::assertSame( 3, $this->siteverify );
	}

	/**
	 * Data provider for test_purchase_without_ajax_check().
	 *
	 * @return array
	 */
	public function dp_test_purchase_without_ajax_check(): array {
		return [
			'native form'                              => [ self::PURCHASE ],
			'Stripe card fields'                       => [ self::STRIPE ],
			'Stripe card fields with the check marker' => [ self::STRIPE, self::AJAX_CHECK ],
			'wallet on a product page'                 => [ self::WALLET ],
			'wallet with the check marker'             => [ self::WALLET, self::AJAX_CHECK ],
		];
	}

	/**
	 * EDD creates an account while it processes the purchase.
	 *
	 * @param string $hook EDD action which processes the purchase.
	 *
	 * @dataProvider dp_test_purchase_after_ajax_check
	 */
	public function test_registration( string $hook ): void {
		$fields = [
			'edd-purchase-var'      => 'needs-to-register',
			'edd_user_login'        => 'edd_buyer',
			'edd_user_pass'         => 'Buyer-password-1',
			'edd_user_pass_confirm' => 'Buyer-password-1',
		];

		$this->prepare_form();

		self::assertTrue( $this->send_form( self::PURCHASE, $fields + self::AJAX_CHECK ) );
		self::assertFalse( username_exists( 'edd_buyer' ) );
		self::assertTrue( $this->send_form( $hook, $fields ) );
		self::assertSame( username_exists( 'edd_buyer' ), $this->user_id );
		self::assertSame( 1, $this->siteverify );
	}

	/**
	 * EDD logs in the buyer in the AJAX check, and the purchase comes from the logged-in buyer.
	 *
	 * @param string $module Active module.
	 * @param string $hook   EDD action which processes the purchase.
	 *
	 * @dataProvider dp_test_login
	 */
	public function test_login( string $module, string $hook ): void {
		$fields  = [
			'edd-purchase-var' => 'needs-to-login',
			'edd_user_login'   => 'edd_buyer',
			'edd_user_pass'    => 'Buyer-password-1',
		];
		$user_id = self::factory()->user->create(
			[
				'user_login' => 'edd_buyer',
				'user_pass'  => 'Buyer-password-1',
			]
		);

		$this->prepare_form( $module );

		self::assertTrue( $this->send_form( self::PURCHASE, $fields + self::AJAX_CHECK ) );
		self::assertSame( $user_id, $this->user_id );
		self::assertTrue( $this->send_form( $hook, $fields ) );
		self::assertSame( 1, $this->siteverify );
	}

	/**
	 * Data provider for test_login().
	 *
	 * @return array
	 */
	public function dp_test_login(): array {
		return [
			'checkout module, native form'        => [ 'checkout', self::PURCHASE ],
			'checkout module, Stripe card fields' => [ 'checkout', self::STRIPE ],
			'login module, native form'           => [ 'login', self::PURCHASE ],
			'login module, Stripe card fields'    => [ 'login', self::STRIPE ],
		];
	}

	/**
	 * A rejected form gets no grant, otherwise one response would allow to try two passwords.
	 *
	 * @param string $module Active module.
	 *
	 * @dataProvider dp_test_rejected_login
	 */
	public function test_rejected_login( string $module ): void {
		$fields = [
			'edd-purchase-var' => 'needs-to-login',
			'edd_user_login'   => 'edd_buyer',
			'edd_user_pass'    => 'Wrong-password-1',
		];

		$this->prepare_form( $module );
		hcaptcha()->settings()->set( 'set_min_submit_time', [] );

		self::assertFalse( $this->send_form( self::PURCHASE, $fields + self::AJAX_CHECK ) );
		self::assertSame( 1, $this->siteverify );
		self::assertFalse( $this->send_form( self::PURCHASE, $fields ) );
		self::assertSame( 2, $this->siteverify );
	}

	/**
	 * Data provider for test_rejected_login().
	 *
	 * @return array
	 */
	public function dp_test_rejected_login(): array {
		return [
			'checkout module' => [ 'checkout' ],
			'login module'    => [ 'login' ],
		];
	}

	/**
	 * The gateway needs a verified form even when it is called without the checks of the checkout.
	 */
	public function test_gateway_called_past_the_checkout(): void {
		$checkout_url = $this->create_checkout_page();

		$this->prepare_form();
		hcaptcha()->settings()->set( 'set_min_submit_time', [] );

		self::assertTrue( $this->send_form( self::GATEWAY ) );
		self::assertFalse( $this->send_form( self::GATEWAY ) );
		self::assertSame( '', $this->redirect );
		self::assertSame( 2, $this->siteverify );

		remove_filter( 'wp_doing_ajax', '__return_true' );

		self::assertFalse( $this->send_form( self::GATEWAY, [ 'h-captcha-response' => '' ] ) );
		self::assertSame( $checkout_url, $this->redirect );
		self::assertSame( 2, $this->siteverify );
	}

	/**
	 * The gateway does not need hCaptcha when the checkout is not protected.
	 */
	public function test_gateway_of_unprotected_checkout(): void {
		$this->prepare_form( 'login' );

		self::assertTrue( $this->send_form( self::GATEWAY, [ 'h-captcha-response' => '' ] ) );
		self::assertTrue(
			$this->send_form(
				self::UPDATE,
				[
					'h-captcha-response' => '',
					'payment_method'     => 'pm_card',
				]
			)
		);
		self::assertSame( 0, $this->siteverify );
	}

	/**
	 * EDD does not dispatch the gateways of the protected checkout from the request.
	 *
	 * @param string $module  Active module.
	 * @param bool   $blocked Whether the gateways are blocked.
	 *
	 * @dataProvider dp_test_blocked_gateways
	 */
	public function test_blocked_gateways( string $module, bool $blocked ): void {
		if ( ! class_exists( Router::class ) ) {
			self::markTestSkipped( 'EDD has the list of blocked actions since 3.7.' );
		}

		$this->prepare_form( $module );
		Router::reset();
		// Current EDD also rejects direct gateway dispatches in its own router, independently of hCaptcha.
		$blocked = $blocked || version_compare( EDD_VERSION, '3.7.4', '>=' );

		self::assertSame( $blocked, Router::is_blocked( 'edd_gateway_stripe' ) );
		self::assertSame( $blocked, Router::is_blocked( 'edd_gateway_manual' ) );
		self::assertFalse( Router::is_blocked( 'edd_gateway_select' ) );
	}

	/**
	 * Data provider for test_blocked_gateways().
	 *
	 * @return array
	 */
	public function dp_test_blocked_gateways(): array {
		return [
			'protected checkout'   => [ 'checkout', true ],
			'unprotected checkout' => [ 'login', false ],
		];
	}

	/**
	 * Another card for the started payment needs another response.
	 */
	public function test_card_change(): void {
		$card = [ 'payment_method' => 'pm_card' ];

		$this->prepare_form();
		hcaptcha()->settings()->set( 'set_min_submit_time', [] );

		// The payment goes on with the same card.
		self::assertTrue( $this->send_form( self::UPDATE ) );
		self::assertSame( 0, $this->siteverify );

		self::assertTrue( $this->send_form( self::UPDATE, $card ) );
		self::assertFalse( $this->send_form( self::UPDATE, $card ) );
		self::assertFalse( $this->send_form( self::UPDATE, [ 'form_data' => http_build_query( $card ) ] ) );
		self::assertFalse( $this->send_form( self::UPDATE, $card + [ 'edd_recurring_update_nonce' => 'wrong' ] ) );
		self::assertSame( 4, $this->siteverify );
		self::assertSame(
			[
				'success' => false,
				'data'    => [ 'message' => hcap_get_error_message( 'already-seen-response' ) ],
			],
			json_decode( $this->response, true )
		);

		// The form of a subscription has no hCaptcha.
		$card['edd_recurring_update_nonce'] = wp_create_nonce( 'update-payment' );

		self::assertTrue( $this->send_form( self::UPDATE, $card + [ 'h-captcha-response' => '' ] ) );
		self::assertSame( 4, $this->siteverify );
	}

	/**
	 * The final Stripe callback must not re-enter native credential validation without a proof.
	 *
	 * @param bool $valid Whether the form has a fresh hCaptcha response.
	 *
	 * @dataProvider dp_test_stripe_final_login
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_stripe_final_login( bool $valid ): void {
		// Current EDD still supports this checkout mode, including stores with directly managed Stripe keys.
		self::assertSame( 'card-elements', edds_get_elements_mode() );
		self::assertNotFalse( has_action( 'wp_ajax_nopriv_edds_create_payment', 'edds_create_payment' ) );
		$user_id = self::factory()->user->create(
			[
				'user_login' => 'edd_final_' . wp_generate_password( 12, false ),
				'user_email' => wp_generate_password( 12, false ) . '@example.com',
				'user_pass'  => 'Buyer-password-1',
			]
		);
		$this->prepare_form();
		hcaptcha()->settings()->set( 'set_min_submit_time', [] );
		$form = array_merge(
			$this->form,
			[
				'edd-purchase-var'   => 'needs-to-login',
				'edd_user_login'     => get_userdata( $user_id )->user_login,
				'edd_user_pass'      => 'Buyer-password-1',
				'h-captcha-response' => $valid ? $this->form['h-captcha-response'] : '',
			]
		);
		edd_set_purchase_session( [] );
		$_POST     = [
			'form_data' => http_build_query( $form ),
			'intent'    => [ 'id' => 'pi_local_boundary' ],
		];
		$_REQUEST  = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$logged_in = 0;
		$login     = static function () use ( &$logged_in ): void {
			++$logged_in;
			throw new WPDieException( 'The request is over.' );
		};
		$die       = static function (): void {
			throw new WPDieException( 'The request is over.' );
		};
		$handler   = static function () use ( $die ) {
			return $die;
		};
		$actions   = $GLOBALS['wp_current_filter'];
		add_action( 'wp_login', $login );
		add_filter( 'wp_die_ajax_handler', $handler );
		ob_start();
		try {
			do_action( 'wp_ajax_nopriv_edds_create_payment' );
		} catch ( WPDieException $e ) {
			self::assertSame( 'The request is over.', $e->getMessage() );
		} finally {
			ob_end_clean();
			remove_action( 'wp_login', $login );
			remove_filter( 'wp_die_ajax_handler', $handler );
			$GLOBALS['wp_current_filter'] = $actions; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
		self::assertSame( $valid ? 1 : 0, $logged_in );
	}

	/**
	 * Data provider for test_stripe_final_login().
	 *
	 * @return array
	 */
	public function dp_test_stripe_final_login(): array {
		return [
			'missing proof' => [ false ],
			'fresh proof'   => [ true ],
		];
	}

	/**
	 * The accepted initialization carries one proof through the native final callback, without a second challenge.
	 */
	public function test_stripe_final_after_initialization(): void {
		$this->prepare_form();
		hcaptcha()->settings()->set( 'set_min_submit_time', [] );
		self::assertTrue( $this->send_form( self::STRIPE ), $this->response );
		self::assertTrue( $this->send_form( self::STRIPE_FINAL ) );
		self::assertSame( 1, $this->siteverify );
		self::assertFalse( $this->send_form( self::STRIPE_FINAL ) );
		self::assertSame( 2, $this->siteverify );
	}

	/**
	 * Wallet initialization must carry one proof to the shared final callback after the widget has reset.
	 *
	 * @param string $context Native wallet context.
	 *
	 * @dataProvider dp_test_wallet_final_after_initialization
	 */
	public function test_wallet_final_after_initialization( string $context ): void {
		$this->prepare_form();
		hcaptcha()->settings()->set( 'set_min_submit_time', [] );
		self::assertTrue( $this->send_form( self::WALLET, [ 'context' => $context ] ), $this->response );

		// The product page has no checkout form. Only the saved widget proof reaches the final callback.
		if ( 'download' === $context ) {
			foreach ( array_keys( $this->form ) as $name ) {
				if ( 0 === strpos( $name, 'edd' ) && 'edd-process-checkout-nonce' !== $name ) {
					unset( $this->form[ $name ] );
				}
			}
		}

		self::assertTrue( $this->send_form( self::STRIPE_FINAL ), $this->response );
		self::assertSame( 1, $this->siteverify );
		self::assertFalse( $this->send_form( self::STRIPE_FINAL ) );
		self::assertSame( 2, $this->siteverify );
	}

	/**
	 * Native wallet contexts that share Stripe's final callback.
	 *
	 * @return array
	 */
	public function dp_test_wallet_final_after_initialization(): array {
		return [
			'checkout wallet' => [ 'checkout' ],
			'product wallet'  => [ 'download' ],
		];
	}

	/**
	 * Failed native wallet validation must not leave a proof for a later final callback.
	 */
	public function test_rejected_wallet_has_no_final_proof(): void {
		$this->prepare_form();
		hcaptcha()->settings()->set( 'set_min_submit_time', [] );
		self::assertFalse( $this->send_form( self::WALLET, [ 'edd_email' => 'invalid-address' ] ) );
		self::assertFalse( $this->send_form( self::STRIPE_FINAL ) );
		self::assertSame( 2, $this->siteverify );
	}

	/**
	 * A purchase link can send the buyer right to the gateway.
	 *
	 * @param string $gateway Payment gateway.
	 * @param bool   $is_ajax Whether the PayPal button sends the form.
	 *
	 * @dataProvider dp_test_direct_purchase
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_direct_purchase( string $gateway, bool $is_ajax ): void {
		$fields       = [
			'edd_action'  => 'straight_to_gateway',
			'edd-gateway' => $gateway,
			'download_id' => $this->download_id,
		];
		$checkout_url = $this->create_checkout_page();

		add_filter(
			'edd_get_option_gateways',
			static function () use ( $gateway ) {
				return [ $gateway => 1 ];
			}
		);

		if ( 'paypal' === $gateway ) {
			add_filter( 'edd_paypal_standard_enabled', '__return_true' );
			add_filter(
				'edd_payment_gateways',
				static function ( $gateways ) {
					return array_merge( $gateways, [ 'paypal' => [ 'supports' => [ 'buy_now' ] ] ] );
				}
			);
		}

		if ( ! $is_ajax ) {
			remove_filter( 'wp_doing_ajax', '__return_true' );
		}

		$this->prepare_form();
		hcaptcha()->settings()->set( 'set_min_submit_time', [] );

		edd_empty_cart();
		self::assertTrue( $this->send_form( self::DIRECT, $fields ) );

		edd_empty_cart();
		self::assertFalse( $this->send_form( self::DIRECT, $fields ) );
		self::assertSame( 2, $this->siteverify );

		if ( $is_ajax ) {
			$response = json_decode( $this->response, true );

			self::assertFalse( $response['success'] );
			self::assertStringContainsString( hcap_get_error_messages()['already-seen-response'], $response['data'] );
			self::assertStringContainsString( 'edd_error', $response['data'] );
			self::assertFalse( edd_item_in_cart( $this->download_id ) );
		} else {
			self::assertSame( $checkout_url, $this->redirect );
			self::assertTrue( edd_item_in_cart( $this->download_id ) );
		}
	}

	/**
	 * Data provider for test_direct_purchase().
	 *
	 * @return array
	 */
	public function dp_test_direct_purchase(): array {
		return [
			'PayPal button'               => [ 'paypal_commerce', true ],
			'PayPal without its script'   => [ 'paypal_commerce', false ],
			'PayPal Standard'             => [ 'paypal', false ],
			'Stripe without its checkout' => [ 'stripe', false ],
		];
	}

	/**
	 * Create the checkout page of the shop.
	 *
	 * @return string Address of the page.
	 */
	private function create_checkout_page(): string {
		$page_id = self::factory()->post->create( [ 'post_type' => 'page' ] );

		add_filter(
			'edd_get_option_purchase_page',
			static function () use ( $page_id ) {
				return $page_id;
			}
		);

		return (string) get_permalink( $page_id );
	}

	/**
	 * Prepare the purchase form with a response, which hCaptcha accepts only once.
	 *
	 * @param string $module Active module.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function prepare_form( string $module = 'checkout' ): void {
		$action = 'hcaptcha_easy_digital_downloads_' . ( 'checkout' === $module ? 'register' : 'login' );

		$this->prepare_verify_post( $action . '_nonce', $action );
		hcaptcha()->settings()->set( 'easy_digital_downloads_status', [ $module ] );
		hcaptcha()->settings()->set( 'honeypot', 'on' );
		hcaptcha()->settings()->set( 'set_min_submit_time', 'on' );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );

		$this->accept_response_once();

		'checkout' === $module ? new Checkout() : new Login();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$this->form = $_POST + [
			HCaptcha::HCAPTCHA_WIDGET_ID => HCaptcha::widget_id_value(
				[
					'source'  => [ self::$plugin ],
					'form_id' => $module,
				]
			),
			'edd_action'                 => 'purchase',
			'edd-gateway'                => 'manual',
			'edd_email'                  => 'buyer@example.com',
			'edd_first'                  => 'Buyer',
			'card_name'                  => 'Buyer',
			'edd-process-checkout-nonce' => wp_create_nonce( 'edd-process-checkout' ),
		];
	}

	/**
	 * Send the purchase form to EDD in a new request.
	 *
	 * @param string $hook   EDD action which receives the form.
	 * @param array  $fields Additional fields.
	 *
	 * @return bool Whether EDD has accepted the form.
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function send_form( string $hook, array $fields = [] ): bool { // phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh -- Native request variants share one dispatcher fixture.
		$gateway = $fields['edd-gateway'] ?? ( self::PURCHASE === $hook ? 'manual' : 'stripe' );
		$form    = array_merge( $this->form, [ 'edd-gateway' => $gateway ], $fields );
		$_POST   = $form;

		// The form passes the AJAX check or gets to the gateway.
		$last_hook = self::PURCHASE === $hook && isset( $fields['edd_ajax'] )
			? 'edd_checkout_before_gateway'
			: 'edd_gateway_' . $gateway;
		$last_hook = self::UPDATE === $hook ? $hook : $last_hook;
		$last_hook = self::STRIPE_FINAL === $hook ? $hook : $last_hook;

		if ( in_array( $hook, [ self::STRIPE, self::STRIPE_FINAL ], true ) ) {
			$timestamp = (string) time();
			$_POST     = [
				'form_data' => http_build_query( $form ),
				'timestamp' => $timestamp,
				'token'     => Tokenizer::tokenize( $timestamp ),
			];
		}

		if ( self::WALLET === $hook ) {
			// EDD loads this module at start, and only with the card fields.
			require_once constant( 'EDDS_PLUGIN_DIR' ) . '/includes/payment-methods/payment-request/index.php';

			add_action( self::WALLET, 'edds_prb_ajax_process_checkout' );
			add_action( 'edd_pre_process_purchase', 'edds_prb_process_overrides' );

			$timestamp = (string) time();
			$context   = $fields['context'] ?? 'download';
			$_POST     = [
				'email'         => $form['edd_email'],
				'name'          => $form['edd_first'],
				'paymentMethod' => [ 'id' => 'pm_wallet' ],
				'downloadId'    => $this->download_id,
				'priceId'       => 'false',
				'quantity'      => 1,
				'context'       => $context,
				'timestamp'     => $timestamp,
				'token'         => Tokenizer::tokenize( $timestamp ),
			];
			$_POST[ 'checkout' === $context ? 'form_data' : 'post_data' ] = http_build_query( $form );
		}

		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$accepted = false;
		$actions  = $GLOBALS['wp_current_filter'];
		$stop     = function ( $location = '' ) use ( &$accepted ) {
			$accepted       = $accepted || 'accept' === $location;
			$this->redirect = doing_filter( 'wp_redirect' ) ? $location : '';

			throw new WPDieException( 'The request is over.' );
		};
		$accept   = static function () use ( $stop ) {
			// EDD before 3.7.1 gets here with errors too, and refuses the form later.
			if ( ! edd_get_errors() ) {
				$stop( 'accept' );
			}
		};
		$handler  = static function () use ( $stop ) {
			return $stop;
		};

		hcaptcha()->has_result = false;
		$this->set_protected_property( new Gateway(), 'verified', false );
		$this->set_protected_property( new Gateway(), 'stripe_form', [] );
		wp_set_current_user( $this->user_id );
		edd_clear_errors();
		add_action( $last_hook, $accept, 0 );
		add_action( 'edd_ajax_checkout_errors', $stop, 0 );
		add_filter( 'wp_redirect', $stop );
		add_filter( 'wp_die_ajax_handler', $handler );
		ob_start();

		try {
			do_action( $hook, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		} catch ( WPDieException $e ) {
			self::assertSame( 'The request is over.', $e->getMessage() );
		} finally {
			$this->response = (string) ob_get_clean();

			remove_action( $last_hook, $accept, 0 );
			remove_action( 'edd_ajax_checkout_errors', $stop, 0 );
			remove_filter( 'wp_redirect', $stop );
			remove_filter( 'wp_die_ajax_handler', $handler );
			$GLOBALS['wp_current_filter'] = $actions; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$this->user_id                = get_current_user_id();
		}

		return $accepted;
	}
}
