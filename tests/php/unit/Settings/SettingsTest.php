<?php
/**
 * SettingsTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedMethodInspection */
/** @noinspection PhpUndefinedClassInspection */
/** @noinspection PhpUndefinedNamespaceInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

// phpcs:disable WordPress.WP.AlternativeFunctions.json_encode_json_encode

namespace HCaptcha\Tests\Unit\Settings;

use HCaptcha\Settings\General;
use HCaptcha\Settings\Integrations;
use HCaptcha\Settings\Settings;
use HCaptcha\Tests\Unit\Stubs\Settings\GeneralStub;
use HCaptcha\Tests\Unit\Stubs\Settings\IntegrationsStub;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use Mockery;
use ReflectionClass;
use ReflectionException;
use WP_Mock;

/**
 * Class SettingsTest
 *
 * @group settings
 * @group settings-main
 */
class SettingsTest extends HCaptchaTestCase {
	/**
	 * Test constructor.
	 *
	 * @param array|null $menu_groups Menu pages classes.
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 * @dataProvider dp_test_constructor
	 * @noinspection PhpMissingParamTypeInspection
	 */
	public function test_constructor( $menu_groups ): void {
		$class_name = Settings::class;

		$subject = Mockery::mock( $class_name )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'init' )->once();
		WP_Mock::expectActionAdded( 'switch_blog', [ $subject, 'refresh_settings' ], 1, 0 );

		$constructor = ( new ReflectionClass( $class_name ) )->getConstructor();

		self::assertNotNull( $constructor );

		if ( null === $menu_groups ) {
			$menu_groups = [];

			$constructor->invoke( $subject );
		} else {
			$constructor->invoke( $subject, $menu_groups );
		}

		self::assertSame( $menu_groups, $this->get_protected_property( $subject, 'menu_groups' ) );
	}

	/**
	 * Data provider for test_constructor
	 *
	 * @return array
	 */
	public function dp_test_constructor(): array {
		return [
			[ null ],
			[ [] ],
			[ [ General::class, Integrations::class ] ],
		];
	}

	/**
	 * Test init().
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_init(): void {
		$subject = Mockery::mock( Settings::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$method = 'init';

		$menu_groups = [
			'hCaptcha' => [
				'classes' => [ GeneralStub::class, IntegrationsStub::class ],
			],
		];

		$this->set_protected_property( $subject, 'menu_groups', $menu_groups );

		$subject->$method();

		foreach ( $this->get_protected_property( $subject, 'tabs' ) as $key => $tab ) {
			self::assertInstanceOf( $menu_groups['hCaptcha']['classes'][ $key ], $tab );
		}
	}

	/**
	 * Test get_tabs().
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_get_tabs(): void {
		$general      = Mockery::mock( General::class )->makePartial();
		$integrations = Mockery::mock( Integrations::class )->makePartial();

		$subject = Mockery::mock( Settings::class )->makePartial();

		$tabs = [ $general, $integrations ];
		$this->set_protected_property( $subject, 'tabs', $tabs );

		self::assertSame( $tabs, $subject->get_tabs() );
	}

	/**
	 * Test get_tab().
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_get_tab(): void {
		$general      = Mockery::mock( General::class )->makePartial();
		$integrations = Mockery::mock( Integrations::class )->makePartial();

		$subject = Mockery::mock( Settings::class )->makePartial();

		self::assertNull( $subject->get_tab( Integrations::class ) );

		$tabs = [ $general, $integrations ];
		$this->set_protected_property( $subject, 'tabs', $tabs );

		self::assertSame( $integrations, $subject->get_tab( Integrations::class ) );
	}

	/**
	 * Test tab_url().
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_tab_url(): void {
		$tab_url      = 'https://test.test/wp-admin/options-general.php?page=hcaptcha&tab=integrations';
		$general      = Mockery::mock( General::class )->makePartial();
		$integrations = Mockery::mock( Integrations::class )->makePartial();

		$integrations->shouldReceive( 'tab_url' )->with( $integrations )->andReturn( $tab_url );

		$subject = Mockery::mock( Settings::class )->makePartial();

		// No tabs set — should return empty string.
		self::assertSame( '', $subject->tab_url( Integrations::class ) );

		$tabs = [ $general, $integrations ];
		$this->set_protected_property( $subject, 'tabs', $tabs );

		// Tab found — should return its URL.
		self::assertSame( $tab_url, $subject->tab_url( Integrations::class ) );

		// Non-existent tab — should return empty string.
		self::assertSame( '', $subject->tab_url( 'NonExistentClass' ) );
	}

	/**
	 * Test get_active_tab_name().
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_get_active_tab_name(): void {
		$general_tab_name = General::class;
		$general          = Mockery::mock( $general_tab_name )->makePartial();
		$integrations     = Mockery::mock( Integrations::class )->makePartial();

		$general->shouldReceive( 'get_active_tab' )->andReturn( $general );
		$general->shouldReceive( 'tab_name' )->andReturn( $general_tab_name );
		$subject = Mockery::mock( Settings::class )->makePartial();

		$tabs = [ $general, $integrations ];
		$this->set_protected_property( $subject, 'tabs', $tabs );

		self::assertSame( $general_tab_name, $subject->get_active_tab_name() );
	}

	/**
	 * Test get_plugin_name().
	 */
	public function test_get_plugin_name(): void {
		$subject = Mockery::mock( Settings::class )->makePartial();

		self::assertSame( 'hCaptcha for WP', $subject->get_plugin_name() );
	}

	/**
	 * Test get_tabs_names().
	 *
	 * @return void
	 */
	public function test_is_pro(): void {
		$license = 'free';

		$subject = Mockery::mock( Settings::class )->makePartial();
		$subject->shouldReceive( 'get_license' )
			->with()->andReturnUsing(
				static function () use ( &$license ) {
					return $license;
				}
			);

		self::assertFalse( $subject->is_pro() );

		$license = 'pro';

		self::assertTrue( $subject->is_pro() );

		$license = 'enterprise';

		self::assertTrue( $subject->is_pro() );
	}

	/**
	 * Test is_pro_or_general().
	 *
	 * @param bool $is_pro     Is pro.
	 * @param bool $is_general Is general.
	 * @param bool $is_admin   Is admin.
	 * @param bool $expected   Expected.
	 *
	 * @return void
	 * @dataProvider dp_test_is_pro_or_general
	 */
	public function test_is_pro_or_general( bool $is_pro, bool $is_general, bool $is_admin, bool $expected ): void {
		$active_tab_name = $is_general ? 'General' : 'some';

		$subject = Mockery::mock( Settings::class )->makePartial();
		$subject->shouldReceive( 'is_pro' )->andReturn( $is_pro );
		$subject->shouldReceive( 'get_active_tab_name' )->andReturn( $active_tab_name );

		WP_Mock::userFunction( 'is_admin' )->andReturn( $is_admin );

		self::assertSame( $subject->is_pro_or_general(), $expected );
	}

	/**
	 * Data provider for test_is_pro_or_general().
	 *
	 * @return array
	 */
	public function dp_test_is_pro_or_general(): array {
		return [
			[ true, true, true, true ],
			[ true, true, false, true ],
			[ true, false, true, true ],
			[ true, false, false, true ],
			[ false, true, true, true ],
			[ false, true, false, false ],
			[ false, false, true, false ],
			[ false, false, false, false ],
		];
	}

	/**
	 * Test get_config_params().
	 *
	 * @param mixed $config_params Config params.
	 * @param array $expected      Expected.
	 *
	 * @return void
	 * @dataProvider dp_test_get_config_params
	 */
	public function test_get_config_params( $config_params, array $expected ): void {
		$subject = Mockery::mock( Settings::class )->makePartial();
		$subject->shouldReceive( 'get' )->with( 'config_params' )->andReturn( $config_params );

		self::assertSame( $expected, $subject->get_config_params() );
	}

	/**
	 * Widget config keeps empty objects and numeric property names on a JSON round trip.
	 */
	public function test_widget_config_params(): void {
		$json    = '{"component":{},"other":{"0":"a","1":"b"},"items":[]}';
		$subject = Mockery::mock( Settings::class )->makePartial();
		$subject->shouldReceive( 'get' )->with( 'config_params' )->andReturn( $json, 'invalid', 'true' );

		self::assertSame( $json, json_encode( $subject->get_widget_config_params() ) );
		self::assertSame( [], $subject->get_widget_config_params() );
		self::assertSame( [], $subject->get_widget_config_params() );
	}

	/**
	 * Data provider for test_get_config_params().
	 *
	 * @return array
	 */
	public function dp_test_get_config_params(): array {
		return [
			[ '', [] ],
			[ 'some string', [] ],
			[ '{"some":"object"}', [ 'some' => 'object' ] ],
		];
	}

	/**
	 * Test get_custom_theme_background().
	 *
	 * @return void
	 * @noinspection JSDeprecatedSymbols
	 * @noinspection PhpArrayIndexImmediatelyRewrittenInspection
	 */
	public function test_get_custom_theme_background(): void {
		$custom_themes     = true;
		$is_pro_or_general = true;
		$live              = false;
		$config_params     = [];

		$subject = Mockery::mock( Settings::class )->makePartial();

		$subject->shouldReceive( 'is_on' )->with( 'custom_themes' )->andReturnUsing(
			static function () use ( &$custom_themes ) {
				return $custom_themes;
			}
		);
		$subject->shouldReceive( 'is_pro_or_general' )->with()->andReturnUsing(
			static function () use ( &$is_pro_or_general ) {
				return $is_pro_or_general;
			}
		);
		$subject->shouldReceive( 'get_mode' )->with()->andReturnUsing(
			static function () use ( &$live ) {
				return $live ? General::MODE_LIVE : General::MODE_TEST_PUBLISHER;
			}
		);
		$subject->shouldReceive( 'get_config_params' )->with()->andReturnUsing(
			static function () use ( &$config_params ) {
				return $config_params;
			}
		);

		self::assertSame( '', $subject->get_custom_theme_background() );

		$live = true;

		self::assertSame( '', $subject->get_custom_theme_background() );

		$bg            = 'some background';
		$config_params = [
			'theme' => [
				'component' => [
					'checkbox' => [
						'main' => [
							'fill' => $bg,
						],
					],
				],
			],
		];

		self::assertSame( $bg, $subject->get_custom_theme_background() );

		$config_params['theme']['component']['checkbox']['main']['fill'] =
			'red}</style><script>alert(document.domain)</script><style>a{color:red';

		self::assertSame( '', $subject->get_custom_theme_background() );

		$config_params['theme']['component']['checkbox']['main']['fill'] = [ '#fff' ];

		self::assertSame( '', $subject->get_custom_theme_background() );
	}

	/**
	 * Test get_custom_theme_color().
	 *
	 * @return void
	 * @noinspection PhpArrayIndexImmediatelyRewrittenInspection
	 * @noinspection JSDeprecatedSymbols
	 */
	public function test_get_custom_theme_color(): void {
		$config_params = [
			'theme' => [
				'palette' => [
					'text' => [
						'body' => '#123456',
					],
				],
			],
		];

		$subject = Mockery::mock( Settings::class )->makePartial();

		$subject->shouldReceive( 'is_on' )->with( 'custom_themes' )->andReturn( true );
		$subject->shouldReceive( 'is_pro_or_general' )->with()->andReturn( true );
		$subject->shouldReceive( 'get_mode' )->with()->andReturn( General::MODE_LIVE );
		$subject->shouldReceive( 'get_config_params' )->with()->andReturnUsing(
			static function () use ( &$config_params ) {
				return $config_params;
			}
		);

		self::assertSame( '#123456', $subject->get_custom_theme_color() );

		$config_params['theme']['palette']['text']['body'] =
			'red}</style><script>alert(document.domain)</script><style>a{color:red';

		self::assertSame( '', $subject->get_custom_theme_color() );

		$config_params['theme']['palette']['text']['body'] = [ '#fff' ];

		self::assertSame( '', $subject->get_custom_theme_color() );

		unset( $config_params['theme']['palette']['text']['body'] );

		self::assertSame( '', $subject->get_custom_theme_color() );
	}

	/**
	 * Test get_raw_settings().
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_get_raw_settings(): void {
		$raw_settings = [ 'some key' => 'some value' ];
		$general      = Mockery::mock( General::class )->makePartial();
		$subject      = Mockery::mock( Settings::class )->makePartial();

		self::assertNull( $subject->get_raw_settings() );

		$general->shouldReceive( 'get_raw_settings' )->with()->once()->andReturn( $raw_settings );
		$this->set_protected_property( $subject, 'tabs', [ $general ] );

		self::assertSame( $raw_settings, $subject->get_raw_settings() );
	}

	/**
	 * Test update().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_update(): void {
		$key     = 'some key';
		$value   = 'some value';
		$general = Mockery::mock( General::class )->makePartial();
		$subject = Mockery::mock( Settings::class )->makePartial();

		$subject->shouldReceive( 'set' )->with( $key, $value )->andReturn( false, true, true );

		self::assertFalse( $subject->update( $key, $value ) );
		self::assertFalse( $subject->update( $key, $value ) );

		$general->shouldReceive( 'update_option' )->with( $key, $value )->once();
		$this->set_protected_property( $subject, 'tabs', [ $general ] );

		self::assertTrue( $subject->update( $key, $value ) );
	}
	/**
	 * Test get().
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_get(): void {
		$general_key        = 'some general key';
		$general_value      = 'some general value';
		$integrations_key   = 'some integrations key';
		$integrations_value = 'some integrations value';

		$general = Mockery::mock( General::class )->makePartial();
		$general->shouldReceive( 'get' )->andReturnUsing(
			function ( $key, $empty_value ) use ( $general_key, &$general_value ) {
				if ( $key === $general_key ) {
					return $general_value;
				}

				if ( ! is_null( $empty_value ) ) {
					return $empty_value;
				}

				return '';
			}
		);

		$integrations = Mockery::mock( Integrations::class )->makePartial();
		$integrations->shouldReceive( 'get' )->andReturnUsing(
			function ( $key, $empty_value ) use ( $integrations_key, $integrations_value ) {
				if ( $key === $integrations_key ) {
					return $integrations_value;
				}

				if ( ! is_null( $empty_value ) ) {
					return $empty_value;
				}

				return '';
			}
		);

		$general->shouldReceive( 'get_tabs' )->andReturn( [ $integrations ] );
		$integrations->shouldReceive( 'get_tabs' )->andReturn( null );

		$menu_groups = [
			'hCaptcha' => [ General::class, Integrations::class ],
		];

		$subject = Mockery::mock( Settings::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$tabs = [ $general, $integrations ];
		$this->set_protected_property( $subject, 'tabs', $tabs );
		$this->set_protected_property( $subject, 'menu_groups', $menu_groups );

		self::assertSame( $general_value, $subject->get( $general_key ) );
		self::assertSame( $integrations_value, $subject->get( $integrations_key ) );
		self::assertSame( '', $subject->get( 'non-existent key' ) );

		$empty_value = 'empty value';
		self::assertSame( $empty_value, $subject->get( 'non-existent key', $empty_value ) );

		$general_value = '';
		$empty_value   = '';
		self::assertSame( $empty_value, $subject->get( $general_key, $empty_value ) );
	}

	/**
	 * Every tab may have cached the previous value.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_clear_shared_setting(): void {
		$general      = Mockery::mock( General::class )->makePartial();
		$integrations = Mockery::mock( Integrations::class )->makePartial();
		$subject      = Mockery::mock( Settings::class )->makePartial();

		foreach ( [ $general, $integrations ] as $tab ) {
			$this->set_protected_property( $tab, 'settings', [ 'language' => 'de' ] );
		}

		$this->set_protected_property( $subject, 'tabs', [ $general, $integrations ] );
		$general->shouldReceive( 'update_option' )->with( 'language', '' )->once();

		self::assertTrue( $subject->update( 'language', '' ) );
		self::assertSame( '', $subject->get( 'language' ) );
	}

	/**
	 * Test set().
	 *
	 * @throws ReflectionException ReflectionException.
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function test_set(): void {
		$general_key      = 'some general key';
		$integrations_key = 'some integrations key';

		$general = Mockery::mock( General::class )->makePartial();
		$general->shouldReceive( 'set' )->andReturnUsing(
			function ( $key, $value ) use ( $general_key ) {
				return $key === $general_key;
			}
		);

		$integrations = Mockery::mock( Integrations::class )->makePartial();
		$integrations->shouldReceive( 'set' )->andReturnUsing(
			function ( $key, $value ) use ( $integrations_key ) {
				return $key === $integrations_key;
			}
		);

		$subject = Mockery::mock( Settings::class )->makePartial();

		self::assertFalse( $subject->set( $general_key, 'some value' ) );

		$this->set_protected_property( $subject, 'tabs', [ $general, $integrations ] );

		self::assertTrue( $subject->set( $general_key, 'some value' ) );
		self::assertFalse( $subject->set( 'unknown key', 'some value' ) );

		self::assertTrue( $subject->set( $integrations_key, 'some value' ) );
		self::assertFalse( $subject->set( 'unknown key', 'some value' ) );
	}

	/**
	 * Test is().
	 *
	 * @param string       $key      Option key.
	 * @param string|array $value    Option value.
	 * @param string       $compare  String to compare with value.
	 * @param bool         $expected Expected.
	 *
	 * @return void
	 * @dataProvider dp_test_is
	 */
	public function test_is( string $key, $value, string $compare, bool $expected ): void {
		$subject = Mockery::mock( Settings::class )->makePartial();
		$subject->shouldReceive( 'get' )->with( $key )->andReturn( $value );

		self::assertSame( $expected, $subject->is( $key, $compare ) );
	}

	/**
	 * Data provider for test_is().
	 *
	 * @return array[]
	 */
	public function dp_test_is(): array {
		return [
			[ 'some key', 'some value', 'some value', true ],
			[ 'some key', 'some value', 'not same value', false ],
			[ 'some key', [ 'some array value' ], 'some array value', true ],
			[ 'some key', [ 'some array value' ], 'not same array value', false ],
		];
	}

	/**
	 * Test is_on().
	 *
	 * @param string       $key   Key.
	 * @param string|array $value Value.
	 *
	 * @return void
	 * @dataProvider dp_test_is_on
	 */
	public function test_is_on( string $key, $value ): void {
		$subject = Mockery::mock( Settings::class )->makePartial();
		$subject->shouldReceive( 'get' )->with( $key )->andReturn( $value );

		if ( is_array( $value ) ) {
			$expected = [ 'on' ] === $value;
		} else {
			$expected = ! empty( $value );
		}

		self::assertSame( $expected, $subject->is_on( $key ) );
	}

	/**
	 * Data provider for test_is_on().
	 *
	 * @return array
	 */
	public function dp_test_is_on(): array {
		return [
			[ 'some key', '' ],
			[ 'some key', 'some value' ],
			[ 'some key', [] ],
			[ 'some key', [ 'some value' ] ],
		];
	}

	/**
	 * Test get keys().
	 *
	 * @param string $mode     Mode.
	 * @param array  $expected Expected.
	 *
	 * @return void
	 * @dataProvider dp_test_get_keys
	 */
	public function test_get_keys( string $mode, array $expected ): void {
		$subject = Mockery::mock( Settings::class )->makePartial();
		$subject->shouldReceive( 'get' )->with( 'mode' )->andReturn( $mode );

		if ( General::MODE_LIVE === $mode ) {
			$subject->shouldReceive( 'get' )->with( 'site_key' )->andReturn( $expected['site_key'] );
			$subject->shouldReceive( 'get' )->with( 'secret_key' )->andReturn( $expected['secret_key'] );
		}

		self::assertSame( $expected['site_key'], $subject->get_site_key() );
		self::assertSame( $expected['secret_key'], $subject->get_secret_key() );
	}

	/**
	 * Data provider for test_get_keys().
	 *
	 * @return array
	 */
	public function dp_test_get_keys(): array {
		// String concat is used for the PHP 5.6 compatibility.
		// phpcs:disable Generic.Strings.UnnecessaryStringConcat.Found
		return [
			[
				General::MODE_LIVE,
				[
					'site_key'   => 'some site key',
					'secret_key' => 'some secret key',
				],
			],
			[
				General::MODE_TEST_PUBLISHER,
				[
					'site_key'   => General::MODE_TEST_PUBLISHER_SITE_KEY,
					'secret_key' => General::MODE_TEST_SECRET_KEY,
				],
			],
			[
				General::MODE_TEST_ENTERPRISE_SAFE_END_USER,
				[
					'site_key'   => General::MODE_TEST_ENTERPRISE_SAFE_END_USER_SITE_KEY,
					'secret_key' => General::MODE_TEST_SECRET_KEY,
				],
			],
			[
				General::MODE_TEST_ENTERPRISE_BOT_DETECTED,
				[
					'site_key'   => General::MODE_TEST_ENTERPRISE_BOT_DETECTED_SITE_KEY,
					'secret_key' => General::MODE_TEST_SECRET_KEY,
				],
			],
			[
				'wrong mode',
				[
					'site_key'   => '',
					'secret_key' => '',
				],
			],
		];
		// phpcs:enable Generic.Strings.UnnecessaryStringConcat.Found
	}

	/**
	 * Test get_site_key().
	 */
	public function test_get_site_key(): void {
		$site_key   = 'some site key';
		$secret_key = 'some secret key';
		$subject    = Mockery::mock( Settings::class )->makePartial();

		$subject->shouldReceive( 'get' )->with( 'mode' )->andReturn( 'live' );
		$subject->shouldReceive( 'get' )->with( 'site_key' )->andReturn( $site_key );
		$subject->shouldReceive( 'get' )->with( 'secret_key' )->andReturn( $secret_key );

		WP_Mock::expectFilter( 'hcap_site_key', $site_key );

		self::assertSame( $site_key, $subject->get_site_key() );
	}

	/**
	 * Test get_secret_key().
	 */
	public function test_get_secret_key(): void {
		$site_key   = 'some site key';
		$secret_key = 'some secret key';
		$subject    = Mockery::mock( Settings::class )->makePartial();

		$subject->shouldReceive( 'get' )->with( 'mode' )->andReturn( 'live' );
		$subject->shouldReceive( 'get' )->with( 'site_key' )->andReturn( $site_key );
		$subject->shouldReceive( 'get' )->with( 'secret_key' )->andReturn( $secret_key );

		WP_Mock::expectFilter( 'hcap_secret_key', $secret_key );

		self::assertSame( $secret_key, $subject->get_secret_key() );
	}

	/**
	 * Test get_theme().
	 *
	 * @param bool $is_custom         Is custom.
	 * @param bool $is_pro_or_general Is pro or general.
	 *
	 * @return void
	 * @dataProvider dp_test_get_theme
	 */
	public function test_get_theme( bool $is_custom, bool $is_pro_or_general ): void {
		$theme         = 'some theme';
		$config_theme  = 'some config theme';
		$config_params = [
			'theme' => [
				'palette' => [
					'mode' => $config_theme,
				],
			],
		];
		$expected      = $theme;

		$subject = Mockery::mock( Settings::class )->makePartial();
		$subject->shouldReceive( 'get' )->with( 'theme' )->andReturn( $theme );
		$subject->shouldReceive( 'is_on' )->with( 'custom_themes' )->andReturn( $is_custom );
		$subject->shouldReceive( 'is_pro_or_general' )->with()->andReturn( $is_pro_or_general );

		if ( $is_custom && $is_pro_or_general ) {
			$subject->shouldReceive( 'get_config_params' )->with()->andReturn( $config_params );
			$expected = $config_theme;
		}

		WP_Mock::expectFilter( 'hcap_theme', $expected );

		self::assertSame( $expected, $subject->get_theme() );
	}

	/**
	 * Data provider for test_get_theme().
	 *
	 * @return array
	 */
	public function dp_test_get_theme(): array {
		return [
			[ false, false ],
			[ false, true ],
			[ true, false ],
			[ true, true ],
		];
	}

	/**
	 * Test get_language().
	 */
	public function test_get_language(): void {
		$language = 'some language';
		$subject  = Mockery::mock( Settings::class )->makePartial();

		$subject->shouldReceive( 'get' )->with( 'language' )->andReturn( $language );

		WP_Mock::expectFilter( 'hcap_language', $language );

		self::assertSame( $language, $subject->get_language() );
	}

	/**
	 * Test get_mode().
	 */
	public function test_get_mode(): void {
		$mode    = 'some mode';
		$subject = Mockery::mock( Settings::class )->makePartial();

		$subject->shouldReceive( 'get' )->with( 'mode' )->andReturn( $mode );

		WP_Mock::expectFilter( 'hcap_mode', $mode );

		self::assertSame( $mode, $subject->get_mode() );
	}

	/**
	 * Test get_license().
	 *
	 * @param string $mode     Mode.
	 * @param string $license  Saved Live license.
	 * @param string $expected Expected effective license.
	 *
	 * @dataProvider dp_test_get_license
	 * @return void
	 */
	public function test_get_license( string $mode, string $license, string $expected ): void {
		$subject = Mockery::mock( Settings::class )->makePartial();

		$subject->shouldReceive( 'get_mode' )->with()->andReturn( $mode );

		if ( General::MODE_LIVE === $mode ) {
			$subject->shouldReceive( 'get' )->with( 'license' )->andReturn( $license );
		} else {
			$subject->shouldNotReceive( 'get' )->with( 'license' );
		}

		self::assertSame( $expected, $subject->get_license() );
	}

	/**
	 * Data provider for test_get_license().
	 *
	 * @return array
	 */
	public function dp_test_get_license(): array {
		return [
			'Live Free'            => [ General::MODE_LIVE, 'free', 'free' ],
			'Live Pro'             => [ General::MODE_LIVE, 'pro', 'pro' ],
			'Live Enterprise'      => [ General::MODE_LIVE, 'enterprise', 'enterprise' ],
			'Live invalid license' => [ General::MODE_LIVE, 'wrong', 'free' ],
			'Test Publisher'       => [ General::MODE_TEST_PUBLISHER, 'enterprise', 'free' ],
			'Test Enterprise safe' => [ General::MODE_TEST_ENTERPRISE_SAFE_END_USER, 'free', 'enterprise' ],
			'Test Enterprise bot'  => [ General::MODE_TEST_ENTERPRISE_BOT_DETECTED, 'free', 'enterprise' ],
			'Unknown mode'         => [ 'wrong', 'enterprise', 'free' ],
		];
	}

	/**
	 * Test get_default_theme().
	 */
	public function test_get_default_theme(): void {
		$expected = [
			'palette'   => [
				'mode'    => 'light',
				'grey'    => [
					100  => '#fafafa',
					200  => '#f5f5f5',
					300  => '#e0e0e0',
					400  => '#d7d7d7',
					500  => '#bfbfbf',
					600  => '#919191',
					700  => '#555555',
					800  => '#333333',
					900  => '#222222',
					1000 => '#14191f',
				],
				'primary' => [
					'main' => '#00838f',
				],
				'warn'    => [
					'main' => '#eb5757',
				],
				'text'    => [
					'heading' => '#555555',
					'body'    => '#555555',
				],
			],
			'component' => [
				'checkbox'     => [
					'main'  => [
						'fill'   => '#fafafa',
						'border' => '#e0e0e0',
					],
					'hover' => [
						'fill' => '#f5f5f5',
					],
				],
				'challenge'    => [
					'main'  => [
						'fill'   => '#fafafa',
						'border' => '#e0e0e0',
					],
					'hover' => [
						'fill' => '#fafafa',
					],
				],
				'modal'        => [
					'main'  => [
						'fill' => '#ffffff',
					],
					'hover' => [
						'fill' => '#f5f5f5',
					],
					'focus' => [
						'outline' => '#0074bf',
					],
				],
				'breadcrumb'   => [
					'main'   => [
						'fill' => '#f5f5f5',
					],
					'active' => [
						'fill' => '#00838f',
					],
				],
				'button'       => [
					'main'   => [
						'fill' => '#ffffff',
						'icon' => '#555555',
						'text' => '#555555',
					],
					'hover'  => [
						'fill' => '#f5f5f5',
					],
					'focus'  => [
						'icon'    => '#00838f',
						'text'    => '#00838f',
						'outline' => '#0074bf',
					],
					'active' => [
						'fill' => '#f5f5f5',
						'icon' => '#555555',
						'text' => '#555555',
					],
				],
				'link'         => [
					'focus' => [
						'outline' => '#0074bf',
					],
				],
				'list'         => [
					'main' => [
						'fill'   => '#ffffff',
						'border' => '#d7d7d7',
					],
				],
				'listItem'     => [
					'main'     => [
						'fill' => '#ffffff',
						'line' => '#f5f5f5',
						'text' => '#555555',
					],
					'hover'    => [
						'fill' => '#f5f5f5',
					],
					'selected' => [
						'fill' => '#e0e0e0',
					],
					'focus'    => [
						'outline' => '#0074bf',
					],
				],
				'input'        => [
					'main'  => [
						'fill'   => '#fafafa',
						'border' => '#919191',
					],
					'focus' => [
						'fill'    => '#f5f5f5',
						'border'  => '#333333',
						'outline' => '#0074bf',
					],
				],
				'field'        => [
					'label' => '#222222',
					'input' => [
						'main'  => [
							'border' => '#d7d7d7',
							'fill'   => '#ffffff',
							'text'   => '#14191f',
						],
						'focus' => [
							'outline' => '#00838f',
							'fill'    => '#f5f5f5',
						],
						'error' => [
							'border' => '#bf1722',
							'text'   => '#bf1722',
						],
					],
				],
				'radio'        => [
					'main'     => [
						'file'   => '#f5f5f5',
						'border' => '#919191',
						'check'  => '#f5f5f5',
					],
					'selected' => [
						'check' => '#00838f',
					],
					'focus'    => [
						'outline' => '#0074bf',
					],
				],
				'task'         => [
					'main'     => [
						'fill' => '#f5f5f5',
					],
					'selected' => [
						'badge'   => '#00838f',
						'outline' => '#00838f',
					],
					'report'   => [
						'badge'   => '#eb5757',
						'outline' => '#eb5757',
					],
					'details'  => [
						'heading' => '#222222',
						'text'    => '#222222',
					],
					'focus'    => [
						'badge'   => '#00838f',
						'outline' => '#00838f',
					],
				],
				'prompt'       => [
					'main'   => [
						'fill'   => '#00838f',
						'border' => '#00838f',
						'text'   => '#ffffff',
					],
					'report' => [
						'fill'   => '#eb5757',
						'border' => '#eb5757',
						'text'   => '#ffffff',
					],
				],
				'skipButton'   => [
					'main'  => [
						'fill'   => '#919191',
						'border' => '#919191',
						'text'   => '#ffffff',
					],
					'hover' => [
						'fill'   => '#555555',
						'border' => '#919191',
						'text'   => '#ffffff',
					],
					'focus' => [
						'outline' => '#0074bf',
					],
				],
				'verifyButton' => [
					'main'     => [
						'fill'   => '#00838f',
						'border' => '#00838f',
						'text'   => '#ffffff',
					],
					'hover'    => [
						'fill'   => '#00838f',
						'border' => '#00838f',
						'text'   => '#ffffff',
					],
					'focus'    => [
						'outline' => '#0074bf',
					],
					'disabled' => [
						'fill'   => '#919191',
						'border' => '#919191',
						'text'   => '#ffffff',
					],
				],
				'mfaButton'    => [
					'main'  => [
						'fill'   => '#00838f',
						'border' => '#00838f',
						'text'   => '#ffffff',
					],
					'hover' => [
						'fill'   => '#00838f',
						'border' => '#00838f',
						'text'   => '#ffffff',
					],
					'focus' => [
						'outline' => '#0074bf',
					],
				],
				'slider'       => [
					'main'  => [
						'bar'    => '#c4c4c4',
						'handle' => '#0f8390',
					],
					'focus' => [
						'handle' => '#0f8390',
					],
				],
				'textarea'     => [
					'main'     => [
						'fill'   => '#c4c4c4',
						'border' => '#919191',
					],
					'focus'    => [
						'fill'    => '#c4c4c4',
						'outline' => '#0074bf',
					],
					'disabled' => [
						'fill' => '#919191',
					],
				],
			],
		];

		$subject = Mockery::mock( Settings::class )->makePartial();

		self::assertSame( $expected, $subject->get_default_theme() );
	}

	/**
	 * Test set_field().
	 *
	 * @param array $has_field Tab has field.
	 * @param array $called    Tab set_field should be called.
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 * @dataProvider dp_test_set_field
	 */
	public function test_set_field( array $has_field, array $called ): void {
		$general      = Mockery::mock( General::class )->makePartial();
		$integrations = Mockery::mock( Integrations::class )->makePartial();
		$tabs         = empty( $has_field ) ? [] : [ $general, $integrations ];
		$subject      = Mockery::mock( Settings::class )->makePartial();

		$this->set_protected_property( $subject, 'tabs', $tabs );

		$key       = 'some key';
		$field_key = 'some field key';
		$value     = 'some value';

		foreach ( $tabs as $index => $tab ) {
			if ( array_key_exists( $index, $called ) && $called[ $index ] ) {
				$tab->shouldReceive( 'set_field' )->with( $key, $field_key, $value )->once()
					->andReturn( $has_field[ $index ] );
			} else {
				$tab->shouldReceive( 'set_field' )->never();
			}
		}

		$subject->set_field( $key, $field_key, $value );
	}

	/**
	 * Data provide for test_set_field().
	 *
	 * @return array
	 */
	public function dp_test_set_field(): array {
		return [
			[
				[],
				[],
			],
			[
				[ true, true ],
				[ true, false ],
			],
			[
				[ true, false ],
				[ true, false ],
			],
			[
				[ false, true ],
				[ true, true ],
			],
			[
				[ false, false ],
				[ true, true ],
			],
		];
	}
}
