<?php
/**
 * OptionsScreenTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\Settings;

use HCaptcha\Settings\Advanced;
use HCaptcha\Settings\AntiSpamPage;
use HCaptcha\Settings\General;
use HCaptcha\Settings\Integrations;
use HCaptcha\Settings\PluginSettingsBase;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use ReflectionException;
use tad\FunctionMocker\FunctionMocker;

/**
 * Test saving settings through the WordPress options.php screen.
 *
 * @group settings
 */
class OptionsScreenTest extends HCaptchaWPTestCase {

	/**
	 * Setup test.
	 */
	public function setUp(): void {
		parent::setUp();

		// The parent adds fields of the Anti-Spam tab to the General one, without the arguments needed to show them.
		add_filter(
			'hcap_form_fields',
			static function ( $form_fields, $instance ) {
				return $instance instanceof General ?
					array_diff_key( $form_fields, array_flip( [ 'set_min_submit_time', 'honeypot' ] ) ) :
					$form_fields;
			},
			20,
			2
		);
	}

	/**
	 * Tear down test.
	 */
	public function tearDown(): void {
		unregister_setting( 'hcaptcha_group', PluginSettingsBase::OPTION_NAME );
		unset( $GLOBALS['current_screen'] );

		parent::tearDown();
	}

	/**
	 * The options.php screen saves only settings registered in the same request.
	 *
	 * @param string $classname Class name of the tab.
	 *
	 * @dataProvider dp_test_tab_is_saved
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_tab_is_saved( string $classname ): void {
		self::assertArrayNotHasKey( 'hcaptcha_group', option_update_filter( [] ) );

		$this->submit_tab( $classname );

		self::assertSame( [ PluginSettingsBase::OPTION_NAME ], option_update_filter( [] )['hcaptcha_group'] ?? [] );
	}

	/**
	 * Data provider for test_tab_is_saved().
	 *
	 * @return array
	 */
	public function dp_test_tab_is_saved(): array {
		return [
			'General'      => [ General::class ],
			'Integrations' => [ Integrations::class ],
			'Anti-Spam'    => [ AntiSpamPage::class ],
			'Advanced'     => [ Advanced::class ],
		];
	}

	/**
	 * Without a MaxMind key, the country lists are disabled and absent from the form, so saving must keep them.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_saving_keeps_disabled_fields(): void {
		update_option(
			PluginSettingsBase::OPTION_NAME,
			[
				'blacklisted_countries' => [ 'AQ' ],
				'maxmind_key'           => '',
			]
		);

		$this->submit_tab( AntiSpamPage::class );

		update_option( PluginSettingsBase::OPTION_NAME, [ 'blacklisted_ips' => '7.7.7.7' ] );

		$saved = get_option( PluginSettingsBase::OPTION_NAME );

		self::assertSame( '7.7.7.7', $saved['blacklisted_ips'] );
		self::assertSame( [ 'AQ' ], $saved['blacklisted_countries'] );
	}

	/**
	 * A form changes only the fields of its tab, but other plugins can save any settings in the admin.
	 *
	 * @param string $screen   Admin screen.
	 * @param array  $expected Expected settings of the other tabs.
	 *
	 * @dataProvider dp_test_fields_of_other_tabs
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_fields_of_other_tabs( string $screen, array $expected ): void {
		$old_settings = [
			'size'      => 'normal',
			'honeypot'  => [],
			'wp_status' => [ 'comment' ],
		];

		update_option( PluginSettingsBase::OPTION_NAME, $old_settings );
		$this->submit_tab( General::class, $screen );
		update_option(
			PluginSettingsBase::OPTION_NAME,
			array_merge(
				get_option( PluginSettingsBase::OPTION_NAME ),
				[
					'size'      => 'compact',
					'honeypot'  => [ 'on' ],
					'wp_status' => [ 'comment', 'login' ],
					'api_host'  => 'direct.example',
				]
			)
		);

		$saved = get_option( PluginSettingsBase::OPTION_NAME );

		self::assertSame( 'compact', $saved['size'] );
		self::assertSame( $expected, array_intersect_key( $saved, $expected ) );
		// The hosts need Enterprise rights in any case.
		self::assertArrayNotHasKey( 'api_host', $saved );
	}

	/**
	 * Data provider for test_fields_of_other_tabs().
	 *
	 * @return array
	 */
	public function dp_test_fields_of_other_tabs(): array {
		return [
			'form of the General tab' => [
				'options',
				[
					'honeypot'  => [],
					'wp_status' => [ 'comment' ],
				],
			],
			'page of another plugin'  => [
				'settings_page_other-plugin',
				[
					'honeypot'  => [ 'on' ],
					'wp_status' => [ 'comment', 'login' ],
				],
			],
		];
	}

	/**
	 * Load the settings as options.php does after submitting the form of a tab.
	 *
	 * @param string $classname Class name of the tab.
	 * @param string $screen    Admin screen.
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	private function submit_tab( string $classname, string $screen = 'options' ): void {
		$tab     = hcaptcha()->settings()->get_tab( $classname );
		$page    = $this->set_method_accessibility( $tab, 'option_page' )->invoke( $tab );
		$referer = '/wp-admin/admin.php?page=' . $page;

		FunctionMocker::replace(
			'filter_input',
			static function ( $type, $name ) use ( $referer ) {
				return INPUT_POST === $type && '_wp_http_referer' === $name ? $referer : null;
			}
		);

		// The first call makes this request an admin one, the second fires the hooks of the tab.
		set_current_screen( $screen );
		hcaptcha()->settings()->init();
		set_current_screen( $screen );
	}
}
