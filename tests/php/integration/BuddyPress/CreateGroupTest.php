<?php
/**
 * CreateGroupTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpLanguageLevelInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\BuddyPress;

use BP_Groups_Group;
use BP_REST_Groups_Endpoint;
use HCaptcha\BuddyPress\CreateGroup;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use ReflectionException;
use WP_Error;
use WP_REST_Request;

/**
 * Test CreateGroup.
 *
 * @group bp
 */
class CreateGroupTest extends HCaptchaPluginWPTestCase {

	/**
	 * Plugin relative path.
	 *
	 * @var string
	 */
	protected static $plugin = 'buddypress/bp-loader.php';

	/**
	 * Hooks to replay after loading BuddyPress.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [
		'plugins_loaded',
		'setup_theme',
		'after_setup_theme',
		'init',
	];

	/**
	 * Initialize BuddyPress after the WordPress test bootstrap.
	 *
	 * @var bool
	 */
	protected static bool $force_plugin_load_hooks = true;

	/**
	 * Enable the BuddyPress Groups component used by these tests.
	 *
	 * @return void
	 */
	protected function before_load_test_plugins(): void {
		add_filter(
			'bp_active_components',
			static function ( $components ) {
				$components['groups'] = '1';

				return $components;
			}
		);
	}

	/**
	 * Tear down the test.
	 */
	public function tearDown(): void {
		global $bp;

		unset(
			$bp->signup,
			$bp->current_component,
			$bp->current_action,
			$bp->action_variables,
			$GLOBALS['wp_rest_application_password_uuid']
		);

		parent::tearDown();
	}

	/**
	 * Test add_captcha().
	 */
	public function test_hcap_bp_group_form(): void {
		$args     = [
			'action' => 'hcaptcha_bp_create_group',
			'name'   => 'hcaptcha_bp_create_group_nonce',
			'id'     => [
				'source'  => [ 'buddypress/bp-loader.php' ],
				'form_id' => 'create_group',
			],
		];
		$expected =
			'<div class="hcap_buddypress_group_form">' .
			$this->get_hcap_form( $args ) .
			'</div>';

		$subject = new CreateGroup();

		ob_start();

		$subject->add_captcha();

		self::assertSame( $expected, ob_get_clean() );
	}

	/**
	 * Test hCaptcha in the live BuddyPress group creation template.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_live_group_creation_template(): void {
		$bp                    = buddypress();
		$bp->current_component = 'groups';
		$bp->current_action    = 'create';
		$bp->action_variables  = [ 1 => 'group-details' ];
		$subject               = new CreateGroup();
		$template              = bp_locate_template( 'groups/create.php' );
		$html                  = bp_buffer_template_part( 'groups/create', null, false );

		self::assertTrue( is_plugin_active( static::$plugin ) );
		self::assertStringStartsWith(
			wp_normalize_path( WP_PLUGIN_DIR . '/buddypress/' ),
			wp_normalize_path( (string) $template )
		);
		self::assertStringContainsString( 'id="create-group-form"', $html );
		self::assertStringContainsString( 'name="group-name"', $html );
		self::assertStringContainsString( 'class="hcap_buddypress_group_form"', $html );
		self::assertStringContainsString( 'name="hcaptcha_bp_create_group_nonce"', $html );
		self::assertSame( 10, has_action( 'bp_after_group_details_creation_step', [ $subject, 'add_captcha' ] ) );
	}

	/**
	 * Test verify().
	 */
	public function test_verify(): void {
		$this->set_group_creation_step();

		$subject = new CreateGroup();

		$this->prepare_verify_post( 'hcaptcha_bp_create_group_nonce', 'hcaptcha_bp_create_group' );
		$this->prepare_widget_id();

		self::assertTrue( $subject->verify( new BP_Groups_Group() ) );
	}

	/**
	 * The REST group permission check rejects a request without hCaptcha proof.
	 */
	public function test_rest_group_requires_hcaptcha(): void {
		$user_id = $this->factory()->user->create();
		wp_set_current_user( $user_id );
		new CreateGroup();
		$request = new WP_REST_Request( 'POST', '/buddypress/v1/groups' );
		$request->set_body_params(
			[
				'name'       => 'Test group',
				'creator_id' => $user_id,
			]
		);
		$logged_in_user_id = static function () use ( $user_id ): int {
			return $user_id;
		};
		add_filter( 'bp_loggedin_user_id', $logged_in_user_id );
		try {
			$result = ( new BP_REST_Groups_Endpoint() )->create_item_permissions_check( $request );
		} finally {
			remove_filter( 'bp_loggedin_user_id', $logged_in_user_id );
		}

		self::assertInstanceOf( WP_Error::class, $result );
		self::assertSame( 400, $result->get_error_data()['status'] );
	}

	/**
	 * The REST group permission check accepts a valid proof from an authorized member.
	 */
	public function test_rest_group_accepts_valid_hcaptcha(): void {
		$user_id = $this->factory()->user->create();
		wp_set_current_user( $user_id );
		$this->prepare_verify_post( 'hcaptcha_bp_create_group_nonce', 'hcaptcha_bp_create_group' );
		$this->prepare_widget_id();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Capture the test proof before moving it into the REST request.
		$proof = $_POST;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Prove REST request parameters supply the proof.
		$_POST = [];

		$request = new WP_REST_Request( 'POST', '/buddypress/v1/groups' );
		$request->set_body_params(
			array_merge(
				[
					'name'       => 'Test group',
					'creator_id' => $user_id,
				],
				$proof
			)
		);

		new CreateGroup();
		$logged_in_user_id = static function () use ( $user_id ): int {
			return $user_id;
		};
		add_filter( 'bp_loggedin_user_id', $logged_in_user_id );
		try {
			$result = ( new BP_REST_Groups_Endpoint() )->create_item_permissions_check( $request );
		} finally {
			remove_filter( 'bp_loggedin_user_id', $logged_in_user_id );
		}

		self::assertTrue( $result );
	}

	/**
	 * An application password does not replace hCaptcha.
	 *
	 * @param string $capability   User capability.
	 * @param bool   $is_protected Whether the form is protected.
	 * @param bool   $expected     Whether the group is allowed.
	 *
	 * @dataProvider dp_test_rest_group_of_application
	 */
	public function test_rest_group_of_application( string $capability, bool $is_protected, bool $expected ): void {
		$user_id = $this->factory()->user->create();

		wp_set_current_user( $user_id );
		wp_get_current_user()->add_cap( $capability );
		$GLOBALS['wp_rest_application_password_uuid'] = wp_generate_uuid4();

		add_filter(
			'bp_loggedin_user_id',
			static function () use ( $user_id ): int {
				return $user_id;
			}
		);
		add_filter(
			'hcap_protect_form',
			static function ( $value, $source, $form_id ) use ( $is_protected ) {
				return [ 'buddypress/bp-loader.php' ] === $source && 'create_group' === $form_id ? $is_protected : $value;
			},
			10,
			3
		);

		new CreateGroup();

		$request = new WP_REST_Request( 'POST', '/buddypress/v1/groups' );
		$request->set_body_params(
			[
				'name'       => 'Test group',
				'creator_id' => $user_id,
			]
		);

		$result = ( new BP_REST_Groups_Endpoint() )->create_item_permissions_check( $request );

		self::assertSame( $expected ? true : 'hcaptcha_bp_rest_group', is_wp_error( $result ) ? $result->get_error_code() : $result );
	}

	/**
	 * Data provider for test_rest_group_of_application().
	 *
	 * @return array
	 */
	public function dp_test_rest_group_of_application(): array {
		return [
			'member'                    => [ 'read', true, false ],
			'moderator'                 => [ 'bp_moderate', true, true ],
			'allowed by the site owner' => [ 'read', false, true ],
		];
	}

	/**
	 * An earlier BuddyPress authorization error remains authoritative.
	 */
	public function test_rest_group_preserves_permission_denial(): void {
		$request = new WP_REST_Request( 'POST', '/buddypress/v1/groups' );
		$denial  = new WP_Error( 'bp_rest_authorization_required', 'Forbidden', [ 'status' => 403 ] );
		$subject = new CreateGroup();

		self::assertSame( $denial, $subject->verify_rest( $denial, $request ) );
	}

	/**
	 * Test get_entry().
	 *
	 * @return void
	 * @throws ReflectionException Reflection exception.
	 */
	public function test_get_entry(): void {
		$subject = new CreateGroup();
		$method  = $this->set_method_accessibility( $subject, 'get_entry' );

		$_POST['h-captcha-response'] = 'some response';

		$bp_group               = new BP_Groups_Group();
		$bp_group->name         = 'John Doe';
		$bp_group->description  = 'Some description';
		$bp_group->date_created = '2026-02-15 15:03:24';
		$bp_group->slug         = 'must-not-be-included';

		$actual = $method->invoke( $subject, $bp_group );

		self::assertSame(
			[
				'nonce_name'         => 'hcaptcha_bp_create_group_nonce',
				'nonce_action'       => 'hcaptcha_bp_create_group',
				'h-captcha-response' => 'some response',
				'data'               => [
					'name'         => 'John Doe',
					'description'  => 'Some description',
					'date_created' => '2026-02-15 15:03:24',
				],
				'expected_id'        => [
					'source'  => [ 'buddypress/bp-loader.php' ],
					'form_id' => 'create_group',
				],
			],
			$actual
		);
	}

	/**
	 * Test verify() when not in step.
	 */
	public function test_verify_not_in_step(): void {
		$this->set_group_creation_step( false );

		$subject = new CreateGroup();

		self::assertFalse( $subject->verify( new BP_Groups_Group() ) );
	}

	/**
	 * Test verify() when not verified.
	 *
	 * @noinspection PhpUnusedParameterInspection
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function test_verify_not_verified(): void {
		$this->set_group_creation_step();

		if ( ! defined( 'BP_TESTS_DIR' ) ) {
			define( 'BP_TESTS_DIR', __DIR__ );
		}

		add_filter(
			'wp_redirect',
			static function ( $location, $status ) {
				return '';
			},
			10,
			2
		);

		$subject = new CreateGroup();

		$this->prepare_verify_post( 'hcaptcha_bp_create_group_nonce', 'hcaptcha_bp_create_group', null );
		$this->prepare_widget_id();

		self::assertFalse( $subject->verify( new BP_Groups_Group() ) );

		$bp = buddypress();

		self::assertSame( 'Please complete the hCaptcha.', $bp->template_message );
		self::assertSame( 'error', $bp->template_message_type );
	}

	/**
	 * Test print_inline_styles().
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	public function test_print_inline_styles(): void {
		$subject = new CreateGroup();

		ob_start();

		$subject->print_inline_styles();
		$css = (string) ob_get_clean();

		self::assertStringContainsString( '<style>', $css );
		self::assertStringContainsString( '#buddypress .h-captcha', $css );
		self::assertStringContainsString( 'margin-top', $css );
	}

	/**
	 * Prepare hCaptcha widget id.
	 *
	 * @return void
	 */
	private function prepare_widget_id(): void {
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'buddypress/bp-loader.php' ],
				'form_id' => 'create_group',
			]
		);
	}

	/**
	 * Set the live BuddyPress group creation route.
	 *
	 * @param bool $group_details Whether the group details step is active.
	 *
	 * @return void
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	private function set_group_creation_step( bool $group_details = true ): void {
		$bp                    = buddypress();
		$bp->current_component = $group_details ? 'groups' : 'members';
		$bp->current_action    = $group_details ? 'create' : '';
		$bp->action_variables  = $group_details ? [ 1 => 'group-details' ] : [];
	}
}
