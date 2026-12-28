<?php
/**
 * LoginBase class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Abstracts;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\LoginAttempts;
use WP_Error;
use WP_User;

/**
 * Class LoginBase
 */
abstract class LoginBase {

	/**
	 * Nonce action.
	 */
	protected const ACTION = 'hcaptcha_login';

	/**
	 * Nonce name.
	 */
	protected const NONCE = 'hcaptcha_login_nonce';

	/**
	 * Settings for signed login form contexts.
	 */
	private const FORM_SETTINGS = [
		'wp-login'           => 'wp_status',
		'elementor-login'    => 'elementor_pro_status',
		'divi-login'         => 'divi_status',
		'divi_builder-login' => 'divi_builder_status',
		'extra-login'        => 'extra_status',
	];

	/**
	 * Native wp-login.php actions that do not process the login form.
	 */
	private const NON_LOGIN_ACTIONS = [
		'confirm_admin_email',
		'postpass',
		'logout',
		'lostpassword',
		'retrievepassword',
		'resetpass',
		'rp',
		'register',
		'checkemail',
		'confirmaction',
	];

	/**
	 * Legacy login attempts the data option name.
	 */
	public const LOGIN_DATA = 'hcaptcha_login_data';

	/**
	 * User IP.
	 *
	 * @var string
	 */
	protected $ip;

	/**
	 * Login attempts store.
	 *
	 * @var LoginAttempts
	 */
	protected LoginAttempts $login_attempts;

	/**
	 * Login attempts record captured before authentication.
	 *
	 * @var string|null
	 */
	protected ?string $login_attempts_reset_token = null;

	/**
	 * The last native WordPress failed-login event recorded in this request.
	 *
	 * All enabled LoginBase integrations receive wp_login_failed. Deduplicating
	 * that action prevents one authentication failure from incrementing once per
	 * enabled integration.
	 *
	 * @var int
	 */
	private static int $last_wp_login_failed_action = 0;

	/**
	 * Result of the early signature check: the number of the wp_authenticate_user run and the error, if any.
	 *
	 * @var array{0: int, 1: WP_Error|null}
	 */
	private array $early_check = [ 0, null ];

	/**
	 * The hCaptcha was shown by the current class.
	 *
	 * @var bool
	 */
	protected bool $hcaptcha_shown = false;

	/**
	 * Login form shown.
	 *
	 * @var bool
	 */
	private bool $login_form_shown = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->ip             = hcap_get_user_ip();
		$this->login_attempts = new LoginAttempts();
		$this->login_attempts->retire_legacy();

		if ( 0 < $this->get_login_limit() ) {
			$this->login_attempts_reset_token = $this->login_attempts->get_reset_token( $this->ip, time() );
		}

		$this->init_hooks();
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	protected function init_hooks(): void {
		add_action( 'hcap_signature', [ $this, 'display_signature' ] );
		add_action( 'login_form', [ $this, 'display_signature' ], PHP_INT_MAX, 0 );
		add_filter( 'login_form_middle', [ $this, 'add_signature' ], PHP_INT_MAX, 2 );
		add_filter( 'wp_authenticate_user', [ $this, 'check_signature_early' ], 10, 2 );
		add_filter( 'wp_authenticate_user', [ $this, 'check_signature' ], PHP_INT_MAX, 2 );
		add_filter( 'authenticate', [ $this, 'hide_login_error' ], 100, 3 );
		add_filter( 'hcap_auto_verify_unmatched_form', [ $this, 'defer_auto_verification' ], 10, 3 );
		add_filter( 'hcap_wp_login_can_skip_verification', [ $this, 'allow_wp_login_skip_verification' ] );

		$this->init_login_attempt_hooks();

		add_action( 'hcap_delay_api', [ $this, 'delay_api' ], 0 );
	}

	/**
	 * Register adaptive login counters for integrations with custom hooks.
	 *
	 * Count a failure before other handlers, as plugins with their own login page redirect and exit here.
	 *
	 * @return void
	 */
	protected function init_login_attempt_hooks(): void {
		add_action( 'wp_login', [ $this, 'login' ], 10, 2 );
		add_action( 'wp_login_failed', [ $this, 'login_failed' ], PHP_INT_MIN );
	}

	/**
	 * Display signature.
	 *
	 * @param string|mixed $form_id Signed rendering context, independent of the login threshold.
	 *
	 * @return void
	 */
	public function display_signature( $form_id = 'login' ): void {
		$form_id = is_scalar( $form_id ) ? (string) $form_id : '';

		$this->login_form_shown = true;
		$form_id                = doing_action( 'login_form' ) && $this->is_wp_login_form() ? 'wp-login' : $form_id;

		HCaptcha::display_signature( static::class, $form_id, $this->hcaptcha_shown );
	}

	/**
	 * Add signature.
	 *
	 * @param string|mixed $content Content to display. Default empty.
	 * @param array        $args    Array of login form arguments.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 * @noinspection PhpMissingParamTypeInspection
	 */
	public function add_signature( $content, $args ): string {
		$content = (string) $content;

		ob_start();
		$this->display_signature();

		return $content . ob_get_clean();
	}

	/**
	 * Defer an unmatched auto-verified request to its signed login verifier.
	 *
	 * @param array|null|mixed $registered_form Registered auto-verified form.
	 * @param string           $path            Request path.
	 * @param string           $widget_id       Submitted widget ID.
	 *
	 * @return array|null|mixed
	 */
	public function defer_auto_verification( $registered_form, string $path, string $widget_id ) {
		$login_path = untrailingslashit( (string) wp_parse_url( wp_login_url(), PHP_URL_PATH ) );
		$id_info    = HCaptcha::decode_id_info();

		if (
			$login_path === $path &&
			$this->is_authentication_action() &&
			$widget_id &&
			$id_info['valid'] &&
			$this->get_expected_id() === $id_info['id'] &&
			HCaptcha::widget_id_value( $id_info['id'] ) === $widget_id &&
			$this->is_login_verification_owner()
		) {
			return null;
		}

		return $registered_form;
	}

	/**
	 * Only hand off requests that reach the WordPress authentication filters.
	 */
	private function is_authentication_action(): bool {
		// phpcs:disable WordPress.Security.NonceVerification -- Only matching the core login dispatcher.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Strict comparison must preserve the exact action.
		$action = $_POST['action'] ?? $_GET['action'] ?? 'login';

		return ! isset( $_GET['key'] ) && ! isset( $_GET['checkemail'] ) &&
			in_array( $action, [ 'login', 'entered_recovery_mode' ], true );
		// phpcs:enable WordPress.Security.NonceVerification
	}

	/**
	 * Allow shared WordPress login verification to defer to the signed owner.
	 *
	 * The owner remains responsible for validating hCaptcha later in the same
	 * wp_authenticate_user filter chain.
	 *
	 * @param bool|mixed $can_skip Whether native WordPress login verification can be skipped.
	 *
	 * @return bool
	 */
	public function allow_wp_login_skip_verification( $can_skip ): bool {
		return $can_skip || $this->is_login_verification_owner();
	}

	/**
	 * Whether this signed owner still participates in the authentication chain.
	 *
	 * Integrations can remove another login verifier. Its signature must not
	 * authorize delegation after its verification callback has been removed.
	 *
	 * @return bool
	 */
	private function is_login_verification_owner(): bool {
		[ $check, $enabled ] = $this->get_login_signature();

		return $this->is_login_enabled() &&
			false !== has_filter( 'wp_authenticate_user', [ $this, 'check_signature' ] ) &&
			$enabled && null === $check;
	}

	/**
	 * Validate the rendering context and look up its current protection setting.
	 *
	 * Legacy signatures still require the current threshold. Only a valid signed
	 * context can select a deliberately disabled form; missing or tampered fields
	 * cannot turn a below-threshold signature into a permanent exemption.
	 *
	 * @return array{0: bool|null, 1: bool} Signature result and current protection setting.
	 */
	private function get_login_signature(): array {
		$check = HCaptcha::check_signature( static::class, 'login' );

		if ( false !== $check ) {
			return [ $check, true ];
		}

		foreach ( self::FORM_SETTINGS as $form_id => $setting ) {
			$check = HCaptcha::check_signature( static::class, $form_id );

			if ( false !== $check ) {
				$enabled = hcaptcha()->settings()->is( $setting, 'login' );

				if ( 'wp-login' === $form_id ) {
					/**
					 * Filters whether the signed native login form is protected.
					 *
					 * This filter applies only after the native context is validated.
					 *
					 * @param bool $enabled Whether native login protection is enabled.
					 */
					$enabled = (bool) apply_filters( 'hcap_wp_login_protection_enabled', $enabled );
				}

				return [ $check, $enabled ];
			}
		}

		return [ false, true ];
	}

	/**
	 * Verify a login form before other plugins can respond to the password.
	 *
	 * A two-factor plugin checks the password in the same filter, sends a code and ends the request.
	 * The check_signature() callback stays the last in the chain, so nobody can replace the error of this one.
	 *
	 * @param WP_User|WP_Error|mixed $user     WP_User or WP_Error object if a previous callback failed authentication.
	 * @param string|mixed           $password Password to check against the user.
	 *
	 * @return WP_User|WP_Error|mixed
	 */
	public function check_signature_early( $user, $password ) {
		if ( false === has_filter( 'wp_authenticate_user', [ $this, 'check_signature' ] ) ) {
			return $user;
		}

		$result            = $this->check_signature( $user, (string) $password );
		$this->early_check = [ did_filter( 'wp_authenticate_user' ), $result === $user ? null : $result ];

		return $result;
	}

	/**
	 * Verify a login form.
	 *
	 * @param WP_User|WP_Error $user     WP_User or WP_Error object if a previous callback failed authentication.
	 * @param string           $password Password to check against the user.
	 *
	 * @return WP_User|WP_Error
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function check_signature( $user, string $password ) {
		[ $run, $error ] = $this->early_check;

		// The early callback has already checked this run.
		if ( doing_filter( 'wp_authenticate_user' ) && did_filter( 'wp_authenticate_user' ) === $run ) {
			return $error ?? $user;
		}

		if ( ! $this->is_wp_login_form() || ! $this->is_login_enabled() ) {
			return $user;
		}

		[ $check, $enabled ] = $this->get_login_signature();

		if ( ! $enabled ) {
			return $user;
		}

		if ( $check && $this->can_skip_login_verification() ) {
			return $user;
		}

		if ( false === $check ) {
			$code          = 'bad-signature';
			$error_message = hcap_get_error_messages()[ $code ];

			return new WP_Error( $code, $error_message, 400 );
		}

		return $this->login_base_verify( $user, $password );
	}

	/**
	 * Whether this integration's login protection is enabled.
	 *
	 * Most integrations are loaded only when enabled. Always-loaded integrations
	 * override this method so they cannot verify or own a disabled login form.
	 *
	 * @return bool
	 */
	protected function is_login_enabled(): bool {
		return true;
	}

	/**
	 * Whether a valid signature can skip login verification.
	 *
	 * The signature identifies the rendering integration but does not preserve
	 * a threshold-dependent authorization decision. Always use the current bounded
	 * login-attempt state for the submitting requester. No client-held adaptive
	 * exemption remains, so signature age or session cannot extend that exemption.
	 * Above the threshold, only delegation to a signed owner in the same filter
	 * chain can skip this handler; the owner must verify its challenge.
	 *
	 * @return bool
	 */
	protected function can_skip_login_verification(): bool {
		return ! $this->is_login_limit_exceeded() ||
			apply_filters( 'hcap_wp_login_can_skip_verification', false );
	}

	/**
	 * Hides the login error when the relevant setting on.
	 *
	 * @param null|WP_User|WP_Error $user     WP_User if the user is authenticated.
	 *                                        WP_Error or null otherwise.
	 * @param string                $username Username or email address.
	 * @param string                $password User password.
	 *
	 * @noinspection PhpMissingParamTypeInspection
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function hide_login_error( $user, $username, $password ) {
		if ( ! is_wp_error( $user ) ) {
			return $user;
		}

		$settings = hcaptcha()->settings();

		if ( ! $settings || ! $settings->is_on( 'hide_login_errors' ) ) {
			return $user;
		}

		$ignore_codes = [ 'empty_username', 'empty_password' ];

		if ( in_array( $user->get_error_code(), $ignore_codes, true ) ) {
			return $user;
		}

		// WordPress only checks the login signature for accounts it can resolve.
		return new WP_Error( 'login_error', __( 'Login failed.', 'hcaptcha-for-forms-and-more' ) );
	}

	/**
	 * Clear attempts data on successful login.
	 *
	 * @param string  $user_login Username.
	 * @param WP_User $user       WP_User object of the logged-in user.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function login( string $user_login, WP_User $user ): void {
		$this->login_attempts->reset_for_login( $this->ip, $this->login_attempts_reset_token, $this->get_account_name( $user_login ) );
	}

	/**
	 * Update attempts data on failed login.
	 *
	 * @param string        $username Username or email address.
	 * @param WP_Error|null $error    A WP_Error object with the authentication failure details.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 * @noinspection PhpMissingParamTypeInspection
	 */
	public function login_failed( string $username, $error = null ): void {
		// Simple Membership may call wp_signon after its own successful login.
		if ( doing_action( 'wp_login_failed' ) && doing_action( 'swpm_after_login_authentication' ) ) {
			return;
		}

		if ( doing_action( 'wp_login_failed' ) ) {
			$action_count = did_action( 'wp_login_failed' );

			if ( self::$last_wp_login_failed_action === $action_count ) {
				return;
			}

			self::$last_wp_login_failed_action = $action_count;
		}

		$login_limit = $this->get_login_limit();

		if ( 0 === $login_limit ) {
			return;
		}

		$this->login_attempts->increment( $this->ip, time(), $this->get_login_interval(), $this->get_account_name( $username ) );
	}

	/**
	 * Get one name for an account, which a visitor can enter as a username or as an email address.
	 *
	 * @param string $name Username or email address.
	 *
	 * @return string Username, or the name itself when there is no such account. Empty when it belongs to two accounts.
	 */
	private function get_account_name( string $name ): string {
		$accounts = array_filter(
			[
				get_user_by( 'login', $name ),
				is_email( $name ) ? get_user_by( 'email', $name ) : false,
			]
		);
		$names    = array_unique( wp_list_pluck( $accounts, 'user_login' ) );

		if ( count( $names ) > 1 ) {
			return '';
		}

		return (string) ( reset( $names ) ?: $name );
	}

	/**
	 * Add hCaptcha.
	 *
	 * @return void
	 */
	public function add_captcha(): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $this->get_hcaptcha();
	}

	/**
	 * Get hCaptcha.
	 *
	 * @return string
	 */
	protected function get_hcaptcha(): string {
		if ( ! $this->is_login_limit_exceeded() ) {
			return '';
		}

		$args = [
			'action' => static::ACTION,
			'name'   => static::NONCE,
			'id'     => $this->get_expected_id(),
		];

		$this->hcaptcha_shown = true;

		return HCaptcha::form( $args );
	}

	/**
	 * Whether we process the native WP login form created in wp-login.php.
	 *
	 * WordPress also accepts any action with a handler on the login_form_{$action} hook, and then processes
	 * the login form as usual. So, look for the native actions that lead elsewhere, not for the login action.
	 *
	 * @return bool
	 */
	public function is_wp_login_form(): bool {
		if ( ! did_action( 'login_init' ) || ! did_filter( 'login_link_separator' ) ) {
			return false;
		}

		if ( did_action( 'login_form_login' ) || did_action( 'login_form_entered_recovery_mode' ) ) {
			return true;
		}

		foreach ( self::NON_LOGIN_ACTIONS as $action ) {
			if ( did_action( 'login_form_' . $action ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Check whether the login limit is exceeded.
	 *
	 * @return bool
	 */
	protected function is_login_limit_exceeded(): bool {
		$login_limit = $this->get_login_limit();
		$count       = 0 === $login_limit ? 0 : $this->login_attempts->read( $this->ip, time() );

		/**
		 * Filters the login limit exceeded status.
		 *
		 * @param bool $is_login_limit_exceeded The protection status of a form.
		 */
		return apply_filters( 'hcap_login_limit_exceeded', $count >= $login_limit );
	}

	/**
	 * Whether this login integration will render hCaptcha for the visitor.
	 */
	public function will_show_hcaptcha(): bool {
		return $this->is_login_enabled() && $this->is_login_limit_exceeded();
	}

	/**
	 * Whether the submitted form is signed for a login page that is deliberately left without protection.
	 *
	 * The wp-login.php page carries such a signature when only another login form is protected.
	 */
	public function is_signed_for_unprotected_page(): bool {
		return ! $this->get_login_signature()[1];
	}

	/**
	 * Get the bounded login failure limit.
	 *
	 * @return int
	 */
	private function get_login_limit(): int {
		$settings       = hcaptcha()->settings();
		$login_limit    = (int) ( $settings ? $settings->get( 'login_limit' ) : 0 );
		$login_interval = (int) ( $settings ? $settings->get( 'login_interval' ) : 0 );
		$max_minutes    = intdiv( LoginAttempts::MAX_TTL, MINUTE_IN_SECONDS );

		if ( $login_limit > 0 && $login_interval > $max_minutes ) {
			return 0;
		}

		return min( max( 0, $login_limit ), LoginAttempts::MAX_FAILURES );
	}

	/**
	 * Get the bounded login interval in seconds.
	 *
	 * Invalid or excessive values fail-safe by retaining state for the maximum
	 * supported interval.
	 *
	 * @return int
	 */
	private function get_login_interval(): int {
		$settings       = hcaptcha()->settings();
		$login_interval = (int) ( $settings ? $settings->get( 'login_interval' ) : 0 );
		$max_minutes    = intdiv( LoginAttempts::MAX_TTL, MINUTE_IN_SECONDS );

		return min( max( 1, $login_interval ), $max_minutes ) * MINUTE_IN_SECONDS;
	}

	/**
	 * Verify a login form.
	 *
	 * @param WP_User|WP_Error $user     WP_User or WP_Error object if a previous callback failed authentication.
	 * @param string           $password Password to check against the user.
	 *
	 * @return WP_User|WP_Error
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function login_base_verify( $user, string $password ) {
		if ( ! $this->is_login_limit_exceeded() ) {
			return $user;
		}

		$error_message = $this->verify_login_challenge();

		if ( null === $error_message ) {
			return $user;
		}

		$code = array_search( $error_message, hcap_get_error_messages(), true ) ?: 'fail';

		return new WP_Error( $code, $error_message, 400 );
	}

	/**
	 * Verify the challenge using the current login form's nonce, identity and policy.
	 *
	 * @return string|null Error message or null on success.
	 */
	public function verify_login_challenge(): ?string {
		$entry = $this->get_login_entry();
		/**
		 * Supply a server-verified response atomically redeemed for this login.
		 *
		 * @param array|null $proof Previously verified siteverify response.
		 * @param LoginBase  $login Login verifier.
		 */
		$proof = apply_filters( 'hcap_login_verified_response', null, $this );

		return null === $proof ? API::verify( $entry ) : API::verify_preverified( $entry, $proof );
	}

	/**
	 * Get hCaptcha verification data for a login form.
	 *
	 * @return array
	 */
	protected function get_login_entry(): array {
		return [
			'nonce_name'   => static::NONCE,
			'nonce_action' => static::ACTION,
			'data'         => EntryData::from_post(
				[
					'username' => [ 'log', 'username', 'user_login', 'eael-user-login' ],
				]
			),
			'expected_id'  => $this->get_expected_id(),
		];
	}

	/**
	 * Get expected hCaptcha widget id.
	 *
	 * @return array
	 */
	protected function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( static::class ),
			'form_id' => 'login',
		];
	}

	/**
	 * Filters delay time for the hCaptcha API script.
	 *
	 * @param int|mixed $delay Number of milliseconds to delay hCaptcha API script.
	 *                         Any negative value means delay until user interaction.
	 *
	 * @return int
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function delay_api( $delay ): int {
		// Do not delay API request on login forms for compatibility with password managers.
		return $this->login_form_shown ? 0 : (int) $delay;
	}
}
