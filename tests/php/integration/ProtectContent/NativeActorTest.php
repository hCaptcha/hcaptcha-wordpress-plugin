<?php
/**
 * NativeActorTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\ProtectContent;

use HCaptcha\ProtectContent\ProtectContent;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use WP_REST_Request;

/** Protected author biographies must stay protected in native ActivityPub actor documents. */
class NativeActorTest extends HCaptchaPluginWPTestCase {

	/**
	 * Native actor serializer.
	 *
	 * @var string
	 */
	protected static $plugin = 'activitypub/activitypub.php';

	/**
	 * Activation's welcome-page redirect exits the PHPUnit process.
	 *
	 * @var string[]
	 */
	protected static array $plugin_silent_activation = [ 'activitypub/activitypub.php' ];

	/** Native dependencies are optional in a root-only CI install. */
	public function setUp(): void {
		if ( ! is_file( WP_PLUGIN_DIR . '/activitypub/activitypub.php' ) ) {
			self::markTestSkipped( 'Native ActivityPub fixture is not installed.' );
		}
		parent::setUp();
		$GLOBALS['wp_rest_server'] = null;
	}

	/** Do not leave native actor routes cached for unrelated plugin fixtures. */
	public function tearDown(): void {
		unset( $_COOKIE['hcaptcha_content_protection_session'], $_COOKIE['hcaptcha_content_protection'] );
		parent::tearDown();
		$GLOBALS['wp_rest_server'] = null;
	}

	/**
	 * A public actor response must not expose the protected author archive's biography.
	 *
	 * @param string $base Native actor route alias.
	 * @dataProvider dp_actor_routes
	 */
	public function test_native_actor_biography( string $base ): void {
		$this->set_permalink_structure( '/%postname%/' );
		$id = self::factory()->user->create(
			[
				'role'          => 'author',
				'user_nicename' => 'private-author',
				'description'   => 'protected-actor-biography-marker',
			]
		);
		get_user_by( 'id', $id )->add_cap( 'activitypub' );
		update_option( 'activitypub_actor_mode', 'actor' );
		$route                  = '/activitypub/1.0/' . $base . '/' . $id;
		$_SERVER['REQUEST_URI'] = '/wp-json' . $route;
		$controller             = new \Activitypub\Rest\Actors_Controller();
		add_action( 'rest_api_init', [ $controller, 'register_routes' ] );
		$response = rest_do_request( new WP_REST_Request( 'GET', $route ) );
		self::assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		self::assertStringContainsString( 'protected-actor-biography-marker', $response->get_data()['summary'] );
		update_option(
			'hcaptcha_settings',
			[
				'protect_content' => [ 'on' ],
				'protected_urls'  => '/author/private-author/',
			]
		);
		hcaptcha()->init_hooks();
		$subject = new ProtectContent();
		$subject->init();
		$response = rest_do_request( new WP_REST_Request( 'GET', $route ) );
		self::assertSame( 200, $response->get_status() );
		self::assertStringNotContainsString( 'protected-actor-biography-marker', wp_json_encode( $response->get_data() ) );
		$other = self::factory()->user->create(
			[
				'role'        => 'author',
				'description' => 'PUBLIC-ACTOR-MARKER',
			]
		);
		get_user_by( 'id', $other )->add_cap( 'activitypub' );
		$response = rest_do_request( new WP_REST_Request( 'GET', '/activitypub/1.0/' . $base . '/' . $other ) );
		self::assertStringContainsString( 'PUBLIC-ACTOR-MARKER', $response->get_data()['summary'] );
		$session = 'v1.' . str_repeat( 'a', 64 );
		$this->set_protected_property( $subject, 'resource_scope', '/author/private-author/' );
		$_COOKIE['hcaptcha_content_protection_session'] = $session;
		$_COOKIE['hcaptcha_content_protection']         = $this->set_method_accessibility( $subject, 'create_clearance' )->invoke( $subject, $session, time() );
		$response                                       = rest_do_request( new WP_REST_Request( 'GET', $route ) );
		self::assertStringContainsString( 'protected-actor-biography-marker', $response->get_data()['summary'] );
		unset( $_COOKIE['hcaptcha_content_protection_session'], $_COOKIE['hcaptcha_content_protection'] );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$response = rest_do_request( new WP_REST_Request( 'GET', $route ) );
		self::assertStringContainsString( 'protected-actor-biography-marker', $response->get_data()['summary'] );
		wp_set_current_user( 0 );
		add_filter(
			'activitypub_pre_get_by_id',
			static function () use ( $other ) {
				return \Activitypub\Model\User::from_wp_user( $other );
			}
		);
		$response = rest_do_request( new WP_REST_Request( 'GET', $route ) );
		self::assertStringContainsString( 'PUBLIC-ACTOR-MARKER', $response->get_data()['summary'] );
	}

	/** Both native aliases return the same local actor document. */
	public function dp_actor_routes(): array {
		return [ [ 'actors' ], [ 'users' ] ];
	}
}
