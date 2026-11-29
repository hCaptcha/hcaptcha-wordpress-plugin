<?php
/**
 * Modern Events Calendar frontend event submission integration.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MEC;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;

/**
 * Protect the MEC frontend event submission form.
 */
class FrontendEventSubmission {
	/**
	 * Nonce action for the hCaptcha widget.
	 */
	private const ACTION = 'hcaptcha_mec_fes';

	/**
	 * Nonce name for the hCaptcha widget.
	 */
	private const NONCE = 'hcaptcha_mec_fes_nonce';

	/**
	 * Register MEC hooks.
	 */
	public function __construct() {
		NativeCaptcha::init();
		add_action( 'mec_fes_form_footer', [ $this, 'add_hcaptcha' ] );
		add_action( 'wp_ajax_mec_fes_form', [ $this, 'verify' ], 0 );
		add_action( 'wp_ajax_nopriv_mec_fes_form', [ $this, 'verify' ], 0 );
	}

	/**
	 * Render the widget after MEC's form so the frontend script can place it before submit.
	 *
	 * @param object $post Event being edited, or the new-event placeholder.
	 *
	 * @return void
	 */
	public function add_hcaptcha( object $post ): void {
		add_filter( 'hcap_delay_api_event', '__return_true' );

		wp_enqueue_script(
			'hcaptcha-mec-fes',
			constant( 'HCAPTCHA_URL' ) . '/assets/js/hcaptcha-mec-fes' . hcap_min_suffix() . '.js',
			[],
			constant( 'HCAPTCHA_VERSION' ),
			true
		);

		?>
		<div class="mec-form-row hcaptcha-mec-fes">
			<?php
			HCaptcha::form_display(
				[
					'action' => self::ACTION,
					'name'   => self::NONCE,
					'auto'   => false,
					'ajax'   => false,
					'id'     => $this->get_id( $post->ID ?? 0 ),
				]
			);
			?>
		</div>
		<?php
	}

	/**
	 * Verify hCaptcha before MEC creates or updates an event.
	 *
	 * @return void
	 */
	public function verify(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Individual fields are sanitized below; API::verify_post() checks the hCaptcha nonce.
		$mec     = isset( $_POST['mec'] ) && is_array( $_POST['mec'] ) ? wp_unslash( $_POST['mec'] ) : [];
		$post_id = isset( $mec['post_id'] ) && is_scalar( $mec['post_id'] ) ? $mec['post_id'] : 0;
		$email   = isset( $mec['fes_guest_email'] ) && is_string( $mec['fes_guest_email'] ) ? sanitize_email( $mec['fes_guest_email'] ) : '';

		$error_message = API::verify_post(
			self::NONCE,
			self::ACTION,
			$this->get_id( $post_id ),
			EntryData::with_emails( [], [ $email ] )
		);

		if ( null === $error_message ) {
			return;
		}

		wp_send_json(
			[
				'success' => 0,
				'code'    => 'HCAPTCHA_IS_INVALID',
				'message' => esc_html( $error_message ),
			]
		);
	}

	/**
	 * Bind verification to the submitted event.
	 *
	 * @param int|string $post_id MEC post ID, or -1 for a new event.
	 * @return array
	 */
	private function get_id( $post_id ): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => (int) $post_id > 0 ? absint( $post_id ) : 0,
		];
	}
}
