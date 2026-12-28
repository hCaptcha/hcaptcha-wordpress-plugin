<?php
/**
 * FormTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\SupportCandy;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\SupportCandy\Form;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use WP_Error;
use WP_REST_Request;
use WPSC_Current_User;

/**
 * Test the Support Candy integration.
 *
 * @group support-candy
 */
class FormTest extends HCaptchaWPTestCase {

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		require_once WP_PLUGIN_DIR . '/supportcandy/includes/class-wpsc-current-user.php';

		hcaptcha()->settings()->set( 'honeypot', 'on' );
		hcaptcha()->settings()->set( 'set_min_submit_time', 'on' );
		hcaptcha()->settings()->set( 'supportcandy_status', 'form' );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
	}

	/**
	 * Test that the rendered form contains honeypot fields.
	 *
	 * @return void
	 */
	public function test_form_contains_honeypot(): void {
		ob_start();
		( new Form() )->add_captcha();
		$output = (string) ob_get_clean();

		self::assertStringContainsString( 'name="hcap_hp_test"', $output );
		self::assertStringContainsString( 'name="hcap_hp_sig"', $output );
		self::assertStringContainsString( 'name="hcaptcha-widget-id"', $output );
	}

	/**
	 * The REST ticket must supply its own form-bound proof before customer creation.
	 */
	public function test_rest_ticket_verification(): void {
		$subject = new Form();
		$request = new WP_REST_Request( 'POST', '/supportcandy/v2/tickets' );
		$request->set_param( 'email', 'visitor@example.com' );
		self::assertSame( 0, has_filter( 'wpsc_rest_create_ticket', [ $subject, 'verify_rest_ticket' ] ) );

		$this->prepare_verify_post( 'hcaptcha_support_candy_new_topic_nonce', 'hcaptcha_support_candy_new_topic' );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'supportcandy/supportcandy.php' ],
				'form_id' => 'form',
			]
		);

		$rejected = $subject->verify_rest_ticket( [ 'errors' => new WP_Error() ], $request );
		self::assertSame( 'invalid_hcaptcha', $rejected['errors']->get_error_code() );
		$prior = [ 'errors' => new WP_Error( 'unauthorized' ) ];
		self::assertSame( $prior, $subject->verify_rest_ticket( $prior, $request ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Copy the signed fixture to this request.
		$request->set_body_params( $_POST );
		$verified = $subject->verify_rest_ticket( [ 'errors' => new WP_Error() ], $request );
		self::assertFalse( $verified['errors']->has_errors() );
	}

	/**
	 * Agents create tickets from applications, customers do not.
	 *
	 * @param bool $is_agent Whether the user is an agent.
	 *
	 * @dataProvider dp_test_rest_ticket_of_application
	 */
	public function test_rest_ticket_of_application( bool $is_agent ): void {
		$current_user = WPSC_Current_User::$current_user;
		$request      = new WP_REST_Request( 'POST', '/supportcandy/v2/tickets' );
		$request->set_param( 'email', 'customer@example.com' );

		try {
			WPSC_Current_User::$current_user = (object) [ 'is_agent' => $is_agent ];

			$data = ( new Form() )->verify_rest_ticket( [ 'errors' => new WP_Error() ], $request );
		} finally {
			WPSC_Current_User::$current_user = $current_user;
		}

		self::assertSame( ! $is_agent, $data['errors']->has_errors() );
	}

	/**
	 * Data provider for test_rest_ticket_of_application().
	 *
	 * @return array
	 */
	public function dp_test_rest_ticket_of_application(): array {
		return [
			'agent'    => [ true ],
			'customer' => [ false ],
		];
	}

	/**
	 * Test that a filled honeypot blocks ticket creation.
	 *
	 * @return void
	 */
	public function test_filled_honeypot_is_rejected(): void {
		$this->prepare_verify_post(
			'hcaptcha_support_candy_new_topic_nonce',
			'hcaptcha_support_candy_new_topic'
		);

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'supportcandy/supportcandy.php' ],
				'form_id' => 'form',
			]
		);
		$_POST['hcap_hp_test']                 = 'bot';

		self::assertSame(
			'Anti-spam check failed.',
			API::verify_post(
				'hcaptcha_support_candy_new_topic_nonce',
				'hcaptcha_support_candy_new_topic',
				[
					'source'  => [ 'supportcandy/supportcandy.php' ],
					'form_id' => 'form',
				]
			)
		);
	}

	/**
	 * Test that scripts are printed for Support Candy ticket shortcodes.
	 *
	 * @return void
	 */
	public function test_print_hcaptcha_scripts_for_ticket_shortcodes(): void {
		$subject = new Form();

		self::assertFalse( $subject->print_hcaptcha_scripts( false ) );
		self::assertSame( 'output', $subject->support_candy_shortcode_tag( 'output', 'other', [], [] ) );
		self::assertFalse( $subject->print_hcaptcha_scripts( false ) );
		self::assertSame( '', hcaptcha()->get_delay_api_event() );

		$subject->support_candy_shortcode_tag( 'output', 'supportcandy', [], [] );

		self::assertTrue( $subject->print_hcaptcha_scripts( false ) );
		self::assertSame( '', hcaptcha()->get_delay_api_event() );

		$subject = new Form();

		$subject->support_candy_shortcode_tag( 'output', 'wpsc_create_ticket', [], [] );

		self::assertTrue( $subject->print_hcaptcha_scripts( false ) );
	}

	/** The optional chatbot widget must protect guest ticket creation without affecting normal chats. */
	public function test_chatbot_ticket(): void {
		$subject = new Form();
		self::assertSame( 0, has_action( 'wp_ajax_nopriv_wpsc_chatbot_create_ticket', [ $subject, 'verify_chatbot' ] ) );
		self::assertSame( 0, has_action( 'wp_ajax_wpsc_chatbot_create_ticket', [ $subject, 'verify_chatbot' ] ) );
		ob_start();
		$subject->chatbot_form();
		self::assertSame( '', ob_get_clean() );
		wp_enqueue_script( 'wpsc-acb-chatbot', '/chatbot.js', [], '1', true );
		ob_start();
		$subject->chatbot_form();
		self::assertStringContainsString( 'hcaptcha_support_candy_new_topic_nonce', ob_get_clean() );

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function () {};
			}
		);
		ob_start();
		$subject->verify_chatbot();
		$response = json_decode( (string) ob_get_clean(), true );
		self::assertFalse( $response['success'] );
		self::assertNotEmpty( $response['data']['message'] );
	}
}
