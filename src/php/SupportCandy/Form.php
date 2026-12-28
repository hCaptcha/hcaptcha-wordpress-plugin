<?php
/**
 * The Form class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\SupportCandy;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use WP_REST_Request;
use WPSC_Current_User;

/**
 * Class Form.
 * Supports a New Ticket form.
 */
class Form extends Base {

	/**
	 * Nonce action.
	 */
	protected const ACTION = 'hcaptcha_support_candy_new_topic';

	/**
	 * Nonce name.
	 */
	protected const NAME = 'hcaptcha_support_candy_new_topic_nonce';

	/**
	 * Add captcha hook.
	 */
	protected const ADD_CAPTCHA_HOOK = 'wpsc_print_tff';

	/**
	 * Verify hook.
	 */
	protected const VERIFY_HOOK = 'wpsc_set_ticket_form';

	/**
	 * Validate before SupportCandy resolves the REST customer at priority 1.
	 */
	public function __construct() {
		parent::__construct();

		add_action( 'wp_footer', [ $this, 'chatbot_form' ], 11 );
		add_action( 'wp_ajax_wpsc_chatbot_create_ticket', [ $this, 'verify_chatbot' ], 0 );
		add_action( 'wp_ajax_nopriv_wpsc_chatbot_create_ticket', [ $this, 'verify_chatbot' ], 0 );
		add_filter( 'wpsc_rest_create_ticket', [ $this, 'verify_rest_ticket' ], 0, 2 );

		( new Chatbot( self::NAME, self::ACTION, $this->get_expected_id() ) )->init_hooks();
	}

	/**
	 * Render outside the chatbot's shadow root so the widget can be bound normally.
	 */
	public function chatbot_form(): void {
		if ( ! wp_script_is( 'wpsc-acb-chatbot' ) && ! wp_script_is( 'wpsc-acb-chatbot', 'done' ) ) {
			return;
		}

		HCaptcha::enqueue_form_upload();
		?>
		<form id="hcaptcha-wpsc-chatbot" hidden role="dialog" aria-label="<?php esc_attr_e( 'Create ticket', 'hcaptcha-for-forms-and-more' ); ?>" style="position:fixed;inset:0;margin:auto;width:fit-content;height:fit-content;max-width:100%;background:white;padding:1rem;box-shadow:0 2px 24px #0004;z-index:2147483646">
			<?php $this->add_captcha(); ?>
			<button type="button"><?php esc_html_e( 'Cancel', 'hcaptcha-for-forms-and-more' ); ?></button>
		</form>
		<?php
	}

	/** The chatbot posts user_email directly without the standard ticket field parser. */
	public function verify_chatbot(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified below.
		$email = is_string( $_POST['user_email'] ?? null ) ? sanitize_email( wp_unslash( $_POST['user_email'] ) ) : '';
		$error = API::verify_post( self::NAME, self::ACTION, $this->get_expected_id(), EntryData::with_emails( [], [ $email ] ) );
		if ( null !== $error ) {
			wp_send_json_error( [ 'message' => $error ], 400 );
		}
	}

	/**
	 * Reject an unverified REST ticket using SupportCandy's native error collection.
	 *
	 * @param array|mixed     $data    Ticket data.
	 * @param WP_REST_Request $request Ticket creation request.
	 *
	 * @return array
	 */
	public function verify_rest_ticket( $data, WP_REST_Request $request ): array {
		$data = (array) $data;

		// Agents create tickets for customers from applications, which have no widget.
		if ( $data['errors']->has_errors() || ( WPSC_Current_User::$current_user->is_agent ?? false ) ) {
			return $data;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Isolate the request from an outer form.
		$original = $_POST;
		$_POST    = [];

		try {
			$error = API::verify_post_data(
				self::NAME,
				self::ACTION,
				$request->get_params(),
				$this->get_expected_id(),
				EntryData::with_emails( [], [ $request->get_param( 'email' ) ] )
			);
		} finally {
			$_POST = $original;
		}

		if ( null !== $error ) {
			$data['errors']->add( 'invalid_hcaptcha', $error );
		}

		return $data;
	}
}
