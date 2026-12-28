<?php
/**
 * RegisterTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\MemberPress;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use HCaptcha\MemberPress\Register;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use tad\FunctionMocker\FunctionMocker;

/**
 * Test Register class.
 *
 * @group memberpress
 */
class RegisterTest extends HCaptchaWPTestCase {
	/**
	 * Payment form, which goes after the signup form.
	 */
	private const PAYMENT_FORM = [
		'mepr_process_payment_form' => 'Y',
		'mepr_transaction_id'       => '10',
	];

	/**
	 * Error of a payment without hCaptcha.
	 */
	private const PAYMENT_ERROR = [ 'Please start the registration again.' ];

	/**
	 * Tested object.
	 *
	 * @var Register
	 */
	private Register $subject;

	/**
	 * Cookies sent to the browser.
	 *
	 * @var array
	 */
	private array $cookies = [];

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		hcaptcha()->settings()->set( 'honeypot', 'on' );
		hcaptcha()->settings()->set( 'set_min_submit_time', 'on' );
		hcaptcha()->settings()->set( 'memberpress_status', [ 'login', 'register' ] );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
	}

	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		unset( $_REQUEST['errors'], $_COOKIE[ $this->get_cookie_name() ] );

		parent::tearDown();
	}

	/**
	 * Test constructor and init hooks.
	 */
	public function test_constructor_and_init_hooks(): void {
		$subject = new Register();

		self::assertSame(
			10,
			has_action( 'mepr-checkout-before-submit', [ $subject, 'add_captcha' ] )
		);
		self::assertSame(
			10,
			has_action( 'mepr-validate-signup', [ $subject, 'verify' ] )
		);
		self::assertSame(
			10,
			has_action( 'mepr-txn-store', [ $subject, 'allow_payment' ] )
		);
		// MemberPress processes the forms on init with priority 10.
		self::assertSame(
			9,
			has_action( 'init', [ $subject, 'guard_payment' ] )
		);
	}

	/**
	 * Test add_captcha().
	 */
	public function test_add_captcha(): void {
		$subject = new Register();

		$expected = $this->get_hcap_form(
			[
				'action' => 'hcaptcha_memberpress_register',
				'name'   => 'hcaptcha_memberpress_register_nonce',
				'id'     => [
					'source'  => [ 'memberpress/memberpress.php' ],
					'form_id' => 'register',
				],
			]
		);

		ob_start();
		$subject->add_captcha();
		$output = (string) ob_get_clean();

		self::assertSame( $expected, $output );
		self::assertStringContainsString( 'name="hcap_hp_test"', $output );
		self::assertStringContainsString( 'name="hcap_hp_sig"', $output );
	}

	/**
	 * Test verify().
	 *
	 * @return void
	 */
	public function test_verify(): void {
		$subject = new Register();

		$errors = [ 'some errors' ];

		$this->prepare_verify_post(
			'hcaptcha_memberpress_register_nonce',
			'hcaptcha_memberpress_register'
		);

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'memberpress/memberpress.php' ],
				'form_id' => 'register',
			]
		);

		self::assertSame( $errors, $subject->verify( $errors ) );
	}

	/**
	 * Test verify().
	 *
	 * @return void
	 */
	public function test_verify_no_success(): void {
		$subject = new Register();

		$errors        = [ 'some errors' ];
		$error_message = array_merge( $errors, [ 'The hCaptcha is invalid.' ] );

		$this->prepare_verify_post(
			'hcaptcha_memberpress_register_nonce',
			'hcaptcha_memberpress_register',
			false
		);

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'memberpress/memberpress.php' ],
				'form_id' => 'register',
			]
		);

		self::assertSame( $error_message, $subject->verify( $errors ) );
	}

	/**
	 * Test verify() with a filled honeypot.
	 *
	 * @return void
	 */
	public function test_verify_filled_honeypot(): void {
		$this->prepare_verify_post(
			'hcaptcha_memberpress_register_nonce',
			'hcaptcha_memberpress_register'
		);

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'memberpress/memberpress.php' ],
				'form_id' => 'register',
			]
		);
		$_POST['hcap_hp_test']                 = 'bot';

		self::assertSame(
			[ 'Anti-spam check failed.' ],
			( new Register() )->verify( [] )
		);
	}

	/**
	 * Check the authoritative native email through the production API.
	 *
	 * @dataProvider dp_test_native_email_policy
	 *
	 * @param string $email   Native address.
	 * @param bool   $blocked Whether disposal policy rejects it.
	 */
	public function test_native_email_policy( string $email, bool $blocked ): void {
		add_filter(
			'hcap_disposable_email_domains',
			static function (): array {
				return [ 'disposable.example' => true ];
			}
		);
		wp_set_current_user( 0 );
		$_POST['user_email'] = $email;
		$_POST['email']      = 'safe@example.com';
		$this->prepare_verify_post( 'hcaptcha_memberpress_register_nonce', 'hcaptcha_memberpress_register' );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		hcaptcha()->settings()->set( 'memberpress_status', [ 'login', 'register' ] );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
		self::assertTrue( hcaptcha()->settings()->is_on( 'disposable_email' ) );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'memberpress/memberpress.php' ],
				'form_id' => 'register',
			]
		);

		$result = ( new Register() )->verify( [] );

		self::assertSame( $blocked ? [ hcap_get_error_messages()['disposable-email'] ] : [], $result );
	}

	/**
	 * Native email policy controls.
	 *
	 * @return array
	 */
	public function dp_test_native_email_policy(): array {
		return [
			'disposable email' => [ 'user@disposable.example', true ],
			'permanent email'  => [ 'safe@example.com', false ],
			'email-free data'  => [ '', false ],
		];
	}

	/**
	 * A current member's stored email wins over an unused posted address.
	 *
	 * @dataProvider dp_test_member_email_policy
	 *
	 * @param string $stored  Current member address.
	 * @param string $posted  Unused native new-member address.
	 * @param bool   $blocked Whether disposal policy rejects it.
	 */
	public function test_member_email_policy( string $stored, string $posted, bool $blocked ): void {
		add_filter(
			'hcap_disposable_email_domains',
			static function (): array {
				return [ 'disposable.example' => true ];
			}
		);
		wp_set_current_user( $this->factory()->user->create( [ 'user_email' => $stored ] ) );
		$_POST['user_email'] = $posted;
		$this->prepare_verify_post( 'hcaptcha_memberpress_register_nonce', 'hcaptcha_memberpress_register' );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		hcaptcha()->settings()->set( 'memberpress_status', [ 'login', 'register' ] );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
		self::assertTrue( hcaptcha()->settings()->is_on( 'disposable_email' ) );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'memberpress/memberpress.php' ],
				'form_id' => 'register',
			]
		);

		$result = ( new Register() )->verify( [] );

		self::assertSame( $blocked ? [ hcap_get_error_messages()['disposable-email'] ] : [], $result );
		wp_set_current_user( 0 );
	}

	/**
	 * Stored member and misleading posted email controls.
	 *
	 * @return array
	 */
	public function dp_test_member_email_policy(): array {
		return [
			'blocked stored member' => [ 'user@disposable.example', 'safe@example.com', true ],
			'allowed stored member' => [ 'safe@example.com', 'user@disposable.example', false ],
		];
	}

	/** Failed signup must not expose files to the native validator. */
	public function test_signup_upload_guard(): void {
		$subject = new Register();
		$files   = [
			'custom' => [
				'name' => 'example.txt',
				'size' => 12,
			],
		];
		$_FILES  = $files;
		do_action( 'wp_ajax_nopriv_mepr_stripe_confirm_payment' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Inspect the test fixture.
		self::assertSame( [], $_FILES );
		$errors = $subject->verify( [ 'native' ] );
		self::assertCount( 2, $errors );
		self::assertSame( 'native', $errors[0] );
	}

	/** Successful signup still runs native upload checks and retains their errors. */
	public function test_valid_signup_upload(): void {
		$subject = new Register();
		$this->prepare_verify_post( 'hcaptcha_memberpress_register_nonce', 'hcaptcha_memberpress_register' );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'memberpress/memberpress.php' ],
				'form_id' => 'register',
			]
		);
		$_FILES                                = [
			'custom' => [
				'name' => 'example.txt',
				'size' => 12,
			],
		];
		$subject->guard_uploads();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Inspect the test fixture.
		self::assertArrayHasKey( 'custom', $_FILES );
		self::assertSame( [ 'native' ], $subject->verify( [ 'native' ] ) );
	}

	/**
	 * One verified signup gives its visitor several attempts to pay for the transaction.
	 */
	public function test_payment_after_signup(): void {
		self::assertSame( [], $this->sign_up() );
		self::assertSame(
			[
				$this->get_cookie_name() => [
					'path'     => '/',
					'domain'   => '',
					'secure'   => false,
					'httponly' => true,
					'samesite' => 'Lax',
				],
			],
			$this->cookies
		);

		// Another visitor has no attempts.
		$cookie = $this->get_cookie();

		foreach ( [ '', 'wrong', strrev( $cookie ) ] as $wrong_cookie ) {
			$_COOKIE[ $this->get_cookie_name() ] = $wrong_cookie;

			self::assertSame( self::PAYMENT_ERROR, $this->pay( 'init', self::PAYMENT_FORM ) );
			self::assertSame( self::PAYMENT_ERROR, $this->pay( 'mepr_stripe_confirm_payment' ) );
		}

		$_COOKIE[ $this->get_cookie_name() ] = $cookie;

		// The payment is taken for the membership, not for the order bump.
		self::assertSame( self::PAYMENT_ERROR, $this->pay( 'init', array_merge( self::PAYMENT_FORM, [ 'mepr_transaction_id' => '11' ] ) ) );

		self::assertSame( [], $this->pay( 'init', self::PAYMENT_FORM ) );
		self::assertSame( [], $this->pay( 'mepr_stripe_confirm_payment' ) );
		self::assertSame( [], $this->pay( 'mepr_stripe_create_checkout_session' ) );

		// MemberPress updates the transaction, and it is not a new signup.
		$this->store_transaction( 10, '5', 10 );

		self::assertSame( [], $this->pay( 'init', $this->get_signup_form() ) );
		self::assertSame( [], $this->pay( 'init', self::PAYMENT_FORM ) );

		// No attempts left.
		self::assertSame( self::PAYMENT_ERROR, $this->pay( 'init', self::PAYMENT_FORM ) );
		self::assertSame( self::PAYMENT_ERROR, $this->pay( 'init', $this->get_signup_form() ) );
		self::assertSame( self::PAYMENT_ERROR, $this->pay( 'mepr_stripe_confirm_payment' ) );
		self::assertSame( self::PAYMENT_ERROR, $this->pay( 'mepr_stripe_create_checkout_session' ) );

		// The next signup of the same visitor.
		self::assertSame( [], $this->sign_up() );
		self::assertSame( $cookie, $this->get_cookie() );
		self::assertSame( [], $this->pay( 'init', self::PAYMENT_FORM ) );
	}

	/**
	 * A rejected signup does not let to pay.
	 */
	public function test_payment_after_rejected_signup(): void {
		self::assertSame( [ 'The hCaptcha is invalid.' ], $this->sign_up( false ) );
		self::assertSame( [], $this->cookies );
		self::assertSame( self::PAYMENT_ERROR, $this->pay( 'init', self::PAYMENT_FORM ) );
	}

	/**
	 * After a declined card, the single page checkout shows the signup form with hCaptcha and the existing transaction.
	 */
	public function test_payment_with_new_response(): void {
		$this->start_requests();
		$this->accept_response_once();
		$this->prepare_verify_post( 'hcaptcha_memberpress_register_nonce', 'hcaptcha_memberpress_register' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$form = $_POST + $this->get_signup_form() + [
			HCaptcha::HCAPTCHA_WIDGET_ID => HCaptcha::widget_id_value(
				[
					'source'  => [ 'memberpress/memberpress.php' ],
					'form_id' => 'register',
				]
			),
		];

		self::assertSame( [], $this->pay( 'init', $form ) );
		self::assertSame( 1, $this->siteverify );

		for ( $i = 0; $i < 5; $i++ ) {
			self::assertSame( [], $this->pay( 'init', $form ) );
		}

		self::assertSame( 1, $this->siteverify );
		self::assertNotSame( self::PAYMENT_ERROR, $this->pay( 'init', $form ) );
		self::assertCount( 1, $this->pay( 'init', $form ) );
	}

	/**
	 * Only a payment for an existing transaction needs an attempt.
	 */
	public function test_requests_without_payment(): void {
		$this->start_requests();

		self::assertSame( [], $this->pay( 'init', array_merge( self::PAYMENT_FORM, [ 'mepr_transaction_id' => '' ] ) ) );
		self::assertSame( [], $this->pay( 'init', array_merge( self::PAYMENT_FORM, [ 'mepr_transaction_id' => '0' ] ) ) );
		self::assertSame( [], $this->pay( 'init', array_merge( self::PAYMENT_FORM, [ 'mepr_transaction_id' => [ '10' ] ] ) ) );
		self::assertSame( [], $this->pay( 'init', [ 'mepr_transaction_id' => '10' ] ) );

		add_filter( 'hcap_protect_form', '__return_false' );

		self::assertSame( [], $this->pay( 'init', self::PAYMENT_FORM ) );
		self::assertSame( [], $this->pay( 'mepr_stripe_confirm_payment' ) );
	}

	/**
	 * Prepare to send forms to MemberPress.
	 *
	 * @return void
	 */
	private function start_requests(): void {
		FunctionMocker::replace(
			'setcookie',
			function ( string $name, string $value, array $options ) {
				$this->cookies[ $name ] = $options;

				return true;
			}
		);

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return '__return_null';
			}
		);

		$this->subject = $this->subject ?? new Register();

		hcaptcha()->has_result = false;
		$this->set_protected_property( $this->subject, 'verified', false );
		unset( $_REQUEST['errors'] );
	}

	/**
	 * Send the signup form for a membership and an order bump.
	 *
	 * @param bool $is_solved Whether the visitor has solved hCaptcha.
	 *
	 * @return array Errors.
	 */
	private function sign_up( bool $is_solved = true ): array {
		$this->start_requests();
		$this->prepare_verify_post( 'hcaptcha_memberpress_register_nonce', 'hcaptcha_memberpress_register', $is_solved );

		$_POST['mepr_product_id']              = '5';
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'memberpress/memberpress.php' ],
				'form_id' => 'register',
			]
		);

		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores
		$errors = (array) apply_filters( 'mepr-validate-signup', [] );

		$this->store_transaction( 10, '5' );
		$this->store_transaction( 11, '6' );

		return $errors;
	}

	/**
	 * Store a transaction.
	 *
	 * @param int      $id          Transaction ID.
	 * @param string   $product_id  Product ID.
	 * @param int|null $previous_id ID before the transaction was stored.
	 *
	 * @return void
	 */
	private function store_transaction( int $id, string $product_id, ?int $previous_id = null ): void {
		$transaction = [
			'id'         => $id,
			'product_id' => $product_id,
		];

		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores
		do_action( 'mepr-txn-store', (object) $transaction, (object) array_merge( $transaction, [ 'id' => $previous_id ] ) );
	}

	/**
	 * Send a form which pays for an existing transaction.
	 *
	 * @param string $action WordPress or AJAX action which receives the form.
	 * @param array  $form   Form fields.
	 *
	 * @return array Errors. Without them, MemberPress gets the form.
	 */
	private function pay( string $action, array $form = [ 'mepr_transaction_id' => '10' ] ): array {
		$this->start_requests();

		$_POST = $form;

		if ( 'init' !== $action ) {
			ob_start();
			do_action( 'wp_ajax_nopriv_' . $action );

			$response = (array) json_decode( (string) ob_get_clean(), true );

			return $response['errors'] ?? [];
		}

		$GLOBALS['wp_current_filter'][] = 'init'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$this->subject->guard_payment();
		array_pop( $GLOBALS['wp_current_filter'] );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$errors  = $_REQUEST['errors'] ?? [];
		$process = [
			'mepr_process_signup_form'  => 1,
			'mepr_process_payment_form' => 1,
		];

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::assertSame( $errors ? [] : array_intersect_key( $form, $process ), array_intersect_key( $_POST, $process ) );

		return $errors;
	}

	/**
	 * Get the signup form with the existing transaction.
	 *
	 * @return array
	 */
	private function get_signup_form(): array {
		return [
			'mepr_process_signup_form' => '0',
			'mepr_transaction_id'      => '10',
		];
	}

	/**
	 * Get the visitor cookie.
	 *
	 * @return string
	 */
	private function get_cookie(): string {
		return (string) Request::filter_input( INPUT_COOKIE, $this->get_cookie_name() );
	}

	/**
	 * Get the name of the visitor cookie.
	 *
	 * @return string
	 */
	private function get_cookie_name(): string {
		return 'hcap_memberpress_signup_' . COOKIEHASH;
	}
}
