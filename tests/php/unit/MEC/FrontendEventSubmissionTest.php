<?php
/**
 * MEC frontend event submission tests.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Unit\MEC;

use HCaptcha\MEC\FrontendEventSubmission;
use HCaptcha\MEC\NativeCaptcha;
use HCaptcha\Main;
use HCaptcha\Settings\Settings;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use Mockery;
use ReflectionClass;
use tad\FunctionMocker\FunctionMocker;
use WP_Mock;

/**
 * Test the MEC FES boundary.
 *
 * @group mec-fes
 */
class FrontendEventSubmissionTest extends HCaptchaTestCase {
	/**
	 * Keep native booking protected when hCaptcha is enabled only on FES.
	 *
	 * @return void
	 */
	public function test_preserve_native_booking_captcha(): void {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );

		$settings = Mockery::mock( Settings::class )->makePartial();
		$settings->shouldReceive( 'is' )->with( 'mec_status', 'booking' )->andReturn( false );
		$settings->shouldReceive( 'is' )->with( 'mec_status', 'fes' )->andReturn( true );

		$main = Mockery::mock( Main::class )->makePartial();
		$main->shouldReceive( 'settings' )->andReturn( $settings );
		WP_Mock::userFunction( 'hcaptcha' )->andReturn( $main );

		$result = NativeCaptcha::filter_options(
			[
				'settings' => [
					'mtcaptcha_status'  => '1',
					'mtcaptcha_booking' => '1',
					'mtcaptcha_fes'     => '1',
				],
			]
		);

		self::assertSame( '1', $result['settings']['mtcaptcha_status'] );
		self::assertSame( '1', $result['settings']['mtcaptcha_booking'] );
		self::assertSame( 0, $result['settings']['mtcaptcha_fes'] );
	}

	/**
	 * Construct without registering hooks.
	 *
	 * @return FrontendEventSubmission
	 */
	private function subject(): FrontendEventSubmission {
		return ( new ReflectionClass( FrontendEventSubmission::class ) )->newInstanceWithoutConstructor();
	}

	/**
	 * Render a movable widget using the site's delay settings.
	 *
	 * @return void
	 */
	public function test_add_hcaptcha(): void {
		WP_Mock::expectFilterNotAdded( 'hcap_delay_api_event', '__return_true', 10, 1 );
		WP_Mock::userFunction( 'wp_enqueue_script' )->once();
		WP_Mock::userFunction( 'hcap_min_suffix' )->andReturn( '.min' );
		FunctionMocker::replace(
			'constant',
			static function ( $name ) {
				return 'HCAPTCHA_URL' === $name ? 'https://example.test/plugin' : '5.6.0';
			}
		);
		FunctionMocker::replace( '\\HCaptcha\\Helpers\\HCaptcha::get_class_source', [ 'modern-events-calendar/mec.php' ] );
		FunctionMocker::replace(
			'\\HCaptcha\\Helpers\\HCaptcha::form_display',
			static function ( $args ) {
				self::assertSame( 0, $args['id']['form_id'] );
				self::assertSame( 'hcaptcha_mec_fes_nonce', $args['name'] );
				self::assertFalse( $args['auto'] );
				self::assertFalse( $args['ajax'] );
				echo '<h-captcha></h-captcha>';
			}
		);

		ob_start();
		$this->subject()->add_hcaptcha( (object) [ 'ID' => -1 ] );
		$output = ob_get_clean();

		self::assertStringContainsString( 'hcaptcha-mec-fes', $output );
		self::assertStringContainsString( '<h-captcha></h-captcha>', $output );
	}

	/**
	 * The new event is bound to form ID zero, and the native guest email is included.
	 *
	 * @return void
	 */
	public function test_verify_new_event(): void {
		$_POST['mec'] = [
			'post_id'         => '-1',
			'fes_guest_email' => 'guest@example.com',
		];

		WP_Mock::userFunction( 'wp_unslash' )->andReturnUsing(
			static function ( $value ) {
				return $value;
			}
		);
		WP_Mock::userFunction( 'sanitize_email' )->with( 'guest@example.com' )->andReturn( 'guest@example.com' );
		FunctionMocker::replace( '\\HCaptcha\\Helpers\\HCaptcha::get_class_source', [ 'modern-events-calendar/mec.php' ] );
		FunctionMocker::replace(
			'\\HCaptcha\\Helpers\\API::verify_post',
			static function ( $name, $action, $id, $entry ) {
				self::assertSame( 'hcaptcha_mec_fes_nonce', $name );
				self::assertSame( 'hcaptcha_mec_fes', $action );
				self::assertSame( 0, $id['form_id'] );
				self::assertSame( [ 'guest@example.com' ], $entry['email_addresses'] );

				return null;
			}
		);

		$this->subject()->verify();
		unset( $_POST['mec'] );
	}

	/**
	 * A failed challenge blocks an event update before MEC handles it.
	 *
	 * @return void
	 */
	public function test_invalid_hcaptcha_blocks_event_update(): void {
		$_POST['mec'] = [ 'post_id' => '123' ];

		WP_Mock::userFunction( 'wp_unslash' )->andReturnUsing(
			static function ( $value ) {
				return $value;
			}
		);
		WP_Mock::userFunction( 'absint' )->with( '123' )->andReturn( 123 );
		WP_Mock::userFunction( 'esc_html' )->with( 'Captcha failed.' )->andReturn( 'Captcha failed.' );
		WP_Mock::userFunction( 'wp_send_json' )->once()->with(
			[
				'success' => 0,
				'code'    => 'HCAPTCHA_IS_INVALID',
				'message' => 'Captcha failed.',
			]
		);
		FunctionMocker::replace( '\\HCaptcha\\Helpers\\HCaptcha::get_class_source', [ 'modern-events-calendar/mec.php' ] );
		FunctionMocker::replace(
			'\\HCaptcha\\Helpers\\API::verify_post',
			static function ( $name, $action, $id ) {
				self::assertSame( 123, $id['form_id'] );

				return 'Captcha failed.';
			}
		);

		$this->subject()->verify();
		unset( $_POST['mec'] );
	}
}
