<?php
/**
 * QuformTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\Quform;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Quform\Quform;
use HCaptcha\Tests\Integration\HCaptchaWPTestCase;
use Mockery;
use Quform_Element;
use Quform_Element_Container;
use Quform_Element_Field;
use Quform_Element_Page;
use Quform_Form;
use tad\FunctionMocker\FunctionMocker;

/**
 * Test the Quform integration.
 *
 * @group quform
 */
class QuformTest extends HCaptchaWPTestCase {

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		hcaptcha()->settings()->set( 'honeypot', 'on' );
		hcaptcha()->settings()->set( 'set_min_submit_time', 'on' );
		hcaptcha()->settings()->set( 'quform_status', 'form' );
		$this->set_protected_property( hcaptcha(), 'supported_forms', null );
	}

	/**
	 * Inactive or deleted forms have no submission controls.
	 */
	public function test_inactive_shortcode_does_not_schedule_sdk(): void {
		$subject               = new Quform();
		hcaptcha()->form_shown = false;

		foreach ( [ '', '<div>Form inactive</div>' ] as $output ) {
			self::assertSame( $output, $subject->add_hcaptcha( $output, 'quform', [ 'id' => 8 ], [] ) );
			self::assertFalse( hcaptcha()->form_shown );
		}
	}

	/**
	 * Test that the rendered form contains honeypot fields.
	 *
	 * @return void
	 */
	public function test_add_hcaptcha_contains_honeypot(): void {
		$output = '<form><div class="quform-element quform-element-submit"></div></form>';
		$output = ( new Quform() )->add_hcaptcha( $output, 'quform', [ 'id' => 1 ], [] );

		self::assertStringContainsString( 'name="hcap_hp_test"', $output );
		self::assertStringContainsString( 'name="hcap_hp_sig"', $output );
		self::assertStringContainsString( 'name="hcaptcha-widget-id"', $output );
	}

	/**
	 * Native CAPTCHA elements are removed before Quform renders or validates them.
	 */
	public function test_remove_other_captcha_elements(): void {
		$config = [
			'id'       => 1,
			'elements' => [
				[
					'type'     => 'page',
					'elements' => [
						[ 'type' => 'text' ],
						[
							'type'     => 'recaptcha',
							'provider' => 'recaptcha',
						],
						[
							'type'     => 'recaptcha',
							'provider' => 'turnstile',
						],
						[
							'type'     => 'recaptcha',
							'provider' => 'hcaptcha',
						],
					],
				],
			],
		];

		$filtered = ( new Quform() )->remove_other_captcha_elements( $config );

		self::assertSame(
			[
				[ 'type' => 'text' ],
				[
					'type'     => 'recaptcha',
					'provider' => 'hcaptcha',
				],
			],
			$filtered['elements'][0]['elements']
		);

		// A form configuration without elements passes through without a warning.
		self::assertSame( [ 'id' => 2 ], ( new Quform() )->remove_other_captcha_elements( [ 'id' => 2 ] ) );

		// A configuration returned as null by another filter passes through.
		self::assertSame( [], ( new Quform() )->remove_other_captcha_elements( null ) );
	}

	/**
	 * Existing Quform hCaptcha markup is replaced and element IDs remain unique.
	 */
	public function test_shortcode_variants(): void {
		$this->open_page_with_references();

		$subject = new Quform();
		self::assertSame( 'original', $subject->add_hcaptcha( 'original', 'other', [], [] ) );

		$embedded = '<form><div class="quform-hcaptcha" data-test="yes">old</div></form>';
		$output   = $subject->add_hcaptcha( $embedded, 'quform', [ 'id' => 1 ], [] );
		self::assertStringNotContainsString( '>old</div>', $output );
		self::assertStringContainsString( 'h-captcha', $output );
		self::assertStringContainsString( 'data-test="yes"', $output );
		self::assertStringContainsString( wp_referer_field( false ), $output );

		$numbered = '<form><div class="quform-element quform-element-1_3 quform-element-submit"></div>'
			. '<div class="quform-element quform-element-submit"></div></form>';
		$output   = $subject->add_hcaptcha( $numbered, 'quform', [ 'id' => 1 ], [] );
		self::assertStringContainsString( 'quform-element-hcaptcha_widget', $output );
	}

	/** The popup shortcode renders its own form without calling the inline shortcode. */
	public function test_popup_shortcode(): void {
		$subject = new Quform();
		$html    = '<div class="quform-popup"><form><div class="quform-element quform-element-submit">Send</div></form></div>';
		$output  = $subject->add_hcaptcha( $html, 'quform_popup', [ 'id' => 4 ], [] );

		self::assertSame( 1, substr_count( $output, 'name="hcaptcha-widget-id"' ) );
		self::assertMatchesRegularExpression( '/<form>.*hcaptcha-widget-id.*Send.*<\/form>/s', $output );
		self::assertSame( $output, $subject->add_hcaptcha( $output, 'quform_popup', [ 'id' => 4 ], [] ) );
		self::assertSame( $html, $subject->add_hcaptcha( $html, 'quform_popup', [], [] ) );
	}

	/**
	 * Block and widget controllers render without a shortcode filter.
	 */
	public function test_direct_controller_replacement(): void {
		$subject = new Quform();
		$captcha = [
			'type'     => 'recaptcha',
			'provider' => 'turnstile',
			'id'       => 6,
		];
		$page    = [
			'type'     => 'page',
			'elements' => [ $captcha, [ 'type' => 'submit' ] ],
		];
		$config  = $subject->remove_other_captcha_elements( [ 'elements' => [ $page ] ] );
		$fields  = $config['elements'][0]['elements'];
		self::assertSame( [ 'html', 'submit' ], array_column( $fields, 'type' ) );
		$form = Mockery::mock( Quform_Form::class );
		$form->shouldReceive( 'getId' )->andReturn( 4 );
		$html = $subject->replacement_content( $fields[0]['content'], 'html', null, $form );
		self::assertStringContainsString( 'quform-input-hcaptcha_widget', $html );
		self::assertStringContainsString( 'hcaptcha_quform_nonce', $html );
		$html .= '<div class="quform-element quform-element-submit"></div>';
		self::assertSame( $html, $subject->add_hcaptcha( $html, 'quform', [ 'id' => 4 ], [] ) );
	}

	/**
	 * Only the final page receives a challenge.
	 */
	public function test_multiple_pages(): void {
		$buttons = '<div class="quform-element quform-element-submit">';
		$html    = '<form>' . $buttons . 'Next</div>' . $buttons . 'Send</div></form>';
		$output  = ( new Quform() )->add_hcaptcha( $html, 'quform', [ 'id' => 4 ], [] );

		self::assertSame( 1, substr_count( $output, 'name="hcaptcha-widget-id"' ) );
		self::assertMatchesRegularExpression( '/Next.*hcaptcha-widget-id.*Send/s', $output );
	}

	/**
	 * Quform frontend scripts replace its native hCaptcha script.
	 */
	public function test_enqueue_scripts(): void {
		$subject = new Quform();
		wp_enqueue_script( 'quform-hcaptcha', 'native.js', [], '1.0.0', true );

		try {
			$subject->enqueue_scripts();
			self::assertFalse( wp_script_is( 'quform-hcaptcha', 'registered' ) );
			self::assertStringContainsString( 'hcaptcha-quform', wp_scripts()->registered['hcaptcha-quform']->src );
		} finally {
			wp_dequeue_script( 'hcaptcha-quform' );
			wp_deregister_script( 'hcaptcha-quform' );
		}
	}

	/**
	 * The Quform editor loads its hCaptcha preview script only on its settings pages.
	 *
	 * @noinspection PhpConditionAlreadyCheckedInspection
	 */
	public function test_admin_enqueue_scripts(): void {
		$subject = new Quform();
		$subject->admin_enqueue_scripts();
		self::assertFalse( wp_script_is( 'admin-quform', 'registered' ) );

		FunctionMocker::replace( '\HCaptcha\Quform\is_admin', true );
		unset( $GLOBALS['current_screen'] );
		$subject->admin_enqueue_scripts();
		self::assertFalse( wp_script_is( 'admin-quform', 'registered' ) );
		set_current_screen( 'forms_page_quform.forms' );
		$GLOBALS['current_screen']->id = 'forms_page_quform.forms';
		try {
			$subject->admin_enqueue_scripts();
			$script = wp_scripts()->registered['admin-quform'];
			self::assertStringContainsString( 'admin-quform', $script->src );
			self::assertStringContainsString( 'HCaptchaQuformObject', $script->extra['data'] );
		} finally {
			unset( $GLOBALS['current_screen'] );
			wp_dequeue_script( 'admin-quform' );
			wp_deregister_script( 'admin-quform' );
		}
	}

	/**
	 * Screen prefixes vary with the translated Forms menu.
	 */
	public function test_translated_admin_menu(): void {
		$subject = new Quform();
		$method  = $this->set_method_accessibility( $subject, 'is_quform_admin_page' );
		FunctionMocker::replace( '\HCaptcha\Quform\is_admin', true );
		set_current_screen( 'dashboard' );

		try {
			$GLOBALS['current_screen']->id = 'formulare_page_quform.forms';
			self::assertTrue( $method->invoke( $subject ) );
			$GLOBALS['current_screen']->id = 'formulaires_page_quform.settings';
			self::assertTrue( $method->invoke( $subject ) );
			$GLOBALS['current_screen']->id = 'formulare_page_quform.forms-copy';
			self::assertFalse( $method->invoke( $subject ) );
		} finally {
			unset( $GLOBALS['current_screen'] );
		}
	}

	/**
	 * Admin AJAX requests without a current screen do not load editor assets.
	 */
	public function test_admin_enqueue_scripts_without_screen(): void {
		FunctionMocker::replace( '\HCaptcha\Quform\is_admin', true );
		FunctionMocker::replace( '\HCaptcha\Quform\get_current_screen' );
		( new Quform() )->admin_enqueue_scripts();

		self::assertFalse( wp_script_is( 'admin-quform', 'registered' ) );
	}

	/**
	 * Quform hCaptcha element is considered valid after the plugin verifies the form.
	 */
	public function test_element_valid(): void {
		$subject = new Quform();
		$element = Mockery::mock( Quform_Element_Field::class );
		$element->shouldReceive( 'config' )->andReturn(
			[ 'type' => 'text' ],
			[
				'type'     => 'recaptcha',
				'provider' => 'hcaptcha',
			]
		);

		self::assertFalse( $subject->element_valid( false, '', $element ) );
		self::assertTrue( $subject->element_valid( false, '', $element ) );
	}

	/**
	 * Existing Quform validation failures are preserved before hCaptcha validation.
	 */
	public function test_existing_validation_failure_is_preserved(): void {
		$form   = Mockery::mock( Quform_Form::class );
		$result = [
			'type'    => 'error',
			'message' => 'native error',
		];

		self::assertSame( $result, ( new Quform() )->verify( $result, $form ) );
	}

	/**
	 * A valid Quform submission preserves its successful result.
	 */
	public function test_valid_submission_is_preserved(): void {
		$this->prepare_verify_post( 'hcaptcha_quform_nonce', 'hcaptcha_quform' );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'quform/quform.php' ],
				'form_id' => 1,
			]
		);
		$form                                  = Mockery::mock( Quform_Form::class );
		$form->shouldReceive( 'getId' )->once()->andReturn( 1 );
		$form->shouldReceive( 'getValues' )->once()->andReturn( [] );
		$result = [ 'type' => 'success' ];

		self::assertSame( $result, ( new Quform() )->verify( $result, $form ) );
	}

	/**
	 * Quform locates its existing hCaptcha element or the injected widget inside a group.
	 */
	public function test_find_quform_hcaptcha_element_id(): void {
		$subject = new Quform();
		$method  = $this->set_method_accessibility( $subject, 'get_element_id' );
		$form    = Mockery::mock( Quform_Form::class );
		$form->shouldReceive( 'getId' )->andReturn( 1 );
		$captcha = Mockery::mock( Quform_Element::class );
		$captcha->shouldReceive( 'config' )->andReturn(
			[
				'type'     => 'recaptcha',
				'provider' => 'hcaptcha',
				'id'       => 7,
			]
		);
		$page = Mockery::mock( Quform_Element_Page::class );
		$page->shouldReceive( 'getElements' )->andReturn( [ $captcha ] );
		$page->shouldReceive( 'getForm' )->andReturn( $form );
		self::assertSame( '1_7', $method->invoke( $subject, $page ) );

		$text = Mockery::mock( Quform_Element::class );
		$text->shouldReceive( 'config' )->andReturn( [ 'type' => 'text' ] );
		$text->shouldReceive( 'getId' )->andReturn( 7 );
		$group = Mockery::mock( Quform_Element_Container::class );
		$group->shouldReceive( 'config' )->andReturn( [ 'type' => 'group' ] );
		$group->shouldReceive( 'getElements' )->andReturn( [ $text ], [ $text, $captcha ] );
		$page = Mockery::mock( Quform_Element_Page::class );
		$page->shouldReceive( 'getElements' )->andReturn( [ $group ] );
		$page->shouldReceive( 'getForm' )->andReturn( $form );

		self::assertSame( 'hcaptcha_widget', $method->invoke( $subject, $page ) );
		self::assertSame( '1_7', $method->invoke( $subject, $page ) );
	}

	/**
	 * Only ordinary Quform content fields reach the anti-spam entry.
	 */
	public function test_form_entry_collects_non_sensitive_fields(): void {
		$elements = [];
		foreach ( [
			'email'    => [
				'type'  => 'email',
				'label' => 'Contact address',
			],
			'copy'     => [
				'type'  => 'email',
				'label' => 'Copy to',
			],
			'name'     => [
				'type'  => 'name',
				'label' => 'Name',
			],
			'password' => [
				'type'  => 'password',
				'label' => 'Password',
			],
		] as $id => $config ) {
			$element = Mockery::mock( Quform_Element::class );
			$element->shouldReceive( 'config' )->andReturn( $config );
			$element->shouldReceive( 'getId' )->andReturn( $id );
			$elements[ $id ] = $element;
		}
		$form = Mockery::mock( Quform_Form::class );
		$form->shouldReceive( 'getId' )->andReturn( 1 );
		$form->shouldReceive( 'getValues' )->andReturn(
			[
				'email'    => 'person@example.com',
				'copy'     => 'second@example.org',
				'name'     => [ 'Jane', 'Doe' ],
				'password' => 'secret',
				'missing'  => 'ignored',
			]
		);
		$form->shouldReceive( 'getElement' )->andReturnUsing(
			static function ( $id ) use ( $elements ) {
				return $elements[ $id ] ?? null;
			}
		);
		$subject = new Quform();
		$method  = $this->set_method_accessibility( $subject, 'get_entry' );
		$entry   = $method->invoke( $subject, $form );

		self::assertSame( [ 'person@example.com', 'second@example.org' ], $entry['email_addresses'] );
		self::assertSame( 'person@example.com', $entry['data']['email'] );
		self::assertSame( 'Jane Doe', $entry['name'] );
		self::assertArrayNotHasKey( 'Password', $entry['data'] );
	}

	/**
	 * Quform updated timestamp is included in the anti-spam entry.
	 */
	public function test_form_entry_includes_updated_timestamp(): void {
		global $wpdb;

		$original = $wpdb;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Swap the database handle for this test only.
		$wpdb = Mockery::mock( $original )->makePartial();
		$wpdb->shouldReceive( 'get_var' )->once()->andReturn( '2026-10-29 12:00:00' );
		$form = Mockery::mock( Quform_Form::class );
		$form->shouldReceive( 'getId' )->andReturn( 1 );
		$form->shouldReceive( 'getValues' )->andReturn( [] );

		try {
			$subject = new Quform();
			$method  = $this->set_method_accessibility( $subject, 'get_entry' );
			$entry   = $method->invoke( $subject, $form );
			self::assertSame( '2026-10-29 12:00:00', $entry['form_date_gmt'] );
		} finally {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original database handle.
			$wpdb = $original;
		}
	}

	/**
	 * Test that a filled honeypot blocks Quform processing.
	 *
	 * @return void
	 */
	public function test_filled_honeypot_is_rejected(): void {
		$this->prepare_verify_post( 'hcaptcha_quform_nonce', 'hcaptcha_quform' );

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'quform/quform.php' ],
				'form_id' => 1,
			]
		);
		$_POST['hcap_hp_test']                 = 'bot';

		$form = Mockery::mock( Quform_Form::class );
		$form->shouldReceive( 'getId' )->once()->andReturn( 1 );
		$form->shouldReceive( 'getValues' )->once()->andReturn( [] );
		$form->shouldReceive( 'getCurrentPage' )->once()->andReturn( null );

		$result = ( new Quform() )->verify( [], $form );

		self::assertSame( 'error', $result['type'] );
		self::assertSame( 'Anti-spam check failed.', $result['errors']['hcaptcha_widget'] );
	}

	/**
	 * A widget rendered for another Quform form is rejected before proof verification.
	 */
	public function test_foreign_form_widget_is_rejected(): void {
		$this->prepare_verify_post( 'hcaptcha_quform_nonce', 'hcaptcha_quform' );
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'quform/quform.php' ],
				'form_id' => 2,
			]
		);

		$form = Mockery::mock( Quform_Form::class );
		$form->shouldReceive( 'getId' )->once()->andReturn( 1 );
		$form->shouldReceive( 'getValues' )->once()->andReturn( [] );
		$form->shouldReceive( 'getCurrentPage' )->once()->andReturn( null );

		$result = ( new Quform() )->verify( [], $form );

		self::assertSame( 'error', $result['type'] );
		self::assertSame( hcap_get_error_messages()['bad-signature'], $result['errors']['hcaptcha_widget'] );
	}

	/**
	 * Quform shows an hCaptcha error next to the widget with AJAX, and above the form without it.
	 *
	 * @param bool $is_ajax Whether it is an AJAX request.
	 *
	 * @dataProvider dp_test_error_format
	 */
	public function test_error_format( bool $is_ajax ): void {
		$message = hcap_get_error_messages()['empty'];
		$page    = Mockery::mock( Quform_Element_Page::class );
		$page->shouldReceive( 'getElements' )->andReturn( [] );
		$page->shouldReceive( 'getId' )->andReturn( 3 );
		$form = Mockery::mock( Quform_Form::class );
		$form->shouldReceive( 'getId' )->andReturn( 7 );
		$form->shouldReceive( 'getValues' )->andReturn( [] );
		$form->shouldReceive( 'getCurrentPage' )->andReturn( $page );
		$_POST = $is_ajax ? [ 'quform_ajax' => '1' ] : [];
		$this->prepare_verify_post( 'hcaptcha_quform_nonce', 'hcaptcha_quform', null );
		$this->sign_widget( 7 );

		$expected = [
			'type'   => 'error',
			'error'  => [
				'enabled' => ! $is_ajax,
				'title'   => '',
				'content' => $is_ajax ? '' : $message,
			],
			'errors' => [ 'hcaptcha_widget' => $message ],
			'page'   => 3,
		];

		self::assertSame( $expected, ( new Quform() )->verify( [], $form ) );
	}

	/**
	 * Data provider for test_error_format().
	 *
	 * @return array
	 */
	public function dp_test_error_format(): array {
		return [
			'with AJAX'    => [ true ],
			'without AJAX' => [ false ],
		];
	}

	/**
	 * Only the files that Quform keeps until the submission of the form need a response of their own.
	 *
	 * @param array    $post       Fields of the request.
	 * @param string   $path       Path of the file.
	 * @param bool     $has_pages  Whether the form has several pages.
	 * @param int|null $next_page  Next page.
	 * @param bool     $is_checked Whether the file needs a response.
	 *
	 * @dataProvider dp_test_verify_page_files
	 */
	public function test_verify_page_files( array $post, string $path, bool $has_pages, ?int $next_page, bool $is_checked ): void {
		FunctionMocker::replace(
			'\HCaptcha\Quform\is_uploaded_file',
			static function ( $path ) {
				return '/tmp/new' === $path;
			}
		);

		$page = Mockery::mock( Quform_Element_Page::class );
		$page->shouldReceive( 'getElements' )->andReturn( [] );
		$page->shouldReceive( 'getId' )->andReturn( 3 );
		$form = Mockery::mock( Quform_Form::class );
		$form->shouldReceive( 'getId' )->andReturn( 7 );
		$form->shouldReceive( 'getCurrentPage' )->andReturn( $page );
		$form->shouldReceive( 'hasPages' )->andReturn( $has_pages );
		$form->shouldReceive( 'getNextPageId' )->andReturn( $next_page );

		$subject = new Quform();
		$_POST   = $post;
		$_FILES  = [ 'quform_7_1' => [ 'tmp_name' => [ $path ] ] ];
		$this->prepare_verify_post( 'hcaptcha_quform_nonce', 'hcaptcha_quform', null );
		$this->sign_widget( 7 );

		// The current page and the fields of the form are set by then, so an error leaves the visitor there.
		self::assertSame( 10, has_filter( 'quform_pre_validate', [ $subject, 'verify_page_files' ] ) );
		self::assertSame( [ 'type' => 'other' ], $subject->verify_page_files( [ 'type' => 'other' ], $form ) );

		$result = $subject->verify_page_files( [], $form );

		if ( ! $is_checked ) {
			self::assertSame( [], $result );

			return;
		}

		self::assertSame( hcap_get_error_messages()['empty'], $result['error']['content'] );
		self::assertTrue( $result['error']['enabled'] );
		self::assertSame( 3, $result['page'] );

		hcaptcha()->has_result = false;
		$this->prepare_verify_post( 'hcaptcha_quform_nonce', 'hcaptcha_quform' );
		$this->sign_widget( 7 );

		self::assertSame( [], $subject->verify_page_files( [], $form ) );
	}

	/**
	 * Data provider for test_verify_page_files().
	 *
	 * @return array
	 */
	public function dp_test_verify_page_files(): array {
		$next = [ 'quform_submit' => 'submit' ];
		$back = [ 'quform_submit' => 'back' ];
		$ajax = [ 'quform_ajax' => '1' ];

		return [
			'next page'                        => [ $next, '/tmp/new', true, 4, true ],
			'next page after a choice'         => [ [], '/tmp/new', true, 4, true ],
			'previous page'                    => [ $back, '/tmp/new', true, null, true ],
			'no file'                          => [ $next, '', true, 4, false ],
			'file kept from the previous page' => [ $next, '/tmp/quform/uploads/quf1', true, 4, false ],
			'submission of the last page'      => [ $next, '/tmp/new', true, null, false ],
			'form with one page'               => [ $next, '/tmp/new', false, null, false ],
			'next page with AJAX'              => [ $next + $ajax, '/tmp/new', true, 4, false ],
			'previous page with AJAX'          => [ $back + $ajax, '/tmp/new', true, null, false ],
		];
	}

	/** An asynchronous upload needs a form-bound proof. */
	public function test_quform_early_upload(): void {
		$subject = new Quform();
		self::assertSame( 9, has_action( 'init', [ $subject, 'verify_ajax_upload' ] ) );

		$_POST['quform_ajax_uploading'] = '1';
		$_POST['quform_form_id']        = '7';
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function () {};
			}
		);
		ob_start();
		$subject->verify_ajax_upload();
		$response = json_decode( (string) ob_get_clean(), true );
		self::assertSame( 'error', $response['type'] );
	}

	/** Accept a fresh proof for an asynchronous upload before the final form submission. */
	public function test_verified_early_upload(): void {
		$subject = new Quform();
		$this->prepare_verify_post( 'hcaptcha_quform_nonce', 'hcaptcha_quform' );
		$this->sign_widget( 7 );
		$_POST['quform_ajax_uploading'] = '1';
		$_POST['quform_form_id']        = '7';
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function () {};
			}
		);
		ob_start();
		$subject->verify_ajax_upload();
		self::assertSame( '', ob_get_clean() );
	}

	/**
	 * Add the signed identity of a widget to the request.
	 *
	 * @param int $form_id Form ID.
	 */
	private function sign_widget( int $form_id ): void {
		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => [ 'quform/quform.php' ],
				'form_id' => $form_id,
			]
		);
	}
}
