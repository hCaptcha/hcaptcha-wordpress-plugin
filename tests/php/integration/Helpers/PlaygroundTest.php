<?php
/**
 * PlaygroundTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\Helpers;

use Closure;
use Exception;
use HCaptcha\Helpers\Playground;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use ReflectionClass;
use ReflectionException;
use tad\FunctionMocker\FunctionMocker;
use WP_Admin_Bar;
use WP_Theme;

/**
 * Test Playground class.
 *
 * @group helpers
 * @group helpers-playground
 */
class PlaygroundTest extends HCaptchaWPTestCase {

	/**
	 * Tear down the test.
	 */
	public function tearDown(): void {
		unset( $_POST, $_REQUEST );
		delete_transient( 'hcaptcha_playground_data' );
		delete_option( Playground::SETUP_OPTION );
		remove_all_filters( 'wp_die_ajax_handler' );
		remove_all_filters( 'wp_doing_ajax' );
		remove_all_filters( 'home_url' );

		parent::tearDown();
	}

	/**
	 * Test constructor outside Playground mode.
	 *
	 * @return void
	 */
	public function test_constructor_not_playground(): void {
		$subject = new Playground();

		self::assertFalse( has_action( 'plugins_loaded', [ $subject, 'setup_playground' ] ) );
	}

	/**
	 * Test constructor in Playground mode.
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_constructor_playground_mode(): void {
		$this->mock_playground_mode( true );

		$subject = new Playground();

		self::assertSame( Playground::LOAD_PRIORITY, has_action( 'plugins_loaded', [ $subject, 'setup_playground' ] ) );
		self::assertTrue( $this->get_protected_property( $subject, 'renew' ) );

		$this->call_hook_closure( 'login_head' );

		self::assertTrue( wp_style_is( 'admin-bar' ) );
		self::assertTrue( wp_script_is( 'admin-bar' ) );

		FunctionMocker::replace(
			'function_exists',
			static function ( $function_name ) {
				return ! ( 'wp_admin_bar_render' === $function_name );
			}
		);

		$previous_admin_bar = $GLOBALS['wp_admin_bar'] ?? null;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Force the login-footer initialization path.
		$GLOBALS['wp_admin_bar'] = null;
		ob_start();
		try {
			$this->call_hook_closure( 'login_footer' );
			$admin_bar = ob_get_clean();
		} finally {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the WordPress admin bar.
			$GLOBALS['wp_admin_bar'] = $previous_admin_bar;
		}

		self::assertStringContainsString( 'wpadminbar', $admin_bar );

		$session = new class() {
			/**
			 * Placeholder callback.
			 *
			 * @return void
			 * @noinspection PhpUnused
			 */
			public function maybe_update_nonce_user_logged_out(): void {}
		};
		$wc      = (object) [ 'session' => $session ];

		add_filter( 'nonce_user_logged_out', [ $session, 'maybe_update_nonce_user_logged_out' ] );
		FunctionMocker::replace(
			'function_exists',
			static function ( $function_name ) {
				return 'WC' === $function_name;
			}
		);
		FunctionMocker::replace(
			'HCaptcha\Helpers\WC',
			static function () use ( $wc ) {
				return $wc;
			}
		);

		$this->call_hook_closure( 'init', 20 );

		self::assertFalse( has_filter( 'nonce_user_logged_out', [ $session, 'maybe_update_nonce_user_logged_out' ] ) );
	}

	/**
	 * Explicit Playground mode retains hosted demo setup.
	 *
	 * @param string $url Playground home URL.
	 *
	 * @dataProvider dp_test_constructor_playground_host
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_constructor_playground_host( string $url ): void {
		$this->mock_playground_mode( true );

		$filter = static function () use ( $url ) {
			return $url;
		};

		add_filter( 'home_url', $filter );

		try {
			$subject = new Playground();
		} finally {
			remove_filter( 'home_url', $filter );
		}

		self::assertSame( Playground::LOAD_PRIORITY, has_action( 'plugins_loaded', [ $subject, 'setup_playground' ] ) );
		self::assertFalse( $this->get_protected_property( $subject, 'renew' ) );

		$subject->setup_playground();
		self::assertSame( 'test:publisher', get_option( 'hcaptcha_settings' )['mode'] );
		self::assertSame( 10000, has_action( 'admin_bar_menu', [ $subject, 'admin_bar_menu' ] ) );
	}

	/**
	 * Data provider for supported Playground hosts.
	 *
	 * @return array
	 * @noinspection HttpUrlsUsage
	 */
	public function dp_test_constructor_playground_host(): array {
		return [
			'Playground'   => [ 'https://playground.wordpress.net/' ],
			'Live Preview' => [ 'http://wpsandbox.wordpress.net/scope:preview/' ],
		];
	}

	/**
	 * A request-dependent home URL must not authorize persistent demo setup.
	 *
	 * @param string    $host            Request hostname.
	 * @param bool|null $mode            Explicit mode, or null when undefined.
	 * @param bool      $keys_configured Whether real-mode keys were configured.
	 *
	 * @dataProvider dp_test_playground_host_without_opt_in
	 * @return void
	 */
	public function test_playground_host_without_opt_in_preserves_site_settings( string $host, ?bool $mode, bool $keys_configured ): void {
		$this->mock_playground_mode( $mode );
		$settings = [
			'mode'            => 'live',
			'site_key'        => $keys_configured ? 'configured-site-key' : '',
			'secret_key'      => $keys_configured ? 'configured-secret-key' : '',
			'protect_content' => [ 'on' ],
			'delay'           => '17',
			'whitelisted_ips' => '198.51.100.1',
			'blacklisted_ips' => '203.0.113.1',
		];
		update_option( 'hcaptcha_settings', $settings );
		update_option( 'permalink_structure', '/%year%/%postname%/' );
		delete_transient( 'hcaptcha_playground_data' );
		delete_option( Playground::SETUP_OPTION );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Preserve the original request hostname.
		$original_host        = $_SERVER['HTTP_HOST'] ?? null;
		$_SERVER['HTTP_HOST'] = $host;
		$filter               = static function (): string {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Mirror a request-dependent WordPress URL configuration.
			return 'http://' . ( $_SERVER['HTTP_HOST'] ?? '' ) . '/';
		};
		add_filter( 'home_url', $filter );

		try {
			$subject = new Playground();
			$setup   = has_action( 'plugins_loaded', [ $subject, 'setup_playground' ] );

			if ( false !== $setup ) {
				$subject->setup_playground();
			}

			self::assertFalse( $setup );
			self::assertSame( $settings, get_option( 'hcaptcha_settings' ) );
			self::assertSame( '/%year%/%postname%/', get_option( 'permalink_structure' ) );
			self::assertFalse( get_option( Playground::SETUP_OPTION ) );
			self::assertFalse( get_transient( 'hcaptcha_playground_data' ) );
		} finally {
			remove_filter( 'home_url', $filter );

			if ( null === $original_host ) {
				unset( $_SERVER['HTTP_HOST'] );
			} else {
				$_SERVER['HTTP_HOST'] = $original_host;
			}
		}
	}

	/**
	 * Both supported hostnames need an explicit opt-in, even before keys exist.
	 *
	 * @return array
	 */
	public function dp_test_playground_host_without_opt_in(): array {
		$cases = [];
		$modes = [
			'undefined' => null,
			'disabled'  => false,
		];

		foreach ( [ 'playground.wordpress.net', 'wpsandbox.wordpress.net' ] as $host ) {
			foreach ( $modes as $label => $mode ) {
				$cases[ $host . '-' . $label . '-with-keys' ]    = [ $host, $mode, true ];
				$cases[ $host . '-' . $label . '-without-keys' ] = [ $host, $mode, false ];
			}
		}

		return $cases;
	}

	/**
	 * A hostname containing the Playground domain does not enable demo setup.
	 *
	 * @param string $url Non-Playground home URL.
	 *
	 * @dataProvider dp_test_constructor_rejects_lookalike_playground_host
	 */
	public function test_constructor_rejects_lookalike_playground_host( string $url ): void {
		$filter = static function () use ( $url ) {
			return $url;
		};

		add_filter( 'home_url', $filter );

		try {
			$subject = new Playground();
		} finally {
			remove_filter( 'home_url', $filter );
		}

		self::assertFalse( has_action( 'plugins_loaded', [ $subject, 'setup_playground' ] ) );
	}

	/**
	 * Data provider for lookalike Playground hosts.
	 *
	 * @return array
	 */
	public function dp_test_constructor_rejects_lookalike_playground_host(): array {
		return [
			'Playground lookalike'   => [ 'https://playground.wordpress.net.example.com/' ],
			'Live Preview lookalike' => [ 'https://wpsandbox.wordpress.net.example.com/' ],
		];
	}

	/**
	 * Test setup_playground().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_setup_playground(): void {
		$subject = $this->make_subject();

		$subject->setup_playground();

		$data     = get_transient( 'hcaptcha_playground_data' );
		$settings = get_option( 'hcaptcha_settings' );

		self::assertTrue( $data['setup'] );
		self::assertSame( '/%postname%/', get_option( 'permalink_structure' ) );
		self::assertSame( 'pro', $settings['license'] );

		$subject = $this->make_subject( true, [ 'setup' => true ] );

		$subject->setup_playground();

		self::assertTrue( get_transient( 'hcaptcha_playground_data' )['setup'] );
	}

	/**
	 * Setup includes plugins that were active before hCaptcha.
	 */
	public function test_previously_active_samples(): void {
		$subject = $this->make_subject( false );
		$filter  = static function (): array {
			return [ 'jetpack/jetpack.php', 'woocommerce/woocommerce.php' ];
		};

		add_filter( 'option_active_plugins', $filter );

		try {
			$subject->setup_playground();
			self::assertSame( 100, has_action( 'init', [ $subject, 'setup_active_samples' ] ) );
			$subject->setup_active_samples();
			self::assertNotNull( get_page_by_path( 'jetpack-test' ) );
			self::assertNotNull( get_page_by_path( 'wc-order-tracking-test' ) );
			self::assertNull( get_page_by_path( 'wpforms-test' ) );
		} finally {
			remove_filter( 'option_active_plugins', $filter );
			remove_action( 'init', [ $subject, 'setup_active_samples' ], 100 );
		}
	}

	/**
	 * Changing Divi versions needs a second sample even without a theme name change.
	 */
	public function test_switch_divi_version(): void {
		$subject = $this->make_subject( false );
		$theme4  = $this->make_theme( '4.27.6' );
		$theme5  = $this->make_theme( '5.1.1' );

		$subject->setup_theme( 'Divi', $theme4, $theme4 );
		$first = get_page_by_path( 'divi-test' );
		self::assertNotNull( $first );

		$subject->setup_theme( 'Divi', $theme5, $theme4 );
		self::assertNotNull( get_page_by_path( 'divi5-test' ) );
		$subject->setup_theme( 'Divi', $theme4, $theme5 );
		self::assertSame( $first->ID, get_page_by_path( 'divi-test' )->ID );
	}

	/**
	 * A failed attempt without a published form must not mark the CF7 example as ready.
	 */
	public function test_retry_contact_form_sample(): void {
		$subject = $this->make_subject( false );
		$plugin  = 'contact-form-7/wp-contact-form-7.php';
		$subject->setup_plugin( $plugin, false );
		self::assertNull( get_page_by_path( 'contact-form-7-test' ) );

		$form_id = wp_insert_post(
			[
				'post_type'   => 'wpcf7_contact_form',
				'post_status' => 'publish',
				'post_title'  => 'Test contact form',
			]
		);
		$subject->setup_plugin( $plugin, false );
		$page = get_page_by_path( 'contact-form-7-test' );
		self::assertNotNull( $page );
		self::assertSame( '[contact-form-7 id="' . $form_id . '"]', $page->post_content );
	}

	/**
	 * Clearing the transient must not restore defaults on an existing playground.
	 */
	public function test_playground_after_cache_loss(): void {
		$this->make_subject()->setup_playground();
		$settings          = get_option( 'hcaptcha_settings' );
		$settings['delay'] = '25';
		update_option( 'hcaptcha_settings', $settings );
		update_option( 'permalink_structure', '/%year%/%postname%/' );
		delete_transient( 'hcaptcha_playground_data' );

		$this->make_subject()->setup_playground();

		self::assertSame( '25', get_option( 'hcaptcha_settings' )['delay'] );
		self::assertSame( '/%year%/%postname%/', get_option( 'permalink_structure' ) );
	}

	/**
	 * Remember a pre-existing setup even after the transient expires.
	 */
	public function test_playground_setup_migration(): void {
		$this->make_subject( false, [ 'setup' => true ] )->setup_playground();
		self::assertTrue( (bool) get_option( Playground::SETUP_OPTION ) );
	}

	/**
	 * Direct and suggested activation links must use the current admin mode.
	 */
	public function test_integrations_links(): void {
		$subject  = $this->make_subject( false );
		$method   = $this->set_method_accessibility( $subject, 'get_integrations_url' );
		$get_href = $this->set_method_accessibility( $subject, 'get_href' );
		$settings = hcaptcha()->settings();

		$settings->set( 'menu_position', [ 'on' ] );
		self::assertSame( admin_url( 'admin.php?page=hcaptcha&tab=integrations' ), $method->invoke( $subject ) );
		self::assertStringContainsString( 'page=hcaptcha&tab=integrations&suggest_activate=missing_status', $get_href->invoke( $subject, 'missing_status', '' ) );

		$settings->set( 'menu_position', [] );
		self::assertSame( admin_url( 'admin.php?page=hcaptcha-integrations' ), $method->invoke( $subject ) );
	}

	/**
	 * Test setup_plugin().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_setup_plugin(): void {
		$subject = $this->make_subject();

		wp_insert_post(
			[
				'post_type'   => 'wpcf7_contact_form',
				'post_status' => 'publish',
				'post_title'  => 'Contact Form',
			]
		);

		$methods = [
			'setup_contact_form_7',
			'setup_elementor_pro',
			'setup_essential_addons',
			'setup_jetpack',
			'setup_mailchimp',
			'setup_spectra',
			'setup_ultimate_addons',
			'setup_woocommerce',
			'setup_wpforms',
		];

		foreach ( $methods as $method_name ) {
			$method = $this->set_method_accessibility( $subject, $method_name );
			$method->invoke( $subject );
		}

		$subject->setup_plugin( 'unknown/unknown.php', false );

		$data = get_transient( 'hcaptcha_playground_data' );

		self::assertTrue( $data['plugins']['unknown/unknown.php'] );
		self::assertNotNull( get_page_by_path( 'contact-form-7-test' ) );
		self::assertNotNull( get_page_by_path( 'wpforms-test' ) );

		$subject = $this->make_subject( false, [ 'plugins' => [ 'jetpack/jetpack.php' => true ] ] );
		$subject->setup_plugin( 'jetpack/jetpack.php', false );

		self::assertTrue( get_transient( 'hcaptcha_playground_data' )['plugins']['unknown/unknown.php'] );
	}

	/**
	 * Test setup_theme().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_setup_theme(): void {
		$subject = $this->make_subject();
		$theme4  = $this->make_theme( '4.27.4' );
		$theme5  = $this->make_theme( '5.0.0-public-beta.2' );

		$subject->setup_theme( 'Avada', $theme4, $theme4 );
		$subject->setup_theme( 'Divi', $theme4, $theme4 );
		$subject->setup_theme( 'Divi', $theme5, $theme4 );
		$subject->setup_theme( 'Extra', $theme4, $theme4 );
		$subject->setup_theme( 'Unknown', $theme4, $theme4 );

		$data = get_transient( 'hcaptcha_playground_data' );

		self::assertTrue( $data['themes']['Avada'] );
		self::assertTrue( $data['themes']['Divi'] );
		self::assertTrue( $data['themes']['Extra'] );
		self::assertArrayNotHasKey( 'Unknown', $data['themes'] );

		$subject = $this->make_subject( false, [ 'themes' => [ 'Avada' => true ] ] );
		$subject->setup_theme( 'Avada', $theme4, $theme4 );

		self::assertTrue( get_transient( 'hcaptcha_playground_data' )['themes']['Avada'] );
	}

	/**
	 * Test display and enqueue methods.
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_display_and_enqueue_methods(): void {
		$subject = $this->make_subject();

		ob_start();
		$subject->head_styles();
		$styles = ob_get_clean();

		self::assertStringContainsString( 'playground-icon.svg', $styles );

		$subject->enqueue_scripts();

		self::assertTrue( wp_script_is( 'hcaptcha-playground' ) );
		self::assertStringContainsString(
			'HCaptchaPlaygroundObject',
			(string) wp_scripts()->get_data( 'hcaptcha-playground', 'data' )
		);
	}

	/**
	 * The tracking link follows the created page even after a slug change.
	 */
	public function test_order_tracking_url(): void {
		$subject = $this->make_subject( false );
		$this->set_method_accessibility( $subject, 'setup_woocommerce' )->invoke( $subject );
		$page = get_page_by_path( 'wc-order-tracking-test' );
		self::assertNotNull( $page );
		$method = $this->set_method_accessibility( $subject, 'get_order_tracking_url' );
		self::assertSame( get_permalink( $page ), $method->invoke( $this->make_subject( false ) ) );

		wp_update_post(
			[
				'ID'        => $page->ID,
				'post_name' => 'changed-tracking',
			]
		);
		self::assertSame( get_permalink( $page->ID ), $method->invoke( $subject ) );
	}

	/**
	 * Test admin_bar_menu().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_admin_bar_menu(): void {
		$subject = $this->make_subject();

		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';

		$bar = new WP_Admin_Bar();

		do_action( 'login_init' );
		$bar->add_node(
			[
				'id'    => 'search',
				'title' => 'Search',
			]
		);

		$subject->admin_bar_menu( $bar );

		self::assertNull( $bar->get_node( 'search' ) );
		self::assertNotNull( $bar->get_node( 'hcaptcha-menu' ) );
		self::assertNotNull( $bar->get_node( 'hcaptcha-menu-wp-login' ) );
	}

	/**
	 * Test update_menu().
	 *
	 * @return void
	 * @throws Exception Exception.
	 */
	public function test_update_menu(): void {
		$subject = $this->make_subject();

		$_REQUEST['nonce'] = 'bad nonce';
		$response          = $this->call_ajax_method( [ $subject, 'update_menu' ] );

		self::assertFalse( $response['success'] );

		$_REQUEST['nonce'] = wp_create_nonce( 'hcaptcha-playground-update-menu' );
		$response          = $this->call_ajax_method( [ $subject, 'update_menu' ] );

		self::assertFalse( $response['success'] );

		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'administrator' ] ) );

		$_REQUEST['nonce'] = wp_create_nonce( 'hcaptcha-playground-update-menu' );
		$response          = $this->call_ajax_method( [ $subject, 'update_menu' ] );

		self::assertTrue( $response['success'] );
		self::assertContains( 'hcaptcha-menu-wp-login', wp_list_pluck( $response['data'], 'id' ) );
	}

	/**
	 * Test private helper methods.
	 *
	 * @return void
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_private_helpers(): void {
		$subject            = $this->make_subject();
		$get_href           = $this->set_method_accessibility( $subject, 'get_href' );
		$is_playground_host = $this->set_method_accessibility( $subject, 'is_playground_host' );
		$is_wp_playground   = $this->set_method_accessibility( $subject, 'is_wp_playground' );
		$get_divi_slug      = $this->set_method_accessibility( $subject, 'get_divi_test_slug' );
		$insert_post        = $this->set_method_accessibility( $subject, 'insert_post' );
		$setup_permalinks   = $this->set_method_accessibility( $subject, 'setup_permalinks' );
		$setup_settings     = $this->set_method_accessibility( $subject, 'setup_settings' );

		$main             = hcaptcha();
		$original_modules = $main->modules;
		$main->modules    = [
			'WP Core' => [ [ 'wp_status', null ], '', [] ],
			'Plugin'  => [ [ 'plugin_status', null ], 'missing/missing.php', [] ],
		];

		try {
			self::assertSame( 'https://example.test/', $get_href->invoke( $subject, 'wp_status', 'https://example.test/' ) );
			self::assertStringContainsString(
				'suggest_activate=plugin_status',
				$get_href->invoke( $subject, 'plugin_status', 'https://example.test/plugin' )
			);
		} finally {
			$main->modules = $original_modules;
		}

		self::assertFalse( $is_playground_host->invoke( $subject ) );
		self::assertFalse( $is_wp_playground->invoke( $subject ) );

		$filter = static function () {
			return 'https://playground.wordpress.net/';
		};

		add_filter( 'home_url', $filter );

		try {
			self::assertTrue( $is_playground_host->invoke( $subject ) );
			self::assertFalse( $is_wp_playground->invoke( $subject ) );
		} finally {
			remove_filter( 'home_url', $filter );
		}

		$original_stylesheet = get_stylesheet();
		$this->make_theme( '4.27.4', 'Divi4' );
		switch_theme( 'Divi4' );
		try {
			self::assertSame( 'divi-test', $get_divi_slug->invoke( $subject ) );
		} finally {
			switch_theme( $original_stylesheet );
		}

		wp_insert_post(
			[
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Divi 5 Test Page',
				'post_name'   => 'divi5-test',
			]
		);

		self::assertSame( 'divi5-test', $get_divi_slug->invoke( $subject ) );

		$this->make_theme( '5.0.0', 'Divi5' );
		$this->make_theme( '1.0.0', 'not-divi', 'Not Divi' );

		try {
			switch_theme( 'Divi5' );
			self::assertSame( 'divi5-test', $get_divi_slug->invoke( $subject ) );

			switch_theme( 'Divi4' );
			self::assertSame( 'divi-test', $get_divi_slug->invoke( $subject ) );

			switch_theme( 'not-divi' );
			self::assertSame( 'divi5-test', $get_divi_slug->invoke( $subject ) );
		} finally {
			switch_theme( $original_stylesheet );
		}

		$this->set_protected_property( $subject, 'renew', false );

		$post_id = $insert_post->invoke(
			$subject,
			[
				'title'   => 'Existing Test Page',
				'name'    => 'existing-test-page',
				'content' => 'first',
			]
		);
		$same_id = $insert_post->invoke(
			$subject,
			[
				'title'   => 'Existing Test Page',
				'name'    => 'existing-test-page',
				'content' => 'second',
			]
		);

		self::assertSame( $post_id, $same_id );

		$this->set_protected_property( $subject, 'renew', true );

		$new_id = $insert_post->invoke(
			$subject,
			[
				'title'   => 'Existing Test Page',
				'name'    => 'existing-test-page',
				'content' => 'third',
			]
		);

		self::assertNotSame( $post_id, $new_id );

		$setup_permalinks->invoke( $subject );
		$setup_settings->invoke( $subject );

		self::assertSame( '/%postname%/', get_option( 'permalink_structure' ) );
		self::assertSame( 'pro', get_option( 'hcaptcha_settings' )['license'] );
	}

	/**
	 * Call the first closure registered for a hook.
	 *
	 * @param string $hook_name Hook name.
	 * @param int    $priority  Hook priority.
	 *
	 * @return void
	 */
	private function call_hook_closure( string $hook_name, int $priority = 10 ): void {
		global $wp_filter;

		$callbacks = $wp_filter[ $hook_name ]->callbacks[ $priority ] ?? [];

		foreach ( $callbacks as $callback ) {
			if ( ( $callback['function'] ?? null ) instanceof Closure ) {
				$callback['function']();

				return;
			}
		}

		self::fail( "No closure found for $hook_name." );
	}
	/**
	 * Set the explicit mode without changing other WordPress constants.
	 *
	 * @param bool|null $mode Explicit mode, or null when undefined.
	 *
	 * @return void
	 */
	private function mock_playground_mode( ?bool $mode ): void {
		$constants = get_defined_constants();
		unset( $constants['HCAPTCHA_PLAYGROUND_MODE'] );

		if ( null !== $mode ) {
			$constants['HCAPTCHA_PLAYGROUND_MODE'] = $mode;
		}

		FunctionMocker::replace(
			'defined',
			static function ( $constant_name ) use ( $constants ) {
				return array_key_exists( $constant_name, $constants );
			}
		);
		FunctionMocker::replace(
			'constant',
			static function ( $constant_name ) use ( $constants ) {
				return $constants[ $constant_name ] ?? null;
			}
		);
	}

	/**
	 * Make a Playground subject.
	 *
	 * @param bool  $renew Renew flag.
	 * @param array $data  Playground data.
	 *
	 * @return Playground
	 * @throws ReflectionException Reflection exception.
	 */
	private function make_subject( bool $renew = true, array $data = [] ): Playground {
		$reflection = new ReflectionClass( Playground::class );
		$subject    = $reflection->newInstanceWithoutConstructor();

		$this->set_protected_property( $subject, 'renew', $renew );
		$this->set_protected_property( $subject, 'data', $data );

		return $subject;
	}

	/**
	 * Make a WP_Theme instance.
	 *
	 * @param string $version    Theme version.
	 * @param string $stylesheet Theme stylesheet.
	 * @param string $name       Theme name.
	 *
	 * @return WP_Theme
	 * @noinspection PhpMethodParametersCountMismatchInspection
	 * @noinspection UnnecessaryCastingInspection
	 */
	private function make_theme( string $version, string $stylesheet = '', string $name = 'Divi' ): WP_Theme {
		global $wp_filesystem;

		require_once ABSPATH . 'wp-admin/includes/file.php';

		WP_Filesystem();

		$stylesheet = $stylesheet ?: 'divi-' . sanitize_key( $version );
		$theme_root = trailingslashit( get_temp_dir() ) . 'hcaptcha-playground-themes';
		$theme_dir  = trailingslashit( $theme_root ) . $stylesheet;

		wp_mkdir_p( $theme_dir );
		$wp_filesystem->put_contents(
			trailingslashit( $theme_dir ) . 'style.css',
			"/*\nTheme Name: $name\nVersion: $version\n*/\n",
			FS_CHMOD_FILE
		);

		register_theme_directory( $theme_root );

		global $wp_theme_directories;

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Temporary test theme root must take precedence.
		$wp_theme_directories = array_values(
			array_unique(
				array_merge( [ $theme_root ], (array) $wp_theme_directories )
			)
		);

		search_theme_directories( true );
		wp_clean_themes_cache();

		return new WP_Theme( $stylesheet, $theme_root );
	}

	/**
	 * Call an ajax method and decode the response.
	 *
	 * @param callable $callback Callback.
	 *
	 * @return array
	 * @throws Exception Exception.
	 * @noinspection ThrowRawExceptionInspection
	 * @noinspection JsonEncodingApiUsageInspection
	 */
	private function call_ajax_method( callable $callback ): array {
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function () {
					throw new Exception( 'wp_die' );
				};
			}
		);

		ob_start();

		try {
			$callback();
		} catch ( Exception $e ) {
			if ( 'wp_die' !== $e->getMessage() ) {
				throw $e;
			}
		} finally {
			remove_all_filters( 'wp_die_ajax_handler' );
			remove_all_filters( 'wp_doing_ajax' );
		}

		$json = ob_get_clean();

		return (array) json_decode( $json, true );
	}
}
