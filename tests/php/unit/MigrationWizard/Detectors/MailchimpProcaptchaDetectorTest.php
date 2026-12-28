<?php
/**
 * Mailchimp Procaptcha detector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\MailchimpProcaptchaDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use WP_Mock;

/**
 * Test Mailchimp form Procaptcha detection.
 *
 * @group migration-wizard
 */
class MailchimpProcaptchaDetectorTest extends HCaptchaTestCase {
	/**
	 * Detect the configured provider only when a form uses its field.
	 *
	 * @return void
	 */
	public function test_detect_active_form(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'mc4wp_integrations', [] )->andReturn(
			[
				'prosopo-procaptcha' => [
					'enabled'    => '1',
					'site_key'   => 'site',
					'secret_key' => 'secret',
				],
			]
		);
		WP_Mock::userFunction( 'wp_using_ext_object_cache' )->andReturn( true );
		WP_Mock::userFunction( 'get_posts' )->andReturn( [ 12 ] );
		WP_Mock::userFunction( 'get_post_field' )
			->with( 'post_content', 12 )
			->andReturn( '<input type="hidden" name="procaptcha">' );

		$results = ( new MailchimpProcaptchaDetector() )->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'mailchimp_form', $results[0]->get_surface() );
		self::assertSame( 'procaptcha', $results[0]->get_provider() );
	}

	/**
	 * Only the literal placeholder is replaced by MC4WP_Procaptcha::inject_captcha_element().
	 *
	 * @param string $content Saved form content.
	 *
	 * @dataProvider non_placeholders
	 */
	public function test_skip_form_without_procaptcha_field( string $content ): void {
		WP_Mock::userFunction( 'get_option' )->with( 'mc4wp_integrations', [] )->andReturn(
			[
				'prosopo-procaptcha' => [
					'enabled'    => '1',
					'site_key'   => 'site',
					'secret_key' => 'secret',
				],
			]
		);
		WP_Mock::userFunction( 'wp_using_ext_object_cache' )->andReturn( true );
		WP_Mock::userFunction( 'get_posts' )->andReturn( [ 12 ] );
		WP_Mock::userFunction( 'get_post_field' )
			->with( 'post_content', 12 )
			->andReturn( $content );

		self::assertSame( [], ( new MailchimpProcaptchaDetector() )->detect() );
	}

	/**
	 * Form fields left untouched by Mailchimp.
	 *
	 * @return array
	 */
	public function non_placeholders(): array {
		return [
			'email'        => [ '<input type="email" name="EMAIL">' ],
			'self-closing' => [ '<input type="hidden" name="procaptcha" />' ],
			'data-name'    => [ '<input type="text" data-name="procaptcha">' ],
		];
	}
}
