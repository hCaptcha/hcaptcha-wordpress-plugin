<?php
/**
 * The 'Register' class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Affiliates;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;

/**
 * Class Register
 */
class Register {

	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_registration';

	/**
	 * Nonce name.
	 */
	private const NONCE = 'hcaptcha_registration_nonce';

	/**
	 * Affiliates dashboard registration section key.
	 */
	private const SECTION_KEY = 'registration';

	/**
	 * Error message.
	 *
	 * @var string|null
	 */
	private ?string $error_message = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->init_hooks();
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		add_action( 'affiliates_dashboard_before_section', [ $this, 'before_section' ] );
		add_action( 'affiliates_dashboard_after_section', [ $this, 'after_section' ] );
		add_filter( 'affiliates_registration_after_fields', [ $this, 'registration_fields' ] );
		add_filter( 'affiliates_registration_error_validate', [ $this, 'verify' ] );
	}

	/**
	 * Before the dashboard section.
	 *
	 * @param string|mixed $current_section_key Current section key.
	 *
	 * @return void
	 */
	public function before_section( $current_section_key ): void {
		$current_section_key = is_scalar( $current_section_key ) ? (string) $current_section_key : '';

		if ( self::SECTION_KEY !== $current_section_key ) {
			return;
		}

		ob_start();
	}

	/**
	 * After dashboard section.
	 *
	 * @param string|mixed $current_section_key Current section key.
	 *
	 * @return void
	 */
	public function after_section( $current_section_key ): void {
		$current_section_key = is_scalar( $current_section_key ) ? (string) $current_section_key : '';

		if ( self::SECTION_KEY !== $current_section_key ) {
			return;
		}

		$content = (string) ob_get_clean();

		// Older dashboard templates may not run the registration fields filter.
		$search = '<input type="submit"';
		if ( false === strpos( $content, self::NONCE ) && false !== strpos( $content, $search ) ) {
			$content = str_replace( $search, $this->registration_fields( '' ) . $search, $content );
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered dashboard HTML.
		echo $content;
	}

	/**
	 * Append the challenge inside each native registration form.
	 *
	 * @param string|mixed $content Existing field markup.
	 *
	 * @return string
	 */
	public function registration_fields( $content ): string {
		ob_start();
		$this->show_error();
		$error = ob_get_clean();
		$args  = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_expected_id(),
		];

		return $content . $error . HCaptcha::form( $args );
	}

	/**
	 * Verify register captcha.
	 *
	 * @param bool|mixed $error Error status.
	 *
	 * @return bool
	 */
	public function verify( $error ): bool {
		$error = (bool) $error;

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST['affiliates-registration-submit'] ) ) {
			return $error;
		}

		$email = is_user_logged_in() ? wp_get_current_user()->user_email : '';

		if ( class_exists( '\Affiliates_Settings_Registration' ) && function_exists( 'affiliates_sanitize_post' ) ) {
			$fields = \Affiliates_Settings_Registration::get_fields();

			if ( ! empty( $fields['user_email']['enabled'] ) ) {
				$email = \Affiliates_Utility::filter( affiliates_sanitize_post( 'user_email' ) ?? '' );
			}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified below by API::verify_post().
		} elseif ( ! is_user_logged_in() && isset( $_POST['user_email'] ) && is_string( $_POST['user_email'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified below by API::verify_post().
			$email = sanitize_email( wp_unslash( $_POST['user_email'] ) );
		}

		$this->error_message = API::verify_post(
			self::NONCE,
			self::ACTION,
			$this->get_expected_id(),
			EntryData::with_emails( [], [ $email ] )
		);

		return $error || null !== $this->error_message;
	}

	/**
	 * Show hCaptcha error.
	 *
	 * @return void
	 */
	private function show_error(): void {
		if ( null === $this->error_message ) {
			return;
		}

		?>
		<div class="error">
			<strong>
				<?php echo esc_html__( 'ERROR', 'hcaptcha-for-forms-and-more' ) . ' : '; ?>
			</strong>
			<?php echo esc_html( $this->error_message ); ?>
		</div>
		<?php
	}

	/**
	 * Get the expected form identity.
	 *
	 * @return array
	 */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'register',
		];
	}
}
