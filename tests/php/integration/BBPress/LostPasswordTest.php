<?php
/**
 * LostPasswordTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\BBPress;

use HCaptcha\AutoVerify\AutoVerify;
use HCaptcha\BBPress\LostPassword;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use HCaptcha\WP\Login;
use ReflectionMethod;

/**
 * Test LostPassword class.
 *
 * @group bbpress
 * @group bbpress-lost-password
 */
class LostPasswordTest extends HCaptchaPluginWPTestCase {

	/**
	 * Plugin relative path.
	 *
	 * @var string
	 */
	protected static $plugin = 'bbpress/bbpress.php';

	/**
	 * Hooks to replay after loading bbPress.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [
		'plugins_loaded',
		'setup_theme',
		'after_setup_theme',
		'init',
	];

	/**
	 * Force lifecycle hook replay after WPTestCase resets action counters.
	 *
	 * @var bool
	 */
	protected static bool $force_plugin_load_hooks = true;

	/**
	 * Test init_hooks().
	 *
	 * @return void
	 */
	public function test_init_hooks(): void {
		hcaptcha()->settings()->set( 'bbp_status', 'lost_pass' );

		$subject = new LostPassword();

		self::assertSame( 10, has_filter( 'do_shortcode_tag', [ $subject, 'add_captcha' ] ) );
		self::assertSame(
			10,
			has_filter( 'hcap_lost_password_request_owner', [ $subject, 'claim_request_owner' ] )
		);
		self::assertFalse(
			has_filter( 'hcap_auto_verify_unmatched_form', [ $subject, 'defer_auto_verification' ] )
		);

		hcaptcha()->settings()->set( 'bbp_status', 'some' );

		$subject = new LostPassword();

		self::assertSame( 10, has_filter( 'do_shortcode_tag', [ $subject, 'add_captcha' ] ) );
	}

	/**
	 * The lost-password request is owned only for the matching login action.
	 */
	public function test_is_owner_action(): void {
		$subject = new LostPassword();
		$method  = new ReflectionMethod( $subject, 'is_owner_action' );
		$method->setAccessible( true );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$_GET['action'] = 'lostpassword';
		self::assertTrue( $method->invoke( $subject ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$_GET['action'] = 'register';
		self::assertFalse( $method->invoke( $subject ) );

		unset( $_GET['action'] );
	}

	/**
	 * The bbPress widget ID claims only lost password requests posted to wp-login.php.
	 */
	public function test_claims_only_wp_login_requests(): void {
		$subject = new LostPassword();
		$id      = [
			'source'  => HCaptcha::get_class_source( LostPassword::class ),
			'form_id' => 'lost_password',
		];

		// A WooCommerce lost password form submitted with the copied bbPress widget ID.
		$_POST['wc_reset_password'] = 'true';

		self::assertSame( '', $subject->claim_request_owner( '', $id ) );

		$GLOBALS['pagenow'] = 'wp-login.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$_GET['action'] = 'lostpassword';

		try {
			self::assertSame( LostPassword::class, $subject->claim_request_owner( '', $id ) );

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$_GET['action'] = 'retrievepassword';

			self::assertSame( LostPassword::class, $subject->claim_request_owner( '', $id ) );
		} finally {
			unset( $_GET['action'] );
		}
	}

	/**
	 * Test add_captcha().
	 *
	 * @return void
	 */
	public function test_add_captcha(): void {
		$this->open_page_with_references();

		$tag  = 'bbp-lost-pass';
		$attr = [];
		$m    = [];

		$placeholder = '===hcaptcha placeholder===';
		$template    = <<<HTML
<form action="https://test.test/wp-login.php">
		$placeholder<button type="submit"/>
</form>
HTML;

		$args     = [
			'action' => 'hcaptcha_action',
			'name'   => 'hcaptcha_nonce',
			'auto'   => true,
			'id'     => [
				'source'  => [ 'bbpress/bbpress.php' ],
				'form_id' => 'lost_password',
			],
		];
		$hcaptcha = $this->get_hcap_form( $args );

		$output   = str_replace( $placeholder, '', $template );
		$expected = str_replace( $placeholder, $hcaptcha . "\n", $template );

		hcaptcha()->settings()->set( 'bbp_status', 'lost_pass' );
		$subject = new LostPassword();

		// Wrong tag.
		self::assertSame( $output, $subject->add_captcha( $output, 'some', $attr, $m ) );

		// Logged in.
		wp_set_current_user( 1 );

		self::assertSame( $output, $subject->add_captcha( $output, $tag, $attr, $m ) );

		// Add hCaptcha..
		wp_set_current_user( 0 );

		add_action(
			'hcap_auto_verify_register',
			static function ( $html ) use ( &$registered_output ) {
				$registered_output = $html;
			}
		);

		self::assertSame( $expected, $subject->add_captcha( $output, $tag, $attr, $m ) );
		self::assertSame( 1, did_action( 'hcap_auto_verify_register' ) );
		self::assertSame( $expected, $registered_output );
	}

	/**
	 * Test hCaptcha in the live bbPress lost-password shortcode.
	 *
	 * @return void
	 */
	public function test_live_lost_password_form(): void {
		hcaptcha()->settings()->set( 'bbp_status', 'lost_pass' );

		new LostPassword();
		$this->load_bbp_templates();

		$html = do_shortcode( '[bbp-lost-pass]' );

		self::assertTrue( is_plugin_active( static::$plugin ) );
		self::assertStringContainsString( 'class="bbp-login-form"', $html );
		self::assertStringContainsString( 'name="user_login"', $html );
		self::assertStringContainsString( 'name="hcaptcha_nonce"', $html );
	}

	/**
	 * A public recovery form must not intercept authentication on the same script.
	 *
	 * @dataProvider dp_native_login
	 *
	 * @param bool $enabled Whether native login protection is enabled.
	 * @param int  $limit   Failed login threshold.
	 */
	public function test_recovery_registration_leaves_native_login_to_its_owner( bool $enabled, int $limit ): void {
		hcaptcha()->settings()->set( 'wp_status', $enabled ? [ 'login' ] : [] );
		hcaptcha()->settings()->set( 'login_limit', $limit );
		$auto = $this->register_recovery_form();
		$user = $this->factory()->user->create_and_get( [ 'user_pass' => 'test-password' ] );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = '/wp-login.php';
		$_POST                     = [
			'log' => $user->user_login,
			'pwd' => 'test-password',
		];
		unset( $_GET['action'] );
		if ( $enabled ) {
			$login = new Login();
			self::assertSame( 0 === $limit, $login->will_show_hcaptcha() );
			// A below-threshold form has a signature but no challenge widget.
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			$name           = HCaptcha::HCAPTCHA_SIGNATURE . '-' . base64_encode( Login::class );
			$_POST[ $name ] = $this->get_encoded_signature( Login::class, [ 'WordPress' ], 'wp-login', 0 === $limit );
		}

		$auto->verify();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::assertArrayHasKey( 'log', $_POST );
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp_actions']['login_init']           = 1;
		$GLOBALS['wp_actions']['login_form_login']     = 1;
		$GLOBALS['wp_filters']['login_link_separator'] = 1;
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
		$result = wp_authenticate( $user->user_login, 'test-password' );

		if ( $enabled && 0 === $limit ) {
			$this->assertWPError( $result );
			self::assertSame( 'bad-signature', $result->get_error_code() );
		} else {
			self::assertInstanceOf( \WP_User::class, $result );
			self::assertSame( $user->ID, $result->ID );
		}
	}

	/**
	 * Native login protection settings.
	 *
	 * @return array
	 */
	public function dp_native_login(): array {
		return [
			'disabled'        => [ false, 0 ],
			'below threshold' => [ true, 1 ],
			'required'        => [ true, 0 ],
		];
	}

	/**
	 * Both recovery actions must reject a missing widget and accept a verified form.
	 *
	 * @dataProvider dp_recovery_action
	 *
	 * @param string $get_action  URL action.
	 * @param string $post_action Optional posted action.
	 * @param bool   $valid       Whether the challenge is complete.
	 */
	public function test_recovery_registration_checks_the_challenge( string $get_action, string $post_action, bool $valid ): void {
		$auto                      = $this->register_recovery_form();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = '/./wp-login.php?action=' . $get_action;
		$_GET['action']            = $get_action;
		$_POST                     = [ 'user_login' => 'member' ];
		if ( $post_action ) {
			$_POST['action'] = $post_action;
		}
		if ( $valid ) {
			$this->prepare_verify_post( HCAPTCHA_NONCE, HCAPTCHA_ACTION );
			hcaptcha()->settings()->set( 'bbp_status', [ 'lost_pass' ] );
			$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
				[
					'source'  => [ static::$plugin ],
					'form_id' => 'lost_password',
				]
			);
		}

		$status = null;
		add_filter(
			'wp_die_handler',
			static function () use ( &$status ) {
				return static function ( $message, $title, $args ) use ( &$status ) {
					$status = $args['response'];
				};
			}
		);
		$before = did_filter( 'hcap_auto_verify_entry' );
		$auto->verify();
		self::assertSame( $before + (int) $valid, did_filter( 'hcap_auto_verify_entry' ) );
		self::assertSame( $valid ? null : 403, $status );
		self::assertSame( $valid, isset( $_POST['user_login'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Recovery request variants.
	 *
	 * @return array
	 */
	public function dp_recovery_action(): array {
		return [
			'query action'   => [ 'lostpassword', '', false ],
			'posted action'  => [ 'login', 'retrievepassword', false ],
			'verified reset' => [ 'lostpassword', '', true ],
		];
	}

	/**
	 * Ignore a path-wide transient left behind by a disabled integration.
	 */
	public function test_disabled_recovery_ignores_legacy_registration(): void {
		hcaptcha()->settings()->set( 'bbp_status', [] );
		$id = [
			'source'  => [ static::$plugin ],
			'form_id' => 'lost_password',
		];
		set_transient( AutoVerify::TRANSIENT, [ '/wp-login.php' => [ [ 'args' => [ 'id' => $id ] ] ] ] );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = '/wp-login.php?action=lostpassword';
		$_GET['action']            = 'lostpassword';
		$_POST                     = [ 'user_login' => 'member' ];
		( new AutoVerify() )->verify();
		self::assertArrayHasKey( 'user_login', $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Register the installed bbPress shortcode as a guest.
	 */
	private function register_recovery_form(): AutoVerify {
		wp_set_current_user( 0 );
		hcaptcha()->settings()->set( 'bbp_status', [ 'lost_pass' ] );
		$auto = new AutoVerify();
		$auto->init();
		new LostPassword();
		$this->load_bbp_templates();
		$html = do_shortcode( '[bbp-lost-pass]' );
		self::assertStringContainsString( 'wp-login.php?action=lostpassword', $html );
		self::assertStringContainsString( 'name="hcaptcha-widget-id"', $html );

		return $auto;
	}

	/**
	 * Load bbPress templates when WP_USE_THEMES is disabled by the test runner.
	 *
	 * @return void
	 */
	private function load_bbp_templates(): void {
		add_action(
			'bbp_locate_template',
			static function ( $located, $template_name, $template_names, $template_locations, $load, $load_once ) {
				if ( $load && $located ) {
					load_template( $located, $load_once );
				}
			},
			10,
			6
		);
	}

	/**
	 * Another plugin can run the recovery hook without an error object.
	 *
	 * @return void
	 */
	public function test_recovery_without_errors(): void {
		new LostPassword();

		do_action( 'lostpassword_post' );

		self::assertSame( 1, did_action( 'lostpassword_post' ) );
	}

	/**
	 * Recovery must also check widgets rendered without automatic registration.
	 */
	public function test_unregistered_recovery(): void {
		$subject = new LostPassword();
		$errors  = new \WP_Error();

		$GLOBALS['pagenow'] = 'wp-login.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$_GET['action']     = 'lostpassword';

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ static::$plugin ],
				'form_id' => 'lost_password',
			]
		);

		$subject->verify( $errors );

		self::assertTrue( $errors->has_errors() );
	}
}
