<?php
/**
 * ChatbotTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\Tests\Integration\SupportCandy;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\SupportCandy\Chatbot;
use HCaptcha\SupportCandy\ChatbotGrant;
use HCaptcha\SupportCandy\Form;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use tad\FunctionMocker\FunctionMocker;
use WPSC_ACB_Create_Support_Ticket;
use WPSC_ACB_Tool_Executor;
use WPSC_ACB_Tool_Registry;

/**
 * Test tickets of the SupportCandy AI chatbot with the native tool of the plugin.
 *
 * @group support-candy
 */
class ChatbotTest extends HCaptchaWPTestCase {
	/**
	 * Native plugin entry file.
	 *
	 * @var string
	 */
	protected static string $plugin = 'supportcandy/supportcandy.php';

	/**
	 * Chat ID.
	 */
	private const CHAT_ID = '5d1f3f0e-7a55-4c0c-9f0c-0a4d6a7f3b21';

	/**
	 * Arguments from the language model.
	 */
	private const ARGS = [
		'confirm_create_ticket' => true,
		'customer_name'         => 'Joe Smith',
		'customer_email'        => 'joe@blocked.test',
	];

	/**
	 * Number of tickets created by the simple tool.
	 *
	 * @var int
	 */
	private static int $tickets = 0;

	/**
	 * Interleaved request invoked by the native test handler.
	 *
	 * @var callable|null
	 */
	private static $interleave;

	/**
	 * Last value of the cookie for the script.
	 *
	 * @var string|null
	 */
	private ?string $cookie = null;

	/**
	 * Load the native tool.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		ChatbotGrant::delete_all();

		$dir = WP_PLUGIN_DIR . '/supportcandy/includes/admin/ai-chatbot/';

		require_once $dir . 'controller/class-wpsc-acb-cookies.php';
		require_once $dir . 'tools/class-wpsc-acb-tool-registry.php';
		require_once $dir . 'tools/class-wpsc-acb-tool-executor.php';
		require_once $dir . 'tools/core/class-wpsc-acb-create-support-ticket.php';

		add_filter( 'wpsc_acb_tool_registry', [ WPSC_ACB_Create_Support_Ticket::class, 'register_tool' ] );
		hcaptcha()->settings()->set( 'supportcandy_status', [ 'form' ] );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
		FunctionMocker::replace(
			'setcookie',
			function ( string $name, string $value ): bool {
				self::assertSame( 'hcaptcha_support_candy_chat', $name );

				$this->cookie     = $value;
				$_COOKIE[ $name ] = $value;

				return true;
			}
		);

		self::$tickets                  = 0;
		self::$interleave               = null;
		$_COOKIE['wpsc_acb_session_id'] = self::CHAT_ID;

		new Form();
	}

	/**
	 * Remove cookies of the chat.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		ChatbotGrant::delete_all();
		unset( $_COOKIE['wpsc_acb_session_id'], $_COOKIE['hcaptcha_support_candy_chat'] );

		parent::tearDown();
	}

	/**
	 * The chatbot asks the customer about a ticket first. hCaptcha is needed with the answer.
	 *
	 * @return void
	 */
	public function test_ticket_needs_hcaptcha(): void {
		// Other messages need no hCaptcha.
		$this->send_message( null );
		self::assertNull( $this->cookie );

		$result = $this->call_tool( self::ARGS );

		self::assertTrue( $result['confirmation_required'] );
		self::assertStringStartsWith( WPSC_ACB_Create_Support_Ticket::CONFIRMATION_NEXT_STEP, $result['next_step'] );
		self::assertStringContainsString( 'security check', $result['next_step'] );
		self::assertSame( '1', $this->cookie );

		foreach ( [ null, false ] as $solved ) {
			$this->cookie = null;

			$this->send_message( $solved );

			$result = $this->call_tool( self::ARGS );

			self::assertFalse( $result['ticket_created'] );
			self::assertArrayNotHasKey( 'confirmation_required', $result );
			self::assertStringContainsString( 'security check', $result['next_step'] );
			self::assertSame( '1', $this->cookie );
		}

		$this->send_message( true );

		self::assertSame( '', $this->cookie );

		// The native tool has received the call. It does not find its question in the empty chat of this test.
		$result = $this->call_tool( self::ARGS );

		self::assertTrue( $result['confirmation_required'] );
		self::assertSame( WPSC_ACB_Create_Support_Ticket::CONFIRMATION_NEXT_STEP, $result['next_step'] );
		self::assertSame( '', $this->cookie );
	}

	/**
	 * A customer can refuse a ticket without hCaptcha.
	 *
	 * @return void
	 */
	public function test_refusal_needs_no_hcaptcha(): void {
		$this->call_tool( self::ARGS );

		self::assertSame( '1', $this->cookie );

		$result = $this->call_tool( [ 'confirm_create_ticket' => 'no' ] );

		self::assertTrue( $result['declined'] );
		self::assertSame( '', $this->cookie );

		// SupportCandy has forgotten its question, but the call still cannot create a ticket.
		self::assertArrayNotHasKey( 'confirmation_required', $this->call_tool( self::ARGS ) );
	}

	/**
	 * One solved hCaptcha is enough for one ticket, also when the tool creates it in the first call.
	 *
	 * @return void
	 */
	public function test_one_ticket_for_one_hcaptcha(): void {
		$this->use_simple_tool();

		self::assertFalse( $this->call_tool( self::ARGS )['ticket_created'] );
		self::assertSame( 0, self::$tickets );

		$this->send_message( true );

		self::assertTrue( $this->call_tool( self::ARGS )['ticket_created'] );
		self::assertSame( 1, self::$tickets );

		self::assertFalse( $this->call_tool( self::ARGS )['ticket_created'] );
		self::assertSame( 1, self::$tickets );
	}

	/** Two database connections cannot run the ticket handler under the same verification state. */
	public function test_overlapping_ticket_creation_consumes_one_proof(): void {
		global $wpdb;

		$this->use_simple_tool();
		$this->send_message( true );
		$verified_state = get_transient( 'hcaptcha_support_candy_chat_' . md5( self::CHAT_ID ) );
		$primary        = $wpdb;
		$parallel       = new \wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$parallel->set_prefix( $wpdb->prefix );
		$other            = null;
		self::$interleave = static function () use ( $primary, $parallel, &$other ): void {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Interleave an independent connection while the native handler is running.
			$GLOBALS['wpdb'] = $parallel;
			try {
				$other = Chatbot::create_ticket( self::ARGS, self::CHAT_ID );
			} finally {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the primary connection.
				$GLOBALS['wpdb'] = $primary;
			}
		};

		try {
			self::assertTrue( $this->call_tool( self::ARGS )['ticket_created'] );
			self::assertFalse( $other['ticket_created'] );
			self::assertSame( 1, self::$tickets );
			// A worker can have prefetched the old transient before the grant was claimed.
			set_transient( 'hcaptcha_support_candy_chat_' . md5( self::CHAT_ID ), $verified_state, HOUR_IN_SECONDS );
			self::assertFalse( $this->call_tool( self::ARGS )['ticket_created'] );
		} finally {
			$parallel->close();
		}
	}

	/** A changed account gets a fresh challenge and proof without reviving consumed state. */
	public function test_changed_binding_can_complete_fresh_challenge(): void {
		$this->use_simple_tool();
		$this->call_tool( self::ARGS );
		$this->send_message( true );
		$old = get_transient( 'hcaptcha_support_candy_chat_' . md5( self::CHAT_ID ) );
		// This fixture changes an existing account's session; unrelated registration integrations are not involved.
		remove_all_actions( 'user_register' );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		self::assertFalse( $this->call_tool( self::ARGS )['ticket_created'] );
		self::assertSame( '1', $this->cookie );
		self::assertFalse( get_transient( 'hcaptcha_support_candy_chat_' . md5( self::CHAT_ID ) ) );
		$this->send_message( true, 'new-account-proof' );
		$fresh = get_transient( 'hcaptcha_support_candy_chat_' . md5( self::CHAT_ID ) );
		self::assertIsArray( $fresh );
		self::assertNotSame( $old, $fresh );
		self::assertSame( '', $this->cookie );
		self::assertTrue( $this->call_tool( self::ARGS )['ticket_created'] );
		set_transient( 'hcaptcha_support_candy_chat_' . md5( self::CHAT_ID ), $fresh, HOUR_IN_SECONDS );
		self::assertFalse( $this->call_tool( self::ARGS )['ticket_created'] );
		self::assertSame( 1, self::$tickets );
	}

	/** Old chat-keyed records cannot prevent a freshly accepted response after a stale state is discarded. */
	public function test_legacy_state_requests_new_proof(): void {
		$this->use_simple_tool();
		self::assertTrue( ChatbotGrant::issue( self::CHAT_ID, [], [ 'success' => true ] ) );
		set_transient( 'hcaptcha_support_candy_chat_' . md5( self::CHAT_ID ), 'verified', HOUR_IN_SECONDS );
		self::assertFalse( $this->call_tool( self::ARGS )['ticket_created'] );
		self::assertSame( '1', $this->cookie );
		$this->send_message( true, 'new-legacy-proof' );
		self::assertTrue( $this->call_tool( self::ARGS )['ticket_created'] );
		self::assertSame( 1, self::$tickets );
	}

	/** A response grant stays specific to its chat and can be claimed only once. */
	public function test_response_proof_is_chat_bound(): void {
		$proof = ChatbotGrant::issue_for_chat( self::CHAT_ID, 'single-response', [], [ 'success' => true ] );
		self::assertNotSame( '', $proof );
		self::assertSame( '', ChatbotGrant::issue_for_chat( self::CHAT_ID, 'single-response', [], [ 'success' => true ] ) );
		self::assertNull( ChatbotGrant::redeem_for_chat( 'another-chat', $proof, [] ) );
		self::assertSame( [ 'success' => true ], ChatbotGrant::redeem_for_chat( self::CHAT_ID, $proof, [] ) );
		self::assertNull( ChatbotGrant::redeem_for_chat( self::CHAT_ID, $proof, [] ) );
	}

	/**
	 * The email policy applies to the address, which the customer has given in the chat.
	 *
	 * @return void
	 */
	public function test_email_policy(): void {
		$this->use_simple_tool();
		$this->send_message( true );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		add_filter(
			'hcap_disposable_email_domains',
			static function (): array {
				return [ 'blocked.test' => true ];
			}
		);

		$result = $this->call_tool( self::ARGS );

		self::assertFalse( $result['ticket_created'] );
		self::assertStringContainsString( hcap_get_error_messages()['disposable-email'], $result['next_step'] );
		self::assertSame( 0, self::$tickets );

		// The customer gives another address and does not solve hCaptcha again.
		self::assertTrue( $this->call_tool( [ 'customer_email' => 'joe@example.com' ] + self::ARGS )['ticket_created'] );
	}

	/**
	 * An excluded form and an unknown version of the tool stay as they are.
	 *
	 * @return void
	 */
	public function test_unchanged_tool(): void {
		self::assertSame( Chatbot::class, WPSC_ACB_Tool_Registry::get_tool_handler_class( 'create_support_ticket' ) );

		add_filter( 'hcap_protect_form', '__return_false' );

		self::assertSame(
			WPSC_ACB_Create_Support_Ticket::class,
			WPSC_ACB_Tool_Registry::get_tool_handler_class( 'create_support_ticket' )
		);

		remove_filter( 'hcap_protect_form', '__return_false' );
		remove_filter( 'wpsc_acb_tool_registry', [ WPSC_ACB_Create_Support_Ticket::class, 'register_tool' ] );

		$registry = [ 'create_support_ticket' => [ 'name' => 'create_support_ticket' ] ];

		self::assertSame( $registry, apply_filters( 'wpsc_acb_tool_registry', $registry ) );
		self::assertSame( [], apply_filters( 'wpsc_acb_tool_registry', [] ) );
	}

	/**
	 * Create a ticket. A simple handler of the tool, which asks nothing.
	 *
	 * @return array
	 */
	public static function create_simple_ticket(): array {
		if ( null !== self::$interleave ) {
			$interleave       = self::$interleave;
			self::$interleave = null;
			$interleave();
		}
		++self::$tickets;

		return [
			'success'        => true,
			'ticket_created' => true,
		];
	}

	/**
	 * Use the simple handler of the tool.
	 *
	 * @return void
	 */
	private function use_simple_tool(): void {
		add_filter(
			'wpsc_acb_tool_registry',
			static function ( array $registry ): array {
				$registry['create_support_ticket']['class']   = self::class;
				$registry['create_support_ticket']['handler'] = 'create_simple_ticket';

				return $registry;
			},
			20
		);
	}

	/**
	 * Call the tool as the chatbot does.
	 *
	 * @param array $args Arguments from the language model.
	 *
	 * @return array
	 */
	private function call_tool( array $args ): array {
		return WPSC_ACB_Tool_Executor::execute_tool_call(
			[
				'name'      => 'create_support_ticket',
				'arguments' => $args,
			],
			self::CHAT_ID
		);
	}

	/**
	 * Send a message to the chatbot.
	 *
	 * @param bool|null $solved Whether hCaptcha is solved. Null for a message without hCaptcha.
	 * @param string    $response Optional independent response for a new challenge.
	 *
	 * @return void
	 */
	private function send_message( ?bool $solved, string $response = '' ): void {
		$_POST = [ 'message' => 'Yes, please.' ];

		$this->set_protected_property( hcaptcha(), 'has_result', false );

		if ( null !== $solved ) {
			$this->prepare_verify_post( 'hcaptcha_support_candy_new_topic_nonce', 'hcaptcha_support_candy_new_topic', $solved );
			if ( '' !== $response ) {
				$_POST['h-captcha-response'] = $response;
				$this->prepare_verify_request( $response, $solved );
			}

			$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
				[
					'source'  => [ 'supportcandy/supportcandy.php' ],
					'form_id' => 'form',
				]
			);
		}

		do_action( 'wp_ajax_nopriv_wpsc_chatbot_send_message' );
	}
}
