<?php
/**
 * ForumActivityTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Multisite;

use HCaptcha\ProtectContent\ProtectContent;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;

/** Native network activity must resolve bbPress sources on their owning site. */
class ForumActivityTest extends HCaptchaPluginWPTestCase {

	/**
	 * Native activity integrations.
	 *
	 * @var string[]
	 */
	protected static $plugin = [ 'buddypress/bp-loader.php', 'bbpress/bbpress.php' ];

	/**
	 * Native components register their runtime on these hooks.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [ 'plugins_loaded', 'setup_theme', 'after_setup_theme', 'init' ];

	/**
	 * Replay nested native lifecycle hooks after the WordPress test bootstrap.
	 *
	 * @var bool
	 */
	protected static bool $force_plugin_load_hooks = true;

	/** Native dependencies remain optional for a root-only CI install. */
	public function setUp(): void {
		foreach ( self::$plugin as $plugin ) {
			if ( ! is_file( WP_PLUGIN_DIR . '/' . $plugin ) ) {
				self::markTestSkipped( 'Native forum activity fixtures are not installed.' );
			}
		}
		if ( ! function_exists( 'hcaptcha' ) ) {
			require_once dirname( __DIR__, 3 ) . '/hcaptcha.php';
			hcaptcha()->init_hooks();
		}
		parent::setUp();
	}

	/** Enable the native shared activity stream. */
	protected function before_load_test_plugins(): void {
		add_filter(
			'bp_active_components',
			static function ( $components ) {
				$components['activity'] = '1';
				return $components;
			}
		);
	}

	/** Native bbPress topic and reply activity must use the source site's post IDs. */
	public function test_cross_site_forum_activity(): void {
		self::assertTrue( is_multisite() );
		$blog = self::factory()->blog->create();
		$user = self::factory()->user->create( [ 'role' => 'subscriber' ] );
		require_once WP_PLUGIN_DIR . '/buddypress/bp-core/admin/bp-core-admin-schema.php';
		bp_core_install_activity_streams();
		require_once WP_PLUGIN_DIR . '/bbpress/includes/extend/buddypress/activity.php';
		$native = new \BBP_BuddyPress_Activity();
		switch_to_blog( $blog );
		try {
			add_user_to_blog( $blog, $user, 'subscriber' );
			$forum  = bbp_insert_forum(
				[
					'post_title'  => 'Public forum',
					'post_status' => 'publish',
				]
			);
			$topic  = bbp_insert_topic(
				[
					'post_title'   => 'PRIVATE-FORUM-MARKER',
					'post_content' => 'PRIVATE-TOPIC-CONTENT',
					'post_status'  => 'publish',
					'post_parent'  => $forum,
					'post_author'  => $user,
				],
				[ 'forum_id' => $forum ]
			);
			$reply  = bbp_insert_reply(
				[
					'post_content' => 'PRIVATE-REPLY-CONTENT',
					'post_status'  => 'publish',
					'post_parent'  => $topic,
					'post_author'  => $user,
				],
				[
					'forum_id' => $forum,
					'topic_id' => $topic,
				]
			);
			$public = bbp_insert_topic(
				[
					'post_title'   => 'Public topic',
					'post_content' => 'PUBLIC-TOPIC-CONTENT',
					'post_status'  => 'publish',
					'post_parent'  => $forum,
					'post_author'  => $user,
				],
				[ 'forum_id' => $forum ]
			);
			$native->topic_create( $topic, $forum, [], $user );
			$native->reply_create( $reply, $topic, $forum, [], $user );
			$native->topic_create( $public, $forum, [], $user );
			$activities = [ (int) get_post_meta( $topic, '_bbp_activity_id', true ), (int) get_post_meta( $reply, '_bbp_activity_id', true ), (int) get_post_meta( $public, '_bbp_activity_id', true ) ];
			self::assertNotContains( 0, $activities );
			$url = get_permalink( $topic );
		} finally {
			restore_current_blog();
		}
		$baseline = bp_activity_get_specific( [ 'activity_ids' => $activities ] );
		self::assertCount( 3, $baseline['activities'] );
		self::assertStringContainsString( 'PRIVATE-TOPIC-CONTENT', wp_json_encode( $baseline ) );
		update_site_option( 'hcaptcha_settings_network_wide', [ 'on' ] );
		update_site_option(
			'hcaptcha_settings',
			[
				'protect_content' => [ 'on' ],
				'protected_urls'  => $url,
			]
		);
		hcaptcha()->init_hooks();
		$subject = new ProtectContent();
		$subject->init();
		$result = bp_activity_get_specific( [ 'activity_ids' => $activities ] );
		self::assertCount( 3, $result['activities'] );
		self::assertStringNotContainsString( 'PRIVATE-TOPIC-CONTENT', wp_json_encode( $result ) );
		self::assertStringNotContainsString( 'PRIVATE-REPLY-CONTENT', wp_json_encode( $result ) );
		self::assertStringContainsString( 'PUBLIC-TOPIC-CONTENT', wp_json_encode( $result ) );
		self::assertSame( 'PRIVATE-TOPIC-CONTENT', wp_cache_get( $activities[0], 'bp_activity' )->content, 'Redaction must leave the native shared object cache unchanged.' );
		switch_to_blog( $blog );
		try {
			$session = 'v1.' . str_repeat( 'a', 64 );
			$this->set_protected_property( $subject, 'resource_scope', $url );
			$_COOKIE['hcaptcha_content_protection_session'] = $session;
			$_COOKIE['hcaptcha_content_protection']         = $this->set_method_accessibility( $subject, 'create_clearance' )->invoke( $subject, $session, time() );
			self::assertFalse( $subject->is_hidden_object( get_post( $topic ) ) );
		} finally {
			restore_current_blog();
		}
		$result = bp_activity_get_specific( [ 'activity_ids' => $activities ] );
		self::assertStringContainsString( 'PRIVATE-TOPIC-CONTENT', wp_json_encode( $result ) );
		self::assertStringContainsString( 'PRIVATE-REPLY-CONTENT', wp_json_encode( $result ) );
		unset( $_COOKIE['hcaptcha_content_protection_session'], $_COOKIE['hcaptcha_content_protection'] );
		$editor = self::factory()->user->create( [ 'role' => 'editor' ] );
		wp_set_current_user( $editor );
		$result = bp_activity_get_specific( [ 'activity_ids' => $activities ] );
		self::assertStringNotContainsString( 'PRIVATE-TOPIC-CONTENT', wp_json_encode( $result ) );
		wp_set_current_user( $user );
		$result = bp_activity_get_specific( [ 'activity_ids' => $activities ] );
		self::assertStringContainsString( 'PRIVATE-TOPIC-CONTENT', wp_json_encode( $result ) );
		self::assertStringContainsString( 'PRIVATE-REPLY-CONTENT', wp_json_encode( $result ) );
	}
}
