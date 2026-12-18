<?php
/**
 * Divi detector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\DiviDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use Mockery;
use WP_Mock;

/**
 * Test native Divi reCAPTCHA detection.
 *
 * @group migration-wizard
 */
class DiviDetectorTest extends HCaptchaTestCase {
	/**
	 * A configured Divi 4 contact form is migratable.
	 */
	public function test_detect_contact_recaptcha(): void {
		$this->mock_divi_post( '[et_pb_contact_form use_spam_service="on" recaptcha_list="Account|Account-0"][/et_pb_contact_form]' );
		WP_Mock::userFunction( 'shortcode_parse_atts' )->andReturn(
			[
				'use_spam_service' => 'on',
				'recaptcha_list'   => 'Account|Account-0',
			]
		);

		$results = ( new DiviDetector() )->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'divi_contact', $results[0]->get_surface() );
		self::assertTrue( $results[0]->is_migratable() );
	}

	/**
	 * A configured Divi 4 email opt-in form is migratable.
	 */
	public function test_detect_email_optin_recaptcha(): void {
		$this->mock_divi_post( '[et_pb_signup use_spam_service="on" recaptcha_list="Account|Account-0"][/et_pb_signup]' );
		WP_Mock::userFunction( 'shortcode_parse_atts' )->andReturn(
			[
				'use_spam_service' => 'on',
				'recaptcha_list'   => 'Account|Account-0',
			]
		);

		$results = ( new DiviDetector() )->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'divi_email_optin', $results[0]->get_surface() );
	}

	/**
	 * Extra uses its own integration setting for the same Divi modules.
	 */
	public function test_detect_extra_contact_recaptcha(): void {
		$this->mock_divi_post( '[et_pb_contact_form use_spam_service="on" recaptcha_list="Account|Account-0"][/et_pb_contact_form]', 'Extra' );
		WP_Mock::userFunction( 'shortcode_parse_atts' )->andReturn(
			[
				'use_spam_service' => 'on',
				'recaptcha_list'   => 'Account|Account-0',
			]
		);

		$results = ( new DiviDetector() )->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'extra_contact', $results[0]->get_surface() );
		self::assertSame( 'extra_status', $results[0]->get_hcaptcha_option_key() );
	}

	/**
	 * Disabled or basic CAPTCHA does not confirm reCAPTCHA.
	 *
	 * @param array $attributes Shortcode attributes.
	 *
	 * @dataProvider unconfirmed_attributes_provider
	 *
	 * @return void
	 */
	public function test_skip_unconfirmed_shortcode( array $attributes ): void {
		$this->mock_divi_post( '[et_pb_contact_form][/et_pb_contact_form]' );
		WP_Mock::userFunction( 'shortcode_parse_atts' )->andReturn( $attributes );

		self::assertSame( [], ( new DiviDetector() )->detect() );
	}

	/**
	 * Shortcode settings that cannot confirm reCAPTCHA.
	 *
	 * @return array
	 */
	public function unconfirmed_attributes_provider(): array {
		return [
			'disabled'        => [
				[
					'use_spam_service' => 'off',
					'recaptcha_list'   => 'Account|Account-0',
				],
			],
			'basic captcha'   => [
				[
					'use_spam_service' => 'on',
					'recaptcha_list'   => 'Account|Account-0',
					'captcha'          => 'on',
				],
			],
			'missing account' => [ [ 'use_spam_service' => 'on' ] ],
		];
	}

	/**
	 * Divi 5 block detection delegates to Divi's own configuration check.
	 */
	public function test_detect_divi_five_contact(): void {
		$content = '<!-- wp:divi/contact-form {"module":{}} /-->';
		$this->mock_divi_post( $content );
		WP_Mock::userFunction( 'parse_blocks' )->with( $content )->andReturn( [ [ 'blockName' => 'divi/contact-form' ] ] );
		WP_Mock::userFunction( 'serialize_block' )->andReturn( $content );

		$subject = Mockery::mock( DiviDetector::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'has_divi_api' )->andReturn( true );
		$subject->shouldReceive( 'has_divi_recaptcha' )->with( $content )->once()->andReturn( true );

		$results = $subject->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'divi_contact', $results[0]->get_surface() );
	}

	/**
	 * Divi 5 blocks without configured reCAPTCHA are ignored.
	 */
	public function test_skip_divi_five_without_recaptcha(): void {
		$content = '<!-- wp:divi/contact-form {"module":{}} /-->';
		$this->mock_divi_post( $content );
		WP_Mock::userFunction( 'parse_blocks' )->with( $content )->andReturn( [ [ 'blockName' => 'divi/contact-form' ] ] );
		WP_Mock::userFunction( 'serialize_block' )->andReturn( $content );

		$subject = Mockery::mock( DiviDetector::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'has_divi_api' )->andReturn( true );
		$subject->shouldReceive( 'has_divi_recaptcha' )->with( $content )->once()->andReturn( false );

		self::assertSame( [], $subject->detect() );
	}

	/**
	 * Inactive Divi components produce no result.
	 */
	public function test_inactive_divi(): void {
		WP_Mock::userFunction( 'get_template' )->andReturn( 'Twenty Twenty-Six' );

		$subject = new DiviDetector();

		self::assertFalse( $subject->is_applicable() );
		self::assertSame( [], $subject->detect() );
	}

	/**
	 * Mock one published Divi document.
	 *
	 * @param string $content Saved post content.
	 * @param string $theme   Active theme.
	 */
	private function mock_divi_post( string $content, string $theme = 'Divi' ): void {
		WP_Mock::userFunction( 'get_template' )->andReturn( $theme );
		WP_Mock::userFunction( 'get_posts' )->andReturn( [ 42 ] );
		WP_Mock::userFunction( 'get_post_field' )->with( 'post_content', 42 )->andReturn( $content );
		WP_Mock::userFunction( 'wp_cache_delete' );
	}
}
