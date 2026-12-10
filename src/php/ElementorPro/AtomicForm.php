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
		// Elementor checks its nonce in the same request; only the form selectors are read here.
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$post_id     = isset( $_POST['post_id'] ) && is_scalar( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$form_fields = isset( $_POST['form_fields'] ) && is_array( $_POST['form_fields'] ) ? wp_unslash( $_POST['form_fields'] ) : [];
		$has_files   = ! empty( $_FILES );
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( ! $has_files || ! $post_id || ! $this->spam_check( false, $form_fields, [], $post_id ) ) {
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

		if ( ! $post_id || $is_spam || ! HCaptchaHandler::is_enabled() ) {
			return $is_spam;
		}

		// Elementor validates its nonce and resolves the form before calling this filter.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$form_id = isset( $_POST['form_id'] ) && is_string( $_POST['form_id'] )
			? sanitize_text_field( wp_unslash( $_POST['form_id'] ) )
			: '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$widget_id = $this->get_hcaptcha_widget_id( $post_id, $form_id );

		if ( '' === $widget_id ) {
			return false;
		}

		$entry                    = $this->build_entry( $post_id, $widget_id, $form_fields );
		$this->verification_error = API::verify( $entry );

		if ( null === $this->verification_error ) {
			return false;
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
	 * @return array
	 */
	private function build_entry( int $post_id, string $widget_id, array $form_fields ): array {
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

			$type  = sanitize_text_field( (string) ( $field['type'] ?? '' ) );
			$id    = sanitize_text_field( (string) ( $field['id'] ?? '' ) );
			$label = sanitize_text_field( (string) ( $field['label'] ?? '' ) );
			$value = $field['value'] ?? '';

			if ( 'email' === $type && is_string( $value ) ) {
				$emails[] = sanitize_email( wp_unslash( $value ) );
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
	 * @return string
	 */
	private function get_hcaptcha_widget_id( int $post_id, string $form_id ): string {
		if ( '' === $form_id ) {
			return '';
		}

		$document = Plugin::$instance->documents->get( $post_id );

		if ( ! $document ) {
			return '';
		}

		$form = ElementorUtils::find_element_recursive( $document->get_elements_data(), $form_id );

		if ( 'e-form' !== ( $form['elType'] ?? '' ) ) {
			return '';
		}

		return $this->find_widget_id( $form['elements'] ?? [] );
	}

	/**
	 * Search nested containers in a form.
	 *
	 * @param array $elements Elements to search.
	 * @return string
	 */
	private function find_widget_id( array $elements ): string {
		foreach ( $elements as $element ) {
			if ( self::WIDGET_TYPE === ( $element['widgetType'] ?? '' ) ) {
				return (string) ( $element['id'] ?? '' );
			}

			if ( ! empty( $element['elements'] ) ) {
				$id = $this->find_widget_id( $element['elements'] );

				if ( '' !== $id ) {
					return $id;
				}
			}
		}

		return '';
	}
}
