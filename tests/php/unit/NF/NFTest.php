<?php
/**
 * NFTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Unit\NF;

use HCaptcha\NF\Base;
use HCaptcha\NF\NF;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use Mockery;
use WP_Mock;

/**
 * Test Ninja Forms field validation.
 */
class NFTest extends HCaptchaTestCase {

	/**
	 * Ordinary fields do not need a form lookup.
	 */
	public function test_skip_field_lookup(): void {
		WP_Mock::userFunction( 'Ninja_Forms' )->never();
		$subject = Mockery::mock( NF::class )->makePartial();
		$subject->set_form_id( 1 );

		self::assertSame( [ 'type' => 'text' ], $subject->skip_other_captcha_validation( [ 'type' => 'text' ] ) );
	}

	/**
	 * Reuse both positive and negative results across filters for the same form.
	 */
	public function test_lookup_once_per_form(): void {
		$forms   = Mockery::mock();
		$subject = Mockery::mock( NF::class )->makePartial();
		WP_Mock::userFunction( 'Ninja_Forms' )->twice()->andReturn( $forms );

		$types = [
			1 => 'text',
			2 => Base::NAME,
		];

		foreach ( $types as $id => $type ) {
			$form  = Mockery::mock();
			$field = Mockery::mock();
			$forms->shouldReceive( 'form' )->with( $id )->once()->andReturn( $form );
			$form->shouldReceive( 'get_fields' )->once()->andReturn( [ $field ] );
			$field->shouldReceive( 'get_setting' )->with( 'type' )->once()->andReturn( $type );
		}

		foreach ( [ 1, 2, 1, 2 ] as $id ) {
			$subject->set_form_id( $id );
			$result = $subject->skip_other_captcha_validation( [ 'type' => 'turnstile' ] );

			self::assertSame( 1 === $id ? 'turnstile' : 'hcap-disabled-native-captcha', $result['type'] );
			self::assertSame( 1 === $id, $subject->allow_other_captcha_action( true ) );
			self::assertSame( 2 === $id, $subject->skip_other_captcha_script( false ) );
		}
	}
}
