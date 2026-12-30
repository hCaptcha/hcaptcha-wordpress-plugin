<?php
/**
 * CF7Test class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpLanguageLevelInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\CF7;

use HCaptcha\CF7\Base;
use HCaptcha\CF7\CF7;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\NativeCaptcha\CF7Apps;
use HCaptcha\Settings\General;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use Mockery;
use ReflectionProperty;
use tad\FunctionMocker\FunctionMocker;
use WPCF7_ContactForm;
use WPCF7_FormTag;
use WPCF7_Submission;
use WPCF7_Validation;

/**
 * Test CF7 class.
 *
 * @group    cf7
 * @group    cf7-cf7
 */
class CF7Test extends HCaptchaPluginWPTestCase {
	/** Brevo's native EMAIL projection may come from a text field instead of an email tag. */
	public function test_policy_brevo_native_recipient(): void {
		require_once WP_PLUGIN_DIR . '/contact-form-7/modules/sendinblue/sendinblue.php';
		$form = Mockery::mock( WPCF7_ContactForm::class );
		$form->shouldReceive( 'prop' )->with( 'sendinblue' )->andReturn( [] )->byDefault();
		$form->shouldReceive( 'id' )->andReturn( 23 );
		$form->shouldReceive( 'prop' )->with( 'sendinblue' )->andReturn( [ 'enable_contact_list' => true ] );
		$form->shouldReceive( 'scan_form_tags' )->andReturn( [] );
		$submission = Mockery::mock( WPCF7_Submission::class );
		$submission->shouldReceive( 'get_contact_form' )->andReturn( $form );
		$submission->shouldReceive( 'get_posted_data' )->andReturn( [ 'your-email' => 'reader@disposable.test' ] );
		FunctionMocker::replace( 'WPCF7_Submission::get_instance', $submission );
		self::assertSame( 'reader@disposable.test', wpcf7_sendinblue_collect_parameters()['EMAIL'] );
		$subject = new CF7();
		$entry   = $this->set_method_accessibility( $subject, 'get_entry' )->invoke( $subject, $submission );
		self::assertSame( [ 'reader@disposable.test' ], $entry['email_addresses'] );
	}

	/**
	 * Plugin relative path.
	 *
	 * @var string
	 */
	protected static $plugin = 'contact-form-7/wp-contact-form-7.php';

	/**
	 * Tear down the test.
	 */
	public function tearDown(): void {
		unset( $_REQUEST['_wpnonce'], $_POST['_wpcf7'], $_SERVER['REQUEST_URI'] );

		hcaptcha()->form_shown = false;

		wp_deregister_script( 'hcaptcha-script' );
		wp_dequeue_script( 'hcaptcha-script' );

		wp_deregister_script( 'hcaptcha-cf7' );
		wp_dequeue_script( 'hcaptcha-cf7' );

		parent::tearDown();
	}

	/**
	 * Test init_hooks().
	 *
	 * @param bool $mode_auto  Mode auto.
	 * @param bool $mode_embed Mode embed.
	 *
	 * @dataProvider dp_test_init_hooks
	 */
	public function test_init_hooks( bool $mode_auto, bool $mode_embed ): void {
		$modes = array_filter( [ $mode_auto ? 'form' : '', $mode_embed ? 'embed' : '' ] );
		update_option( 'hcaptcha_settings', [ 'cf7_status' => $modes ] );

		hcaptcha()->init_hooks();

		$subject = new CF7();

		self::assertSame( 20, has_filter( 'do_shortcode_tag', [ $subject, 'wpcf7_shortcode' ] ) );
		self::assertTrue( shortcode_exists( 'cf7-hcaptcha' ) );
		self::assertSame( 20, has_filter( 'wpcf7_validate', [ $subject, 'verify_hcaptcha' ] ) );
		self::assertSame( 9, has_action( 'wp_print_footer_scripts', [ $subject, 'enqueue_scripts' ] ) );

		if ( $mode_auto ) {
			self::assertSame( 10, has_action( 'option_wpcf7', [ Base::class, 'option_wpcf7' ] ) );
		} else {
			self::assertFalse( has_action( 'option_wpcf7', [ Base::class, 'option_wpcf7' ] ) );
		}
	}

	/**
	 * Data provide for test_init_hooks().
	 *
	 * @return array
	 */
	public function dp_test_init_hooks(): array {
		return [
			'none'  => [ false, false ],
			'auto'  => [ true, false ],
			'embed' => [ false, true ],
			'all'   => [ true, true ],
		];
	}

	/**
	 * Test option_cf7().
	 *
	 * @return void
	 */
	public function test_option_cf7(): void {
		$subject = new CF7();

		$value = 'some value';

		self::assertSame( $value, $subject::option_wpcf7( $value, 'some_option' ) );

		self::assertSame( $value, $subject::option_wpcf7( $value, 'wpcf7' ) );

		$value    = [
			'foo'       => 'bar',
			'recaptcha' => 'some value',
		];
		$expected = $value;

		unset( $expected['recaptcha'] );

		self::assertSame( $expected, $subject::option_wpcf7( $value, 'wpcf7' ) );
	}

	/**
	 * Test wpcf7_shortcode().
	 *
	 * @param bool $mode_auto  Mode auto.
	 * @param bool $mode_embed Mode embed.
	 *
	 * @dataProvider dp_test_wpcf7_shortcode
	 */
	public function test_wpcf7_shortcode( bool $mode_auto, bool $mode_embed ): void {
		$output = '<form><div class="wpcf7-stripe"></div>' .
			'[cf7-hcaptcha class:some-class]<input type="submit" value="Send"></form>';
		$modes  = array_filter( [ $mode_auto ? 'form' : '', $mode_embed ? 'embed' : '' ] );
		update_option(
			'hcaptcha_settings',
			[
				'site_key'   => General::MODE_TEST_PUBLISHER_SITE_KEY,
				'cf7_status' => $modes,
			]
		);
		hcaptcha()->init_hooks();
		$subject = new CF7();
		$actual  = $subject->wpcf7_shortcode( $output, 'contact-form-7', [ 'id' => 177 ], [] );

		self::assertStringContainsString( 'wpcf7-stripe', $actual );
		self::assertStringContainsString( '[cf7-hcaptcha class:some-class]', $actual );
		self::assertSame( $mode_auto ? 1 : 0, substr_count( $actual, 'data-name="hcap-cf7"' ) );

		if ( ! $mode_auto ) {
			self::assertSame( $output, $actual );

			return;
		}

		self::assertStringContainsString(
			$this->get_hcap_widget(
				[
					'source'  => [ 'contact-form-7/wp-contact-form-7.php' ],
					'form_id' => 177,
				]
			),
			$actual
		);
		self::assertLessThan( strpos( $actual, '<input type="submit"' ), strpos( $actual, 'data-name="hcap-cf7"' ) );
	}

	/**
	 * Only CF7's own legacy shortcode should receive the CF7 widget.
	 */
	public function test_shared_contact_form_shortcode(): void {
		global $shortcode_tags;

		update_option( 'hcaptcha_settings', [ 'cf7_status' => [ 'form' ] ] );
		hcaptcha()->init_hooks();

		$subject  = new CF7();
		$original = $shortcode_tags['contact-form'] ?? null;
		$jetpack  = '<form class="contact-form"><h-captcha></h-captcha><button type="submit">Submit</button></form>';
		$cf7      = '<form class="wpcf7-form"><input name="_wpcf7" value="177"><input type="submit"></form>';

		try {
			add_shortcode( 'contact-form', '__return_empty_string' );
			self::assertSame( $jetpack, $subject->wpcf7_shortcode( $jetpack, 'contact-form', [ 'id' => 42 ], [] ) );

			add_shortcode( 'contact-form', 'wpcf7_contact_form_tag_func' );
			$result = $subject->wpcf7_shortcode( $cf7, 'contact-form', [ 177 ], [] );
			self::assertSame( 1, substr_count( $result, 'data-name="hcap-cf7"' ) );
		} finally {
			remove_shortcode( 'contact-form' );

			if ( null !== $original ) {
				add_shortcode( 'contact-form', $original );
			}
		}
	}

	/**
	 * The preceding field and its wrapper must not become part of the submit match.
	 */
	public function test_auto_add_before_submit_on_the_same_line(): void {
		update_option( 'hcaptcha_settings', [ 'cf7_status' => [ 'form' ] ] );
		hcaptcha()->init_hooks();

		$subject = new CF7();
		$email   = '<span data-name="your-email"><input type="email" name="your-email"></span>';
		$submit  = '<input class="wpcf7-submit" type="submit" value="Subscribe">';
		$attr    = [ 'id' => 177 ];
		$actual  = $subject->wpcf7_shortcode( $email . $submit, 'contact-form-7', $attr, [] );

		self::assertSame( 0, strpos( $actual, $email ) );
		self::assertSame( 1, substr_count( $actual, 'data-name="hcap-cf7"' ) );
		self::assertLessThan( strpos( $actual, $submit ), strpos( $actual, 'data-name="hcap-cf7"' ) );
		self::assertStringEndsWith( $submit, $actual );

		$other = '<input data-type="submit" value=\' type="submit"\'>';
		self::assertSame( $other, $subject->wpcf7_shortcode( $other, 'contact-form-7', $attr, [] ) );
	}

	/**
	 * Replacement syntax in a generated referer must remain literal HTML data.
	 *
	 * @return void
	 */
	public function test_auto_add_preserves_dollar_sequences_in_the_referer(): void {
		update_option( 'hcaptcha_settings', [ 'cf7_status' => [ 'form' ] ] );
		hcaptcha()->init_hooks();
		$subject = new CF7();
		$output  = '<form><input type="submit" value="Send"></form>';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Preserve the request exactly around the synthetic test.
		$referer = $_SERVER['REQUEST_URI'] ?? '';

		$_SERVER['REQUEST_URI'] = '/literal-$1-$0/';

		try {
			$actual = $subject->wpcf7_shortcode( $output, 'contact-form-7', [ 'id' => 177 ], [] );
		} finally {
			$_SERVER['REQUEST_URI'] = $referer;
		}

		self::assertStringContainsString( 'value="/literal-$1-$0/"', $actual );
		self::assertSame( 1, substr_count( $actual, 'type="submit"' ) );
		self::assertSame( 1, substr_count( $actual, 'data-name="hcap-cf7"' ) );
	}

	/**
	 * Data provide for test_wpcf7_shortcode().
	 *
	 * @return array
	 */
	public function dp_test_wpcf7_shortcode(): array {
		return [
			'none'  => [ false, false ],
			'auto'  => [ true, false ],
			'embed' => [ false, true ],
			'all'   => [ true, true ],
		];
	}

	/**
	 * Shortcodes in submitted form values must not be executed.
	 */
	public function test_wpcf7_shortcode_does_not_execute_form_values(): void {
		update_option(
			'hcaptcha_settings',
			[
				'site_key'   => General::MODE_TEST_PUBLISHER_SITE_KEY,
				'cf7_status' => [ 'embed' ],
			]
		);

		hcaptcha()->init_hooks();

		$executions = 0;
		add_shortcode(
			'hcap-cf7-probe',
			static function () use ( &$executions ): string {
				++$executions;

				return 'executed';
			}
		);

		$output = '<form><textarea name="message">[hcap-cf7-probe]</textarea>' .
			'<input value="[hcap-cf7-probe]">' .
			'[cf7-hcaptcha][cf7-hcaptcha class:second]</form>';

		try {
			$actual = ( new CF7() )->wpcf7_shortcode( $output, 'contact-form-7', [ 'id' => 177 ], [] );
		} finally {
			remove_shortcode( 'hcap-cf7-probe' );
		}

		self::assertSame( 0, $executions );
		self::assertStringContainsString( '<textarea name="message">[hcap-cf7-probe]</textarea>', $actual );
		self::assertStringContainsString( '<input value="[hcap-cf7-probe]">', $actual );
		self::assertSame( $output, $actual );
	}


	/**
	 * Test wpcf7_shortcode() with built-in form interaction.
	 */
	public function test_wpcf7_shortcode_with_form_interaction(): void {
		$output  = '<form><input type="submit" value="Send"></form>';
		$tag     = 'contact-form-7';
		$form_id = 177;
		$attr    = [ 'id' => $form_id ];
		$m       = [];

		update_option(
			'hcaptcha_settings',
			[
				'site_key'   => General::MODE_TEST_PUBLISHER_SITE_KEY,
				'cf7_status' => [ 'form' ],
			]
		);

		hcaptcha()->init_hooks();

		add_filter( 'hcap_delay_api_event', '__return_true' );

		try {
			$actual = ( new CF7() )->wpcf7_shortcode( $output, $tag, $attr, $m );
		} finally {
			remove_filter( 'hcap_delay_api_event', '__return_true' );
		}

		self::assertStringContainsString(
			'class="wpcf7-form-control h-captcha hcaptcha-api-delayed ',
			$actual
		);
		self::assertStringNotContainsString( '<h-captcha', $actual );
	}
	/**
	 * Test wpcf7_shortcode() when NOT active.
	 *
	 * @noinspection PhpVariableIsUsedOnlyInClosureInspection
	 */
	public function test_wpcf7_shortcode_when_NOT_active(): void {
		$output            =
			'<form>' .
			'<input type="submit" value="Send">' .
			'</form>';
		$form_id           = 177;
		$tag               = 'contact-form-7';
		$attr              = [ 'id' => $form_id ];
		$m                 = [
			'[contact-form-7 id="' . $form_id . '" title="Contact form 1"]',
			'',
			'contact-form-7',
			'id="177" title="Contact form 1"',
			'',
			'',
			'',
		];
		$uniqid            = 'hcap_cf7-6004092a854114.24546665';
		$hcaptcha_site_key = 'some site key';
		$hcaptcha_theme    = 'some theme';
		$hcaptcha_size     = 'normal';

		update_option(
			'hcaptcha_settings',
			[
				'site_key'   => $hcaptcha_site_key,
				'theme'      => $hcaptcha_theme,
				'size'       => $hcaptcha_size,
				'cf7_status' => [ 'form', 'embed' ],
			]
		);

		hcaptcha()->init_hooks();

		add_filter(
			'hcap_protect_form',
			static function ( $value, $source, $id ) use ( $form_id ) {
				if ( (int) $id === $form_id && in_array( 'contact-form-7/wp-contact-form-7.php', $source, true ) ) {
					return false;
				}

				return $value;
			},
			10,
			3
		);

		FunctionMocker::replace(
			'uniqid',
			static function ( $prefix, $more_entropy ) use ( $uniqid ) {
				if ( 'hcap_cf7-' === $prefix && $more_entropy ) {
					return $uniqid;
				}

				return null;
			}
		);

		$id       = [
			'source'  => [ 'contact-form-7/wp-contact-form-7.php' ],
			'form_id' => $form_id,
		];
		$expected =
			'<form><span class="wpcf7-form-control-wrap" data-name="hcap-cf7">' .
			$this->get_hcap_widget( $id ) . '
		</span><input type="submit" value="Send"></form>';

		$subject = new CF7();

		self::assertSame( $expected, $subject->wpcf7_shortcode( $output, $tag, $attr, $m ) );
	}

	/**
	 * Test wpcf7_shortcode() with a generated CF7 form id.
	 *
	 * @noinspection PhpVariableIsUsedOnlyInClosureInspection
	 */
	public function test_wpcf7_shortcode_uses_generated_form_id(): void {
		$output            =
			'<form>' .
			'<input type="hidden" name="_wpcf7" value="177">' .
			'<input type="submit" value="Send">' .
			'</form>';
		$tag               = 'contact-form-7';
		$attr              = [ 'id' => 6 ];
		$m                 = [
			'[contact-form-7 id="6" title="Contact form 1"]',
			'',
			'contact-form-7',
			'id="6" title="Contact form 1"',
			'',
			'',
			'',
		];
		$uniqid            = 'hcap_cf7-6004092a854114.24546665';
		$nonce             = wp_nonce_field( 'wp_rest', '_wpnonce', true, false );
		$hcaptcha_site_key = General::MODE_TEST_PUBLISHER_SITE_KEY;
		$id                = [
			'source'  => [ 'contact-form-7/wp-contact-form-7.php' ],
			'form_id' => 177,
		];
		$expected          =
			'<form>' .
			'<input type="hidden" name="_wpcf7" value="177">' .
			'<span class="wpcf7-form-control-wrap" data-name="hcap-cf7">' .
			$this->get_hcap_widget( $id ) . '
				<span id="' . $uniqid . '" class="wpcf7-form-control h-captcha "
			data-sitekey="' . $hcaptcha_site_key . '"
			data-theme="light"
			data-size="normal"
			data-auto="false"
			data-ajax="false"
			data-force="false">' . '
		</span>
		' . $nonce . $this->get_hp_field( $id ) .
			'</span><input type="submit" value="Send">' .
			'</form>';

		update_option(
			'hcaptcha_settings',
			[
				'site_key'   => $hcaptcha_site_key,
				'cf7_status' => [ 'form' ],
			]
		);

		hcaptcha()->init_hooks();

		FunctionMocker::replace(
			'uniqid',
			static function ( $prefix, $more_entropy ) use ( $uniqid ) {
				if ( 'hcap_cf7-' === $prefix && $more_entropy ) {
					return $uniqid;
				}

				return null;
			}
		);

		$subject = new CF7();

		self::assertSame( $expected, $subject->wpcf7_shortcode( $output, $tag, $attr, $m ) );
	}

	/**
	 * CF7 form IDs are read from either hidden-input order or the data attribute.
	 */
	public function test_get_form_id_from_alternate_native_markup(): void {
		$subject = new CF7();
		$method  = $this->set_method_accessibility( $subject, 'get_form_id' );

		self::assertSame( 41, $method->invoke( $subject, '<input type="hidden" value="41" name="_wpcf7">', [] ) );
		self::assertSame( 42, $method->invoke( $subject, '<form data-wpcf7-id="42"></form>', [] ) );
	}

	/**
	 * Values lost in callbacks of other plugins must not stop a form.
	 */
	public function test_lost_filter_values(): void {
		new CF7();

		self::assertSame( [], apply_filters( 'wpcf7_form_hidden_fields', null ) );
		self::assertSame( '', apply_filters( 'hcap_cf7_form_template', null, WPCF7_ContactForm::get_template() ) );
	}

	/**
	 * A saved RSC tag is found when CF7 has no current matching form.
	 */
	public function test_form_has_rsc_tag_uses_saved_form(): void {
		$contact_form       = WPCF7_ContactForm::get_template( [ 'locale' => 'en_US' ] );
		$properties         = $contact_form->get_properties();
		$properties['form'] = '[captchar captcha-1]';
		$contact_form->set_properties( $properties );
		$form_id          = $contact_form->save();
		$saved_form       = wpcf7_contact_form( $form_id );
		$current          = WPCF7_ContactForm::get_current();
		$current_property = new ReflectionProperty( WPCF7_ContactForm::class, 'current' );
		$current_property->setAccessible( true );
		$current_property->setValue( null, null );

		try {
			self::assertTrue( CF7::has_rsc_tag( $saved_form, 'captchar' ) );
			self::assertFalse( CF7::has_rsc_tag( $saved_form, 'captchac' ) );
		} finally {
			$current_property->setValue( null, $current );
		}
	}

	/**
	 * CF7's optional Unicode whitespace helper is used when available.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @group process-isolation-php74
	 */
	public function test_has_rsc_tag_with_unicode_whitespace_helper(): void {
		if ( ! function_exists( 'wpcf7_get_unicode_whitespaces' ) ) {
			require_once dirname( __DIR__ ) . '/Stubs/CF7/wpcf7_get_unicode_whitespaces.php';
		}

		$contact_form = Mockery::mock( WPCF7_ContactForm::class );
		$contact_form->shouldReceive( 'prop' )->with( 'sendinblue' )->andReturn( [] )->byDefault();
		$contact_form->shouldReceive( 'prop' )->with( 'form' )->andReturn( '[captchar captcha-1]' );
		$subject = new CF7();
		$method  = $this->set_method_accessibility( $subject, 'has_rsc_tag' );

		self::assertTrue( $method->invoke( $subject, $contact_form, 'captchar' ) );
	}

	/**
	 * Test check_rest_nonce().
	 *
	 * @return void
	 */
	public function test_check_rest_nonce(): void {
		$result = 'some result';

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$_REQUEST['_wpnonce'] = 'some nonce';

		$subject = new CF7();

		// Logged in.
		wp_set_current_user( 1 );

		self::assertSame( $result, $subject->check_rest_nonce( $result ) );
		self::assertArrayHasKey( '_wpnonce', $_REQUEST );

		// Not logged in.
		wp_set_current_user( 0 );

		self::assertSame( $result, $subject->check_rest_nonce( $result ) );
		self::assertArrayHasKey( '_wpnonce', $_REQUEST );

		// CF7 submit.
		$_POST['_wpcf7']        = '177';
		$_SERVER['REQUEST_URI'] = '/wp-json/contact-form-7/v1/contact-forms/177/feedback';

		self::assertSame( $result, $subject->check_rest_nonce( $result ) );
		self::assertArrayNotHasKey( '_wpnonce', $_REQUEST );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Test verify_hcaptcha().
	 *
	 * @noinspection PhpVariableIsUsedOnlyInClosureInspection
	 */
	public function test_verify_hcaptcha(): void {
		$data                  = [
			'h-captcha-response' => 'some response',
		];
		$wpcf7_id              = 23;
		$hcaptcha_site_key     = 'some site key';
		$cf7_text              =
			'<form>' .
			'<input type="submit" value="Send">' .
			$hcaptcha_site_key .
			'</form>';
		$field                 = Mockery::mock( WPCF7_FormTag::class );
		$field->type           = 'some';
		$email_field           = Mockery::mock( WPCF7_FormTag::class );
		$email_field->basetype = 'email';
		$form_fields           = [ $field, $email_field ];

		$contact_form = Mockery::mock( WPCF7_ContactForm::class );
		$contact_form->shouldReceive( 'prop' )->with( 'sendinblue' )->andReturn( [] )->byDefault();
		$contact_form->shouldReceive( 'id' )->andReturn( $wpcf7_id );
		$contact_form->shouldReceive( 'scan_form_tags' )->andReturn( $form_fields );

		$submission = Mockery::mock( WPCF7_Submission::class );
		$submission->shouldReceive( 'get_contact_form' )->andReturn( $contact_form );
		$submission->shouldReceive( 'get_posted_data' )->andReturn( $data );
		FunctionMocker::replace( 'WPCF7_Submission::get_instance', $submission );

		add_shortcode(
			'contact-form-7',
			static function ( $content ) use ( $wpcf7_id, $cf7_text ) {
				if ( $wpcf7_id === (int) $content['id'] ) {
					return $cf7_text;
				}

				return '';
			}
		);

		update_option(
			'hcaptcha_settings',
			[
				'site_key'   => $hcaptcha_site_key,
				'cf7_status' => [ 'form', 'embed' ],
			]
		);

		hcaptcha()->init_hooks();

		$this->prepare_verify_request( $data['h-captcha-response'] );
		$this->prepare_widget_id( $wpcf7_id );

		$result = Mockery::mock( WPCF7_Validation::class );
		$tag    = Mockery::mock( WPCF7_FormTag::class );

		$subject = new CF7();

		self::assertSame( $result, $subject->verify_hcaptcha( $result, $tag ) );
	}

	/**
	 * Test verify_hcaptcha() without submission.
	 */
	public function test_verify_hcaptcha_without_submission(): void {
		$result = Mockery::mock( WPCF7_Validation::class );
		$result->shouldReceive( 'invalidate' )->with(
			[
				'type' => 'hcaptcha',
				'name' => 'hcap-cf7',
			],
			'Please complete the hCaptcha.'
		);

		$tag = Mockery::mock( WPCF7_FormTag::class );

		$subject = new CF7();

		self::assertSame( $result, $subject->verify_hcaptcha( $result, $tag ) );
	}

	/**
	 * Test verify_hcaptcha() with Stripe field.
	 *
	 * @return void
	 */
	public function test_verify_hcaptcha_with_stripe_field(): void {
		$result      = Mockery::mock( WPCF7_Validation::class );
		$tag         = Mockery::mock( WPCF7_FormTag::class );
		$field       = Mockery::mock( WPCF7_FormTag::class );
		$field->type = 'stripe';
		$form_fields = [ $field ];

		$contact_form = Mockery::mock( WPCF7_ContactForm::class );
		$contact_form->shouldReceive( 'prop' )->with( 'sendinblue' )->andReturn( [] )->byDefault();
		$contact_form->shouldReceive( 'scan_form_tags' )->andReturn( $form_fields );

		$submission = Mockery::mock( WPCF7_Submission::class );
		$submission->shouldReceive( 'get_contact_form' )->andReturn( $contact_form );

		FunctionMocker::replace( 'WPCF7_Submission::get_instance', $submission );

		hcaptcha()->settings()->set( 'cf7_status', [ 'form' ] );
		$contact_form->shouldReceive( 'id' )->andReturn( 23 );
		$submission->shouldReceive( 'get_posted_data' )->andReturn( [] );
		$result->shouldReceive( 'invalidate' )->once();
		$subject = new CF7();

		self::assertSame( $result, $subject->verify_hcaptcha( $result, $tag ) );
	}

	/**
	 * Test verify_hcaptcha() without a mode set.
	 */
	public function test_verify_hcaptcha_without_mode_set(): void {
		$result      = Mockery::mock( WPCF7_Validation::class );
		$tag         = Mockery::mock( WPCF7_FormTag::class );
		$field       = Mockery::mock( WPCF7_FormTag::class );
		$field->type = 'some';
		$form_fields = [ $field ];

		$contact_form = Mockery::mock( WPCF7_ContactForm::class );
		$contact_form->shouldReceive( 'prop' )->with( 'sendinblue' )->andReturn( [] )->byDefault();
		$contact_form->shouldReceive( 'scan_form_tags' )->andReturn( $form_fields );

		$submission = Mockery::mock( WPCF7_Submission::class );
		$submission->shouldReceive( 'get_contact_form' )->andReturn( $contact_form );

		FunctionMocker::replace( 'WPCF7_Submission::get_instance', $submission );

		update_option(
			'hcaptcha_settings',
			[
				'cf7_status' => [],
			]
		);

		hcaptcha()->init_hooks();

		$subject = new CF7();

		self::assertSame( $result, $subject->verify_hcaptcha( $result, $tag ) );
	}

	/**
	 * Test verify_hcaptcha() without posted data.
	 */
	public function test_verify_hcaptcha_without_posted_data(): void {
		$data              = [];
		$wpcf7_id          = 23;
		$hcaptcha_site_key = 'some site key';
		$field             = Mockery::mock( WPCF7_FormTag::class );
		$field->type       = 'some';
		$form_fields       = [ $field ];

		$contact_form = Mockery::mock( WPCF7_ContactForm::class );
		$contact_form->shouldReceive( 'prop' )->with( 'sendinblue' )->andReturn( [] )->byDefault();
		$contact_form->shouldReceive( 'id' )->andReturn( $wpcf7_id );
		$contact_form->shouldReceive( 'scan_form_tags' )->andReturn( $form_fields );

		$submission = Mockery::mock( WPCF7_Submission::class );
		$submission->shouldReceive( 'get_contact_form' )->andReturn( $contact_form );
		$submission->shouldReceive( 'get_posted_data' )->andReturn( $data );
		FunctionMocker::replace( 'WPCF7_Submission::get_instance', $submission );

		$result = Mockery::mock( WPCF7_Validation::class );
		$result->shouldReceive( 'invalidate' )->with(
			[
				'type' => 'hcaptcha',
				'name' => 'hcap-cf7',
			],
			'Please complete the hCaptcha.'
		);

		update_option(
			'hcaptcha_settings',
			[
				'site_key'   => $hcaptcha_site_key,
				'cf7_status' => [ 'form', 'embed' ],
			]
		);

		hcaptcha()->init_hooks();

		$tag = Mockery::mock( WPCF7_FormTag::class );

		$this->prepare_verify_request( '', false );
		$this->prepare_widget_id( $wpcf7_id );

		$subject = new CF7();

		self::assertSame( $result, $subject->verify_hcaptcha( $result, $tag ) );
	}

	/**
	 * Test verify_hcaptcha() without a site key.
	 */
	public function test_verify_hcaptcha_without_site_key(): void {
		$data        = [];
		$wpcf7_id    = 23;
		$field       = Mockery::mock( WPCF7_FormTag::class );
		$field->type = 'some';
		$form_fields = [ $field ];

		$contact_form = Mockery::mock( WPCF7_ContactForm::class );
		$contact_form->shouldReceive( 'prop' )->with( 'sendinblue' )->andReturn( [] )->byDefault();
		$contact_form->shouldReceive( 'id' )->andReturn( $wpcf7_id );
		$contact_form->shouldReceive( 'scan_form_tags' )->andReturn( $form_fields );

		$submission = Mockery::mock( WPCF7_Submission::class );
		$submission->shouldReceive( 'get_contact_form' )->andReturn( $contact_form );
		$submission->shouldReceive( 'get_posted_data' )->andReturn( $data );
		FunctionMocker::replace( 'WPCF7_Submission::get_instance', $submission );

		$result = Mockery::mock( WPCF7_Validation::class );
		$result->shouldReceive( 'invalidate' )->with(
			[
				'type' => 'hcaptcha',
				'name' => 'hcap-cf7',
			],
			'Please complete the hCaptcha.'
		);

		$tag = Mockery::mock( WPCF7_FormTag::class );

		update_option(
			'hcaptcha_settings',
			[
				'cf7_status' => [ 'form', 'embed' ],
			]
		);

		hcaptcha()->init_hooks();

		$this->prepare_verify_request( '', false );
		$this->prepare_widget_id( $wpcf7_id );

		$subject = new CF7();

		self::assertSame( $result, $subject->verify_hcaptcha( $result, $tag ) );
	}

	/**
	 * Test verify_hcaptcha() without a response.
	 *
	 * @noinspection PhpVariableIsUsedOnlyInClosureInspection
	 */
	public function test_verify_hcaptcha_without_response(): void {
		$data              = [];
		$wpcf7_id          = 23;
		$hcaptcha_site_key = 'some site key';
		$cf7_text          =
			'<form>' .
			'<input type="submit" value="Send">' .
			$hcaptcha_site_key .
			'</form>';
		$field             = Mockery::mock( WPCF7_FormTag::class );
		$field->type       = 'some';
		$form_fields       = [ $field ];

		$contact_form = Mockery::mock( WPCF7_ContactForm::class );
		$contact_form->shouldReceive( 'prop' )->with( 'sendinblue' )->andReturn( [] )->byDefault();
		$contact_form->shouldReceive( 'id' )->andReturn( $wpcf7_id );
		$contact_form->shouldReceive( 'scan_form_tags' )->andReturn( $form_fields );

		$submission = Mockery::mock( WPCF7_Submission::class );
		$submission->shouldReceive( 'get_contact_form' )->andReturn( $contact_form );
		$submission->shouldReceive( 'get_posted_data' )->andReturn( $data );
		FunctionMocker::replace( 'WPCF7_Submission::get_instance', $submission );

		add_shortcode(
			'contact-form-7',
			static function ( $content ) use ( $wpcf7_id, $cf7_text ) {
				if ( $wpcf7_id === (int) $content['id'] ) {
					return $cf7_text;
				}

				return '';
			}
		);

		update_option(
			'hcaptcha_settings',
			[
				'site_key'   => $hcaptcha_site_key,
				'cf7_status' => [ 'form', 'embed' ],
			]
		);

		hcaptcha()->init_hooks();

		$result = Mockery::mock( WPCF7_Validation::class );
		$tag    = Mockery::mock( WPCF7_FormTag::class );

		$result
			->shouldReceive( 'invalidate' )
			->with(
				[
					'type' => 'hcaptcha',
					'name' => 'hcap-cf7',
				],
				'Please complete the hCaptcha.'
			)
			->once();

		$this->prepare_verify_request( '', false );
		$this->prepare_widget_id( $wpcf7_id );

		$subject = new CF7();

		self::assertSame( $result, $subject->verify_hcaptcha( $result, $tag ) );
	}

	/**
	 * Test verify_hcaptcha() not verified.
	 *
	 * @noinspection PhpVariableIsUsedOnlyInClosureInspection
	 */
	public function test_verify_hcaptcha_not_verified(): void {
		$data              = [ 'h-captcha-response' => 'some response' ];
		$wpcf7_id          = 23;
		$hcaptcha_site_key = 'some site key';
		$cf7_text          =
			'<form>' .
			'<input type="submit" value="Send">' .
			$hcaptcha_site_key .
			'</form>';
		$field             = Mockery::mock( WPCF7_FormTag::class );
		$field->type       = 'some';
		$form_fields       = [ $field ];

		$contact_form = Mockery::mock( WPCF7_ContactForm::class );
		$contact_form->shouldReceive( 'prop' )->with( 'sendinblue' )->andReturn( [] )->byDefault();
		$contact_form->shouldReceive( 'id' )->andReturn( $wpcf7_id );
		$contact_form->shouldReceive( 'scan_form_tags' )->andReturn( $form_fields );

		$submission = Mockery::mock( WPCF7_Submission::class );
		$submission->shouldReceive( 'get_contact_form' )->andReturn( $contact_form );
		$submission->shouldReceive( 'get_posted_data' )->andReturn( $data );
		FunctionMocker::replace( 'WPCF7_Submission::get_instance', $submission );

		add_shortcode(
			'contact-form-7',
			static function ( $content ) use ( $wpcf7_id, $cf7_text ) {
				if ( $wpcf7_id === (int) $content['id'] ) {
					return $cf7_text;
				}

				return '';
			}
		);

		update_option(
			'hcaptcha_settings',
			[
				'site_key'   => $hcaptcha_site_key,
				'cf7_status' => [ 'form', 'embed' ],
			]
		);

		hcaptcha()->init_hooks();

		$this->prepare_verify_request( $data['h-captcha-response'], false );
		$this->prepare_widget_id( $wpcf7_id );

		$result = Mockery::mock( WPCF7_Validation::class );
		$tag    = Mockery::mock( WPCF7_FormTag::class );

		$result
			->shouldReceive( 'invalidate' )
			->with(
				[
					'type' => 'hcaptcha',
					'name' => 'hcap-cf7',
				],
				'The hCaptcha is invalid.'
			)
			->once();

		$subject = new CF7();

		self::assertSame( $result, $subject->verify_hcaptcha( $result, $tag ) );
	}

	/**
	 * CF7 Apps verifies the response in its forms, while our sender restrictions still apply.
	 *
	 * @param array  $modes      CF7 modes.
	 * @param bool   $denylisted Whether the sender's IP is denylisted.
	 * @param string $email      Sender's email.
	 * @param array  $expected   Expected errors by field name.
	 *
	 * @dataProvider dp_test_verify_hcaptcha_in_cf7_apps_form
	 */
	public function test_verify_hcaptcha_in_cf7_apps_form( array $modes, bool $denylisted, string $email, array $expected ): void {
		hcaptcha()->settings()->set( 'cf7_status', $modes );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		set_transient( 'hcaptcha_disposable_email_blocklist', [ 'disposable.test' => true ] );

		if ( $denylisted ) {
			add_filter( 'hcap_blacklist_ip', '__return_true' );
		}

		add_filter(
			'pre_http_request',
			static function () {
				self::fail( 'The single-use response must be redeemed by CF7 Apps only.' );
			}
		);

		self::assertSame( $expected, $this->verify_with_cf7_apps( true, true, $email ) );
	}

	/**
	 * Data provider for test_verify_hcaptcha_in_cf7_apps_form().
	 *
	 * @return array
	 */
	public function dp_test_verify_hcaptcha_in_cf7_apps_form(): array {
		$permanent  = 'person@example.com';
		$disposable = 'person@disposable.test';

		return [
			'allowed sender'         => [ [ 'form' ], false, $permanent, [] ],
			'denylisted sender'      => [ [ 'form' ], true, $permanent, [ 'cf7apps-hcaptcha' => 'The hCaptcha is invalid.' ] ],
			'disposable email'       => [ [ 'form' ], false, $disposable, [ 'cf7apps-hcaptcha' => 'Please use a permanent email address.' ] ],
			'embed mode, other form' => [ [ 'embed' ], true, $disposable, [] ],
			'no mode selected'       => [ [], true, $disposable, [] ],
		];
	}

	/**
	 * A form is fully verified by us unless the enabled CF7 Apps owns its hCaptcha tag.
	 *
	 * @param bool $enabled Whether CF7 Apps verifies its tag.
	 * @param bool $has_tag Whether the form has the CF7 Apps tag.
	 *
	 * @dataProvider dp_test_verify_hcaptcha_when_cf7_apps_does_not_verify
	 */
	public function test_verify_hcaptcha_when_cf7_apps_does_not_verify( bool $enabled, bool $has_tag ): void {
		$this->prepare_verify_request( 'some response', false );
		$this->prepare_widget_id( 23 );
		hcaptcha()->settings()->set( 'cf7_status', [ 'form' ] );

		self::assertSame(
			[ 'hcap-cf7' => 'The hCaptcha is invalid.' ],
			$this->verify_with_cf7_apps( $enabled, $has_tag, 'person@example.com' )
		);
	}

	/**
	 * Data provider for test_verify_hcaptcha_when_cf7_apps_does_not_verify().
	 *
	 * @return array
	 */
	public function dp_test_verify_hcaptcha_when_cf7_apps_does_not_verify(): array {
		return [
			'app is disabled'               => [ false, true ],
			'form without the CF7 Apps tag' => [ true, false ],
		];
	}

	/**
	 * Verify a submission while CF7 Apps is active.
	 *
	 * @param bool   $enabled Whether CF7 Apps verifies its tag.
	 * @param bool   $has_tag Whether the form has the CF7 Apps tag.
	 * @param string $email   Submitted email.
	 *
	 * @return array Errors by field name.
	 */
	private function verify_with_cf7_apps( bool $enabled, bool $has_tag, string $email ): array {
		$template = '[email* your-email]';
		$tags     = [
			new WPCF7_FormTag(
				[
					'type'     => 'email*',
					'basetype' => 'email',
					'name'     => 'your-email',
				]
			),
		];

		if ( $has_tag ) {
			$template .= '[' . CF7Apps::TAG . ' hcaptcha-1]';
			$tags[]    = new WPCF7_FormTag(
				[
					'type'     => CF7Apps::TAG,
					'basetype' => CF7Apps::TAG,
					'name'     => 'hcaptcha-1',
				]
			);
		}

		$contact_form = Mockery::mock( WPCF7_ContactForm::class );
		$contact_form->shouldReceive( 'prop' )->with( 'sendinblue' )->andReturn( [] )->byDefault();
		$contact_form->shouldReceive( 'id' )->andReturn( 23 );
		$contact_form->shouldReceive( 'prop' )->with( 'form' )->andReturn( $template );
		$contact_form->shouldReceive( 'scan_form_tags' )->andReturn( $tags );

		$submission = Mockery::mock( WPCF7_Submission::class );
		$submission->shouldReceive( 'get_contact_form' )->andReturn( $contact_form );
		$submission->shouldReceive( 'get_posted_data' )->andReturn( [ 'your-email' => $email ] );
		FunctionMocker::replace( 'WPCF7_Submission::get_instance', $submission );

		$cf7_apps = Mockery::mock( CF7Apps::class );
		$cf7_apps->shouldReceive( 'is_enabled' )->andReturn( $enabled );

		$loaded_classes = $this->get_protected_property( hcaptcha(), 'loaded_classes' );
		$this->set_protected_property( hcaptcha(), 'loaded_classes', [ CF7Apps::class => $cf7_apps ] + $loaded_classes );

		try {
			$result = ( new CF7() )->verify_hcaptcha( new WPCF7_Validation(), $tags );
		} finally {
			$this->set_protected_property( hcaptcha(), 'loaded_classes', $loaded_classes );
		}

		return wp_list_pluck( $result->get_invalid_fields(), 'reason' );
	}

	/**
	 * Test verify_hcaptcha() when widget id is bad.
	 *
	 * @noinspection PhpVariableIsUsedOnlyInClosureInspection
	 */
	public function test_verify_hcaptcha_bad_widget_id(): void {
		$data              = [ 'h-captcha-response' => 'some response' ];
		$wpcf7_id          = 23;
		$hcaptcha_site_key = 'some site key';
		$field             = Mockery::mock( WPCF7_FormTag::class );
		$field->type       = 'some';
		$form_fields       = [ $field ];

		$contact_form = Mockery::mock( WPCF7_ContactForm::class );
		$contact_form->shouldReceive( 'prop' )->with( 'sendinblue' )->andReturn( [] )->byDefault();
		$contact_form->shouldReceive( 'id' )->andReturn( $wpcf7_id );
		$contact_form->shouldReceive( 'scan_form_tags' )->andReturn( $form_fields );

		$submission = Mockery::mock( WPCF7_Submission::class );
		$submission->shouldReceive( 'get_contact_form' )->andReturn( $contact_form );
		$submission->shouldReceive( 'get_posted_data' )->andReturn( $data );
		FunctionMocker::replace( 'WPCF7_Submission::get_instance', $submission );

		update_option(
			'hcaptcha_settings',
			[
				'site_key'   => $hcaptcha_site_key,
				'cf7_status' => [ 'form', 'embed' ],
			]
		);

		hcaptcha()->init_hooks();

		$this->prepare_verify_request( $data['h-captcha-response'] );
		$this->prepare_widget_id(
			$wpcf7_id,
			[
				'source'  => [ 'WordPress' ],
				'form_id' => $wpcf7_id,
			]
		);

		$result = Mockery::mock( WPCF7_Validation::class );
		$tag    = Mockery::mock( WPCF7_FormTag::class );

		$result
			->shouldReceive( 'invalidate' )
			->with(
				[
					'type' => 'hcaptcha',
					'name' => 'hcap-cf7',
				],
				'Bad hCaptcha signature!'
			)
			->once();

		$subject = new CF7();

		self::assertSame( $result, $subject->verify_hcaptcha( $result, $tag ) );
	}


	/**
	 * Test has_field().
	 *
	 * @return void
	 */
	public function test_has_field(): void {
		$submission   = Mockery::mock( WPCF7_Submission::class );
		$contact_form = Mockery::mock( WPCF7_ContactForm::class );
		$contact_form->shouldReceive( 'prop' )->with( 'sendinblue' )->andReturn( [] )->byDefault();
		$field       = Mockery::mock( WPCF7_FormTag::class );
		$field_type  = 'hcaptcha';
		$field->type = $field_type;
		$form_fields = [];
		$template    = 'some cf7 html [cf7-hcaptcha] more html';

		$submission->shouldReceive( 'get_contact_form' )->andReturn( $contact_form );
		$contact_form->shouldReceive( 'scan_form_tags' )->andReturnUsing(
			static function () use ( &$form_fields ) {
				return $form_fields;
			}
		);
		$contact_form->shouldReceive( 'prop' )->with( 'form' )->andReturnUsing(
			static function () use ( &$template ) {
				return $template;
			}
		);

		$subject = Mockery::mock( CF7::class )->makePartial();

		$subject->shouldAllowMockingProtectedMethods();

		// Field type is hcaptcha, has shortcode.
		self::assertTrue( $subject->has_field( $submission, $field_type ) );

		$form_fields = [ $field ];
		$template    = 'some cf7 html';

		// Field type is hcaptcha, no shortcode.
		self::assertTrue( $subject->has_field( $submission, $field_type ) );

		$field->type = 'some';

		// Some field type.
		self::assertFalse( $subject->has_field( $submission, $field_type ) );
	}

	/**
	 * A standalone WPB popup includes no Contact Form 7 markup until opened.
	 */
	public function test_wpcf7_shortcode_popup(): void {
		$subject               = new CF7();
		$output                = '<button>Open</button>';
		hcaptcha()->form_shown = false;
		self::assertSame( $output, $subject->wpcf7_shortcode( $output, 'wpb-pcf-button', [ 'id' => 13 ], [] ) );
		self::assertTrue( hcaptcha()->form_shown );
		$subject->enqueue_scripts();
		self::assertTrue( wp_script_is( CF7::HANDLE, 'registered' ) );
	}

	/**
	 * Test hcap_cf7_enqueue_scripts().
	 */
	public function test_hcap_cf7_enqueue_scripts(): void {
		$hcaptcha_size = 'normal';

		$subject = new CF7();

		$subject->enqueue_scripts();

		self::assertFalse( wp_script_is( CF7::HANDLE ) );

		ob_start();
		do_action( 'wp_print_footer_scripts' );
		ob_end_clean();

		self::assertFalse( wp_script_is( CF7::HANDLE ) );

		update_option( 'hcaptcha_settings', [ 'size' => $hcaptcha_size ] );

		hcaptcha()->init_hooks();

		do_shortcode( '[cf7-hcaptcha]' );

		ob_start();
		do_action( 'wp_print_footer_scripts' );
		ob_end_clean();

		self::assertTrue( wp_script_is( CF7::HANDLE ) );
	}

	/**
	 * Test print_inline_styles().
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	public function test_print_inline_styles(): void {
		FunctionMocker::replace(
			'defined',
			static function ( $constant_name ) {
				return 'SCRIPT_DEBUG' === $constant_name;
			}
		);

		FunctionMocker::replace(
			'constant',
			static function ( $name ) {
				return 'SCRIPT_DEBUG' === $name;
			}
		);

		$expected = <<<'CSS'
	span[data-name="hcap-cf7"] .h-captcha {
		margin-bottom: 0;
	}

	span[data-name="hcap-cf7"] ~ input[type="submit"],
	span[data-name="hcap-cf7"] ~ button[type="submit"] {
		margin-top: 2rem;
	}
CSS;
		$expected = "<style>\n$expected\n</style>\n";

		$subject = new CF7();

		ob_start();

		$subject->print_inline_styles();

		self::assertSame( $expected, ob_get_clean() );
	}

	/**
	 * CF7 generates a separate class option for each class entered in the builder.
	 */
	public function test_multiple_embed_classes(): void {
		update_option( 'hcaptcha_settings', [ 'cf7_status' => [ 'embed' ] ] );
		hcaptcha()->init_hooks();
		new CF7();
		$html = do_shortcode( '[cf7-hcaptcha widget id:my-widget class:badge class:spaced]' );

		self::assertStringContainsString( 'id="my-widget"', $html );
		self::assertStringContainsString( 'h-captcha badge spaced"', $html );
	}

	/**
	 * Rendered values retain their own tags without adding attributes.
	 *
	 * @return void
	 */
	public function test_rendered_own_tags_are_not_rewritten(): void {
		update_option( 'hcaptcha_settings', [ 'cf7_status' => [ 'embed' ] ] );
		hcaptcha()->init_hooks();
		$subject = new CF7();
		$output  = '<form><input value="[[[cf7-hcaptcha]]] autofocus onfocus=alert(1) x">' .
			'<textarea>[cf7-hcaptcha form_id=177 class:visitor]</textarea></form>';

		self::assertSame( $output, $subject->wpcf7_shortcode( $output, 'contact-form-7', [ 'id' => 177 ], [] ) );
	}

	/**
	 * Prepare widget id.
	 *
	 * @param int   $form_id Form id.
	 * @param array $id      The hCaptcha widget id.
	 */
	private function prepare_widget_id( int $form_id, array $id = [] ): void {
		$id = $id ?: [
			'source'  => [ 'contact-form-7/wp-contact-form-7.php' ],
			'form_id' => $form_id,
		];

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value( $id );
	}
	/**
	 * Apply email policy to all native email tags despite custom names and collisions.
	 *
	 * @param bool $blocked Whether the trusted email is disposable.
	 * @dataProvider dp_sec063_email_policy
	 */
	public function test_sec063_typed_email_policy( bool $blocked ): void {
		$this->prepare_verify_request( 'sec063-challenge' );
		$this->prepare_widget_id( 23 );
		hcaptcha()->settings()->set( 'disposable_email', [ 'on' ] );
		set_transient( 'hcaptcha_disposable_email_blocklist', [ 'sec063-disposable.test' => true ] );
		$form = Mockery::mock( WPCF7_ContactForm::class );
		$form->shouldReceive( 'prop' )->with( 'sendinblue' )->andReturn( [] )->byDefault();
		$form->shouldReceive( 'id' )->andReturn( 23 );
		$form->shouldReceive( 'scan_form_tags' )->andReturn(
			[
				new WPCF7_FormTag(
					[
						'type'     => 'email',
						'basetype' => 'email',
						'name'     => 'billing_email',
					]
				),
				new WPCF7_FormTag(
					[
						'type'     => 'email',
						'basetype' => 'email',
						'name'     => 'contact_address',
					]
				),
				new WPCF7_FormTag(
					[
						'type'     => 'text',
						'basetype' => 'text',
						'name'     => 'email',
					]
				),
				new WPCF7_FormTag(
					[
						'type'     => 'text',
						'basetype' => 'text',
						'name'     => 'password',
					]
				),
			]
		);
		$submission = Mockery::mock( WPCF7_Submission::class );
		$submission->shouldReceive( 'get_contact_form' )->andReturn( $form );
		$submission->shouldReceive( 'get_posted_data' )->andReturn(
			[
				'billing_email'   => [ 'primary@example.com', [ $blocked ? 'person@sec063-disposable.test' : 'person@example.com' ] ],
				'contact_address' => 'reader@example.com',
				'email'           => 'spoof@sec063-disposable.test',
				'password'        => 'private-password',
			]
		);
		$subject = new CF7();
		$entry   = $this->set_method_accessibility( $subject, 'get_entry' )->invoke( $subject, $submission );

		self::assertArrayNotHasKey( 'password', $entry['data'] );
		self::assertTrue( hcaptcha()->settings()->is_on( 'disposable_email' ) );
		self::assertSame( $blocked ? 'Please use a permanent email address.' : null, API::verify_request( null, $entry ) );
	}
	/**
	 * Exercise both policy rejection and permanent address acceptance.
	 *
	 * @return array
	 */
	public function dp_sec063_email_policy(): array {
		return [
			'disposable' => [ true ],
			'permanent'  => [ false ],
		];
	}
}
