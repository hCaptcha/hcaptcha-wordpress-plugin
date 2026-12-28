<?php
/**
 * Elementor Pro Atomic Form integration.
 *
 * @package hcaptcha-wp
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\ElementorPro;

use Elementor\Plugin;
use Elementor\Utils as ElementorUtils;
use Elementor\Widgets_Manager;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;

/**
 * Registers the hCaptcha Atomic Form widget and validates protected forms.
 */
class AtomicForm {
	/**
	 * Elementor Pro's generic message for failed spam checks.
	 */
	private const SPAM_MESSAGE = 'Your submission was flagged as spam. Please try again or contact the site administrator.';

	/**
	 * Atomic Form widget type.
	 */
	public const WIDGET_TYPE = 'e-form-hcaptcha';

	/**
	 * Verification error for the current Atomic Form request.
	 *
	 * @var string|null
	 */
	private ?string $verification_error = null;

	/**
	 * Register integration hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'elementor/widgets/register', [ $this, 'register_widget' ], 20 );
		add_action( 'elementor/editor/after_enqueue_styles', [ $this, 'enqueue_editor_style' ] );
		add_filter( 'elementor_pro/atomic_forms/spam_check', [ $this, 'spam_check' ], 10, 4 );
		add_action( 'wp_ajax_elementor_pro_atomic_forms_send_form', [ $this, 'verify_before_uploads' ], 9 );
		add_action( 'wp_ajax_nopriv_elementor_pro_atomic_forms_send_form', [ $this, 'verify_before_uploads' ], 9 );
	}

	/**
	 * Reject a failed hCaptcha before Elementor stores uploaded files.
	 *
	 * Elementor saves uploads before it runs the spam check and keeps them when the
	 * submission is flagged. The later spam check reuses this request's result.
	 *
	 * @return void
	 * @noinspection PhpUnreachableStatementInspection
	 */
	public function verify_before_uploads(): void {
		// Elementor checks its nonce in the same request. The values are read in the same way as it reads them.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$post_id     = ElementorUtils::get_super_global_value( $_POST, 'post_id' );
		$form_fields = ElementorUtils::get_super_global_value( $_POST, 'form_fields' );
		$has_files   = ! empty( $_FILES );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$post_id     = is_scalar( $post_id ) ? absint( $post_id ) : 0;
		$form_fields = is_array( $form_fields ) ? $form_fields : [];

		if ( ! $has_files || ! $this->spam_check( false, $form_fields, [], $post_id ) ) {
			return;
		}

		remove_filter( 'gettext_elementor-pro', [ $this, 'replace_spam_message' ] );

		wp_send_json_error( [ 'message' => sanitize_text_field( (string) $this->verification_error ) ] );
	}

	/**
	 * Load the hCaptcha icon in the Elementor editor widget panel.
	 *
	 * @return void
	 */
	public function enqueue_editor_style(): void {
		wp_enqueue_style(
			'hcaptcha-elementor-atomic-editor',
			constant( 'HCAPTCHA_URL' ) . '/assets/css/atomic-form-editor.css',
			[],
			constant( 'HCAPTCHA_VERSION' )
		);
	}

	/**
	 * Add hCaptcha to the Atomic Form widget group.
	 *
	 * @param Widgets_Manager $widgets_manager Widgets manager.
	 * @return void
	 */
	public function register_widget( Widgets_Manager $widgets_manager ): void {
		$widgets_manager->register( new AtomicFormWidget() );
	}

	/**
	 * Check an Atomic Form before Elementor runs its submit actions.
	 *
	 * @param bool|mixed $is_spam         Previous spam result.
	 * @param array      $form_fields     Submitted fields.
	 * @param array      $widget_settings Form settings.
	 * @param int        $post_id         Document ID.
	 *
	 * @return bool
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function spam_check( $is_spam, array $form_fields, array $widget_settings, int $post_id ): bool {
		$is_spam = (bool) $is_spam;

		remove_filter( 'gettext_elementor-pro', [ $this, 'replace_spam_message' ] );

		$this->verification_error = null;

		if ( $is_spam || ! HCaptchaHandler::is_enabled() ) {
			return $is_spam;
		}

		// Elementor checks its nonce before calling this filter. The ID is read in the same way as it reads it.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$form_id   = sanitize_text_field( ElementorUtils::get_super_global_value( $_POST, 'form_id' ) ?? '' );
		$types     = [];
		$widget_id = $this->get_hcaptcha_widget_id( $post_id, $form_id, $types );

		if ( '' === $widget_id && HCaptchaHandler::is_form_visible( $post_id ) ) {
			return false;
		}

		// A form which is not found or is not visible to the visitor must not be accepted.
		$this->verification_error = $widget_id
			? API::verify( $this->build_entry( $post_id, $widget_id, $form_fields, $types ) )
			: hcap_get_error_messages()['bad-signature'];

		if ( null === $this->verification_error ) {
			return false;
		}

		// Elementor returns the same JSON shape for spam, upload and other form errors.
		if ( ! headers_sent() ) {
			header( 'X-HCaptcha-Error: 1' );
		}

		add_filter( 'gettext_elementor-pro', [ $this, 'replace_spam_message' ], 10, 2 );

		return true;
	}

	/**
	 * Pass the hCaptcha error through Elementor Pro's Atomic Form response.
	 *
	 * @param string|mixed $translation Translated generic message.
	 * @param string       $text        Original generic message.
	 * @return string
	 */
	public function replace_spam_message( $translation, string $text ): string {
		$translation = (string) $translation;

		if ( self::SPAM_MESSAGE !== $text || null === $this->verification_error ) {
			return $translation;
		}

		remove_filter( 'gettext_elementor-pro', [ $this, 'replace_spam_message' ] );

		return sanitize_text_field( $this->verification_error );
	}

	/**
	 * Build the entry used by the shared hCaptcha verifier.
	 *
	 * @param int    $post_id     Document ID.
	 * @param string $widget_id   hCaptcha element ID.
	 * @param array  $form_fields Submitted fields.
	 * @param array  $types Saved input types keyed by field ID.
	 * @return array
	 */
	private function build_entry( int $post_id, string $widget_id, array $form_fields, array $types ): array {
		$post   = get_post( $post_id );
		$emails = [];
		$entry  = [
			'form_date_gmt' => $post->post_modified_gmt ?? null,
			'expected_id'   => [
				'source'  => HCaptcha::get_class_source( HCaptchaHandler::class ),
				'form_id' => $widget_id,
			],
			'data'          => [],
		];
		foreach ( $form_fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$id    = sanitize_text_field( (string) ( $field['id'] ?? '' ) );
			$type  = $types[ $id ] ?? '';
			$label = sanitize_text_field( (string) ( $field['label'] ?? '' ) );
			$value = $field['value'] ?? '';

			if ( 'email' === $type ) {
				$mailboxes = array_filter( (array) $value, 'is_string' );
				$emails    = array_merge( $emails, array_map( 'sanitize_text_field', wp_unslash( $mailboxes ) ) );
			}

			if (
				'' !== $id && is_string( $value ) &&
				EntryData::is_content_field_type( $type ) &&
				! EntryData::has_sensitive_field( $id, $label )
			) {
				$entry['data'][ $id ] = sanitize_textarea_field( wp_unslash( $value ) );
			}
		}

		return EntryData::with_emails( $entry, $emails );
	}

	/**
	 * Find hCaptcha only within the submitted Atomic Form.
	 *
	 * @param int    $post_id Document ID.
	 * @param string $form_id Atomic Form element ID.
	 * @param array  $types   Saved field types.
	 * @return string|null Empty for an unprotected form, null for an invalid form selector.
	 */
	private function get_hcaptcha_widget_id( int $post_id, string $form_id, array &$types = [] ): ?string {
		if ( ! $post_id || '' === $form_id ) {
			return null;
		}

		$document = Plugin::$instance->documents->get( $post_id );

		if ( ! $document ) {
			return null;
		}

		$form = ElementorUtils::find_element_recursive( $document->get_elements_data(), $form_id );

		if ( 'e-form' !== ( $form['elType'] ?? '' ) ) {
			return null;
		}

		return $this->find_widget_id( $form['elements'] ?? [], $types );
	}

	/**
	 * Search nested containers in a form.
	 *
	 * @param array $elements Elements to search.
	 * @param array $types    Saved field types.
	 * @return string
	 */
	private function find_widget_id( array $elements, array &$types ): string {
		$widget = '';

		foreach ( $elements as $element ) {
			if ( 'e-form' === ( $element['elType'] ?? '' ) ) {
				continue;
			}

			$kind = $element['widgetType'] ?? '';

			if ( 'e-form-input' === $kind ) {
				$this->collect_input_types( $element, $types );
			}

			if ( self::WIDGET_TYPE === $kind && '' === $widget ) {
				$widget = (string) $element['id'];
			}

			// Elementor gets the elements of a Component, which are stored in its own document, with this filter.
			$inner_elements = (array) apply_filters(
				// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Elementor filter.
				'elementor/utils/find_element_recursive/inner_elements',
				$element['elements'] ?? [],
				$element
			);

			$id     = $this->find_widget_id( $inner_elements, $types );
			$widget = $widget ?: $id;
		}

		return $widget;
	}

	/**
	 * Map the element ID and its rendered aliases to the saved input type.
	 *
	 * @param array $element Atomic input.
	 * @param array $types   Saved field types.
	 */
	private function collect_input_types( array $element, array &$types ): void {
		$settings = $element['settings'] ?? [];
		$type     = $this->setting_value( $settings['type'] ?? 'text' );

		foreach ( [ $element['id'], $settings['name'] ?? '', $settings['_cssid'] ?? '' ] as $key ) {
			$key = $this->setting_value( $key );

			if ( '' !== $key && 'email' !== ( $types[ $key ] ?? '' ) ) {
				$types[ $key ] = $type;
			}
		}
	}

	/**
	 * Read a plain or typed Atomic setting.
	 *
	 * @param mixed $setting Stored setting.
	 * @return string
	 */
	private function setting_value( $setting ): string {
		$value = $setting['value'] ?? $setting;

		return is_string( $value ) ? $value : '';
	}
}
