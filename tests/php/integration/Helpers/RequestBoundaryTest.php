<?php
/**
 * Request boundary regression tests.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\Helpers;

use HCaptcha\Helpers\Request;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;

/** Test native request normalization before dispatch. */
class RequestBoundaryTest extends HCaptchaWPTestCase {

	/**
	 * An explicit empty route suppresses the REST rewrite in WordPress.
	 *
	 * @param array $get Query parameters.
	 * @param array $post Body parameters.
	 * @param bool  $expected Expected REST classification.
	 * @dataProvider dp_rest_overrides
	 */
	public function test_rest_overrides( array $get, array $post, bool $expected ): void {
		$this->set_permalink_structure( '/%postname%/' );
		$_SERVER['REQUEST_URI'] = '/wp-json/';
		$_SERVER['SCRIPT_NAME'] = '/index.php';
		$_GET                   = $get;
		$_POST                  = $post;
		self::assertSame( $expected, Request::is_rest() );
	}

	/**
	 * Native route override shapes and ordinary REST controls.
	 *
	 * @return array[]
	 */
	public function dp_rest_overrides(): array {
		return [
			'ordinary REST prefix'  => [ [], [], true ],
			'explicit REST route'   => [ [ 'rest_route' => '/wp/v2/posts' ], [], true ],
			'empty query route'     => [ [ 'rest_route' => '' ], [], false ],
			'empty body route wins' => [ [ 'rest_route' => '/wp/v2/posts' ], [ 'rest_route' => '' ], false ],
			'zero body route'       => [ [], [ 'rest_route' => '0' ], false ],
		];
	}

	/**
	 * URL octets must survive the same native sanitization used by canonical lookup.
	 *
	 * @param string $path Request path.
	 * @dataProvider dp_paths
	 */
	public function test_current_url_preserves_path( string $path ): void {
		$_SERVER['REQUEST_URI'] = $path;
		self::assertSame( home_url( $path ), Request::current_url() );
	}

	/**
	 * Native URL forms.
	 *
	 * @return array[]
	 */
	public function dp_paths(): array {
		return [
			'ordinary path'             => [ '/contact/' ],
			'non-ASCII slug'            => [ '/%d0%bf%d1%80%d0%b8%d0%b2%d0%b5%d1%82/' ],
			'encoded path and selector' => [ '/%63ontact/?page%5Fid=23' ],
		];
	}

	/**
	 * A range must be parsed without reinterpreting invalid prefixes.
	 *
	 * @param string $ip Address to match.
	 * @param string $range Configured range.
	 * @param bool   $expected Expected match.
	 * @dataProvider dp_ip_ranges
	 */
	public function test_ip_ranges( string $ip, string $range, bool $expected ): void {
		self::assertSame( $expected, Request::is_ip_in_range( $ip, $range ) );
	}

	/**
	 * Strict parser triggers and valid controls.
	 *
	 * @return array[]
	 */
	public function dp_ip_ranges(): array {
		return [
			'valid zero prefix' => [ '192.0.2.1', '0.0.0.0/0', true ],
			'valid IPv6 prefix' => [ '2001:db8::1', '2001:db8::/64', true ],
			'nonnumeric prefix' => [ '192.0.2.1', '198.51.100.0/nonsense', false ],
			'empty prefix'      => [ '192.0.2.1', '198.51.100.0/', false ],
			'extra delimiter'   => [ '198.51.100.1', '198.51.100.0/24/1', false ],
			'fraction prefix'   => [ '198.51.100.1', '198.51.100.0/24.5', false ],
			'equivalent IPv6'   => [ '2001:db8::1', '2001:0db8:0:0:0:0:0:1', true ],
			'different family'  => [ '192.0.2.1', '::ffff:192.0.2.1', false ],
		];
	}
}
