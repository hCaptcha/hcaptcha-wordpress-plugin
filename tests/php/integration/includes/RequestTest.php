<?php
/**
 * RequestTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\includes;

use HCaptcha\Main;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;

/**
 * Test request file.
 *
 * @group request
 */
class RequestTest extends HCaptchaWPTestCase {

	/**
	 * Only an unambiguous for parameter of the final element supplies an address.
	 */
	public function test_forwarded_parameters(): void {
		self::assertSame( '7.7.7.7', hcap_get_forwarded_for( 'host="name;for=wrong,other"; FoR=7.7.7.7' ) );
		self::assertSame( '7.7.7.8', hcap_get_forwarded_for( 'for=7.7.7.7, host="a\";for=wrong";for="7.7.7.8"' ) );
		self::assertSame( '', hcap_get_forwarded_for( 'for=7.7.7.7, proto=https' ) );
		self::assertSame( '', hcap_get_forwarded_for( 'for=7.7.7.7;for=7.7.7.8' ) );
		self::assertSame( '7.7.7.7', hcap_get_forwarded_for( 'for=7.7.7.7;host="name, other"' ) );
		self::assertNull( hcap_get_forwarded_for( 'host="unfinished;for=wrong' ) );
		self::assertNull( hcap_get_forwarded_for( 'for=7.7.7.8, 7.7.7.7' ) );
	}

	/**
	 * Tear down the test.
	 */
	public function tearDown(): void {
		unset(
			$_SERVER['HTTP_TRUE_CLIENT_IP'],
			$_SERVER['HTTP_CF_CONNECTING_IP'],
			$_SERVER['HTTP_X_REAL_IP'],
			$_SERVER['HTTP_CLIENT_IP'],
			$_SERVER['HTTP_X_FORWARDED_FOR'],
			$_SERVER['HTTP_X_FORWARDED'],
			$_SERVER['HTTP_X_CLUSTER_CLIENT_IP'],
			$_SERVER['HTTP_FORWARDED_FOR'],
			$_SERVER['HTTP_FORWARDED'],
			$_SERVER['REMOTE_ADDR'],
			$GLOBALS['current_user']
		);

		delete_option( 'hcaptcha_versions' );

		parent::tearDown();
	}

	/**
	 * Test hcap_get_user_ip().
	 *
	 * @param array        $headers  $_SERVER headers.
	 * @param string|false $expected User IP.
	 *
	 * @dataProvider dp_test_hcap_get_user_ip
	 */
	public function test_hcap_get_user_ip( array $headers, $expected ): void {
		update_option( 'hcaptcha_versions', [ '5.0.0' => time() ] );

		$this->set_server_headers( $headers );

		self::assertSame( $expected, hcap_get_user_ip() );
	}

	/**
	 * Data provider for test_hcap_get_user_ip().
	 */
	public function dp_test_hcap_get_user_ip(): array {
		return [
			'untrusted header'       => [
				[ 'HTTP_TRUE_CLIENT_IP' => '7.7.7.1' ],
				false,
			],
			'untrusted header order' => [
				[
					'HTTP_FORWARDED' => '7.7.7.9',
					'REMOTE_ADDR'    => '7.7.7.10',
				],
				'7.7.7.10',
			],
			'REMOTE_ADDR'            => [
				[ 'REMOTE_ADDR' => '7.7.7.8' ],
				'7.7.7.8',
			],
			'empty'                  => [
				[],
				false,
			],
			'zero IPv4'              => [
				[ 'REMOTE_ADDR' => '0.0.0.0' ],
				false,
			],
			'local IPv4'             => [
				[ 'REMOTE_ADDR' => '127.0.0.1' ],
				false,
			],
			'empty IPv6'             => [
				[ 'REMOTE_ADDR' => '::' ],
				false,
			],
			'address chain'          => [
				[ 'REMOTE_ADDR' => '7.7.7.11, 7.7.7.12, 7.7.7.13' ],
				false,
			],
		];
	}

	/**
	 * Test hcap_get_user_ip() with trusted address headers.
	 *
	 * @param array        $headers         $_SERVER headers.
	 * @param array        $trusted_headers Trusted headers.
	 * @param string|false $expected        User IP.
	 *
	 * @dataProvider dp_test_hcap_get_user_ip_with_trusted_address_headers
	 */
	public function test_hcap_get_user_ip_with_trusted_address_headers(
		array $headers,
		array $trusted_headers,
		$expected
	): void {
		update_option( 'hcaptcha_settings', [ 'trusted_address_headers' => $trusted_headers ] );
		hcaptcha()->settings()->init();

		$this->set_server_headers( $headers );

		self::assertSame( $expected, hcap_get_user_ip() );
	}

	/**
	 * Data provider for test_hcap_get_user_ip_with_trusted_address_headers().
	 */
	public function dp_test_hcap_get_user_ip_with_trusted_address_headers(): array {
		return [
			'HTTP_TRUE_CLIENT_IP'      => [
				[ 'HTTP_TRUE_CLIENT_IP' => '7.7.7.1' ],
				[ 'HTTP_TRUE_CLIENT_IP' ],
				'7.7.7.1',
			],
			'HTTP_CF_CONNECTING_IP'    => [
				[ 'HTTP_CF_CONNECTING_IP' => '7.7.7.1' ],
				[ 'HTTP_CF_CONNECTING_IP' ],
				'7.7.7.1',
			],
			'HTTP_X_REAL_IP'           => [
				[ 'HTTP_X_REAL_IP' => '7.7.7.1' ],
				[ 'HTTP_X_REAL_IP' ],
				'7.7.7.1',
			],
			'HTTP_CLIENT_IP'           => [
				[ 'HTTP_CLIENT_IP' => '7.7.7.2' ],
				[ 'HTTP_CLIENT_IP' ],
				'7.7.7.2',
			],
			'HTTP_X_FORWARDED_FOR'     => [
				[ 'HTTP_X_FORWARDED_FOR' => '7.7.7.3' ],
				[ 'HTTP_X_FORWARDED_FOR' ],
				'7.7.7.3',
			],
			'HTTP_X_FORWARDED'         => [
				[ 'HTTP_X_FORWARDED' => '7.7.7.4' ],
				[ 'HTTP_X_FORWARDED' ],
				'7.7.7.4',
			],
			'HTTP_X_CLUSTER_CLIENT_IP' => [
				[ 'HTTP_X_CLUSTER_CLIENT_IP' => '7.7.7.5' ],
				[ 'HTTP_X_CLUSTER_CLIENT_IP' ],
				'7.7.7.5',
			],
			'HTTP_FORWARDED_FOR'       => [
				[ 'HTTP_FORWARDED_FOR' => '7.7.7.6' ],
				[ 'HTTP_FORWARDED_FOR' ],
				'7.7.7.6',
			],
			'HTTP_FORWARDED'           => [
				[ 'HTTP_FORWARDED' => '7.7.7.7' ],
				[ 'HTTP_FORWARDED' ],
				'7.7.7.7',
			],
			'Order'                    => [
				[
					'HTTP_FORWARDED' => '7.7.7.9',
					'REMOTE_ADDR'    => '7.7.7.10',
				],
				[ 'HTTP_FORWARDED' ],
				'7.7.7.9',
			],
			'address chain'            => [
				[ 'HTTP_X_FORWARDED_FOR' => '7.7.7.11, 7.7.7.12, 7.7.7.13' ],
				[ 'HTTP_X_FORWARDED_FOR' ],
				'7.7.7.13',
			],
			'client-supplied prefix'   => [
				[
					'HTTP_X_FORWARDED_FOR' => '7.7.7.20,7.7.7.21',
					'REMOTE_ADDR'          => '7.7.7.22',
				],
				[ 'HTTP_X_FORWARDED_FOR' ],
				'7.7.7.21',
			],
			'invalid header value'     => [
				[
					'HTTP_X_FORWARDED_FOR' => 'unknown',
					'REMOTE_ADDR'          => '7.7.7.23',
				],
				[ 'HTTP_X_FORWARDED_FOR' ],
				'7.7.7.23',
			],
			'next trusted header'      => [
				[
					'HTTP_CF_CONNECTING_IP' => '',
					'HTTP_X_FORWARDED_FOR'  => '7.7.7.24',
					'REMOTE_ADDR'           => '7.7.7.25',
				],
				[ 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR' ],
				'7.7.7.24',
			],
			'RFC 7239 Forwarded'       => [
				[ 'HTTP_FORWARDED' => 'for=7.7.7.26;proto=https, for="7.7.7.27:4711";by=203.0.113.43' ],
				[ 'HTTP_FORWARDED' ],
				'7.7.7.27',
			],
			'text before Forwarded'    => [
				[
					'HTTP_FORWARDED' => 'unknown,, for=7.7.7.26',
					'REMOTE_ADDR'    => '7.7.7.29',
				],
				[ 'HTTP_FORWARDED' ],
				'7.7.7.26',
			],
			'quote before Forwarded'   => [
				[
					'HTTP_FORWARDED' => 'for=7.7.7.26;host="name, for="[2001:4860:4860::8844]"',
					'REMOTE_ADDR'    => '7.7.7.29',
				],
				[ 'HTTP_FORWARDED' ],
				'2001:4860:4860::8844',
			],
			'Forwarded address only'   => [
				[
					'HTTP_FORWARDED' => 'for=7.7.7.26, 7.7.7.27',
					'REMOTE_ADDR'    => '7.7.7.29',
				],
				[ 'HTTP_FORWARDED' ],
				'7.7.7.27',
			],
			'RFC 7239 IPv6'            => [
				[ 'HTTP_FORWARDED' => 'for="[2001:4860:4860::8888]:4711"' ],
				[ 'HTTP_FORWARDED' ],
				'2001:4860:4860::8888',
			],
			'IPv4 with port'           => [
				[ 'HTTP_X_REAL_IP' => '7.7.7.28:8080' ],
				[ 'HTTP_X_REAL_IP' ],
				'7.7.7.28',
			],
		];
	}

	/**
	 * Test hcap_get_user_ip() with a trusted address headers filter.
	 *
	 * @return void
	 */
	public function test_hcap_get_user_ip_with_trusted_address_headers_filter(): void {
		$filter = static function ( $headers ) {
			$headers[] = 'HTTP_X_REAL_IP';

			return $headers;
		};

		add_filter( 'hcap_trusted_address_headers', $filter );

		$this->set_server_headers(
			[
				'HTTP_X_REAL_IP' => '7.7.7.13',
				'REMOTE_ADDR'    => '7.7.7.14',
			]
		);

		self::assertSame( '7.7.7.13', hcap_get_user_ip() );

		remove_filter( 'hcap_trusted_address_headers', $filter );
	}

	/**
	 * Test hcap_get_user_ip() uses REMOTE_ADDR before migration.
	 *
	 * @return void
	 */
	public function test_hcap_get_user_ip_uses_remote_addr_before_migration(): void {
		update_option( 'hcaptcha_settings', [ 'site_key' => 'some key' ] );
		update_option( 'hcaptcha_versions', [ '4.26.0' => time() ] );
		hcaptcha()->settings()->init();

		foreach ( hcap_get_address_headers() as $header ) {
			$this->set_server_headers(
				[
					$header       => '7.7.7.15',
					'REMOTE_ADDR' => '7.7.7.16',
				]
			);

			self::assertSame( '7.7.7.16', hcap_get_user_ip(), $header );
		}
	}

	/**
	 * Test a forged address header cannot deactivate hCaptcha before migration.
	 *
	 * @return void
	 * @throws \ReflectionException Reflection exception.
	 */
	public function test_forged_address_header_cannot_deactivate_hcaptcha_before_migration(): void {
		update_option(
			'hcaptcha_settings',
			[
				'site_key'        => 'some key',
				'secret_key'      => 'some secret',
				'whitelisted_ips' => '7.7.7.15',
			]
		);
		update_option( 'hcaptcha_versions', [ '4.26.0' => time() ] );

		$this->set_server_headers(
			[
				'HTTP_X_FORWARDED_FOR' => '7.7.7.15',
				'REMOTE_ADDR'          => '7.7.7.16',
			]
		);

		$subject = new Main();
		$subject->init_hooks();

		self::assertSame( '7.7.7.16', hcap_get_user_ip( false ) );
		self::assertTrue( $this->get_protected_property( $subject, 'active' ) );
	}

	/**
	 * Test hcap_get_user_ip() uses REMOTE_ADDR after migration without setting.
	 *
	 * @return void
	 */
	public function test_hcap_get_user_ip_uses_remote_addr_after_migration_without_setting(): void {
		update_option( 'hcaptcha_settings', [ 'site_key' => 'some key' ] );
		update_option( 'hcaptcha_versions', [ '5.0.0' => time() ] );
		hcaptcha()->settings()->init();

		$this->set_server_headers(
			[
				'HTTP_X_FORWARDED_FOR' => '7.7.7.17',
				'REMOTE_ADDR'          => '7.7.7.18',
			]
		);

		self::assertSame( '7.7.7.18', hcap_get_user_ip() );
	}

	/**
	 * Set server headers.
	 *
	 * @param array $headers Headers.
	 *
	 * @return void
	 */
	private function set_server_headers( array $headers ): void {
		unset(
			$_SERVER['HTTP_TRUE_CLIENT_IP'],
			$_SERVER['HTTP_CF_CONNECTING_IP'],
			$_SERVER['HTTP_X_REAL_IP'],
			$_SERVER['HTTP_CLIENT_IP'],
			$_SERVER['HTTP_X_FORWARDED_FOR'],
			$_SERVER['HTTP_X_FORWARDED'],
			$_SERVER['HTTP_X_CLUSTER_CLIENT_IP'],
			$_SERVER['HTTP_FORWARDED_FOR'],
			$_SERVER['HTTP_FORWARDED'],
			$_SERVER['REMOTE_ADDR']
		);

		foreach ( $headers as $header => $ip ) {
			$_SERVER[ $header ] = $ip;
		}
	}

	/**
	 * Test hcap_get_error_message().
	 *
	 * @return void
	 */
	public function test_hcap_get_error_message(): void {
		self::assertSame( '', hcap_get_error_message( 'wrong-error-code' ) );
		self::assertSame( '', hcap_get_error_message( [ [], null, true, 1 ] ) );
		self::assertSame(
			'hCaptcha error: The request is invalid or malformed.',
			hcap_get_error_message( 'bad-request' )
		);
		self::assertSame(
			'hCaptcha errors: Your secret key is missing.; The hCaptcha is invalid.',
			hcap_get_error_message( [ 'missing-input-secret', 'fail' ] )
		);
		self::assertSame(
			'hCaptcha error: Site Key and Secret Key are required.',
			hcap_get_error_message( 'missing-keys' )
		);
	}

	/**
	 * Test that hcap_check_site_config() reaches a private address of own backend.
	 *
	 * @return void
	 */
	public function test_hcap_check_site_config_reaches_private_host(): void {
		add_filter(
			'hcap_verify_host',
			static function () {
				return '10.1.2.3';
			}
		);

		// WordPress has accepted the URL, and WP_HTTP_BLOCK_EXTERNAL has stopped the request in the test environment.
		self::assertStringStartsWith( 'User has blocked requests through HTTP', hcap_check_site_config()['error'] );
	}

	/**
	 * Test hcap_check_site_config.
	 *
	 * @return void
	 */
	public function test_hcap_check_site_config(): void {
		$request_count = 0;

		add_filter(
			'pre_http_request',
			static function ( $value, $parsed_args, $url ) use ( &$request_count, &$result ) {
				if ( false !== strpos( $url, 'hcaptcha.com' ) ) {
					++$request_count;
					self::assertSame( 0, $parsed_args['redirection'] );

					return null === $result ? [] : [ 'body' => wp_json_encode( $result ) ];
				}

				return $value;
			},
			10,
			3
		);

		// Missing keys do not cause a request.
		$empty_key = static function () {
			return '';
		};

		add_filter( 'hcap_site_key', $empty_key );
		add_filter( 'hcap_secret_key', $empty_key );

		$expected = [
			'error' => 'Site Key and Secret Key are required.',
		];

		self::assertSame( $expected, hcap_check_site_config() );
		self::assertSame( 0, $request_count );

		remove_filter( 'hcap_site_key', $empty_key );
		remove_filter( 'hcap_secret_key', $empty_key );

		add_filter(
			'hcap_site_key',
			static function () {
				return 'some-site-key';
			}
		);
		add_filter(
			'hcap_secret_key',
			static function () {
				return 'some-secret-key';
			}
		);

		// Cannot communicate.
		$result   = null;
		$expected = [
			'error' => 'Cannot communicate with hCaptcha server.',
		];

		self::assertSame( $expected, hcap_check_site_config() );

		// Cannot decode.
		$result   = [];
		$expected = [
			'error' => 'Cannot decode hCaptcha server response.',
		];

		self::assertSame( $expected, hcap_check_site_config() );

		// Error.
		$error    = 'some error';
		$result   = [
			'pass'  => false,
			'error' => $error,
		];
		$expected = [
			'error' => $error,
		];

		self::assertSame( $expected, hcap_check_site_config() );

		// Success.
		$result   = [
			'pass' => true,
		];
		$expected = $result;

		self::assertSame( $expected, hcap_check_site_config() );
	}
}
