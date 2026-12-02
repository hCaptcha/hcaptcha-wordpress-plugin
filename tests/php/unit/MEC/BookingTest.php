<?php
/**
 * Modern Events Calendar booking integration tests.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Unit\MEC;

use HCaptcha\MEC\Booking;
use HCaptcha\MEC\NativeCaptcha;
use HCaptcha\Main;
use HCaptcha\Settings\Settings;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use Mockery;
use ReflectionClass;
use tad\FunctionMocker\FunctionMocker;
use WP_Mock;

/**
 * Test the MEC booking boundary.
 *
 * @group mec-booking
 */
class BookingTest extends HCaptchaTestCase {
	/**
	 * Create the subject without registering hooks.
	 *
	 * @return Booking
	 */
	private function subject(): Booking {
		return ( new ReflectionClass( Booking::class ) )->newInstanceWithoutConstructor();
	}

	/**
	 * MEC's native CAPTCHA switches are masked for frontend requests.
	 *
	 * @return void
	 */
	public function test_disable_native_captcha_services_on_frontend(): void {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		$this->mock_integration_settings( true, false );
		$options = [
			'settings' => [
				'google_recaptcha_status'    => '1',
				'google_recaptcha_v3_status' => '1',
				'mtcaptcha_status'           => '1',
				'booking_status'             => '1',
			],
		];

		$result = NativeCaptcha::filter_options( $options );

		self::assertSame( 0, $result['settings']['google_recaptcha_status'] );
		self::assertSame( 0, $result['settings']['google_recaptcha_v3_status'] );
		self::assertSame( 0, $result['settings']['mtcaptcha_status'] );
		self::assertSame( '1', $result['settings']['booking_status'] );
		self::assertSame( '1', $options['settings']['google_recaptcha_status'] );
	}

	/**
	 * The MEC settings screen keeps the saved switches visible.
	 *
	 * @return void
	 */
	public function test_keep_native_options_in_admin(): void {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( true );
		WP_Mock::userFunction( 'wp_doing_ajax' )->once()->andReturn( false );
		$options = [ 'settings' => [ 'google_recaptcha_status' => '1' ] ];

		self::assertSame( $options, NativeCaptcha::filter_options( $options ) );
	}

	/**
	 * An unrelated admin AJAX request keeps the saved MEC settings.
	 *
	 * @return void
	 */
	public function test_keep_native_options_in_unrelated_admin_ajax(): void {
		$_REQUEST['action'] = 'mec_save_options';
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( true );
		WP_Mock::userFunction( 'wp_doing_ajax' )->once()->andReturn( true );
		WP_Mock::userFunction( 'wp_unslash' )->with( 'mec_save_options' )->andReturn( 'mec_save_options' );
		WP_Mock::userFunction( 'sanitize_key' )->with( 'mec_save_options' )->andReturn( 'mec_save_options' );
		$options = [ 'settings' => [ 'mtcaptcha_status' => '1' ] ];

		self::assertSame( $options, NativeCaptcha::filter_options( $options ) );
		unset( $_REQUEST['action'] );
	}

	/**
	 * MEC booking AJAX receives the masked CAPTCHA settings.
	 *
	 * @return void
	 */
	public function test_disable_native_captcha_services_in_booking_ajax(): void {
		$_REQUEST['action'] = 'mec_book_form';
		$this->mock_integration_settings( true, false );
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( true );
		WP_Mock::userFunction( 'wp_doing_ajax' )->once()->andReturn( true );
		WP_Mock::userFunction( 'wp_unslash' )->with( 'mec_book_form' )->andReturn( 'mec_book_form' );
		WP_Mock::userFunction( 'sanitize_key' )->with( 'mec_book_form' )->andReturn( 'mec_book_form' );
		$options = [ 'settings' => [ 'mtcaptcha_status' => '1' ] ];

		self::assertSame( 0, NativeCaptcha::filter_options( $options )['settings']['mtcaptcha_status'] );
		unset( $_REQUEST['action'] );
	}

	/**
	 * Preserve MEC's native FES protection while only booking uses hCaptcha.
	 *
	 * @return void
	 */
	public function test_preserve_native_fes_captcha(): void {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		$this->mock_integration_settings( true, false );

		$result = NativeCaptcha::filter_options(
			[
				'settings' => [
					'google_recaptcha_status'  => '1',
					'google_recaptcha_booking' => '1',
					'google_recaptcha_fes'     => '1',
				],
			]
		);

		self::assertSame( '1', $result['settings']['google_recaptcha_status'] );
		self::assertSame( 0, $result['settings']['google_recaptcha_booking'] );
		self::assertSame( '1', $result['settings']['google_recaptcha_fes'] );
	}

	/**
	 * Suppress native scripts when hCaptcha protects both MEC forms.
	 *
	 * @return void
	 */
	public function test_disable_native_captcha_for_both_forms(): void {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		$this->mock_integration_settings( true, true );

		$result = NativeCaptcha::filter_options(
			[
				'settings' => [
					'mtcaptcha_status'  => '1',
					'mtcaptcha_booking' => '1',
					'mtcaptcha_fes'     => '1',
				],
			]
		);

		self::assertSame( 0, $result['settings']['mtcaptcha_status'] );
		self::assertSame( 0, $result['settings']['mtcaptcha_booking'] );
		self::assertSame( 0, $result['settings']['mtcaptcha_fes'] );
	}

	/**
	 * Delay the API until the attendee form is used.
	 *
	 * @return void
	 */
	public function test_prepare_booking_form_delays_api(): void {
		$main             = Mockery::mock( Main::class )->makePartial();
		$main->form_shown = false;

		WP_Mock::userFunction( 'hcaptcha' )->with()->once()->andReturn( $main );
		WP_Mock::expectFilterAdded( 'hcap_delay_api_event', '__return_true' );

		self::assertFalse( $this->subject()->prepare_booking_form( false ) );
		self::assertTrue( $main->form_shown );
	}

	/**
	 * An attendee submission stops before MEC's booking handler on hCaptcha failure.
	 *
	 * @return void
	 */
	public function test_invalid_hcaptcha_blocks_attendee_submission(): void {
		$_POST = [
			'step'     => '2',
			'event_id' => '123',
		];

		WP_Mock::userFunction( 'wp_unslash' )->andReturnUsing(
			static function ( $value ) {
				return $value;
			}
		);
		WP_Mock::userFunction( 'sanitize_text_field' )->with( '2' )->andReturn( '2' );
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
				self::assertSame( 'hcaptcha_mec_booking_nonce', $name );
				self::assertSame( 'hcaptcha_mec_booking', $action );
				self::assertSame( 123, $id['form_id'] );
				return 'Captcha failed.';
			}
		);

		$this->subject()->verify();
		unset( $_POST );
	}

	/**
	 * Provide integration settings for the native CAPTCHA filter.
	 *
	 * @param bool $booking Booking status.
	 * @param bool $fes     FES status.
	 *
	 * @return void
	 * @noinspection PhpSameParameterValueInspection
	 */
	private function mock_integration_settings( bool $booking, bool $fes ): void {
		$settings = Mockery::mock( Settings::class )->makePartial();
		$settings->shouldReceive( 'is' )->with( 'mec_status', 'booking' )->andReturn( $booking );
		$settings->shouldReceive( 'is' )->with( 'mec_status', 'fes' )->andReturn( $fes );

		$main = Mockery::mock( Main::class )->makePartial();
		$main->shouldReceive( 'settings' )->andReturn( $settings );

		WP_Mock::userFunction( 'hcaptcha' )->andReturn( $main );
	}
}
