<?php
/**
 * APITest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\Helpers;

use HCaptcha\AutoVerify\AutoVerify;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\FormSubmitTime;
use HCaptcha\Helpers\FormSubmitTimeStore;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Settings\General;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use Mockery;
use ReflectionException;
use ReflectionMethod;
use ReflectionProperty;
use WP_Error;

/**
 * Test API class.
 *
 * @group helpers
 * @group helpers-api
 */
class APITest extends HCaptchaWPTestCase {
	/**
	 * Invalid imported timing settings use the configured field's safe default.
	 */
	public function test_invalid_minimum_submit_time_uses_default(): void {
		$classes = $this->get_protected_property( hcaptcha(), 'loaded_classes' );
		$fst     = Mockery::mock( FormSubmitTime::class );
		$fst->shouldReceive( 'verify_token' )->with( 2, true, Mockery::type( 'callable' ) )->times( 4 )->andReturn( true );
		$fst->shouldReceive( 'verify_token' )->with( 0, true, Mockery::type( 'callable' ) )->once()->andReturn( true );
		$this->set_protected_property( hcaptcha(), 'loaded_classes', [ FormSubmitTime::class => $fst ] + $classes );
		hcaptcha()->settings()->set( 'set_min_submit_time', [ 'on' ] );
		$method = new ReflectionMethod( API::class, 'check_fst_token' );
		$method->setAccessible( true );
		$consume = null;

		try {
			foreach ( [ 'not-numeric', [], -1, PHP_INT_MAX, '0' ] as $minimum ) {
				hcaptcha()->settings()->set( 'min_submit_time', $minimum );
				self::assertTrue( $method->invokeArgs( null, [ false, false, &$consume ] ) );
			}
		} finally {
			$this->set_protected_property( hcaptcha(), 'loaded_classes', $classes );
		}
	}

	/**
	 * Rejected or incomplete remote proof cannot enter local verification.
	 */
	public function test_verify_preverified_rejects_invalid_proof(): void {
		$error = hcap_get_error_messages()['fail'];

		self::assertSame( $error, API::verify_preverified( [], [ 'success' => false ] ) );
		self::assertSame( $error, API::verify_preverified( [ 'h-captcha-response' => '' ], [ 'success' => true ] ) );
	}

	/**
	 * Native POST data cannot replace the proof's widget ID after redemption.
	 */
	public function test_verify_preverified_rejects_changed_widget_id(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Preserve the test request before replacing it.
		$previous_post                         = $_POST;
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = 'original-widget-id';

		try {
			self::assertSame(
				hcap_get_error_messages()['fail'],
				API::verify_preverified(
					[
						'h-captcha-response' => 'verified-token',
						'post_data'          => [ HCaptcha::HCAPTCHA_WIDGET_ID => 'changed-widget-id' ],
					],
					[ 'success' => true ]
				)
			);
		} finally {
			$_POST = $previous_post;
		}
	}

	/**
	 * The first of two requests can log in a visitor, who still has a form signed for a guest.
	 */
	public function test_verify_preverified_after_login(): void {
		$expected_id = [
			'source'  => [],
			'form_id' => 42,
		];
		$entry       = [ 'expected_id' => $expected_id ];
		$proof       = [ 'success' => true ];
		$spam        = hcap_get_error_messages()['spam'];

		$this->prepare_verify_request( 'some response' );

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $expected_id );

		wp_set_current_user( self::factory()->user->create() );

		self::assertSame( $spam, API::verify( $entry ) );
		self::assertNull( API::verify_preverified( $entry, $proof ) );

		// The honeypot must be empty in the second request too.
		$_POST['hcap_hp_test'] = 'bot value';

		self::assertSame( $spam, API::verify_preverified( $entry, $proof ) );
	}

	/**
	 * No request result can be reused before a verification has completed.
	 */
	public function test_can_reuse_request_result_without_prior_verification(): void {
		$property = new ReflectionProperty( API::class, 'request_result' );
		$property->setAccessible( true );
		$previous = $property->getValue();
		$property->setValue( null, [] );
		$method = new ReflectionMethod( API::class, 'can_reuse_request_result' );
		$method->setAccessible( true );

		try {
			self::assertFalse( $method->invoke( null, [] ) );
		} finally {
			$property->setValue( null, $previous );
		}
	}
	/**
	 * Test verify_post_html().
	 */
	public function test_verify_post_html(): void {
		$nonce_field_name  = 'some nonce field';
		$nonce_action_name = 'some nonce action';

		$this->prepare_verify_post_html( $nonce_field_name, $nonce_action_name );

		self::assertNull( API::verify_post_html( $nonce_field_name, $nonce_action_name ) );
	}

	/**
	 * Test verify_post_html() not verified.
	 */
	public function test_verify_post_html_not_verified(): void {
		$nonce_field_name  = 'some nonce field';
		$nonce_action_name = 'some nonce action';

		$this->prepare_verify_post_html( $nonce_field_name, $nonce_action_name, false );

		self::assertSame(
			'<strong>hCaptcha error:</strong> The hCaptcha is invalid.',
			API::verify_post_html( $nonce_field_name, $nonce_action_name )
		);
	}

	/**
	 * Test verify_post_html() not verified with empty POST.
	 */
	public function test_verify_post_html_not_verified_empty_POST(): void {
		$nonce_field_name  = 'some nonce field';
		$nonce_action_name = 'some nonce action';

		$this->prepare_verify_post_html( $nonce_field_name, $nonce_action_name, null );

		self::assertSame(
			'<strong>hCaptcha error:</strong> Please complete the hCaptcha.',
			API::verify_post_html( $nonce_field_name, $nonce_action_name )
		);
	}

	/**
	 * Test verify_post() with no argument.
	 */
	public function test_verify_post_default_success(): void {
		$hcaptcha_response = 'some response';

		$this->prepare_verify_request( $hcaptcha_response );

		self::assertNull( API::verify_post() );
	}

	/**
	 * Test verify_post() with no argument.
	 */
	public function test_verify_post_default_empty(): void {
		$this->prepare_verify_request( '', false );

		self::assertSame( 'Please complete the hCaptcha.', API::verify_post() );
	}

	/**
	 * Test verify_post() checks an empty hCaptcha response before FST.
	 */
	public function test_verify_post_empty_checks_hcaptcha_before_fst(): void {
		$settings                        = (array) get_option( 'hcaptcha_settings', [] );
		$settings['set_min_submit_time'] = 'on';
		$settings['min_submit_time']     = '0';

		update_option( 'hcaptcha_settings', $settings );

		$this->prepare_verify_request( '', false );

		remove_filter( 'hcap_verify_fst_token', '__return_true' );
		add_filter(
			'hcap_verify_fst_token',
			static function () {
				return new WP_Error( 'fst-replayed-or-expired', 'Token replayed or expired.' );
			},
			9
		);

		self::assertSame( 'Please complete the hCaptcha.', API::verify_post() );
	}

	/**
	 * Test verify_post() consumes an FST token when the hCaptcha response is empty.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_verify_post_empty_consumes_fst_token(): void {
		$now       = time();
		$payload   = [
			'post_id'   => '0',
			'issued_at' => $now,
			'ttl'       => FormSubmitTime::DEFAULT_TOKEN_TTL,
			'token_id'  => wp_generate_password( 32, false ),
		];
		$fst       = new FormSubmitTime();
		$method    = $this->set_method_accessibility( $fst, 'token_from_payload' );
		$token     = (string) $method->invoke( $fst, $payload );
		$signature = explode( '-', $token, 2 )[1];
		$store     = new FormSubmitTimeStore();
		$settings  = (array) get_option( 'hcaptcha_settings', [] );

		FormSubmitTimeStore::delete_all();

		$settings['set_min_submit_time'] = 'on';
		$settings['min_submit_time']     = '0';

		update_option( 'hcaptcha_settings', $settings );
		hcaptcha()->init_hooks();

		self::assertTrue(
			$store->reserve(
				$signature,
				$payload,
				'test-client',
				$now + FormSubmitTime::DEFAULT_TOKEN_TTL,
				$now
			)
		);

		$this->prepare_verify_request( '', false );
		$_POST['hcap_fst_token'] = $token;

		try {
			self::assertSame( 'Please complete the hCaptcha.', API::verify_post() );
			self::assertFalse( $store->has( $signature, $payload ) );
		} finally {
			FormSubmitTimeStore::delete_all();
		}
	}

	/**
	 * Test FST token consumption happens before an early verification failure.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_verify_request_consumes_fst_token_before_denylist_check(): void {
		$now       = time();
		$payload   = [
			'post_id'   => '0',
			'issued_at' => $now,
			'ttl'       => FormSubmitTime::DEFAULT_TOKEN_TTL,
			'token_id'  => wp_generate_password( 32, false ),
		];
		$fst       = new FormSubmitTime();
		$method    = $this->set_method_accessibility( $fst, 'token_from_payload' );
		$token     = (string) $method->invoke( $fst, $payload );
		$signature = explode( '-', $token, 2 )[1];
		$store     = new FormSubmitTimeStore();
		$settings  = (array) get_option( 'hcaptcha_settings', [] );

		FormSubmitTimeStore::delete_all();

		$settings['set_min_submit_time'] = 'on';
		$settings['min_submit_time']     = '0';

		update_option( 'hcaptcha_settings', $settings );
		hcaptcha()->init_hooks();

		self::assertTrue(
			$store->reserve(
				$signature,
				$payload,
				'test-client',
				$now + FormSubmitTime::DEFAULT_TOKEN_TTL,
				$now
			)
		);

		$this->prepare_verify_request( 'some response', false );
		$_POST['hcap_fst_token'] = $token;

		add_filter( 'hcap_blacklist_ip', '__return_true' );

		try {
			self::assertSame( 'The hCaptcha is invalid.', API::verify_request( 'some response' ) );
			self::assertFalse( $store->has( $signature, $payload ) );
		} finally {
			remove_filter( 'hcap_blacklist_ip', '__return_true' );
			FormSubmitTimeStore::delete_all();
		}
	}

	/**
	 * Test that files check the timing token, but leave it to their form.
	 *
	 * @param array $version Version of the token.
	 *
	 * @throws ReflectionException Reflection exception.
	 * @dataProvider dp_test_verify_upload_keeps_fst_token
	 */
	public function test_verify_upload_keeps_fst_token( array $version ): void {
		$now       = time();
		$payload   = [
			'post_id'   => '0',
			'issued_at' => $now - 5,
			'ttl'       => FormSubmitTime::DEFAULT_TOKEN_TTL,
			'token_id'  => wp_generate_password( 32, false ),
		] + $version;
		$fst       = new FormSubmitTime();
		$method    = $this->set_method_accessibility( $fst, 'token_from_payload' );
		$token     = (string) $method->invoke( $fst, $payload );
		$signature = explode( '-', $token, 2 )[1];
		$settings  = (array) get_option( 'hcaptcha_settings', [] );

		$settings['set_min_submit_time'] = 'on';
		$settings['min_submit_time']     = '5';

		update_option( 'hcaptcha_settings', $settings );
		hcaptcha()->init_hooks();
		FormSubmitTimeStore::delete_all();

		if ( ! $version ) {
			( new FormSubmitTimeStore() )->reserve( $signature, $payload, 'test-client', $now + MINUTE_IN_SECONDS, $now );
		}

		$this->prepare_verify_request( 'some response' );
		remove_filter( 'hcap_verify_fst_token', '__return_true' );
		$_POST['hcap_fst_token'] = $token;

		$results = [];

		foreach ( [ 'verify_upload', 'verify_upload', 'verify_post', 'verify_upload' ] as $verify ) {
			// Each of them is a request of its own.
			hcaptcha()->has_result = false;

			$results[] = API::$verify( HCAPTCHA_NONCE, HCAPTCHA_ACTION, [] );
		}

		$payload['issued_at']    = $now;
		$_POST['hcap_fst_token'] = (string) $method->invoke( $fst, $payload + [ 'version' => 2 ] );
		hcaptcha()->has_result   = false;
		$too_fast                = API::verify_upload( HCAPTCHA_NONCE, HCAPTCHA_ACTION, [] );

		FormSubmitTimeStore::delete_all();

		$messages = hcap_get_error_messages();

		self::assertSame( [ null, null, null, $messages['fst-replayed-or-expired'] ], $results );
		self::assertSame( $messages['fst-too-fast'], $too_fast );
	}

	/**
	 * Data provider for test_verify_upload_keeps_fst_token().
	 *
	 * @return array
	 */
	public static function dp_test_verify_upload_keeps_fst_token(): array {
		return [
			'registered token' => [ [] ],
			'stateless token'  => [ [ 'version' => 2 ] ],
		];
	}

	/**
	 * Test verify_post().
	 */
	public function test_verify_post(): void {
		$nonce_field_name  = 'some nonce field';
		$nonce_action_name = 'some nonce action';

		// Not logged in.
		$this->prepare_verify_post( $nonce_field_name, $nonce_action_name );

		self::assertNull( API::verify_post( $nonce_field_name, $nonce_action_name ) );

		// Logged in.
		wp_set_current_user( 1 );

		$this->prepare_verify_post( $nonce_field_name, $nonce_action_name );

		self::assertNull( API::verify_post( $nonce_field_name, $nonce_action_name ) );
	}

	/**
	 * Test that the short POST verifier does not treat an unselected field as a native email.
	 */
	public function test_verify_post_does_not_infer_native_email(): void {
		$settings                     = (array) get_option( 'hcaptcha_settings', [] );
		$settings['disposable_email'] = [ 'on' ];
		update_option( 'hcaptcha_settings', $settings );

		$this->prepare_verify_post( HCAPTCHA_NONCE, HCAPTCHA_ACTION );
		$_POST['user_email'] = 'person@example.com';
		$_POST['email']      = 'unselected@example.com';
		$_POST['user_pass']  = 'private-password';

		add_filter( 'hcap_is_disposable_email', '__return_true' );

		self::assertNull( API::verify_post() );
	}

	/**
	 * A dynamic form's email field remains entry content without becoming a policy address.
	 *
	 * @throws ReflectionException Reflection exception.
	 * @noinspection PhpArrayWriteIsNotUsedInspection
	 */
	public function test_submission_data_keeps_unselected_email_as_content(): void {
		$method = new ReflectionMethod( API::class, 'add_submission_data' );
		$method->setAccessible( true );
		$_POST = [ 'email' => 'person@example.com' ];

		$entry = $method->invoke( null, [] );

		self::assertSame( [ 'submitted_email' => 'person@example.com' ], $entry['data'] );
		self::assertSame( [], EntryData::get_emails( $entry ) );
	}

	/**
	 * Email-only integrations receive the remaining safe form fields.
	 *
	 * @throws ReflectionException Reflection exception.
	 * @noinspection PhpArrayWriteIsNotUsedInspection
	 */
	public function test_submission_data_extends_native_email_entry(): void {
		$method = new ReflectionMethod( API::class, 'add_submission_data' );
		$method->setAccessible( true );
		$_POST = [
			'first_name'         => 'Jane',
			'last_name'          => 'Doe',
			'comment'            => 'Useful feedback',
			'email'              => 'spoof@example.org',
			'user_pass'          => 'private-password',
			'h-captcha-response' => 'proof',
		];

		$entry  = EntryData::with_emails( [], [ 'native@example.com' ] );
		$result = $method->invoke( null, $entry );

		self::assertSame(
			[
				'first_name' => 'Jane',
				'last_name'  => 'Doe',
				'name'       => 'Jane Doe',
				'comment'    => 'Useful feedback',
				'email'      => 'native@example.com',
			],
			$result['data']
		);
		self::assertSame( [ 'native@example.com' ], EntryData::get_emails( $result ) );
	}

	/**
	 * A supplied form payload stays independent of the ambient POST request.
	 *
	 * @throws ReflectionException Reflection exception.
	 * @noinspection PhpArrayWriteIsNotUsedInspection
	 */
	public function test_submission_data_uses_supplied_payload_and_preserves_native_fields(): void {
		$method = new ReflectionMethod( API::class, 'add_submission_data' );
		$method->setAccessible( true );
		$_POST = [ 'ambient_field' => 'unrelated' ];
		$entry = EntryData::with_emails(
			[
				'post_data' => [
					'username'     => 'submitted',
					'message'      => '<b>Hello</b>',
					'payment_card' => 'private',
				],
				'data'      => [ 'email' => 'native@example.com' ],
			],
			[ 'native@example.com' ]
		);

		$result = $method->invoke( null, $entry );

		self::assertSame(
			[
				'username' => 'submitted',
				'message'  => 'Hello',
				'email'    => 'native@example.com',
			],
			$result['data']
		);
		self::assertArrayNotHasKey( 'ambient_field', $result['data'] );
	}

	/**
	 * Explicit form content is not replaced by generic POST fields.
	 *
	 * @throws ReflectionException Reflection exception.
	 * @noinspection PhpArrayWriteIsNotUsedInspection
	 */
	public function test_submission_data_preserves_form_specific_entry(): void {
		$method = new ReflectionMethod( API::class, 'add_submission_data' );
		$method->setAccessible( true );
		$_POST = [ 'hidden_field' => 'unrelated' ];
		$entry = [ 'data' => [ 'message' => 'Native content' ] ];

		self::assertSame( $entry, $method->invoke( null, $entry ) );
	}

	/**
	 * Test verify_post() not verified.
	 */
	public function test_verify_post_not_verified(): void {
		$nonce_field_name  = 'some nonce field';
		$nonce_action_name = 'some nonce action';

		$this->prepare_verify_post( $nonce_field_name, $nonce_action_name, false );

		self::assertSame( 'The hCaptcha is invalid.', API::verify_post( $nonce_field_name, $nonce_action_name ) );
	}

	/**
	 * Test verify_post() not verified with empty POST.
	 */
	public function test_verify_post_not_verified_empty_POST(): void {
		$nonce_field_name  = 'some nonce field';
		$nonce_action_name = 'some nonce action';

		$this->prepare_verify_post( $nonce_field_name, $nonce_action_name, null );

		self::assertSame( 'Please complete the hCaptcha.', API::verify_post( $nonce_field_name, $nonce_action_name ) );
	}

	/**
	 * Test verify_post() not verified with a logged-in user.
	 */
	public function test_verify_post_not_verified_logged_in(): void {
		$nonce_field_name  = 'some nonce field';
		$nonce_action_name = 'some nonce action';

		$_POST[ $nonce_field_name ]  = 'wrong nonce';
		$_POST['h-captcha-response'] = 'some response';

		wp_set_current_user( 1 );

		self::assertSame( 'Bad hCaptcha nonce!', API::verify_post( $nonce_field_name, $nonce_action_name ) );
	}

	/**
	 * Test verify_request().
	 */
	public function test_verify_request(): void {
		$hcaptcha_response = 'some response';

		$this->prepare_verify_request( $hcaptcha_response );

		self::assertNull( API::verify_request( $hcaptcha_response ) );
	}

	/**
	 * Test whether verify_request() sends a local IP in the configured mode.
	 *
	 * @param string $mode Mode.
	 *
	 * @dataProvider dp_test_verify_request_sends_local_ip
	 */
	public function test_verify_request_sends_local_ip( string $mode ): void {
		$hcaptcha_response = 'some response';
		$local_ip          = '127.0.0.1';
		$settings          = (array) get_option( 'hcaptcha_settings', [] );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$previous_ip     = $_SERVER['REMOTE_ADDR'] ?? null;
		$request_checked = false;

		$settings['mode']       = $mode;
		$settings['site_key']   = 'some site key';
		$settings['secret_key'] = 'some secret key';

		update_option( 'hcaptcha_settings', $settings );
		hcaptcha()->init_hooks();

		$_SERVER['REMOTE_ADDR'] = $local_ip;

		$filter = static function ( $preempt, $parsed_args, $url ) use ( $local_ip, &$request_checked ) {
			if ( hcaptcha()->get_verify_url() !== $url ) {
				return $preempt;
			}

			$request_checked = true;

			self::assertSame( $local_ip, $parsed_args['body']['remoteip'] ?? null );
			self::assertSame( 0, $parsed_args['redirection'] );

			return [
				'response' => [ 'code' => 200 ],
				'body'     => wp_json_encode(
					[
						'success' => true,
					]
				),
			];
		};

		add_filter( 'pre_http_request', $filter, 10, 3 );

		try {
			$_POST['h-captcha-response'] = $hcaptcha_response;
			$_POST['hcap_hp_test']       = '';
			$_POST['hcap_hp_sig']        = wp_create_nonce( 'hcap_hp_test' );

			self::assertNull( API::verify_request( $hcaptcha_response ) );
			self::assertTrue( $request_checked );
		} finally {
			remove_filter( 'pre_http_request', $filter );

			if ( null === $previous_ip ) {
				unset( $_SERVER['REMOTE_ADDR'] );
			} else {
				$_SERVER['REMOTE_ADDR'] = $previous_ip;
			}
		}
	}

	/**
	 * Data provider for test_verify_request_sends_local_ip().
	 *
	 * @return array
	 */
	public function dp_test_verify_request_sends_local_ip(): array {
		return [
			'live mode'                     => [ General::MODE_LIVE ],
			'publisher test mode'           => [ General::MODE_TEST_PUBLISHER ],
			'enterprise safe end user mode' => [ General::MODE_TEST_ENTERPRISE_SAFE_END_USER ],
			'enterprise bot detected mode'  => [ General::MODE_TEST_ENTERPRISE_BOT_DETECTED ],
		];
	}

	/**
	 * Test that verify_request() reaches a host that WordPress cannot check itself.
	 *
	 * @param string $host Verification host.
	 *
	 * @dataProvider dp_test_verify_request_reaches_host
	 */
	public function test_verify_request_reaches_host( string $host ): void {
		$verify_host = static function () use ( $host ) {
			return $host;
		};
		$error_code  = null;
		$on_response = static function ( $response, $context, $transport, $args, $url ) use ( $host, &$error_code ) {
			if ( "https://$host/siteverify" === $url && is_wp_error( $response ) ) {
				$error_code = $response->get_error_code();
			}
		};

		$_POST['h-captcha-response'] = 'some response';
		$_POST['hcap_hp_test']       = '';
		$_POST['hcap_hp_sig']        = wp_create_nonce( 'hcap_hp_test' );

		add_filter( 'hcap_verify_host', $verify_host );
		add_action( 'http_api_debug', $on_response, 10, 5 );

		try {
			self::assertSame( hcap_get_error_messages()['fail'], API::verify_request( 'some response' ) );
			// WordPress accepted the URL before WP_HTTP_BLOCK_EXTERNAL stopped the request.
			self::assertSame( 'http_request_not_executed', $error_code );
		} finally {
			remove_action( 'http_api_debug', $on_response );
			remove_filter( 'hcap_verify_host', $verify_host );
		}
	}

	/**
	 * Data provider for test_verify_request_reaches_host().
	 *
	 * @return array
	 */
	public function dp_test_verify_request_reaches_host(): array {
		return [
			'host resolved by an outgoing proxy' => [ 'proxy-only.invalid' ],
			'private address of own backend'     => [ '10.1.2.3' ],
		];
	}

	/**
	 * Test that verify_request() exposes and caches the normalized siteverify response.
	 */
	public function test_verify_request_exposes_and_caches_siteverify_response(): void {
		$hcaptcha_response   = 'some response';
		$siteverify_response = [
			'success'      => true,
			'challenge_ts' => '2026-09-19T10:00:00Z',
			'hostname'     => 'test.test',
			'credit'       => true,
			'error-codes'  => [],
			'score'        => 1.0,
			'score_reason' => [ 'test-reason' ],
		];
		$expected_response   = [
			'success'      => true,
			'challenge_ts' => '2026-09-19T10:00:00Z',
			'hostname'     => 'test.test',
			'credit'       => true,
			'error-codes'  => [],
		];
		$captured_responses  = [];

		add_filter(
			'hcap_verify_request',
			static function ( $result, $deprecated, $error_info ) use ( &$captured_responses ) {
				$captured_responses[] = $error_info->siteverify;

				return $result;
			},
			PHP_INT_MAX,
			3
		);

		$this->prepare_verify_request( $hcaptcha_response, $siteverify_response );

		self::assertNull( API::verify_request( $hcaptcha_response ) );
		self::assertNull( API::verify_request( $hcaptcha_response ) );
		self::assertSame( [ $expected_response, $expected_response ], $captured_responses );
		self::assertSame( $expected_response, API::get_siteverify_response() );
	}

	/**
	 * Test verify() with expected widget id.
	 */
	public function test_verify_with_expected_widget_id(): void {
		$nonce_field_name  = 'some nonce field';
		$nonce_action_name = 'some nonce action';
		$expected_id       = [
			'source'  => [ 'test/source' ],
			'form_id' => 'test-form',
		];

		$this->prepare_verify_post( $nonce_field_name, $nonce_action_name );

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $expected_id );

		self::assertNull(
			API::verify(
				[
					'nonce_name'   => $nonce_field_name,
					'nonce_action' => $nonce_action_name,
					'expected_id'  => $expected_id,
				]
			)
		);
	}

	/**
	 * Test verify() with a honeypot override in the expected widget id.
	 */
	public function test_verify_with_honeypot_override_in_expected_widget_id(): void {
		$nonce_field_name  = 'some nonce field';
		$nonce_action_name = 'some nonce action';
		$expected_id       = [
			'source'  => [ 'test/source' ],
			'form_id' => 'test-form',
		];
		$actual_id         = array_merge( $expected_id, [ 'honeypot' => false ] );

		$this->prepare_verify_post( $nonce_field_name, $nonce_action_name );

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $actual_id );

		self::assertNull(
			API::verify(
				[
					'nonce_name'   => $nonce_field_name,
					'nonce_action' => $nonce_action_name,
					'expected_id'  => $expected_id,
				]
			)
		);
	}

	/**
	 * Test verify() with unexpected widget id.
	 */
	public function test_verify_with_unexpected_widget_id(): void {
		$nonce_field_name  = 'some nonce field';
		$nonce_action_name = 'some nonce action';
		$expected_id       = [
			'source'  => [ 'test/source' ],
			'form_id' => 'test-form',
		];
		$actual_id         = [
			'source'  => [ 'test/source' ],
			'form_id' => 'other-form',
		];

		$filtered_expected_id = null;

		add_filter(
			'hcap_verify_request',
			static function ( $result, $deprecated, $error_info ) use ( &$filtered_expected_id ) {
				$filtered_expected_id = $error_info->expected_id;

				return $result;
			},
			10,
			3
		);

		$this->prepare_verify_post( $nonce_field_name, $nonce_action_name );

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $actual_id );

		self::assertSame(
			'Bad hCaptcha signature!',
			API::verify(
				[
					'nonce_name'   => $nonce_field_name,
					'nonce_action' => $nonce_action_name,
					'expected_id'  => $expected_id,
				]
			)
		);
		self::assertSame( $expected_id, $filtered_expected_id );
	}

	/**
	 * Test verify() with missing expected widget id.
	 */
	public function test_verify_with_missing_expected_widget_id(): void {
		$nonce_field_name  = 'some nonce field';
		$nonce_action_name = 'some nonce action';
		$expected_id       = [
			'source'  => [],
			'form_id' => 0,
		];

		$this->prepare_verify_post( $nonce_field_name, $nonce_action_name );

		self::assertSame(
			'Bad hCaptcha signature!',
			API::verify(
				[
					'nonce_name'   => $nonce_field_name,
					'nonce_action' => $nonce_action_name,
					'expected_id'  => $expected_id,
				]
			)
		);
	}

	/**
	 * Test verify() cleans post data after unexpected widget id.
	 */
	public function test_verify_cleans_post_data_after_unexpected_widget_id(): void {
		$nonce_field_name  = 'some nonce field';
		$nonce_action_name = 'some nonce action';
		$expected_id       = [
			'source'  => [ 'test/source' ],
			'form_id' => 'test-form',
		];
		$actual_id         = [
			'source'  => [ 'test/source' ],
			'form_id' => 'other-form',
		];
		$post_data         = [
			$nonce_field_name            => wp_create_nonce( $nonce_action_name ),
			'h-captcha-response'         => 'some response',
			HCaptcha::HCAPTCHA_WIDGET_ID => HCaptcha::widget_id_value( $actual_id ),
		];

		self::assertSame(
			'Bad hCaptcha signature!',
			API::verify(
				[
					'nonce_name'   => $nonce_field_name,
					'nonce_action' => $nonce_action_name,
					'post_data'    => $post_data,
					'expected_id'  => $expected_id,
				]
			)
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::assertArrayNotHasKey( HCaptcha::HCAPTCHA_WIDGET_ID, $_POST );
	}

	/**
	 * Test verify_request() when protection is not enabled.
	 */
	public function test_verify_request_when_protection_not_enabled(): void {
		$hcaptcha_response = 'some response';
		$expected_id       = [
			'source'  => [ 'test-public-form' ],
			'form_id' => 123,
		];

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $expected_id );

		add_filter( 'hcap_protect_form', '__return_false' );

		self::assertNull( API::verify_request( $hcaptcha_response, [ 'expected_id' => $expected_id ] ) );
	}

	/**
	 * Test verify_request() with missing keys.
	 */
	public function test_verify_request_with_missing_keys(): void {
		$request_count = 0;
		$empty_key     = static function () {
			return '';
		};

		add_filter( 'hcap_site_key', $empty_key );
		add_filter( 'hcap_secret_key', $empty_key );
		add_filter(
			'pre_http_request',
			static function ( $preempt ) use ( &$request_count ) {
				++$request_count;

				return $preempt;
			}
		);

		self::assertSame(
			'Site Key and Secret Key are required.',
			API::verify_request( 'some response' )
		);
		self::assertSame( 0, $request_count );
	}

	/**
	 * Test verify_request() with an empty string as an argument.
	 */
	public function test_verify_request_empty(): void {
		$this->prepare_verify_request( '', false );

		self::assertSame(
			'Please complete the hCaptcha.',
			API::verify_request( '' )
		);
	}

	/**
	 * Reject unusable responses without caching a successful verification.
	 *
	 * @param int|null        $status HTTP status code.
	 * @param array|bool|null $body   Siteverify response.
	 *
	 * @dataProvider dp_test_verify_request_not_verified
	 */
	public function test_verify_request_not_verified( ?int $status, $body ): void {
		$this->prepare_verify_request( 'token', $body, $status );

		self::assertSame( hcap_get_error_messages()['fail'], API::verify_request( 'token' ) );
		self::assertFalse( API::get_siteverify_response()['success'] ?? false );
	}

	/**
	 * Data provider for test_verify_request_not_verified().
	 *
	 * @return array
	 */
	public function dp_test_verify_request_not_verified(): array {
		return [
			'rejected'        => [ 200, false ],
			'empty body'      => [ 200, null ],
			'missing status'  => [ null, true ],
			'redirect'        => [ 302, true ],
			'server error'    => [ 503, true ],
			'missing success' => [ 200, [ 'error-codes' => [ 'bad-request' ] ] ],
			'string success'  => [ 200, [ 'success' => 'false' ] ],
			'integer success' => [ 200, [ 'success' => 1 ] ],
			'string codes'    => [
				200,
				[
					'success'     => false,
					'error-codes' => 'bad-request',
				],
			],
		];
	}

	/**
	 * Only normalized string codes are used for messages and cached error codes.
	 */
	public function test_verify_request_normalizes_error_codes(): void {
		$this->prepare_verify_request(
			'token',
			[
				'success'     => false,
				'error-codes' => [ [], null, true, ' bad-request ' ],
			]
		);

		self::assertSame( hcap_get_error_message( 'bad-request' ), API::verify_request( 'token' ) );
		self::assertSame( [ 'bad-request' ], API::get_siteverify_response()['error-codes'] );
	}

	/**
	 * Test verify_post_data().
	 */
	public function test_verify_post_data(): void {
		$hcaptcha_response = 'some response';

		$this->prepare_verify_request( $hcaptcha_response );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$post_data = $_POST;
		$_POST     = [];

		self::assertNull( API::verify_post_data( HCAPTCHA_NONCE, HCAPTCHA_ACTION, $post_data ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::assertArrayNotHasKey( 'h-captcha-response', $_POST );
	}

	/**
	 * Test that supplied POST data and a native email entry are verified together.
	 */
	public function test_verify_post_data_collects_entry_data(): void {
		$settings                     = (array) get_option( 'hcaptcha_settings', [] );
		$settings['disposable_email'] = [ 'on' ];
		update_option( 'hcaptcha_settings', $settings );

		$this->prepare_verify_request( 'some response' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$post_data                  = $_POST;
		$post_data['billing_email'] = 'person@example.com';
		$_POST                      = [];

		add_filter( 'hcap_is_disposable_email', '__return_true' );

		self::assertSame(
			'Please use a permanent email address.',
			API::verify_post_data(
				HCAPTCHA_NONCE,
				HCAPTCHA_ACTION,
				$post_data,
				[],
				[ 'email_addresses' => [ 'person@example.com' ] ]
			)
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::assertArrayNotHasKey( 'billing_email', $_POST );
	}

	/**
	 * Test verify() without nonce and expected widget id.
	 */
	public function test_verify_without_nonce_and_expected_widget_id(): void {
		$hcaptcha_response = 'some response';

		$this->prepare_verify_request( $hcaptcha_response );

		self::assertNull(
			API::verify(
				[
					'nonce_name'         => null,
					'nonce_action'       => null,
					'h-captcha-response' => $hcaptcha_response,
				]
			)
		);
	}

	/**
	 * Test that direct form verification preserves the native email entry.
	 */
	public function test_verify_preserves_native_email_with_default_data(): void {
		$settings                     = (array) get_option( 'hcaptcha_settings', [] );
		$settings['disposable_email'] = [ 'on' ];
		update_option( 'hcaptcha_settings', $settings );

		$this->prepare_verify_request( 'some response' );
		$_POST['user_email'] = 'person@example.com';

		add_filter( 'hcap_is_disposable_email', '__return_true' );

		self::assertSame(
			'Please use a permanent email address.',
			API::verify( [ 'email_addresses' => [ 'person@example.com' ] ] )
		);
	}

	/**
	 * Test that form entry and transport data are absent from the siteverify body.
	 *
	 * @return void
	 */
	public function test_verify_does_not_send_form_data_to_siteverify(): void {
		$hcaptcha_response = 'some response';
		$this->prepare_verify_request( $hcaptcha_response );

		self::assertNull(
			API::verify(
				[
					'h-captcha-response' => $hcaptcha_response,
					'data'               => [ 'password' => 'private-password' ],
					'post_data'          => [ 'payment_method' => 'private-payment-data' ],
				]
			)
		);
	}

	/**
	 * Test verify_request() for a denylisted IP.
	 */
	public function test_verify_request_denylisted_ip(): void {
		add_filter( 'hcap_blacklist_ip', '__return_true' );

		self::assertSame( 'The hCaptcha is invalid.', API::verify_request( 'some response' ) );
	}

	/**
	 * Test verify_sender().
	 *
	 * @param bool        $denylisted Whether the sender's IP is denylisted.
	 * @param bool        $policy     Whether the email policy is on.
	 * @param bool        $protect    Whether the form is protected.
	 * @param string|null $expected   Expected error message.
	 * @param array       $codes      Expected error codes.
	 *
	 * @dataProvider dp_test_verify_sender
	 */
	public function test_verify_sender( bool $denylisted, bool $policy, bool $protect, ?string $expected, array $codes ): void {
		$expected_id = [
			'source'  => [ 'some-plugin/some-plugin.php' ],
			'form_id' => 23,
		];
		$entry       = EntryData::with_emails( [ 'expected_id' => $expected_id ], [ 'person@disposable.test' ] );
		$reported    = [];

		hcaptcha()->settings()->set( 'disposable_email', $policy ? [ 'on' ] : [] );
		add_filter( 'hcap_is_disposable_email', '__return_true' );

		add_filter(
			'hcap_blacklist_ip',
			static function () use ( $denylisted ) {
				return $denylisted;
			}
		);
		add_filter(
			'hcap_protect_form',
			static function ( $value, $source, $form_id ) use ( $protect, $expected_id ) {
				return compact( 'source', 'form_id' ) === $expected_id ? $protect : $value;
			},
			10,
			3
		);
		add_filter(
			'hcap_verify_request',
			static function ( $result, $deprecated, $error_info ) use ( &$reported ) {
				$reported[] = [ $result, $error_info->codes, $error_info->expected_id ];

				return $result;
			},
			10,
			3
		);

		self::assertSame( $expected, API::verify_sender( $entry ) );

		// Only a rejection is reported, as no hCaptcha response is verified here.
		self::assertSame( null === $expected ? [] : [ [ $expected, $codes, $expected_id ] ], $reported );
	}

	/**
	 * Data provider for test_verify_sender().
	 *
	 * @return array
	 */
	public function dp_test_verify_sender(): array {
		$fail  = 'The hCaptcha is invalid.';
		$email = 'Please use a permanent email address.';

		return [
			'allowed sender'                      => [ false, false, true, null, [] ],
			'denylisted sender'                   => [ true, false, true, $fail, [ 'fail' ] ],
			'disposable email'                    => [ false, true, true, $email, [ 'disposable-email' ] ],
			'denylisted sender, disposable email' => [ true, true, true, $fail, [ 'fail' ] ],
			'disposable email in an exempt form'  => [ false, true, false, null, [] ],
			'denylisted sender in an exempt form' => [ true, true, false, $fail, [ 'fail' ] ],
		];
	}

	/**
	 * Test verify_request() with a failed honeypot.
	 */
	public function test_verify_request_honeypot_failure(): void {
		$hcaptcha_response = 'some response';

		$this->prepare_verify_request( $hcaptcha_response );

		$_POST['hcap_hp_test'] = 'bot value';

		self::assertSame( 'Anti-spam check failed.', API::verify_request( $hcaptcha_response ) );

		hcaptcha()->has_result = false;
		$_POST['hcap_hp_test'] = [ 'nested' ];

		self::assertSame( 'Anti-spam check failed.', API::verify_request( $hcaptcha_response ) );
	}

	/**
	 * A signed widget without an expected identity cannot disable the honeypot.
	 */
	public function test_verify_request_unbound_widget_cannot_disable_honeypot(): void {
		$hcaptcha_response = 'some response';

		$this->prepare_verify_request( $hcaptcha_response );

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'   => [],
				'form_id'  => 0,
				'honeypot' => false,
			]
		);
		$_POST['hcap_hp_test']                 = 'bot value';

		self::assertSame( 'Anti-spam check failed.', API::verify_request( $hcaptcha_response ) );
	}

	/**
	 * A custom handler has no expected identity. It accepts forms that are rendered without the additional fields.
	 *
	 * @param array       $id       Identity of the rendered form.
	 * @param string|null $expected Expected result.
	 *
	 * @dataProvider dp_test_verify_request_without_additional_fields
	 */
	public function test_verify_request_without_additional_fields( array $id, ?string $expected ): void {
		$hcaptcha_response = 'some response';

		$this->prepare_verify_request( $hcaptcha_response );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
		hcaptcha()->settings()->set( 'honeypot', 'on' );

		unset( $_POST['hcap_hp_test'], $_POST['hcap_hp_sig'] );

		if ( $id['source'] ) {
			hcaptcha()->settings()->set( 'set_min_submit_time', 'on' );
			remove_filter( 'hcap_verify_fst_token', '__return_true' );
			unset( $_POST['hcap_fst_token'] );
		}

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $id );

		self::assertSame( $expected, API::verify_request( $hcaptcha_response ) );
	}

	/**
	 * Data provider for test_verify_request_without_additional_fields().
	 *
	 * @return array
	 */
	public function dp_test_verify_request_without_additional_fields(): array {
		return [
			'shortcode'                       => [
				[
					'source'  => [],
					'form_id' => 0,
				],
				'Anti-spam check failed.',
			],
			'shortcode with honeypot="false"' => [
				[
					'source'   => [],
					'form_id'  => 0,
					'honeypot' => false,
				],
				null,
			],
			'form of another plugin'          => [
				[
					'source'  => [ 'some-plugin/some-plugin.php' ],
					'form_id' => 1,
				],
				null,
			],
		];
	}

	/**
	 * Test verify_request() with honeypot enabled by the signed widget id.
	 */
	public function test_verify_request_honeypot_enabled_by_widget_id(): void {
		$hcaptcha_response = 'some response';

		$this->prepare_verify_request( $hcaptcha_response );

		$settings             = (array) get_option( 'hcaptcha_settings', [] );
		$settings['honeypot'] = [ '' ];

		update_option( 'hcaptcha_settings', $settings );
		hcaptcha()->init_hooks();

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'   => [],
				'form_id'  => 0,
				'honeypot' => true,
			]
		);
		$_POST['hcap_hp_test']                 = 'bot value';

		self::assertSame( 'Anti-spam check failed.', API::verify_request( $hcaptcha_response ) );
	}

	/**
	 * Test verify_request() ignores a honeypot override with an invalid signature.
	 */
	public function test_verify_request_ignores_unsigned_honeypot_override(): void {
		$hcaptcha_response = 'some response';

		$this->prepare_verify_request( $hcaptcha_response );

		$widget_id = HCaptcha::widget_id_value(
			[
				'source'   => [],
				'form_id'  => 0,
				'honeypot' => false,
			]
		);

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $widget_id . 'tampered';
		$_POST['hcap_hp_test']                 = 'bot value';

		self::assertSame( 'Anti-spam check failed.', API::verify_request( $hcaptcha_response ) );
	}

	/**
	 * An unsigned form source must not disable timing protection.
	 *
	 * @param string|null $token          Timing token, or null for a missing field.
	 * @param string      $expected_error Expected verification error.
	 *
	 * @dataProvider dp_test_verify_request_ignores_unsigned_fst_source
	 */
	public function test_verify_request_ignores_unsigned_fst_source( ?string $token, string $expected_error ): void {
		$settings                        = (array) get_option( 'hcaptcha_settings', [] );
		$settings['set_min_submit_time'] = [ 'on' ];
		$settings['honeypot']            = [ '' ];
		update_option( 'hcaptcha_settings', $settings );
		$this->prepare_verify_request( 'some response' );
		remove_filter( 'hcap_verify_fst_token', '__return_true' );

		if ( null === $token ) {
			unset( $_POST['hcap_fst_token'] );
		} else {
			$_POST['hcap_fst_token'] = $token;
		}

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ AutoVerify::class ],
				'form_id' => 0,
			]
		) . 'tampered';

		self::assertSame( $expected_error, API::verify_request( 'some response' ) );
		self::assertTrue( hcaptcha()->settings()->is_on( 'set_min_submit_time' ) );
	}

	/**
	 * Data provider for test_verify_request_ignores_unsigned_fst_source().
	 *
	 * @return array
	 */
	public function dp_test_verify_request_ignores_unsigned_fst_source(): array {
		$preparation_error = 'Unable to prepare the form. Please check your connection and try submitting again.';

		return [
			'missing token'     => [ null, $preparation_error ],
			'empty token'       => [ '', $preparation_error ],
			'invalid signature' => [ 'invalid-token', 'Signature mismatch.' ],
		];
	}

	/**
	 * Test verify_request() without a Form Submit Time object.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_verify_request_without_fst_object(): void {
		$hcaptcha_response = 'some response';
		$settings          = (array) get_option( 'hcaptcha_settings', [] );

		$settings['set_min_submit_time'] = [ 'on' ];

		update_option( 'hcaptcha_settings', $settings );
		$this->prepare_verify_request( $hcaptcha_response );

		remove_filter( 'hcap_verify_fst_token', '__return_true' );

		$loaded_classes = $this->get_protected_property( hcaptcha(), 'loaded_classes' );
		$no_fst_classes = $loaded_classes;

		unset( $no_fst_classes[ FormSubmitTime::class ] );

		$this->set_protected_property( hcaptcha(), 'loaded_classes', $no_fst_classes );

		try {
			self::assertSame( 'FST object does not exist.', API::verify_request( $hcaptcha_response ) );
		} finally {
			$this->set_protected_property( hcaptcha(), 'loaded_classes', $loaded_classes );
		}
	}

	/**
	 * Test verify_request() with a failed Form Submit Time token.
	 */
	public function test_verify_request_fst_token_failure(): void {
		$hcaptcha_response = 'some response';
		$settings          = (array) get_option( 'hcaptcha_settings', [] );

		$settings['set_min_submit_time'] = [ 'on' ];

		update_option( 'hcaptcha_settings', $settings );
		$this->prepare_verify_request( $hcaptcha_response );

		remove_filter( 'hcap_verify_fst_token', '__return_true' );
		add_filter(
			'hcap_verify_fst_token',
			static function () {
				return new WP_Error( 'fst-replayed-or-expired', 'Token replayed or expired.' );
			}
		);

		self::assertSame( 'Token replayed or expired.', API::verify_request( $hcaptcha_response ) );
	}

	/**
	 * Test verify_request() with a disposable email.
	 */
	public function test_verify_request_disposable_email_failure(): void {
		$hcaptcha_response = 'some response';
		$settings          = (array) get_option( 'hcaptcha_settings', [] );

		$settings['disposable_email'] = [ 'on' ];

		update_option( 'hcaptcha_settings', $settings );
		$this->prepare_verify_request( $hcaptcha_response );

		add_filter( 'hcap_is_disposable_email', '__return_true' );

		self::assertSame(
			'Please use a permanent email address.',
			API::verify_request(
				$hcaptcha_response,
				[
					'data' => [ 'email' => 'test@example.com' ],
				]
			)
		);
	}

	/**
	 * Test verify_request() with a remote request error.
	 */
	public function test_verify_request_remote_error(): void {
		$hcaptcha_response = 'some response';
		$hcaptcha_settings = (array) get_option( 'hcaptcha_settings', [] );
		$filter            = static function () {
			return new WP_Error( 'remote-error', 'Connection to private-proxy.internal failed.' );
		};

		$_POST['h-captcha-response'] = $hcaptcha_response;
		$_POST['hcap_hp_test']       = '';
		$_POST['hcap_hp_sig']        = wp_create_nonce( 'hcap_hp_test' );

		$hcaptcha_settings['secret_key']              = 'test secret';
		$hcaptcha_settings['site_key']                = 'test site';
		$hcaptcha_settings['mode']                    = General::MODE_LIVE;
		$hcaptcha_settings['trusted_address_headers'] = [ 'HTTP_CLIENT_IP' ];

		update_option( 'hcaptcha_settings', $hcaptcha_settings );
		hcaptcha()->init_hooks();

		$_SERVER['HTTP_CLIENT_IP'] = '7.7.7.7';

		add_filter( 'pre_http_request', $filter );

		try {
			self::assertSame( hcap_get_error_messages()['fail'], API::verify_request( $hcaptcha_response ) );
		} finally {
			remove_filter( 'pre_http_request', $filter );
		}
	}
}
