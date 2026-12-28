<?php
/**
 * CompatibilityTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Unit;

use Symfony\Component\Finder\Finder;

/**
 * Keep the plugin working on the oldest supported WordPress version.
 */
class CompatibilityTest extends HCaptchaTestCase {

	/**
	 * WP_REST_Request::is_method() exists since WordPress 6.8 only, and tests on a newer WordPress cannot notice its use.
	 */
	public function test_rest_request_method_check(): void {
		$files = Finder::create()
			->files()
			->in( dirname( __DIR__, 3 ) . '/src/php' )
			->name( '*.php' )
			->contains( '->is_method(' );

		self::assertSame( [], array_keys( iterator_to_array( $files ) ), 'Use WP_REST_Request::get_method() instead.' );
	}
}
