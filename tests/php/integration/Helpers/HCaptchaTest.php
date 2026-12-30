<?php
/**
 * HCaptchaTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpLanguageLevelInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\Helpers;

use HCaptcha\AutoVerify\AutoVerify;
use HCaptcha\CF7\CF7;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Settings\General;
use HCaptcha\Settings\Integrations;
use HCaptcha\Settings\PluginSettingsBase;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use ReflectionException;
use ReflectionMethod;
use tad\FunctionMocker\FunctionMocker;
use WP_Error;

/**
 * Test HCaptcha class.
 *
 * @group helpers
 * @group helpers-hcaptcha
 */
class HCaptchaTest extends HCaptchaWPTestCase {

	/**
	 * Tear down the test.
	 */
	public function tearDown(): void {
		unset( $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ], $_POST['hcaptcha-widget-id'], $GLOBALS['wp_filters'] );

		hcaptcha()->form_shown = false;

		parent::tearDown();
	}

	/**
	 * Test HCaptcha::form().
	 *
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 */
	public function test_form(): void {
		hcaptcha()->init_hooks();

		self::assertSame( $this->get_hcap_form(), HCaptcha::form() );

		$action = 'some_action';
		$name   = 'some_name';
		$auto   = true;
		$args   = [
			'action' => $action,
			'name'   => $name,
			'auto'   => $auto,
		];
		$id     = [
			'source'  => [ AutoVerify::class ],
			'form_id' => 0,
		];

		self::assertSame(
			$this->get_hcap_form(
				[
					'action' => $action,
					'name'   => $name,
					'auto'   => $auto,
					'id'     => $id,
				]
			),
			HCaptcha::form( $args )
		);
		self::assertStringContainsString( 'name="_wp_http_referer"', HCaptcha::form( $args ) );

		$args['nonce_referer'] = false;
		$without_referer       = HCaptcha::form( $args );
		self::assertStringContainsString( 'name="some_name"', $without_referer );
		self::assertStringNotContainsString( 'name="_wp_http_referer"', $without_referer );
	}

	/**
	 * The widget is inserted as is, even when it has references to the matched pattern.
	 */
	public function test_insert_before(): void {
		$pattern  = '/<(button) type="submit">/';
		$button   = '<button type="submit">';
		$hcaptcha = '<input name="_wp_http_referer" value="/$0/$1/">';

		self::assertSame( 'some form', HCaptcha::insert_before( $pattern, $hcaptcha, 'some form' ) );
		self::assertSame(
			"$hcaptcha$button $hcaptcha$button",
			HCaptcha::insert_before( $pattern, $hcaptcha, "$button $button" )
		);
		self::assertSame(
			"$hcaptcha$button $button",
			HCaptcha::insert_before( $pattern, $hcaptcha, "$button $button", 1 )
		);

		// The form stays when the pattern cannot be applied, for example, to invalid UTF-8.
		self::assertSame( "$button\xff", HCaptcha::insert_before( $pattern . 'u', $hcaptcha, "$button\xff" ) );
	}

	/**
	 * AJAX submission can use the integration's verifier while keeping the old default.
	 */
	public function test_ajax_form_with_explicit_auto_verification_setting(): void {
		$explicit = HCaptcha::form(
			[
				'ajax' => true,
				'auto' => false,
			]
		);

		self::assertStringContainsString( 'data-ajax="true"', $explicit );
		self::assertStringContainsString( 'data-auto="false"', $explicit );

		$implicit = HCaptcha::form( [ 'ajax' => true ] );

		self::assertStringContainsString( 'data-auto="true"', $implicit );
	}

	/**
	 * Test HCaptcha::form_display().
	 *
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 */
	public function test_form_display(): void {
		self::assertFalse( hcaptcha()->form_shown );

		ob_start();
		HCaptcha::form_display();
		self::assertSame( $this->get_hcap_form(), ob_get_clean() );
		self::assertTrue( hcaptcha()->form_shown );

		$action = 'some_action';
		$name   = 'some_name';
		$auto   = true;
		$args   = [
			'action' => $action,
			'name'   => $name,
			'auto'   => $auto,
		];
		$id     = [
			'source'  => [ AutoVerify::class ],
			'form_id' => 0,
		];

		ob_start();
		HCaptcha::form_display( $args );
		self::assertSame(
			$this->get_hcap_form(
				[
					'action' => $action,
					'name'   => $name,
					'auto'   => $auto,
					'id'     => $id,
				]
			),
			ob_get_clean()
		);

		update_option( 'hcaptcha_settings', [ 'size' => 'invisible' ] );

		hcaptcha()->init_hooks();

		ob_start();
		HCaptcha::form_display( $args );
		self::assertSame(
			$this->get_hcap_form(
				[
					'action' => $action,
					'name'   => $name,
					'auto'   => $auto,
					'size'   => 'invisible',
					'id'     => $id,
				]
			),
			ob_get_clean()
		);

		$args['protect'] = false;

		ob_start();
		HCaptcha::form_display( $args );
		self::assertFalse( strpos( ob_get_clean(), '<h-captcha' ) );
	}

	/**
	 * Test the optional invisible hCaptcha disclosure.
	 */
	public function test_form_display_invisible_disclosure(): void {
		$disclosure_class = 'hcaptcha-invisible-disclosure';
		$filter_calls     = 0;

		update_option( 'hcaptcha_settings', [ 'size' => 'invisible' ] );
		hcaptcha()->init_hooks();

		self::assertStringNotContainsString(
			$disclosure_class,
			HCaptcha::form()
		);

		$filter = static function ( $display, array $args, array $widget_params ) use ( &$filter_calls ): bool {
			++$filter_calls;

			self::assertFalse( $display );
			self::assertSame( 'invisible', $args['size'] );
			self::assertSame( 'invisible', $widget_params['size'] );

			return true;
		};

		add_filter( 'hcap_print_invisible_disclosure', $filter, 10, 3 );

		try {
			$form = HCaptcha::form();

			self::assertStringContainsString( $disclosure_class, $form );
			self::assertStringContainsString( 'This site is protected by hCaptcha.<br>Its ', $form );
			self::assertStringContainsString( 'https://www.hcaptcha.com/privacy', $form );
			self::assertStringContainsString( 'https://www.hcaptcha.com/terms', $form );

			$normal_form = HCaptcha::form( [ 'size' => 'normal' ] );

			self::assertStringNotContainsString( $disclosure_class, $normal_form );
			self::assertSame( 1, $filter_calls );
		} finally {
			remove_filter( 'hcap_print_invisible_disclosure', $filter );
		}
	}

	/**
	 * Test documented widget render parameters.
	 */
	public function test_form_display_widget_params(): void {
		$received_args = null;
		$filter        = static function ( array $params, array $args ) use ( &$received_args ): array {
			$received_args                   = $args;
			$params['open-callback']         = 'callbacks.onOpen';
			$params['close-callback']        = 'callbacks.onClose';
			$params['error-callback']        = 'callbacks.onError';
			$params['orientation']           = 'landscape';
			$params['unsupported-parameter'] = 'ignored';

			return $params;
		};

		add_filter( 'hcap_widget_params', $filter, 10, 2 );

		try {
			$form = HCaptcha::form(
				[
					'id'            => [ 'form_id' => 123 ],
					'widget_params' => [
						'hl'                    => 'fr',
						'tabindex'              => -1,
						'callback'              => 'callbacks.onSuccess',
						'expired-callback'      => 'callbacks.onExpired',
						'chalexpired-callback'  => 'callbacks.onChallengeExpired',
						'unsupported-parameter' => 'ignored',
					],
				]
			);
		} finally {
			remove_filter( 'hcap_widget_params', $filter );
		}

		self::assertSame( 123, $received_args['id']['form_id'] );
		self::assertStringContainsString( 'data-hl="fr"', $form );
		self::assertStringContainsString( 'data-tabindex="-1"', $form );
		self::assertStringContainsString( 'data-callback="callbacks.onSuccess"', $form );
		self::assertStringContainsString( 'data-expired-callback="callbacks.onExpired"', $form );
		self::assertStringContainsString( 'data-chalexpired-callback="callbacks.onChallengeExpired"', $form );
		self::assertStringContainsString( 'data-open-callback="callbacks.onOpen"', $form );
		self::assertStringContainsString( 'data-close-callback="callbacks.onClose"', $form );
		self::assertStringContainsString( 'data-error-callback="callbacks.onError"', $form );
		self::assertStringContainsString( 'data-orientation="landscape"', $form );
		self::assertStringNotContainsString( 'unsupported-parameter', $form );

		$form = HCaptcha::form(
			[
				'widget_params' => [
					'tabindex'    => 'not-an-integer',
					'orientation' => 'upside-down',
				],
			]
		);

		self::assertStringNotContainsString( 'data-tabindex=', $form );
		self::assertStringNotContainsString( 'data-orientation=', $form );
	}

	/**
	 * Test form_display() with an explicit honeypot override.
	 */
	public function test_form_display_with_honeypot_override(): void {
		$form = HCaptcha::form( [ 'honeypot' => false ] );

		self::assertStringNotContainsString( 'name="hcap_hp_test"', $form );
		self::assertMatchesRegularExpression( '/name="hcaptcha-widget-id"\s+value="([^"]+)"/', $form );

		preg_match( '/name="hcaptcha-widget-id"\s+value="([^"]+)"/', $form, $matches );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $matches[1];

		self::assertSame(
			[
				'source'   => [],
				'form_id'  => 0,
				'honeypot' => false,
			],
			HCaptcha::get_widget_id()
		);

		$settings             = (array) get_option( 'hcaptcha_settings', [] );
		$settings['honeypot'] = [ '' ];

		update_option( 'hcaptcha_settings', $settings );
		hcaptcha()->init_hooks();

		$form = HCaptcha::form( [ 'honeypot' => true ] );

		self::assertStringContainsString( 'name="hcap_hp_test"', $form );
	}

	/**
	 * Test HCaptcha::form_display() with a delay API event.
	 *
	 * @return void
	 */
	public function test_form_display_with_delay_api_event(): void {
		$delay_api_event_filter = static function () {
			return 'hcap-load-api';
		};

		add_filter( 'hcap_delay_api_event', $delay_api_event_filter );

		try {
			ob_start();
			HCaptcha::form_display();

			self::assertSame(
				$this->get_hcap_form(
					[
						'hcaptcha_class' => 'h-captcha hcaptcha-api-delayed',
					]
				),
				ob_get_clean()
			);
		} finally {
			remove_filter( 'hcap_delay_api_event', $delay_api_event_filter );
		}
	}

	/**
	 * Test that an integration waits for form interaction only when the filter enables it.
	 */
	public function test_form_interaction_requires_opt_in(): void {
		$args = [
			'id' => [
				'source'  => [ 'events-manager/events-manager.php' ],
				'form_id' => 123,
			],
		];

		self::assertStringContainsString( 'class="h-captcha"', HCaptcha::form( $args ) );
		self::assertSame( '', hcaptcha()->get_delay_api_event() );

		add_filter( 'hcap_delay_api_event', '__return_true' );
		try {
			self::assertStringContainsString( 'class="h-captcha hcaptcha-api-delayed"', HCaptcha::form( $args ) );
			self::assertSame( 'hCaptchaFormInteraction', hcaptcha()->get_delay_api_event() );
		} finally {
			remove_filter( 'hcap_delay_api_event', '__return_true' );
		}
	}

	/**
	 * Test HCaptcha::get_widget().
	 *
	 * @return void
	 */
	public function test_get_widget(): void {
		$hcaptcha_widget_id = 'hcaptcha-widget-id';
		$id                 = [
			'source'  => [ 'some source' ],
			'form_id' => 123,
		];

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$encoded_id = base64_encode( wp_json_encode( $id ) );
		$widget_id  = $encoded_id . '-' . $this->get_identity_hash( HCaptcha::HCAPTCHA_WIDGET_ID, $encoded_id );
		$expected   = <<<HTML
		<input
				type="hidden"
				class="$hcaptcha_widget_id"
				name="$hcaptcha_widget_id"
				value="$widget_id">\n\t\t
HTML;

		self::assertSame( $expected, HCaptcha::get_widget( $id ) );
	}

	/**
	 * Rendered identities belong to the site that generated them.
	 *
	 * @param bool $change_blog Change blog identity instead of the site address.
	 * @dataProvider dp_site_identity_context
	 */
	public function test_site_identity_context( bool $change_blog ): void {
		$id        = [
			'source'  => [ 'same/plugin.php' ],
			'form_id' => 17,
		];
		$widget    = HCaptcha::widget_id_value( $id );
		$signature = HCaptcha::get_signature( 'SiteContext', 17, false );
		preg_match( '/name="([^"]+)"\s+value="([^"]+)"/', $signature, $matches );
		self::assertCount( 3, $matches );
		$_POST[ $matches[1] ] = $matches[2];
		self::assertTrue( HCaptcha::is_valid_widget_id_value( $widget ) );
		self::assertTrue( HCaptcha::check_signature( 'SiteContext', 17 ) );
		$blog    = get_current_blog_id();
		$address = get_option( 'home' );
		try {
			if ( $change_blog ) {
				$GLOBALS['blog_id'] = $blog + 1; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Exercise the site context without changing database tables.
			} else {
				update_option( 'home', untrailingslashit( $address ) . '/other-site' );
			}
			self::assertFalse( HCaptcha::is_valid_widget_id_value( $widget ) );
			self::assertFalse( HCaptcha::check_signature( 'SiteContext', 17 ) );
			self::assertTrue( HCaptcha::is_valid_widget_id_value( HCaptcha::widget_id_value( $id ) ) );
		} finally {
			$GLOBALS['blog_id'] = $blog; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original context.
			update_option( 'home', $address );
			unset( $_POST[ $matches[1] ] );
		}
	}

	/**
	 * Separate blog and URL context controls.
	 *
	 * @return array[]
	 */
	public function dp_site_identity_context(): array {
		return [
			'blog context' => [ true ],
			'site address' => [ false ],
		];
	}

	/**
	 * Test HCaptcha::get_signature().
	 *
	 * @return void
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 */
	public function test_get_signature(): void {
		$class_name         = CF7::class;
		$form_id            = 123;
		$hcaptcha_shown     = true;
		$source             = [ 'contact-form-7/wp-contact-form-7.php' ];
		$hcaptcha_signature = 'hcaptcha-signature';

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$name              = $hcaptcha_signature . '-' . base64_encode( $class_name );
		$encoded_signature = $this->get_encoded_signature( $class_name, $source, $form_id, $hcaptcha_shown );
		$expected          = <<<HTML
		<input
				type="hidden"
				class="$hcaptcha_signature"
				name="$name"
				value="$encoded_signature">\n\t\t
HTML;

		self::assertSame( $expected, HCaptcha::get_signature( $class_name, $form_id, $hcaptcha_shown ) );
	}

	/**
	 * Test check_signature().
	 *
	 * @return void
	 */
	public function test_check_signature(): void {
		$const      = HCaptcha::HCAPTCHA_SIGNATURE;
		$class_name = 'SomeClass';
		$form_id    = 'some_id';

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$name = $const . '-' . base64_encode( $class_name );

		// False when no signature.
		self::assertFalse( HCaptcha::check_signature( $class_name, $form_id ) );

		$_POST[ $name ] = $this->get_encoded_signature( $class_name, [], $form_id, true );

		// False when wrong form_id.
		self::assertFalse( HCaptcha::check_signature( $class_name, 'wrong_form_id' ) );

		// Null when hCaptcha shown.
		self::assertNull( HCaptcha::check_signature( $class_name, $form_id ) );

		$_POST[ $name ] = $this->get_encoded_signature( $class_name, [], $form_id, false );

		// True when hCaptcha not shown.
		self::assertTrue( HCaptcha::check_signature( $class_name, $form_id ) );

		unset( $_POST[ $name ] );
	}

	/**
	 * Test check_signature() rejects a widget id replayed as a signature.
	 *
	 * @return void
	 */
	public function test_check_signature_rejects_widget_id(): void {
		$class_name = 'SomeClass';
		$form_id    = 'some_id';

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$name = HCaptcha::HCAPTCHA_SIGNATURE . '-' . base64_encode( $class_name );

		$_POST[ $name ] = HCaptcha::widget_id_value(
			[
				'source'  => [],
				'form_id' => $form_id,
			]
		);

		self::assertFalse( HCaptcha::check_signature( $class_name, $form_id ) );
	}

	/**
	 * Test check_signature() rejects a signature issued for another class.
	 *
	 * @return void
	 */
	public function test_check_signature_rejects_other_class(): void {
		$class_name       = 'SomeClass';
		$other_class_name = 'OtherClass';
		$form_id          = 'some_id';

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$name = HCaptcha::HCAPTCHA_SIGNATURE . '-' . base64_encode( $class_name );

		$_POST[ $name ] = $this->get_encoded_signature( $other_class_name, [], $form_id, false );

		self::assertFalse( HCaptcha::check_signature( $class_name, $form_id ) );
	}

	/**
	 * Test check_signature() rejects a signature without the shown claim.
	 *
	 * @return void
	 */
	public function test_check_signature_rejects_missing_shown_claim(): void {
		$class_name = 'SomeClass';
		$form_id    = 'some_id';
		$id         = [
			'source'  => [],
			'form_id' => $form_id,
		];

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$name = HCaptcha::HCAPTCHA_SIGNATURE . '-' . base64_encode( $class_name );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$encoded_id     = base64_encode( wp_json_encode( $id ) );
		$_POST[ $name ] = $encoded_id . '-' . $this->get_identity_hash( $name, $encoded_id );

		self::assertFalse( HCaptcha::check_signature( $class_name, $form_id ) );
	}

	/**
	 * Test is_protection_enabled().
	 *
	 * @param bool $hash_ok  Hash is not corrupted.
	 * @param bool $filter   Value return by hcap_protect_form filter.
	 * @param bool $expected Expected value.
	 *
	 * @return void
	 * @dataProvider dp_test_is_protection_enabled
	 */
	public function test_is_protection_enabled( bool $hash_ok, bool $filter, bool $expected ): void {
		$id = [
			'source'  => [ 'some source' ],
			'form_id' => 123,
		];

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$encoded_id = base64_encode( wp_json_encode( $id ) );
		$hash       = $this->get_identity_hash( HCaptcha::HCAPTCHA_WIDGET_ID, $encoded_id );

		if ( ! $hash_ok ) {
			$hash = 'broken hash';
		}

		add_filter(
			'hcap_protect_form',
			static function () use ( $filter ) {
				return $filter;
			}
		);

		$_POST['hcaptcha-widget-id'] = $encoded_id . '-' . $hash;

		self::assertSame( $expected, HCaptcha::is_protection_enabled( $id ) );
		self::assertTrue( HCaptcha::is_protection_enabled() );
		self::assertTrue(
			HCaptcha::is_protection_enabled(
				[
					'source'  => $id['source'],
					'form_id' => 456,
				]
			)
		);
	}

	/**
	 * Data provider for test_is_protection_enabled().
	 *
	 * @return array
	 */
	public function dp_test_is_protection_enabled(): array {
		return [
			[ true, true, true ],
			[ true, false, false ],
			[ false, true, true ],
			[ false, false, true ],
		];
	}

	/**
	 * Test get_widget_id().
	 *
	 * @return void
	 */
	public function test_get_widget_id(): void {
		$default_id = [
			'source'  => [],
			'form_id' => 0,
		];
		$id         = [
			'source' => [ 'some source' ],
		];
		$expected   = [
			'source'  => [ 'some source' ],
			'form_id' => 0,
		];
		$hash       = 'some hash';

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$encoded_id = base64_encode( wp_json_encode( $id ) );

		self::assertSame( $default_id, HCaptcha::get_widget_id() );

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = $encoded_id . '-' . $hash;

		self::assertSame( $default_id, HCaptcha::get_widget_id() );

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $id );

		self::assertSame( $expected, HCaptcha::get_widget_id() );
	}

	/**
	 * Test get_hcaptcha_plugin_notice().
	 *
	 * @return void
	 */
	public function test_get_hcaptcha_plugin_notice(): void {
		$expected = [
			'label'       => 'hCaptcha plugin is active',
			'description' => 'When hCaptcha plugin is active and integration is on, hCaptcha settings must be modified on the <a href="http://test.test/wp-admin/options-general.php?page=hcaptcha&#038;tab=general" target="_blank">General settings page</a>.',
		];

		$actual                  = HCaptcha::get_hcaptcha_plugin_notice();
		$expected['description'] = str_replace( [ '&#038;', '&#38;' ], '&amp;', $expected['description'] );
		$actual['description']   = str_replace( [ '&#038;', '&#38;' ], '&amp;', $actual['description'] );

		self::assertSame( $expected, $actual );
	}

	/**
	 * Test get_status_source().
	 *
	 * @return void
	 */
	public function test_get_status_source(): void {
		$main             = hcaptcha();
		$original_modules = $main->modules;

		$main->modules = [
			'WP Core feature' => [
				[ 'wp_status', 'anything' ],
				'',
				[],
			],
			'Some plugin'     => [
				[ 'plugin_status', null ],
				'some-plugin/some-plugin.php',
				[],
			],
			'Multi plugin'    => [
				[ 'multi_status', null ],
				[ 'first/first.php', 'second/second.php' ],
				[],
			],
		];

		self::assertSame( [ 'WordPress' ], HCaptcha::get_status_source( 'wp_status' ) );
		self::assertSame( [ 'some-plugin/some-plugin.php' ], HCaptcha::get_status_source( 'plugin_status' ) );
		self::assertSame( [ 'first/first.php', 'second/second.php' ], HCaptcha::get_status_source( 'multi_status' ) );
		self::assertSame( [], HCaptcha::get_status_source( 'unknown_status' ) );

		$main->modules = $original_modules;
	}

	/**
	 * Test get_source_name().
	 *
	 * @return void
	 */
	public function test_get_source_name(): void {
		$main             = hcaptcha();
		$original_modules = $main->modules;

		$main->init_hooks();

		$integrations = $main->settings()->get_tab( Integrations::class );
		self::assertInstanceOf( Integrations::class, $integrations );
		$integrations->init_form_fields();

		$main->modules = [
			'WP Core feature' => [
				[ 'wp_status', 'anything' ],
				'',
				[],
			],
			'bbPress'         => [
				[ 'bbp_status', null ],
				'bbpress/bbpress.php',
				[],
			],
			'ACF Extended'    => [
				[ 'acfe_status', 'form' ],
				[ 'acf-extended-pro/acf-extended.php', 'acf-extended/acf-extended.php' ],
				[],
			],
		];

		self::assertSame( '', HCaptcha::get_source_name( '' ) );
		self::assertSame( '', HCaptcha::get_source_name( 'not-a-json' ) );
		self::assertSame( 'WP Core', HCaptcha::get_source_name( wp_json_encode( [ 'WordPress' ] ) ) );
		self::assertSame( 'bbPress', HCaptcha::get_source_name( wp_json_encode( [ 'bbpress/bbpress.php' ] ) ) );
		self::assertSame( 'ACF Extended', HCaptcha::get_source_name( wp_json_encode( [ 'acf-extended/acf-extended.php' ] ) ) );
		self::assertSame(
			'unknown/unknown.php,another.php',
			HCaptcha::get_source_name( wp_json_encode( [ 'unknown/unknown.php', 'another.php' ] ) )
		);

		$main->modules = $original_modules;
	}

	/**
	 * Test add_error_message().
	 *
	 * @return void
	 */
	public function test_add_error_message(): void {
		self::AssertEquals( new WP_Error(), HCaptcha::add_error_message( 'some', null ) );

		$errors   = new WP_Error( 'some-code', 'Some message' );
		$expected = clone $errors;

		$expected->add( 'bad-nonce', 'Bad hCaptcha nonce!' );

		self::AssertEquals( $expected, HCaptcha::add_error_message( $errors, 'Bad hCaptcha nonce!' ) );

		$expected = clone $errors;

		$expected->add( 'fail', 'Not a registered hCaptcha error message.' );

		self::AssertEquals( $expected, HCaptcha::add_error_message( $errors, 'Not a registered hCaptcha error message.' ) );
	}

	/**
	 * Test css_display().
	 *
	 * @return void
	 */
	public function test_css_display(): void {
		$css      = '.h-captcha { display: inline-block; }';
		$expected = "<style>\n" . '.h-captcha{display:inline-block}' . "\n</style>\n";

		FunctionMocker::replace(
			'defined',
			static function ( $constant_name ) {
				return 'SCRIPT_DEBUG' === $constant_name;
			}
		);
		FunctionMocker::replace(
			'constant',
			static function ( $constant_name ) {
				return 'SCRIPT_DEBUG' === $constant_name;
			}
		);

		ob_start();

		HCaptcha::css_display( $css, false );

		$css_display = ob_get_clean();

		self::assertSame( $css . "\n", $css_display );

		FunctionMocker::replace(
			'defined',
			static function ( $constant_name ) {
				return 'SCRIPT_DEBUG' !== $constant_name;
			}
		);
		FunctionMocker::replace(
			'constant',
			static function ( $constant_name ) {
				return 'SCRIPT_DEBUG' !== $constant_name;
			}
		);

		ob_start();

		HCaptcha::css_display( $css );

		$css_display = ob_get_clean();

		self::assertSame( $expected, $css_display );
	}

	/**
	 * Test js_display().
	 *
	 * @return void
	 */
	public function test_js_display(): void {
		$js       = <<<'JS'
	const a = 1;
	console.log( a );
JS;
		$expected = "const a=1;console.log(a)\n";

		// Not wrapped.
		ob_start();
		HCaptcha::js_display( $js, false );
		self::assertSame( $expected, ob_get_clean() );

		$expected_wrapped = "<script>\n" . $expected . "</script>\n";

		// Wrapped.
		ob_start();
		HCaptcha::js_display( $js );
		self::assertSame( $expected_wrapped, ob_get_clean() );

		// Not minified.
		FunctionMocker::replace(
			'defined',
			static function ( $constant_name ) {
				return 'SCRIPT_DEBUG' === $constant_name;
			}
		);
		FunctionMocker::replace(
			'constant',
			static function ( $name ) {
				return 'SCRIPT_DEBUG' === $name;
			}
		);

		ob_start();
		HCaptcha::js_display( $js, false );
		self::assertSame( $js . "\n", ob_get_clean() );
	}

	/**
	 * Test get_hcap_locale().
	 *
	 * @param string $locale   Locale.
	 * @param string $expected Expected value.
	 *
	 * @return void
	 * @dataProvider dp_test_get_hcap_locale
	 */
	public function test_get_hcap_locale( string $locale, string $expected ): void {
		add_filter(
			'locale',
			static function () use ( $locale ) {
				return $locale;
			}
		);

		self::assertSame( $expected, HCaptcha::get_hcap_locale() );
	}

	/**
	 * Data provider for test_get_hcap_locale().
	 *
	 * @return array
	 */
	public function dp_test_get_hcap_locale(): array {
		return [
			[ 'en', 'en' ],
			[ 'en_US', 'en' ],
			[ 'en_UK', 'en' ],
			[ 'zh_CN', 'zh-CN' ],
			[ 'zh_SG', 'zh' ],
			[ 'bal', 'ca' ],
			[ 'hat', 'ht' ],
			[ 'hau', 'ha' ],
			[ 'kir', 'ky' ],
			[ 'me_ME', 'me' ],
			[ 'pt_BR', 'pt-BR' ],
			[ 'some', '' ],
		];
	}

	/**
	 * Test add_type_module().
	 *
	 * @return void
	 */
	public function test_add_type_module(): void {
		self::assertSame(
			'<script type="module" id="some-id">...</script>',
			HCaptcha::add_type_module( '<script id="some-id">...</script>' )
		);
		self::assertSame(
			'<script type="module" id="some-id">...</script>',
			HCaptcha::add_type_module( '<script type="text/javascript" id="some-id">...</script>' )
		);
	}
	/**
	 * Test form_display() signature hook.
	 *
	 * @return void
	 */
	public function test_form_display_signature_hook(): void {
		$received_args = null;
		$callback      = static function ( array $args ) use ( &$received_args ) {
			$received_args = $args;
		};

		add_action( 'hcap_signature_test', $callback );

		try {
			ob_start();
			HCaptcha::form_display(
				[
					'sign'    => 'test',
					'protect' => false,
				]
			);
			ob_get_clean();
		} finally {
			remove_action( 'hcap_signature_test', $callback );
		}

		self::assertIsArray( $received_args );
		self::assertSame( 'test', $received_args['sign'] );
	}

	/**
	 * Test form_display() falls back to saved theme and size.
	 *
	 * @return void
	 */
	public function test_form_display_invalid_theme_and_size_fallback(): void {
		update_option(
			'hcaptcha_settings',
			[
				'theme' => 'dark',
				'size'  => 'compact',
			]
		);
		hcaptcha()->init_hooks();

		ob_start();
		HCaptcha::form_display(
			[
				'theme' => 'wrong-theme',
				'size'  => 'wrong-size',
			]
		);
		$form = ob_get_clean();

		self::assertStringContainsString( 'data-theme="dark"', $form );
		self::assertStringContainsString( 'data-size="compact"', $form );
	}

	/**
	 * Test original protected get_hp_name().
	 *
	 * @return void
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_get_hp_name(): void {
		$method = new ReflectionMethod( HCaptcha::class, 'get_hp_name' );

		FunctionMocker::tearDown();
		$method->setAccessible( true );

		try {
			$name = $method->invoke( null );
		} finally {
			$method->setAccessible( false );
			FunctionMocker::setUp();
			FunctionMocker::replace( '\HCaptcha\Helpers\HCaptcha::get_hp_name', 'hcap_hp_test' );
		}

		self::assertStringStartsWith( 'hcap_hp_', $name );
	}

	/**
	 * Test check_signature() with a mismatched source.
	 *
	 * @return void
	 */
	public function test_check_signature_source_mismatch(): void {
		$class_name = CF7::class;
		$form_id    = 123;

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$name = HCaptcha::HCAPTCHA_SIGNATURE . '-' . base64_encode( $class_name );

		$_POST[ $name ] = $this->get_encoded_signature( $class_name, [ 'wrong/source.php' ], $form_id, true );

		self::assertFalse( HCaptcha::check_signature( $class_name, $form_id ) );
	}

	/**
	 * Test get_source_name() when the integrations' tab is unavailable.
	 *
	 * @return void
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_get_source_name_without_integrations(): void {
		$main              = hcaptcha();
		$original_modules  = $main->modules;
		$original_settings = $this->get_protected_property( $main, 'settings' );

		$main->modules = [
			'bbPress' => [
				[ 'bbp_status', null ],
				'bbpress/bbpress.php',
				[],
			],
		];

		$this->set_protected_property( $main, 'settings', null );

		try {
			self::assertSame(
				'bbpress/bbpress.php',
				HCaptcha::get_source_name( wp_json_encode( [ 'bbpress/bbpress.php' ] ) )
			);
		} finally {
			$this->set_protected_property( $main, 'settings', $original_settings );
			$main->modules = $original_modules;
		}
	}

	/**
	 * Test save_license_level().
	 *
	 * @return void
	 */
	public function test_save_license_level(): void {
		update_option(
			PluginSettingsBase::OPTION_NAME,
			[
				'license'    => 'old',
				'mode'       => General::MODE_TEST_ENTERPRISE_SAFE_END_USER,
				'secret_key' => 'live-secret-key',
				'site_key'   => 'live-site-key',
			]
		);
		hcaptcha()->settings()->init();

		$this->save_license_level_with_response( new WP_Error( 'remote-error', 'Remote failed.' ) );

		self::assertSame( 'old', get_option( PluginSettingsBase::OPTION_NAME )['license'] );

		$this->save_license_level_with_response(
			[
				'body' => wp_json_encode(
					[
						'pass'     => true,
						'features' => [ 'custom_theme' => false ],
					]
				),
			]
		);

		self::assertSame( 'free', get_option( PluginSettingsBase::OPTION_NAME )['license'] );

		$this->save_license_level_with_response(
			[
				'body' => wp_json_encode(
					[
						'pass'     => true,
						'features' => [ 'custom_theme' => true ],
					]
				),
			]
		);

		self::assertSame( 'pro', get_option( PluginSettingsBase::OPTION_NAME )['license'] );

		$option            = get_option( PluginSettingsBase::OPTION_NAME );
		$option['license'] = 'enterprise';

		update_option( PluginSettingsBase::OPTION_NAME, $option );

		$this->save_license_level_with_response(
			[
				'body' => wp_json_encode(
					[
						'pass'     => true,
						'features' => [ 'custom_theme' => true ],
					]
				),
			]
		);

		self::assertSame( 'enterprise', get_option( PluginSettingsBase::OPTION_NAME )['license'] );
	}

	/**
	 * Test save_license_level() without Live keys.
	 *
	 * @return void
	 */
	public function test_save_license_level_without_live_keys(): void {
		foreach (
			[
				[ '', '' ],
				[ 'live-site-key', '' ],
				[ '', 'live-secret-key' ],
			] as [ $site_key, $secret_key ]
		) {
			update_option(
				PluginSettingsBase::OPTION_NAME,
				[
					'license'    => 'enterprise',
					'mode'       => General::MODE_TEST_ENTERPRISE_SAFE_END_USER,
					'secret_key' => $secret_key,
					'site_key'   => $site_key,
				]
			);
			hcaptcha()->settings()->init();

			HCaptcha::save_license_level();

			self::assertSame( 'free', get_option( PluginSettingsBase::OPTION_NAME )['license'] );
		}
	}

	/**
	 * Save license level with a mocked HTTP response.
	 *
	 * @param array|WP_Error $response HTTP response.
	 *
	 * @return void
	 */
	private function save_license_level_with_response( $response ): void {
		$filter = static function () use ( $response ) {
			return $response;
		};

		add_filter( 'pre_http_request', $filter );

		try {
			HCaptcha::save_license_level();
		} finally {
			remove_filter( 'pre_http_request', $filter );
		}
	}
}
