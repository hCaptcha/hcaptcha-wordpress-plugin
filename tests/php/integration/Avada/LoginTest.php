<?php
/**
 * LoginTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpLanguageLevelInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\Avada;

use HCaptcha\Avada\Login;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use HCaptcha\WP\Login as WPLogin;
use HCaptcha\WP\LoginOut;
use WP_Error;
use WP_User;

/**
 * Test the Avada User Login element.
 *
 * Avada posts its login form to wp-login.php, where every login verifier checks signatures.
 *
 * @group avada
 */
class LoginTest extends HCaptchaWPTestCase {

	/**
	 * Avada login form markup.
	 */
	private const FORM = '<form name="loginform" class="fusion-login-form" method="post" action="https://test.test/wp-login.php">' .
		'<input type="hidden" name="fusion_login_box" value="true" />' .
		'<div class="fusion-login-submit-wrapper"><button type="submit" class="fusion-button">Log in</button></div>' .
		'</form>';

	/**
	 * Tear down test.
	 */
	public function tearDown(): void {
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
		unset(
			$GLOBALS['wp_actions']['login_init'],
			$GLOBALS['wp_actions']['login_form_login'],
			$GLOBALS['wp_filters']['login_link_separator']
		);
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited

		parent::tearDown();
	}

	/**
	 * Below the login threshold, the signed Avada form logs in without hCaptcha.
	 *
	 * @return void
	 */
	public function test_signed_form_logs_in_below_threshold(): void {
		$this->set_settings( 1 );

		$subject = new Login();
		$user    = new WP_User( 1 );

		$this->set_protected_property( $subject, 'ip', '203.0.113.31' );

		$form = $subject->add_captcha_to_shortcode( self::FORM, 'fusion_login', [], [] );

		self::assertStringNotContainsString( '<h-captcha', $form );
		self::assertGreaterThanOrEqual( 3, $this->submit_signatures( $form ) );
		self::assertTrue( HCaptcha::check_signature( Login::class, 'login' ) );
		self::assertSame( $user, apply_filters( 'wp_authenticate_user', $user, 'password' ) );
	}

	/**
	 * Above the login threshold, the Avada widget is verified and other verifiers defer to it.
	 *
	 * @return void
	 */
	public function test_solved_challenge_above_threshold(): void {
		$this->set_settings( 0 );

		$subject = new Login();
		$user    = new WP_User( 1 );
		$form    = $subject->add_captcha_to_shortcode( self::FORM, 'fusion_login', [], [] );

		self::assertStringContainsString( '<h-captcha', $form );
		self::assertGreaterThan(
			strpos( $form, '<h-captcha' ),
			strpos( $form, 'hcaptcha-signature' )
		);
		self::assertLessThan( strpos( $form, '<button ' ), strpos( $form, 'hcaptcha-signature' ) );

		$this->submit_signatures( $form );
		$this->prepare_verify_post( 'hcaptcha_avada_login_nonce', 'hcaptcha_avada_login' );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => HCaptcha::get_class_source( Login::class ),
				'form_id' => 'login',
			]
		);

		self::assertNull( HCaptcha::check_signature( Login::class, 'login' ) );
		self::assertSame( $user, apply_filters( 'wp_authenticate_user', $user, 'password' ) );
	}

	/**
	 * An unsolved challenge above the threshold is rejected.
	 *
	 * @return void
	 */
	public function test_unsolved_challenge_above_threshold(): void {
		$this->set_settings( 0 );

		$subject = new Login();
		$user    = new WP_User( 1 );
		$form    = $subject->add_captcha_to_shortcode( self::FORM, 'fusion_login', [], [] );

		$this->submit_signatures( $form );
		$this->prepare_verify_post( 'hcaptcha_avada_login_nonce', 'hcaptcha_avada_login', false );

		self::assertInstanceOf( WP_Error::class, apply_filters( 'wp_authenticate_user', $user, 'password' ) );
	}

	/**
	 * Enable Avada and WordPress login protection and register their login verifiers.
	 *
	 * @param int $login_limit Login attempts before hCaptcha.
	 *
	 * @return void
	 */
	private function set_settings( int $login_limit ): void {
		update_option(
			'hcaptcha_settings',
			[
				'avada_status'   => [ 'login' ],
				'wp_status'      => [ 'login' ],
				'login_limit'    => $login_limit,
				'login_interval' => 15,
			]
		);
		hcaptcha()->init_hooks();
		remove_all_actions( 'hcap_signature' );
		remove_all_filters( 'wp_authenticate_user' );
		remove_all_filters( 'hcap_wp_login_can_skip_verification' );

		// Native login verifiers also check wp-login.php submissions.
		new WPLogin();
		new LoginOut();
	}

	/**
	 * Copy the rendered signatures into the wp-login.php submission.
	 *
	 * @param string $form Rendered form.
	 *
	 * @return int Number of signatures.
	 */
	private function submit_signatures( string $form ): int {
		preg_match_all( '/name="(hcaptcha-signature-[^"]+)"\s+value="([^"]+)"/', $form, $matches, PREG_SET_ORDER );

		foreach ( $matches as $match ) {
			$_POST[ html_entity_decode( $match[1], ENT_QUOTES ) ] = html_entity_decode( $match[2], ENT_QUOTES );
		}

		$_POST['fusion_login_box'] = 'true';

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp_actions']['login_init']           = 1;
		$GLOBALS['wp_actions']['login_form_login']     = 1;
		$GLOBALS['wp_filters']['login_link_separator'] = 1;
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited

		return count( $matches );
	}
}
