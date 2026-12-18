<?php
/**
 * BrevoTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\NativeCaptcha;

use HCaptcha\NativeCaptcha\Brevo;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;

/**
 * Test request-local Brevo CAPTCHA suppression.
 */
class BrevoTest extends HCaptchaWPTestCase {
	/**
	 * Only protected form reads receive an in-memory disabled CAPTCHA flag.
	 */
	public function test_form_query_is_masked_only_when_protected(): void {
		global $wpdb;

		$subject = new Brevo();
		$query   = 'SELECT * from ' . $wpdb->prefix . 'sib_model_forms where id = 3';

		self::assertSame( $query, $subject->filter_form_query( $query ) );
		hcaptcha()->settings()->set( 'sendinblue_status', [ 'form' ] );

		self::assertSame(
			'SELECT *, 0 AS gCaptcha from ' . $wpdb->prefix . 'sib_model_forms where id = 3',
			$subject->filter_form_query( $query )
		);
		self::assertSame( 'SELECT * from ' . $wpdb->prefix . 'sib_model_forms', $subject->filter_form_query( 'SELECT * from ' . $wpdb->prefix . 'sib_model_forms' ) );
	}

	/**
	 * A null query from a failed wpdb::prepare() reaches WordPress's empty-query check.
	 */
	public function test_null_query_passes_through(): void {
		global $wpdb;

		$subject = new Brevo();

		self::assertSame( '', $subject->filter_form_query( null ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Run the query filter as wpdb does.
		self::assertFalse( $wpdb->query( null ) );
	}

	/**
	 * Duplicate SQL aliases expose the disabled value to Brevo's array fetch.
	 */
	public function test_disabled_alias_overrides_original_column(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify the database driver's duplicate-column behavior used by Brevo.
		$row = $wpdb->get_row( 'SELECT 1 AS gCaptcha, 0 AS gCaptcha', ARRAY_A );

		self::assertSame( '0', $row['gCaptcha'] );
	}
}
