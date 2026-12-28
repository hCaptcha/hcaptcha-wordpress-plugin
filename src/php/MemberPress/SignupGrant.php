<?php
/**
 * Proof of a verified signup for the payments of its transaction.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\MemberPress;

use HCaptcha\Helpers\Request;
use HCaptcha\Helpers\VerificationGrant;

/**
 * Lets the visitor who has passed hCaptcha at the signup pay for the transaction, which the signup has created.
 */
class SignupGrant extends VerificationGrant {
	/**
	 * Private options prefix.
	 */
	protected const PREFIX = 'hcap_memberpress_signup_';

	/**
	 * Grant lifetime, in seconds. The visitor can return to the payment page later.
	 */
	protected const LIFETIME = DAY_IN_SECONDS;

	/** Cron hook for expired grants. */
	public const CLEANUP_HOOK = 'hcap_memberpress_signup_cleanup';

	/**
	 * Number of payment attempts after one signup.
	 */
	private const ATTEMPTS = 5;

	/**
	 * Let the visitor pay for the transaction.
	 *
	 * @param int $transaction_id Transaction ID.
	 *
	 * @return void
	 */
	public static function allow( int $transaction_id ): void {
		if ( '' === self::get_visitor() ) {
			self::set_visitor();
		}

		// The visitor starts again with all the attempts.
		self::redeem( self::get_key( $transaction_id ), [ $transaction_id ] );
		self::keep( $transaction_id, self::ATTEMPTS );
	}

	/**
	 * Use one payment attempt of the visitor.
	 *
	 * @param int $transaction_id Transaction ID.
	 *
	 * @return bool Whether the visitor had an attempt.
	 */
	public static function use_attempt( int $transaction_id ): bool {
		$grant = self::redeem( self::get_key( $transaction_id ), [ $transaction_id ] );

		if ( ! $grant ) {
			return false;
		}

		if ( $grant['attempts'] > 1 ) {
			self::keep( $transaction_id, $grant['attempts'] - 1 );
		}

		return true;
	}

	/**
	 * Keep the attempts for the next requests.
	 *
	 * @param int $transaction_id Transaction ID.
	 * @param int $attempts       Number of attempts.
	 *
	 * @return void
	 */
	private static function keep( int $transaction_id, int $attempts ): void {
		self::issue(
			self::get_key( $transaction_id ),
			[ $transaction_id ],
			[
				'success'  => true,
				'attempts' => $attempts,
			]
		);
	}

	/**
	 * Get the key of the grant, which only the browser of the visitor knows.
	 *
	 * @param int $transaction_id Transaction ID.
	 *
	 * @return string
	 */
	private static function get_key( int $transaction_id ): string {
		$visitor = self::get_visitor();

		return '' === $visitor ? '' : $visitor . '|' . $transaction_id;
	}

	/**
	 * Get the secret of the visitor.
	 *
	 * @return string
	 */
	private static function get_visitor(): string {
		$visitor = Request::filter_input( INPUT_COOKIE, self::get_cookie_name() );

		return is_string( $visitor ) && preg_match( '/^[a-zA-Z0-9]{32}$/D', $visitor ) ? $visitor : '';
	}

	/**
	 * Set the secret of the visitor. MemberPress can leave a new member logged out.
	 *
	 * @return void
	 */
	private static function set_visitor(): void {
		$name    = self::get_cookie_name();
		$visitor = wp_generate_password( 32, false );

		setcookie(
			$name,
			$visitor,
			[
				// The payment form can be sent to the membership page and to wp-admin.
				'path'     => '/',
				'domain'   => (string) COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			]
		);

		$_COOKIE[ $name ] = $visitor;
	}

	/**
	 * Get the name of the cookie with the secret.
	 *
	 * @return string
	 */
	private static function get_cookie_name(): string {
		return 'hcap_memberpress_signup_' . COOKIEHASH;
	}
}
