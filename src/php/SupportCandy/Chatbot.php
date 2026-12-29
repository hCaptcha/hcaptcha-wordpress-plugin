<?php
/**
 * Chatbot class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\SupportCandy;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use WPSC_ACB_Cookies;

/**
 * Class Chatbot.
 *
 * The AI chatbot creates a ticket itself after the customer agrees to it in a message. hCaptcha is shown with this
 * message only. The chatbot answers other messages without it.
 */
class Chatbot {

	/**
	 * Tool of the chatbot, which creates a ticket.
	 */
	private const TOOL = 'create_support_ticket';

	/**
	 * Cookie, which tells the script to show hCaptcha with the next message.
	 */
	private const COOKIE = 'hcaptcha_support_candy_chat';

	/**
	 * Prefix of the transient with the state of a chat.
	 */
	private const TRANSIENT = 'hcaptcha_support_candy_chat_';

	/**
	 * State of a chat, in which the chatbot has offered a ticket.
	 */
	private const OFFERED = 'offered';

	/**
	 * State of a chat, in which the customer has passed hCaptcha.
	 */
	private const VERIFIED = 'verified';

	/**
	 * Instruction for the language model.
	 */
	private const NOTICE = 'Also mention that a short security check will open when the customer replies.';

	/**
	 * Native handler of the tool: a class and its static method.
	 *
	 * @var string[]
	 */
	private static array $handler = [];

	/**
	 * Expected form identity.
	 *
	 * @var array
	 */
	private static array $expected_id = [];

	/**
	 * Nonce name.
	 *
	 * @var string
	 */
	private string $nonce_name;

	/**
	 * Nonce action.
	 *
	 * @var string
	 */
	private string $nonce_action;

	/**
	 * Class constructor.
	 *
	 * @param string $nonce_name   Nonce name.
	 * @param string $nonce_action Nonce action.
	 * @param array  $expected_id  Expected form identity.
	 */
	public function __construct( string $nonce_name, string $nonce_action, array $expected_id ) {
		$this->nonce_name   = $nonce_name;
		$this->nonce_action = $nonce_action;
		self::$expected_id  = $expected_id;
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	public function init_hooks(): void {
		add_filter( 'wpsc_acb_tool_registry', [ $this, 'replace_handler' ], PHP_INT_MAX );
		add_action( 'wp_ajax_wpsc_chatbot_send_message', [ $this, 'verify_message' ], 0 );
		add_action( 'wp_ajax_nopriv_wpsc_chatbot_send_message', [ $this, 'verify_message' ], 0 );
	}

	/**
	 * Replace the handler of the tool, which creates a ticket.
	 *
	 * @param array|mixed $registry Tools of the chatbot.
	 *
	 * @return array|mixed
	 */
	public function replace_handler( $registry ) {
		$tool    = $registry[ self::TOOL ] ?? [];
		$handler = [ (string) ( $tool['class'] ?? '' ), (string) ( $tool['handler'] ?? '' ) ];

		if (
			! is_callable( $handler ) ||
			/** This filter is documented in src/php/Helpers/HCaptcha.php. */
			! apply_filters( 'hcap_protect_form', true, self::$expected_id['source'], self::$expected_id['form_id'] )
		) {
			return $registry;
		}

		self::$handler = $handler;

		$registry[ self::TOOL ]['class']   = self::class;
		$registry[ self::TOOL ]['handler'] = 'create_ticket';

		return $registry;
	}

	/**
	 * Verify hCaptcha sent with a message. The chatbot answers in any case, but creates a ticket only after it.
	 *
	 * @return void
	 */
	public function verify_message(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified below.
		if ( ! isset( $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] ) ) {
			return;
		}

		if ( null !== API::verify_post( $this->nonce_name, $this->nonce_action, self::$expected_id ) ) {
			return;
		}

		$chat_id  = WPSC_ACB_Cookies::get_request_session_id();
		$response = Request::filter_input( INPUT_POST, 'h-captcha-response' );
		$proof_id = is_string( $response ) ? ChatbotGrant::issue_for_chat( $chat_id, $response, self::grant_binding(), API::get_siteverify_response() ) : '';
		if ( '' === $proof_id ) {
			return;
		}
		self::set_state(
			$chat_id,
			[
				'state' => self::VERIFIED,
				'proof' => $proof_id,
			]
		);
		self::request_hcaptcha( false );
	}

	/**
	 * Create a ticket for the chatbot.
	 *
	 * @param array|mixed  $args    Arguments from the language model.
	 * @param string|mixed $chat_id Chat ID.
	 *
	 * @return array Result for the language model.
	 */
	public static function create_ticket( $args, $chat_id ): array {
		$args    = (array) $args;
		$chat_id = (string) $chat_id;
		$state   = get_transient( self::get_transient_name( $chat_id ) );

		if ( self::VERIFIED === $state ) {
			// Cached states from before proofs were response-specific must request a new challenge.
			self::reset_verification( $chat_id, $state );

			return self::refuse( self::NOTICE );
		}
		if ( is_array( $state ) && self::VERIFIED === ( $state['state'] ?? null ) ) {
			return self::create_verified_ticket( $args, $chat_id, $state );
		}

		$is_agreed = filter_var( $args['confirm_create_ticket'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );

		if ( false === $is_agreed ) {
			self::request_hcaptcha( false );

			return self::call_handler( $args, $chat_id );
		}

		self::request_hcaptcha( true );

		// The first call in a chat never creates a ticket. SupportCandy only remembers that the customer is asked.
		if ( ! $state && defined( self::$handler[0] . '::CONFIRMATION_NEXT_STEP' ) ) {
			self::set_state( $chat_id, self::OFFERED );

			$result = self::call_handler( $args, $chat_id );

			$result['next_step'] = trim( ( $result['next_step'] ?? '' ) . ' ' . self::NOTICE );

			return $result;
		}

		return self::refuse( 'In the customer\'s own language, ask whether you should create a support ticket. ' . self::NOTICE );
	}

	/**
	 * Redeem before invoking the native handler, independently of any cached chat state.
	 *
	 * @param array  $args    Native tool arguments.
	 * @param string $chat_id Native chat identity.
	 * @param array  $state Cached verification state.
	 * @return array
	 */
	private static function create_verified_ticket( array $args, string $chat_id, array $state ): array {
		$binding  = self::grant_binding();
		$proof_id = is_string( $state['proof'] ?? null ) ? $state['proof'] : '';
		$proof    = ChatbotGrant::redeem_for_chat( $chat_id, $proof_id, $binding );
		if ( null === $proof ) {
			self::reset_verification( $chat_id, $state );

			return self::refuse( self::NOTICE );
		}

		$result = self::check_email( $args ) ?: self::call_handler( $args, $chat_id );
		// The native tool may ask for confirmation, or the customer may need to correct their email.
		if ( empty( $result['ticket_created'] ) && ! ChatbotGrant::restore_for_chat( $chat_id, $proof_id, $binding, $proof ) ) {
			self::reset_verification( $chat_id, $state );
		}

		return $result;
	}

	/**
	 * Clear stale advisory state and let the native client request a fresh proof.
	 *
	 * @param string       $chat_id Native chat identity.
	 * @param array|string $state Verification state that failed.
	 */
	private static function reset_verification( string $chat_id, $state ): void {
		if ( get_transient( self::get_transient_name( $chat_id ) ) === $state ) {
			delete_transient( self::get_transient_name( $chat_id ) );
		}
		self::request_hcaptcha( true );
	}

	/** Keep a verified chat in its original form, account and site configuration. */
	private static function grant_binding(): array {
		return [ get_current_user_id(), hcaptcha()->settings()->get_site_key(), self::$expected_id ];
	}

	/**
	 * Apply the email policy to the address, which the customer has given in the chat.
	 *
	 * @param array $args Arguments from the language model.
	 *
	 * @return array Result for the language model. An empty array if the address is allowed.
	 */
	private static function check_email( array $args ): array {
		$email = $args['customer_email'] ?? '';
		$email = is_string( $email ) ? sanitize_email( $email ) : '';
		$error = API::verify_sender( EntryData::with_emails( [ 'expected_id' => self::$expected_id ], [ $email ] ) );

		return null === $error
			? []
			: self::refuse( 'In the customer\'s own language, ask for another email address and explain: ' . $error );
	}

	/**
	 * Call the native handler of the tool.
	 *
	 * @param array  $args    Arguments from the language model.
	 * @param string $chat_id Chat ID.
	 *
	 * @return array Result for the language model.
	 */
	private static function call_handler( array $args, string $chat_id ): array {
		$result = (array) call_user_func( self::$handler, $args, $chat_id );

		if ( ! empty( $result['ticket_created'] ) ) {
			delete_transient( self::get_transient_name( $chat_id ) );
		}

		return $result;
	}

	/**
	 * Tell the language model that there is no ticket yet.
	 *
	 * @param string $next_step What the chatbot has to do.
	 *
	 * @return array
	 */
	private static function refuse( string $next_step ): array {
		return [
			// Models describe an unsuccessful call as a technical problem.
			'success'        => true,
			'ticket_created' => false,
			'next_step'      => 'Nothing has been created yet. ' . $next_step,
		];
	}

	/**
	 * Tell the script whether to show hCaptcha with the next message.
	 *
	 * @param bool $is_needed Whether hCaptcha is needed.
	 *
	 * @return void
	 */
	private static function request_hcaptcha( bool $is_needed ): void {
		if ( ! $is_needed && ! isset( $_COOKIE[ self::COOKIE ] ) ) {
			return;
		}

		setcookie(
			self::COOKIE,
			$is_needed ? '1' : '',
			[
				'expires'  => $is_needed ? time() + 15 * MINUTE_IN_SECONDS : 1,
				'path'     => '/',
				'secure'   => is_ssl(),
				'samesite' => 'Lax',
			]
		);
	}

	/**
	 * Set the state of a chat.
	 *
	 * @param string       $chat_id Chat ID.
	 * @param string|array $state   State.
	 *
	 * @return void
	 */
	private static function set_state( string $chat_id, $state ): void {
		// SupportCandy waits for the consent of the customer for 15 minutes, so the state must live longer.
		set_transient( self::get_transient_name( $chat_id ), $state, HOUR_IN_SECONDS );
	}

	/**
	 * Get the name of the transient with the state of a chat.
	 *
	 * @param string $chat_id Chat ID.
	 *
	 * @return string
	 */
	private static function get_transient_name( string $chat_id ): string {
		return self::TRANSIENT . md5( $chat_id );
	}
}
