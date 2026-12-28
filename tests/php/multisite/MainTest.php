<?php
/**
 * MainTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpIllegalPsrClassPathInspection */

namespace HCaptcha\Tests\Integration;

use HCaptcha\Main;
use HCaptcha\ProtectContent\ProtectContent;
use HCaptcha\WP\Signup;
use lucatume\WPBrowser\TestCase\WPTestCase;
use ReflectionException;
use ReflectionProperty;

/**
 * Test Main module definitions on WordPress multisite.
 *
 * Use WPTestCase directly because this suite does not mock functions.
 *
 * @group main
 */
class MainTest extends WPTestCase {

	/**
	 * Test module definitions for multisite registration.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_load_modules_on_multisite(): void {
		self::assertTrue( is_multisite() );

		$subject = new Main();
		$active  = new ReflectionProperty( $subject, 'active' );
		$active->setAccessible( true );
		$active->setValue( $subject, false );
		$subject->load_modules();

		self::assertSame( [ [ 'wp_status', 'signup' ], '', Signup::class ], $subject->modules['Signup Form'] );
		self::assertSame(
			[ [ 'theme_my_login_status', 'signup' ], 'theme-my-login/theme-my-login.php', \HCaptcha\ThemeMyLogin\Signup::class ],
			$subject->modules['Theme My Login Signup']
		);
		self::assertArrayNotHasKey( 'Theme My Login Register', $subject->modules );
	}

	/** An editor on the requesting site needs permission on the resolved site. */
	public function test_oembed_target(): void {
		$blog = $this->factory()->blog->create();
		$user = $this->factory()->user->create( [ 'role' => 'editor' ] );
		wp_set_current_user( $user );
		self::assertTrue( current_user_can( 'edit_posts' ) );
		hcaptcha()->settings()->set( 'protect_content', [] );
		$subject = new ProtectContent();
		$subject->init();

		switch_to_blog( $blog );
		try {
			// The author of a post always sees it.
			$post = $this->factory()->post->create(
				[
					'post_status' => 'publish',
					'post_author' => $this->factory()->user->create(),
				]
			);
			hcaptcha()->settings()->set( 'protect_content', [ 'on' ] );
			hcaptcha()->settings()->set( 'protected_urls', get_permalink( $post ) );
			self::assertFalse( current_user_can( 'edit_post', $post ) );
			self::assertSame( 0, apply_filters( 'oembed_request_post_id', $post, get_permalink( $post ) ) );

			add_user_to_blog( $blog, $user, 'editor' );
			wp_get_current_user()->for_site( $blog );
			self::assertTrue( current_user_can( 'edit_post', $post ) );
			self::assertSame( $post, apply_filters( 'oembed_request_post_id', $post, get_permalink( $post ) ) );
		} finally {
			restore_current_blog();
		}
	}

	/** A site without protection can list the content which the visitor has cleared on another site. */
	public function test_caching_after_clearance_on_another_site(): void {
		hcaptcha()->settings()->set( 'protect_content', [] );
		$subject = new ProtectContent();
		$subject->init();

		self::assertSame( -PHP_INT_MAX, has_action( 'init', [ $subject, 'forbid_caching_after_clearance' ] ) );
		self::assertSame( -PHP_INT_MAX, has_action( 'template_redirect', [ $subject, 'forbid_caching_after_clearance' ] ) );
	}
}
