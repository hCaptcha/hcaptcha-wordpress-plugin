<?php
/**
 * TemplateSecurityTest class file.
 *
 * @package HCaptcha\Tests
 */

namespace HCaptcha\Tests\Integration\CF7;

use DOMDocument;
use DOMXPath;
use HCaptcha\CF7\Admin;
use HCaptcha\CF7\CF7;
use HCaptcha\CF7\ReallySimpleCaptcha;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\NativeCaptcha\ContactForm7Addon;
use HCaptcha\Settings\General;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use ReflectionProperty;
use WPCF7_ContactForm;
use WPCF7_Submission;

/**
 * Keep trusted template tags separate from values submitted by visitors.
 *
 * @group cf7
 * @group cf7-template-security
 */
class TemplateSecurityTest extends HCaptchaPluginWPTestCase {

	/**
	 * Native plugins used by the rendering pipeline.
	 *
	 * @var string[]
	 */
	protected static $plugin = [
		'contact-form-7/wp-contact-form-7.php',
		'really-simple-captcha/really-simple-captcha.php',
	];

	/**
	 * Replay native registration after configuring replacement.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [ 'plugins_loaded', 'init' ];

	/**
	 * Restore the native field modules when another fixture already loaded CF7.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		require_once WPCF7_PLUGIN_DIR . '/modules/text.php';
		require_once WPCF7_PLUGIN_DIR . '/modules/textarea.php';
		require_once WPCF7_PLUGIN_DIR . '/modules/submit.php';
		wpcf7_add_form_tag_text();
		wpcf7_add_form_tag_textarea();
		wpcf7_add_form_tag_submit();
		add_action( 'wpcf7_swv_create_schema', 'wpcf7_swv_add_text_rules', 10, 2 );
		add_action( 'wpcf7_swv_create_schema', 'wpcf7_swv_add_textarea_rules', 10, 2 );
	}

	/**
	 * Configure integration hooks before CF7 registers its form tags.
	 *
	 * @return void
	 */
	protected function before_load_test_plugins(): void {
		update_option(
			'hcaptcha_settings',
			[
				'site_key'   => General::MODE_TEST_PUBLISHER_SITE_KEY,
				'cf7_status' => [ 'embed', 'replace_rsc' ],
			]
		);
		hcaptcha()->init_hooks();
		new ReallySimpleCaptcha();
		new CF7();
	}

	/**
	 * A failed native submission must refill fields without interpreting tags.
	 *
	 * @param string $name     Submitted name.
	 * @param string $message  Submitted message.
	 * @param bool   $embedded Whether the author saved an hCaptcha tag.
	 *
	 * @dataProvider dp_submitted_tags
	 *
	 * @return void
	 */
	public function test_submitted_tags_remain_literal( string $name, string $message, bool $embedded ): void {
		$template = '[text* your-name][email* your-email][textarea your-message]' .
			( $embedded ? '[cf7-hcaptcha]' : '' ) . '[submit "Send"]';
		$form     = $this->create_form( $template );
		$name     = str_replace( '{form_id}', (string) $form->id(), $name );
		$message  = str_replace( '{form_id}', (string) $form->id(), $message );
		$calls    = 0;

		add_shortcode(
			'hcap-template-probe',
			static function () use ( &$calls ): string {
				++$calls;

				return 'UNEXPECTED-SHORTCODE-EXECUTION';
			}
		);

		try {
			$html = $this->render_failed_submission( $form, $name, $message );
		} finally {
			remove_shortcode( 'hcap-template-probe' );
		}

		$xpath = $this->get_xpath( $html );

		self::assertSame( 0, $calls );
		self::assertSame( $name, $xpath->evaluate( 'string(//input[@name="your-name"]/@value)' ) );
		self::assertSame( $message, $xpath->evaluate( 'string(//textarea[@name="your-message"])' ) );
		self::assertSame( 0, $xpath->query( '//*[@onfocus or @autofocus]' )->length );
		self::assertSame( $embedded ? 1 : 0, $xpath->query( '//*[@data-name="hcap-cf7"]' )->length );
		self::assertStringNotContainsString( 'UNEXPECTED-SHORTCODE-EXECUTION', $html );
		self::assertStringContainsString( 'data-status="invalid"', $html );
		self::assertSame( $template, $form->prop( 'form' ) );
	}

	/**
	 * Exercise both parser bypasses and exact copies of trusted tags.
	 *
	 * @return array
	 */
	public function dp_submitted_tags(): array {
		$values = [
			'comma-input'       => [ '[cf7-hcaptcha, form_id={form_id} ][hcap-template-probe][/cf7-hcaptcha]', '' ],
			'comma-fields'      => [ '[cf7-hcaptcha, form_id={form_id} ]', '[hcap-template-probe][/cf7-hcaptcha]' ],
			'comma-textarea'    => [ 'Visitor', '[cf7-hcaptcha, form_id={form_id} ][hcap-template-probe][/cf7-hcaptcha]' ],
			'ordinary-wrapper'  => [ '[cf7-hcaptcha form_id={form_id} ][hcap-template-probe][/cf7-hcaptcha]', '' ],
			'escaped-own-tag'   => [ '[[[cf7-hcaptcha]]] autofocus onfocus=alert(1) x', '' ],
			'own-tag-input'     => [ '[cf7-hcaptcha]', '' ],
			'own-tag-textarea'  => [ 'Visitor', '[cf7-hcaptcha]' ],
			'rsc-tags-in-value' => [ '[captchac captcha-1]', '[captchar captcha-1]' ],
		];
		$cases  = [];

		foreach ( $values as $label => $value ) {
			$cases[ $label . '-without-saved-tag' ] = [ $value[0], $value[1], false ];
			$cases[ $label . '-with-saved-tag' ]    = [ $value[0], $value[1], true ];
		}

		return $cases;
	}

	/**
	 * Each occurrence renders its own widget and retains the author options.
	 *
	 * @return void
	 */
	public function test_saved_tags_render_independently_on_repeated_renders(): void {
		$template = '[text your-name][cf7-hcaptcha class:first theme=dark]' .
			'[cf7-hcaptcha class:second][cf7-hcaptcha class:first theme=dark][submit "Send"]';
		$form     = $this->create_form( $template );

		for ( $render = 0; $render < 2; ++$render ) {
			$xpath   = $this->get_xpath( $this->render_form( $form ) );
			$widgets = $xpath->query( '//*[contains(concat(" ", normalize-space(@class), " "), " h-captcha ")]' );
			$ids     = [];

			self::assertSame( 3, $widgets->length );
			self::assertSame( 1, $xpath->query( '//input[@name="your-name"]' )->length );

			foreach ( $widgets as $widget ) {
				$ids[] = $widget->getAttribute( 'id' );
			}

			self::assertNotContains( '', $ids );
			self::assertCount( 3, array_unique( $ids ) );
			self::assertSame( 2, $xpath->query( '//*[@data-theme="dark" and contains(concat(" ", @class, " "), " first ")]' )->length );
			self::assertSame( 1, $xpath->query( '//*[contains(concat(" ", @class, " "), " second ")]' )->length );
			$bindings = $xpath->query( '//input[@name="hcaptcha-widget-id"]' );
			self::assertSame( 3, $bindings->length );

			foreach ( $bindings as $binding ) {
				self::assertSame(
					HCaptcha::widget_id_value(
						[
							'source'  => [ 'contact-form-7/wp-contact-form-7.php' ],
							'form_id' => $form->id(),
						]
					),
					$binding->getAttribute( 'value' )
				);
			}

			self::assertSame( $template, $form->prop( 'form' ) );
		}
	}

	/**
	 * Named shortcode attributes retain their widget presentation meaning.
	 *
	 * @return void
	 */
	public function test_saved_named_widget_attributes_are_preserved(): void {
		$template = '[text your-name][cf7-hcaptcha id="badge" class="wide" theme="dark"][submit "Send"]';
		$form     = $this->create_form( $template );
		$xpath    = $this->get_xpath( $this->render_form( $form ) );

		self::assertSame( 1, $xpath->query( '//*[@id="badge" and @data-theme="dark" and contains(concat(" ", @class, " "), " wide ")]' )->length );
		self::assertSame( 1, $xpath->query( '//*[@data-name="hcap-cf7"]' )->length );
		self::assertSame( $template, $form->prop( 'form' ) );
	}


	/**
	 * Unsaved preview templates do not depend on a database copy.
	 *
	 * @return void
	 */
	public function test_unsaved_template_renders_and_is_restored(): void {
		$template = '[text your-name][cf7-hcaptcha class:preview][submit "Send"]';
		$subject  = new Admin();
		$method   = $this->set_method_accessibility( $subject, 'new_form' );
		$xpath    = $this->get_xpath( $method->invoke( $subject, $template ) );
		$form     = WPCF7_ContactForm::get_current();

		self::assertSame( 0, (int) $form->id() );
		self::assertSame( 1, $xpath->query( '//*[@data-name="hcap-cf7"]' )->length );
		self::assertSame( 1, $xpath->query( '//*[contains(concat(" ", @class, " "), " preview ")]' )->length );
		self::assertSame( $template, $form->prop( 'form' ) );
	}

	/**
	 * Replacement applies to real RSC tags and preserves escaped examples.
	 *
	 * @return void
	 */
	public function test_rsc_replacement_preserves_escaped_template_tags(): void {
		$template = '[text your-name][captchac captcha-1][captchar captcha-1]' .
			'<p class="rsc-example">[[captchac example]][[captchar example]]</p>[submit "Send"]';
		$form     = $this->create_form( $template );
		$html     = $this->render_form( $form );
		$xpath    = $this->get_xpath( $html );

		self::assertSame( 1, $xpath->query( '//*[@data-name="hcap-cf7"]' )->length );
		self::assertSame( '[captchac example][captchar example]', trim( $xpath->evaluate( 'string(//p[@class="rsc-example"])' ) ) );
		self::assertSame( $template, $form->prop( 'form' ) );
	}

	/**
	 * Tags inside native field attributes are data rather than widget positions.
	 *
	 * @return void
	 */
	public function test_tag_inside_a_native_quoted_default_does_not_render(): void {
		$template = '[text default-name "[cf7-hcaptcha] autofocus onfocus=alert(1)"][submit "Send"]';
		$form     = $this->create_form( $template );
		$html     = $this->render_form( $form );
		$xpath    = $this->get_xpath( $html );

		// CF7 may reject this bracket-containing default; hCaptcha must preserve its native interpretation.
		self::assertSame( 0, $xpath->query( '//*[@data-name="hcap-cf7"]' )->length );
		self::assertSame( 0, $xpath->query( '//*[@onfocus or @autofocus]' )->length );
		self::assertStringContainsString( 'autofocus onfocus=alert(1)', $html );
		self::assertSame( $template, $form->prop( 'form' ) );
	}

	/**
	 * A valid encoded native default keeps the complete value in its field.
	 *
	 * @return void
	 */
	public function test_encoded_tag_inside_a_native_default_remains_a_value(): void {
		$template = '[text default-name "&#91;cf7-hcaptcha&#93; autofocus onfocus=alert(1)"][submit "Send"]';
		$form     = $this->create_form( $template );
		$xpath    = $this->get_xpath( $this->render_form( $form ) );

		self::assertSame( '[cf7-hcaptcha] autofocus onfocus=alert(1)', $xpath->evaluate( 'string(//input[@name="default-name"]/@value)' ) );
		self::assertSame( 0, $xpath->query( '//*[@data-name="hcap-cf7"]' )->length );
		self::assertSame( 0, $xpath->query( '//*[@onfocus or @autofocus]' )->length );
		self::assertSame( $template, $form->prop( 'form' ) );
	}

	/**
	 * The form and its widget survive templates that CF7 accepts despite their mistakes.
	 *
	 * @param string $template Author template.
	 *
	 * @dataProvider dp_template_with_mistakes
	 *
	 * @return void
	 */
	public function test_template_with_mistakes( string $template ): void {
		$form = WPCF7_ContactForm::get_template( [ 'locale' => 'en_US' ] );
		$form->set_properties( [ 'form' => $template ] );

		$html = $this->render_form( $form );

		self::assertStringContainsString( 'name="your-name"', $html );
		self::assertSame( 1, substr_count( $html, 'data-name="hcap-cf7"' ) );
		self::assertStringContainsString( 'type="submit"', $html );
		self::assertSame( $template, $form->prop( 'form' ) );
	}

	/**
	 * Data provider for test_template_with_mistakes().
	 *
	 * @return array
	 */
	public function dp_template_with_mistakes(): array {
		return [
			'html-in-a-value'  => [ '[text your-name][textarea your-message placeholder "Please describe in detail <your project>"][cf7-hcaptcha][submit "Send"]' ],
			'no-closing-quote' => [ '[text your-name][textarea your-message placeholder "Please describe your project][cf7-hcaptcha][submit "Send"]' ],
			'apostrophes'      => [ "[text your-name][textarea your-message Don't be shy][cf7-hcaptcha][submit Let's go]" ],
			'words-in-bracket' => [ 'Your name [or nickname [text your-name][cf7-hcaptcha][submit "Send"]' ],
			'broken-utf-8'     => [ "Pr\xE9nom [text your-name][cf7-hcaptcha][submit \"Send\"]" ],
		];
	}

	/**
	 * HTML attributes, comments and text containers are never widget positions.
	 *
	 * @return void
	 */
	public function test_tag_lookalikes_in_html_contexts_remain_literal(): void {
		$template = '<div data-example="[cf7-hcaptcha]">Example</div>' .
			'<!-- [cf7-hcaptcha] -->' .
			'<textarea name="literal">[cf7-hcaptcha]</textarea>' .
			'<script type="application/json">"[cf7-hcaptcha]"</script>' .
			'<style>/* [cf7-hcaptcha] */</style>' .
			'[cf7-hcaptcha][submit "Send"]';
		$form     = $this->create_form( $template );
		$html     = $this->render_form( $form );
		$xpath    = $this->get_xpath( $html );

		self::assertSame( 1, $xpath->query( '//*[@data-name="hcap-cf7"]' )->length );
		self::assertSame( '[cf7-hcaptcha]', $xpath->evaluate( 'string(//div/@data-example)' ) );
		self::assertSame( '[cf7-hcaptcha]', $xpath->evaluate( 'string(//textarea[@name="literal"])' ) );
		self::assertSame( '"[cf7-hcaptcha]"', $xpath->evaluate( 'string(//script)' ) );
		self::assertStringContainsString( '<!-- [cf7-hcaptcha] -->', $html );
		self::assertStringContainsString( '/* [cf7-hcaptcha] */', $html );
		self::assertSame( $template, $form->prop( 'form' ) );
	}

	/**
	 * Native field callbacks retain the original per-form CAPTCHA ownership.
	 *
	 * @param string $fragment  Author template fragment.
	 * @param bool   $embedded  Whether the fragment contains a real hCaptcha tag.
	 * @param bool   $duplicate Whether a second integration instance is registered.
	 *
	 * @dataProvider dp_competing_captcha_ownership
	 *
	 * @return void
	 */
	public function test_competing_captcha_reads_the_original_template_during_render( string $fragment, bool $embedded, bool $duplicate ): void {
		if ( $duplicate ) {
			new CF7();
		}

		$subject  = new ContactForm7Addon();
		$method   = $this->set_method_accessibility( $subject, 'has_embedded_hcaptcha' );
		$observed = [];
		wpcf7_add_form_tag(
			'hcap_template_owner_probe',
			static function () use ( $subject, $method, &$observed ): string {
				$observed[] = $method->invoke( $subject, WPCF7_ContactForm::get_current() );

				return '<span class="owner-probe"></span>';
			}
		);
		$template = '[text your-name][hcap_template_owner_probe]' . $fragment . '[submit "Send"]';
		$form     = $this->create_form( $template );

		try {
			$xpath = $this->get_xpath( $this->render_form( $form ) );
		} finally {
			wpcf7_remove_form_tag( 'hcap_template_owner_probe' );
		}

		self::assertSame( [ $embedded ], $observed );
		self::assertSame( 1, $xpath->query( '//*[@class="owner-probe"]' )->length );
		self::assertSame( $embedded ? 1 : 0, $xpath->query( '//*[@data-name="hcap-cf7"]' )->length );
		self::assertSame( $template, $form->prop( 'form' ) );
	}

	/**
	 * Both ownership decisions must survive the temporary template markers.
	 *
	 * @return array
	 */
	public function dp_competing_captcha_ownership(): array {
		return [
			'embedded-hcaptcha'           => [ '[cf7-hcaptcha]', true, false ],
			'ordinary-form'               => [ '', false, false ],
			'embedded-duplicate-instance' => [ '[cf7-hcaptcha]', true, true ],
			'ordinary-duplicate-instance' => [ '', false, true ],
			'escaped-example'             => [ '[[cf7-hcaptcha]]', false, false ],
			'attribute-example'           => [ '<span data-example="[cf7-hcaptcha]"></span>', false, false ],
		];
	}

	/**
	 * A nested render of the same form must not consume the outer render tags.
	 *
	 * @return void
	 */
	public function test_nested_render_of_the_same_instance_restores_its_template(): void {
		$template = '[text your-name][cf7-hcaptcha][cf7-hcaptcha][submit "Send"]';
		$form     = $this->create_form( $template );
		$nested   = '';
		$active   = false;
		$callback = function ( $fields ) use ( $form, &$nested, &$active ) {
			if ( ! $active && WPCF7_ContactForm::get_current() === $form ) {
				$active = true;
				$nested = $this->render_form( $form );
			}

			return $fields;
		};
		add_filter( 'wpcf7_form_hidden_fields', $callback, 30 );

		try {
			$outer = $this->render_form( $form );
		} finally {
			remove_filter( 'wpcf7_form_hidden_fields', $callback, 30 );
		}

		self::assertSame( 2, $this->get_xpath( $outer )->query( '//*[@data-name="hcap-cf7"]' )->length );
		self::assertSame( 2, $this->get_xpath( $nested )->query( '//*[@data-name="hcap-cf7"]' )->length );
		self::assertSame( $template, $form->prop( 'form' ) );
	}

	/**
	 * A different form without markers must retain its own rendering context.
	 *
	 * @return void
	 */
	public function test_nested_form_without_tags_does_not_consume_outer_tags(): void {
		$inner_template = '[text inner-name][submit "Inner"]';
		$outer_template = '[text outer-name][cf7-hcaptcha][cf7-hcaptcha][submit "Outer"]';
		$inner          = $this->create_form( $inner_template );
		$outer          = $this->create_form( $outer_template );
		$inner_html     = '';
		$active         = false;
		$callback       = function ( $fields ) use ( $outer, $inner, &$inner_html, &$active ) {
			if ( ! $active && WPCF7_ContactForm::get_current() === $outer ) {
				$active     = true;
				$inner_html = $this->render_form( $inner );
			}

			return $fields;
		};
		add_filter( 'wpcf7_form_hidden_fields', $callback, 30 );

		try {
			$outer_html = $this->render_form( $outer );
		} finally {
			remove_filter( 'wpcf7_form_hidden_fields', $callback, 30 );
		}

		self::assertSame( 2, $this->get_xpath( $outer_html )->query( '//*[@data-name="hcap-cf7"]' )->length );
		self::assertSame( 0, $this->get_xpath( $inner_html )->query( '//*[@data-name="hcap-cf7"]' )->length );
		self::assertSame( $outer_template, $outer->prop( 'form' ) );
		self::assertSame( $inner_template, $inner->prop( 'form' ) );
	}

	/**
	 * Create a native form with a controlled author template.
	 *
	 * @param string $template Author template.
	 *
	 * @return WPCF7_ContactForm
	 */
	private function create_form( string $template ): WPCF7_ContactForm {
		$form                 = WPCF7_ContactForm::get_template( [ 'locale' => 'en_US' ] );
		$properties           = $form->get_properties();
		$properties['form']   = $template;
		$properties['mail']   = [];
		$properties['mail_2'] = [];
		$form->set_properties( $properties );

		self::assertGreaterThan( 0, $form->save() );

		return $form;
	}

	/**
	 * Run the native template and outer WordPress shortcode filters.
	 *
	 * @param WPCF7_ContactForm $form Native form.
	 *
	 * @return string
	 */
	private function render_form( WPCF7_ContactForm $form ): string {
		WPCF7_ContactForm::get_instance( $form );

		return apply_filters( 'do_shortcode_tag', $form->form_html(), 'contact-form-7', [ 'id' => $form->id() ], [] );
	}

	/**
	 * Submit without the required e-mail and render the corresponding refill.
	 *
	 * @param WPCF7_ContactForm $form    Native form.
	 * @param string            $name    Submitted name.
	 * @param string            $message Submitted message.
	 *
	 * @return string
	 */
	private function render_failed_submission( WPCF7_ContactForm $form, string $name, string $message ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Preserve the request around a synthetic submission.
		$original_post = $_POST;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preserve the request around a synthetic submission.
		$original_request = $_REQUEST;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Preserve the original value without changing it.
		$original_method = $_SERVER['REQUEST_METHOD'] ?? null;
		$submission      = new ReflectionProperty( WPCF7_Submission::class, 'instance' );
		$submission->setAccessible( true );
		$submission->setValue( null, null );
		$this->render_form( $form );
		$_POST = [
			'_wpcf7'                => (string) $form->id(),
			'_wpcf7_unit_tag'       => $form->unit_tag(),
			'_wpcf7_locale'         => 'en_US',
			'_wpcf7_container_post' => '0',
			'your-name'             => $name,
			'your-message'          => $message,
		];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The request is generated by this test.
		$_REQUEST                  = $_POST;
		$_SERVER['REQUEST_METHOD'] = 'POST';

		try {
			$result = $form->submit( [ 'skip_mail' => true ] );
			self::assertSame( 'validation_failed', $result['status'] );

			// Each native render increments the instance suffix, including renders during validation.
			$_POST['_wpcf7_unit_tag'] = preg_replace_callback(
				'/-o(\d+)$/',
				static function ( array $matches ): string {
					return '-o' . ( (int) $matches[1] + 1 );
				},
				$form->unit_tag()
			);

			return $this->render_form( $form );
		} finally {
			$submission->setValue( null, null );
			$_POST    = $original_post;
			$_REQUEST = $original_request;

			if ( null === $original_method ) {
				unset( $_SERVER['REQUEST_METHOD'] );
			} else {
				$_SERVER['REQUEST_METHOD'] = $original_method;
			}
		}
	}

	/**
	 * Parse browser-visible field values and widget attributes.
	 *
	 * @param string $html Form HTML.
	 *
	 * @return DOMXPath
	 */
	private function get_xpath( string $html ): DOMXPath {
		$document = new DOMDocument();
		$previous = libxml_use_internal_errors( true );

		try {
			$document->loadHTML( $html );
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );
		}

		return new DOMXPath( $document );
	}
}
