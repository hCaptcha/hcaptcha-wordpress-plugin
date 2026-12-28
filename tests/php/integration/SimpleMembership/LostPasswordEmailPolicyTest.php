<?php
/**
 * LostPasswordEmailPolicyTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\SimpleMembership;

use HCaptcha\SimpleMembership\LostPassword;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;

/**
 * Exercise the native email policy through the production API.
 */
class LostPasswordEmailPolicyTest extends HCaptchaWPTestCase {

	/**
	 * Prepare deterministic form protection.
	 */
	public function setUp(): void {
		parent::setUp();

		hcaptcha()->settings()->set( 'simple_membership_status', [ 'lost_pass' ] );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
		add_filter(
			'hcap_disposable_email_domains',
			static function (): array {
				return [ 'disposable.example' => true ];
			}
		);
	}

	/**
	 * The email policy does not stop the owner of an account with a disposable address.
	 *
	 * @dataProvider dp_test_recovery_without_email_policy
	 *
	 * @param string $email Address of the account.
	 */
	public function test_recovery_without_email_policy( string $email ): void {
		$_POST['swpm_reset_email'] = $email;
		$_POST['email']            = $email;
		$this->prepare_verify_post( 'hcaptcha_simple_membership_register_nonce', 'hcaptcha_simple_membership_register' );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		hcaptcha()->settings()->set( 'simple_membership_status', [ 'lost_pass' ] );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
		self::assertTrue( hcaptcha()->settings()->is_on( 'disposable_email' ) );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'simple-membership/simple-wp-membership.php' ],
				'form_id' => 'lost_password',
			]
		);

		self::assertSame( '', ( new LostPassword() )->verify() );
	}

	/**
	 * Data provider for test_recovery_without_email_policy().
	 *
	 * @return array
	 */
	public function dp_test_recovery_without_email_policy(): array {
		return [
			'disposable email' => [ 'user@disposable.example' ],
			'permanent email'  => [ 'safe@example.com' ],
			'email-free data'  => [ '' ],
		];
	}
}
