<?php
/**
 * Really Simple CAPTCHA detector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\ReallySimpleCaptchaDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use Mockery;
use WP_Mock;
use WPCF7_ContactForm;
use WPCF7_FormTagsManager;

/**
 * Test Really Simple CAPTCHA migration detection.
 *
 * @group migration-wizard
 */
class ReallySimpleCaptchaDetectorTest extends HCaptchaTestCase {
	/**
	 * These CF7 templates contain only plain text and shortcode tags.
	 */
	public function setUp(): void {
		parent::setUp();

		WP_Mock::userFunction( 'wp_html_split' )->andReturnUsing(
			static function ( string $template ): array {
				return [ $template ];
			}
		);

		// CF7 always loads its tag manager together with the forms.
		$manager = Mockery::mock( 'alias:' . WPCF7_FormTagsManager::class );
		$manager->shouldReceive( 'get_instance' )->andReturnSelf();
		$manager->shouldReceive( 'collect_tag_types' )->andReturn( [ 'text', 'text*' ] );
	}

	/**
	 * A saved form with both tags can use the replacement mode.
	 */
	public function test_detect_form_with_captcha_tags(): void {
		WP_Mock::userFunction( 'wp_using_ext_object_cache' )->andReturn( true );
		WP_Mock::userFunction( 'get_posts' )->once()->andReturn( [ 12, 34 ] );
		$first  = Mockery::mock( WPCF7_ContactForm::class );
		$second = Mockery::mock( WPCF7_ContactForm::class );
		$first->shouldReceive( 'prop' )->with( 'form' )->andReturn( '[text name]' );
		$second->shouldReceive( 'prop' )->with( 'form' )->andReturn( '[captchac code] [captchar code]' );
		WP_Mock::userFunction( 'wpcf7_contact_form' )->with( 12 )->once()->andReturn( $first );
		WP_Mock::userFunction( 'wpcf7_contact_form' )->with( 34 )->once()->andReturn( $second );

		$results = ( new ReallySimpleCaptchaDetector() )->detect();

		self::assertCount( 1, $results );
		self::assertSame( 'really_simple_captcha', $results[0]->get_provider() );
		self::assertSame( 'cf7_replace_rsc', $results[0]->get_surface() );
		self::assertSame( 'replace_rsc', $results[0]->get_hcaptcha_option_value() );
		self::assertTrue( $results[0]->is_migratable() );
	}

	/**
	 * A single CAPTCHA tag cannot be replaced safely.
	 */
	public function test_detect_ignores_incomplete_form(): void {
		WP_Mock::userFunction( 'wp_using_ext_object_cache' )->andReturn( true );
		WP_Mock::userFunction( 'get_posts' )->once()->andReturn( [ 12, 34 ] );
		$form = Mockery::mock( WPCF7_ContactForm::class );
		$form->shouldReceive( 'prop' )->with( 'form' )->andReturn( '[captchac code]' );
		$example = Mockery::mock( WPCF7_ContactForm::class );
		$example->shouldReceive( 'prop' )->with( 'form' )->andReturn( '[[captchac code]] [[captchar code]]' );
		WP_Mock::userFunction( 'wpcf7_contact_form' )->with( 12 )->once()->andReturn( $form );
		WP_Mock::userFunction( 'wpcf7_contact_form' )->with( 34 )->once()->andReturn( $example );

		self::assertSame( [], ( new ReallySimpleCaptchaDetector() )->detect() );
	}
}
