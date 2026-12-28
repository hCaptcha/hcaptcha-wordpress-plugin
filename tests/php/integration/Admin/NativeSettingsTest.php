<?php
/**
 * Native settings script tests.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\Admin;

use HCaptcha\Admin\NativeSettings;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;

/**
 * Test the native settings notices.
 *
 * @group admin
 */
class NativeSettingsTest extends HCaptchaWPTestCase {
	/**
	 * An imported integration flag must not load the notices on unrelated screens.
	 */
	public function test_enqueue_scripts(): void {
		$subject  = new NativeSettings();
		$handle   = 'hcaptcha-admin-native-settings';
		$settings = hcaptcha()->settings();

		$settings->set( 'passster_status', 'protect' );
		$settings->set( 'customer_reviews_status', 'review' );

		try {
			$_GET['tab'] = 'forms';
			$subject->enqueue_scripts( 'index.php' );
			$subject->enqueue_scripts( 'other_page_tools' );
			// The block editor settings of Gutenberg run the hook in a REST request without a screen.
			$subject->enqueue_scripts( null );
			self::assertFalse( wp_script_is( $handle, 'registered' ) );

			$_GET['tab'] = 'qna';
			$subject->enqueue_scripts( 'reviews_page_cr-reviews-settings' );
			self::assertFalse( wp_script_is( $handle ) );

			$_GET['tab'] = 'forms';
			$subject->enqueue_scripts( 'avis_page_cr-reviews-settings' );
			self::assertTrue( wp_script_is( $handle ) );
			self::assertStringContainsString( '"passster":false', wp_scripts()->get_data( $handle, 'data' ) );

			wp_dequeue_script( $handle );
			$subject->enqueue_scripts( 'passster_page_passster-settings' );
			self::assertTrue( wp_script_is( $handle ) );
		} finally {
			unset( $_GET['tab'] );
			wp_deregister_script( $handle );
		}
	}
}
