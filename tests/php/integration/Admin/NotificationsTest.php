<?php
/**
 * NotificationsTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpLanguageLevelInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\Admin;

use HCaptcha\Admin\Notifications;
use HCaptcha\Admin\OnboardingWizard;
use HCaptcha\Settings\General;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use Mockery;
use tad\FunctionMocker\FunctionMocker;

/**
 * Test NotificationsTest class.
 *
 * @group admin
 * @group notifications
 */
class NotificationsTest extends HCaptchaWPTestCase {

	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		unset( $_REQUEST['action'], $_REQUEST['nonce'] );

		parent::tearDown();
	}

	/**
	 * Test init() and init_hooks().
	 */
	public function test_init_and_init_hooks(): void {
		$subject = new Notifications();

		$subject->init();

		self::assertSame(
			10,
			has_action(
				'admin_enqueue_scripts',
				[ $subject, 'admin_enqueue_scripts' ]
			)
		);
		self::assertSame(
			10,
			has_action(
				'wp_ajax_' . Notifications::DISMISS_NOTIFICATION_ACTION,
				[ $subject, 'dismiss_notification' ]
			)
		);
		self::assertSame(
			10,
			has_action(
				'wp_ajax_' . Notifications::RESET_NOTIFICATIONS_ACTION,
				[ $subject, 'reset_notifications' ]
			)
		);
	}

	/**
	 * Test get_notifications().
	 *
	 * @param string $setting A setting which is set.
	 *
	 * @dataProvider dp_test_get_notifications
	 * @return void
	 */
	public function test_get_notifications( string $setting ): void {
		global $current_user;

		$user_id    = 1;
		$site_key   = '';
		$secret_key = '';

		delete_option( 'hcaptcha_settings' );
		hcaptcha()->init_hooks();

		$expected = [
			'register'            =>
				[
					'title'       => 'Set up hCaptcha',
					'message'     => 'To use the plugin, <a href="' . esc_url( 'https://www.hcaptcha.com/signup-interstitial/?r=wp&utm_source=wordpress&utm_medium=wpplugin&utm_campaign=sk' ) . '" target="_blank" rel="noopener noreferrer">create an hCaptcha account</a> and get your keys. Then select Live mode below and enter your keys.',
					'button'      =>
						[
							'url'    => '',
							'text'   => 'Show Setup Wizard',
							'target' => '_self',
						],
					'notice_type' => 'warning',
					'dismissible' => false,
				],
			'pro-free-trial'      =>
				[
					'title'   => 'Try Pro for free',
					'message' => 'Want low friction and custom themes? <a href="https://www.hcaptcha.com/pro/?r=wp&utm_source=wordpress&utm_medium=wpplugin&utm_campaign=not" target="_blank">hCaptcha Pro</a> is for you. <a href="https://dashboard.hcaptcha.com/?r=wp&utm_source=wordpress&utm_medium=wpplugin&utm_campaign=not" target="_blank">Start a free trial in your dashboard</a>, no credit card required.',
					'button'  =>
						[
							'url'  => 'https://www.hcaptcha.com/pro/?r=wp&utm_source=wordpress&utm_medium=wpplugin&utm_campaign=not',
							'text' => 'Try Pro',
						],
				],
			'post-leadership'     => [
				'title'   => 'hCaptcha\'s Leadership',
				'message' => 'hCaptcha Named a Technology Leader in Bot Management: 2023 SPARK Matrix™',
				'button'  => [
					'url'  => 'https://www.hcaptcha.com/post/hcaptcha-named-a-technology-leader-in-bot-management/?r=wp&utm_source=wordpress&utm_medium=wpplugin&utm_campaign=not',
					'text' => 'Read post',
				],
			],
			'please-rate'         => [
				'title'   => 'Rate hCaptcha plugin',
				'message' => 'Please rate <strong>hCaptcha for WP</strong> <a href="https://wordpress.org/support/plugin/hcaptcha-for-forms-and-more/reviews/#new-post" target="_blank" rel="noopener noreferrer">★★★★★</a> on <a href="https://wordpress.org/support/plugin/hcaptcha-for-forms-and-more/reviews/#new-post" target="_blank" rel="noopener noreferrer">WordPress.org</a>. Thank you!',
				'button'  => [
					'url'  => 'https://wordpress.org/support/plugin/hcaptcha-for-forms-and-more/reviews/#new-post',
					'text' => 'Rate',
				],
			],
			'search-integrations' => [
				'title'   => 'Search on Integrations page',
				'message' => 'You can search for plugin an themes on the Integrations page.',
				'button'  => [
					'url'  => 'http://test.test/wp-admin/options-general.php?page=hcaptcha&tab=integrations#hcaptcha-integrations-search',
					'text' => 'Start search',
				],
			],
			'enterprise-support'  => [
				'title'   => 'Support for Enterprise features',
				'message' => 'The hCaptcha plugin commenced support for Enterprise features. Solve your fraud and abuse problem today.',
				'button'  => [
					'url'  => 'https://www.hcaptcha.com/?r=wp&utm_source=wordpress&utm_medium=wpplugin&utm_campaign=not#enterprise-features',
					'text' => 'Get started',
				],
			],
			'statistics'          => [
				'title'   => 'Events statistics and Forms admin page',
				'message' => '<a href="http://test.test/wp-admin/options-general.php?page=hcaptcha&tab=advanced#statistics_1" target="_blank">Turn on</a> events statistics and <a href="http://test.test/wp-admin/options-general.php?page=hcaptcha&tab=forms" target="_blank">see</a> how your forms are used.',
				'button'  => [
					'url'  => 'http://test.test/wp-admin/options-general.php?page=hcaptcha&tab=advanced#statistics_1',
					'text' => 'Turn on stats',
				],
			],
			'events_page'         => [
				'title'   => 'Events admin page',
				'message' => '<a href="http://test.test/wp-admin/options-general.php?page=hcaptcha&tab=advanced#statistics_1" target="_blank">Turn on</a> events statistics and <a href="https://dashboard.hcaptcha.com/?r=wp&utm_source=wordpress&utm_medium=wpplugin&utm_campaign=not" target="_blank">upgrade to Pro</a> to <a href="http://test.test/wp-admin/options-general.php?page=hcaptcha&tab=events" target="_blank">see</a> retained statistics on form events.',
				'button'  => [
					'url'  => 'http://test.test/wp-admin/options-general.php?page=hcaptcha&tab=advanced#statistics_1',
					'text' => 'Turn on stats',
				],
			],
			'force'               => [
				'title'   => 'Force hCaptcha',
				'message' => 'Force hCaptcha check before submitting the form and simplify the user experience.',
				'button'  => [
					'url'  => 'http://test.test/wp-admin/options-general.php?page=hcaptcha&tab=general#force_1',
					'text' => 'Turn on force',
				],
			],
			'auto-activation'     => [
				'title'   => 'Activation of dependent plugins',
				'message' => 'Automatic activation of dependent plugins on the Integrations page. Try to activate Elementor or Woo Wishlists.',
				'button'  => [
					'url'  => 'http://test.test/wp-admin/options-general.php?page=hcaptcha&tab=integrations',
					'text' => 'Try auto-activation',
				],
			],
			'passive-mode'        => [
				'title'   => 'Friction-free “No CAPTCHA” & 99.9% passive modes',
				'message' => '<a href="https://dashboard.hcaptcha.com/?r=wp&utm_source=wordpress&utm_medium=wpplugin&utm_campaign=not" target="_blank">Upgrade to Pro</a> and use <a href="http://test.test/wp-admin/options-general.php?page=hcaptcha&tab=general#size" target="_blank">Invisible Size</a>. The hCaptcha widget will not appear, and the Challenge popup will be shown only to bots.',
				'button'  => [
					'url'      => 'http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/demo/passive-mode.gif',
					'text'     => 'See an example',
					'lightbox' => true,
				],
			],
			'protect-content'     => [
				'title'   => 'Protect Site Content',
				'message' => '<a href="http://test.test/wp-admin/options-general.php?page=hcaptcha&tab=advanced#protect_content_1" target="_blank">Protect</a> selected site URLs from bots with hCaptcha. Works best with <a href="https://dashboard.hcaptcha.com/?r=wp&utm_source=wordpress&utm_medium=wpplugin&utm_campaign=not" target="_blank">Pro</a> 99.9% passive mode.',
				'button'  => [
					'url'      => 'http://test.test/wp-content/plugins/hcaptcha-wordpress-plugin/assets/images/demo/protect-content.gif',
					'text'     => 'See an example',
					'lightbox' => true,
				],
			],
			'ai-abilities'        => [
				'title'   => 'AI-ready security actions',
				'message' => 'Selected hCaptcha features are now available via the WordPress Abilities API for automation and AI-driven threat response. WordPress 6.9 is required.',
				'button'  => [
					'url'  => 'https://wordpress.org/plugins/hcaptcha-for-forms-and-more/#how%20do%20i%20use%20the%20new%20ai%20/%20abilities%20features%3F',
					'text' => 'Read documentation',
				],
			],
			'export-import'       => [
				'title'   => 'Settings Export and Import',
				'message' => 'Export and import plugin settings from the Tools page, WP-CLI, or the WordPress Abilities API.',
				'button'  => [
					'url'  => 'http://test.test/wp-admin/options-general.php?page=hcaptcha&tab=tools',
					'text' => 'Open tools',
				],
			],
			'migration-wizard'    => [
				'title'   => 'Migration Wizard',
				'message' => 'Easily migrate from reCAPTCHA or Cloudflare Turnstile to hCaptcha. The Migration Wizard scans your site and applies changes in one click.',
				'button'  => [
					'url'  => 'http://test.test/wp-admin/options-general.php?page=hcaptcha&tab=tools#hcaptcha-migration-wizard',
					'text' => 'Open wizard',
				],
			],
			'trusted-ip-headers'  => [
				'title'   => 'Trusted IP Headers',
				'message' => 'Choose which proxy or CDN IP headers hCaptcha can trust in <a href="http://test.test/wp-admin/options-general.php?page=hcaptcha&tab=antispampage#trusted_address_headers" target="_blank">Anti-Spam settings</a>.',
				'button'  => [
					'url'  => 'http://test.test/wp-admin/options-general.php?page=hcaptcha&tab=antispampage#trusted_address_headers',
					'text' => 'Review headers',
				],
			],
			'rest-api-protection' => [
				'title'   => 'Unique REST API Protection',
				'message' => 'hCaptcha now protects selected content in WordPress REST responses and search, verifies native REST comments, and blocks REST post-password attempts when the corresponding protections are enabled. No other plugin in our October 2026 review of the 10 most-installed WordPress.org plugins tagged captcha offered all three.',
				'button'  => [
					'url'  => 'http://test.test/wp-admin/options-general.php?page=hcaptcha&tab=advanced#protect_content_1',
					'text' => 'Configure Content Protection',
				],
			],
		];

		$events_message  = '<a href="http://test.test/wp-admin/options-general.php?page=hcaptcha&tab=advanced#statistics_1" target="_blank">Turn on statistics</a> to view recorded form events.';
		$passive_message = 'Select <a href="http://test.test/wp-admin/options-general.php?page=hcaptcha&tab=general#size" target="_blank">Invisible Size</a> to use passive mode without a visible widget.';

		switch ( $setting ) {
			case 'not_empty_keys':
				$site_key   = 'some_key';
				$secret_key = 'secret_key';
				update_option(
					'hcaptcha_settings',
					[
						'site_key'   => $site_key,
						'secret_key' => $secret_key,
					]
				);

				unset( $expected['register'] );
				break;
			case 'pro':
				$expected['events_page']['message']  = $events_message;
				$expected['passive-mode']['message'] = $passive_message;
				unset( $expected['pro-free-trial'] );
				update_option(
					'hcaptcha_settings',
					[
						'license' => 'pro',
						'mode'    => 'live',
					]
				);
				break;
			case 'statistics':
				unset( $expected['statistics'] );
				$expected['events_page']['message'] = '<a href="https://dashboard.hcaptcha.com/?r=wp&utm_source=wordpress&utm_medium=wpplugin&utm_campaign=not" target="_blank">Upgrade to Pro</a> to view recorded form events.';
				$expected['events_page']['button']  = [
					'url'  => 'https://dashboard.hcaptcha.com/?r=wp&utm_source=wordpress&utm_medium=wpplugin&utm_campaign=not',
					'text' => 'Upgrade to Pro',
				];
				update_option( 'hcaptcha_settings', [ 'statistics' => 'on' ] );
				break;
			case 'statistics and pro':
				$expected['passive-mode']['message'] = $passive_message;
				unset( $expected['statistics'], $expected['events_page'], $expected['pro-free-trial'] );
				update_option(
					'hcaptcha_settings',
					[
						'statistics' => 'on',
						'license'    => 'pro',
						'mode'       => 'live',
					]
				);
				break;
			case 'force':
				unset( $expected['force'] );
				update_option( 'hcaptcha_settings', [ 'force' => [ 'on' ] ] );
				break;
			case 'pro and invisible':
				$expected['events_page']['message'] = $events_message;
				unset( $expected['passive-mode'], $expected['pro-free-trial'] );
				update_option(
					'hcaptcha_settings',
					[
						'license' => 'pro',
						'mode'    => 'live',
						'size'    => 'invisible',
					]
				);
				break;
			case 'protect_content':
				unset( $expected['protect-content'] );
				update_option( 'hcaptcha_settings', [ 'protect_content' => [ 'on' ] ] );
				break;
			case 'antispam':
				unset( $expected['antispam'] );
				update_option( 'hcaptcha_settings', [ 'antispam' => [ 'on' ] ] );
				break;
		}

		add_filter(
			'hcap_settings_init_args',
			static function ( $args ) {
				$args['mode'] = 'tabs';

				return $args;
			}
		);
		add_filter(
			'hcap_site_key',
			static function () use ( $site_key ) {
				return $site_key;
			}
		);
		add_filter(
			'hcap_secret_key',
			static function () use ( $secret_key ) {
				return $secret_key;
			}
		);

		unset( $current_user );
		wp_set_current_user( $user_id );
		hcaptcha()->init_hooks();
		set_current_screen( 'hcaptcha' );
		do_action( 'admin_menu' );

		if ( isset( $expected['register'] ) ) {
			$expected['register']['button']['url'] = add_query_arg(
				[
					OnboardingWizard::STEP_PARAM  => 1,
					OnboardingWizard::NONCE_PARAM => wp_create_nonce( OnboardingWizard::STEP_ACTION ),
				],
				hcaptcha()->settings()->tab_url( General::class )
			);
		}

		$subject = Mockery::mock( Notifications::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		self::assertSame( $expected, $subject->get_notifications() );
	}

	/**
	 * Data provider for test_get_notifications().
	 *
	 * @return array
	 */
	public function dp_test_get_notifications(): array {
		$keys = [
			'not_empty_keys',
			'pro',
			'statistics',
			'statistics and pro',
			'force',
			'pro and invisible',
			'protect_content',
			'antispam',
		];

		foreach ( $keys as $key ) {
			$settings[ $key ] = [ $key ];
		}

		return $settings;
	}

	/**
	 * Test cf7_admin_notification() when CF7 is present and a form exists.
	 */
	public function test_cf7_admin_notification_with_form(): void {
		// Mock that CF7 class exists.
		FunctionMocker::replace(
			'class_exists',
			static function ( $name ) {
				return 'WPCF7_ContactForm' === $name;
			}
		);

		$form_id = wp_insert_post(
			[
				'post_type'   => 'wpcf7_contact_form',
				'post_status' => 'publish',
			]
		);

		$expected_url = "http://test.test/wp-admin/?page=wpcf7&post=$form_id&action=edit#postbox-container-live";

		hcaptcha()->settings()->set( 'cf7_status', [ 'live' ] );

		$subject = Mockery::mock( Notifications::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$notifications = $subject->get_notifications();

		self::assertArrayHasKey( 'admin-cf7', $notifications );
		self::assertSame(
			[
				'title'   => 'Live form in Contact Form 7 admin',
				'message' => 'With the hCaptcha plugin, you can see a live form on the form edit admin page.',
				'button'  => [
					'url'  => $expected_url,
					'text' => 'Use live form',
				],
			],
			$notifications['admin-cf7']
		);

		foreach ( [ 'form', 'embed' ] as $mode ) {
			hcaptcha()->settings()->set( 'cf7_status', [ $mode ] );
			$button = $subject->get_notifications()['admin-cf7']['button'];

			self::assertSame( 'Enable live form', $button['text'] );
			self::assertStringEndsWith( 'tab=integrations#cf7_status_3', $button['url'] );
		}
	}

	/**
	 * Test cf7_admin_notification() when CF7 is present, but no forms exist.
	 */
	public function test_cf7_admin_notification_without_forms(): void {
		FunctionMocker::replace(
			'class_exists',
			static function ( $name ) {
				return 'WPCF7_ContactForm' === $name;
			}
		);

		$subject = Mockery::mock( Notifications::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$notifications = $subject->get_notifications();

		self::assertArrayNotHasKey( 'admin-cf7', $notifications );
	}

	/**
	 * Test show().
	 *
	 * @return void
	 * @noinspection HtmlUnknownAttribute
	 * @noinspection HtmlUnknownTarget
	 */
	public function test_show(): void {
		global $current_user;

		unset( $current_user );

		$user_id = 1;

		wp_set_current_user( $user_id );

		$site_key   = '';
		$secret_key = '';

		delete_option( 'hcaptcha_settings' );
		add_filter(
			'hcap_settings_init_args',
			static function ( $args ) {
				$args['mode'] = 'tabs';

				return $args;
			}
		);
		hcaptcha()->init_hooks();
		set_current_screen( 'hcaptcha' );
		do_action( 'admin_menu' );

		add_filter(
			'hcap_site_key',
			static function () use ( $site_key ) {
				return $site_key;
			}
		);
		add_filter(
			'hcap_secret_key',
			static function () use ( $secret_key ) {
				return $secret_key;
			}
		);

		$expected = '
<div id="hcaptcha-notifications" class="">
	<div id="hcaptcha-notifications-header">
		Notifications
	</div>
	<div class="hcaptcha-notification notice notice-warning inline" data-id="register">
		<div class="hcaptcha-notification-title"> Set up hCaptcha </div>
		<p>To use the plugin, <a href="https://www.hcaptcha.com/signup-interstitial/?r=wp&amp;utm_source=wordpress&amp;utm_medium=wpplugin&amp;utm_campaign=sk" target="_blank" rel="noopener noreferrer">create an hCaptcha account</a> and get your keys. Then select Live mode below and enter your keys.</p>
		<div class="hcaptcha-notification-buttons hidden">
			<a href="http://test.test/wp-admin/options-general.php?page=hcaptcha&amp;tab=general&amp;onboarding=1&amp;hcaptcha_onboarding_nonce=NONCE" class="button button-primary " target="_self"> Show Setup Wizard </a>
		</div>
	</div>
	<div
			class="hcaptcha-notification notice notice-info is-dismissible inline"
			data-id="pro-free-trial">
		<div class="hcaptcha-notification-title">
			Try Pro for free
		</div>
		<p>Want low friction and custom themes? <a
				href="https://www.hcaptcha.com/pro/?r=wp&amp;utm_source=wordpress&amp;utm_medium=wpplugin&amp;utm_campaign=not"
				target="_blank">hCaptcha Pro</a> is for you. <a
				href="https://dashboard.hcaptcha.com/?r=wp&amp;utm_source=wordpress&amp;utm_medium=wpplugin&amp;utm_campaign=not"
				target="_blank">Start a free trial in your dashboard</a>, no credit card required.</p>
		<div class="hcaptcha-notification-buttons hidden">
			<a href="https://www.hcaptcha.com/pro/?r=wp&#038;utm_source=wordpress&#038;utm_medium=wpplugin&#038;utm_campaign=not"
			   class="button button-primary " target="_blank">
				Try Pro </a>
		</div>
	</div>
	<div
			class="hcaptcha-notification notice notice-info is-dismissible inline"
			data-id="post-leadership">
		<div class="hcaptcha-notification-title">
			hCaptcha&#039;s Leadership
		</div>
		<p>hCaptcha Named a Technology Leader in Bot Management: 2023 SPARK Matrix™</p>
		<div class="hcaptcha-notification-buttons hidden">
			<a href="https://www.hcaptcha.com/post/hcaptcha-named-a-technology-leader-in-bot-management/?r=wp&#038;utm_source=wordpress&#038;utm_medium=wpplugin&#038;utm_campaign=not"
			   class="button button-primary " target="_blank">
				Read post </a>
		</div>
	</div>
	<div id="hcaptcha-notifications-footer">
		<div id="hcaptcha-navigation">
			<span>
				<span id="hcaptcha-navigation-page">1</span> of <span id="hcaptcha-navigation-pages">3</span>
			</span>
			<button type="button" class="prev button disabled" aria-label="Previous notification" disabled></button>
			<button type="button" class="next button " aria-label="Next notification"></button>
		</div>
	</div>
</div>
';

		$expected = $this->trim_tags( $expected );

		$subject = new Notifications();

		ob_start();
		$subject->show();
		$actual = $this->trim_tags( ob_get_clean() );

		$header  = '<div id="hcaptcha-notifications" class=""> <div id="hcaptcha-notifications-header"> Notifications </div>';
		$body    = '<div .+</div>';
		$footer  = '<div id="hcaptcha-notifications-footer"> <div id="hcaptcha-navigation"> <span> <span id="hcaptcha-navigation-page">1</span> of <span id="hcaptcha-navigation-pages">x</span> </span> <button type="button" class="prev button disabled" aria-label="Previous notification" disabled></button> <button type="button" class="next button " aria-label="Next notification"></button> </div> </div> </div>';
		$pattern = "#($header) ($body) ($footer)#";

		preg_match( $pattern, $expected, $expected_matches );
		preg_match( $pattern, $actual, $actual_matches );

		self::assertSame( $expected_matches[1], $actual_matches[1] );
		self::assertSame( $expected_matches[3], $actual_matches[3] );

		$expected_body = $expected_matches[2];
		$actual_body   = $actual_matches[2];

		$notification_pattern = '#<div class="hcaptcha-notification notice.+?> <div .+?>.+?</div> <p>.+?</p> <div .+?>.+?</div> </div>#s';

		preg_match_all(
			$notification_pattern,
			$expected_body,
			$expected_notifications
		);
		preg_match_all(
			$notification_pattern,
			$actual_body,
			$actual_notifications
		);

		$expected_notifications = $expected_notifications[0];
		$actual_notifications   = $actual_notifications[0];
		$actual_notifications   = preg_replace( '/hcaptcha_onboarding_nonce=[^"&]+/', 'hcaptcha_onboarding_nonce=NONCE', $actual_notifications );
		$actual_notifications   = $this->normalize_anchor_attributes( $actual_notifications );

		$expected_notifications = str_replace( [ '&#038;', '&#38;' ], '&amp;', $expected_notifications );
		$actual_notifications   = str_replace( [ '&#038;', '&#38;' ], '&amp;', $actual_notifications );

		$sorted_actual_notifications = [];

		foreach ( $actual_notifications as $actual_notification ) {
			preg_match( '/data-id="(.+?)"/', $actual_notification, $m );
			$data_id = $m[1];

			foreach ( $expected_notifications as $key => $expected_notification ) {
				if ( false !== strpos( $expected_notification, $data_id ) ) {
					$sorted_actual_notifications[ $key ] = $actual_notification;
				}
			}
		}

		ksort( $sorted_actual_notifications );

		self::assertSame( $expected_notifications, $sorted_actual_notifications );

		// Dismiss Pro notification.
		update_user_meta( $user_id, Notifications::HCAPTCHA_DISMISSED_META_KEY, [ 'pro-free-trial' ] );

		$dismissed_notification = '
<div
		class="hcaptcha-notification notice notice-info is-dismissible inline"
		data-id="pro-free-trial">
	<div class="hcaptcha-notification-title">
		Try Pro for free
	</div>
	<p>Want low friction and custom themes? <a
			href="https://www.hcaptcha.com/pro/?r=wp&amp;utm_source=wordpress&amp;utm_medium=wpplugin&amp;utm_campaign=not"
			target="_blank">hCaptcha Pro</a> is for you. <a
			href="https://dashboard.hcaptcha.com/?r=wp&amp;utm_source=wordpress&amp;utm_medium=wpplugin&amp;utm_campaign=not"
			target="_blank">Start a free trial in your dashboard</a>, no credit card required.</p>
	<div class="hcaptcha-notification-buttons hidden">
		<a href="https://www.hcaptcha.com/pro/?r=wp&#038;utm_source=wordpress&#038;utm_medium=wpplugin&#038;utm_campaign=not"
		   class="button button-primary " target="_blank">
			Try Pro </a>
	</div>
</div>
';

		$expected = str_replace( $this->trim_tags( $dismissed_notification ), '', $expected );
		$expected = $this->trim_tags( $expected );

		// Set shuffle to true.
		add_filter( 'hcap_shuffle_notifications', '__return_true' );

		ob_start();

		$subject->show();

		$actual = $this->trim_tags( ob_get_clean() );

		preg_match( $pattern, $expected, $expected_matches );
		preg_match( $pattern, $actual, $actual_matches );

		self::assertSame( $expected_matches[1], $actual_matches[1] );
		self::assertSame( $expected_matches[3], $actual_matches[3] );

		$expected_body = $expected_matches[2];
		$actual_body   = $actual_matches[2];

		preg_match_all(
			$notification_pattern,
			$expected_body,
			$expected_notifications
		);
		preg_match_all(
			$notification_pattern,
			$actual_body,
			$actual_notifications
		);

		$expected_notifications = $expected_notifications[0];
		$actual_notifications   = $actual_notifications[0];
		$actual_notifications   = preg_replace( '/hcaptcha_onboarding_nonce=[^"&]+/', 'hcaptcha_onboarding_nonce=NONCE', $actual_notifications );
		$actual_notifications   = $this->normalize_anchor_attributes( $actual_notifications );

		$expected_notifications = str_replace( [ '&#038;', '&#38;' ], '&amp;', $expected_notifications );
		$actual_notifications   = str_replace( [ '&#038;', '&#38;' ], '&amp;', $actual_notifications );

		$sorted_actual_notifications = [];

		foreach ( $actual_notifications as $actual_notification ) {
			preg_match( '/data-id="(.+?)"/', $actual_notification, $m );
			$data_id = $m[1];

			foreach ( $expected_notifications as $key => $expected_notification ) {
				if ( false !== strpos( $expected_notification, $data_id ) ) {
					$sorted_actual_notifications[ $key ] = $actual_notification;
				}
			}
		}

		ksort( $sorted_actual_notifications );

		self::assertSame( $expected_notifications, $sorted_actual_notifications );
	}

	/**
	 * The reset control should ignore dismissed notifications that cannot currently appear.
	 */
	public function test_has_dismissed_notifications(): void {
		$user_id = 1;

		wp_set_current_user( $user_id );

		$subject = Mockery::mock( Notifications::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();
		$subject->shouldReceive( 'get_notifications' )->andReturn(
			[
				'register' => [ 'dismissible' => false ],
				'active'   => [],
			]
		);

		delete_user_meta( $user_id, Notifications::HCAPTCHA_DISMISSED_META_KEY );
		self::assertFalse( $subject->has_dismissed_notifications() );

		update_user_meta( $user_id, Notifications::HCAPTCHA_DISMISSED_META_KEY, [ 'register', 'removed' ] );
		self::assertFalse( $subject->has_dismissed_notifications() );

		update_user_meta( $user_id, Notifications::HCAPTCHA_DISMISSED_META_KEY, [ 'active' ] );
		self::assertTrue( $subject->has_dismissed_notifications() );
	}

	/**
	 * Test that setup shows a single warning even if the old registration notice was dismissed.
	 */
	public function test_show_setup_only(): void {
		$user_id = 1;

		wp_set_current_user( $user_id );
		delete_option( 'hcaptcha_settings' );
		hcaptcha()->init_hooks();
		add_filter( 'hcap_site_key', '__return_empty_string' );
		add_filter( 'hcap_secret_key', '__return_empty_string' );
		update_user_meta( $user_id, Notifications::HCAPTCHA_DISMISSED_META_KEY, [ 'register' ] );

		$subject = new Notifications();

		ob_start();
		$subject->show( true );
		$output = ob_get_clean();

		self::assertSame( 1, substr_count( $output, 'class="hcaptcha-notification notice' ) );
		self::assertStringContainsString( 'class="hcaptcha-setup-notice"', $output );
		self::assertStringContainsString( 'notice-warning', $output );
		self::assertStringContainsString( 'Then select Live mode below and enter your keys.', $output );
		self::assertStringContainsString( 'Show Setup Wizard', $output );
		self::assertStringContainsString( 'target="_self"', $output );
		self::assertStringNotContainsString( 'is-dismissible', $output );
	}

	/**
	 * Test show() without notifications.
	 *
	 * @return void
	 */
	public function test_show_without_notifications(): void {
		global $current_user;

		$user_id  = 1;
		$expected = '';

		$subject = Mockery::mock( Notifications::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		$notifications = $subject->get_notifications();
		$dismissed     = array_keys( $notifications );

		unset( $current_user );
		wp_set_current_user( $user_id );
		update_user_meta( $user_id, Notifications::HCAPTCHA_DISMISSED_META_KEY, $dismissed );

		ob_start();
		$subject->show();
		self::assertSame( $expected, ob_get_clean() );
	}

	/**
	 * Test show() without shuffle.
	 *
	 * @return void
	 */
	public function test_show_without_shuffle(): void {
		global $current_user;

		unset( $current_user );

		$user_id = 1;

		wp_set_current_user( $user_id );

		$site_key   = '';
		$secret_key = '';

		delete_option( 'hcaptcha_settings' );
		hcaptcha()->init_hooks();

		add_filter(
			'hcap_site_key',
			static function () use ( $site_key ) {
				return $site_key;
			}
		);
		add_filter(
			'hcap_secret_key',
			static function () use ( $secret_key ) {
				return $secret_key;
			}
		);

		// Set shuffle to false.
		add_filter( 'hcap_shuffle_notifications', '__return_false' );

		$subject = Mockery::mock( Notifications::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		// Get notifications in their original order.
		$notifications = $subject->get_notifications();

		// Expected order is the reverse of the original order.
		$expected_order = array_reverse( array_keys( $notifications ) );

		ob_start();

		$subject->show();

		$output = ob_get_clean();

		// Extract notification IDs from the output in the order they appear.
		preg_match_all( '/data-id="([^"]+)"/', $output, $matches );

		$actual_order = $matches[1];

		// Verify that the notifications are displayed in reverse order.
		self::assertSame( $expected_order, $actual_order );
	}

	/**
	 * Test admin_enqueue_scripts().
	 *
	 * @return void
	 * @noinspection JsonEncodingApiUsageInspection
	 */
	public function test_admin_enqueue_scripts(): void {
		$params         = [
			'ajaxUrl'                   => 'http://test.test/wp-admin/admin-ajax.php',
			'dismissNotificationAction' => Notifications::DISMISS_NOTIFICATION_ACTION,
			'dismissNotificationNonce'  => wp_create_nonce( Notifications::DISMISS_NOTIFICATION_ACTION ),
			'dismissNotificationError'  => __( 'Error dismissing notification.', 'hcaptcha-for-forms-and-more' ),
			'resetNotificationAction'   => Notifications::RESET_NOTIFICATIONS_ACTION,
			'resetNotificationNonce'    => wp_create_nonce( Notifications::RESET_NOTIFICATIONS_ACTION ),
		];
		$expected_extra = [
			'group' => 1,
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			'data'  => 'var HCaptchaNotificationsObject = ' . json_encode( $params, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ';',
		];

		$subject = new Notifications();

		$subject->admin_enqueue_scripts();

		self::assertTrue( wp_script_is( Notifications::HANDLE ) );

		$script = wp_scripts()->registered[ Notifications::HANDLE ];
		self::assertSame( HCAPTCHA_URL . '/assets/js/notifications.min.js', $script->src );
		self::assertSame( [ 'jquery' ], $script->deps );
		self::assertSame( HCAPTCHA_VERSION, $script->ver );
		self::assertSame( $expected_extra, $script->extra );

		self::assertTrue( wp_style_is( Notifications::HANDLE ) );
		$style = wp_styles()->registered[ Notifications::HANDLE ];
		self::assertSame( HCAPTCHA_URL . '/assets/css/notifications.min.css', $style->src );
		self::assertSame( [], $style->deps );
		self::assertSame( HCAPTCHA_VERSION, $style->ver );
	}

	/**
	 * Test dismiss_notification().
	 *
	 * @return void
	 */
	public function test_dismiss_notification(): void {
		$user_id = 1;

		wp_set_current_user( $user_id );

		$action   = Notifications::DISMISS_NOTIFICATION_ACTION;
		$nonce    = wp_create_nonce( $action );
		$key      = 'some-notification';
		$die_arr  = [];
		$expected = [
			'',
			'',
			[ 'response' => null ],
		];

		$_REQUEST['action'] = $action;
		$_REQUEST['nonce']  = $nonce;
		$_POST['id']        = $key;

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () use ( &$die_arr ) {
				return static function ( $message, $title, $args ) use ( &$die_arr ) {
					$die_arr = [ $message, $title, $args ];
				};
			}
		);

		$subject = new Notifications();

		ob_start();
		$subject->dismiss_notification();
		$json = ob_get_clean();

		$dismissed = get_user_meta( $user_id, Notifications::HCAPTCHA_DISMISSED_META_KEY, true );

		self::assertSame( [ $key ], $dismissed );
		self::assertSame( $expected, $die_arr );
		self::assertSame( '{"success":true}', $json );
	}

	/**
	 * Test dismiss_notification() with bad ajax referer.
	 *
	 * @return void
	 */
	public function test_dismiss_notification_with_bad_ajax_referer(): void {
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

		$subject = new Notifications();

		ob_start();
		$subject->dismiss_notification();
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
	 * Test dismiss_notification() when a user has no caps.
	 *
	 * @return void
	 */
	public function test_dismiss_notification_when_user_has_no_caps(): void {
		$action = Notifications::DISMISS_NOTIFICATION_ACTION;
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

		$subject = new Notifications();

		ob_start();
		$subject->dismiss_notification();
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
	 * Test dismiss_notification() when there is an update error.
	 *
	 * @return void
	 */
	public function test_dismiss_notification_when_update_error(): void {
		$user_id = 1;

		wp_set_current_user( $user_id );

		$action = Notifications::DISMISS_NOTIFICATION_ACTION;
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

		$subject = new Notifications();

		// Test the case when no notification id was sent.
		ob_start();
		$subject->dismiss_notification();
		$json = ob_get_clean();

		self::assertSame( $expected, $die_arr );
		self::assertSame(
			0,
			strpos(
				$json,
				'{"success":false,"data":"Error dismissing notification."}'
			)
		);

		$key         = 'some-notification';
		$_POST['id'] = $key;

		// Test the case when the notification was already dismissed.
		update_user_meta( $user_id, Notifications::HCAPTCHA_DISMISSED_META_KEY, [ $key ] );

		ob_start();
		$subject->dismiss_notification();
		$json = ob_get_clean();

		self::assertSame( $expected, $die_arr );
		self::assertSame(
			0,
			strpos(
				$json,
				'{"success":false,"data":"Error dismissing notification."}'
			)
		);

		// Test the case when it is unable to write to user_meta.
		delete_user_meta( $user_id, Notifications::HCAPTCHA_DISMISSED_META_KEY );
		add_filter( 'update_user_metadata', '__return_false' );

		ob_start();
		$subject->dismiss_notification();
		$json = ob_get_clean();

		self::assertSame( $expected, $die_arr );
		self::assertSame(
			0,
			strpos(
				$json,
				'{"success":false,"data":"Error dismissing notification."}'
			)
		);
	}

	/**
	 * Test reset_notifications().
	 *
	 * @return void
	 */
	public function test_reset_notifications(): void {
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

		$subject = Mockery::mock( Notifications::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		// Test the case when a bad admin referer.
		ob_start();
		$subject->reset_notifications();
		$json = ob_get_clean();

		self::assertSame( $expected, $die_arr );
		self::assertSame(
			0,
			strpos(
				$json,
				'{"success":false,"data":"Your session has expired. Please reload the page."}'
			)
		);

		$action = Notifications::RESET_NOTIFICATIONS_ACTION;
		$nonce  = wp_create_nonce( $action );

		$_REQUEST['action'] = $action;
		$_REQUEST['nonce']  = $nonce;

		// Test the case when a user has no caps.
		ob_start();
		$subject->reset_notifications();
		$json = ob_get_clean();

		self::assertSame( $expected, $die_arr );
		self::assertSame(
			0,
			strpos(
				$json,
				'{"success":false,"data":"You are not allowed to perform this action."}'
			)
		);

		$user_id = 1;

		wp_set_current_user( $user_id );

		$nonce = wp_create_nonce( $action );

		$_REQUEST['nonce'] = $nonce;

		// Test the case when we cannot delete user meta.
		ob_start();
		$subject->reset_notifications();
		$json = ob_get_clean();

		add_filter( 'delete_user_metadata', '__return_false' );

		self::assertSame( $expected, $die_arr );
		self::assertSame(
			0,
			strpos(
				$json,
				'{"success":false,"data":"Error removing dismissed notifications."}'
			)
		);

		update_user_meta( $user_id, Notifications::HCAPTCHA_DISMISSED_META_KEY, [ 'some-key' ] );
		remove_all_filters( 'delete_user_metadata' );

		// Test a successful case.
		add_filter( 'hcap_shuffle_notifications', '__return_false' );

		ob_start();
		$subject->show();
		$notifications = wp_json_encode( wp_kses_post( ob_get_clean() ) );

		ob_start();
		$subject->reset_notifications();
		$json = ob_get_clean();

		$dismissed = get_user_meta( $user_id, Notifications::HCAPTCHA_DISMISSED_META_KEY, true );

		self::assertSame( '', $dismissed );
		self::assertSame( $expected, $die_arr );
		self::assertSame( '{"success":true,"data":' . $notifications . '}', $json );
	}

	/**
	 * Test make_key_first().
	 *
	 * @return void
	 */
	public function test_make_key_first(): void {
		$subject = Mockery::mock( Notifications::class )->makePartial();
		$subject->shouldAllowMockingProtectedMethods();

		$notifications = [
			'first'  => 'first',
			'second' => 'second',
			'third'  => 'third',
		];
		$expected      = [
			'third'  => 'third',
			'first'  => 'first',
			'second' => 'second',
		];

		self::assertSame( $notifications, $subject->make_key_first( $notifications, 'some' ) );
		self::assertSame( $expected, $subject->make_key_first( $notifications, 'third' ) );
	}

	/**
	 * Trim spaces before and after tags.
	 * Cut pages span as it may contain different numbers of pages.
	 *
	 * @param string $html Html.
	 *
	 * @return string
	 */
	private function trim_tags( string $html ): string {
		return preg_replace(
			[ '/\s+/', '#(<span id="hcaptcha-navigation-pages">)\d+?(</span>)#' ],
			[ ' ', '$1x$2' ],
			trim( $html )
		);
	}

	/**
	 * Normalize the anchor attribute order changed by WordPress 7.2.
	 *
	 * @param string[] $notifications Notification HTML fragments.
	 *
	 * @return string[]
	 * @noinspection HtmlUnknownTarget
	 * @noinspection UnnecessaryCastingInspection
	 */
	private function normalize_anchor_attributes( array $notifications ): array {
		return array_map(
			static function ( string $notification ): string {
				$notification = str_replace( 'rel="noopener noreferrer" target="_blank"', 'target="_blank" rel="noopener noreferrer"', $notification );

				return (string) preg_replace(
					'/<a class="([^"]+)" href="([^"]+)" target="([^"]+)">/',
					'<a href="$2" class="$1" target="$3">',
					$notification
				);
			},
			$notifications
		);
	}
}
