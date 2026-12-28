<?php
/**
 * WhatsNewTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\Admin;

use HCaptcha\Admin\OnboardingWizard;
use HCaptcha\Admin\WhatsNew;
use HCaptcha\Settings\Integrations;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use Mockery;
use ReflectionClass;
use ReflectionException;

/**
 * Test WhatsNew class.
 *
 * @group admin
 * @group whats-new
 */
class WhatsNewTest extends HCaptchaWPTestCase {
	/**
	 * Normalize supported release versions and reject malformed versions.
	 *
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_normalize_version(): void {
		$subject = new WhatsNew();
		$method  = $this->set_method_accessibility( $subject, 'normalize_version' );

		self::assertSame( '5.4.0-RC1', $method->invoke( $subject, ' 5.4.0-rc1 ' ) );
		self::assertSame( '', $method->invoke( $subject, 'invalid' ) );
	}

	/**
	 * Test init() and init_hooks().
	 *
	 * @param bool $wizard_completed Whether the wizard has been completed.
	 *
	 * @dataProvider dp_test_init_and_init_hooks
	 */
	public function test_init_and_init_hooks( bool $wizard_completed ): void {
		if ( $wizard_completed ) {
			update_option( 'hcaptcha_settings', [ OnboardingWizard::OPTION_NAME => 'completed' ] );
		}

		hcaptcha()->init_hooks();

		$subject = new WhatsNew();

		$subject->init();

		if ( $wizard_completed ) {
			self::assertSame( 10, has_action( 'kagg_settings_tab', [ $subject, 'action_settings_tab' ] ) );
			self::assertSame( 9, has_action( 'admin_print_footer_scripts', [ $subject, 'enqueue_assets' ] ) );
			self::assertSame( 10, has_action( 'admin_footer', [ $subject, 'maybe_show_popup' ] ) );
			self::assertSame( 10, has_action( 'wp_ajax_hcaptcha-mark-shown', [ $subject, 'mark_shown' ] ) );
			self::assertSame( 10, has_action( 'wp_ajax_hcaptcha-render-whats-new-popup', [ $subject, 'render_popup_ajax' ] ) );
			self::assertSame( 1010, has_filter( 'update_footer', [ $subject, 'update_footer' ] ) );
		} else {
			self::assertFalse( has_action( 'kagg_settings_tab', [ $subject, 'action_settings_tab' ] ) );
			self::assertFalse( has_action( 'admin_print_footer_scripts', [ $subject, 'enqueue_assets' ] ) );
			self::assertFalse( has_action( 'admin_footer', [ $subject, 'maybe_show_popup' ] ) );
			self::assertFalse( has_action( 'wp_ajax_hcaptcha-mark-shown', [ $subject, 'mark_shown' ] ) );
			self::assertFalse( has_action( 'wp_ajax_hcaptcha-render-whats-new-popup', [ $subject, 'render_popup_ajax' ] ) );
			self::assertFalse( has_filter( 'update_footer', [ $subject, 'update_footer' ] ) );
		}
	}

	/**
	 * Data provider for test_init_and_init_hooks().
	 *
	 * @return array
	 */
	public function dp_test_init_and_init_hooks(): array {
		return [
			'wizard not completed' => [ false ],
			'wizard completed'     => [ true ],
		];
	}

	/**
	 * Test action_settings_tab().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_action_settings_tab(): void {
		$subject = new WhatsNew();

		$subject->action_settings_tab();

		self::AssertTrue( $this->get_protected_property( $subject, 'allowed' ) );
	}

	/**
	 * Test enqueue_assets().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 * @noinspection JsonEncodingApiUsageInspection
	 */
	public function test_enqueue_assets(): void {
		$handle         = 'hcaptcha-whats-new';
		$action         = 'hcaptcha-mark-shown';
		$render_action  = 'hcaptcha-render-whats-new-popup';
		$params         = [
			'ajaxUrl'           => 'http://test.test/wp-admin/admin-ajax.php',
			'markShownAction'   => $action,
			'markShownNonce'    => wp_create_nonce( $action ),
			'renderPopupAction' => $render_action,
			'renderPopupNonce'  => wp_create_nonce( $render_action ),
		];
		$expected_extra = [
			'group' => 1,
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			'data'  => 'var HCaptchaWhatsNewObject = ' . json_encode( $params, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ';',
		];

		$subject = new WhatsNew();

		// Not allowed.
		$subject->enqueue_assets();

		self::assertFalse( wp_style_is( $handle ) );

		// Allowed.
		$this->set_protected_property( $subject, 'allowed', true );
		$subject->enqueue_assets();

		self::assertTrue( wp_style_is( $handle ) );
		$style = wp_styles()->registered[ $handle ];
		self::assertSame( HCAPTCHA_URL . '/assets/css/whats-new.min.css', $style->src );
		self::assertSame( [], $style->deps );
		self::assertSame( HCAPTCHA_VERSION, $style->ver );

		$script = wp_scripts()->registered[ $handle ];
		self::assertSame( HCAPTCHA_URL . '/assets/js/whats-new.min.js', $script->src );
		self::assertSame( [ 'jquery' ], $script->deps );
		self::assertSame( HCAPTCHA_VERSION, $script->ver );
		self::assertSame( $expected_extra, $script->extra );
	}

	/**
	 * Test maybe_show_popup().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_maybe_show_popup(): void {
		$subject = Mockery::mock( WhatsNew::class )->makePartial();

		// Not allowed.
		$subject->maybe_show_popup();

		// Allowed.
		$this->set_protected_property( $subject, 'allowed', true );
		update_option(
			'hcaptcha_settings',
			[ 'whats_new_last_shown_version' => '4.0.0-RC1' ]
		);

		$prefix     = 'whats_new_';
		$reflection = new ReflectionClass( WhatsNew::class );
		$methods    = array_filter(
			array_map(
				static function ( $reflection_method ) {
					return $reflection_method->getName();
				},
				$reflection->getMethods()
			),
			static function ( $method ) use ( $prefix ) {
				return 0 === strpos( $method, $prefix );
			}
		);
		$versions   = array_map(
			static function ( $method ) use ( $prefix ) {
				return str_replace( [ $prefix, '_' ], [ '', '.' ], $method );
			},
			$methods
		);

		usort( $versions, 'version_compare' );

		$versions = array_reverse( $versions );
		$current  = explode( '-', HCAPTCHA_VERSION )[0];
		$version  = '';

		foreach ( $versions as $candidate ) {
			if ( version_compare( $candidate, $current, '<=' ) ) {
				$version = $candidate;

				break;
			}
		}

		$method = $prefix . str_replace( '.', '_', $version );

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'render_popup' )->once()->with( $method, true );

		$subject->maybe_show_popup();
	}

	/**
	 * Test mark_shown().
	 *
	 * @return void
	 */
	public function test_mark_shown(): void {
		$user_id = 1;

		wp_set_current_user( $user_id );

		$action   = 'hcaptcha-mark-shown';
		$nonce    = wp_create_nonce( $action );
		$version  = '4.13.0';
		$die_arr  = [];
		$expected = [
			'',
			'',
			[ 'response' => null ],
		];

		$_REQUEST['action'] = $action;
		$_REQUEST['nonce']  = $nonce;
		$_POST['version']   = $version;

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$subject = Mockery::mock( WhatsNew::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		$subject->shouldReceive( 'update_whats_new' )->once()->with( $version );

		ob_start();
		$subject->mark_shown();
		$json = ob_get_clean();

		self::assertSame( $expected, $die_arr );
		self::assertSame( '{"success":true}', $json );
	}

	/**
	 * Archive requests have no registered admin menu.
	 */
	public function test_integrations_url_without_menu(): void {
		global $_parent_pages;

		$parent_pages = $_parent_pages;
		unset( $_parent_pages['hcaptcha'], $_parent_pages['hcaptcha-integrations'] );
		add_filter( 'wp_doing_ajax', '__return_true' );

		try {
			$pages = new Integrations( null, [ 'mode' => Integrations::MODE_PAGES ] );
			$tabs  = new Integrations( null, [ 'mode' => Integrations::MODE_TABS ] );
			$tools = new Integrations(
				null,
				[
					'mode'   => Integrations::MODE_PAGES,
					'parent' => 'tools.php',
				]
			);

			self::assertSame( admin_url( 'admin.php?page=hcaptcha-integrations' ), $pages->tab_url( $pages ) );
			self::assertSame( admin_url( 'options-general.php?page=hcaptcha&tab=integrations' ), $tabs->tab_url( $tabs ) );
			self::assertSame( admin_url( 'tools.php?page=hcaptcha-integrations' ), $tools->tab_url( $tools ) );
		} finally {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the menu state from before the AJAX request.
			$_parent_pages = $parent_pages;
			remove_filter( 'wp_doing_ajax', '__return_true' );
		}
	}

	/**
	 * Test render_popup_ajax().
	 *
	 * @return void
	 */
	public function test_render_popup_ajax(): void {
		wp_set_current_user( 1 );

		$action   = 'hcaptcha-render-whats-new-popup';
		$nonce    = wp_create_nonce( $action );
		$version  = '4.13.0';
		$die_arr  = [];
		$expected = [
			'',
			'',
			[ 'response' => null ],
		];

		$_REQUEST['action'] = $action;
		$_REQUEST['nonce']  = $nonce;
		$_POST['version']   = $version;

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$subject = Mockery::mock( WhatsNew::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'render_popup' )->once()->with( 'whats_new_4_13_0', true );

		ob_start();
		$subject->render_popup_ajax();
		$json = ob_get_clean();

		self::assertSame( $expected, $die_arr );
		self::assertSame( '{"success":true,"data":{"html":""}}', $json );
	}

	/**
	 * Test mark_shown() with bad ajax referer.
	 *
	 * @return void
	 */
	public function test_mark_shown_with_bad_ajax_referer(): void {
		$die_arr  = [];
		$expected = [
			'',
			'',
			[ 'response' => null ],
		];

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$subject = new WhatsNew();

		ob_start();
		$subject->mark_shown();
		$json = ob_get_clean();

		self::assertSame( $expected, $die_arr );
		self::assertSame(
			0,
			strpos(
				$json,
				'{"success":false,"data":"Your session has expired. Please reload the page."}'
			)
		);
	}

	/**
	 * Test mark_shown() when a user has no caps.
	 *
	 * @return void
	 */
	public function test_mark_shown_when_user_has_no_caps(): void {
		$action = 'hcaptcha-mark-shown';
		$nonce  = wp_create_nonce( $action );

		$_REQUEST['action'] = $action;
		$_REQUEST['nonce']  = $nonce;

		$die_arr  = [];
		$expected = [
			'',
			'',
			[ 'response' => null ],
		];

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$subject = new WhatsNew();

		ob_start();
		$subject->mark_shown();
		$json = ob_get_clean();

		self::assertSame( $expected, $die_arr );
		self::assertSame(
			0,
			strpos(
				$json,
				'{"success":false,"data":"You are not allowed to perform this action."}'
			)
		);
	}

	/**
	 * Test update_footer().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_update_footer(): void {
		$content = 'Some content';

		$subject = Mockery::mock( WhatsNew::class )->makePartial();

		// Not allowed.
		self::assertSame( $content, $subject->update_footer( $content ) );

		// Allowed.
		$this->set_protected_property( $subject, 'allowed', true );

		$link     = '<a href="#" id="hcaptcha-whats-new-link" rel="noopener noreferrer">See the new features!</a>';
		$expected = $content . ' - ' . $link;

		self::assertSame( $expected, $subject->update_footer( $content ) );
	}

	/**
	 * Test render_popup().
	 *
	 * @return void
	 */
	public function test_render_popup(): void {
		$non_existing_method = 'non_existing_method';
		$method              = 'whats_new_4_13_0';

		$subject = Mockery::mock( WhatsNew::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		$subject->shouldReceive( $non_existing_method )->never();
		$subject->shouldReceive( $method )->once();

		// Non-existing method.
		ob_start();

		$subject->render_popup( $non_existing_method, true );

		self::assertSame( '', ob_get_clean() );

		// Mocked method.
		$version = '4.13.0';

		ob_start();

		$subject->render_popup( $method, true );

		$html = ob_get_clean();

		self::assertStringContainsString(
			'id="hcaptcha-whats-new-modal" class="hcaptcha-whats-new-modal"',
			$html
		);
		self::assertStringContainsString( 'What&#039;s New in hCaptcha', $html );
		self::assertStringContainsString( 'aria-label="Close"', $html );
		self::assertStringContainsString( 'aria-labelledby="hcaptcha-whats-new-title"', $html );
		self::assertStringContainsString( '<span class="hcaptcha-whats-new-version-control">', $html );
		self::assertStringContainsString( '<span id="hcaptcha-whats-new-version">' . $version . '</span>', $html );
		self::assertStringContainsString( 'class="hcaptcha-whats-new-version-toggle"', $html );
		self::assertStringContainsString( 'id="hcaptcha-whats-new-versions"', $html );
		self::assertStringContainsString( 'data-version="5.5.0"', $html );
		self::assertStringContainsString( 'data-version="5.4.0"', $html );
		self::assertStringContainsString( 'data-version="5.3.0"', $html );
		self::assertStringContainsString( 'data-version="5.2.0"', $html );
		self::assertStringContainsString( 'data-version="5.1.0"', $html );
		self::assertStringContainsString( 'data-version="5.0.0"', $html );
		self::assertStringContainsString( 'data-version="' . $version . '"', $html );
		self::assertStringNotContainsString( 'whats_new=', $html );
		self::assertStringContainsString( '<div id="hcaptcha-lightbox-modal">', $html );
	}

	/**
	 * Test whats_new_4_13_0().
	 *
	 * @return void
	 * @noinspection HtmlUnknownAnchorTarget
	 */
	public function test_whats_new_4_13_0(): void {
		$expected = <<<'HTML'
		<div class="hcaptcha-whats-new-block center">
			<div class="hcaptcha-whats-new-text">
				<div class="hcaptcha-whats-new-badge">
					New Feature
				</div>
				<h2> Site Content Protection </h2>
				<div class="hcaptcha-whats-new-message">
					<p>Protect selected site URLs from bots with hCaptcha. Works best with <a href="https://dashboard.hcaptcha.com/?r=wp&amp;utm_source=wordpress&amp;utm_medium=wpplugin&amp;utm_campaign=not" target="_blank">Pro</a> 99.9% passive mode.</p><p>Set up protected URLs to prevent these pages from being accessed by bots.</p>
				</div>
				<div class="hcaptcha-whats-new-button">
					<a
							href="http://test.test/wp-admin/options-general.php?page=hcaptcha&#038;tab=advanced#protect_content_1" class="button button-primary"
							target="_blank">
						Protect Content
					</a>
				</div>
			</div>
			<div class="hcaptcha-whats-new-image">
				<a href="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/demo/protect-content.gif" class="hcaptcha-lightbox">
					<img src="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/demo/protect-content.gif" alt="What's New block image">
				</a>
			</div>
		</div>
		<div class="hcaptcha-whats-new-block center">
			<div class="hcaptcha-whats-new-text">
				<div class="hcaptcha-whats-new-badge">
					New Feature
				</div>
				<h2> Friction-Free “No CAPTCHA” &amp; 99.9% Passive Modes </h2>
				<div class="hcaptcha-whats-new-message">
					<a href="https://dashboard.hcaptcha.com/?r=wp&amp;utm_source=wordpress&amp;utm_medium=wpplugin&amp;utm_campaign=not" target="_blank">Upgrade to Pro</a> and use <a href="http://test.test/wp-admin/options-general.php?page=hcaptcha&amp;tab=general#size" target="_blank">Invisible Size</a>. The hCaptcha widget will not appear, and the Challenge popup will be shown only to bots.
				</div>
				<div class="hcaptcha-whats-new-button">
					<a
							href="https://dashboard.hcaptcha.com/?r=wp&#038;utm_source=wordpress&#038;utm_medium=wpplugin&#038;utm_campaign=not" class="button button-primary"
							target="_blank">
						Upgrade to Pro
					</a>
				</div>
			</div>
			<div class="hcaptcha-whats-new-image">
				<a href="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/demo/passive-mode.gif" class="hcaptcha-lightbox">
					<img src="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/demo/passive-mode.gif" alt="What's New block image">
				</a>
			</div>
		</div>	
HTML;

		add_filter(
			'hcap_settings_init_args',
			static function ( $args ) {
				$args['mode'] = 'tabs';

				return $args;
			}
		);

		unset( $current_user );
		wp_set_current_user( 1 );
		hcaptcha()->init_hooks();
		set_current_screen( 'hcaptcha' );
		do_action( 'admin_menu' );

		$subject = Mockery::mock( WhatsNew::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		ob_start();

		$subject->whats_new_4_13_0();

		self::assertSame( self::normalize_html( $expected ), self::normalize_html( ob_get_clean() ) );
	}

	/**
	 * Test whats_new_4_18_0().
	 *
	 * @return void
	 * @noinspection HtmlUnknownAnchorTarget
	 */
	public function test_whats_new_4_18_0(): void {
		$expected = <<<'HTML'
		<div class="hcaptcha-whats-new-block center">
			<div class="hcaptcha-whats-new-text">
						<div class="hcaptcha-whats-new-badge">
			New Feature			</div>
						<h2>
				Honeypot and Minimum Submit Time				</h2>
				<div class="hcaptcha-whats-new-message">
					<p>Added a hidden <a href="http://test.test/wp-admin/options-general.php?page=hcaptcha&amp;tab=antispampage#honeypot_1" target="_blank">honeypot</a> field for bot detection before processing hCaptcha.</p><p>Added minimum form <a href="http://test.test/wp-admin/options-general.php?page=hcaptcha&amp;tab=antispampage#set_min_submit_time_1" target="_blank">submit time</a> for bot detection before processing hCaptcha.</p><p>Currently supported for WordPress Core, Protect Content feature, and all integrations having more than 100,000 installs: Avada theme, Blocksy, Brevo, CoBlocks, Contact Form 7, Divi Builder, Divi theme, Download Manager, Elementor, Essential Addons for Elementor, Essential Blocks, Extra theme, Fluent Forms, Formidable Forms, Forminator, GiveWP Form, Gravity Forms, Jetpack, Kadence, MailPoet, Mailchimp, Ninja Forms, Otter, Password Protected, Protect Content feature, Spectra, Ultimate Addons for Elementor, WPForms, WooCommerce, and Wordfence.</p>				</div>
				<div class="hcaptcha-whats-new-button">
					<a
							href="http://test.test/wp-admin/options-general.php?page=hcaptcha&#038;tab=antispampage#honeypot_1" class="button button-primary"
							target="_blank">
						Turn on honeypot					</a>
				</div>
			</div>
			<div class="hcaptcha-whats-new-image">
											<a href="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/demo/honeypot.png" class="hcaptcha-lightbox">
							<img src="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/demo/honeypot.png" alt="What's New block image">
						</a>
										</div>
		</div>
		
HTML;

		add_filter(
			'hcap_settings_init_args',
			static function ( $args ) {
				$args['mode'] = 'tabs';

				return $args;
			}
		);

		unset( $current_user );
		wp_set_current_user( 1 );
		hcaptcha()->init_hooks();
		set_current_screen( 'hcaptcha' );
		do_action( 'admin_menu' );

		$subject = Mockery::mock( WhatsNew::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		ob_start();

		$subject->whats_new_4_18_0();

		self::assertSame( self::normalize_html( $expected ), self::normalize_html( ob_get_clean() ) );
	}

	/**
	 * Test whats_new_4_20_0().
	 *
	 * @return void
	 * @noinspection HtmlUnknownAnchorTarget
	 */
	public function test_whats_new_4_20_0(): void {
		add_filter(
			'hcap_settings_init_args',
			static function ( $args ) {
				$args['mode'] = 'tabs';

				return $args;
			}
		);

		unset( $current_user );
		wp_set_current_user( 1 );
		hcaptcha()->init_hooks();
		set_current_screen( 'hcaptcha' );
		do_action( 'admin_menu' );

		$onboarding_nonce = wp_create_nonce( OnboardingWizard::STEP_ACTION );
		$nonce_param      = OnboardingWizard::NONCE_PARAM;
		$expected         = <<<HTML
		<div class="hcaptcha-whats-new-block center">
			<div class="hcaptcha-whats-new-text">
				<div class="hcaptcha-whats-new-badge">
					New Feature
				</div>
				<h2> Onboarding Wizard </h2>
				<div class="hcaptcha-whats-new-message">
					<p>Added an onboarding wizard for new users.</p><p>You can restart it anytime from the plugin-generated onboarding link.</p>
				</div>
				<div class="hcaptcha-whats-new-button">
					<a
							href="http://test.test/wp-admin/options-general.php?page=hcaptcha&#038;tab=general&#038;onboarding=1&#038;$nonce_param=$onboarding_nonce" class="button button-primary"
							target="_blank">
						Restart wizard
					</a>
				</div>
			</div>
			<div class="hcaptcha-whats-new-image">
				<a href="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/demo/onboarding.gif" class="hcaptcha-lightbox">
					<img src="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/demo/onboarding.gif" alt="What's New block image">
				</a>
			</div>
		</div>
		
HTML;

		$subject = Mockery::mock( WhatsNew::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		ob_start();

		$subject->whats_new_4_20_0();

		self::assertSame( self::normalize_html( $expected ), self::normalize_html( ob_get_clean() ) );
	}

	/**
	 * Test whats_new_4_21_0().
	 *
	 * @return void
	 * @noinspection HtmlUnknownAnchorTarget
	 */
	public function test_whats_new_4_21_0(): void {
		$expected = <<<'HTML'
		<div class="hcaptcha-whats-new-block left">
			<div class="hcaptcha-whats-new-text">
				<div class="hcaptcha-whats-new-badge">
					New Feature
				</div>
				<h2> AI-Ready Security Actions </h2>
				<div class="hcaptcha-whats-new-message">
					<p>hCaptcha for WordPress now exposes selected security capabilities via the WordPress Abilities API — a machine-readable interface designed for automation tools and AI agents.</p><p>This enables programmatic threat monitoring and response workflows without relying on custom REST endpoints or UI automation.</p><p>Two initial abilities are included:</p><ul><li>Threat snapshot (aggregated metrics and top offenders)</li><li>Privacy-safe blocking based on hashed offender identifiers</li></ul>
				</div>
				<div class="hcaptcha-whats-new-button">
					<a
							href="https://wordpress.org/plugins/hcaptcha-for-forms-and-more/#how%20do%20i%20use%20the%20new%20ai%20/%20abilities%20features%3F" class="button button-primary"
							target="_blank">
						Read documentation
					</a>
				</div>
			</div>
			<div class="hcaptcha-whats-new-image">
				<a href="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/ai-abilities.png" class="hcaptcha-lightbox">
					<img src="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/ai-abilities.png" alt="What's New block image">
				</a>
			</div>
		</div>	
HTML;

		add_filter(
			'hcap_settings_init_args',
			static function ( $args ) {
				$args['mode'] = 'tabs';

				return $args;
			}
		);

		unset( $current_user );
		wp_set_current_user( 1 );
		hcaptcha()->init_hooks();
		set_current_screen( 'hcaptcha' );
		do_action( 'admin_menu' );

		$subject = Mockery::mock( WhatsNew::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		ob_start();

		$subject->whats_new_4_21_0();

		self::assertSame( self::normalize_html( $expected ), self::normalize_html( ob_get_clean() ) );
	}

	/**
	 * Test whats_new_4_24_0().
	 *
	 * @return void
	 * @noinspection HtmlUnknownAnchorTarget
	 */
	public function test_whats_new_4_24_0(): void {
		$expected = <<<'HTML'
		<div class="hcaptcha-whats-new-block left">
			<div class="hcaptcha-whats-new-text">
				<div class="hcaptcha-whats-new-badge">
					New Feature
				</div>
				<h2> Country Access Control </h2>
				<div class="hcaptcha-whats-new-message">
					<p>You can now control where hCaptcha protection applies using country-level allowlist and denylist rules.</p><p>Allowlisted countries can bypass hCaptcha, while denylisted countries can be blocked from submitting protected forms.</p><p>Use this to tailor protection by region and reduce abuse from unwanted traffic sources.</p>
				</div>
				<div class="hcaptcha-whats-new-button">
					<a
							href="http://test.test/wp-admin/options-general.php?page=hcaptcha&#038;tab=antispampage#blacklisted_countries" class="button button-primary"
							target="_blank">
						Open general settings
					</a>
				</div>
			</div>
			<div class="hcaptcha-whats-new-image">
				<img src="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/country-access.png" alt="What's New block image">
			</div>
		</div>
		<div class="hcaptcha-whats-new-block right">
			<div class="hcaptcha-whats-new-text">
				<div class="hcaptcha-whats-new-badge">
					New Feature
				</div>
				<h2> Settings Export and Import </h2>
				<div class="hcaptcha-whats-new-message">
					<p>You can now export and import hCaptcha settings directly from the admin Tools page for easier backup and migration.</p><p>The same workflow is available in WP-CLI via the <code>wp hcaptcha export</code> and <code>wp hcaptcha import</code> commands.</p><p>Automation tools and AI agents can also export and import settings using the WordPress Abilities API.</p>
				</div>
				<div class="hcaptcha-whats-new-button">
					<a
							href="http://test.test/wp-admin/options-general.php?page=hcaptcha&#038;tab=tools" class="button button-primary"
							target="_blank">
						Open tools
					</a>
				</div>
			</div>
			<div class="hcaptcha-whats-new-image">
				<a href="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/export-import.png" class="hcaptcha-lightbox">
					<img src="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/export-import.png" alt="What's New block image">
				</a>
			</div>
		</div>
HTML;

		add_filter(
			'hcap_settings_init_args',
			static function ( $args ) {
				$args['mode'] = 'tabs';

				return $args;
			}
		);

		unset( $current_user );
		wp_set_current_user( 1 );
		hcaptcha()->init_hooks();
		set_current_screen( 'hcaptcha' );
		do_action( 'admin_menu' );

		$subject = Mockery::mock( WhatsNew::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		ob_start();

		$subject->whats_new_4_24_0();

		self::assertSame( self::normalize_html( $expected ), self::normalize_html( ob_get_clean() ) );
	}

	/**
	 * Test whats_new_5_0_0().
	 *
	 * @return void
	 * @noinspection HtmlUnknownAnchorTarget
	 */
	public function test_whats_new_5_0_0(): void {
		$expected = <<<'HTML'
		<div class="hcaptcha-whats-new-block left">
			<div class="hcaptcha-whats-new-text">
				<div class="hcaptcha-whats-new-badge">
					New Feature
				</div>
				<h2> Trusted IP Headers </h2>
				<div class="hcaptcha-whats-new-message">
					<p>hCaptcha now includes a dedicated setting for choosing which IP headers your site should use when it runs behind a proxy, CDN, or load balancer.</p><p>By default, hCaptcha continues to use REMOTE_ADDR. When Cloudflare is detected, the settings page can suggest CF-Connecting-IP for sites that use Cloudflare proxying.</p><p>If you already customized IP headers with the hcap_trusted_address_headers filter, your configuration is migrated automatically during upgrade.</p>
				</div>
				<div class="hcaptcha-whats-new-button">
					<a
							href="http://test.test/wp-admin/options-general.php?page=hcaptcha&#038;tab=antispampage#trusted_address_headers" class="button button-primary"
							target="_blank">
						Open Access Control
					</a>
				</div>
			</div>
			<div class="hcaptcha-whats-new-image">
				<a href="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/trusted-ip-headers.png" class="hcaptcha-lightbox">
					<img src="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/trusted-ip-headers.png" alt="What's New block image">
				</a>
			</div>
		</div>
		<div class="hcaptcha-whats-new-block right">
			<div class="hcaptcha-whats-new-text">
				<div class="hcaptcha-whats-new-badge">
					New Feature
				</div>
				<h2> Trash for Forms and Events </h2>
				<div class="hcaptcha-whats-new-message">
					<p>Forms and Events statistics now include Trash, giving admins more flexibility when cleaning up old records.</p><p>Deleted items can be restored or permanently deleted, and Trash is cleaned up automatically after 30 days.</p><p>Existing statistics tables are updated during upgrade.</p>
				</div>
				<div class="hcaptcha-whats-new-button">
					<a
							href="http://test.test/wp-admin/options-general.php?page=hcaptcha&#038;tab=forms" class="button button-primary"
							target="_blank">
						Open statistics
					</a>
				</div>
			</div>
			<div class="hcaptcha-whats-new-image">
				<a href="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/forms-events-trash.png" class="hcaptcha-lightbox">
					<img src="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/forms-events-trash.png" alt="What's New block image">
				</a>
			</div>
		</div>
		<div class="hcaptcha-whats-new-block left">
			<div class="hcaptcha-whats-new-text">
				<div class="hcaptcha-whats-new-badge">
					New Feature
				</div>
				<h2> WooCommerce PayPal Payments </h2>
				<div class="hcaptcha-whats-new-message">
					<p>hCaptcha now supports WooCommerce PayPal Payments express checkout flows on product, cart, mini-cart, and checkout pages.</p><p>The integration works with PayPal order creation, so express checkout can use hCaptcha while keeping the buyer flow familiar.</p>
				</div>
				<div class="hcaptcha-whats-new-button">
					<a
							href="http://test.test/wp-admin/options-general.php?page=hcaptcha&#038;tab=integrations#paypal_payments_status_1" class="button button-primary"
							target="_blank">
						Open integrations
					</a>
				</div>
			</div>
			<div class="hcaptcha-whats-new-image">
				<a href="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/woocommerce-paypal-payments.png" class="hcaptcha-lightbox">
					<img src="http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/woocommerce-paypal-payments.png" alt="What's New block image">
				</a>
			</div>
		</div>
HTML;

		add_filter(
			'hcap_settings_init_args',
			static function ( $args ) {
				$args['mode'] = 'tabs';

				return $args;
			}
		);

		unset( $current_user );
		wp_set_current_user( 1 );
		hcaptcha()->init_hooks();
		set_current_screen( 'hcaptcha' );
		do_action( 'admin_menu' );

		$subject = Mockery::mock( WhatsNew::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		ob_start();

		$subject->whats_new_5_0_0();

		self::assertSame( self::normalize_html( $expected ), self::normalize_html( ob_get_clean() ) );
	}

	/**
	 * Test whats_new_5_1_0().
	 *
	 * @return void
	 */
	public function test_whats_new_5_1_0(): void {
		add_filter(
			'hcap_settings_init_args',
			static function ( $args ) {
				$args['mode'] = 'tabs';

				return $args;
			}
		);

		unset( $current_user );
		wp_set_current_user( 1 );
		hcaptcha()->init_hooks();
		set_current_screen( 'hcaptcha' );
		do_action( 'admin_menu' );

		$subject = Mockery::mock( WhatsNew::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		ob_start();

		$subject->whats_new_5_1_0();

		$html = ob_get_clean();

		self::assertStringContainsString( 'Events Dashboard', $html );
		self::assertStringContainsString( 'selected reporting period', $html );
		self::assertStringContainsString( 'Open Events', $html );
		self::assertStringNotContainsString( '<img', $html );
		self::assertStringNotContainsString( 'hcaptcha-lightbox', $html );
	}

	/**
	 * Test whats_new_5_2_0().
	 *
	 * @return void
	 */
	public function test_whats_new_5_2_0(): void {
		add_filter(
			'hcap_settings_init_args',
			static function ( $args ) {
				$args['mode'] = 'tabs';

				return $args;
			}
		);

		unset( $current_user );
		wp_set_current_user( 1 );
		hcaptcha()->init_hooks();
		set_current_screen( 'hcaptcha' );
		do_action( 'admin_menu' );

		$subject = Mockery::mock( WhatsNew::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		ob_start();

		$subject->whats_new_5_2_0();

		$html = ob_get_clean();

		self::assertStringContainsString( 'WordPress Command Palette', $html );
		self::assertStringContainsString( 'hCaptcha settings are now searchable from the WordPress Command Palette.', $html );
		self::assertStringContainsString( 'Ctrl+K or Command+K', $html );
		self::assertStringContainsString( 'Open Settings', $html );
		self::assertStringContainsString( 'assets/images/magnifying-glass.svg', $html );
	}

	/**
	 * Test whats_new_5_3_0().
	 *
	 * @return void
	 */
	public function test_whats_new_5_3_0(): void {
		add_filter(
			'hcap_settings_init_args',
			static function ( $args ) {
				$args['mode'] = 'tabs';

				return $args;
			}
		);

		unset( $current_user );
		wp_set_current_user( 1 );
		hcaptcha()->init_hooks();
		set_current_screen( 'hcaptcha' );
		do_action( 'admin_menu' );

		$subject = Mockery::mock( WhatsNew::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		ob_start();

		$subject->whats_new_5_3_0();

		$html = ob_get_clean();

		self::assertStringContainsString( 'Advanced Theme Editor', $html );
		self::assertStringContainsString( 'Create a custom hCaptcha theme visually', $html );
		self::assertStringContainsString( 'widget and challenge', $html );
		self::assertStringContainsString( 'JSON view', $html );
		self::assertStringContainsString( 'Open Theme Editor', $html );
		self::assertStringContainsString( '#config_params', $html );
		self::assertStringContainsString( 'assets/images/advanced-theme-editor.jpg', $html );
		self::assertStringContainsString( 'class="hcaptcha-lightbox"', $html );
	}

	/**
	 * Test whats_new_5_4_0().
	 *
	 * @return void
	 */
	public function test_whats_new_5_4_0(): void {
		add_filter(
			'hcap_settings_init_args',
			static function ( $args ) {
				$args['mode'] = 'tabs';

				return $args;
			}
		);

		unset( $current_user );
		wp_set_current_user( 1 );
		hcaptcha()->init_hooks();
		set_current_screen( 'hcaptcha' );
		do_action( 'admin_menu' );

		$subject = Mockery::mock( WhatsNew::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		ob_start();

		$subject->whats_new_5_4_0();

		$html = ob_get_clean();

		self::assertSame( 1, substr_count( $html, 'class="hcaptcha-whats-new-block ' ) );
		self::assertStringContainsString( 'Smarter Anti-Spam Checks', $html );
		self::assertStringContainsString( '10 popular integrations', $html );
		self::assertStringContainsString( 'Open Anti-Spam Settings', $html );
		self::assertStringContainsString( '#antispam_1', $html );
		self::assertStringContainsString( 'assets/images/smarter-anti-spam-checks.png', $html );
		self::assertSame( 1, substr_count( $html, 'class="hcaptcha-lightbox"' ) );
	}

	/**
	 * Test whats_new_5_5_0().
	 *
	 * @return void
	 */
	public function test_whats_new_5_5_0(): void {
		add_filter(
			'hcap_settings_init_args',
			static function ( $args ) {
				$args['mode'] = 'tabs';

				return $args;
			}
		);

		wp_set_current_user( 1 );
		hcaptcha()->init_hooks();
		set_current_screen( 'hcaptcha' );
		do_action( 'admin_menu' );

		$subject = Mockery::mock( WhatsNew::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		ob_start();

		$subject->whats_new_5_5_0();

		$html = ob_get_clean();

		self::assertSame( 1, substr_count( $html, 'class="hcaptcha-whats-new-block ' ) );
		self::assertStringContainsString( 'Unique REST API Protection', $html );
		self::assertStringContainsString( 'REST post-password attempts are blocked', $html );
		self::assertStringContainsString( 'none offered all three protections', $html );
		self::assertStringContainsString( 'Configure Content Protection', $html );
		self::assertStringContainsString( '#protect_content_1', $html );
		self::assertStringContainsString( 'assets/images/rest-api-protection.png', $html );
		self::assertSame( 1, substr_count( $html, 'class="hcaptcha-lightbox"' ) );
	}

	/**
	 * Test whats_new_5_6_0().
	 *
	 * @return void
	 */
	public function test_whats_new_5_6_0(): void {
		add_filter(
			'hcap_settings_init_args',
			static function ( $args ) {
				$args['mode'] = 'tabs';

				return $args;
			}
		);

		wp_set_current_user( 1 );
		hcaptcha()->init_hooks();
		set_current_screen( 'hcaptcha' );
		do_action( 'admin_menu' );

		$subject = Mockery::mock( WhatsNew::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		ob_start();
		$subject->whats_new_5_6_0();

		$html = ob_get_clean();

		self::assertSame( 1, substr_count( $html, 'class="hcaptcha-whats-new-block ' ) );
		self::assertStringContainsString( 'hCaptcha for Elementor Atomic Forms', $html );
		self::assertStringContainsString( 'preview directly in the Elementor editor', $html );
		self::assertStringContainsString( 'add hCaptcha to each form', $html );
		self::assertStringContainsString( 'Open Integrations', $html );
		self::assertStringContainsString( 'assets/images/elementor-atomic-form-whats-new.png', $html );
		self::assertStringContainsString( 'alt="What\'s New block image"', $html );
		self::assertSame( 1, substr_count( $html, 'class="hcaptcha-lightbox"' ) );
	}

	/**
	 * Test update_whats_new().
	 *
	 * @return void
	 */
	public function test_update_whats_new(): void {
		$key      = 'whats_new_last_shown_version';
		$settings = hcaptcha()->settings();

		$subject = Mockery::mock( WhatsNew::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		// Non-valid version.
		$subject->update_whats_new( 'wrong-version' );

		self::assertSame( '', $settings->get( $key ) );

		// Valid version.
		$version = '4.13.0';

		\HCaptcha\Settings\SettingsStorage::update( [ 'theme' => 'dark' ] );
		$subject->update_whats_new( $version );

		self::assertSame( $version, $settings->get( $key ) );
		self::assertSame( 'dark', $settings->get_raw_settings()['theme'] );

		$subject->update_whats_new( '4.9.0' );
		self::assertSame( $version, $settings->get( $key ) );

		// Simulate a later release being dismissed in a separate tab.
		\HCaptcha\Settings\SettingsStorage::update( [ $key => '5.6.0' ] );
		$subject->update_whats_new( '5.5.0' );
		self::assertSame( '5.6.0', $settings->get_raw_settings()[ $key ] );
		$subject->update_whats_new( '5.7.0' );
		self::assertSame( '5.7.0', $settings->get_raw_settings()[ $key ] );
	}

	/**
	 * Test render_popup_ajax() with a bad ajax referer.
	 *
	 * @return void
	 */
	public function test_render_popup_ajax_with_bad_ajax_referer(): void {
		$die_arr  = [];
		$expected = [
			'',
			'',
			[ 'response' => null ],
		];

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		ob_start();
		( new WhatsNew() )->render_popup_ajax();
		$json = ob_get_clean();

		self::assertSame( $expected, $die_arr );
		self::assertSame(
			0,
			strpos(
				$json,
				'{"success":false,"data":"Your session has expired. Please reload the page."}'
			)
		);
	}

	/**
	 * Test render_popup_ajax() when a user has no caps.
	 *
	 * @return void
	 */
	public function test_render_popup_ajax_when_user_has_no_caps(): void {
		$action = 'hcaptcha-render-whats-new-popup';
		$nonce  = wp_create_nonce( $action );

		$_REQUEST['action'] = $action;
		$_REQUEST['nonce']  = $nonce;

		$die_arr  = [];
		$expected = [
			'',
			'',
			[ 'response' => null ],
		];

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		ob_start();
		( new WhatsNew() )->render_popup_ajax();
		$json = ob_get_clean();

		self::assertSame( $expected, $die_arr );
		self::assertSame(
			0,
			strpos(
				$json,
				'{"success":false,"data":"You are not allowed to perform this action."}'
			)
		);
	}

	/**
	 * Test render_popup_ajax() with an unavailable version.
	 *
	 * @return void
	 */
	public function test_render_popup_ajax_with_unavailable_version(): void {
		$user_id = $this->factory()->user->create( [ 'role' => 'administrator' ] );
		$action  = 'hcaptcha-render-whats-new-popup';
		$nonce   = wp_create_nonce( $action );

		wp_set_current_user( $user_id );

		$_REQUEST['action'] = $action;
		$_REQUEST['nonce']  = $nonce;
		$_POST['version']   = '1.0.0';

		$die_arr  = [];
		$expected = [
			'',
			'',
			[ 'response' => null ],
		];

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		ob_start();
		( new WhatsNew() )->render_popup_ajax();
		$json = ob_get_clean();

		self::assertSame( $expected, $die_arr );
		self::assertStringContainsString(
			'{"success":false,"data":"The requested version is not available."}',
			$json
		);
	}

	/**
	 * Test whats_new_4_25_0().
	 *
	 * @return void
	 */
	public function test_whats_new_4_25_0(): void {
		add_filter(
			'hcap_settings_init_args',
			static function ( $args ) {
				$args['mode'] = 'tabs';

				return $args;
			}
		);

		unset( $current_user );
		wp_set_current_user( 1 );
		hcaptcha()->init_hooks();
		set_current_screen( 'hcaptcha' );
		do_action( 'admin_menu' );

		$subject = Mockery::mock( WhatsNew::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		ob_start();

		$subject->whats_new_4_25_0();

		$html = ob_get_clean();

		self::assertStringContainsString( 'Migration Wizard', $html );
		self::assertStringContainsString( 'Open Migration Wizard', $html );
		self::assertStringContainsString( 'assets/images/migration-wizard.png', $html );
	}

	/**
	 * Normalize HTML output for stable comparisons.
	 *
	 * @param string $html HTML.
	 *
	 * @return string
	 */
	private static function normalize_html( string $html ): string {
		return preg_replace( '/\s+/', ' ', trim( $html ) );
	}
}
