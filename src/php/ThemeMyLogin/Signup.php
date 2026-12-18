<?php
/**
 * 'Signup' class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\ThemeMyLogin;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use Theme_My_Login_Form_Field;
use WP_Error;

/**
 * Class Signup
 */
class Signup {
	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_theme_my_login_signup';

	/**
	 * Nonce name.
	 */
	private const NONCE = 'hcaptcha_theme_my_login_signup_nonce';

	/**
	 * Error message.
	 *
	 * @var string|null
	 */
	private ?string $error_message = null;

	/**
	 * Validated user details carried into combined site signup.
	 *
	 * @var array
	 */
	private array $user_data = [];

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
		Assets::init();

		add_filter( 'tml_before_form_field', [ $this, 'add_captcha' ], 10, 4 );
		add_filter( 'wpmu_validate_user_signup', [ $this, 'verify' ], 0 );
		add_filter( 'wpmu_validate_blog_signup', [ $this, 'verify' ], 0 );
	}

	/**
	 * Add hCaptcha.
	 *
	 * @param string|mixed              $output     The output.
	 * @param string                    $form_name  The form name.
	 * @param string                    $field_name The field name.
	 * @param Theme_My_Login_Form_Field $field      The form object.
	 *
	 * @return string
	 * @noinspection PhpMissingParamTypeInspection
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_captcha( $output, string $form_name, string $field_name, $field ): string {
		$output = (string) $output;

		if (
			'submit' !== $field_name ||
			! in_array( $form_name, [ 'user_signup', 'blog_signup', 'another_blog_signup' ], true ) ||
			! did_action( 'tml_render_form' )
		) {
			return $output;
		}

		$form = '';

		if ( hcaptcha()->settings()->is( 'theme_my_login_status', 'signup' ) ) {
			$args = [
				'action' => self::ACTION,
				'name'   => self::NONCE,
				'id'     => $this->get_expected_id(),
			];

			$form = HCaptcha::form( $args );
		}

		return $this->get_error_html() . $form . $output;
	}

	/**
	 * Verify signup hCaptcha.
	 *
	 * @param array|mixed $result Signup validation result.
	 *
	 * @return array
	 */
	public function verify( $result ): array {
		$result = (array) $result;

		if ( ! did_action( 'tml_action_signup' ) && ! did_action( 'tml_action_ajax_signup' ) ) {
			return $result;
		}

		$stage = Request::filter_input( INPUT_POST, 'stage' );

		if ( 'wpmu_validate_user_signup' === current_filter() ) {
			$this->user_data = $result;
		}

		$stage_filters = [
			'validate-user-signup' => 'wpmu_validate_user_signup',
			'validate-blog-signup' => 'wpmu_validate_blog_signup',
			'gimmeanotherblog'     => 'wpmu_validate_blog_signup',
		];

		if ( ! is_string( $stage ) || ( $stage_filters[ $stage ] ?? '' ) !== current_filter() ) {
			return $result;
		}

		$result['errors'] = is_wp_error( $result['errors'] ) ? $result['errors'] : new WP_Error();

		$data = EntryData::from_post( [] );
		$user = 'gimmeanotherblog' === $stage ? (array) wp_get_current_user()->data : $this->user_data;

		if ( isset( $user['user_name'] ) && is_string( $user['user_name'] ) ) {
			$data['username'] = $user['user_name'];
		}

		$entry               = EntryData::with_emails( [ 'data' => $data ], [ $user['user_email'] ?? '' ] );
		$this->error_message = API::verify_post( self::NONCE, self::ACTION, $this->get_expected_id(), $entry );

		if ( null === $this->error_message ) {
			return $result;
		}

		$result['errors'] = HCaptcha::add_error_message( $result['errors'], $this->error_message );

		return $result;
	}

	/**
	 * Get error HTML.
	 *
	 * @return string
	 */
	public function get_error_html(): string {
		if ( null === $this->error_message ) {
			return '';
		}

		return '<span class="tml-error" id="wp-signup-hcaptcha-error">' . $this->error_message . '</span>';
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
