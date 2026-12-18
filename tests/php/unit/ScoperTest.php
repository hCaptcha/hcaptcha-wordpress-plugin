<?php
/**
 * ScoperTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */
/** @noinspection PhpUndefinedNamespaceInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Unit;

use HCaptcha\Vendors\GeoIp2\Database\Reader;
use HCaptcha\Vendors\MatthiasMullie\Minify\JS;
use Symfony\Component\Finder\Finder;

/**
 * Test the prefixed dependencies and PHP-Scoper patches.
 */
class ScoperTest extends HCaptchaTestCase {

	/**
	 * Catch builds where PHP-Scoper copies files without prefixing their namespaces.
	 */
	public function test_scoped_dependencies_are_autoloadable(): void {
		self::assertTrue( class_exists( Reader::class ) );
		self::assertSame( 'var test=123', ( new JS( 'var test = 123;' ) )->minify() );
	}

	/**
	 * Prefix only unscoped constructor callbacks, regardless of string escaping.
	 *
	 * @dataProvider dp_test_js_constructor_callback
	 *
	 * @param string $literal  Constructor class literal.
	 * @param string $expected Expected constructor class literal.
	 */
	public function test_js_constructor_callback( string $literal, string $expected ): void {
		if ( ! class_exists( \Isolated\Symfony\Component\Finder\Finder::class ) ) {
			// PHP-Scoper provides this alias in its PHAR runtime.
			class_alias( Finder::class, \Isolated\Symfony\Component\Finder\Finder::class );
		}

		$config  = require dirname( __DIR__, 3 ) . '/.php-scoper/hcaptcha-wordpress-plugin-scoper.php';
		$patcher = $config['patchers'][0];
		$path    = 'vendor/matthiasmullie/minify/src/JS.php';
		$content = "<?php\ncall_user_func_array(array($literal, '__construct'), func_get_args());";
		$patched = $patcher( $path, $config['prefix'], $content );

		self::assertSame(
			"<?php\ncall_user_func_array(array($expected, '__construct'), func_get_args());",
			$patched
		);
		self::assertSame( $patched, $patcher( $path, $config['prefix'], $patched ) );
		self::assertSame( $patched, $patcher( str_replace( '/', '\\', $path ), $config['prefix'], $content ) );
		self::assertSame( $content, $patcher( 'vendor/other/src/JS.php', $config['prefix'], $content ) );
	}

	/**
	 * Constructor literals emitted by different PHP-Scoper printers.
	 *
	 * @return array[]
	 */
	public function dp_test_js_constructor_callback(): array {
		$prefixed = "'HCaptcha\Vendors\MatthiasMullie\Minify\Minify'";
		$escaped  = "'HCaptcha\\\\Vendors\\\\MatthiasMullie\\\\Minify\\\\Minify'";
		$other    = "'Other\\\\Vendors\\\\MatthiasMullie\\\\Minify\\\\Minify'";

		return [
			'unscoped escaped' => [ "'\\\\MatthiasMullie\\\\Minify\\\\Minify'", $prefixed ],
			'unscoped literal' => [ "'\MatthiasMullie\Minify\Minify'", $prefixed ],
			'scoped escaped'   => [ $escaped, $escaped ],
			'scoped literal'   => [ $prefixed, $prefixed ],
			'other namespace'  => [ $other, $other ],
		];
	}
}
