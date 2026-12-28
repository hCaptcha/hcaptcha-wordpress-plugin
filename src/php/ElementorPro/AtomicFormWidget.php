<?php
/**
 * HCaptcha Atomic Form widget.
 *
 * @package hcaptcha-wp
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\ElementorPro;

use Elementor\Modules\AtomicWidgets\Elements\Base\Atomic_Widget_Base;
use Elementor\Modules\AtomicWidgets\Elements\Base\Has_Template;
use Elementor\Modules\AtomicWidgets\PropTypes\Classes_Prop_Type;
use HCaptcha\Helpers\HCaptcha;

/**
 * A draggable hCaptcha element for Elementor Pro Atomic Forms.
 */
class AtomicFormWidget extends Atomic_Widget_Base {
	use Has_Template;

	/**
	 * Get the Atomic widget type.
	 *
	 * @return string
	 * @noinspection PhpUnused
	 */
	public static function get_element_type(): string {
		return AtomicForm::WIDGET_TYPE;
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'hCaptcha', 'hcaptcha-for-forms-and-more' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'hcaptcha-atomic-form-icon';
	}

	/**
	 * Place this widget alongside Atomic Form inputs.
	 *
	 * @return array
	 */
	public function get_categories(): array {
		return [ 'atomic-form' ];
	}

	/**
	 * Get widget search keywords.
	 *
	 * @return array
	 * @noinspection PhpUnused
	 */
	public function get_keywords(): array {
		return [ 'hcaptcha', 'captcha', 'atomic', 'form' ];
	}

	/**
	 * Define Atomic props.
	 *
	 * @return array
	 * @noinspection PhpUnused
	 */
	protected static function define_props_schema(): array {
		return [
			'classes' => Classes_Prop_Type::make()->default( [] ),
		];
	}

	/**
	 * No field-specific settings are needed.
	 *
	 * @return array
	 * @noinspection PhpUnused
	 */
	protected function define_atomic_controls(): array {
		return [];
	}

	/**
	 * Preview template for the editor.
	 *
	 * @return array
	 * @noinspection PhpUnused
	 */
	protected function get_templates(): array {
		return [
			'hcaptcha_atomic_form' => __DIR__ . '/atomic-form-widget.html.twig',
		];
	}

	/**
	 * Expose public hCaptcha settings to the editor preview template.
	 *
	 * @return array
	 * @noinspection PhpUnused
	 */
	protected function get_template_extra_context(): array {
		$settings = hcaptcha()->settings();

		return [
			'hcaptcha_enabled'       => HCaptchaHandler::is_enabled(),
			'hcaptcha_site_key'      => HCaptchaHandler::get_site_key(),
			'hcaptcha_theme'         => $settings->get_theme() ?: 'light',
			'hcaptcha_size'          => $settings->get( 'size' ) ?: 'normal',
			'hcaptcha_setup_message' => HCaptchaHandler::get_setup_message(),
		];
	}

	/**
	 * Render hCaptcha with a signed identity for this widget.
	 *
	 * @return void
	 * @noinspection PhpUndefinedMethodInspection
	 */
	protected function render(): void {
		if ( ! HCaptchaHandler::is_enabled() ) {
			return;
		}

		$id = [
			'source'  => HCaptcha::get_class_source( HCaptchaHandler::class ),
			'form_id' => $this->get_id(),
		];

		wp_enqueue_script( HCaptchaHandler::HANDLE );

		$classes   = $this->get_atomic_settings()['classes'] ?? [];
		$classes[] = 'hcaptcha-atomic-form';

		echo '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" data-hcaptcha-atomic-widget="true">';
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- HCaptcha::form() escapes its own output.
		echo HCaptcha::form(
			[
				'id' => $id,
			]
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';
	}

	/**
	 * Load the existing Elementor Pro hCaptcha frontend script.
	 *
	 * @return array
	 */
	public function get_script_depends(): array {
		return [ HCaptchaHandler::HANDLE ];
	}
}
