<?php
/**
 * NFTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\Tests\Integration\NF;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\NF\Base;
use HCaptcha\NF\Field;
use HCaptcha\NF\NF;
use HCaptcha\Settings\General;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use NF_Fields_Hcaptcha;
use Ninja_Forms;
use ReflectionException;
use tad\FunctionMocker\FunctionMocker;
use WPDieException;

/**
 * Test the ninja-forms-hcaptcha.php file.
 *
 * @group nf
 */
class NFTest extends HCaptchaPluginWPTestCase {

	/**
	 * Plugin relative path.
	 *
	 * @var string
	 */
	protected static $plugin = 'ninja-forms/ninja-forms.php';

	/**
	 * Hooks to replay after loading the plugin.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [
		'plugins_loaded',
		'init',
	];

	/**
	 * Tear down the test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		unset( $_GET['form_id'], $_SERVER['HTTP_CONTENT_RANGE'], $_SERVER['HTTP_CONTENT_DISPOSITION'] );
		$_FILES = [];

		wp_dequeue_script( 'hcaptcha-nf' );
		wp_dequeue_script( 'hcaptcha-form-upload' );
		wp_dequeue_script( 'nf-hcaptcha' );

		parent::tearDown();
	}

	/**
	 * Test init() and init_hooks().
	 *
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_init_and_init_hooks(): void {
		$subject = new NF();

		self::assertSame(
			str_replace( '\\', '/', HCAPTCHA_PATH . '/src/php/NF/templates/' ),
			str_replace( '\\', '/', $this->get_protected_property( $subject, 'templates_dir' ) )
		);

		self::assertSame(
			11,
			has_filter( 'toplevel_page_ninja-forms', [ $subject, 'admin_template' ] )
		);
		self::assertSame(
			10,
			has_filter( 'nf_admin_enqueue_scripts', [ $subject, 'nf_admin_enqueue_scripts' ] )
		);
		self::assertSame(
			10,
			has_filter( 'ninja_forms_register_fields', [ $subject, 'register_fields' ] )
		);
		self::assertSame(
			10,
			has_filter( 'ninja_forms_field_template_file_paths', [ $subject, 'template_file_paths' ] )
		);
		self::assertSame(
			10,
			has_filter( 'nf_get_form_id', [ $subject, 'set_form_id' ] )
		);
		self::assertSame(
			10,
			has_filter( 'ninja_forms_localize_field_hcaptcha-for-ninja-forms', [ $subject, 'localize_field' ] )
		);
		self::assertSame(
			10,
			has_filter( 'ninja_forms_localize_field_hcaptcha-for-ninja-forms_preview', [ $subject, 'localize_field' ] )
		);
		self::assertSame(
			10,
			has_filter( 'ninja_forms_localize_field_hcaptcha', [ $subject, 'mark_native_field' ] )
		);
		self::assertSame(
			10,
			has_filter( 'ninja_forms_localize_field_hcaptcha_preview', [ $subject, 'mark_native_field' ] )
		);
		self::assertSame( 9, has_action( 'wp_print_footer_scripts', [ $subject, 'nf_captcha_script' ] ) );
	}

	/**
	 * Test admin_template().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_admin_template(): void {
		$subject = new NF();

		ob_start();
		$subject->admin_template();
		self::assertSame( '', ob_get_clean() );

		$_GET['form_id'] = 'some';
		$templates_dir   = $this->get_protected_property( $subject, 'templates_dir' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$template = file_get_contents( $templates_dir . 'fields-' . Base::NAME . '.html' );

		ob_start();
		$subject->admin_template();
		self::assertSame( $template, ob_get_clean() );
		self::assertStringContainsString( 'id="tmpl-nf-field-' . Base::NAME . '"', $template );
	}

	/**
	 * Test nf_admin_enqueue_scripts().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 * @noinspection JsonEncodingApiUsageInspection
	 */
	public function test_nf_admin_enqueue_scripts(): void {
		global $wp_scripts;

		$subject = new NF();

		$subject->nf_admin_enqueue_scripts();

		self::assertFalse( wp_script_is( 'hcaptcha-nf' ) );

		$field_id    = 27;
		$hcaptcha_id = 'hcaptcha-nf-625d3b9b318fc0.86180601';
		$form_data   = <<<JSON
{
  "preloadedFormData": {
    "id": 1,
    "fields": [
      {
        "objectType": "Field",
        "objectDomain": "fields",
        "editActive": false,
        "order": 5,
        "idAttribute": "id",
        "type": "hcaptcha-for-ninja-forms",
        "label": "hCaptcha",
        "container_class": "",
        "element_class": "",
        "key": "hcaptcha-for-ninja-forms_1724338923491",
        "drawerDisabled": false,
        "id": "$field_id"
      },
      {
        "objectType": "Field",
        "objectDomain": "fields",
        "editActive": false,
        "order": 6,
        "idAttribute": "id",
        "type": "submit",
        "label": "Submit",
        "processing_label": "Processing",
        "container_class": "",
        "element_class": "",
        "key": "submit_1630502490417",
        "drawerDisabled": false,
        "admin_label": "",
        "id": "7"
      }
    ]
  }
}
JSON;

		$form_id       = 1;
		$form_data_arr = json_decode( $form_data, true );
		$expected      = json_decode( $form_data, true );

		$args = [
			'id' => [
				'source'  => 'ninja-forms/ninja-forms.php',
				'form_id' => $form_id,
			],
		];

		$hcaptcha = $this->get_hcap_form( $args );
		$hcaptcha = str_replace(
			'<h-captcha',
			'<h-captcha id="' . $hcaptcha_id . '" data-fieldId="' . $field_id . '"',
			$hcaptcha
		);
		$search   = 'class="h-captcha"';

		$expected['preloadedFormData']['fields'][0]['hcaptcha'] = str_replace(
			$search,
			$search . ' style="z-index: 2;"',
			$hcaptcha
		);

		wp_register_script(
			'nf-builder',
			'',
			[],
			'1.0',
			false
		);

		wp_localize_script(
			'nf-builder',
			'nfDashInlineVars',
			$form_data_arr
		);

		$this->set_protected_property( $subject, 'form_id', $form_id );

		FunctionMocker::replace( 'uniqid', $hcaptcha_id );

		$subject->nf_admin_enqueue_scripts();

		$data = $wp_scripts->registered['nf-builder']->extra['data'];

		preg_match( '/var nfDashInlineVars = (.+);/', $data, $m );

		self::assertSame( $expected, json_decode( $m[1], true ) );

		self::assertTrue( wp_script_is( 'kagg-dialog' ) );
		self::assertTrue( wp_style_is( 'kagg-dialog' ) );
		self::assertTrue( wp_script_is( 'admin-nf' ) );

		$data = $wp_scripts->registered['admin-nf']->extra['data'];

		preg_match( '/var HCaptchaAdminNFObject = ({.+});/', $data, $m );

		$admin_nf_obj = json_decode( $m[1], true );
		self::assertSame(
			[
				'onlyOne'   => 'Only one hCaptcha field allowed.',
				'OKBtnText' => 'OK',
			],
			$admin_nf_obj
		);
	}

	/**
	 * Test register_fields.
	 */
	public function test_register_fields(): void {
		new NF();

		$nf_instance = Ninja_Forms::instance();

		$nf_instance->instantiateTranslatableObjects();

		$fields = $nf_instance->fields;

		self::assertInstanceOf( NF_Fields_Hcaptcha::class, $fields['hcaptcha'] );
		self::assertInstanceOf( Field::class, $fields['hcaptcha-for-ninja-forms'] );
		self::assertContains( Base::TYPE, $fields['hcaptcha']->get_templates() );
		self::assertContains( Base::NAME, $fields['hcaptcha-for-ninja-forms']->get_templates() );

		$hcap_index  = array_search( Base::NAME, array_keys( $fields ), true );
		$recap_index = array_search( 'recaptcha', array_keys( $fields ), true );

		self::assertSame( $recap_index, $hcap_index + 1 );
	}

	/**
	 * Test template_file_paths().
	 */
	public function test_template_file_paths(): void {
		$paths    = [ 'some path' ];
		$expected = array_merge( $paths, [ str_replace( '\\', '/', HCAPTCHA_PATH . '/src/php/NF/templates/' ) ] );

		$paths = ( new NF() )->template_file_paths( $paths );
		array_walk(
			$paths,
			static function ( &$item ) {
				$item = str_replace( '\\', '/', $item );
			}
		);

		self::assertSame( $expected, $paths );
	}

	/**
	 * Test set_form_id().
	 *
	 * @return void
	 * @throws ReflectionException ReflectionException.
	 */
	public function test_set_form_id(): void {
		$form_id = 23;

		$subject = new NF();

		self::assertSame( 0, $this->get_protected_property( $subject, 'form_id' ) );

		$subject->set_form_id( $form_id );

		self::assertSame( $form_id, $this->get_protected_property( $subject, 'form_id' ) );
	}

	/**
	 * Test localize_field().
	 */
	public function test_localize_field(): void {
		$form_id  = 1;
		$field_id = 5;
		$field    = [
			'id'       => $field_id,
			'settings' => [],
		];

		$hcaptcha_site_key = General::MODE_TEST_PUBLISHER_SITE_KEY;
		$hcaptcha_theme    = 'some theme';
		$hcaptcha_size     = 'some size';
		$uniqid            = 'hcaptcha-nf-625d3b9b318fc0.86180601';

		update_option(
			'hcaptcha_settings',
			[
				'site_key' => $hcaptcha_site_key,
				'theme'    => $hcaptcha_theme,
				'size'     => $hcaptcha_size,
			]
		);

		hcaptcha()->init_hooks();

		FunctionMocker::replace(
			'uniqid',
			static function ( $prefix, $more_entropy ) use ( $uniqid ) {
				if ( 'hcaptcha-nf-' === $prefix && $more_entropy ) {
					return $uniqid;
				}

				return null;
			}
		);

		$expected    = $field;
		$id          = [
			'source'  => [ 'ninja-forms/ninja-forms.php' ],
			'form_id' => $form_id,
		];
		$hcap_widget = $this->get_hcap_widget( $id );

		$expected['settings']['hcaptcha'] =
			$hcap_widget . "\n" . '				<h-captcha id="' . $uniqid . '" data-fieldId="' . $field_id . '"
			class="h-captcha"
			data-sitekey="10000000-ffff-ffff-ffff-000000000001"
			data-theme="some theme"
			data-size="some size"
			data-auto="false"
			data-ajax="false"
			data-force="false">
		</h-captcha>
		' . $this->get_hp_field( $id );

		$subject = new NF();
		$subject->set_form_id( $form_id );

		self::assertSame( $expected, $subject->localize_field( $field ) );
	}

	/**
	 * Test nf_captcha_script().
	 */
	public function test_nf_captcha_script(): void {
		$subject = new NF();

		$this->set_protected_property( $subject, 'form_shown', true );
		wp_enqueue_script( 'nf-hcaptcha', 'https://js.hcaptcha.com/1/api.js?render=explicit', [], '1.0', true );

		$subject->nf_captcha_script();

		self::assertTrue( wp_script_is( 'hcaptcha-nf' ) );
		self::assertFalse( wp_script_is( 'nf-hcaptcha' ) );
	}

	/**
	 * A part of a multipart form can have a file field without the hCaptcha field.
	 */
	public function test_upload_templates(): void {
		$subject = new NF();

		foreach ( [ 6, 6, 7 ] as $form_id ) {
			$subject->set_form_id( $form_id );
			$subject->localize_field( [ 'id' => 1 ] );
		}

		ob_start();
		$subject->nf_captcha_script();

		self::assertSame( '', ob_get_clean() );

		// The File Uploads add-on is active.
		add_action( 'wp_ajax_nopriv_nf_fu_get_new_nonce', '__return_false' );

		$expected = '';

		foreach ( [ 6, 7 ] as $form_id ) {
			$args      = [
				'id' => [
					'source'  => [ 'ninja-forms/ninja-forms.php' ],
					'form_id' => $form_id,
				],
			];
			$template  = $this->get_hcap_form( $args ) . '<input type="hidden" name="hcap_fst_token">';
			$expected .= '<div id="hcaptcha-nf-upload-' . $form_id . '" style="display: none;">' . "\n$template\n</div>\n";
		}

		ob_start();
		$subject->nf_captcha_script();

		self::assertSame( $expected, ob_get_clean() );
		self::assertTrue( wp_script_is( 'hcaptcha-form-upload' ) );
	}

	/**
	 * Native fields keep their loader until the plugin actually prints the shared SDK.
	 */
	public function test_nf_captcha_script_with_native_field(): void {
		$subject = new NF();
		$this->set_protected_property( $subject, 'form_shown', true );
		$field = [
			'id'       => 12,
			'settings' => [ 'type' => 'hcaptcha' ],
		];

		self::assertSame( $field, $subject->mark_native_field( $field ) );
		wp_enqueue_script( 'nf-hcaptcha', 'https://js.hcaptcha.com/1/api.js?render=explicit', [], '1.0', true );
		$subject->nf_captcha_script();

		self::assertTrue( wp_script_is( 'hcaptcha-nf' ) );
		self::assertTrue( wp_script_is( 'nf-hcaptcha' ) );

		wp_enqueue_script( 'nf-front-end', '/nf-front-end.js', [], '1.0', true );
		hcaptcha()->form_shown = true;
		ob_start();
		hcaptcha()->print_footer_scripts();
		$footer = ob_get_clean();

		self::assertStringContainsString( 'hCaptchaOnLoad', $footer );
		self::assertFalse( wp_script_is( 'nf-hcaptcha' ) );
		self::assertTrue( wp_script_is( 'nf-front-end' ) );
		self::assertTrue( wp_script_is( 'hcaptcha-nf' ) );
	}

	/**
	 * Test nf_captcha_script() when the form was not shown.
	 */
	public function test_nf_captcha_script_when_form_was_not_shown(): void {
		hcaptcha()->form_shown = false;

		$subject = new NF();

		$subject->nf_captcha_script();

		self::assertFalse( wp_script_is( 'hcaptcha-nf' ) );
	}

	/**
	 * Native fields are removed only from forms containing our embedded field.
	 */
	public function test_remove_other_captcha_fields(): void {
		$subject = new NF();
		$fields  = [
			[ 'settings' => [ 'type' => Base::NAME ] ],
			[ 'settings' => [ 'type' => 'recaptcha' ] ],
			[ 'settings' => [ 'type' => 'turnstile' ] ],
			[ 'type' => 'recaptcha_v3' ],
		];

		self::assertSame( [ $fields[0] ], $subject->remove_other_captcha_fields( $fields ) );
		self::assertSame( [ $fields[1], $fields[2], $fields[3] ], $subject->remove_other_captcha_fields( array_slice( $fields, 1 ) ) );
	}

	/**
	 * The draft, including unsaved field changes, determines which challenges are displayed.
	 */
	public function test_draft_challenges(): void {
		$user_id   = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$turnstile = [ 'settings' => [ 'type' => 'turnstile' ] ];
		$hcaptcha  = [ 'settings' => [ 'type' => Base::NAME ] ];
		$subject   = new NF();

		wp_set_current_user( $user_id );
		update_user_option( $user_id, 'nf_form_preview_23', [ 'fields' => [ $turnstile, $hcaptcha ] ] );
		update_user_option( $user_id, 'nf_form_preview_24', [ 'fields' => [ $turnstile ] ] );

		self::assertSame( 'before', apply_filters( 'ninja_forms_display_before_fields', 'before', 23, true ) );

		foreach ( [ 'turnstile', 'recaptcha', 'recaptcha_v3' ] as $type ) {
			self::assertFalse( apply_filters( 'ninja_forms_preview_display_type_' . $type, true ) );
		}

		self::assertTrue( apply_filters( 'ninja_forms_preview_display_type_' . Base::NAME, true ) );
		self::assertFalse( $this->get_protected_property( $subject, 'native_turnstile_needed' ) );

		apply_filters( 'ninja_forms_display_before_fields', '', 24, true );

		self::assertTrue( apply_filters( 'ninja_forms_preview_display_type_turnstile', true ) );
		self::assertFalse( apply_filters( 'ninja_forms_preview_display_type_turnstile', false ) );
		self::assertFalse( apply_filters( 'ninja_forms_preview_display_type_turnstile', null ) );
		self::assertTrue( $this->get_protected_property( $subject, 'native_turnstile_needed' ) );
	}

	/**
	 * Submission identity comes from the submitted form, not the last rendered form.
	 */
	public function test_set_submission_form_id(): void {
		$subject = new NF();
		$data    = [ 'id' => 29 ];

		self::assertSame( $data, $subject->set_submission_form_id( $data ) );
		self::assertSame( 29, $this->get_protected_property( $subject, 'form_id' ) );
	}

	/**
	 * Undecodable form data, which Ninja Forms passes on as null, leaves no form identity.
	 */
	public function test_set_submission_form_id_accepts_null(): void {
		$subject = new NF();

		self::assertSame( [], $subject->set_submission_form_id( null ) );
		self::assertSame( 0, $this->get_protected_property( $subject, 'form_id' ) );
	}

	/**
	 * Test before_nf_settings().
	 */
	public function test_before_nf_settings(): void {
		$subject = new NF();

		$level = ob_get_level();
		$subject->before_nf_settings();

		self::assertSame( $level + 1, ob_get_level() );

		ob_end_clean();
	}

	/**
	 * Test after_nf_settings().
	 */
	public function test_after_nf_settings(): void {
		$subject = new NF();

		ob_start();

		$subject->before_nf_settings();
		echo '<div id="ninja_forms_metabox_hcaptcha_settings">Native Settings</div>';
		$subject->after_nf_settings();

		$output = ob_get_clean();

		self::assertStringContainsString( 'hcaptcha-notice-label', $output );
		self::assertStringContainsString(
			'<div id="ninja_forms_metabox_hcaptcha_settings" style="display:none;"',
			$output
		);
		self::assertStringContainsString( 'Native Settings', $output );
	}

	/**
	 * Test admin_enqueue_scripts().
	 */
	public function test_admin_enqueue_scripts(): void {
		global $wp_styles;

		$subject = new NF();

		self::assertFalse( wp_style_is( 'admin-nf' ) );

		$subject->admin_enqueue_scripts();

		self::assertTrue( wp_style_is( 'admin-nf' ) );

		$min = hcap_min_suffix();

		self::assertSame(
			constant( 'HCAPTCHA_URL' ) . "/assets/css/admin-nf$min.css",
			$wp_styles->registered['admin-nf']->src
		);
	}

	/**
	 * Verify that unverified uploads stop before native handlers.
	 *
	 * @param bool $logged_in Whether to dispatch the authenticated AJAX action.
	 * @dataProvider upload_users
	 */
	public function test_ninja_upload_protection( bool $logged_in ): void {
		wp_set_current_user( $logged_in ? self::factory()->user->create( [ 'role' => 'subscriber' ] ) : 0 );
		$action  = $logged_in ? 'wp_ajax_nf_fu_upload' : 'wp_ajax_nopriv_nf_fu_upload';
		$subject = new NF();
		$this->prepare_upload();
		unset( $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] );

		self::assertSame( 0, has_action( $action, [ $subject, 'verify_upload' ] ) );
		add_action(
			$action,
			static function () {
				self::fail( 'The native upload handler must not run without a challenge.' );
			}
		);

		ob_start();
		try {
			do_action( $action );
			self::fail( 'Expected the AJAX request to terminate.' );
		} catch ( WPDieException $exception ) {
			// The uploader of Ninja Forms understands only the native format.
			$response = [
				'data'   => [],
				'errors' => [ hcap_get_error_messages()['bad-signature'] ],
				'debug'  => [],
			];

			self::assertSame( $response, json_decode( (string) ob_get_contents(), true ) );
			self::assertNotSame( 400, http_response_code() );
		} finally {
			ob_end_clean();
		}
	}

	/**
	 * One hCaptcha response is enough for all chunks of a file, but only for them.
	 */
	public function test_upload_in_chunks(): void {
		new NF();

		$this->prepare_upload();
		$this->accept_response_once();

		// Files do not spend the token of the submit time.
		add_filter( 'hcap_verify_fst_token', '__return_true', 11 );

		self::assertFalse( $this->send_chunk( 0, [ 'h-captcha-response' => '' ] ) );
		self::assertFalse( $this->send_chunk( 100, [ 'h-captcha-response' => '' ] ) );
		self::assertTrue( $this->send_chunk( 0, [ 'h-captcha-response' => 'some response' ] ) );

		// The visitor has passed the challenge for the first chunk of this file.
		self::assertFalse( $this->send_chunk( 0 ) );
		self::assertFalse( $this->send_chunk( 100, [ 'my_big_zip' => 'nftmp-other-big.zip' ] ) );
		self::assertFalse( $this->send_chunk( 100, [ 'my_big_zip' => '' ] ) );
		self::assertFalse( $this->send_chunk( 100, [ 'my_big_zip' => [ 'nftmp-abcde-big.zip' ] ] ) );
		self::assertFalse( $this->send_chunk( 100, [], 251 ) );
		self::assertFalse( $this->send_chunk( 99 ) );
		self::assertFalse( $this->send_chunk( 200 ) );
		self::assertFalse( $this->send_chunk( 100, [], 250, [ 'My big.zip', 'other.zip' ] ) );
		self::assertFalse( $this->send_chunk( 100, [], 250, 'other.zip' ) );
		self::assertFalse( $this->send_chunk( 100, [], 250, '0' ) );

		self::assertTrue( $this->send_chunk( 100 ) );
		self::assertFalse( $this->send_chunk( 100 ) );
		self::assertTrue( $this->send_chunk( 200, [], 250, [ 'My big.zip' ] ) );
		self::assertFalse( $this->send_chunk( 200 ) );
		self::assertFalse( $this->send_chunk( 250 ) );

		self::assertSame( 1, $this->siteverify );
	}

	/**
	 * Ninja Forms can refuse a chunk after the hCaptcha check.
	 */
	public function test_refused_chunk(): void {
		new NF();

		$this->prepare_upload();
		add_filter( 'hcap_test_nf_files', '__return_empty_array' );

		self::assertTrue( $this->send_chunk( 0, [ 'h-captcha-response' => 'some response' ] ) );
		self::assertFalse( $this->send_chunk( 100 ) );
	}

	/**
	 * Only a file field receives files, even when the form has no hCaptcha.
	 *
	 * @param string $type     Field type.
	 * @param array  $children Types of the fields in the repeatable fieldset.
	 * @param bool   $expected Whether Ninja Forms receives the file.
	 *
	 * @dataProvider dp_test_upload_field
	 */
	public function test_upload_field( string $type, array $children, bool $expected ): void {
		new NF();

		$this->prepare_upload( [ $type ], $children );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
		$_POST['field_id'] .= $children ? '.1_0' : '';

		self::assertSame( $expected, $this->send_chunk( 0 ) );
	}

	/**
	 * Data provider for test_upload_field().
	 *
	 * @return array
	 */
	public static function dp_test_upload_field(): array {
		return [
			'file'                        => [ 'file_upload', [], true ],
			'text'                        => [ 'textbox', [], false ],
			'fieldset with a file field'  => [ 'repeater', [ 'textbox', 'file_upload' ], true ],
			'fieldset without file field' => [ 'repeater', [ 'textbox' ], false ],
		];
	}

	/**
	 * Create a form with a file field, and prepare a request of the File Uploads add-on.
	 *
	 * @param array $types    Types of the fields. The last field receives the file.
	 * @param array $children Types of the fields in the repeatable fieldset.
	 *
	 * @return void
	 */
	private function prepare_upload( array $types = [ Base::NAME, 'file_upload' ], array $children = [] ): void {
		$this->prepare_verify_request( 'some response' );

		$form = Ninja_Forms()->form()->get();
		$form->update_setting( 'title', 'Upload test' );
		$form->save();
		$_POST['form_id'] = (string) $form->get_id();

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ self::$plugin ],
				'form_id' => (int) $form->get_id(),
			]
		);

		foreach ( $types as $type ) {
			$field = Ninja_Forms()->form( $form->get_id() )->field()->get();
			$field->update_setting( 'type', $type );
			$field->update_setting( 'label', $type );
			$field->update_setting( 'key', $type );
			$field->update_setting( 'fields', array_map( static fn( $child ) => [ 'type' => $child ], $children ) );
			$field->save();
			$_POST['field_id'] = (string) $field->get_id();
		}

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function () {
					throw new WPDieException();
				};
			}
		);
	}

	/**
	 * Send 100 bytes of the file 'My big.zip' as the File Uploads add-on does.
	 *
	 * @param int          $offset Offset of the chunk.
	 * @param array        $post   Posted fields.
	 * @param int          $total  File size.
	 * @param string|array $name   File name in the header, or names of several files.
	 *
	 * @return bool Whether Ninja Forms has received the chunk.
	 */
	private function send_chunk( int $offset, array $post = [], int $total = 250, $name = 'My big.zip' ): bool {
		$action   = 'wp_ajax_nopriv_nf_fu_upload';
		$received = false;
		$request  = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$size     = min( 100, $total - $offset );
		$native   = static function () use ( &$received, $size ) {
			$received = true;

			// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
			$file = [
				'name'        => 'My big.zip',
				'tmp_name'    => $_POST['my_big_zip'] ?? 'nftmp-abcde-big.zip',
				'size'        => $size,
				'new_tmp_key' => 'my_big_zip',
			];
			// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput

			do_action( 'ninja_forms_before_response', [ 'files' => apply_filters( 'hcap_test_nf_files', [ $file ] ) ] );
		};

		// Every chunk is a new request.
		hcaptcha()->has_result = false;
		remove_all_actions( 'ninja_forms_before_response' );
		add_action( $action, $native );

		$_POST  = array_merge( $request, [ 'h-captcha-response' => '' ], $offset ? [ 'my_big_zip' => 'nftmp-abcde-big.zip' ] : [], $post );
		$_FILES = [
			'files-2' => [
				'name' => $name,
				'size' => $size,
			],
		];

		$_SERVER['HTTP_CONTENT_RANGE']       = "bytes $offset-" . ( $offset + $size - 1 ) . "/$total";
		$_SERVER['HTTP_CONTENT_DISPOSITION'] = wp_slash( 'attachment; filename="' . rawurlencode( current( (array) $name ) ) . '"' );

		ob_start();

		try {
			do_action( $action );
		} catch ( WPDieException $exception ) {
			self::assertCount( 1, json_decode( (string) ob_get_contents(), true )['errors'] );
		} finally {
			ob_end_clean();
			remove_action( $action, $native );
			$_POST = $request;
		}

		return $received;
	}

	/** Guest and authenticated upload requests. */
	public static function upload_users(): array {
		return [
			'guest'      => [ false ],
			'subscriber' => [ true ],
		];
	}
}
