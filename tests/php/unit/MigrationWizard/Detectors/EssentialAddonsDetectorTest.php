<?php
/**
 * EssentialAddonsDetector tests.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Tests\Unit\MigrationWizard\Detectors;

use HCaptcha\MigrationWizard\Detectors\EssentialAddonsDetector;
use HCaptcha\Tests\Unit\HCaptchaTestCase;
use WP_Mock;

/**
 * Test detection in saved Elementor widgets.
 *
 * @group migration-wizard
 */
class EssentialAddonsDetectorTest extends HCaptchaTestCase {
	/**
	 * Set up the WordPress cache functions used by each scan.
	 */
	public function setUp(): void {
		parent::setUp();

		WP_Mock::userFunction( 'wp_using_ext_object_cache' )->andReturn( false );
		WP_Mock::userFunction( 'wp_cache_delete' );
	}

	/** A v3 site key alone does not make a hidden registration form available. */
	public function test_hidden_registration(): void {
		WP_Mock::userFunction( 'get_post_types' )->andReturn( [ 'page' ] );
		WP_Mock::userFunction( 'get_posts' )->andReturn( [ 42 ] );
		WP_Mock::userFunction( 'get_option' )->andReturnUsing(
			static function ( $key ) {
				return in_array( $key, [ 'eael_recaptcha_sitekey_v3', 'users_can_register' ], true );
			}
		);
		WP_Mock::userFunction( 'get_post_meta' )->andReturn(
			'[{"widgetType":"eael-login-register","settings":{"login_register_recaptcha_version":"v3","show_register_link":"no"}}]'
		);
		$results = ( new EssentialAddonsDetector() )->detect();
		self::assertCount( 1, $results );
		self::assertSame( 'essential_addons_login', $results[0]->get_surface() );
	}

	/**
	 * Login can be the default form or be linked from either of the other forms.
	 *
	 * @return array
	 */
	public function login_visibility(): array {
		return [
			'registration only' => [ true, 'register', '', '', false ],
			'registration link' => [ true, 'register', 'yes', '', true ],
			'password link'     => [ true, 'register', '', 'yes', true ],
			'default back link' => [ true, 'register', '', null, true ],
			'login by default'  => [ false, 'login', '', '', true ],
			'registration open' => [ true, 'lostpassword', null, '', true ],
			'recovery only'     => [ false, 'lostpassword', null, '', false ],
		];
	}

	/**
	 * Detect login protection only when the widget prints the login form.
	 *
	 * @dataProvider login_visibility
	 *
	 * @param bool        $open    Whether registration is allowed.
	 * @param string      $form    Default form.
	 * @param string|null $login   Login link on the registration form.
	 * @param string|null $back    Login link on the recovery form.
	 * @param bool        $visible Whether the widget prints login.
	 */
	public function test_login_visibility( bool $open, string $form, ?string $login, ?string $back, bool $visible ): void {
		$settings = [
			'default_form_type'                    => $form,
			'show_register_link'                   => '',
			'enable_login_recaptcha'               => 'yes',
			'enable_cloudflare_turnstile'          => 'yes',
			'enable_cloudflare_turnstile_on_login' => 'yes',
		];
		if ( null !== $login ) {
			$settings['show_login_link'] = $login;
		}
		if ( null !== $back ) {
			$settings['show_login_link_lostpassword'] = $back;
		}
		$document = [
			[
				'widgetType' => 'eael-login-register',
				'settings'   => $settings,
			],
		];
		WP_Mock::userFunction( 'get_post_types' )->andReturn( [ 'page' ] );
		WP_Mock::userFunction( 'get_posts' )->andReturn( [ 42 ] );
		WP_Mock::userFunction( 'get_post_meta' )->andReturn( json_encode( $document, JSON_THROW_ON_ERROR ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Unit fixture.
		WP_Mock::userFunction( 'get_option' )->andReturnUsing(
			static function ( $key ) use ( $open ) {
				return 'users_can_register' === $key ? $open : 'demo';
			}
		);

		$results = ( new EssentialAddonsDetector() )->detect();
		self::assertCount( $visible ? 2 : 0, $results );
		foreach ( $results as $result ) {
			self::assertSame( 'essential_addons_login', $result->get_surface() );
		}
	}

	/**
	 * Only forms with enabled protection in a saved widget are detected.
	 *
	 * @noinspection JsonEncodingApiUsageInspection
	 * @noinspection ProperNullCoalescingOperatorUsageInspection
	 */
	public function test_detect_nested_widget_protection(): void {
		$document = [
			[
				'elType'   => 'section',
				'elements' => [
					[
						'widgetType' => 'eael-login-register',
						'settings'   => [
							'enable_login_register_recaptcha' => 'yes',
							'enable_login_recaptcha'      => 'yes',
							'enable_register_recaptcha'   => 'no',
							'lost_password_link_type'     => 'form',
							'enable_lostpassword_recaptcha' => 'yes',
							'enable_cloudflare_turnstile' => 'yes',
							'enable_cloudflare_turnstile_on_login' => 'no',
							'enable_cloudflare_turnstile_on_register' => 'yes',
						],
					],
				],
			],
		];

		WP_Mock::userFunction( 'get_post_types' )->with( [ 'exclude_from_search' => false ] )->andReturn( [ 'page' ] );
		WP_Mock::userFunction( 'get_posts' )->andReturnUsing(
			static function ( array $args ): array {
				self::assertContains( 'elementor_library', $args['post_type'] );
				self::assertContains( 'page', $args['post_type'] );
				return [ 42 ];
			}
		);
		WP_Mock::userFunction( 'get_post_meta' )
			->with( 42, '_elementor_data', true )
			->andReturn( json_encode( $document ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Unit fixture.
		WP_Mock::userFunction( 'get_option' )
			->andReturnUsing(
				static function ( $option ) {
					// phpcs:disable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned, WordPress.Arrays.MultipleStatementAlignment.LongIndexSpaceBeforeDoubleArrow
					$keys = [
						'users_can_register' => true,
						'eael_recaptcha_sitekey'              => 'recaptcha-key',
						'eael_cloudflare_turnstile_sitekey'   => 'turnstile-key',
						'eael_cloudflare_turnstile_secretkey' => 'turnstile-secret',
					];
					// phpcs:enable WordPress.Arrays.MultipleStatementAlignment.DoubleArrowNotAligned, WordPress.Arrays.MultipleStatementAlignment.LongIndexSpaceBeforeDoubleArrow

					return $keys[ $option ] ?? false;
				}
			);

		$results = ( new EssentialAddonsDetector() )->detect();

		self::assertCount( 3, $results );
		self::assertSame( 'essential_addons_login', $results[0]->get_surface() );
		self::assertSame( 'recaptcha', $results[0]->get_provider() );
		self::assertSame( 'essential_addons_lost_pass', $results[1]->get_surface() );
		self::assertSame( 'essential_addons_register', $results[2]->get_surface() );
		self::assertSame( 'turnstile', $results[2]->get_provider() );
		self::assertTrue( $results[2]->is_migratable() );
	}

	/**
	 * Incomplete or invalid Elementor data produces no migration.
	 */
	public function test_detect_invalid_document(): void {
		WP_Mock::userFunction( 'get_option' )
			->andReturnUsing(
				static function ( $option ) {
					return 'eael_recaptcha_sitekey' === $option ? 'site-key' : false;
				}
			);
		WP_Mock::userFunction( 'get_post_types' )->andReturn( [ 'page' ] );
		WP_Mock::userFunction( 'get_posts' )->andReturn( [ 42 ] );
		WP_Mock::userFunction( 'get_post_meta' )
			->with( 42, '_elementor_data', true )
			->andReturn( '{invalid' );

		self::assertSame( [], ( new EssentialAddonsDetector() )->detect() );
	}
}
