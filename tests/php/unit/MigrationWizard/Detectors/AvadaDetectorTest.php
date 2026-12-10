<?php
/**
 * Avada detector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\AvadaDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use WP_Mock;

/**
 * Test Avada CAPTCHA detection.
 *
 * @group migration-wizard
 */
class AvadaDetectorTest extends HCaptchaTestCase {
	/**
	 * Both providers are detected when keys and elements exist.
	 */
	public function test_detect_configured_elements(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'fusion_options', [] )->andReturn(
			[
				'recaptcha_public'     => 'site',
				'recaptcha_private'    => 'secret',
				'turnstile_site_key'   => 'site',
				'turnstile_secret_key' => 'secret',
			]
		);
		WP_Mock::userFunction( 'get_posts' )->andReturn( [ 10 ] );
		WP_Mock::userFunction( 'wp_cache_delete' );
		WP_Mock::userFunction( 'get_post_field' )->with( 'post_content', 10 )->andReturn( '[fusion_form_recaptcha /][fusion_form_turnstile /]' );

		$results = ( new AvadaDetector() )->detect();

		self::assertCount( 2, $results );
		self::assertSame( 'recaptcha', $results[0]->get_provider() );
		self::assertSame( 'turnstile', $results[1]->get_provider() );
		self::assertSame( 'avada_form', $results[0]->get_surface() );
	}

	/**
	 * Global keys without a form element do not confirm usage.
	 */
	public function test_skip_form_without_element(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'fusion_options', [] )->andReturn(
			[
				'recaptcha_public'  => 'site',
				'recaptcha_private' => 'secret',
			]
		);
		WP_Mock::userFunction( 'get_posts' )->andReturn( [ 10 ] );
		WP_Mock::userFunction( 'wp_cache_delete' );
		WP_Mock::userFunction( 'get_post_field' )->with( 'post_content', 10 )->andReturn( '[fusion_form_recaptcha_fake /]' );

		self::assertSame( [], ( new AvadaDetector() )->detect() );
	}

	/**
	 * The global user and comment switches protect separate form surfaces.
	 */
	public function test_detect_user_and_comment_forms(): void {
		WP_Mock::userFunction( 'get_option' )->with( 'fusion_options', [] )->andReturn(
			[
				'recaptcha_public'       => 'site',
				'recaptcha_private'      => 'secret',
				'recaptcha_login_form'   => true,
				'recaptcha_comment_form' => true,
			]
		);
		WP_Mock::userFunction( 'get_posts' )->andReturn( [] );
		WP_Mock::userFunction( 'wp_cache_delete' );

		$results = ( new AvadaDetector() )->detect();

		self::assertSame(
			[ 'avada_login', 'avada_lost_password', 'avada_register', 'wp_comment' ],
			array_map(
				static function ( $result ) {
					return $result->get_surface();
				},
				$results
			)
		);
	}

	/**
	 * The theme must be active to offer migration.
	 */
	public function test_is_applicable(): void {
		WP_Mock::userFunction( 'get_template' )->andReturn( 'Avada' );

		self::assertTrue( ( new AvadaDetector() )->is_applicable() );
	}
}
