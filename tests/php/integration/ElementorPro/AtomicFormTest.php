<?php
/**
 * AtomicFormTest class file.
 *
 * @package HCaptcha\Tests
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Tests\Integration\ElementorPro;

use Elementor\Plugin;
use Elementor\Modules\AtomicWidgets\Elements\TemplateRenderer\Template_Renderer;
use Elementor\Modules\AtomicWidgets\PropTypes\Classes_Prop_Type;
use Elementor\Utils as ElementorUtils;
use HCaptcha\ElementorPro\AtomicForm;
use HCaptcha\ElementorPro\AtomicFormWidget;
use HCaptcha\ElementorPro\HCaptchaHandler;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Settings\General;
use HCaptcha\Tests\Integration\HCaptchaPluginWPTestCase;
use RuntimeException;
use function hcap_get_error_messages;

/**
 * Test the Elementor Pro Atomic Form integration.
 *
 * @group elementor-pro
 * @group elementor-pro-atomic-form
 */
class AtomicFormTest extends HCaptchaPluginWPTestCase {
	/**
	 * Plugins needed for the Atomic Form integration.
	 *
	 * @var string[]
	 */
	protected static $plugin = [
		'elementor/elementor.php',
		'elementor-pro/elementor-pro.php',
	];

	/**
	 * Hooks to replay after loading the plugins.
	 *
	 * @var string[]
	 */
	protected static array $plugin_load_hooks = [
		'plugins_loaded',
		'init',
	];

	/**
	 * Test that the new widget appears in the Atomic Form group.
	 *
	 * @return void
	 * @noinspection PhpUndefinedMethodInspection
	 */
	public function test_widget_registration(): void {
		$subject = new AtomicForm();
		$subject->register_widget( Plugin::$instance->widgets_manager );

		$widget = Plugin::$instance->widgets_manager->get_widget_types( AtomicForm::WIDGET_TYPE );

		self::assertInstanceOf( AtomicFormWidget::class, $widget );
		self::assertSame( [ 'atomic-form' ], $widget->get_categories() );
		self::assertSame( 'hcaptcha-atomic-form-icon', $widget->get_icon() );
		self::assertSame( [ 'hcaptcha-elementor-pro' ], $widget->get_script_depends() );
		self::assertTrue( $widget->get_initial_config()['atomic'] );
	}

	/**
	 * Test that the editor template receives the public settings needed to display hCaptcha.
	 *
	 * @return void
	 * @noinspection PhpUndefinedMethodInspection
	 * @noinspection PhpMethodParametersCountMismatchInspection
	 */
	public function test_widget_editor_preview(): void {
		add_filter( 'hcap_site_key', static fn() => General::MODE_TEST_PUBLISHER_SITE_KEY );
		add_filter( 'hcap_secret_key', static fn() => General::MODE_TEST_SECRET_KEY );

		$widget   = new AtomicFormWidget( [ 'id' => 'captcha-1' ], [] );
		$config   = $widget->get_initial_config();
		$renderer = Template_Renderer::instance();
		$renderer->register(
			'hcaptcha_atomic_form_editor_test',
			dirname( __DIR__, 4 ) . '/src/php/ElementorPro/atomic-form-widget.html.twig'
		);
		$html = $renderer->render(
			'hcaptcha_atomic_form_editor_test',
			array_merge( $config['template_context'], [ 'id' => 'captcha-1' ] )
		);

		self::assertTrue( $config['template_context']['hcaptcha_enabled'] );
		self::assertSame( General::MODE_TEST_PUBLISHER_SITE_KEY, $config['template_context']['hcaptcha_site_key'] );
		self::assertStringContainsString( '<h-captcha', $html );
		self::assertStringContainsString( 'data-sitekey="' . General::MODE_TEST_PUBLISHER_SITE_KEY . '"', $html );
	}

	/**
	 * Both renderers must apply the assigned classes to the widget itself.
	 */
	public function test_widget_style_classes(): void {
		add_filter( 'hcap_site_key', static fn() => General::MODE_TEST_PUBLISHER_SITE_KEY );
		add_filter( 'hcap_secret_key', static fn() => General::MODE_TEST_SECRET_KEY );

		$widget = new AtomicFormWidget(
			[
				'id'       => 'captcha-1',
				'settings' => [ 'classes' => Classes_Prop_Type::generate( [ 'hero-center', 'e-abc' ] ) ],
			],
			[]
		);

		$context             = $widget->get_initial_config()['template_context'];
		$context['id']       = $widget->get_id();
		$context['settings'] = $widget->get_atomic_settings();
		$renderer            = Template_Renderer::instance();
		$renderer->register( 'hcaptcha_editor_classes', dirname( __DIR__, 4 ) . '/src/php/ElementorPro/atomic-form-widget.html.twig' );
		$preview = $renderer->render( 'hcaptcha_editor_classes', $context );

		ob_start();
		$this->set_method_accessibility( $widget, 'render' )->invoke( $widget );
		$frontend = (string) ob_get_clean();

		foreach ( [ $frontend, $preview ] as $html ) {
			self::assertStringContainsString( 'class="hero-center e-abc hcaptcha-atomic-form"', html_entity_decode( $html, ENT_QUOTES ) );
		}
	}

	/**
	 * Test the frontend markup used by Atomic Form submissions.
	 *
	 * @return void
	 * @noinspection PhpMethodParametersCountMismatchInspection
	 */
	public function test_widget_renders_hcaptcha(): void {
		add_filter( 'hcap_site_key', static fn() => General::MODE_TEST_PUBLISHER_SITE_KEY );
		add_filter( 'hcap_secret_key', static fn() => General::MODE_TEST_SECRET_KEY );

		$widget = new AtomicFormWidget( [ 'id' => 'captcha-1' ], [] );
		$render = $this->set_method_accessibility( $widget, 'render' );

		ob_start();
		$render->invoke( $widget );
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'data-hcaptcha-atomic-widget="true"', $html );
		self::assertStringContainsString( '<h-captcha', $html );
		self::assertStringContainsString( 'data-auto="false"', $html );
		self::assertStringContainsString( 'data-ajax="false"', $html );
		self::assertStringContainsString( 'name="hcaptcha-widget-id"', $html );
	}

	/**
	 * Test that validation finds hCaptcha only in the submitted form.
	 *
	 * @return void
	 */
	public function test_finds_widget_in_submitted_form(): void {
		$post_id = $this->create_page(
			[
				[
					'id'       => 'form-1',
					'elType'   => 'e-form',
					'elements' => [
						[
							'id'       => 'container-1',
							'elType'   => 'container',
							'elements' => [
								[
									'id'         => 'captcha-1',
									'elType'     => 'widget',
									'widgetType' => AtomicForm::WIDGET_TYPE,
								],
							],
						],
					],
				],
				[
					'id'       => 'form-2',
					'elType'   => 'e-form',
					'elements' => [],
				],
			]
		);
		$subject = new AtomicForm();
		$method  = $this->set_method_accessibility( $subject, 'get_hcaptcha_widget_id' );

		self::assertSame( 'captcha-1', $method->invoke( $subject, $post_id, 'form-1' ) );
		self::assertSame( '', $method->invoke( $subject, $post_id, 'form-2' ) );
		self::assertNull( $method->invoke( $subject, $post_id, 'container-1' ) );

		// Something other than a saved form is not accepted.
		foreach ( [ 'container-1', 'form-3', '', [ 'form-2' ] ] as $form_id ) {
			$_POST['form_id'] = $form_id;

			self::assertTrue( $subject->spam_check( false, [], [], $post_id ) );
		}

		// A form without hCaptcha is not checked.
		$_POST['form_id'] = 'form-2';

		self::assertFalse( $subject->spam_check( false, [], [], $post_id ) );
		self::assertTrue( $subject->spam_check( false, [], [], 0 ) );
	}

	/**
	 * The widget placed in a Component is found under the ID with which Elementor renders it.
	 *
	 * @return void
	 */
	public function test_finds_widget_in_component(): void {
		$subject = new AtomicForm();
		$subject->register_widget( Plugin::$instance->widgets_manager );

		$captcha_id = $this->create_page(
			[
				[
					'id'       => 'box-1',
					'elType'   => 'e-div-block',
					'elements' => [
						[
							'id'         => 'captcha-1',
							'elType'     => 'widget',
							'widgetType' => AtomicForm::WIDGET_TYPE,
						],
					],
				],
			],
			'elementor_component'
		);
		$nested_id  = $this->create_page( [ $this->get_component( 'nested', $captcha_id ) ], 'elementor_component' );
		$form_id    = $this->create_page( [ $this->get_form( 'form-3', [ $this->get_component( 'in-form-3', $captcha_id ) ] ) ], 'elementor_component' );
		$post_id    = $this->create_page(
			[
				$this->get_form( 'form-1', [ $this->get_component( 'in-form-1', $captcha_id ) ] ),
				$this->get_form( 'form-2', [ $this->get_component( 'in-form-2', $nested_id ) ] ),
				$this->get_component( 'whole-form', $form_id ),
			]
		);

		$document = Plugin::$instance->documents->get( $post_id );

		ob_start();
		$document->print_elements( $document->get_elements_data() );
		$html = ob_get_clean();

		preg_match_all( '/<form[^>]*\sdata-id="([^"]+)"/', $html, $forms );
		preg_match_all( '/name="hcaptcha-widget-id"\s+value="([^"]+)"/', $html, $widgets );

		self::assertCount( 3, $forms[1] );
		self::assertCount( 3, array_unique( $widgets[1] ) );

		$method = $this->set_method_accessibility( $subject, 'get_hcaptcha_widget_id' );

		foreach ( $forms[1] as $index => $form ) {
			$expected_id = [
				'source'  => HCaptcha::get_class_source( HCaptchaHandler::class ),
				'form_id' => $method->invoke( $subject, $post_id, $form ),
			];

			self::assertSame( HCaptcha::widget_id_value( $expected_id ), $widgets[1][ $index ] );
		}

		$_POST['form_id'] = 'form-1';

		self::assertTrue( $subject->spam_check( false, [], [], $post_id ) );
	}

	/**
	 * A form without hCaptcha is accepted only when it is saved in a post which the visitor can see.
	 *
	 * @return void
	 */
	public function test_form_in_hidden_post(): void {
		$form        = [ $this->get_form( 'form-1', [] ) ];
		$post_id     = $this->create_page( $form );
		$draft_id    = $this->create_page( $form );
		$template_id = $this->create_page( $form, 'elementor_library' );
		$revision_id = wp_insert_post(
			[
				'post_type'   => 'revision',
				'post_status' => 'inherit',
				'post_parent' => $post_id,
				'post_title'  => 'Atomic Form test',
			]
		);

		foreach ( [ $draft_id, $template_id ] as $id ) {
			wp_update_post(
				[
					'ID'          => $id,
					'post_status' => 'draft',
				]
			);
		}

		// The post functions save the data of a revision in its parent.
		update_metadata( 'post', $revision_id, '_elementor_data', wp_slash( wp_json_encode( $form ) ) );

		$_POST['form_id'] = 'form-1';

		$subject = new AtomicForm();

		self::assertFalse( $subject->spam_check( false, [], [], $post_id ) );
		self::assertFalse( $subject->spam_check( false, [], [], $template_id ) );
		self::assertTrue( $subject->spam_check( false, [], [], $draft_id ) );
		self::assertTrue( $subject->spam_check( false, [], [], $revision_id ) );

		wp_set_current_user( 1 );

		self::assertFalse( $subject->spam_check( false, [], [], $draft_id ) );
		self::assertFalse( $subject->spam_check( false, [], [], $revision_id ) );
	}

	/** Test saved email types even when the submitted metadata is missing or wrong. */
	public function test_saved_email_fields(): void {
		$post_id = $this->create_protected_form();
		$subject = new AtomicForm();
		$method  = $this->set_method_accessibility( $subject, 'get_hcaptcha_widget_id' );
		$types   = [];
		$widget  = $method->invokeArgs( $subject, [ $post_id, 'form-1', &$types ] );
		$fields  = [
			[
				'id'    => 'contact',
				'type'  => 'text',
				'value' => 'visitor@example.com',
			],
			[
				'id'    => 'other',
				'type'  => 'email',
				'value' => 'other@example.com',
			],
		];
		$entry   = $this->set_method_accessibility( $subject, 'build_entry' )->invoke( $subject, $post_id, $widget, $fields, $types );

		self::assertSame( [ 'visitor@example.com' ], $entry['email_addresses'] );
		self::assertSame( 'email', $types['mail-1'] );
	}

	/**
	 * Test that a protected Atomic Form rejects a submission without hCaptcha proof.
	 *
	 * @return void
	 */
	public function test_spam_check_rejects_missing_proof(): void {
		$post_id = $this->create_protected_form();

		add_filter( 'hcap_site_key', static fn() => General::MODE_TEST_PUBLISHER_SITE_KEY );
		add_filter( 'hcap_secret_key', static fn() => General::MODE_TEST_SECRET_KEY );

		$_POST['form_id'] = 'form-1';
		$subject          = new AtomicForm();

		self::assertTrue(
			$subject->spam_check(
				false,
				[
					[
						'id'    => 'name',
						'type'  => 'text',
						'value' => 'Jane',
					],
				],
				[],
				$post_id
			)
		);
		self::assertSame(
			hcap_get_error_messages()['bad-signature'],
			// phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- Testing Elementor Pro's response translation.
			__( 'Your submission was flagged as spam. Please try again or contact the site administrator.', 'elementor-pro' )
		);

		unset( $_POST['form_id'] );
	}

	/**
	 * The form is found by the ID which Elementor gets from the request.
	 *
	 * @return void
	 */
	public function test_form_id_is_read_as_elementor_reads_it(): void {
		$post_id = $this->create_protected_form();

		add_filter( 'hcap_site_key', static fn() => General::MODE_TEST_PUBLISHER_SITE_KEY );
		add_filter( 'hcap_secret_key', static fn() => General::MODE_TEST_SECRET_KEY );

		// Elementor removes control characters.
		$_POST['form_id'] = "form-1\x01";

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::assertSame( 'form-1', sanitize_text_field( ElementorUtils::get_super_global_value( $_POST, 'form_id' ) ) );

		$this->prepare_verify_request( 'valid-response' );

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => HCaptcha::get_class_source( HCaptchaHandler::class ),
				'form_id' => 'captcha-1',
			]
		);

		self::assertFalse( ( new AtomicForm() )->spam_check( false, [], [], $post_id ) );

		unset( $_POST['h-captcha-response'], $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] );

		self::assertTrue( ( new AtomicForm() )->spam_check( false, [], [], $post_id ) );
	}

	/**
	 * Test that a valid hCaptcha response permits Atomic Form actions.
	 *
	 * @return void
	 */
	public function test_spam_check_accepts_valid_proof(): void {
		$post_id = $this->create_protected_form();
		$this->prepare_verify_request( 'valid-response' );

		$_POST['form_id'] = 'form-1';

		$_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] = HCaptcha::widget_id_value(
			[
				'source'  => HCaptcha::get_class_source( HCaptchaHandler::class ),
				'form_id' => 'captcha-1',
			]
		);

		self::assertFalse(
			( new AtomicForm() )->spam_check(
				false,
				[
					[
						'id'    => 'name',
						'type'  => 'text',
						'value' => 'Jane',
					],
				],
				[],
				$post_id
			)
		);

		unset( $_POST['form_id'] );
	}

	/**
	 * A spam result or translation returned as null by another filter passes through.
	 *
	 * @return void
	 */
	public function test_filters_accept_null(): void {
		$subject = new AtomicForm();
		$post_id = $this->create_page(
			[
				[
					'id'       => 'form-1',
					'elType'   => 'e-form',
					'elements' => [],
				],
			]
		);

		$_POST['form_id'] = 'form-1';

		self::assertFalse( $subject->spam_check( null, [], [], $post_id ) );
		self::assertSame( '', $subject->replace_spam_message( null, 'Other message' ) );
	}

	/**
	 * A submission with files is rejected before Elementor stores the uploads.
	 *
	 * @return void
	 */
	public function test_verify_before_uploads_rejects_missing_proof(): void {
		$post_id = $this->create_protected_form();

		add_filter( 'hcap_site_key', static fn() => General::MODE_TEST_PUBLISHER_SITE_KEY );
		add_filter( 'hcap_secret_key', static fn() => General::MODE_TEST_SECRET_KEY );
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function () {
					throw new RuntimeException( 'wp_die' );
				};
			}
		);

		$_POST['post_id']     = (string) $post_id;
		$_POST['form_id']     = 'form-1';
		$_POST['form_fields'] = [
			[
				'id'    => 'name',
				'type'  => 'text',
				'value' => 'Jane',
			],
		];
		$_FILES               = [ 'form_fields' => [ 'name' => [ 'file.txt' ] ] ];
		$subject              = new AtomicForm();

		ob_start();

		try {
			$subject->verify_before_uploads();
			self::fail( 'The submission was not rejected.' );
		} catch ( RuntimeException $e ) {
			self::assertSame( 'wp_die', $e->getMessage() );
		} finally {
			$output = (string) ob_get_clean();
			unset( $_POST['post_id'], $_POST['form_id'], $_POST['form_fields'] );
			$_FILES = [];
		}

		self::assertSame(
			[
				'success' => false,
				'data'    => [ 'message' => hcap_get_error_messages()['bad-signature'] ],
			],
			json_decode( $output, true )
		);
	}

	/**
	 * A submission without files is left to the spam check after Elementor's nonce check.
	 *
	 * @return void
	 */
	public function test_verify_before_uploads_skips_submission_without_files(): void {
		$post_id = $this->create_protected_form();

		$_POST['post_id'] = (string) $post_id;
		$_POST['form_id'] = 'form-1';
		$_FILES           = [];

		ob_start();
		( new AtomicForm() )->verify_before_uploads();

		self::assertSame( '', ob_get_clean() );

		unset( $_POST['post_id'], $_POST['form_id'] );
	}

	/**
	 * Create a saved Atomic Form containing the hCaptcha widget.
	 *
	 * @return int
	 */
	private function create_protected_form(): int {
		return $this->create_page(
			[
				[
					'id'       => 'form-1',
					'elType'   => 'e-form',
					'elements' => [
						[
							'id'         => 'captcha-1',
							'elType'     => 'widget',
							'widgetType' => AtomicForm::WIDGET_TYPE,
						],
						[
							'id'         => 'mail-1',
							'elType'     => 'widget',
							'widgetType' => 'e-form-input',
							'settings'   => [
								'type' => [ 'value' => 'email' ],
								'name' => [ 'value' => 'contact' ],
							],
						],
					],
				],
			]
		);
	}

	/**
	 * Create a page or another document built with Elementor.
	 *
	 * @param array  $data Elements of the page.
	 * @param string $type Post type.
	 *
	 * @return int
	 */
	private function create_page( array $data, string $type = 'page' ): int {
		$post_id = wp_insert_post(
			[
				'post_type'   => $type,
				'post_status' => 'publish',
				'post_title'  => 'Atomic Form test',
			]
		);

		if ( 'page' !== $type ) {
			update_post_meta( $post_id, '_elementor_template_type', $type );
		}

		update_post_meta( $post_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );

		return $post_id;
	}

	/**
	 * Get an Atomic Form.
	 *
	 * @param string $id       Element ID.
	 * @param array  $elements Elements of the form.
	 *
	 * @return array
	 */
	private function get_form( string $id, array $elements ): array {
		return [
			'id'       => $id,
			'elType'   => 'e-form',
			'elements' => $elements,
		];
	}

	/**
	 * Get an instance of a Component.
	 *
	 * @param string $id           Element ID.
	 * @param int    $component_id Post ID of the Component.
	 *
	 * @return array
	 */
	private function get_component( string $id, int $component_id ): array {
		return [
			'id'         => $id,
			'elType'     => 'widget',
			'widgetType' => 'e-component',
			'settings'   => [
				'component_instance' => [
					'$$type' => 'component-instance',
					'value'  => [
						'component_id' => [
							'$$type' => 'number',
							'value'  => $component_id,
						],
					],
				],
			],
		];
	}
}
