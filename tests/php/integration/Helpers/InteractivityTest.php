<?php
/**
 * InteractivityTest class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Integration\Helpers;

use HCaptcha\Helpers\Interactivity;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use tad\FunctionMocker\FunctionMocker;
use function Patchwork\relay;

/**
 * Test the WordPress Interactivity API integration.
 *
 * @group helpers
 */
class InteractivityTest extends HCaptchaWPTestCase {

	private const WIDGET = '<h-captcha class="h-captcha"></h-captcha>';
	private const FORM   = '<form data-wp-interactive="example">' . self::WIDGET . '</form>';

	/**
	 * Test WordPress installations without the Interactivity API or script modules.
	 *
	 * @param string $missing Unavailable WordPress function.
	 *
	 * @dataProvider dp_missing_api
	 */
	public function test_missing_api( string $missing ): void {
		FunctionMocker::replace(
			'function_exists',
			static function ( string $name ) use ( $missing ): bool {
				return $name === $missing ? false : relay();
			}
		);

		self::assertSame( self::FORM, Interactivity::prepare( self::FORM ) );
	}

	/**
	 * Data provider for test_missing_api().
	 *
	 * @return array
	 */
	public function dp_missing_api(): array {
		return [
			[ 'wp_interactivity_state' ],
			[ 'wp_enqueue_script_module' ],
		];
	}

	/**
	 * Test ordinary forms and widgets managed by another plugin.
	 */
	public function test_untouched_markup(): void {
		$ordinary = '<form>' . self::WIDGET . '</form>';
		$external = str_replace( '<h-captcha ', '<h-captcha data-hcap-cf7apps ', self::FORM );

		self::assertSame( $ordinary, Interactivity::prepare( $ordinary ) );
		self::assertSame( $external, Interactivity::prepare( $external ) );
	}

	/**
	 * Another plugin may lose the block content in the same filter.
	 */
	public function test_lost_block_content(): void {
		hcaptcha()->init_hooks();
		add_filter( 'render_block', '__return_null' );

		self::assertSame( '', render_block( parse_blocks( '<!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph -->' )[0] ) );
	}

	/**
	 * Nested blocks can pass through the filter more than once.
	 */
	public function test_interactive_block(): void {
		if ( ! function_exists( 'wp_interactivity_state' ) || ! function_exists( 'wp_script_modules' ) ) {
			self::markTestSkipped( 'WordPress Interactivity API is unavailable.' );
		}

		hcaptcha()->init_hooks();
		self::assertSame( PHP_INT_MAX, has_filter( 'render_block', [ Interactivity::class, 'prepare' ] ) );

		// The integration suite renders the block without running wp_head().
		wp_scripts();

		$html = Interactivity::prepare( self::FORM . self::FORM );

		self::assertSame( 2, substr_count( $html, 'data-wp-init---hcaptcha="hcaptcha::callbacks.init"' ) );
		self::assertSame( $html, Interactivity::prepare( $html ) );

		ob_start();
		wp_script_modules()->print_enqueued_script_modules();
		$scripts = ob_get_clean();

		self::assertSame( 1, substr_count( $scripts, '/assets/js/modules/hcaptcha-interactivity.js' ), $scripts );
	}
}
