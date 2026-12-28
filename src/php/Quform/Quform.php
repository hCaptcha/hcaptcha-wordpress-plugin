<?php
/**
 * Quform class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\Quform;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use Quform_Element;
use Quform_Element_Container;
use Quform_Element_Field;
use Quform_Element_Page;
use Quform_Form;

/**
 * Class Quform.
 */
class Quform {

	/**
	 * Verify action.
	 */
	private const ACTION = 'hcaptcha_quform';

	/**
	 * Verify nonce.
	 */
	private const NONCE = 'hcaptcha_quform_nonce';

	/**
	 * Script handle.
	 */
	private const HANDLE = 'hcaptcha-quform';

	/**
	 * Admin script handle.
	 */
	private const ADMIN_HANDLE = 'admin-quform';

	/**
	 * Script localization object.
	 */
	private const OBJECT = 'HCaptchaQuformObject';

	/**
	 * Quform scopes error selectors to the form. Native element IDs are numeric.
	 */
	private const WIDGET_ID = 'hcaptcha_widget';

	/**
	 * Entry.
	 *
	 * @var array
	 */
	private array $entry = [];

	/**
	 * Quform constructor.
	 */
	public function __construct() {
		$this->init_hooks();
	}

	/**
	 * Add hooks.
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		add_filter( 'quform_form_factory_pre_create', [ $this, 'remove_other_captcha_elements' ] );
		add_filter( 'quform_html_content', [ $this, 'replacement_content' ], 10, 4 );
		add_filter( 'do_shortcode_tag', [ $this, 'add_hcaptcha' ], 10, 4 );
		add_action( 'init', [ $this, 'verify_ajax_upload' ], 9 );
		add_filter( 'quform_pre_validate', [ $this, 'verify_page_files' ], 10, 2 );
		add_filter( 'quform_post_validate', [ $this, 'verify' ], 10, 2 );
		add_filter( 'quform_element_valid', [ $this, 'element_valid' ], 10, 3 );
		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
		add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
	}

	/** Check asynchronous uploads before Quform's default-priority init callback. */
	public function verify_ajax_upload(): void {
		$upload = Request::filter_input( INPUT_POST, 'quform_ajax_uploading' );

		if ( ! is_numeric( $upload ) || 1.0 !== (float) $upload ) {
			return;
		}

		$id    = (int) Request::filter_input( INPUT_POST, 'quform_form_id' );
		$error = API::verify_upload( self::NONCE, self::ACTION, $this->get_id( $id ) );

		if ( null !== $error ) {
			wp_send_json(
				[
					'type'    => 'error',
					'message' => $error,
				]
			);
		}
	}

	/**
	 * Verify the files that Quform keeps when a visitor changes the page of a form without AJAX.
	 *
	 * With AJAX, Quform drops the files of a page change, and the browser sends them again with the form.
	 *
	 * @param array|mixed $result Previous result.
	 * @param Quform_Form $form   Native form.
	 *
	 * @return array|mixed
	 */
	public function verify_page_files( $result, Quform_Form $form ) {
		if ( $result || $this->is_ajax() || ! $this->is_page_change( $form ) || ! $this->has_new_files() ) {
			return $result;
		}

		$error = API::verify_upload( self::NONCE, self::ACTION, $this->get_id( $form->getId() ) );

		return null === $error ? $result : $this->get_error( $form, $error );
	}

	/**
	 * Whether Quform answers an AJAX request.
	 *
	 * Quform ends such a request before it renders the form, which is where it keeps files.
	 *
	 * @return bool
	 */
	private function is_ajax(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce is checked with the response.
		return isset( $_POST['quform_ajax'] );
	}

	/**
	 * Whether Quform shows another page of the form instead of submitting it.
	 *
	 * @param Quform_Form $form Native form.
	 *
	 * @return bool
	 */
	private function is_page_change( Quform_Form $form ): bool {
		$is_back = 'back' === Request::filter_input( INPUT_POST, 'quform_submit' );

		return $form->hasPages() && ( $is_back || null !== $form->getNextPageId() );
	}

	/**
	 * Whether the request brings files.
	 *
	 * An empty file field is in the list too, and Quform has added the files that it keeps from the previous pages.
	 *
	 * @return bool
	 */
	private function has_new_files(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce is checked with the response.
		$paths = array_column( $_FILES, 'tmp_name' );
		$found = false;

		array_walk_recursive(
			$paths,
			static function ( $path ) use ( &$found ) {
				$found = $found || is_uploaded_file( (string) $path );
			}
		);

		return $found;
	}

	/**
	 * Remove native reCAPTCHA and Turnstile before Quform creates their fields.
	 *
	 * @param array|mixed $config Form configuration.
	 * @return array
	 */
	public function remove_other_captcha_elements( $config ): array {
		$config = (array) $config;

		if ( ! isset( $config['elements'] ) || ! is_array( $config['elements'] ) || is_admin() ) {
			return $config;
		}

		$removed_id         = 0;
		$native             = false;
		$config['elements'] = $this->without_other_captcha( $config['elements'], $removed_id, $native );

		if ( $removed_id && ! $native && $config['elements'] ) {
			$last = array_key_last( $config['elements'] );
			$page = $config['elements'][ $last ]['elements'] ?? [];
			$keys = array_keys( array_column( $page, 'type' ), 'submit', true );
			$at   = $keys ? end( $keys ) : count( $page );

			// Reuse the removed field ID on the final page. Generate the proof only at render time.
			$field = [
				'type'    => 'html',
				'id'      => $removed_id,
				'content' => '<!-- hcaptcha-quform -->',
			];
			array_splice( $page, $at, 0, [ $field ] );
			$config['elements'][ $last ]['elements'] = $page;
		}

		return $config;
	}

	/**
	 * Supply live widget data to the placeholder rendered by any Quform controller.
	 *
	 * @param string|mixed $content Field content.
	 * @param string       $format  Output format.
	 * @param mixed        $element HTML element.
	 * @param Quform_Form  $form    Form instance.
	 *
	 * @return mixed
	 */
	public function replacement_content( $content, string $format, $element, Quform_Form $form ) {
		if ( '<!-- hcaptcha-quform -->' !== $content ) {
			return $content;
		}

		return 'html' === $format ? $this->widget_markup( $form->getId() ) : '';
	}

	/**
	 * Recursively remove competing CAPTCHA fields from container elements.
	 *
	 * @param array $elements   Element configurations.
	 * @param int   $removed_id Removed field identifier.
	 * @param bool  $native     Whether a native hCaptcha element is present.
	 * @return array
	 */
	private function without_other_captcha( array $elements, int &$removed_id, bool &$native ): array {
		$filtered = [];

		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				$filtered[] = $element;
				continue;
			}

			if ( 'recaptcha' === ( $element['type'] ?? '' ) ) {
				if ( 'hcaptcha' !== ( $element['provider'] ?? 'recaptcha' ) ) {
					$removed_id = (int) ( $element['id'] ?? $removed_id );
					continue;
				}

				$native = true;
			}

			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$element['elements'] = $this->without_other_captcha( $element['elements'], $removed_id, $native );
			}

			$filtered[] = $element;
		}

		return $filtered;
	}

	/**
	 * Filters the output created by a shortcode callback and adds hcaptcha.
	 *
	 * @param string|mixed $output Shortcode output.
	 * @param string       $tag    Shortcode name.
	 * @param array|string $attr   Shortcode attribute array or empty string.
	 * @param array        $m      Regular expression match array.
	 *
	 * @return string|mixed
	 * @noinspection UnnecessaryCastingInspection
	 */
	public function add_hcaptcha( $output, string $tag, $attr, array $m ) {
		if ( ! in_array( $tag, [ 'quform', 'quform_popup' ], true ) || empty( $attr['id'] ) || false !== strpos( (string) $output, self::NONCE ) ) {
			return $output;
		}

		$output  = (string) $output;
		$form_id = (int) $attr['id'];

		if ( false !== strpos( $output, 'quform-hcaptcha' ) ) {
			return $this->replace_hcaptcha( $output, $form_id );
		}

		$submit = strrpos( $output, '<div class="quform-element quform-element-submit' );

		return false === $submit ? $output : substr_replace( $output, $this->widget_markup( $form_id ), $submit, 0 );
	}

	/**
	 * Render an error target for both shortcode and replacement widgets.
	 *
	 * @param int $form_id Form ID.
	 * @return string
	 */
	private function widget_markup( int $form_id ): string {
		ob_start();
		?>
		<div class="quform-element quform-element-hcaptcha quform-element-<?php echo esc_attr( self::WIDGET_ID ); ?> quform-cf quform-element-required quform-hcaptcha-no-size">
			<div class="quform-spacer">
				<div class="quform-inner quform-inner-hcaptcha quform-inner-<?php echo esc_attr( self::WIDGET_ID ); ?>">
					<div class="quform-input quform-input-hcaptcha quform-input-<?php echo esc_attr( self::WIDGET_ID ); ?> quform-cf">
						<?php
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo $this->get_hcaptcha( $form_id );
						?>
						<noscript><?php esc_html_e( 'Please enable JavaScript to submit this form.', 'hcaptcha-for-forms-and-more' ); ?></noscript>
					</div>
				</div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Replace embedded hCaptcha.
	 *
	 * @param string $output  Form output.
	 * @param int    $form_id Form id.
	 *
	 * @return string
	 * @noinspection HtmlUnknownAttribute
	 * @noinspection UnnecessaryCastingInspection
	 */
	private function replace_hcaptcha( string $output, int $form_id ): string {
		$hcaptcha = $this->get_hcaptcha( $form_id );

		// Do not use the widget as a replacement string. See HCaptcha::insert_before().
		return (string) preg_replace_callback(
			'#<div class="quform-hcaptcha"(.+?)>(.*?)</div>#',
			static function ( array $matches ) use ( $hcaptcha ): string {
				return '<div class="quform-hcaptcha" ' . $matches[1] . '>' . $hcaptcha . '</div>';
			},
			$output
		);
	}

	/**
	 * Verify.
	 *
	 * @param array|mixed $result Result.
	 * @param Quform_Form $form   Form.
	 *
	 * @return array
	 */
	public function verify( $result, Quform_Form $form ): array {
		$result = (array) $result;

		$success = empty( $result ) || 'success' === ( $result['type'] ?? '' );

		if ( ! $success ) {
			return $result;
		}

		$error_message = API::verify( $this->get_entry( $form ) );

		return null === $error_message ? $result : $this->get_error( $form, $error_message );
	}

	/**
	 * Get an error in the format of Quform.
	 *
	 * @param Quform_Form $form    Native form.
	 * @param string      $message Error message.
	 *
	 * @return array
	 */
	private function get_error( Quform_Form $form, string $message ): array {
		$page    = $form->getCurrentPage();
		$is_ajax = $this->is_ajax();

		return [
			'type'   => 'error',
			// Without AJAX, Quform shows only the errors of its own elements and the error of the form.
			'error'  =>
				[
					'enabled' => ! $is_ajax,
					'title'   => '',
					'content' => $is_ajax ? '' : $message,
				],
			'errors' => [ $this->get_element_id( $page ) => $message ],
			'page'   => $page ? $page->getId() : 0,
		];
	}

	/**
	 * Fix Quform bug with hCaptcha.
	 * Validate hCaptcha element.
	 *
	 * @param bool|mixed           $valid   Element is valid.
	 * @param string|array         $value   Value.
	 * @param Quform_Element_Field $element Element instance.
	 *
	 * @return bool|mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function element_valid( $valid, $value, Quform_Element_Field $element ) {
		$config = $element->config();

		if ( ! $this->is_hcaptcha_element( $config ) ) {
			return $valid;
		}

		return true;
	}

	/**
	 * Enqueue scripts.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		wp_dequeue_script( 'quform-hcaptcha' );
		wp_deregister_script( 'quform-hcaptcha' );

		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-quform$min.js",
			[ 'jquery', 'wp-hooks' ],
			HCAPTCHA_VERSION,
			true
		);
	}

	/**
	 * Enqueue script in admin.
	 *
	 * @return void
	 */
	public function admin_enqueue_scripts(): void {
		if ( ! $this->is_quform_admin_page() ) {
			return;
		}

		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::ADMIN_HANDLE,
			constant( 'HCAPTCHA_URL' ) . "/assets/js/admin-quform$min.js",
			[ 'jquery' ],
			constant( 'HCAPTCHA_VERSION' ),
			true
		);

		$notice = HCaptcha::get_hcaptcha_plugin_notice();

		wp_localize_script(
			self::ADMIN_HANDLE,
			self::OBJECT,
			[
				'noticeLabel'       => $notice['label'],
				'noticeDescription' => $notice['description'],
			]
		);
	}

	/**
	 * Whether we are on the Quform admin pages.
	 *
	 * @return bool
	 */
	private function is_quform_admin_page(): bool {
		if ( ! is_admin() ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! $screen ) {
			return false;
		}

		// WordPress derives the prefix from the translated parent menu title.
		return str_ends_with( $screen->id, '_page_quform.settings' ) ||
			str_ends_with( $screen->id, '_page_quform.forms' );
	}

	/**
	 * Get an element id in the form.
	 *
	 * @param Quform_Element_Page|null $page Current page.
	 *
	 * @return string
	 * @noinspection PhpMissingParamTypeInspection
	 */
	private function get_element_id( $page ): string {
		$id = $page ? $this->native_element_id( $page->getElements() ) : null;

		return null === $id ? self::WIDGET_ID : $page->getForm()->getId() . '_' . $id;
	}

	/**
	 * Locate an existing hCaptcha field, including inside nested groups.
	 *
	 * @param Quform_Element[] $elements Child elements.
	 * @return int|null
	 */
	private function native_element_id( array $elements ): ?int {
		foreach ( $elements as $element ) {
			$config = $element->config();

			if ( isset( $config['id'] ) && $this->is_hcaptcha_element( $config ) ) {
				return (int) $config['id'];
			}

			if ( $element instanceof Quform_Element_Container ) {
				$id = $this->native_element_id( $element->getElements() );

				if ( null !== $id ) {
					return $id;
				}
			}
		}

		return null;
	}

	/**
	 * Check if it is hCaptcha element.
	 *
	 * @param mixed $config Element config.
	 *
	 * @return bool
	 */
	private function is_hcaptcha_element( $config ): bool {
		return (
			isset( $config['type'], $config['provider'] ) &&
			'recaptcha' === $config['type'] &&
			'hcaptcha' === $config['provider']
		);
	}

	/**
	 * Get hCaptcha.
	 *
	 * @param int $form_id Form id.
	 *
	 * @return string
	 */
	private function get_hcaptcha( int $form_id ): string {
		HCaptcha::enqueue_form_upload();

		$args = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_id( $form_id ),
		];

		return HCaptcha::form( $args );
	}

	/**
	 * Get the widget identity for a Quform form.
	 *
	 * @param int $form_id Form ID.
	 *
	 * @return array
	 */
	private function get_id( int $form_id ): array {
		return [
			'source'  => HCaptcha::get_class_source( static::class ),
			'form_id' => $form_id,
		];
	}

	/**
	 * Retrieves the entry from the given form.
	 *
	 * @param Quform_Form $form The form object from which to retrieve entries.
	 *
	 * @return array Form entry data.
	 */
	private function get_entry( Quform_Form $form ): array {
		global $wpdb;

		$form_id     = $form->getId();
		$values      = $form->getValues();
		$this->entry = [
			'data'            => [],
			'email_addresses' => [],
			'expected_id'     => $this->get_id( $form_id ),
		];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated_at = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT updated_at FROM {$wpdb->prefix}quform_forms WHERE id = %d",
				$form_id
			)
		);

		if ( $updated_at ) {
			$this->entry['form_date_gmt'] = $updated_at;
		}

		// Add form data.
		foreach ( $values as $key => $value ) {
			$element = $form->getElement( $key );

			if ( ! $element ) {
				continue;
			}

			$this->get_element_content( $element, $value );
		}

		return EntryData::with_emails( $this->entry, $this->entry['email_addresses'] );
	}

	/**
	 * Retrieves the content of a form element based on its type and value.
	 *
	 * @param Quform_Element $element The form element.
	 * @param string|array   $value   Element value.
	 *
	 * @return void
	 */
	private function get_element_content( Quform_Element $element, $value ): void {
		$type  = (string) ( $element->config()['type'] ?? '' );
		$label = trim( (string) ( $element->config()['label'] ?? '' ) );
		$id    = (string) $element->getId();

		if ( 'email' === $type && is_string( $value ) ) {
			$this->entry['email_addresses'][] = trim( $value );
			if ( function_exists( 'idn_to_ascii' ) && defined( 'IDNA_NONTRANSITIONAL_TO_ASCII' ) ) {
				$flags                            = IDNA_USE_STD3_RULES | IDNA_CHECK_BIDI | IDNA_CHECK_CONTEXTJ | IDNA_NONTRANSITIONAL_TO_ASCII;
				$this->entry['email_addresses'][] = EntryData::ascii_mailbox( trim( $value ), $flags );
			}

			$this->entry['email'] = $value;
		}

		if ( ! EntryData::is_content_field_type( $type ) || EntryData::has_sensitive_field( $label, $id ) ) {
			return;
		}

		if ( 'name' === $type ) {
			$value               = implode( ' ', $value );
			$this->entry['name'] = $value;
		}

		$label = $label ?: $type;

		EntryData::add_field( $this->entry['data'], $label, $value, $id );
	}
}
