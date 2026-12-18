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
	 * Configured integration without a Procaptcha form is not migratable.
	 *
	 * @return void
	 */
	public function test_skip_form_without_procaptcha_field(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'mc4wp_integrations', [] )->andReturn(
			[
				'prosopo-procaptcha' => [
					'enabled'    => '1',
					'site_key'   => 'site',
					'secret_key' => 'secret',
				],
			]
		);
		WP_Mock::userFunction( 'get_posts' )->andReturn( [ 12 ] );
		WP_Mock::userFunction( 'get_post_field' )
			->with( 'post_content', 12 )
			->andReturn( '<input type="email" name="EMAIL">' );

		self::assertSame( [], ( new MailchimpProcaptchaDetector() )->detect() );
	}
}
