<?php
/**
 * HCaptchaWPTestCase class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpLanguageLevelInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration;

use lucatume\WPBrowser\TestCase\WPTestCase;
use HCaptcha\AutoVerify\AutoVerify;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Settings\General;
use Mockery;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;
use tad\FunctionMocker\FunctionMocker;

/**
 * Class HCaptchaWPTestCase
 */
class HCaptchaWPTestCase extends WPTestCase {

	/**
	 * The page WordPress served before the test.
	 *
	 * @var string|null
	 */
	private ?string $saved_pagenow = null;

	/**
	 * Number of siteverify requests made after accept_response_once().
	 *
	 * @var int
	 */
	protected int $siteverify = 0;

	/**
	 * Setup test
	 */
	public function setUp(): void {
		FunctionMocker::setUp();
		parent::setUp();

		$this->saved_pagenow = $GLOBALS['pagenow'] ?? null;

		hcaptcha()->has_result = false;
		hcaptcha()->form_shown = false;

		$_SERVER['REQUEST_URI'] = 'http://test.test/';

		// Do not randomize honeypot name for tests.
		FunctionMocker::replace( '\HCaptcha\Helpers\HCaptcha::get_hp_name', 'hcap_hp_test' );

		// Do not check the Form Submit Time token for tests.
		add_filter( 'hcap_verify_fst_token', '__return_true' );

		add_filter(
			'hcap_form_fields',
			static function ( $form_fields, $instance ) {
				if ( $instance instanceof General ) {
					// Set min submit time and honeypot for tests.
					$form_fields['set_min_submit_time'] = [
						'default'  => 'on',
						'type'     => 'checkbox',
						'disabled' => false,
					];
					$form_fields['honeypot']            = [
						'default'  => 'on',
						'type'     => 'checkbox',
						'disabled' => false,
					];
				}

				return $form_fields;
			},
			10,
			2
		);
	}

	/**
	 * End test
	 */
	public function tearDown(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		unset( $_POST, $_SERVER['HTTP_CLIENT_IP'] );

		// Tests may serve the request from another page, such as wp-login.php.
		$GLOBALS['pagenow'] = $this->saved_pagenow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		// Ensure WordPress core shutdown tasks (e.g., cron) always have a REQUEST_URI in CLI tests.
		$_SERVER['REQUEST_URI'] = 'http://test.test/';

		delete_option( 'hcaptcha_settings' );
		hcaptcha()->init_hooks();

		Mockery::close();
		parent::tearDown();
		FunctionMocker::tearDown();
	}

	/**
	 * Get protected property of an object.
	 *
	 * @param object $subject       Object.
	 * @param string $property_name Property name.
	 *
	 * @return mixed
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	protected function get_protected_property( object $subject, string $property_name ) {
		$property = ( new ReflectionClass( $subject ) )->getProperty( $property_name );

		$property->setAccessible( true );

		$value = $property->getValue( $subject );

		$property->setAccessible( false );

		return $value;
	}

	/**
	 * Set protected property of an object.
	 *
	 * @param object $subject       Object.
	 * @param string $property_name Property name.
	 * @param mixed  $value         Property vale.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	protected function set_protected_property( object $subject, string $property_name, $value ): void {
		$property = ( new ReflectionClass( $subject ) )->getProperty( $property_name );

		$property->setAccessible( true );
		$property->setValue( $subject, $value );
		$property->setAccessible( false );
	}

	/**
	 * Set the accessibility of a protected method.
	 *
	 * @param object $subject     Object.
	 * @param string $method_name Property name.
	 * @param bool   $accessible  Property vale.
	 *
	 * @return ReflectionMethod
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	protected function set_method_accessibility( object $subject, string $method_name, bool $accessible = true ): ReflectionMethod {
		$method = ( new ReflectionClass( $subject ) )->getMethod( $method_name );

		$method->setAccessible( $accessible );

		return $method;
	}

	/**
	 * Return HCaptcha::get_widget() content.
	 *
	 * @param array $id The hCaptcha widget id.
	 *
	 * @return string
	 */
	protected function get_hcap_widget( array $id ): string {
		$id['source']  = (array) ( $id['source'] ?? [] );
		$id['form_id'] = $id['form_id'] ?? 0;

		$widget_id = HCaptcha::widget_id_value( $id );

		return '		<input
				type="hidden"
				class="hcaptcha-widget-id"
				name="hcaptcha-widget-id"
				value="' . $widget_id . '">';
	}

	/**
	 * Get a honeypot field.
	 *
	 * @param array     $id       The hCaptcha widget id.
	 * @param bool|null $honeypot Honeypot override.
	 *
	 * @return string
	 */
	protected function get_hp_field( array $id, ?bool $honeypot = null ): string {
		$hp_name  = 'hcap_hp_test';
		$hp_sig   = wp_create_nonce( $hp_name );
		$hp_field = <<<HTML
		<input
				type="text" id="$hp_name" name="$hp_name" value=""
				readonly inputmode="none" autocomplete="new-password" tabindex="-1" aria-hidden="true"
				style="position:absolute; left:-9999px; top:auto; height:0; width:0; opacity:0;"/>
		<input type="hidden" name="hcap_hp_sig" value="$hp_sig"/>
		
HTML;

		$source  = (array) ( $id['source'] ?? [] );
		$form_id = $id['form_id'] ?? 0;

		$supported = hcaptcha()->allow_honeypot_and_fst( true, $source, $form_id );
		$honeypot  = $honeypot ?? ( $supported && hcaptcha()->settings()->is_on( 'honeypot' ) );

		return $honeypot ? $hp_field : '';
	}

	/**
	 * Register a second form on the shared login endpoint through the trusted server-side hook.
	 */
	protected function register_colliding_auto_form(): void {
		$auto_verify = new AutoVerify();
		$auto_verify->init();

		$login_path = (string) wp_parse_url( wp_login_url(), PHP_URL_PATH );
		$form       = '<form method="post" action="' . esc_attr( $login_path ) . '">' .
			'<input type="text" name="user_login">[hcaptcha auto="true"]</form>';

		do_action( 'hcap_auto_verify_register', do_shortcode( $form ) );
	}

	/**
	 * Open a page whose address looks like references to a matched pattern.
	 *
	 * The nonce field of the widget has the page address, which must not change when the widget is inserted into a form.
	 */
	protected function open_page_with_references(): void {
		$_SERVER['REQUEST_URI'] = '/some-page/$0/$1/';
	}

	/**
	 * Return HCaptcha::form_display() content.
	 *
	 * @param array $args Arguments.
	 *
	 * @return string
	 */
	protected function get_hcap_form( array $args = [] ): string {
		$args = $this->prepare_hcap_form_args( $args );

		$nonce_field = '';

		if ( ! empty( $args['action'] ) && ! empty( $args['name'] ) ) {
			$nonce_field = wp_nonce_field( $args['action'], $args['name'], $args['nonce_referer'] ?? true, false );
		}

		return $this->get_hcap_widget( $args['id'] ) . '
				<h-captcha
			class="' . $args['hcaptcha_class'] . '"
			data-sitekey="' . $args['sitekey'] . '"
			data-theme="' . ( $args['theme'] ?: 'light' ) . '"
			data-size="' . ( $args['size'] ?: 'normal' ) . '"
			data-auto="' . ( $args['auto'] ? 'true' : 'false' ) . '"
			data-ajax="' . ( $args['ajax'] ? 'true' : 'false' ) . '"
			data-force="' . ( $args['force'] ? 'true' : 'false' ) . '">
		</h-captcha>
		' . $nonce_field . $this->get_hp_field( $args['id'], $args['honeypot'] );
	}

	/**
	 * Prepare HCaptcha::form_display() arguments.
	 *
	 * @param array $args Arguments.
	 *
	 * @return array
	 */
	private function prepare_hcap_form_args( array $args ): array {
		$args = array_merge(
			[
				'sitekey'        => General::MODE_TEST_PUBLISHER_SITE_KEY,
				'action'         => '',
				'name'           => '',
				'auto'           => false,
				'hcaptcha_class' => 'h-captcha',
				'ajax'           => false,
				'force'          => false,
				'theme'          => '',
				'size'           => '',
				'honeypot'       => null,
				'id'             => [],
				'protect'        => true,
			],
			$args
		);

		$args['id'] = array_merge(
			[
				'source'  => [],
				'form_id' => 0,
			],
			$args['id']
		);

		if ( null !== $args['honeypot'] ) {
			$args['honeypot']       = filter_var( $args['honeypot'], FILTER_VALIDATE_BOOLEAN );
			$args['id']['honeypot'] = $args['honeypot'];
		}

		return $args;
	}

	/**
	 * Prepare a response from \HCaptcha\Helpers\API::verify_request().
	 *
	 * @param string          $hcaptcha_response hCaptcha response.
	 * @param array|bool|null $result            Desired result or siteverify response.
	 * @param int|null        $status            HTTP status code.
	 *
	 * @noinspection PhpMissingParamTypeInspection
	 * @noinspection PhpVariableIsUsedOnlyInClosureInspection
	 */
	protected function prepare_verify_request( string $hcaptcha_response, $result = true, ?int $status = 200 ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST['h-captcha-response'] ) ) {
			$_POST[ HCAPTCHA_NONCE ]     = wp_create_nonce( HCAPTCHA_ACTION );
			$_POST['h-captcha-response'] = $hcaptcha_response;
		}

		$_POST['hcap_hp_test'] = '';
		$_POST['hcap_hp_sig']  = wp_create_nonce( 'hcap_hp_test' );

		$test_token              = 'test_token';
		$_POST['hcap_fst_token'] = $test_token;

		add_filter(
			'hcap_fst_token',
			static function () use ( $test_token ) {
				return $test_token;
			}
		);

		$raw_response = is_array( $result )
			? wp_json_encode( $result )
			: wp_json_encode( [ 'success' => $result ] );

		if ( null === $result ) {
			$raw_response = '';
		}

		// phpcs:ignore Generic.Strings.UnnecessaryStringConcat.Found
		$hcaptcha_secret_key = General::MODE_TEST_SECRET_KEY;
		$hcaptcha_site_key   = General::MODE_TEST_PUBLISHER_SITE_KEY;

		$hcaptcha_settings = (array) get_option( 'hcaptcha_settings', [] );
		$hcaptcha_settings = array_merge(
			$hcaptcha_settings,
			[
				'mode'                    => General::MODE_TEST_PUBLISHER,
				'secret_key'              => $hcaptcha_secret_key,
				'trusted_address_headers' => [ 'HTTP_CLIENT_IP' ],
			]
		);

		update_option( 'hcaptcha_settings', $hcaptcha_settings );
		hcaptcha()->init_hooks();

		$ip                        = '7.7.7.7';
		$_SERVER['HTTP_CLIENT_IP'] = $ip;

		add_filter(
			'pre_http_request',
			static function ( $preempt, $parsed_args, $url ) use ( $hcaptcha_secret_key, $hcaptcha_site_key, $hcaptcha_response, $raw_response, $ip, $status ) {
				$expected_url  =
					'https://api.hcaptcha.com/siteverify';
				$expected_body = [
					'secret'   => $hcaptcha_secret_key,
					'response' => $hcaptcha_response,
					'sitekey'  => $hcaptcha_site_key,
					'remoteip' => $ip,
				];

				if ( $expected_url === $url && $expected_body === $parsed_args['body'] ) {
					return [
						'response' => [ 'code' => $status ],
						'body'     => $raw_response,
					];
				}

				return null;
			},
			10,
			3
		);
	}

	/**
	 * Prepare a response for \HCaptcha\Helpers\API::verify_post().
	 *
	 * @param string    $nonce_field_name  Nonce field name.
	 * @param string    $nonce_action_name Nonce action name.
	 * @param bool|null $result            Desired result.
	 *
	 * @noinspection PhpMissingParamTypeInspection
	 */
	protected function prepare_verify_post( string $nonce_field_name, string $nonce_action_name, $result = true ): void {
		$_POST['hcap_hp_test'] = '';
		$_POST['hcap_hp_sig']  = wp_create_nonce( 'hcap_hp_test' );

		if ( null === $result ) {
			return;
		}

		$hcaptcha_response = 'some response';

		$_POST[ $nonce_field_name ]  = wp_create_nonce( $nonce_action_name );
		$_POST['h-captcha-response'] = $hcaptcha_response;

		$this->prepare_verify_request( $hcaptcha_response, $result );
	}

	/**
	 * Accept the prepared response and the token of the submit time only once, as in real life.
	 *
	 * @return void
	 */
	protected function accept_response_once(): void {
		add_filter(
			'pre_http_request',
			function ( $response, array $args, string $url ) {
				if ( 'https://api.hcaptcha.com/siteverify' !== $url || 1 === ++$this->siteverify ) {
					return $response;
				}

				$response['body'] = '{"success":false,"error-codes":["already-seen-response"]}';

				return $response;
			},
			11,
			3
		);

		remove_filter( 'hcap_verify_fst_token', '__return_true' );
		add_filter(
			'hcap_verify_fst_token',
			static function ( $check ) {
				static $count = 0;

				return 0 === $count++ ? true : $check;
			}
		);
	}

	/**
	 * Prepare a response from \HCaptcha\Helpers\API::verify_post_html().
	 *
	 * @param string    $nonce_field_name  Nonce field name.
	 * @param string    $nonce_action_name Nonce action name.
	 * @param bool|null $result            Desired result.
	 *
	 * @noinspection PhpMissingParamTypeInspection
	 */
	protected function prepare_verify_post_html( string $nonce_field_name, string $nonce_action_name, $result = true ): void {
		$this->prepare_verify_post( $nonce_field_name, $nonce_action_name, $result );
	}

	/**
	 * Get encoded signature.
	 *
	 * @param string     $class_name     Class name.
	 * @param string[]   $source         Signature source.
	 * @param int|string $form_id        Form id.
	 * @param bool       $hcaptcha_shown The hCaptcha was shown.
	 *
	 * @return string
	 */
	protected function get_encoded_signature( string $class_name, array $source, $form_id, bool $hcaptcha_shown ): string {
		$id = [
			'source'         => $source,
			'form_id'        => $form_id,
			'hcaptcha_shown' => $hcaptcha_shown,
		];

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$encoded_id = base64_encode( wp_json_encode( $id ) );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$field_name = HCaptcha::HCAPTCHA_SIGNATURE . '-' . base64_encode( $class_name );

		return $encoded_id . '-' . $this->get_identity_hash( $field_name, $encoded_id );
	}

	/**
	 * Build native signed fixtures without duplicating their site-context implementation.
	 *
	 * @param string $field Identity field.
	 * @param string $encoded Encoded native payload.
	 * @return string
	 */
	protected function get_identity_hash( string $field, string $encoded ): string {
		$method = $this->set_method_accessibility( new HCaptcha(), 'hash_id' );

		return $method->invoke( null, $field, $encoded );
	}
}
