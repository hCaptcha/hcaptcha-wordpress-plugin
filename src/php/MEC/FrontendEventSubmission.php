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

		foreach ( [ 'mec_fes_upload_featured_image', 'mec_event_gallery_image_upload' ] as $action ) {
			add_action( 'wp_ajax_' . $action, [ $this, 'verify_upload' ], 0 );
			add_action( 'wp_ajax_nopriv_' . $action, [ $this, 'verify_upload' ], 0 );
		}
	}

	/**
	 * Render the widget after MEC's form so the frontend script can place it before submit.
	 *
	 * @param object $post Event being edited, or the new-event placeholder.
	 *
	 * @return void
	 */
	public function add_hcaptcha( object $post ): void {
		wp_enqueue_script(
			'hcaptcha-mec-fes',
			constant( 'HCAPTCHA_URL' ) . '/assets/js/hcaptcha-mec-fes' . hcap_min_suffix() . '.js',
			[ 'jquery', 'wp-hooks' ],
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
	 * Gate public image uploads before MEC handles the file. Its editor also uses the gallery action.
	 */
	public function verify_upload(): void {
		if ( current_user_can( 'upload_files' ) ) {
			return;
		}

		$this->send_error( API::verify_upload( self::NONCE, self::ACTION, $this->get_id( $this->get_post_id() ) ) );
	}

	/**
	 * Verify hCaptcha before MEC creates or updates an event.
	 *
	 * @return void
	 */
	public function verify(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Individual fields are sanitized below; API::verify_post() checks the hCaptcha nonce.
		$mec   = isset( $_POST['mec'] ) && is_array( $_POST['mec'] ) ? wp_unslash( $_POST['mec'] ) : [];
		$email = isset( $mec['fes_guest_email'] ) && is_string( $mec['fes_guest_email'] ) ? sanitize_email( sanitize_text_field( $mec['fes_guest_email'] ) ) : '';

		$error_message = API::verify_post(
			self::NONCE,
			self::ACTION,
			$this->get_id( $this->get_post_id() ),
			EntryData::with_emails( [], [ $email ] )
		);

		$this->send_error( $error_message );
	}

	/**
	 * Stop the native handler when verification failed.
	 *
	 * @param string|null $error_message Verification error.
	 */
	private function send_error( ?string $error_message ): void {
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
	 * Get the ID of the submitted event as MEC does.
	 * MEC itself checks who can edit the event, and its author can.
	 *
	 * @return int
	 */
	private function get_post_id(): int {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- API checks the hCaptcha nonce.
		if ( ! isset( $_POST['mec']['post_id'] ) || ! is_scalar( $_POST['mec']['post_id'] ) ) {
			return 0;
		}

		return (int) sanitize_text_field( sanitize_text_field( wp_unslash( $_POST['mec']['post_id'] ) ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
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
			// Booking already uses the numeric event ID for this source.
			'form_id' => (int) $post_id > 0 ? 'fes-' . absint( $post_id ) : 0,
		];
	}
}
