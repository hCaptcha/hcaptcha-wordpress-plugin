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
	 * @dataProvider provide_event_ids
	 *
	 * @param int        $post_id Post ID or the new event placeholder.
	 * @param int|string $form_id Expected form ID.
	 *
	 * @return void
	 */
	public function test_add_hcaptcha( int $post_id, $form_id ): void {
		WP_Mock::userFunction( 'absint' )->andReturnUsing( 'abs' );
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
			static function ( $args ) use ( $form_id ) {
				self::assertSame( $form_id, $args['id']['form_id'] );
				self::assertSame( 'hcaptcha_mec_fes_nonce', $args['name'] );
				self::assertFalse( $args['auto'] );
				self::assertFalse( $args['ajax'] );
				echo '<h-captcha></h-captcha>';
			}
		);

		ob_start();
		$this->subject()->add_hcaptcha( (object) [ 'ID' => $post_id ] );
		$output = ob_get_clean();

		self::assertStringContainsString( 'hcaptcha-mec-fes', $output );
		self::assertStringContainsString( '<h-captcha></h-captcha>', $output );
	}

	/**
	 * Provide new and existing event IDs.
	 *
	 * @return array
	 */
	public static function provide_event_ids(): array {
		return [
			'new event'     => [ -1, 0 ],
			'edit event 42' => [ 42, 'fes-42' ],
		];
	}

	/**
	 * Both public image actions run verification before MEC's upload callbacks.
	 */
	public function test_image_upload_hooks(): void {
		$subject = $this->subject();
		WP_Mock::expectFilterAdded( 'option_mec_options', [ NativeCaptcha::class, 'filter_options' ] );
		WP_Mock::expectActionAdded( 'mec_fes_form_footer', [ $subject, 'add_hcaptcha' ] );
		foreach ( [ 'wp_ajax_', 'wp_ajax_nopriv_' ] as $prefix ) {
			WP_Mock::expectActionAdded( $prefix . 'mec_fes_form', [ $subject, 'verify' ], 0 );
			WP_Mock::expectActionAdded( $prefix . 'mec_fes_upload_featured_image', [ $subject, 'verify_upload' ], 0 );
			WP_Mock::expectActionAdded( $prefix . 'mec_event_gallery_image_upload', [ $subject, 'verify_upload' ], 0 );
		}
		$subject->__construct();
	}

	/**
	 * A public image requires its own challenge, even before the event exists.
	 * An author, who cannot edit the published event, still has its form.
	 *
	 * @param string|null $post_id Submitted event ID.
	 * @param int|string  $form_id Expected form ID.
	 *
	 * @dataProvider dp_test_image_upload_verification
	 */
	public function test_image_upload_verification( ?string $post_id, $form_id ): void {
		$_POST = null === $post_id ? [] : [ 'mec' => [ 'post_id' => $post_id ] ];

		WP_Mock::userFunction( 'current_user_can' )->with( 'upload_files' )->andReturn( false );
		WP_Mock::userFunction( 'current_user_can' )->with( 'edit_post', 42 )->andReturn( false );
		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::passthruFunction( 'sanitize_text_field' );
		WP_Mock::userFunction( 'absint' )->andReturnUsing( 'abs' );
		WP_Mock::userFunction( 'esc_html' )->with( 'Missing proof.' )->andReturn( 'Missing proof.' );
		WP_Mock::userFunction( 'wp_send_json' )->once()->with(
			[
				'success' => 0,
				'code'    => 'HCAPTCHA_IS_INVALID',
				'message' => 'Missing proof.',
			]
		);
		FunctionMocker::replace( '\\HCaptcha\\Helpers\\HCaptcha::get_class_source', [ 'modern-events-calendar/mec.php' ] );
		$valid = false;
		FunctionMocker::replace(
			'\\HCaptcha\\Helpers\\API::verify_upload',
			static function ( $name, $action, $id ) use ( &$valid, $form_id ) {
				self::assertSame( 'hcaptcha_mec_fes_nonce', $name );
				self::assertSame( 'hcaptcha_mec_fes', $action );
				self::assertSame( $form_id, $id['form_id'] );

				return $valid ? null : 'Missing proof.';
			}
		);

		$this->subject()->verify_upload();
		$valid = true;
		$this->subject()->verify_upload();
		unset( $_POST['mec'] );
	}

	/**
	 * Data provider for test_image_upload_verification().
	 *
	 * @return array
	 */
	public static function dp_test_image_upload_verification(): array {
		return [
			'no event'      => [ null, 0 ],
			'new event'     => [ '-1', 0 ],
			'edit event 42' => [ '42', 'fes-42' ],
		];
	}

	/**
	 * The new event is bound to form ID zero, and the native guest email is included.
	 *
	 * @return void
	 */
	public function test_verify_new_event(): void {
		$_POST['mec'] = [
			'post_id'         => '-1',
			'fes_guest_email' => 'guest@<b>example</b>.com',
		];

		WP_Mock::userFunction( 'wp_unslash' )->andReturnUsing(
			static function ( $value ) {
				return $value;
			}
		);
		WP_Mock::userFunction( 'sanitize_text_field' )->with( '-1' )->andReturn( '-1' );
		WP_Mock::userFunction( 'sanitize_text_field' )->once()->with( 'guest@<b>example</b>.com' )->andReturn( 'guest@example.com' );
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
		WP_Mock::userFunction( 'sanitize_text_field' )->with( '123' )->andReturn( '123' );
		WP_Mock::userFunction( 'absint' )->with( 123 )->andReturn( 123 );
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
				self::assertSame( 'fes-123', $id['form_id'] );

				return 'Captcha failed.';
			}
		);

		$this->subject()->verify();
		unset( $_POST['mec'] );
	}
}
