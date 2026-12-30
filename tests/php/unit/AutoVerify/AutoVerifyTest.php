<?php
/**
 * AutoVerifyTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedMethodInspection */
/** @noinspection PhpLanguageLevelInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Unit\AutoVerify;

use HCaptcha\AutoVerify\AutoVerify;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use tad\FunctionMocker\FunctionMocker;
use Mockery;
use ReflectionException;
use WP_Mock;

/**
 * Test AutoVerify class.
 *
 * @group auto-verify
 */
class AutoVerifyTest extends HCaptchaTestCase {
	private const WIDGET_ID_VALUE = 'some_widget_id_value';

	/** Native dependencies used by URL context and persisted registration lookup. */
	public function setUp(): void {
		parent::setUp();
		$this->mock_url_helpers();
		WP_Mock::userFunction( 'home_url' )->andReturn( 'https://test.test/' );
		WP_Mock::userFunction( 'get_current_blog_id' )->andReturn( 1 );
		WP_Mock::passthruFunction( 'set_url_scheme' );
		WP_Mock::userFunction( 'remove_action' )->andReturn( true );
		WP_Mock::userFunction( 'get_option' )->with( 'home' )->andReturn( 'https://test.test/' );
		WP_Mock::userFunction( 'get_option' )->with( 'show_on_front' )->andReturn( 'posts' );
		WP_Mock::userFunction( 'maybe_unserialize' )->andReturnUsing(
			static function ( $value ) {
				return $value;
			}
		);
		$GLOBALS['wpdb']          = Mockery::mock( 'wpdb' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Unit storage fixture.
		$GLOBALS['wpdb']->options = 'wp_options';
		$GLOBALS['wpdb']->shouldReceive( 'prepare' )->andReturnUsing(
			static function ( $sql, $name ) {
				return $name;
			}
		);
		$GLOBALS['wpdb']->shouldReceive( 'get_var' )->andReturnUsing(
			static function ( $name ) {
				return get_option( $name, false );
			}
		);
	}

	/**
	 * Tear down the test.
	 */
	public function tearDown(): void {
		unset( $GLOBALS['wpdb'], $_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'], $_GET['pagename'] );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		foreach ( array_keys( $_POST ) as $key ) {
			unset( $_POST[ $key ] );
		}

		parent::tearDown();
	}

	/**
	 * Test init() and init_hooks().
	 *
	 * @return void
	 */
	public function test_init_and_init_hooks(): void {
		$subject = new AutoVerify();

		WP_Mock::expectActionAdded( 'init', [ $subject, 'verify' ], -PHP_INT_MAX );
		WP_Mock::expectFilterAdded( 'hcap_form_args', [ $subject, 'add_default_id' ] );
		WP_Mock::expectFilterAdded( 'the_content', [ $subject, 'content_filter' ], PHP_INT_MAX );
		WP_Mock::expectFilterAdded(
			'widget_block_content',
			[ $subject, 'widget_block_content_filter' ],
			PHP_INT_MAX,
			3
		);
		WP_Mock::expectActionAdded( 'hcap_auto_verify_register', [ $subject, 'content_filter' ] );
		WP_Mock::expectActionAdded( 'hcap_register_form', [ $subject, 'register_hcaptcha' ] );
		WP_Mock::expectActionAdded( 'wp_print_footer_scripts', [ $subject, 'enqueue_scripts' ], 9 );

		$subject->init();
	}

	/**
	 * Test add_default_id() without an auto mode.
	 */
	public function test_add_default_id_without_auto_mode(): void {
		$args = [
			'auto' => false,
		];

		$subject = new AutoVerify();

		self::assertSame( $args, $subject->add_default_id( $args ) );
	}

	/**
	 * Test add_default_id() with auto mode.
	 */
	public function test_add_default_id_with_auto_mode(): void {
		$args = [
			'auto' => true,
		];

		WP_Mock::userFunction( 'get_the_ID' )->with()->once()->andReturn( 7 );

		$subject = new AutoVerify();
		$result  = $subject->add_default_id( $args );

		self::assertSame(
			[
				'auto' => true,
				'id'   => [
					'source'  => [ AutoVerify::class ],
					'form_id' => 7,
				],
			],
			$result
		);
	}

	/**
	 * Test add_default_id() with a honeypot override.
	 */
	public function test_add_default_id_with_honeypot_override(): void {
		$args = [
			'auto'     => true,
			'honeypot' => 'false',
		];

		WP_Mock::userFunction( 'get_the_ID' )->with()->once()->andReturn( 7 );

		$subject = new AutoVerify();
		$result  = $subject->add_default_id( $args );

		self::assertSame(
			[
				'auto'     => true,
				'honeypot' => 'false',
				'id'       => [
					'source'   => [ AutoVerify::class ],
					'form_id'  => 7,
					'honeypot' => false,
				],
			],
			$result
		);
	}

	/**
	 * Test content_filter() on the frontend.
	 */
	public function test_content_filter_on_frontend(): void {
		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::is_frontend',
			true
		);

		$content = $this->get_test_content();
		$forms   = [ $this->get_test_form() ];

		$subject = Mockery::mock( AutoVerify::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'register_forms' )->with( $forms )->once();

		self::assertSame( $content, $subject->content_filter( $content ) );
	}

	/**
	 * Test content_filter() not on the frontend.
	 */
	public function test_content_filter_not_on_frontend(): void {
		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::is_frontend',
			false
		);

		$content = $this->get_test_content();

		$subject = new AutoVerify();

		self::assertSame( $content, $subject->content_filter( $content ) );
	}

	/**
	 * Test widget_block_content_filter() on the frontend.
	 */
	public function test_widget_block_content_filter_on_frontend(): void {
		FunctionMocker::replace(
			'HCaptcha\Helpers\Request::is_frontend',
			true
		);

		$content = $this->get_test_content();
		$forms   = [ $this->get_test_form() ];

		$widget  = Mockery::mock( 'WP_Widget_Block' );
		$subject = Mockery::mock( AutoVerify::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'register_forms' )->with( $forms )->once();

		self::assertSame( $content, $subject->widget_block_content_filter( $content, [], $widget ) );
	}

	/**
	 * Test widget_block_content_filter() not on the frontend.
	 */
	public function test_widget_block_content_filter_not_on_frontend(): void {
		FunctionMocker::replace(
			'HCaptcha\Helpers\Request::is_frontend',
			false
		);

		$content = $this->get_test_content();

		$widget  = Mockery::mock( 'WP_Widget_Block' );
		$subject = Mockery::mock( AutoVerify::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldNotReceive( 'register_forms' );

		self::assertSame( $content, $subject->widget_block_content_filter( $content, [], $widget ) );
	}

	/**
	 * Test register_hcaptcha().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 * @noinspection JsonEncodingApiUsageInspection
	 */
	public function test_register_hcaptcha(): void {
		$wrong_registry = [ 'wrong registry' ];

		WP_Mock::userFunction( 'wp_json_encode' )->andReturnUsing(
			static function ( $value ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
				return json_encode( $value );
			}
		);
		WP_Mock::passthruFunction( 'wp_hash' );
		WP_Mock::userFunction( 'get_the_ID' )->andReturn( 7 );

		$subject = Mockery::mock( AutoVerify::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$this->set_protected_property( $subject, 'registry', $wrong_registry );

		// Args are not an array.
		$subject->register_hcaptcha( '' );

		self::assertSame( $wrong_registry, $this->get_protected_property( $subject, 'registry' ) );

		// Args are an empty array.
		$this->set_protected_property( $subject, 'registry', [] );

		$args = [
			'id' => [
				'source'  => [ AutoVerify::class ],
				'form_id' => 7,
			],
		];

		$subject->register_hcaptcha( [] );

		$widget_id = HCaptcha::widget_id_value( $args['id'] );
		$registry  = $this->get_protected_property( $subject, 'registry' );

		self::assertSame( $args, $registry[ $widget_id ] );

		// Args have id.
		$args = [
			'id' => [
				'source'  => [ 'some_source' ],
				'form_id' => 5,
			],
		];

		$subject->register_hcaptcha( $args );

		$widget_id = HCaptcha::widget_id_value( $args['id'] );
		$registry  = $this->get_protected_property( $subject, 'registry' );

		self::assertSame( $args, $registry[ $widget_id ] );
	}

	/**
	 * Test enqueue_scripts().
	 *
	 * @param array $registry The hCaptcha forms registry..
	 * @param int   $times    Number of times to call functions.
	 *
	 * @dataProvider dp_test_enqueue_scripts
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_enqueue_scripts( array $registry, int $times ): void {
		$plugin_url     = 'http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin';
		$plugin_version = '1.0.0';
		$min            = '.min';

		$subject = Mockery::mock( AutoVerify::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		$this->set_protected_property( $subject, 'registry', $registry );

		FunctionMocker::replace(
			'constant',
			static function ( $name ) use ( $plugin_url, $plugin_version ) {
				if ( 'HCAPTCHA_URL' === $name ) {
					return $plugin_url;
				}

				if ( 'HCAPTCHA_VERSION' === $name ) {
					return $plugin_version;
				}

				return '';
			}
		);
		WP_Mock::userFunction( 'hcap_min_suffix' )->andReturn( $min );
		WP_Mock::userFunction( '__' )->andReturnUsing(
			static function ( string $message ): string {
				return $message;
			}
		);

		WP_Mock::userFunction( 'wp_enqueue_script' )
			->with(
				AutoVerify::HANDLE,
				$plugin_url . "/assets/js/hcaptcha-auto-verify$min.js",
				[ 'jquery' ],
				$plugin_version,
				true
			)
			->times( $times );

		WP_Mock::userFunction( 'wp_localize_script' )
			->with(
				AutoVerify::HANDLE,
				AutoVerify::OBJECT,
				[
					'successMsg'      => 'The form was submitted successfully.',
					'submittingMsg'   => 'Submitting the form...',
					'errorMsg'        => 'The form could not be submitted. Please try again.',
					'networkErrorMsg' => 'Could not confirm whether the form was submitted. Check before trying again.',
				]
			)
			->times( $times );

		WP_Mock::userFunction( 'wp_enqueue_script' )
			->with( 'hcaptcha' )
			->times( $times );

		$subject->enqueue_scripts();
	}

	/**
	 * Data provider for test_enqueue_scripts().
	 *
	 * @return array
	 */
	public function dp_test_enqueue_scripts(): array {
		$registry_no_ajax                        = [
			'some widget id' =>
				[
					'action'  => 'action1',
					'name'    => 'name1',
					'auto'    => true,
					'ajax'    => false,
					'force'   => false,
					'theme'   => 'dark',
					'size'    => 'invisible',
					'id'      =>
						[
							'source'  => [],
							'form_id' => 0,
						],
					'protect' => true,
				],
		];
		$registry_ajax                           = $registry_no_ajax;
		$registry_ajax['some widget id']['ajax'] = true;

		return [
			'Empty registry'       => [ [], 0 ],
			'No ajax in registry'  => [ $registry_no_ajax, 0 ],
			'Has ajax in registry' => [ $registry_ajax, 1 ],
		];
	}

	/**
	 * Test verify() not on frontend.
	 */
	public function test_verify_not_on_frontend(): void {
		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::is_frontend',
			false
		);

		$subject = new AutoVerify();
		$subject->verify();
	}

	/**
	 * Test verify() when not POST request.
	 */
	public function test_verify_when_not_post_request(): void {
		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::is_frontend',
			true
		);

		WP_Mock::passthruFunction( 'wp_unslash' );

		$_SERVER['REQUEST_METHOD'] = '';

		$subject = new AutoVerify();
		$subject->verify();
	}

	/**
	 * Test verify() when no path.
	 */
	public function test_verify_when_no_path(): void {
		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::is_frontend',
			true
		);

		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing(
			static function ( $url, $component ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
				return parse_url( $url, $component );
			}
		);
		WP_Mock::userFunction( 'untrailingslashit' )->andReturnUsing(
			static function ( $value ) {
				return rtrim( $value, '/\\' );
			}
		);

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = '';

		$subject = new AutoVerify();

		$subject->verify();
	}

	/**
	 * Test verify() when the form is not registered.
	 */
	public function test_verify_when_form_is_not_registered(): void {
		$url = 'https://test.test/auto-verify?test=1';
		FunctionMocker::replace( '\HCaptcha\Helpers\Request::filter_input', '' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$path = parse_url( $url, PHP_URL_PATH );

		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::is_frontend',
			true
		);
		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::current_url',
			$url
		);

		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing(
			static function ( $url, $component ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
				return parse_url( $url, $component );
			}
		);
		WP_Mock::userFunction( 'untrailingslashit' )->andReturnUsing(
			static function ( $value ) {
				return rtrim( $value, '/\\' );
			}
		);
		WP_Mock::userFunction( 'url_to_postid' )->with( $url )->once()->andReturn( 0 );
		WP_Mock::passthruFunction( 'wp_hash' );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = $url;

		$subject = Mockery::mock( AutoVerify::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_registered_form' )->with( $path )->once()->andReturn( null );

		$subject->verify();
	}

	/**
	 * Test verify() when the form is verified.
	 */
	public function test_verify_when_the_form_is_verified(): void {
		$url = 'https://test.test/auto-verify?test=1';

		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$path = parse_url( $url, PHP_URL_PATH );

		$registered_form = [
			'action' => $path,
			'inputs' => [
				'some_input',
			],
			'args'   => [
				'action' => 'hcaptcha_action',
				'name'   => 'hcaptcha_nonce',
				'auto'   => true,
			],
		];

		FunctionMocker::replace(
			'HCaptcha\Helpers\Request::is_frontend',
			true
		);

		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing(
			static function ( $url, $component ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
				return parse_url( $url, $component );
			}
		);
		WP_Mock::userFunction( 'untrailingslashit' )->andReturnUsing(
			static function ( $value ) {
				return rtrim( $value, '/\\' );
			}
		);
		FunctionMocker::replace( '\HCaptcha\Helpers\API::verify' );
		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::filter_input',
			static function ( int $type, string $var_name ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
				return $_POST[ $var_name ] ?? '';
			}
		);

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = $url;

		$subject = Mockery::mock( AutoVerify::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_registered_form' )->with( $path )->once()->andReturn( $registered_form );

		$subject->verify();
	}

	/**
	 * Test verify() when the form is not verified.
	 */
	public function test_verify_when_the_form_is_not_verified(): void {
		$url    = 'https://test.test/auto-verify?test=1';
		$result = 'Some hCaptcha error.';

		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$path = parse_url( $url, PHP_URL_PATH );

		$registered_form = [
			'action' => $path,
			'inputs' => [
				'some_input',
			],
			'args'   => [
				'action' => 'hcaptcha_action',
				'name'   => 'hcaptcha_nonce',
				'auto'   => true,
				'ajax'   => true,
			],
		];

		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::is_frontend',
			true
		);

		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing(
			static function ( $url, $component ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
				return parse_url( $url, $component );
			}
		);
		WP_Mock::userFunction( 'untrailingslashit' )->andReturnUsing(
			static function ( $value ) {
				return rtrim( $value, '/\\' );
			}
		);
		FunctionMocker::replace( '\HCaptcha\Helpers\API::verify', $result );
		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::filter_input',
			static function ( int $type, string $var_name ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
				return $_POST[ $var_name ] ?? '';
			}
		);
		WP_Mock::passthruFunction( 'esc_html' );
		WP_Mock::userFunction( 'wp_die' )
			->with(
				$result,
				'hCaptcha',
				[
					'back_link' => true,
					'response'  => 403,
				]
			)
			->once();
		WP_Mock::expectFilterAdded( 'wp_doing_ajax', '__return_true' );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = $url;
		$_POST['test']             = 'some';

		$subject = Mockery::mock( AutoVerify::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_registered_form' )->with( $path )->once()->andReturn( $registered_form );

		$subject->verify();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::assertSame( [], $_POST );
	}

	/**
	 * Test verify() when the form is not verified and not ajax.
	 */
	public function test_verify_when_the_form_is_not_verified_and_not_ajax(): void {
		$url    = 'https://test.test/auto-verify?test=1';
		$result = 'Some hCaptcha error.';

		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$path = parse_url( $url, PHP_URL_PATH );

		$registered_form = [
			'action' => $path,
			'inputs' => [ 'some_input' ],
			'args'   => [
				'action' => 'hcaptcha_action',
				'name'   => 'hcaptcha_nonce',
				'auto'   => true,
				'ajax'   => false,
			],
		];

		FunctionMocker::replace( '\HCaptcha\Helpers\Request::is_frontend', true );
		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing(
			static function ( $parsed_url, $component ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
				return parse_url( $parsed_url, $component );
			}
		);
		WP_Mock::userFunction( 'untrailingslashit' )->andReturnUsing(
			static function ( $value ) {
				return rtrim( $value, '/\\' );
			}
		);
		FunctionMocker::replace( '\HCaptcha\Helpers\API::verify', $result );
		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::filter_input',
			static function ( int $type, string $var_name ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
				return $_POST[ $var_name ] ?? '';
			}
		);
		WP_Mock::passthruFunction( 'esc_html' );
		WP_Mock::userFunction( 'wp_die' )
			->with(
				$result,
				'hCaptcha',
				[
					'back_link' => true,
					'response'  => 403,
				]
			)
			->once();

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = $url;
		$_POST['test']             = 'some';

		$subject = Mockery::mock( AutoVerify::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_registered_form' )->with( $path )->once()->andReturn( $registered_form );

		$subject->verify();
	}

	/**
	 * Test verify() builds entry without excluded keys.
	 */
	public function test_verify_builds_entry_without_excluded_keys(): void {
		$url = 'https://test.test/auto-verify?test=1';

		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$path = parse_url( $url, PHP_URL_PATH );

		$registered_form = [
			'action' => $path,
			'inputs' => [ 'field' ],
			'args'   => [
				'action' => 'hcaptcha_action',
				'name'   => 'hcaptcha_nonce',
				'auto'   => true,
			],
		];

		FunctionMocker::replace( '\HCaptcha\Helpers\Request::is_frontend', true );
		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing(
			static function ( $parsed_url, $component ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
				return parse_url( $parsed_url, $component );
			}
		);
		WP_Mock::userFunction( 'untrailingslashit' )->andReturnUsing(
			static function ( $value ) {
				return rtrim( $value, '/\\' );
			}
		);
		FunctionMocker::replace(
			'\HCaptcha\Helpers\API::verify',
			static function ( array $entry ) {
				self::assertSame( 'hcaptcha_nonce', $entry['nonce_name'] );
				self::assertSame( 'hcaptcha_action', $entry['nonce_action'] );
				self::assertSame( 'response-token', $entry['h-captcha-response'] );
				self::assertSame(
					[
						'field' => 'value',
					],
					$entry['data']
				);

				return null;
			}
		);
		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::filter_input',
			static function ( int $type, string $var_name ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
				return $_POST[ $var_name ] ?? '';
			}
		);

		$_SERVER['REQUEST_METHOD']   = 'POST';
		$_SERVER['REQUEST_URI']      = $url;
		$_POST['field']              = 'value';
		$_POST['hcap_token']         = 'exclude';
		$_POST['hcaptcha-widget-id'] = 'exclude';
		$_POST['hcaptcha_nonce']     = 'exclude';
		$_POST['h-captcha-response'] = 'response-token';
		$_POST['_wp_http_referer']   = '/ref';

		$subject = Mockery::mock( AutoVerify::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_registered_form' )->with( $path )->once()->andReturn( $registered_form );

		$subject->verify();
	}

	/**
	 * Test register_forms() with empty forms.
	 *
	 * @return void
	 */
	public function test_register_forms_with_empty_forms(): void {
		$subject = Mockery::mock( AutoVerify::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'update_form_registrations' )->with( [] )->once();

		$subject->register_forms( [] );
	}

	/**
	 * Test register_forms().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_register_forms(): void {
		$forms    = [ $this->get_test_form() ];
		$args     = [
			'action' => 'hcaptcha_action',
			'name'   => 'hcaptcha_nonce',
			'auto'   => true,
		];
		$registry = [ self::WIDGET_ID_VALUE => $args ];
		$action   = '/action-page';
		$expected = [
			[
				'action'    => $action,
				'inputs'    => [ 'test_input' ],
				'widget_id' => self::WIDGET_ID_VALUE,
				'source'    => 'post:123',
				'args'      => $args,
			],
		];

		$expected_without_inputs              = $expected;
		$expected_without_inputs[0]['inputs'] = [];

		$expected_without_auto                    = $expected_without_inputs;
		$expected_without_auto[0]['args']['auto'] = false;

		WP_Mock::userFunction( 'untrailingslashit' )->andReturnUsing(
			static function ( $value ) {
				return rtrim( $value, '/\\' );
			}
		);
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing(
			static function ( $url, $component = -1 ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
				return parse_url( $url, $component );
			}
		);
		WP_Mock::userFunction( 'get_the_ID' )->andReturn( 123 );
		WP_Mock::userFunction( 'get_permalink' )->with( 123 )->andReturn( false );
		WP_Mock::userFunction( 'home_url' )->with( '/' )->andReturn( 'https://test.test/' );
		WP_Mock::userFunction( 'current_filter' )->andReturn( 'hcap_auto_verify_register' );
		$expected[0]['trusted']                = true;
		$expected_without_inputs[0]['trusted'] = true;
		$expected_without_auto[0]['trusted']   = true;

		$subject = Mockery::mock( AutoVerify::class )->makePartial();

		$this->set_protected_property( $subject, 'registry', $registry );

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'update_form_registrations' )->with( [] )->once(); // Case 1.
		$subject->shouldReceive( 'update_form_registrations' )->with( $expected )->once(); // Case 2.
		$subject->shouldReceive( 'update_form_registrations' )->with( $expected_without_inputs )->once(); // Case 3.
		$subject->shouldReceive( 'update_form_registrations' )->with( $expected_without_auto )->once(); // Case 4.

		// Case 1. Update transient to be called with [].
		$subject->register_forms( $forms );

		// Add action to form.
		$forms[0] = str_replace( '<form ', '<form action="' . $action . '" ', $forms[0] );

		// Case 2. Update transient to be called with $expected.
		$subject->register_forms( $forms );

		// Replace the visible input with a textarea.
		$forms[0] = str_replace(
			'<input type="text" name="test_input">',
			'<textarea name="test_input"></textarea>',
			$forms[0]
		);

		// Case 3. Update transient to be called with $expected_without_inputs.
		$subject->register_forms( $forms );

		// Remove auto from the form.
		$args['auto']                      = false;
		$registry[ self::WIDGET_ID_VALUE ] = $args;

		$this->set_protected_property( $subject, 'registry', $registry );

		// Case 4. Update transient to be called with $expected_without_auto.
		$subject->shouldAllowMockingProtectedMethods();
		$subject->register_forms( $forms );
	}

	/**
	 * New registrations are persisted without writing a duplicate transient.
	 */
	public function test_update_form_registrations_does_not_write_transient(): void {
		$data = [
			'action' => '/autoverify',
			'inputs' => [ 'test_input' ],
			'args'   => [ 'auto' => true ],
		];

		WP_Mock::userFunction( 'wp_parse_args' )->andReturnUsing(
			static function ( $args, $defaults ) {
				return array_merge( $defaults, $args );
			}
		);
		WP_Mock::userFunction( 'get_transient' )
			->with( AutoVerify::TRANSIENT )
			->once()
			->andReturn( false );
		WP_Mock::userFunction( 'get_option' )->andReturn( false );
		WP_Mock::userFunction( 'update_option' )
			->with(
				'hcaptcha_auto_verify_form_' . hash( 'sha256', '/autoverify' ),
				[
					[
						'inputs' => [ 'test_input' ],
						'args'   => [ 'auto' => true ],
					],
				],
				false
			)
			->once();
		WP_Mock::userFunction( 'set_transient' )->never();
		WP_Mock::userFunction( 'delete_transient' )->never();

		$subject = Mockery::mock( AutoVerify::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->update_form_registrations( [ $data ] );
	}

	/** Missing registrations are read only once per path, and the legacy fallback only once per request. */
	public function test_registration_reads_are_cached_per_request(): void {
		WP_Mock::userFunction( 'get_transient' )->with( AutoVerify::TRANSIENT )->once()->andReturn( false );
		foreach ( [ '/missing-one', '/missing-two' ] as $path ) {
			WP_Mock::userFunction( 'get_option' )
				->with( 'hcaptcha_auto_verify_form_' . hash( 'sha256', $path ), false )->once()->andReturn( false );
		}
		$subject = new AutoVerify();
		foreach ( range( 1, 10 ) as $index ) {
			self::assertNull( $this->call_private( $subject, 'get_registered_form', [ '/missing-one' ] ) );
			self::assertNull( $this->call_private( $subject, 'get_registered_form', [ '/missing-two' ] ) );
		}
	}

	/** Request-local raw caching must not cache a decision about the submitted fields. */
	public function test_cached_registration_rechecks_submission(): void {
		$form = [
			'inputs'    => [ 'email' ],
			'widget_id' => 'widget-id',
			'args'      => [ 'auto' => true ],
		];
		WP_Mock::userFunction( 'get_option' )
			->with( 'hcaptcha_auto_verify_form_' . hash( 'sha256', '/form' ), false )->once()->andReturn( [ $form ] );
		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::filter_input',
			static function ( int $type, string $name ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unit submission fixture.
				return $_POST[ $name ] ?? '';
			}
		);
		$subject = new AutoVerify();
		$_POST   = [
			'email'                      => 'visitor@example.test',
			HCaptcha::HCAPTCHA_WIDGET_ID => 'widget-id',
		];
		self::assertSame( $form, $this->call_private( $subject, 'get_registered_form', [ '/form' ] ) );
		$_POST = [ 'different' => 'request' ];
		self::assertSame( [], $this->call_private( $subject, 'get_registered_form', [ '/form' ] ) );
	}

	/** Registering a form must invalidate an earlier negative lookup in the same request. */
	public function test_registration_writes_invalidate_cached_reads(): void {
		$form = [
			'inputs'    => [],
			'widget_id' => 'widget-id',
			'args'      => [ 'auto' => true ],
		];
		WP_Mock::userFunction( 'get_transient' )->with( AutoVerify::TRANSIENT )->twice()->andReturn( false );
		WP_Mock::userFunction( 'get_option' )
			->with( 'hcaptcha_auto_verify_form_' . hash( 'sha256', '/form' ), false )->times( 3 )->andReturn( false, false, [ $form ] );
		WP_Mock::userFunction( 'wp_parse_args' )->andReturnUsing(
			static function ( $args, $defaults ) {
				return array_merge( $defaults, $args );
			}
		);
		WP_Mock::userFunction( 'update_option' )
			->with( 'hcaptcha_auto_verify_form_' . hash( 'sha256', '/form' ), [ $form ], false )->once();
		FunctionMocker::replace( '\HCaptcha\Helpers\Request::filter_input', 'widget-id' );
		$subject = new AutoVerify();
		self::assertNull( $this->call_private( $subject, 'get_registered_form', [ '/form' ] ) );
		$this->call_private( $subject, 'update_form_registrations', [ [ [ 'action' => '/form' ] + $form ] ] );
		self::assertSame( $form, $this->call_private( $subject, 'get_registered_form', [ '/form' ] ) );
	}

	/**
	 * Test get_registered_form().
	 *
	 * @param mixed      $transient Transient.
	 * @param string     $path      Path.
	 * @param array      $post      Post.
	 * @param array|null $expected  Expected.
	 *
	 * @dataProvider dp_test_get_registered_form
	 * @return void
	 */
	public function test_get_registered_form( $transient, string $path, array $post, ?array $expected ): void {
		$_POST = $post;

		WP_Mock::userFunction( 'get_transient' )
			->with( AutoVerify::TRANSIENT )
			->once()
			->andReturn( $transient );
		WP_Mock::userFunction( 'get_option' )->andReturn( false );
		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::filter_input',
			static function ( int $type, string $var_name ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
				return $_POST[ $var_name ] ?? '';
			}
		);

		$subject = Mockery::mock( AutoVerify::class )->makePartial();
		$method  = 'get_registered_form';

		self::assertSame( $expected, $subject->$method( $path ) );
	}

	/**
	 * Data provider for test_get_registered_form().
	 *
	 * @return array
	 */
	public function dp_test_get_registered_form(): array {
		$args = [
			'action' => 'hcaptcha_action',
			'name'   => 'hcaptcha_nonce',
			'auto'   => true,
		];

		return [
			'Empty transient'                     => [
				'transient' => false,
				'path'      => '/autoverify',
				'post'      => [],
				'expected'  => null,
			],
			'Path not in transient'               => [
				'transient' => [
					'/some' =>
						[
							[
								'inputs' => [ 'test_input' ],
								'args'   => $args,
							],
						],
				],
				'path'      => '/autoverify',
				'post'      => [],
				'expected'  => null,
			],
			'Unregistered structure fails closed' => [
				'transient' => [
					'/autoverify' =>
						[
							[
								'inputs'    => [ 'test_input' ],
								'widget_id' => 'first-widget-id',
								'args'      => $args,
							],
							[
								'inputs'    => [ 'test_input2', 'test_input3' ],
								'widget_id' => 'second-widget-id',
								'args'      => $args,
							],
						],
				],
				'path'      => '/autoverify',
				'post'      => [ 'test_input4' => 'some' ],
				'expected'  => [],
			],
			'Registered input omitted'            => [
				'transient' => [
					'/autoverify' =>
						[
							[
								'inputs'    => [ 'test_input' ],
								'widget_id' => 'first-widget-id',
								'args'      => $args,
							],
							[
								'inputs'    => [ 'test_input2', 'test_input3' ],
								'widget_id' => 'second-widget-id',
								'args'      => $args,
							],
						],
				],
				'path'      => '/autoverify',
				'post'      => [
					HCaptcha::HCAPTCHA_WIDGET_ID => 'second-widget-id',
					'test_input2'                => 'some',
				],
				'expected'  => [],
			],
			'Form without visible inputs'         => [
				'transient' => [
					'/autoverify' => [
						[
							'inputs'    => [],
							'widget_id' => 'textarea-widget-id',
							'args'      => $args,
						],
					],
				],
				'path'      => '/autoverify',
				'post'      => [ HCaptcha::HCAPTCHA_WIDGET_ID => 'textarea-widget-id' ],
				'expected'  => [
					'inputs'    => [],
					'widget_id' => 'textarea-widget-id',
					'args'      => $args,
				],
			],
			'Widget selects longer form'          => [
				'transient' => [
					'/autoverify' => [
						[
							'inputs'    => [ 'email', 'name' ],
							'widget_id' => 'first-widget-id',
							'args'      => $args,
						],
						[
							'inputs'    => [ 'email', 'name', 'company' ],
							'widget_id' => 'second-widget-id',
							'args'      => $args,
						],
					],
				],
				'path'      => '/autoverify',
				'post'      => [
					HCaptcha::HCAPTCHA_WIDGET_ID => 'second-widget-id',
					'email'                      => 'user@example.com',
					'name'                       => 'User',
					'company'                    => 'Example',
				],
				'expected'  => [
					'inputs'    => [ 'email', 'name', 'company' ],
					'widget_id' => 'second-widget-id',
					'args'      => $args,
				],
			],
		];
	}

	/**
	 * Match PHP array input names in both persistent and legacy registrations.
	 *
	 * @param array  $inputs     Registered input names.
	 * @param string $query      Encoded submission.
	 * @param bool   $matches    Whether the submission matches.
	 * @param bool   $persistent Whether to use persistent storage.
	 *
	 * @dataProvider dp_test_get_registered_form_with_array_inputs
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_get_registered_form_with_array_inputs( array $inputs, string $query, bool $matches, bool $persistent ): void {
		parse_str( $query, $post );
		$_POST = $post + [ HCaptcha::HCAPTCHA_WIDGET_ID => 'array-widget-id' ];
		$form  = [
			'inputs'    => $inputs,
			'widget_id' => 'array-widget-id',
			'args'      => [ 'auto' => true ],
		];

		WP_Mock::userFunction( 'get_option' )
			->with( 'hcaptcha_auto_verify_form_' . hash( 'sha256', '/array-form' ), false )
			->once()
			->andReturn( $persistent ? [ $form ] : false );
		WP_Mock::userFunction( 'get_transient' )
			->with( AutoVerify::TRANSIENT )
			->times( $persistent ? 0 : 1 )
			->andReturn( [ '/array-form' => [ $form ] ] );
		FunctionMocker::replace(
			'\\HCaptcha\\Helpers\\Request::filter_input',
			static function ( int $type, string $var_name ) use ( $post ) {
				return $post[ $var_name ] ?? ( HCaptcha::HCAPTCHA_WIDGET_ID === $var_name ? 'array-widget-id' : '' );
			}
		);

		self::assertSame(
			$matches ? $form : [],
			$this->call_private( new AutoVerify(), 'get_registered_form', [ '/array-form' ] )
		);
	}

	/**
	 * Array field structures as parsed by PHP from an HTTP submission.
	 *
	 * @return array
	 */
	public function dp_test_get_registered_form_with_array_inputs(): array {
		$cases = [
			'contact fields'          => [ [ 'contact[name]', 'contact[email]' ], 'contact[name]=User&contact[email]=user@example.com', true ],
			'empty values'            => [ [ 'contact[name]', 'contact[email]' ], 'contact[name]=&contact[email]=', true ],
			'missing sibling'         => [ [ 'contact[name]', 'contact[email]' ], 'contact[name]=User', false ],
			'missing parent'          => [ [ 'contact[email]' ], 'other[email]=user@example.com', false ],
			'scalar parent'           => [ [ 'contact[email]' ], 'contact=user@example.com', false ],
			'deep field'              => [ [ 'contact[address][city]' ], 'contact[address][city]=Riga', true ],
			'missing deep field'      => [ [ 'contact[address][city]' ], 'contact[address][country]=Latvia', false ],
			'indexed field'           => [ [ 'contacts[2][email]' ], 'contacts[2][email]=user@example.com', true ],
			'wrong index'             => [ [ 'contacts[2][email]' ], 'contacts[0][email]=user@example.com', false ],
			'list'                    => [ [ 'emails[]' ], 'emails[]=user@example.com', true ],
			'nonzero list index'      => [ [ 'emails[]' ], 'emails[3]=user@example.com', true ],
			'scalar list'             => [ [ 'emails[]' ], 'emails=user@example.com', false ],
			'nested list'             => [ [ 'contact[emails][]' ], 'contact[emails][]=user@example.com', true ],
			'field inside list'       => [ [ 'contacts[][email]' ], 'contacts[2][name]=User&contacts[3][email]=user@example.com', true ],
			'missing field in list'   => [ [ 'contacts[][email]' ], 'contacts[2][name]=User', false ],
			'multidimensional list'   => [ [ 'contacts[][emails][]' ], 'contacts[2][emails][3]=user@example.com', true ],
			'mixed field names'       => [ [ 'subject', 'contact[email]' ], 'subject=Hello&contact[email]=user@example.com', true ],
			'normalized root'         => [ [ 'contact.details[email]' ], 'contact.details[email]=user@example.com', true ],
			'literal plus and amp'    => [ [ 'contact+details[email&name]' ], 'contact%2Bdetails[email%26name]=User', true ],
			'wrong widget identity'   => [ [ 'contact[email]' ], 'contact[email]=user@example.com&hcaptcha-widget-id=other-widget-id', false ],
			'missing widget identity' => [ [ 'contact[email]' ], 'contact[email]=user@example.com&hcaptcha-widget-id=', false ],
		];
		$data  = [];

		foreach ( [ false, true ] as $persistent ) {
			foreach ( $cases as $name => $case ) {
				$data[ $name . ( $persistent ? ' persistent' : ' legacy' ) ] = array_merge( $case, [ $persistent ] );
			}
		}

		return $data;
	}

	/**
	 * Get test request URI.
	 *
	 * @return string
	 */
	private function get_test_request_uri(): string {
		return '/hcaptcha-arbitrary-form/';
	}

	/**
	 * Get test nonce.
	 *
	 * @return string
	 */
	private function get_test_nonce(): string {
		return '5e9f1e63ed';
	}

	/**
	 * Get test content.
	 *
	 * @return string
	 */
	private function get_test_content(): string {
		return '
' . $this->get_test_form() . '

<form role="search" method="get" action="http://test.test/"
	  class="wp-block-search__button-outside wp-block-search__text-button wp-block-search">
	<label for="wp-block-search__input-1" class="wp-block-search__label">Search</label>
	<div class="wp-block-search__inside-wrapper">
		<input type="search" id="wp-block-search__input-1"
			   class="wp-block-search__input" name="s" value="" placeholder=""
			   required/>
		<button type="submit" class="wp-block-search__button ">Search</button>
	</div>
</form>
';
	}

	/**
	 * Get a test form.
	 *
	 * @return string
	 */
	private function get_test_form(): string {
		$request_uri = $this->get_test_request_uri();
		$nonce       = $this->get_test_nonce();

		return '<form method="post">
	<input type="text" name="test_input">
	<input type="checkbox" name="optional_checkbox">
	<input type="text" name="hcap_hp_random">
	<input type="text" name="disabled_input" disabled>
	<input type="submit" value="Send">
	<input
				type="hidden"
				class="hcaptcha-widget-id"
				name="hcaptcha-widget-id"
				value="' . self::WIDGET_ID_VALUE . '">
	<div
			class="h-captcha"
			data-sitekey="some key"
			data-theme="light"
			data-size="normal"
			data-auto="true">
	</div>
	<input type="hidden" id="hcaptcha_nonce" name="hcaptcha_nonce" value="' . $nonce . '"/>
	<input type="hidden" name="_wp_http_referer" value="' . $request_uri . '"/>
</form>';
	}

	/**
	 * Call a private AutoVerify method.
	 *
	 * @param AutoVerify $subject Subject.
	 * @param string     $name    Method name.
	 * @param array      $args    Arguments.
	 *
	 * @return mixed
	 * @throws ReflectionException Reflection exception.
	 */
	private function call_private( AutoVerify $subject, string $name, array $args = [] ) {
		return $this->set_method_accessibility( $subject, $name )->invokeArgs( $subject, $args );
	}

	/**
	 * Test deleting persistent registrations and the transient.
	 */
	public function test_delete_all(): void {
		global $wpdb;

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$wpdb          = Mockery::mock( 'wpdb' );
		$wpdb->options = 'wp_options';
		$wpdb->shouldReceive( 'esc_like' )
			->once()
			->with( 'hcaptcha_auto_verify_form_' )
			->andReturn( 'escaped-prefix' );
		$wpdb->shouldReceive( 'prepare' )
			->once()
			->with( 'SELECT option_name FROM wp_options WHERE option_name LIKE %s', 'escaped-prefix%' )
			->andReturn( 'prepared-query' );
		$wpdb->shouldReceive( 'get_col' )
			->once()
			->with( 'prepared-query' )
			->andReturn( [ 'first-option', 'second-option' ] );
		WP_Mock::userFunction( 'delete_option' )->with( 'first-option' )->once();
		WP_Mock::userFunction( 'delete_option' )->with( 'second-option' )->once();
		WP_Mock::userFunction( 'delete_transient' )->with( AutoVerify::TRANSIENT )->once();

		AutoVerify::delete_all();
	}

	/**
	 * Mock WordPress URL handling for canonical path tests.
	 */
	private function mock_url_helpers(): void {
		WP_Mock::userFunction( 'wp_parse_url' )
			->andReturnUsing(
				static function ( $url, $component = -1 ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
					return parse_url( $url, $component );
				}
			);
		WP_Mock::userFunction( 'untrailingslashit' )
			->andReturnUsing(
				static function ( $path ) {
					return rtrim( $path, '/' );
				}
			);
	}

	/**
	 * Find a registered form through the canonical page permalink.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_registered_form_uses_canonical_path(): void {
		$_SERVER['REQUEST_URI'] = '/raw-path/';
		$_GET['pagename']       = 'page-slug';
		$this->mock_url_helpers();
		WP_Mock::passthruFunction( 'wp_unslash' );
		FunctionMocker::replace( '\HCaptcha\Helpers\Request::current_url', 'https://test.test/raw-path/' );
		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::filter_input',
			static function ( $type ) {
				return INPUT_POST === $type ? 'widget-id' : '';
			}
		);
		$query = Mockery::mock( 'overload:WP_Query' );
		$query->shouldReceive( 'get_queried_object_id' )->once()->andReturn( 123 );
		WP_Mock::userFunction( 'get_permalink' )->with( 123 )->once()->andReturn( 'https://test.test/canonical/' );
		WP_Mock::userFunction( 'home_url' )->with( '/' )->andReturn( 'https://test.test/' );

		$form = [
			'args'      => [ 'auto' => true ],
			'inputs'    => [],
			'widget_id' => 'widget-id',
		];

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = 'widget-id';
		WP_Mock::userFunction( 'get_option' )
			->with( 'hcaptcha_auto_verify_form_' . hash( 'sha256', '/raw-path' ), false )
			->once()
			->andReturn( false );
		WP_Mock::userFunction( 'get_option' )
			->with( 'hcaptcha_auto_verify_form_' . hash( 'sha256', '/canonical' ), false )
			->once()
			->andReturn( [ $form ] );
		WP_Mock::userFunction( 'get_transient' )->with( AutoVerify::TRANSIENT )->once()->andReturn( false );

		self::assertSame( $form, $this->call_private( new AutoVerify(), 'get_registered_form_for_request' ) );
	}

	/**
	 * Ignore a canonical page with an invalid permalink.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_canonical_path_rejects_non_string_permalink(): void {
		$this->mock_url_helpers();
		FunctionMocker::replace( '\HCaptcha\Helpers\Request::filter_input', '' );
		FunctionMocker::replace( '\HCaptcha\Helpers\Request::current_url', 'https://test.test/page/' );
		WP_Mock::userFunction( 'url_to_postid' )->with( 'https://test.test/page/' )->once()->andReturn( 123 );
		WP_Mock::userFunction( 'get_permalink' )->with( 123 )->once()->andReturn( false );

		self::assertSame( [], $this->call_private( new AutoVerify(), 'get_canonical_request_keys' ) );
	}

	/**
	 * Reject an empty registered form with the bad-signature error.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_verify_submission_rejects_empty_registration(): void {
		WP_Mock::userFunction( 'hcap_get_error_messages' )
			->once()
			->andReturn( [ 'bad-signature' => 'Bad signature' ] );
		FunctionMocker::replace(
			'\HCaptcha\Helpers\API::filtered_result',
			static function ( $message, $codes ) {
				self::assertSame( 'Bad signature', $message );
				self::assertSame( [ 'bad-signature' ], $codes );

				return 'Rejected';
			}
		);

		self::assertSame( 'Rejected', $this->call_private( new AutoVerify(), 'verify_submission', [ [] ] ) );
	}

	/**
	 * Normalize a protocol-relative URL as a path.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_get_path_normalizes_protocol_relative_url(): void {
		$this->mock_url_helpers();

		self::assertSame( '/example', $this->call_private( new AutoVerify(), 'get_path', [ '//example/' ] ) );
	}

	/**
	 * Handle forms without input fields and inputs without a type or name.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_visible_input_names_with_missing_attributes(): void {
		$subject = new AutoVerify();

		self::assertSame( [], $this->call_private( $subject, 'get_visible_input_names', [ '<form></form>' ] ) );
		self::assertSame(
			[ 'email' ],
			$this->call_private( $subject, 'get_visible_input_names', [ '<input name="email"><input type="text">' ] )
		);
	}

	/**
	 * Collect the names of all form fields as PHP receives them.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_field_names(): void {
		$subject = new AutoVerify();
		$form    = '
<form name="contact" method="post">
<input type="hidden" name="_wpnonce" value="1">
<input type="hidden" name="_wp_http_referer" value="/">
<input type="hidden" name="my_nonce" value="2">
<input type="hidden" name="hcaptcha-widget-id" value="3">
<input type="text" name="hcap_hp_test">
<input type="email" name="user.email" data-name="ignored" required>
<input type="text"name="form[name]">
<input type="text" name="form[phone]">
<select name = topic><option>1</option></select>
<textarea NAME=\'a &amp; b\'></textarea>
<input type="text" name="">
<my-field name="custom"></my-field>
</form>';

		self::assertSame(
			[ 'user_email', 'form', 'topic', 'a_&_b', 'custom' ],
			$this->call_private( $subject, 'get_field_names', [ $form, 'my_nonce' ] )
		);
		self::assertSame( [], $this->call_private( $subject, 'get_field_names', [ '<form name="like"><button>Like</button></form>', '' ] ) );
	}

	/**
	 * Keep registrations that do not match the current source.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_remove_form_registration_preserves_other_source(): void {
		$subject          = new AutoVerify();
		$registered_forms = [ '/form' => [ [ 'source' => 'post:1' ] ] ];
		$action_forms     = $registered_forms['/form'];
		$method           = $this->set_method_accessibility( $subject, 'remove_form_registration' );

		$method->invokeArgs( $subject, [ &$registered_forms, [ 'source' => 'post:2' ], '/form', $action_forms, 0 ] );

		self::assertSame( [ '/form' => [ [ 'source' => 'post:1' ] ] ], $registered_forms );
	}

	/**
	 * Persist remaining registrations after one is removed.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_remove_form_registration_updates_remaining_forms(): void {
		$subject          = new AutoVerify();
		$registered_forms = [ '/form' => [ [ 'source' => 'post:1' ], [ 'source' => 'post:2' ] ] ];
		$action_forms     = $registered_forms['/form'];
		$option_name      = 'hcaptcha_auto_verify_form_' . hash( 'sha256', '/form' );
		$updates          = 0;
		WP_Mock::userFunction( 'update_option' )
			->with( $option_name, [ [ 'source' => 'post:2' ] ], false )
			->once()
			->andReturnUsing(
				static function () use ( &$updates ): void {
					++$updates;
				}
			);

		$method = $this->set_method_accessibility( $subject, 'remove_form_registration' );
		$method->invokeArgs( $subject, [ &$registered_forms, [ 'source' => 'post:1' ], '/form', $action_forms, 0 ] );

		self::assertSame( [ '/form' => [ [ 'source' => 'post:2' ] ] ], $registered_forms );
		self::assertSame( 1, $updates );
	}

	/**
	 * Prefer the query-qualified registration over the plain path.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_registered_form_uses_query_key(): void {
		$_SERVER['REQUEST_URI'] = '/?p=123';
		$this->mock_url_helpers();
		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::userFunction( 'home_url' )->with( '/' )->andReturn( 'https://test.test/' );

		$query = Mockery::mock( 'overload:WP_Query' );
		$query->shouldReceive( 'get_queried_object_id' )->once()->andReturn( 123 );

		$form                                  = [
			'args'      => [ 'auto' => true ],
			'inputs'    => [],
			'widget_id' => 'query-widget',
		];
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = 'query-widget';
		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::filter_input',
			static function ( $type, $name ) {
				return INPUT_POST === $type && HCaptcha::HCAPTCHA_WIDGET_ID === $name ? 'query-widget' : '';
			}
		);
		WP_Mock::userFunction( 'get_option' )
			->with( 'hcaptcha_auto_verify_form_' . hash( 'sha256', 'post:123:/' ), false )
			->once()
			->andReturn( [ $form ] );

		self::assertSame( $form, $this->call_private( new AutoVerify(), 'get_registered_form_for_request' ) );
	}

	/**
	 * Skip a canonical key that duplicates the request path.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_registered_form_skips_duplicate_canonical_key(): void {
		$_SERVER['REQUEST_URI'] = '/';
		$_GET                   = [];
		$this->mock_url_helpers();
		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::passthruFunction( 'wp_hash' );
		WP_Mock::userFunction( 'home_url' )->with( '/' )->andReturn( 'https://test.test/' );
		WP_Mock::userFunction( 'url_to_postid' )->with( 'https://test.test/' )->once()->andReturn( 1 );
		WP_Mock::userFunction( 'get_permalink' )->with( 1 )->once()->andReturn( 'https://test.test/' );
		FunctionMocker::replace( '\\HCaptcha\\Helpers\\Request::filter_input', '' );
		FunctionMocker::replace( '\\HCaptcha\\Helpers\\Request::current_url', 'https://test.test/' );

		foreach ( [ '/', 'post:1:/', 'post:1:/index.php' ] as $path ) {
			WP_Mock::userFunction( 'get_option' )
				->with( 'hcaptcha_auto_verify_form_' . hash( 'sha256', $path ), false )
				->once()
				->andReturn( false );
		}
		WP_Mock::userFunction( 'get_transient' )->with( AutoVerify::TRANSIENT )->once()->andReturn( false );

		self::assertNull( $this->call_private( new AutoVerify(), 'get_registered_form_for_request' ) );
	}

	/**
	 * Decode HTML action references using browser-compatible rules.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_decode_action_attribute_references(): void {
		$subject = new AutoVerify();
		$cases   = [
			'&#65;'      => 'A',
			'&#xA9;'     => '©',
			'&#128;'     => '€',
			'&#x1F600;'  => '😀',
			'&#0;'       => "\xef\xbf\xbd",
			'&#x110000;' => "\xef\xbf\xbd",
			'&#xD800;'   => "\xef\xbf\xbd",
			'&amp'       => '&',
			'&bogus'     => '&bogus',
		];

		foreach ( $cases as $reference => $expected ) {
			self::assertSame( $expected, $this->call_private( $subject, 'decode_action_attribute', [ $reference ] ) );
		}
	}

	/**
	 * Resolve pathless, relative and absolute form actions.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_resolve_form_action_paths(): void {
		$_SERVER['REQUEST_URI'] = '/directory/current?old=1';
		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing(
			static function ( $url, $component = -1 ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
				return parse_url( $url, $component );
			}
		);

		$subject = new AutoVerify();
		self::assertSame( '/directory/current', $this->call_private( $subject, 'resolve_form_action', [ '' ] ) );
		self::assertSame( '/directory/next', $this->call_private( $subject, 'resolve_form_action', [ 'next' ] ) );
		self::assertSame( '/', $this->call_private( $subject, 'resolve_form_action', [ 'https://other.test' ] ) );
	}

	/**
	 * Retire migrated actions while retaining unrelated legacy registrations.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_update_form_registrations_retires_legacy_transient(): void {
		$action      = '/form';
		$option_name = 'hcaptcha_auto_verify_form_' . hash( 'sha256', $action );
		$form_data   = [
			'action' => $action,
			'inputs' => [],
			'args'   => [ 'auto' => true ],
		];
		$stored_form = [
			'inputs' => [],
			'args'   => [ 'auto' => true ],
		];

		WP_Mock::userFunction( 'wp_parse_args' )->andReturnUsing(
			static function ( $args, $defaults ) {
				return array_merge( $defaults, $args );
			}
		);
		WP_Mock::userFunction( 'get_transient' )->with( AutoVerify::TRANSIENT )->twice()->andReturn(
			[
				$action  => [],
				'/other' => [],
			],
			[ $action => [] ]
		);
		WP_Mock::userFunction( 'get_option' )->with( $option_name, false )->twice()->andReturn( false );
		WP_Mock::userFunction( 'update_option' )->with( $option_name, [ $stored_form ], false )->twice();
		WP_Mock::userFunction( 'set_transient' )
			->with( AutoVerify::TRANSIENT, [ '/other' => [] ], 86400 )
			->once();
		WP_Mock::userFunction( 'delete_transient' )->with( AutoVerify::TRANSIENT )->once();
		FunctionMocker::replace( 'constant', 86400 );

		$subject = new AutoVerify();
		$method  = $this->set_method_accessibility( $subject, 'update_form_registrations' );
		$method->invoke( $subject, [ $form_data ] );
		$method->invoke( $subject, [ $form_data ] );
	}

	/**
	 * Replace an existing registration with the same source and widget ID.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_update_form_registrations_replaces_existing_form(): void {
		$action                        = '/form';
		$option_name                   = 'hcaptcha_auto_verify_form_' . hash( 'sha256', $action );
		$stored_form                   = [
			'inputs'    => [ 'email' ],
			'widget_id' => 'widget-id',
			'source'    => 'post:1',
			'args'      => [ 'auto' => true ],
		];
		$new_form                      = $stored_form;
		$new_form['args']['mandatory'] = true;

		WP_Mock::userFunction( 'wp_parse_args' )->andReturnUsing(
			static function ( $args, $defaults ) {
				return array_merge( $defaults, $args );
			}
		);
		WP_Mock::userFunction( 'get_transient' )->with( AutoVerify::TRANSIENT )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_option' )->with( $option_name, false )->once()->andReturn( [ $stored_form ] );
		WP_Mock::userFunction( 'update_option' )->with( $option_name, [ $new_form ], false )->once();

		$subject = new AutoVerify();
		$method  = $this->set_method_accessibility( $subject, 'update_form_registrations' );
		$method->invoke( $subject, [ [ 'action' => $action ] + $new_form ] );
	}

	/**
	 * Persist the remaining form when one source disables auto verification.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_update_form_registrations_removes_one_existing_form(): void {
		$action      = '/form';
		$option_name = 'hcaptcha_auto_verify_form_' . hash( 'sha256', $action );
		$stored_form = [
			'inputs'    => [ 'email' ],
			'widget_id' => 'widget-id',
			'source'    => 'post:1',
			'args'      => [ 'auto' => true ],
		];
		$other_form  = [
			'inputs'    => [ 'name' ],
			'widget_id' => 'other-widget',
			'source'    => 'post:2',
			'args'      => [ 'auto' => true ],
		];

		WP_Mock::userFunction( 'wp_parse_args' )->andReturnUsing(
			static function ( $args, $defaults ) {
				return array_merge( $defaults, $args );
			}
		);
		WP_Mock::userFunction( 'get_transient' )->with( AutoVerify::TRANSIENT )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_option' )->with( $option_name, false )->once()->andReturn( [ $stored_form, $other_form ] );
		WP_Mock::userFunction( 'update_option' )->with( $option_name, [ $other_form ], false )->once();

		$subject = new AutoVerify();
		$method  = $this->set_method_accessibility( $subject, 'update_form_registrations' );
		$method->invoke(
			$subject,
			[
				[
					'action'    => $action,
					'inputs'    => [ 'email' ],
					'widget_id' => 'widget-id',
					'source'    => 'post:1',
				],
			]
		);
	}
}
