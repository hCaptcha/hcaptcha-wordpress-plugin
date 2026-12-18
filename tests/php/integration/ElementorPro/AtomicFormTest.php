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
		$post_id = wp_insert_post(
			[
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Atomic Form test',
			]
		);
		$data    = [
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
		];

		update_post_meta( $post_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );

		$subject = new AtomicForm();
		$method  = $this->set_method_accessibility( $subject, 'get_hcaptcha_widget_id' );

		self::assertSame( 'captcha-1', $method->invoke( $subject, $post_id, 'form-1' ) );
		self::assertSame( '', $method->invoke( $subject, $post_id, 'form-2' ) );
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

		self::assertFalse( $subject->spam_check( null, [], [], 0 ) );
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
		$post_id = wp_insert_post(
			[
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Protected Atomic Form test',
			]
		);
		$data    = [
			[
				'id'       => 'form-1',
				'elType'   => 'e-form',
				'elements' => [
					[
						'id'         => 'captcha-1',
						'elType'     => 'widget',
						'widgetType' => AtomicForm::WIDGET_TYPE,
					],
				],
			],
		];

		update_post_meta( $post_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );

		return $post_id;
	}
}
