<?php
/**
 * LoginPreflightTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Multisite;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\API;
use HCaptcha\LearnPress\Login as LearnPressLogin;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use HCaptcha\Tutor\Login as TutorLogin;

/** Native LMS handlers must not add site membership before their challenge succeeds. */
class LoginPreflightTest extends HCaptchaPluginWPTestCase {
	/** Load the checked-out plugin when the native-fixture suite uses the ordinary plugins directory. */
	public function setUp(): void {
		if ( ! is_file( WP_PLUGIN_DIR . '/learnpress/learnpress.php' ) || ! is_file( WP_PLUGIN_DIR . '/tutor/tutor.php' ) ) {
			self::markTestSkipped( 'Native LMS login fixtures are not installed in this plugins directory.' );
		}
		if ( ! function_exists( 'hcaptcha' ) ) {
			require_once dirname( __DIR__, 3 ) . '/hcaptcha.php';
			hcaptcha()->init_hooks();
		}
		parent::setUp();
	}

	/**
	 * Native plugins supply the actual login handlers.
	 *
	 * @var string[]
	 */
	protected static $plugin = [ 'learnpress/learnpress.php', 'tutor/tutor.php' ];

	/** Existing Tutor installations have already completed their onboarding wizard. */
	protected function before_load_test_plugins(): void {
		update_option( 'tutor_wizard', 'active' );
	}

	/**
	 * Missing proof blocks native membership mutation; accepted proof reaches native credential processing.
	 *
	 * @param string $plugin Native handler.
	 * @param bool   $proof Whether to supply a valid hCaptcha proof.
	 * @param int    $limit Adaptive failure limit.
	 * @dataProvider dp_native_login
	 */
	public function test_native_login_membership( string $plugin, bool $proof, int $limit = 0 ): void {
		self::assertTrue( is_multisite() );
		$user_id = self::factory()->user->create(
			[
				'user_login' => 'policy-user',
				'user_pass'  => 'native-password',
			]
		);
		$blog_id = self::factory()->blog->create();
		switch_to_blog( $blog_id );
		try {
			self::assertFalse( is_user_member_of_blog( $user_id, $blog_id ) );
			hcaptcha()->settings()->set( 'login_limit', $limit );
			remove_all_filters( 'wp_authenticate_user' );
			remove_all_filters( 'tutor_process_login_errors' );
			remove_all_actions( 'wp_loaded' );
			if ( 'learnpress' === $plugin ) {
				hcaptcha()->settings()->set( 'learn_press_status', [ 'login' ] );
				$subject = new LearnPressLogin();
				$_POST   = [
					'username'                => 'policy-user',
					'password'                => 'wrong-password',
					'learn-press-login-nonce' => wp_create_nonce( 'learn-press-login' ),
				];
				add_action( 'wp_loaded', [ 'LP_Forms_Handler', 'process_login' ], 10 );
			} else {
				hcaptcha()->settings()->set( 'tutor_status', [ 'login' ] );
				$subject = new TutorLogin();
				$_POST   = [
					'log'          => 'policy-user',
					'pwd'          => 'wrong-password',
					tutor()->nonce => wp_create_nonce( tutor()->nonce_action ),
				];
			}
			if ( $proof ) {
				$this->prepare_verify_post( 'hcaptcha_login_nonce', 'hcaptcha_login' );
				$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
					[
						'source'  => HCaptcha::get_class_source( get_class( $subject ) ),
						'form_id' => 'login',
					]
				);
				preg_match( '/value="([^"]+)"/', HCaptcha::get_signature( get_class( $subject ), 'login', true ), $signature );
				$_POST[ HCaptcha::HCAPTCHA_SIGNATURE ] = $signature[1];
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Each native handler verifies the supplied native nonce.
			$_REQUEST = $_POST;
			if ( 'learnpress' === $plugin ) {
				do_action( 'wp_loaded' );
			} else {
				( new \TUTOR\Ajax() )->process_tutor_login();
			}
			self::assertSame( $proof || $limit > 0, is_user_member_of_blog( $user_id, $blog_id ) );
			if ( $proof ) {
				self::assertTrue( API::get_siteverify_response()['success'] );
			}
		} finally {
			restore_current_blog();
		}
	}

	/** Native challenge control matrix. */
	public function dp_native_login(): array {
		return [ [ 'learnpress', false ], [ 'learnpress', true ], [ 'tutor', false ], [ 'tutor', true ], [ 'learnpress', false, 10 ], [ 'tutor', false, 10 ] ];
	}
}
