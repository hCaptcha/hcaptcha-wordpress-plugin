<?php
/**
 * Current LearnPress custom-table export regressions.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\ProtectContent;

use HCaptcha\ProtectContent\ProtectContent;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use LearnPress\Databases\Course\CourseJsonDB;
use LearnPress\Filters\Course\CourseJsonFilter;
use LearnPress\Models\CourseModel;
use LearnPress\Services\CourseService;
use WP_REST_Request;

/** Exercise native service SQL, counts and public REST serialization. */
class NativeCourseExportTest extends HCaptchaPluginWPTestCase {

	/**
	 * Native plugin under test.
	 *
	 * @var string
	 */
	protected static $plugin = 'learnpress/learnpress.php';
	/**
	 * Native hooks needed by the plugin.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [ 'init' ];
	/**
	 * Replay native initialization.
	 *
	 * @var bool
	 */
	protected static bool $force_plugin_load_hooks = true;
	/**
	 * Optional native registration notices.
	 *
	 * @var string[]
	 */
	protected static array $plugin_optional_incorrect_usage = [ 'register_rest_route' ];
	/**
	 * Original native table.
	 *
	 * @var string
	 */
	private string $native_table;
	/**
	 * Isolated native-schema collection.
	 *
	 * @var string
	 */
	private string $fixture_table;
	/**
	 * Native fixture course IDs.
	 *
	 * @var int[]
	 */
	private array $ids = [];
	/**
	 * Native course owner.
	 *
	 * @var int
	 */
	private int $owner;

	/** The native API registers its controllers only during an LP REST bootstrap. */
	protected function before_load_test_plugins(): void {
		$_SERVER['REQUEST_URI'] = '/wp-json/lp/v1/courses';
	}

	/** Load current native classes and give their builder an isolated temporary collection. */
	public function setUp(): void {
		parent::setUp();
		global $wpdb;

		$this->set_permalink_structure( '/%postname%/' );
		$db                  = CourseJsonDB::getInstance();
		$this->native_table  = $db->tb_lp_courses;
		$this->fixture_table = $wpdb->prefix . 'hcap_native_courses';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed temporary fixture in the test database.
		$wpdb->query( "CREATE TEMPORARY TABLE {$this->fixture_table} (ID bigint PRIMARY KEY, post_author bigint, post_date_gmt datetime, post_content longtext, post_title text, post_status varchar(20), post_name varchar(200), menu_order int, json longtext, price_to_sort decimal(20,4), is_sale tinyint, lang varchar(50))" );
		$db->tb_lp_courses = $this->fixture_table;
		$this->owner       = self::factory()->user->create( [ 'role' => 'author' ] );
		foreach ( [ 'Visible native course', 'Hidden native course marker', 'Second visible course' ] as $title ) {
			$id             = self::factory()->post->create(
				[
					'post_type'    => 'lp_course',
					'post_author'  => $this->owner,
					'post_title'   => $title,
					'post_content' => $title . ' body.',
				]
			);
			$post           = get_post( $id );
			$record         = [
				'ID'            => $id,
				'post_author'   => $this->owner,
				'post_date_gmt' => $post->post_date_gmt,
				'post_content'  => $post->post_content,
				'post_title'    => $title,
				'post_status'   => 'publish',
				'post_name'     => $post->post_name,
				'menu_order'    => 0,
				'price_to_sort' => 0,
				'is_sale'       => 0,
				'lang'          => '',
			];
			$record['json'] = wp_json_encode(
				$record + [
					'permalink' => get_permalink( $id ),
					'meta_data' => (object) [],
				]
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Native schema fixture, not a substitute query implementation.
			self::assertNotFalse( $wpdb->replace( $this->fixture_table, $record ) );
			$this->ids[] = $id;
		}
		wp_set_current_user( 0 );
	}

	/** Restore native table selection and remove only the temporary fixture. */
	public function tearDown(): void {
		global $wpdb;

		CourseJsonDB::getInstance()->tb_lp_courses = $this->native_table;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed temporary fixture in the test database.
		$wpdb->query( "DROP TEMPORARY TABLE IF EXISTS {$this->fixture_table}" );
		unset( $_COOKIE['hcaptcha_content_protection'], $_COOKIE['hcaptcha_content_protection_session'] );
		parent::tearDown();
	}

	/** The service must exclude protected IDs before native LIMIT and COUNT run. */
	public function test_service_pages_and_counts(): void {
		$this->protect();
		$total         = 0;
		$filter        = $this->filter();
		$filter->limit = 1;
		$first         = CourseService::get_list_courses( $filter, $total );
		self::assertSame( [ $this->ids[0] ], array_map( 'intval', wp_list_pluck( $first, 'ID' ) ) );
		self::assertSame( 2, $total );
		$filter        = $this->filter();
		$filter->limit = 1;
		$filter->page  = 2;
		$second        = CourseService::get_list_courses( $filter, $total );
		self::assertSame( [ $this->ids[2] ], array_map( 'intval', wp_list_pluck( $second, 'ID' ) ) );
		self::assertSame( 2, $total );
	}

	/** A reused native filter must reflect clearance and must not retain another visitor's restriction. */
	public function test_service_clearance_and_alias(): void {
		$subject                  = $this->protect();
		$filter                   = $this->filter();
		$filter->collection_alias = 'native_courses';
		$this->clear_course( $subject );
		$total = 0;
		self::assertCount( 3, CourseService::get_list_courses( $filter, $total ) );
		self::assertSame( 3, $total );
		CourseModel::find( $this->ids[1], true );
		unset( $_COOKIE['hcaptcha_content_protection'], $_COOKIE['hcaptcha_content_protection_session'] );
		$guest = CourseService::get_list_courses( $filter, $total );
		self::assertSame( [ $this->ids[0], $this->ids[2] ], array_map( 'intval', wp_list_pluck( $guest, 'ID' ) ) );
		self::assertSame( 2, $total );
	}

	/** Native ownership and complete editor capabilities preserve course access. */
	public function test_service_owner_and_editor(): void {
		$this->protect();
		$total = 0;
		wp_set_current_user( $this->owner );
		self::assertCount( 3, CourseService::get_list_courses( $this->filter(), $total ) );
		self::assertSame( 3, $total );
		$editor = self::factory()->user->create_and_get( [ 'role' => 'editor' ] );
		$type   = get_post_type_object( 'lp_course' );
		foreach ( [ 'edit_posts', 'edit_others_posts', 'edit_published_posts', 'edit_private_posts' ] as $capability ) {
			$editor->add_cap( $type->cap->{$capability} );
		}
		wp_set_current_user( $editor->ID );
		self::assertTrue( current_user_can( 'edit_post', $this->ids[1] ) );
		self::assertCount( 3, CourseService::get_list_courses( $this->filter(), $total ) );
		self::assertSame( 3, $total );
	}

	/** Disabling content protection leaves the native service result unchanged. */
	public function test_disabled_protection_control(): void {
		$this->protect( false );
		$total = 0;
		self::assertCount( 3, CourseService::get_list_courses( $this->filter(), $total ) );
		self::assertSame( 3, $total );
	}

	/** The bounded fallback must protect native queries while the index rebuild is pending. */
	public function test_service_before_index_ready(): void {
		$subject = $this->protect();
		$state   = ( new \ReflectionClass( ProtectContent::class ) )->getConstant( 'INDEX_STATE' );
		delete_option( $state );
		self::assertFalse( $this->set_method_accessibility( $subject, 'is_index_ready' )->invoke( $subject ) );
		$total  = 0;
		$result = CourseService::get_list_courses( $this->filter(), $total );
		self::assertSame( [ $this->ids[0], $this->ids[2] ], array_map( 'intval', wp_list_pluck( $result, 'ID' ) ) );
		self::assertSame( 2, $total );
	}

	/**
	 * The public controller's JSON must use the same filtered course selection.
	 *
	 * @param string $method Native REST request method.
	 * @param bool   $enabled Content protection enabled.
	 * @dataProvider dp_methods
	 */
	public function test_public_rest_controller( string $method, bool $enabled ): void {
		$this->protect( $enabled );
		$_SERVER['REQUEST_URI'] = '/wp-json/lp/v1/courses/';
		// Other native suites can replace the global server after LP's one-time API bootstrap.
		rest_get_server();
		( new \LP_REST_Courses_Controller() )->register_routes();
		$request = new WP_REST_Request( $method, '/lp/v1/courses' );
		$params  = [
			'ids'      => implode( ',', $this->ids ),
			'order_by' => 'ID',
			'order'    => 'ASC',
			'limit'    => 10,
		];
		if ( 'POST' === $method ) {
			$request->set_body_params( $params );
		} else {
			$request->set_query_params( $params ); }
		$response = rest_do_request( $request );
		self::assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		self::assertSame( 'success', $data->status );
		if ( $enabled ) {
			self::assertStringNotContainsString( 'Hidden native course marker', wp_json_encode( $data ) );
		} else {
			self::assertStringContainsString( 'Hidden native course marker', wp_json_encode( $data ) );
		}
		self::assertSame( $enabled ? 2 : 3, $data->data->total );
		self::assertStringContainsString( 'Visible native course', wp_json_encode( $data ) );
	}

	/**
	 * Native controller accepts both methods.
	 *
	 * @return array[]
	 */
	public function dp_methods(): array {
		return [
			'GET'          => [ 'GET', true ],
			'POST'         => [ 'POST', true ],
			'disabled GET' => [ 'GET', false ],
		]; }

	/**
	 * Set the course's canonical protection rule and initialize the native index.
	 *
	 * @param bool $enabled Content protection enabled.
	 * @return ProtectContent
	 */
	private function protect( bool $enabled = true ): ProtectContent {
		update_option(
			'hcaptcha_settings',
			[
				'protect_content' => $enabled ? [ 'on' ] : [],
				'protected_urls'  => get_permalink( $this->ids[1] ),
			]
		);
		hcaptcha()->init_hooks();
		$subject = new ProtectContent();
		$subject->init();
		if ( $enabled ) {
			$subject->init_index();
			$subject->build_index();
			self::assertTrue( $this->set_method_accessibility( $subject, 'is_index_ready' )->invoke( $subject ) );
		}
		return $subject;
	}

	/**
	 * Native list selection used by the public controller, including its alternate alias.
	 *
	 * @return CourseJsonFilter
	 */
	private function filter(): CourseJsonFilter {
		$filter              = new CourseJsonFilter();
		$filter->ids         = $this->ids;
		$filter->post_status = [ 'publish' ];
		$filter->order_by    = 'ID';
		$filter->order       = 'ASC';
		return $filter;
	}

	/**
	 * Issue the normal native clearance fixture for this course's policy.
	 *
	 * @param ProtectContent $subject Content guard.
	 */
	private function clear_course( ProtectContent $subject ): void {
		$session                                        = 'v1.' . str_repeat( 'a', 64 );
		$_COOKIE['hcaptcha_content_protection_session'] = $session;
		$this->set_protected_property( $subject, 'resource_scope', get_permalink( $this->ids[1] ) );
		$_COOKIE['hcaptcha_content_protection'] = $this->set_method_accessibility( $subject, 'create_clearance' )->invoke( $subject, $session, time() );
		$this->set_protected_property( $subject, 'resource_scope', '' );
	}
}
