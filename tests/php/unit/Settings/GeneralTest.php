<?php
/**
 * GeneralTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedMethodInspection */
/** @noinspection PhpUndefinedClassInspection */
/** @noinspection PhpLanguageLevelInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Unit\Settings;

use HCaptcha\Admin\Notifications;
use HCaptcha\Admin\OnboardingWizard;
use HCaptcha\Main;
use HCaptcha\MigrationWizard\DetectionResult;
use HCaptcha\MigrationWizard\MigrationWizard;
use HCaptcha\Settings\Advanced;
use HCaptcha\Settings\General;
use HCaptcha\Settings\PluginSettingsBase;
use HCaptcha\Settings\Settings;
use KAGG\Settings\Abstracts\SettingsBase;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use Mockery;
use ReflectionException;
use tad\FunctionMocker\FunctionMocker;
use WP_Mock;

/**
 * Class GeneralTest
 *
 * @group settings
 * @group settings-general
 */
class GeneralTest extends HCaptchaTestCase {

	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		$_POST = [];
		unset( $_GET[ OnboardingWizard::AUTO_SETUP_PARAM ], $_GET[ OnboardingWizard::NONCE_PARAM ] );

		parent::tearDown();
	}

	/**
	 * Test page_title().
	 */
	public function test_page_title(): void {
		$subject = Mockery::mock( General::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$method = 'page_title';

		self::assertSame( 'General', $subject->$method() );
	}

	/**
	 * Test section_title().
	 */
	public function test_section_title(): void {
		$subject = Mockery::mock( General::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$method = 'section_title';

		self::assertSame( 'general', $subject->$method() );
	}

	/**
	 * Test init().
	 */
	public function test_init(): void {
		$subject = Mockery::mock( General::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		// Expect SettingsBase::init() logic to be executed via General::init().
		$subject->shouldReceive( 'form_fields' )->once();
		$subject->shouldReceive( 'init_settings' )->once();
		$subject->shouldReceive( 'is_main_menu_page' )->once()->andReturn( false );
		$subject->shouldReceive( 'is_tab_active' )->once()->with( $subject )->andReturn( false );
		$subject->shouldReceive( 'init_hooks' )->never();

		// is_admin() is checked inside SettingsBase::init().
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( true );
		WP_Mock::userFunction( 'wp_doing_ajax' )->once()->andReturn( false );

		$subject->init();
	}

	/**
	 * Test init_hooks().
	 *
	 * @param bool $doing_ajax Whether doing AJAX.
	 *
	 * @dataProvider dp_test_init_hooks
	 */
	public function test_init_hooks( bool $doing_ajax ): void {
		$plugin_base_name = 'hcaptcha-for-forms-and-more/hcaptcha.php';
		$option_name      = 'hcaptcha_settings';
		$hcaptcha         = Mockery::mock( Main::class )->makePartial();
		$subject          = Mockery::mock( General::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'plugin_basename' )->andReturn( $plugin_base_name );
		$subject->shouldReceive( 'is_tab_active' )->with( $subject )->andReturn( false );

		WP_Mock::userFunction( 'hcaptcha' )->with()->once()->andReturn( $hcaptcha );
		WP_Mock::userFunction( 'wp_doing_ajax' )->with()->once()->andReturn( $doing_ajax );

		if ( $doing_ajax ) {
			$subject->shouldReceive( 'init_notifications' )->with()->once();
		} else {
			WP_Mock::expectActionAdded( 'current_screen', [ $subject, 'maybe_handle_onboarding_auto_setup' ], 5 );
			WP_Mock::expectActionAdded( 'current_screen', [ $subject, 'init_notifications' ] );
		}

		WP_Mock::expectActionAdded( 'admin_head', [ $hcaptcha, 'print_inline_styles' ] );
		WP_Mock::expectActionAdded( 'admin_print_footer_scripts', [ $hcaptcha, 'print_footer_scripts' ], 0 );

		WP_Mock::expectFilterAdded( 'kagg_settings_fields', [ $subject, 'settings_fields' ] );
		WP_Mock::expectActionAdded( 'wp_ajax_' . General::CHECK_CONFIG_ACTION, [ $subject, 'check_config' ] );
		WP_Mock::expectActionAdded( 'wp_ajax_' . PluginSettingsBase::TOGGLE_SECTION_ACTION, [ $subject, 'toggle_section' ] );

		WP_Mock::expectFilterAdded( 'pre_update_option_' . $option_name, [ $subject, 'maybe_send_stats' ], 20, 2 );

		$method = 'init_hooks';

		$subject->$method();
	}

	/**
	 * Data provider for test_init_hooks().
	 *
	 * @return array
	 */
	public function dp_test_init_hooks(): array {
		return [
			[ false ],
			[ true ],
		];
	}

	/**
	 * Test init_notifications().
	 *
	 * @noinspection JsonEncodingApiUsageInspection
	 */
	public function test_init_notifications(): void {
		$hcaptcha      = Mockery::mock( Main::class )->makePartial();
		$settings      = Mockery::mock( Settings::class )->makePartial();
		$notifications = Mockery::mock( Notifications::class )->makePartial();
		$subject       = Mockery::mock( General::class )->makePartial();

		$hcaptcha->shouldReceive( 'settings' )->andReturn( $settings );
		$hcaptcha->shouldReceive( 'is_pro' )->andReturn( false );
		$notifications->shouldReceive( 'init' );
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_options_screen' )->andReturn( true );

		WP_Mock::passthruFunction( 'admin_url' );
		WP_Mock::userFunction( 'hcaptcha' )->with()->andReturn( $hcaptcha );

		$subject->init_notifications();

		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		self::assertSame( json_encode( $notifications ), json_encode( $this->get_protected_property( $subject, 'notifications' ) ) );
	}

	/**
	 * Test init_notifications() not on the option screen.
	 */
	public function test_init_notifications_not_on_options_screen(): void {
		$subject = Mockery::mock( General::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_options_screen' )->andReturn( false );

		$subject->init_notifications();

		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		self::assertNull( $this->get_protected_property( $subject, 'notifications' ) );
	}

	/**
	 * Test maybe_handle_onboarding_auto_setup().
	 */
	public function test_maybe_handle_onboarding_auto_setup(): void {
		$nonce = 'auto_setup_nonce';

		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::filter_input',
			static function ( $type, $name ) use ( $nonce ) {
				if ( INPUT_GET !== $type ) {
					return '';
				}

				if ( OnboardingWizard::AUTO_SETUP_PARAM === $name ) {
					return '1';
				}

				if ( OnboardingWizard::NONCE_PARAM === $name ) {
					return $nonce;
				}

				return '';
			}
		);

		$subject = Mockery::mock( General::class )->makePartial();

		$this->mock_onboarding_settings( $subject );

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_options_screen' )->once()->andReturn( true );
		$subject->shouldReceive( 'should_enable_onboarding_antispam' )->once()->andReturn( true );
		$subject->shouldReceive( 'update_option' )->once()->with( 'force', [ 'on' ] );
		$subject->shouldReceive( 'update_option' )->once()->with( 'honeypot', [ 'on' ] );
		$subject->shouldReceive( 'update_option' )->once()->with( 'set_min_submit_time', [ 'on' ] );
		$subject->shouldReceive( 'update_option' )->once()->with( 'antispam', [ 'on' ] );
		$subject->shouldReceive( 'auto_migration' )->once()->andReturn( true );
		$subject->shouldReceive( 'update_option' )->once()->with( OnboardingWizard::OPTION_NAME, 'step 9' );
		$subject->shouldReceive( 'tab_url' )->once()->with( $subject )->andReturn( 'https://test.test/wp-admin/admin.php?page=hcaptcha' );
		$subject->shouldReceive( 'redirect_after_onboarding_auto_setup' )
			->once()
			->with( 'https://test.test/wp-admin/admin.php?page=hcaptcha' );

		WP_Mock::userFunction( 'current_user_can' )->with( 'manage_options' )->once()->andReturn( true );
		WP_Mock::userFunction( 'wp_verify_nonce' )
			->with( $nonce, OnboardingWizard::AUTO_SETUP_ACTION )
			->once()
			->andReturn( 1 );

		$subject->maybe_handle_onboarding_auto_setup();
	}

	/**
	 * Test maybe_handle_onboarding_auto_setup() when the anti-spam provider is not configured.
	 */
	public function test_maybe_handle_onboarding_auto_setup_without_configured_antispam_provider(): void {
		$nonce = 'auto_setup_nonce';

		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::filter_input',
			static function ( $type, $name ) use ( $nonce ) {
				if ( INPUT_GET !== $type ) {
					return '';
				}

				if ( OnboardingWizard::AUTO_SETUP_PARAM === $name ) {
					return '1';
				}

				if ( OnboardingWizard::NONCE_PARAM === $name ) {
					return $nonce;
				}

				return '';
			}
		);

		$subject = Mockery::mock( General::class )->makePartial();

		$this->mock_onboarding_settings( $subject );

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_options_screen' )->once()->andReturn( true );
		$subject->shouldReceive( 'should_enable_onboarding_antispam' )->once()->andReturn( false );
		$subject->shouldReceive( 'update_option' )->once()->with( 'force', [ 'on' ] );
		$subject->shouldReceive( 'update_option' )->once()->with( 'honeypot', [ 'on' ] );
		$subject->shouldReceive( 'update_option' )->once()->with( 'set_min_submit_time', [ 'on' ] );
		$subject->shouldReceive( 'update_option' )->never()->with( 'antispam', [ 'on' ] );
		$subject->shouldReceive( 'auto_migration' )->once()->andReturn( true );
		$subject->shouldReceive( 'update_option' )->once()->with( OnboardingWizard::OPTION_NAME, 'step 9' );
		$subject->shouldReceive( 'tab_url' )->once()->with( $subject )->andReturn( 'https://test.test/wp-admin/admin.php?page=hcaptcha' );
		$subject->shouldReceive( 'redirect_after_onboarding_auto_setup' )
			->once()
			->with( 'https://test.test/wp-admin/admin.php?page=hcaptcha' );

		WP_Mock::userFunction( 'current_user_can' )->with( 'manage_options' )->once()->andReturn( true );
		WP_Mock::userFunction( 'wp_verify_nonce' )
			->with( $nonce, OnboardingWizard::AUTO_SETUP_ACTION )
			->once()
			->andReturn( 1 );

		$subject->maybe_handle_onboarding_auto_setup();
	}

	/**
	 * Test maybe_handle_onboarding_auto_setup() with a bad nonce.
	 */
	public function test_maybe_handle_onboarding_auto_setup_with_bad_nonce(): void {
		$nonce = 'bad_nonce';

		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::filter_input',
			static function ( $type, $name ) use ( $nonce ) {
				if ( INPUT_GET !== $type ) {
					return '';
				}

				if ( OnboardingWizard::AUTO_SETUP_PARAM === $name ) {
					return '1';
				}

				if ( OnboardingWizard::NONCE_PARAM === $name ) {
					return $nonce;
				}

				return '';
			}
		);

		$subject = Mockery::mock( General::class )->makePartial();

		$this->mock_onboarding_settings( $subject );

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_options_screen' )->once()->andReturn( true );
		$subject->shouldReceive( 'update_option' )->never();
		$subject->shouldReceive( 'should_enable_onboarding_antispam' )->never();
		$subject->shouldReceive( 'auto_migration' )->never();
		$subject->shouldReceive( 'redirect_after_onboarding_auto_setup' )->never();

		WP_Mock::userFunction( 'current_user_can' )->with( 'manage_options' )->once()->andReturn( true );
		WP_Mock::userFunction( 'wp_verify_nonce' )
			->with( $nonce, OnboardingWizard::AUTO_SETUP_ACTION )
			->once()
			->andReturn( false );

		$subject->maybe_handle_onboarding_auto_setup();
	}

	/**
	 * Incomplete scans must leave automatic setup pending, even with no matches.
	 */
	public function test_auto_migration_incomplete(): void {
		if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
			define( 'HOUR_IN_SECONDS', 3600 );
		}

		$wizard = Mockery::mock( MigrationWizard::class );
		$wizard->shouldReceive( 'scan' )->once()->andReturn( [ 'incomplete' => [ 'Forms' ] ] );
		$wizard->shouldReceive( 'apply' )->never();
		$subject = Mockery::mock( General::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'create_migration_wizard' )->once()->andReturn( $wizard );

		self::assertFalse( $subject->auto_migration() );
	}

	/**
	 * Test auto_migration().
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_auto_migration(): void {
		if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
			define( 'HOUR_IN_SECONDS', 3600 );
		}

		WP_Mock::passthruFunction( 'sanitize_text_field' );

		$scan_data = [
			'already_enabled' => [ 'wp_comment' ],
			'results'         => [
				[
					'surface'               => 'customer_reviews',
					'provider'              => 'turnstile',
					'confidence'            => DetectionResult::CONFIDENCE_HIGH,
					'is_migratable'         => true,
					'hcaptcha_option_key'   => 'customer_reviews_status',
					'hcaptcha_option_value' => 'review',
				],
				[
					'provider'              => 'recaptcha',
					'surface'               => 'wp_login',
					'confidence'            => DetectionResult::CONFIDENCE_HIGH,
					'is_migratable'         => true,
					'hcaptcha_option_key'   => 'wp_status',
					'hcaptcha_option_value' => 'login',
				],
				[
					'surface'               => 'wp_register',
					'confidence'            => DetectionResult::CONFIDENCE_LOW,
					'is_migratable'         => true,
					'hcaptcha_option_key'   => 'wp_status',
					'hcaptcha_option_value' => 'register',
				],
				[
					'surface'               => 'wp_comment',
					'confidence'            => DetectionResult::CONFIDENCE_MEDIUM,
					'is_migratable'         => true,
					'hcaptcha_option_key'   => 'wp_status',
					'hcaptcha_option_value' => 'comment',
				],
				[
					'surface'               => 'wp_lost_password',
					'confidence'            => DetectionResult::CONFIDENCE_HIGH,
					'is_migratable'         => false,
					'hcaptcha_option_key'   => 'wp_status',
					'hcaptcha_option_value' => 'lost_password',
				],
			],
		];

		$wizard = Mockery::mock( MigrationWizard::class );
		$wizard->shouldReceive( 'scan' )->once()->andReturn( $scan_data );
		$wizard->shouldReceive( 'apply' )
			->once()
			->with(
				[
					[
						'surface'               => 'wp_login',
						'hcaptcha_option_key'   => 'wp_status',
						'hcaptcha_option_value' => 'login',
					],
				]
			)
			->andReturn(
				[
					'enabled' => [ 'wp_login' ],
					'failed'  => [],
				]
			);

		$subject = Mockery::mock( General::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'create_migration_wizard' )->once()->andReturn( $wizard );

		$method = $this->set_method_accessibility( $subject, 'auto_migration' );
		self::assertTrue( $method->invoke( $subject ) );
		$method->setAccessible( false );
	}

	/**
	 * Test maybe_handle_onboarding_auto_setup() when not on the option screen.
	 */
	public function test_maybe_handle_onboarding_auto_setup_not_on_options_screen(): void {
		$subject = Mockery::mock( General::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_options_screen' )->once()->andReturn( false );
		$subject->shouldReceive( 'update_option' )->never();
		$subject->shouldReceive( 'should_enable_onboarding_antispam' )->never();
		$subject->shouldReceive( 'auto_migration' )->never();
		$subject->shouldReceive( 'redirect_after_onboarding_auto_setup' )->never();

		$subject->maybe_handle_onboarding_auto_setup();
	}

	/**
	 * Test maybe_handle_onboarding_auto_setup() without an auto-setup request.
	 */
	public function test_maybe_handle_onboarding_auto_setup_without_auto_setup_request(): void {
		FunctionMocker::replace(
			'\HCaptcha\Helpers\Request::filter_input',
			static function ( $type, $name ) {
				if ( INPUT_GET === $type && OnboardingWizard::AUTO_SETUP_PARAM === $name ) {
					return '';
				}

				return 'some value';
			}
		);

		$subject = Mockery::mock( General::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_options_screen' )->once()->andReturn( true );
		$subject->shouldReceive( 'update_option' )->never();
		$subject->shouldReceive( 'should_enable_onboarding_antispam' )->never();
		$subject->shouldReceive( 'auto_migration' )->never();
		$subject->shouldReceive( 'redirect_after_onboarding_auto_setup' )->never();

		$subject->maybe_handle_onboarding_auto_setup();
	}

	/**
	 * Test auto_migration() with no surfaces.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_auto_migration_with_no_surfaces(): void {
		$scan_data = [
			'already_enabled' => [],
			'results'         => [
				'not an array',
				[
					'surface'               => 'wp_login',
					'confidence'            => DetectionResult::CONFIDENCE_LOW,
					'is_migratable'         => true,
					'hcaptcha_option_key'   => 'wp_status',
					'hcaptcha_option_value' => 'login',
				],
			],
		];

		$wizard = Mockery::mock( MigrationWizard::class );
		$wizard->shouldReceive( 'scan' )->once()->andReturn( $scan_data );
		$wizard->shouldReceive( 'apply' )->never();

		$subject = Mockery::mock( General::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'create_migration_wizard' )->once()->andReturn( $wizard );

		$method = $this->set_method_accessibility( $subject, 'auto_migration' );
		$method->invoke( $subject );
		$method->setAccessible( false );
	}

	/**
	 * Test should_enable_onboarding_antispam().
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_should_enable_onboarding_antispam(): void {
		$subject = Mockery::mock( General::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get' )->with( 'antispam_provider' )->andReturn( '', 'some-provider' );

		FunctionMocker::replace(
			'\HCaptcha\AntiSpam\AntiSpam::get_configured_providers',
			[ 'some-provider' ]
		);

		$method = $this->set_method_accessibility( $subject, 'should_enable_onboarding_antispam' );

		self::assertFalse( $method->invoke( $subject ) );
		self::assertTrue( $method->invoke( $subject ) );

		$method->setAccessible( false );
	}
	/**
	 * Test init_form_fields()
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_init_form_fields(): void {
		$subject = Mockery::mock( General::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		WP_Mock::userFunction( 'is_multisite' )->andReturn( false );
		WP_Mock::userFunction( 'number_format_i18n' )->with( 10000 )->andReturn( '10,000' );
		$subject->init_form_fields();
		$fields = $this->get_protected_property( $subject, 'form_fields' );

		self::assertSame( General::SECTION_KEYS, $fields['mode']['section'] );
		self::assertSame( General::SECTION_KEYS, $fields['site_key']['section'] );
		self::assertSame( General::SECTION_KEYS, $fields['reset_notifications']['section'] );
		self::assertSame( '', $fields['check_config']['label'] ?? '' );
		self::assertSame( 'Check Site Config', $fields['check_config']['text'] );
		self::assertSame( '', $fields['reset_notifications']['label'] );
		self::assertSame( 'Reset Notifications', $fields['reset_notifications']['text'] );
		self::assertSame(
			[ 'site_key', 'secret_key', 'sample_hcaptcha', 'mode', 'check_config', 'reset_notifications' ],
			array_slice( array_keys( $fields ), 0, 6 )
		);
		self::assertArrayHasKey( 'custom_themes', $fields );
		self::assertArrayNotHasKey( 'api_host', $fields );
		self::assertArrayNotHasKey( 'protect_content', $fields );
		self::assertArrayNotHasKey( 'statistics', $fields );
	}

	/**
	 * Test setup_fields().
	 *
	 * @param string $mode hCaptcha mode.
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 * @dataProvider dp_test_setup_fields
	 */
	public function test_setup_fields( string $mode ): void {
		$settings = Mockery::mock( Settings::class )->makePartial();
		$settings->shouldReceive( 'get_mode' )->andReturn( $mode );
		$settings->shouldReceive( 'get_license' )->andReturn( 'free' );

		$main = Mockery::mock( Main::class )->makePartial();
		$main->shouldReceive( 'settings' )->andReturn( $settings );

		$subject = Mockery::mock( General::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_options_screen' )->andReturn( true );
		$subject->shouldReceive( 'get' )->with( 'site_key' )->andReturn( '' );
		$subject->shouldReceive( 'get' )->with( 'secret_key' )->andReturn( '' );
		$this->set_protected_property( $subject, 'form_fields', $this->get_test_form_fields() );
		$notifications = Mockery::mock( Notifications::class )->makePartial();
		$notifications->shouldReceive( 'has_dismissed_notifications' )->never();
		$this->set_protected_property( $subject, 'notifications', $notifications );

		WP_Mock::passthruFunction( 'register_setting' );
		WP_Mock::passthruFunction( 'add_settings_field' );
		WP_Mock::userFunction( 'wp_get_current_user' )->andReturn( (object) [ 'ID' => 1 ] );

		WP_Mock::userFunction( 'hcaptcha' )->with()->once()->andReturn( $main );

		$subject->setup_fields();

		$form_fields = $this->get_protected_property( $subject, 'form_fields' );

		foreach ( $form_fields as $form_field ) {
			self::assertArrayHasKey( 'class', $form_field );
		}

		self::assertFalse( $form_fields['theme']['disabled'] );
		self::assertFalse( $form_fields['size']['disabled'] );
		self::assertFalse( $form_fields['language']['disabled'] );
		self::assertSame( 'hcaptcha-general-reset-notifications hidden', $form_fields['reset_notifications']['class'] );

		if ( General::MODE_LIVE === $mode ) {
			$form_fields['site_key']['disabled']   = true;
			$form_fields['secret_key']['disabled'] = true;
		} else {
			$form_fields['site_key']['disabled']   = false;
			$form_fields['secret_key']['disabled'] = false;
		}
	}

	/**
	 * Data provider for test_setup_fields().
	 *
	 * @return array
	 */
	public function dp_test_setup_fields(): array {
		return [
			[ General::MODE_LIVE ],
			[ 'other_mode' ],
		];
	}

	/**
	 * Test setup_fields() permissions by license.
	 *
	 * @param string $license             License level.
	 * @param bool   $custom_disabled     Whether Custom Themes is disabled.
	 * @param bool   $has_dismissed       Whether an active notification was dismissed.
	 *
	 * @dataProvider dp_test_setup_fields_by_license
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_setup_fields_by_license(
		string $license,
		bool $custom_disabled,
		bool $has_dismissed
	): void {
		$settings = Mockery::mock( Settings::class )->makePartial();
		$settings->shouldReceive( 'get_mode' )->andReturn( General::MODE_LIVE );
		$settings->shouldReceive( 'get_license' )->andReturn( $license );

		$main = Mockery::mock( Main::class )->makePartial();
		$main->shouldReceive( 'settings' )->andReturn( $settings );

		$subject = Mockery::mock( General::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_options_screen' )->andReturn( true );
		$subject->shouldReceive( 'get' )->with( 'site_key' )->andReturn( 'site-key' );
		$subject->shouldReceive( 'get' )->with( 'secret_key' )->andReturn( 'secret-key' );
		$this->set_protected_property( $subject, 'form_fields', $this->get_test_form_fields() );
		$notifications = Mockery::mock( Notifications::class )->makePartial();
		$notifications->shouldReceive( 'has_dismissed_notifications' )->once()->andReturn( $has_dismissed );
		$this->set_protected_property( $subject, 'notifications', $notifications );

		WP_Mock::passthruFunction( 'register_setting' );
		WP_Mock::passthruFunction( 'add_settings_field' );
		WP_Mock::userFunction( 'wp_get_current_user' )->andReturn( (object) [ 'ID' => 1 ] );
		WP_Mock::userFunction( 'hcaptcha' )->with()->once()->andReturn( $main );

		$subject->setup_fields();

		$form_fields = $this->get_protected_property( $subject, 'form_fields' );

		self::assertSame( $custom_disabled, $form_fields['custom_themes']['disabled'] );
		self::assertFalse( $form_fields['theme']['disabled'] );
		self::assertSame( 'hcaptcha-general-reset-notifications' . ( $has_dismissed ? '' : ' hidden' ), $form_fields['reset_notifications']['class'] );
	}

	/**
	 * Data provider for test_setup_fields_by_license().
	 *
	 * @return array
	 */
	public function dp_test_setup_fields_by_license(): array {
		return [
			'Free'                => [ 'free', true, true ],
			'Pro'                 => [ 'pro', false, true ],
			'Enterprise'          => [ 'enterprise', false, true ],
			'No active dismissal' => [ 'free', true, false ],
		];
	}

	/**
	 * Test setup_fields() not on the option screen.
	 *
	 * @return void
	 */
	public function test_setup_fields_not_on_options_screen(): void {
		$subject = Mockery::mock( General::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'is_options_screen' )->andReturn( false );

		$subject->setup_fields();
	}

	/**
	 * Test section_callback().
	 *
	 * @param string $section_id Section id.
	 * @param string $expected   Expected.
	 *
	 * @return void
	 * @dataProvider dp_test_section_callback
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_section_callback( string $section_id, string $expected ): void {
		$user     = (object) [ 'ID' => 1 ];
		$settings = Mockery::mock( Settings::class )->makePartial();

		$settings->shouldReceive( 'get_license' )->andReturn( 'free' );

		$main = Mockery::mock( Main::class )->makePartial();

		$main->shouldReceive( 'settings' )->andReturn( $settings );
		WP_Mock::userFunction( 'hcaptcha' )->with()->andReturn( $main );

		$notifications = Mockery::mock( Notifications::class )->makePartial();
		$is_advanced   = in_array(
			$section_id,
			[ General::SECTION_ENTERPRISE, General::SECTION_CONTENT, General::SECTION_OTHER, General::SECTION_STATISTICS ],
			true
		);
		$subject       = Mockery::mock( $is_advanced ? Advanced::class : General::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		if ( ! $is_advanced ) {
			$this->set_protected_property( $subject, 'notifications', $notifications );
		}

		if ( General::SECTION_KEYS === $section_id ) {
			$notifications->shouldReceive( 'show' )->with( true )->once();
		} else {
			$notifications->shouldReceive( 'show' )->never();
		}

		if ( General::SECTION_KEYS === $section_id ) {
			$subject->shouldReceive( 'tab_url' )->andReturn( 'https://example.org/wp-admin/options-general.php?page=hcaptcha' );
			$subject->shouldReceive( 'get' )->andReturn( '' );
			WP_Mock::userFunction( 'wp_create_nonce' )->andReturn( 'nonce' );
			WP_Mock::userFunction( 'add_query_arg' )->andReturn( 'https://example.org/wp-admin/options-general.php?page=hcaptcha&onboarding=1' );
			WP_Mock::passthruFunction( 'esc_url' );
		}

		WP_Mock::userFunction( 'wp_get_current_user' )->andReturn( $user );
		WP_Mock::userFunction( 'get_user_meta' )->andReturn( [] );
		WP_Mock::passthruFunction( 'wp_kses_post' );

		ob_start();
		$subject->section_callback( [ 'id' => $section_id ] );
		$output = ob_get_clean();

		if ( General::SECTION_KEYS === $section_id ) {
			self::assertStringContainsString( 'hcaptcha-section-keys', $output );
			return;
		}

		if ( General::SECTION_APPEARANCE === $section_id ) {
			self::assertStringContainsString( 'hcaptcha-section-appearance"', $output );
			self::assertStringNotContainsString( 'hcaptcha-keys-save', $output );
			return;
		}

		if ( $is_advanced ) {
			self::assertStringContainsString( 'hcaptcha-section-' . $section_id, $output );
			return;
		}

		self::assertSame( $expected, $output );
	}

	/**
	 * Setup notification is shown until both live keys have been saved.
	 *
	 * @param string $site_key      Saved site key.
	 * @param string $secret_key    Saved secret key.
	 * @param bool   $show_guidance Whether to show the setup notification.
	 *
	 * @dataProvider dp_test_keys_section_guidance
	 */
	public function test_keys_section_guidance( string $site_key, string $secret_key, bool $show_guidance ): void {
		$settings = Mockery::mock( Settings::class )->makePartial();
		$settings->shouldReceive( 'get_license' )->andReturn( 'free' );

		$main = Mockery::mock( Main::class )->makePartial();
		$main->shouldReceive( 'settings' )->andReturn( $settings );
		WP_Mock::userFunction( 'hcaptcha' )->andReturn( $main );

		$notifications = Mockery::mock( Notifications::class )->makePartial();
		$notifications->shouldReceive( 'show' )
			->withArgs(
				static function ( bool $setup_only = false ) use ( $show_guidance ): bool {
					return $setup_only === $show_guidance;
				}
			)
			->once();

		$subject = Mockery::mock( General::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get' )->andReturnUsing(
			static function ( string $key ) use ( $site_key, $secret_key ): string {
				return 'site_key' === $key ? $site_key : $secret_key;
			}
		);
		$this->set_protected_property( $subject, 'notifications', $notifications );

		ob_start();
		$subject->section_callback( [ 'id' => General::SECTION_KEYS ] );
		$output = ob_get_clean();

		self::assertStringContainsString( 'hcaptcha-section-keys', $output );
	}

	/**
	 * Key combinations for setup guidance visibility.
	 *
	 * @return array
	 */
	public function dp_test_keys_section_guidance(): array {
		return [
			'no keys'     => [ '', '', true ],
			'site only'   => [ 'site-key', '', true ],
			'secret only' => [ '', 'secret-key', true ],
			'both keys'   => [ 'site-key', 'secret-key', false ],
		];
	}

	/**
	 * Data provider for test_section_callback().
	 *
	 * @return array
	 */
	public function dp_test_section_callback(): array {
		return [
			'keys'       => [
				General::SECTION_KEYS,
				'		<div class="hcaptcha-header-bar">
			<div class="hcaptcha-header">
				<h2>
					General				</h2>
			</div>
					</div>

		<div id="hcaptcha-admin-notices">
					</div>
		<div id="hcaptcha-message"></div>
				<h3 class="togglable hcaptcha-section-keys">
			<span class="hcaptcha-section-header-title">
				Keys			</span>
			<span class="hcaptcha-section-header-toggle">
			</span>
		</h3>
		',
			],
			'appearance' => [
				General::SECTION_APPEARANCE,
				'		<h3 class="togglable hcaptcha-section-appearance">
			<span class="hcaptcha-section-header-title">
				Appearance			</span>
			<span class="hcaptcha-section-header-toggle">
			</span>
		</h3>
		',
			],
			'custom'     => [
				General::SECTION_CUSTOM,
				'		<h3 class="togglable hcaptcha-section-custom closed disabled">
			<span class="hcaptcha-section-header-title">
				Custom - hCaptcha Pro Required			</span>
			<span class="hcaptcha-section-header-toggle">
			</span>
		</h3>
		',
			],
			'enterprise' => [
				General::SECTION_ENTERPRISE,
				'		<h3 class="togglable hcaptcha-section-enterprise closed disabled">
			<span class="hcaptcha-section-header-title">
				Enterprise - hCaptcha Enterprise Required			</span>
			<span class="hcaptcha-section-header-toggle">
			</span>
		</h3>
		',
			],
			'content'    => [
				General::SECTION_CONTENT,
				'		<h3 class="togglable hcaptcha-section-content">
			<span class="hcaptcha-section-header-title">
				Content			</span>
			<span class="hcaptcha-section-header-toggle">
			</span>
		</h3>
		',
			],
			'other'      => [
				General::SECTION_OTHER,
				'		<h3 class="togglable hcaptcha-section-other">
			<span class="hcaptcha-section-header-title">
				Other			</span>
			<span class="hcaptcha-section-header-toggle">
			</span>
		</h3>
		',
			],
			'statistics' => [
				General::SECTION_STATISTICS,
				'		<h3 class="togglable hcaptcha-section-statistics">
			<span class="hcaptcha-section-header-title">
				Statistics			</span>
			<span class="hcaptcha-section-header-toggle">
			</span>
		</h3>
		',
			],
			'wrong'      => [ 'wrong', '' ],
		];
	}

	/**
	 * Test the Enterprise section state by license.
	 *
	 * @param string $license  License level.
	 * @param bool   $disabled Whether the section is disabled.
	 *
	 * @dataProvider dp_test_enterprise_section_callback_by_license
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_enterprise_section_callback_by_license( string $license, bool $disabled ): void {
		$user     = (object) [ 'ID' => 1 ];
		$settings = Mockery::mock( Settings::class )->makePartial();
		$settings->shouldReceive( 'get_license' )->andReturn( $license );

		$main = Mockery::mock( Main::class )->makePartial();
		$main->shouldReceive( 'settings' )->andReturn( $settings );

		WP_Mock::userFunction( 'hcaptcha' )->with()->andReturn( $main );
		WP_Mock::userFunction( 'wp_get_current_user' )->andReturn( $user );
		WP_Mock::userFunction( 'get_user_meta' )->andReturn( [] );

		$subject = Mockery::mock( Advanced::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		ob_start();
		$subject->section_callback( [ 'id' => General::SECTION_ENTERPRISE ] );
		$output = ob_get_clean();

		if ( $disabled ) {
			self::assertStringContainsString( 'hcaptcha-section-enterprise closed disabled', $output );
			self::assertStringContainsString( 'Enterprise - hCaptcha Enterprise Required', $output );

			return;
		}

		self::assertStringNotContainsString( 'closed', $output );
		self::assertStringNotContainsString( 'disabled', $output );
		self::assertStringNotContainsString( 'hCaptcha Enterprise Required', $output );
	}

	/**
	 * Data provider for test_enterprise_section_callback_by_license().
	 *
	 * @return array
	 */
	public function dp_test_enterprise_section_callback_by_license(): array {
		return [
			'Free'       => [ 'free', true ],
			'Pro'        => [ 'pro', true ],
			'Enterprise' => [ 'enterprise', false ],
		];
	}

	/**
	 * Test admin_enqueue_scripts().
	 *
	 * @param string $min_suffix  Asset suffix.
	 * @param string $plugin_path Plugin directory.
	 *
	 * @dataProvider dp_test_admin_enqueue_scripts
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_admin_enqueue_scripts( string $min_suffix, string $plugin_path ): void {
		$plugin_url          = 'http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin';
		$plugin_version      = '1.0.0';
		$form_fields         = $this->get_test_general_form_fields();
		$script_path         = $plugin_path . '/assets/js/general.js';
		$style_path          = $plugin_path . '/assets/css/general.css';
		$script_mtime        = '' === $min_suffix && file_exists( $script_path ) ? filemtime( $script_path ) : false;
		$style_mtime         = '' === $min_suffix && file_exists( $style_path ) ? filemtime( $style_path ) : false;
		$script_version      = $plugin_version . ( false === $script_mtime ? '' : '-' . $script_mtime );
		$style_version       = $plugin_version . ( false === $style_mtime ? '' : '-' . $style_mtime );
		$ajax_url            = 'https://test.test/wp-admin/admin-ajax.php';
		$nonce               = 'some_nonce';
		$site_key            = 'some key';
		$check_config_notice =
			'Credentials changed.<br>' .
			'Please complete hCaptcha and check the site config.';

		$settings = Mockery::mock( Settings::class )->makePartial();
		$settings->shouldReceive( 'get' )->with( 'site_key' )->andReturn( $site_key );

		$main = Mockery::mock( Main::class )->makePartial();
		$main->shouldReceive( 'settings' )->andReturn( $settings );

		$subject = Mockery::mock( General::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$this->set_protected_property( $subject, 'form_fields', $form_fields );
		$this->set_protected_property( $subject, 'min_suffix', $min_suffix );

		FunctionMocker::replace(
			'constant',
			static function ( $name ) use ( $plugin_url, $plugin_version, $plugin_path ) {
				if ( 'HCAPTCHA_URL' === $name ) {
					return $plugin_url;
				}

				if ( 'HCAPTCHA_VERSION' === $name ) {
					return $plugin_version;
				}

				if ( 'HCAPTCHA_PATH' === $name ) {
					return $plugin_path;
				}

				return '';
			}
		);

		WP_Mock::userFunction( 'hcaptcha' )->with()->once()->andReturn( $main );

		WP_Mock::userFunction( 'wp_enqueue_script' )
			->with(
				General::DIALOG_HANDLE,
				$plugin_url . "/assets/js/kagg-dialog$min_suffix.js",
				[],
				$plugin_version,
				true
			)
			->once();

		WP_Mock::userFunction( 'wp_enqueue_script' )
			->with(
				General::HANDLE,
				$plugin_url . "/assets/js/general$min_suffix.js",
				[ 'jquery', 'lodash', General::DIALOG_HANDLE ],
				$script_version,
				true
			)
			->once();

		WP_Mock::userFunction( 'admin_url' )
			->with( 'admin-ajax.php' )
			->andReturn( $ajax_url )
			->once();

		WP_Mock::userFunction( 'wp_create_nonce' )
			->with( General::CHECK_CONFIG_ACTION )
			->andReturn( $nonce )
			->once();

		WP_Mock::userFunction( 'wp_localize_script' )
			->with(
				General::HANDLE,
				General::OBJECT,
				[
					'ajaxUrl'                              => $ajax_url,
					'checkConfigAction'                    => General::CHECK_CONFIG_ACTION,
					'checkConfigNonce'                     => $nonce,
					'modeLive'                             => General::MODE_LIVE,
					'modeTestPublisher'                    => General::MODE_TEST_PUBLISHER,
					'modeTestEnterpriseSafeEndUser'        => General::MODE_TEST_ENTERPRISE_SAFE_END_USER,
					'modeTestEnterpriseBotDetected'        => General::MODE_TEST_ENTERPRISE_BOT_DETECTED,
					'siteKey'                              => $site_key,
					'modeTestPublisherSiteKey'             => General::MODE_TEST_PUBLISHER_SITE_KEY,
					'modeTestEnterpriseSafeEndUserSiteKey' => General::MODE_TEST_ENTERPRISE_SAFE_END_USER_SITE_KEY,
					'modeTestEnterpriseBotDetectedSiteKey' => General::MODE_TEST_ENTERPRISE_BOT_DETECTED_SITE_KEY,
					'badJSONError'                         => 'Bad JSON',
					'validJSON'                            => 'Valid JSON',
					'invalidJSON'                          => 'Invalid JSON',
					'configMustBeObject'                   => 'Config Params must be a JSON object.',
					'unsavedChanges'                       => 'Unsaved changes',
					'lastValidPreview'                     => 'Showing the last valid config.',
					'activeState'                          => 'Active',
					'detailsState'                         => 'Details',
					'disabledState'                        => 'Disabled',
					'errorState'                           => 'Error',
					'focusState'                           => 'Focus',
					'hoverState'                           => 'Hover',
					'mainState'                            => 'Main',
					'reportState'                          => 'Report',
					'selectedState'                        => 'Selected',
					'hexValue'                             => 'hex value',
					'checkConfigNotice'                    => $check_config_notice,
					'checkingConfigMsg'                    => 'Checking site config...',
					'completeHCaptchaTitle'                => 'Please complete the hCaptcha.',
					'completeHCaptchaContent'              => 'Before checking the site config, please complete the Active hCaptcha in the current section.',
					'OKBtnText'                            => 'OK',
					'configuredAntiSpamProviders'          => [],
				]
			)
			->once();

		WP_Mock::userFunction( 'wp_enqueue_style' )
			->with(
				General::DIALOG_HANDLE,
				$plugin_url . "/assets/css/kagg-dialog$min_suffix.css",
				[],
				$plugin_version
			)
			->once();

		WP_Mock::userFunction( 'wp_enqueue_style' )
			->with(
				General::HANDLE,
				$plugin_url . "/assets/css/general$min_suffix.css",
				[
					PluginSettingsBase::PREFIX . '-' . SettingsBase::HANDLE,
					General::DIALOG_HANDLE,
				],
				$style_version
			)
			->once();

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Missing asset timestamps intentionally warn.
		set_error_handler(
			static function () {
				return true;
			}
		);

		try {
			$subject->admin_enqueue_scripts();
		} finally {
			restore_error_handler();
		}
	}

	/**
	 * Asset version cases.
	 *
	 * @return array
	 */
	public function dp_test_admin_enqueue_scripts(): array {
		return [
			'minified assets'       => [ '.min', HCAPTCHA_TEST_PATH ],
			'source assets'         => [ '', HCAPTCHA_TEST_PATH ],
			'missing source assets' => [ '', HCAPTCHA_TEST_PATH . '/missing' ],
		];
	}

	/**
	 * Test settings_fields().
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_settings_fields(): void {
		$fields = [
			'text' => [ 'some_class', 'some_method' ],
		];

		$subject = Mockery::mock( General::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$method = 'settings_fields';

		$expected             = $fields;
		$expected['hcaptcha'] = [ $subject, 'print_hcaptcha_field' ];

		self::assertSame( $expected, $subject->$method( $fields ) );
	}

	/**
	 * Test checkbox helper styles keep the icons beside their labels.
	 */
	public function test_checkbox_helper_styles(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$styles = file_get_contents( dirname( __DIR__, 4 ) . '/assets/css/advanced.css' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$base_styles = file_get_contents( dirname( __DIR__, 4 ) . '/assets/css/settings-base.css' );

		self::assertIsString( $styles );
		self::assertIsString( $base_styles );
		self::assertStringContainsString(
			".hcaptcha-section-statistics + table tbody tr.hcaptcha-advanced-statistics td {\n\twidth: max-content;\n\tmin-width: 0;\n}",
			$styles
		);
		self::assertStringContainsString(
			".hcaptcha-section-statistics + table tbody tr.hcaptcha-advanced-statistics .helper-content {\n\tmax-width: calc(100vw - 40px);\n\twhite-space: normal;\n\toverflow-wrap: anywhere;",
			$styles
		);
		self::assertStringContainsString(
			"#hcaptcha-options .helper:hover .helper-content,\n#hcaptcha-options .helper:focus-within .helper-content {",
			$base_styles
		);
	}

	/**
	 * Test field_callback() routes Config Params to the theme editor.
	 */
	public function test_field_callback_config_params(): void {
		$arguments = [
			'field_id' => 'config_params',
		];
		$subject   = Mockery::mock( General::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$subject->shouldReceive( 'print_theme_editor_field' )->with( $arguments )->once();

		$subject->field_callback( $arguments );
	}

	/**
	 * Test non-editor fields use the base callback.
	 */
	public function test_field_callback_other_field(): void {
		$subject = Mockery::mock( General::class )->makePartial();

		ob_start();
		$subject->field_callback( [] );
		self::assertSame( '', ob_get_clean() );
	}

	/**
	 * Test print_theme_editor_field() normalizes textarea arguments.
	 */
	public function test_print_theme_editor_field_normalizes_textarea_arguments(): void {
		$arguments = [
			'field_id' => 'config_params',
		];

		$plugin_url = 'https://test.test/wp-content/plugins/hcaptcha-wordpress-plugin';
		$settings   = Mockery::mock( Settings::class )->makePartial();
		$main       = Mockery::mock( Main::class )->makePartial();
		$subject    = Mockery::mock( General::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$settings->shouldReceive( 'get_default_theme' )->with()->once()->andReturn( [] );
		$settings->shouldReceive( 'get_license' )->with()->once()->andReturn( 'pro' );
		$main->shouldReceive( 'settings' )->with()->once()->andReturn( $settings );
		$subject->shouldReceive( 'print_textarea_field' )
			->with(
				Mockery::on(
					static function ( array $textarea_arguments ): bool {
						return false === $textarea_arguments['disabled'] &&
							'config_params' === $textarea_arguments['field_id'] &&
							'' === $textarea_arguments['placeholder'];
					}
				)
			)
			->once();

		WP_Mock::userFunction( 'hcaptcha' )->with()->once()->andReturn( $main );
		WP_Mock::userFunction( 'wp_json_encode' )->with( [] )->once()->andReturn( '{}' );
		FunctionMocker::replace(
			'constant',
			static function ( $name ) use ( $plugin_url ) {
				return 'HCAPTCHA_URL' === $name ? $plugin_url : '';
			}
		);

		ob_start();
		$subject->print_theme_editor_field( $arguments );
		$output = ob_get_clean();

		self::assertStringContainsString( $plugin_url . '/assets/images/hcaptcha-div-logo.svg', $output );
		self::assertStringContainsString( $plugin_url . '/assets/images/hcaptcha-div-logo-white.svg', $output );
		self::assertStringContainsString( $plugin_url . '/assets/images/hcaptcha-icon.svg', $output );
		self::assertStringNotContainsString( 'Edit colors visually or work with the complete config JSON.', $output );
		self::assertStringNotContainsString( 'Saved config', $output );
		self::assertStringNotContainsString( 'Changes are saved with the General settings.', $output );
		self::assertStringContainsString( 'Open', $output );
		self::assertStringContainsString( 'Approximate challenge preview.', $output );
		self::assertStringContainsString( '<br>', $output );
		self::assertStringContainsString( 'The real widget in Keys also updates live.', $output );
		self::assertStringContainsString( 'Enable Custom Themes for live preview.', $output );
		self::assertStringContainsString( 'data-theme-editor-preview-only="false"', $output );
		self::assertSame( 4, substr_count( $output, 'role="tabpanel"' ) );
		foreach ( [ 'widget', 'challenge' ] as $view ) {
			self::assertStringContainsString( 'aria-controls="hcaptcha-theme-' . $view . '"', $output );
			self::assertStringContainsString( 'aria-labelledby="hcaptcha-theme-' . $view . '-tab"', $output );
		}
		self::assertStringContainsString( 'data-theme-editor-recovery role="alert" hidden', $output );
		self::assertStringContainsString( 'data-theme-editor-restore', $output );
		self::assertStringNotContainsString( 'Preview only.', $output );
	}

	/**
	 * Test print_theme_editor_field() in preview-only mode.
	 */
	public function test_print_theme_editor_field_preview_only(): void {
		$arguments = [
			'field_id' => 'config_params',
		];

		$plugin_url = 'https://test.test/wp-content/plugins/hcaptcha-wordpress-plugin';
		$settings   = Mockery::mock( Settings::class )->makePartial();
		$main       = Mockery::mock( Main::class )->makePartial();
		$subject    = Mockery::mock( General::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$settings->shouldReceive( 'get_default_theme' )->with()->once()->andReturn( [] );
		$settings->shouldReceive( 'get_license' )->with()->once()->andReturn( 'free' );
		$main->shouldReceive( 'settings' )->with()->once()->andReturn( $settings );
		$subject->shouldReceive( 'print_textarea_field' )->with( Mockery::type( 'array' ) )->once();

		WP_Mock::userFunction( 'hcaptcha' )->with()->once()->andReturn( $main );
		WP_Mock::userFunction( 'wp_json_encode' )->with( [] )->once()->andReturn( '{}' );
		FunctionMocker::replace(
			'constant',
			static function ( $name ) use ( $plugin_url ) {
				return 'HCAPTCHA_URL' === $name ? $plugin_url : '';
			}
		);

		ob_start();
		$subject->print_theme_editor_field( $arguments );
		$output = ob_get_clean();

		self::assertStringContainsString( 'data-theme-editor-preview-only="true"', $output );
		self::assertStringContainsString( 'Preview only.', $output );
		self::assertStringContainsString( 'changes are shown only in the preview and are not saved.', $output );
		self::assertStringContainsString( 'Changes are shown in this preview only.', $output );
		self::assertStringNotContainsString( 'The real widget in Keys also updates live.', $output );
		self::assertStringNotContainsString( 'Enable Custom Themes for live preview.', $output );
		self::assertStringNotContainsString( 'Show real hCaptcha', $output );
	}

	/**
	 * Test print_hcaptcha_field().
	 */
	public function test_print_hcaptcha_field(): void {
		$size      = 'invisible';
		$hcap_form = '<div class="h-captcha"></div>';
		$main      = Mockery::mock( Main::class )->makePartial();
		$settings  = Mockery::mock( Settings::class )->makePartial();
		$subject   = Mockery::mock( General::class )->makePartial();
		$expected  = "$hcap_form		<div id=\"hcaptcha-invisible-notice\" style=\"display: block\">
			<p>
				hCaptcha is in invisible mode.			</p>
		</div>
		";

		$settings->shouldReceive( 'get' )->with( 'size' )->andReturn( $size );
		$main->shouldReceive( 'settings' )->andReturn( $settings );

		WP_Mock::userFunction( 'hcaptcha' )->with()->once()->andReturn( $main );

		FunctionMocker::replace(
			'\HCaptcha\Helpers\HCaptcha::form_display',
			static function () use ( $hcap_form ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo $hcap_form;
			}
		);

		ob_start();
		$subject->print_hcaptcha_field();
		$output = ob_get_clean();

		self::assertSame( $expected, $output );
	}

	/**
	 * Test check_config().
	 *
	 * @param string      $ajax_mode            Submitted mode.
	 * @param string|null $hcaptcha_response    Some response.
	 * @param string|null $ajax_secret_key      Submitted secret key.
	 * @param string|null $expected_secret_key  Secret used for verification.
	 * @param string      $stored_license       Previously saved Live license level.
	 * @param string|null $expected_license     Expected saved Live license level.
	 *
	 * @dataProvider dp_test_check_config
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_check_config(
		string $ajax_mode,
		?string $hcaptcha_response,
		?string $ajax_secret_key,
		?string $expected_secret_key,
		string $stored_license,
		?string $expected_license
	): void {
		$ajax_site_key = 'some-site-key';
		$result1       = [
			'features' => [ 'custom_theme' => true ],
		];
		$subject       = Mockery::mock( General::class )->makePartial();

		$_POST['mode']      = $ajax_mode;
		$_POST['siteKey']   = $ajax_site_key;
		$_POST['secretKey'] = $ajax_secret_key;

		if ( $hcaptcha_response ) {
			$_POST['h-captcha-response'] = $hcaptcha_response;
		}

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get' )->with( 'license' )->andReturn( $stored_license );

		if ( null === $expected_license ) {
			$subject->shouldNotReceive( 'update_option' );
		} else {
			$subject->shouldReceive( 'update_option' )->with( 'license', $expected_license )->once();
			$subject->shouldReceive( 'is_network_wide' )->once()->andReturn( false );
		}

		FunctionMocker::replace( '\HCaptcha\Helpers\API::verify_request' );

		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::passthruFunction( 'sanitize_text_field' );
		WP_Mock::userFunction( 'check_ajax_referer' )->with( General::CHECK_CONFIG_ACTION, 'nonce', false )->once()
			->andReturn( true );
		WP_Mock::userFunction( 'current_user_can' )->with( 'manage_options' )->once()->andReturn( true );
		WP_Mock::userFunction( 'hcap_check_site_config' )->with()->once()->andReturn( $result1 );
		WP_Mock::userFunction( 'wp_send_json_success' )->with( 'Site config is valid. Save your changes.' )->once();

		$subject->check_config();

		if ( General::MODE_LIVE !== $ajax_mode ) {
			return;
		}

		$secret_filter = $this->get_protected_property( WP_Mock::onFilterAdded( 'hcap_secret_key' ), 'callback' );

		self::assertIsCallable( $secret_filter );
		self::assertSame( $expected_secret_key, $secret_filter( 'stored-secret-key' ) );
	}

	/**
	 * Test check_config() with a site config error.
	 */
	public function test_check_config_with_site_config_error(): void {
		$error   = 'some error';
		$subject = Mockery::mock( General::class )->makePartial();

		$_POST['mode']      = General::MODE_LIVE;
		$_POST['siteKey']   = 'some-site-key';
		$_POST['secretKey'] = 'some-secret-key';

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldNotReceive( 'update_option' );

		WP_Mock::passthruFunction( 'sanitize_text_field' );
		WP_Mock::userFunction( 'check_ajax_referer' )->with( General::CHECK_CONFIG_ACTION, 'nonce', false )->once()
			->andReturn( true );
		WP_Mock::userFunction( 'current_user_can' )->with( 'manage_options' )->once()->andReturn( true );
		WP_Mock::userFunction( 'hcap_check_site_config' )->with()->once()->andReturn( [ 'error' => $error ] );
		WP_Mock::userFunction( 'wp_send_json_error' )->with( 'Site configuration error: ' . $error )->once();
		WP_Mock::userFunction( 'wp_send_json_success' )->never();

		$subject->check_config();
	}

	/**
	 * Test check_config() with a siteverify error.
	 */
	public function test_check_config_with_siteverify_error(): void {
		$error   = 'some verify error';
		$subject = Mockery::mock( General::class )->makePartial();

		$_POST['mode']               = General::MODE_LIVE;
		$_POST['siteKey']            = 'some-site-key';
		$_POST['secretKey']          = 'some-secret-key';
		$_POST['h-captcha-response'] = 'some-response';

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldNotReceive( 'update_option' );

		FunctionMocker::replace( '\HCaptcha\Helpers\API::verify_request', $error );

		WP_Mock::passthruFunction( 'wp_unslash' );
		WP_Mock::passthruFunction( 'sanitize_text_field' );
		WP_Mock::userFunction( 'check_ajax_referer' )->with( General::CHECK_CONFIG_ACTION, 'nonce', false )->once()
			->andReturn( true );
		WP_Mock::userFunction( 'current_user_can' )->with( 'manage_options' )->once()->andReturn( true );
		WP_Mock::userFunction( 'hcap_check_site_config' )->with()->once()->andReturn(
			[ 'features' => [ 'custom_theme' => true ] ]
		);
		WP_Mock::userFunction( 'wp_send_json_error' )->with( $error )->once();
		WP_Mock::userFunction( 'wp_send_json_success' )->never();

		$subject->check_config();
	}

	/**
	 * Data provider for test_check_config().
	 *
	 * @return array
	 */
	public function dp_test_check_config(): array {
		return [
			'No response'         => [ General::MODE_LIVE, null, 'some-secret-key', 'some-secret-key', 'free', 'pro' ],
			'Some response'       => [ General::MODE_LIVE, 'some-response', 'some-secret-key', 'some-secret-key', 'free', 'pro' ],
			'Blank secret'        => [ General::MODE_LIVE, 'some-response', '', 'stored-secret-key', 'free', 'pro' ],
			'Missing secret'      => [ General::MODE_LIVE, 'some-response', null, 'stored-secret-key', 'free', 'pro' ],
			'Existing Enterprise' => [
				General::MODE_LIVE,
				'some-response',
				'some-secret-key',
				'some-secret-key',
				'enterprise',
				'enterprise',
			],
			'Test Enterprise'     => [
				General::MODE_TEST_ENTERPRISE_SAFE_END_USER,
				'some-response',
				'some-secret-key',
				null,
				'free',
				null,
			],
		];
	}

	/**
	 * Test maybe_send_stats().
	 *
	 * @param bool $stats     New stats value.
	 * @param bool $old_stats Old stats value.
	 * @param bool $expected  Stats to be sent.
	 *
	 * @dataProvider dp_test_maybe_send_stats
	 */
	public function test_maybe_send_stats( bool $stats, bool $old_stats, bool $expected ): void {
		$value['statistics'][0]     = $stats ? 'on' : 'off';
		$old_value['statistics'][0] = $old_stats ? 'on' : 'off';

		$subject = Mockery::mock( General::class )->makePartial();

		if ( $expected ) {
			WP_Mock::expectAction( 'hcap_send_plugin_stats', [ true ] );
		} else {
			WP_Mock::userFunction( 'do_action' )->with( 'hcap_send_plugin_stats' )->never();
		}

		self::assertSame( $value, $subject->maybe_send_stats( $value, $old_value ) );
	}

	/**
	 * Data provider for test_maybe_send_stats().
	 *
	 * @return array
	 */
	public function dp_test_maybe_send_stats(): array {
		return [
			'No stats'   => [ false, false, false ],
			'Turned on'  => [ true, false, true ],
			'Turned off' => [ false, true, false ],
			'Already on' => [ true, true, false ],
		];
	}

	/**
	 * Mock the site-local settings owner for onboarding requests.
	 *
	 * @param General $tab General tab.
	 */
	private function mock_onboarding_settings( General $tab ): void {
		$tab->shouldReceive( 'is_network_wide' )->once()->andReturn( false );

		$settings = Mockery::mock( Settings::class );
		$settings->shouldReceive( 'get_tab' )->with( General::class )->once()->andReturn( $tab );

		$main = Mockery::mock( Main::class );
		$main->shouldReceive( 'settings' )->with()->once()->andReturn( $settings );

		WP_Mock::userFunction( 'hcaptcha' )->with()->once()->andReturn( $main );
	}
}
