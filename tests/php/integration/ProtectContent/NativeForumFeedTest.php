<?php
/**
 * Current wpForo RSS serialization regressions.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\ProtectContent;

use HCaptcha\ProtectContent\ProtectContent;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use RuntimeException;
use wpforo\classes\Feed;

/** Exercise native queries and the arguments passed to wpForo's terminal RSS writer. */
class NativeForumFeedTest extends HCaptchaPluginWPTestCase {

	/**
	 * Native plugin under test.
	 *
	 * @var string
	 */
	protected static $plugin = 'wpforo/wpforo.php';

	/**
	 * Native base classes initialize on this lifecycle hook.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [ 'after_setup_theme', 'init' ];

	/**
	 * Replay hooks after the test framework resets action counters.
	 *
	 * @var bool
	 */
	protected static bool $force_plugin_load_hooks = true;

	/**
	 * Native forum, topic and post IDs keyed by public/hidden status.
	 *
	 * @var array[]
	 */
	private array $records = [];

	/**
	 * Request and writer state restored after each test.
	 *
	 * @var array
	 */
	private array $saved = [];

	/** The native RSS action is installed only during a front-end bootstrap. */
	protected function before_load_test_plugins(): void {
		set_current_screen( 'front' );
	}

	/** Load real wpForo and create rows in its own schema in the isolated test database. */
	public function setUp(): void {
		set_current_screen( 'edit-post' );
		parent::setUp();
		WPF()->init();
		// The shared integration database may retain its installed marker without native tables.
		wpforo_create_tables();
		$this->prepare_native_tables();
		wpforo_import_default_accesses();
		wpforo_import_default_usergroups();
		$this->set_permalink_structure( '/%postname%/' );
		$this->saved = [ WPF()->GET, WPF()->feed, WPF()->current_user_groupids, WPF()->current_user_accesses, WPF()->current_object, WPF()->cache->dir ];
		$cache_dir   = wp_upload_dir()['basedir'] . '/wpforo-rss-' . wp_generate_uuid4();
		$this->set_method_accessibility( WPF()->cache, 'dir' )->invoke( WPF()->cache, $cache_dir );
		WPF()->cache->dir            = $cache_dir;
		WPF()->current_user_groupids = [ 4 ];
		WPF()->current_user_accesses = [];
		wp_set_current_user( 0 );
		set_current_screen( 'front' );
		$owner = self::factory()->user->create( [ 'role' => 'subscriber' ] );
		foreach ( [ 'public', 'hidden' ] as $visibility ) {
			$slug  = 'feed-' . $visibility . '-' . self::factory()->post->create();
			$forum = [
				'title'       => ucfirst( $visibility ) . ' native forum marker',
				'slug'        => $slug,
				'last_userid' => '',
				'permissions' => maybe_serialize( WPF()->usergroup->get_usergroup_access_relation() ),
				'status'      => 1,
				'is_cat'      => 0,
				'layout'      => 1,
			];
			self::assertNotFalse( WPF()->db->insert( WPF()->tables->forums, $forum ), WPF()->db->last_error );
			$forum_id = (int) WPF()->db->insert_id;
			$topic    = [
				'forumid'  => $forum_id,
				'userid'   => $owner,
				'title'    => ucfirst( $visibility ) . ' native topic marker',
				'slug'     => 'discussion-' . $slug,
				'created'  => current_time( 'mysql', true ),
				'modified' => current_time( 'mysql', true ),
			];
			self::assertNotFalse( WPF()->db->insert( WPF()->tables->topics, $topic ), WPF()->db->last_error );
			$topic_id = (int) WPF()->db->insert_id;
			$post     = [
				'forumid'       => $forum_id,
				'topicid'       => $topic_id,
				'userid'        => $owner,
				'title'         => $topic['title'],
				'body'          => ucfirst( $visibility ) . ' native RSS body marker',
				'is_first_post' => 1,
				'created'       => $topic['created'],
				'modified'      => $topic['modified'],
			];
			self::assertNotFalse( WPF()->db->insert( WPF()->tables->posts, $post ), WPF()->db->last_error );
			$post_id = (int) WPF()->db->insert_id;
			WPF()->db->update(
				WPF()->tables->topics,
				[
					'first_postid' => $post_id,
					'last_post'    => $post_id,
				],
				[ 'topicid' => $topic_id ]
			);
			$this->records[ $visibility ] = [
				'forum' => $forum_id,
				'topic' => $topic_id,
				'post'  => $post_id,
			];
		}
		WPF()->forum->reset();
		WPF()->topic->reset();
		WPF()->post->reset();
		WPF()->ram_cache->reset();
	}

	/** Remove only our native fixtures and restore the original writer. */
	public function tearDown(): void {
		foreach ( [ 'forums', 'topics', 'posts' ] as $table ) {
			$table_name = WPF()->tables->$table;
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Native schema identifiers in the isolated test database.
			WPF()->db->query( "DROP TEMPORARY TABLE IF EXISTS `$table_name`" );
		}
		[ WPF()->GET, WPF()->feed, WPF()->current_user_groupids, WPF()->current_user_accesses, WPF()->current_object, WPF()->cache->dir ] = $this->saved;
		WPF()->forum->reset();
		WPF()->topic->reset();
		WPF()->post->reset();
		WPF()->ram_cache->reset();
		unset( $_COOKIE['hcaptcha_content_protection'], $_COOKIE['hcaptcha_content_protection_session'] );
		parent::tearDown();
	}

	/** Use the native columns and indexes in temporary tables, independently of prior suite installs. */
	private function prepare_native_tables(): void {
		$tables = [ WPF()->tables->forums, WPF()->tables->topics, WPF()->tables->posts ];
		foreach ( wpforo_get_install_sqls() as $name => $sql ) {
			if ( ! in_array( $name, $tables, true ) ) {
				continue;
			}
			// MySQL forbids FULLTEXT indexes in temporary tables; RSS never uses a FULLTEXT search.
			$sql = preg_replace( '/^\s*FULLTEXT KEY[^\r\n]*\R/m', '', $sql );
			$sql = preg_replace( '/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $sql );
			self::assertNotFalse( WPF()->db->query( $sql ), WPF()->db->last_error );
		}
	}

	/**
	 * Global and forum collections must filter both topic and post RSS bodies.
	 *
	 * @param string $kind Native feed branch.
	 * @dataProvider dp_feed_kinds
	 */
	public function test_global_collections( string $kind ): void {
		$subject = $this->protect( WPF()->forum->get_forum_url( $this->records['hidden']['forum'] ) );
		$args    = [
			'type'  => 'rss2',
			'forum' => 'g',
		];
		if ( 'posts' === $kind ) {
			$args['topic'] = 'g';
		}
		WPF()->current_object['template'] = 'posts' === $kind ? 'topic' : 'forum';
		// Warm the native query/cache as a cleared visitor, then reuse it without clearance.
		$this->clear_resource( $subject, WPF()->forum->get_forum_url( $this->records['hidden']['forum'] ) );
		$cleared = $this->dispatch( $args );
		self::assertStringContainsString( 'Hidden native RSS body marker', wp_json_encode( $cleared ) );
		$cache = 'posts' === $kind ? WPF()->post->get_cache( 'posts' ) : WPF()->topic->get_cache( 'topics' );
		self::assertNotEmpty( $cache );
		WPF()->cache->create_files( $cache, WPF()->current_object['template'] );
		self::assertNotEmpty( WPF()->cache->get( array_key_first( $cache ) ) );
		WPF()->topic->reset();
		WPF()->post->reset();
		unset( $_COOKIE['hcaptcha_content_protection'], $_COOKIE['hcaptcha_content_protection_session'] );
		$guest = $this->dispatch( $args );
		self::assertStringNotContainsString( 'Hidden native', wp_json_encode( $guest ) );
		self::assertStringContainsString( 'Public native RSS body marker', wp_json_encode( $guest ) );
	}

	/**
	 * A selected protected forum or topic must not leak its RSS channel header.
	 *
	 * @param string $kind Native feed branch.
	 * @dataProvider dp_feed_kinds
	 */
	public function test_selected_header( string $kind ): void {
		$record = $this->records['hidden'];
		$url    = 'topics' === $kind ? WPF()->forum->get_forum_url( $record['forum'] ) : WPF()->topic->get_url( $record['topic'] );
		$this->protect( $url );
		$args = [
			'type'  => 'rss2',
			'forum' => $record['forum'],
		];
		if ( 'posts' === $kind ) {
			$args['topic'] = $record['topic'];
		}
		self::assertSame( [ 'denied' => 403 ], $this->dispatch( $args ) );
	}

	/** Normal public requests keep the native writer and contents. */
	public function test_public_control(): void {
		$this->protect( WPF()->forum->get_forum_url( $this->records['hidden']['forum'] ) );
		$public = $this->dispatch(
			[
				'type'  => 'rss2',
				'forum' => $this->records['public']['forum'],
				'topic' => $this->records['public']['topic'],
			]
		);
		self::assertStringContainsString( 'Public native RSS body marker', wp_json_encode( $public ) );
	}

	/** Disabled protection retains the selected resource and native RSS body. */
	public function test_disabled_control(): void {
		update_option(
			'hcaptcha_settings',
			[
				'protect_content' => [],
				'protected_urls'  => wpforo_home_url(),
			]
		);
		hcaptcha()->init_hooks();
		( new ProtectContent() )->init();
		$result = $this->dispatch(
			[
				'type'  => 'rss2',
				'forum' => $this->records['hidden']['forum'],
				'topic' => $this->records['hidden']['topic'],
			]
		);
		self::assertStringContainsString( 'Hidden native RSS body marker', wp_json_encode( $result ) );
	}

	/** A topic rule also applies when the native short URL is selected for RSS links. */
	public function test_topic_rule_with_short_urls(): void {
		$url                                    = WPF()->topic->get_full_url( $this->records['hidden']['topic'] );
		$subject                                = $this->protect( $url );
		$previous                               = WPF()->settings->board['url_structure'];
		WPF()->settings->board['url_structure'] = 'short';
		try {
			self::assertStringContainsString( '/topicid/', WPF()->topic->get_url( $this->records['hidden']['topic'] ) );
			$guest = $this->dispatch(
				[
					'type'  => 'rss2',
					'forum' => 'g',
					'topic' => 'g',
				]
			);
			self::assertStringNotContainsString( 'Hidden native', wp_json_encode( $guest ) );
			self::assertStringContainsString( 'Public native RSS body marker', wp_json_encode( $guest ) );
			$this->clear_resource( $subject, $url );
			$cleared = $this->dispatch(
				[
					'type'  => 'rss2',
					'forum' => $this->records['hidden']['forum'],
					'topic' => $this->records['hidden']['topic'],
				]
			);
			self::assertStringContainsString( 'Hidden native RSS body marker', wp_json_encode( $cleared ) );
		} finally {
			WPF()->settings->board['url_structure'] = $previous;
		}
	}

	/** A non-RSS native collection keeps its native permissions and data. */
	public function test_non_rss_collection_control(): void {
		$this->protect( WPF()->forum->get_forum_url( $this->records['hidden']['forum'] ) );
		WPF()->GET = [];
		$topics    = WPF()->topic->get_topics( [ 'include' => [ $this->records['hidden']['topic'] ] ] );
		self::assertStringContainsString( 'Hidden native topic marker', wp_json_encode( $topics ) );
	}

	/**
	 * Native RSS collection branches.
	 *
	 * @return array[]
	 */
	public function dp_feed_kinds(): array {
		return [
			'topics' => [ 'topics' ],
			'posts'  => [ 'posts' ],
		];
	}

	/**
	 * Apply an ordinary saved content rule.
	 *
	 * @param string $url Protected native URL.
	 * @return ProtectContent
	 */
	private function protect( string $url ): ProtectContent {
		update_option(
			'hcaptcha_settings',
			[
				'protect_content' => [ 'on' ],
				'protected_urls'  => $url,
			]
		);
		hcaptcha()->init_hooks();
		$subject = new ProtectContent();
		$subject->init();
		return $subject;
	}

	/**
	 * Run the real dispatch and RSS preparer, stopping immediately before its terminal writer.
	 *
	 * @param array $args Native parsed request.
	 * @return array
	 */
	private function dispatch( array $args ): array {
		WPF()->GET  = $args;
		WPF()->feed = new class() extends Feed {
			/**
			 * Native writer arguments.
			 *
			 * @var array
			 */
			public array $captured = [];

			/**
			 * Capture the forum writer boundary.
			 *
			 * @param array $forum Native channel.
			 * @param array $topics Native RSS items.
			 * @throws RuntimeException Captured terminal writer.
			 */
			public function rss2_forum( $forum = [], $topics = [] ) {
				$this->captured = [ $forum, $topics ];
				throw new RuntimeException( 'native-feed-captured' );
			}

			/**
			 * Capture the topic writer boundary.
			 *
			 * @param array $forum Native forum channel.
			 * @param array $topic Native topic channel.
			 * @param array $posts Native RSS items.
			 * @throws RuntimeException Captured terminal writer.
			 */
			public function rss2_topic( $forum = [], $topic = [], $posts = [] ) {
				$this->captured = [ $forum, $topic, $posts ];
				throw new RuntimeException( 'native-feed-captured' );
			}
		};
		$status     = 0;
		$die        = static function () use ( &$status ) {
			return static function ( $message, $title, $args ) use ( &$status ) {
				$status = $args['response'];
				throw new RuntimeException( 'content-denied' );
			};
		};
		add_filter( 'wp_die_handler', $die );
		try {
			do_action( 'wpforo_actions' );
			self::fail( 'The native RSS writer did not run.' );
		} catch ( RuntimeException $error ) {
			if ( 'content-denied' === $error->getMessage() ) {
				return [ 'denied' => $status ];
			}
			self::assertSame( 'native-feed-captured', $error->getMessage() );
			return WPF()->feed->captured;
		} finally {
			remove_filter( 'wp_die_handler', $die );
		}
	}

	/**
	 * Issue the normal site-local clearance fixture for one native resource.
	 *
	 * @param ProtectContent $subject Content guard.
	 * @param string         $url Scope being cleared.
	 */
	private function clear_resource( ProtectContent $subject, string $url ): void {
		$session                                        = 'v1.' . str_repeat( 'a', 64 );
		$_COOKIE['hcaptcha_content_protection_session'] = $session;
		$this->set_protected_property( $subject, 'resource_scope', $url );
		$_COOKIE['hcaptcha_content_protection'] = $this->set_method_accessibility( $subject, 'create_clearance' )->invoke( $subject, $session, time() );
	}
}
