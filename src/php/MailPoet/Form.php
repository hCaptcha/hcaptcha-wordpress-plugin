<?php
/**
 * The Form class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\MailPoet;

use HCaptcha\DelayedScript\DelayedScript;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\FormSubmitTime;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use HCaptcha\Main;
use MailPoet\API\JSON\API as MailPoetAPI;
use MailPoet\API\JSON\Response;
use MailPoet\DI\ContainerWrapper;
use MailPoet\Form\Util\FieldNameObfuscator;
use MailPoet\Util\Helpers as MailPoetHelpers;

/**
 * Class Form.
 */
class Form {

	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_mailpoet';

	/**
	 * Nonce name.
	 */
	private const NONCE = 'hcaptcha_mailpoet_nonce';

	/**
	 * Script handle.
	 */
	private const HANDLE = 'hcaptcha-mailpoet';

	/**
	 * Form constructor.
	 */
	public function __construct() {
		$this->init_hooks();
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		add_filter( 'the_content', [ $this, 'the_content_filter' ], 20 );
		add_filter( 'mailpoet_form_widget_post_process', [ $this, 'the_content_filter' ], 10, 2 );
		add_filter( 'woocommerce_product_loop_end', [ $this, 'the_content_filter' ], 20 );
		add_action( 'wp_footer', [ $this, 'start_footer_buffer' ], 9 );
		add_action( 'wp_footer', [ $this, 'render_footer_forms' ], 11 );
		add_action( 'mailpoet_api_setup', [ $this, 'verify' ] );
		add_action( 'admin_post_mailpoet_subscription_form', [ $this, 'verify_admin_post' ], 0 );
		add_action( 'admin_post_nopriv_mailpoet_subscription_form', [ $this, 'verify_admin_post' ], 0 );
		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9, 0 );
	}

	/**
	 * Add hCaptcha to each MailPoet subscription form in the rendered markup.
	 *
	 * @param string|mixed $content Content.
	 * @param array        $context MailPoet rendering context.
	 *
	 * @return string
	 */
	public function the_content_filter( $content, array $context = [] ): string {
		$content = (string) $content;

		if ( false === strpos( $content, 'data[form_id]' ) ) {
			return $content;
		}

		// Only capture forms outside HTML comments and scripts.
		$pattern = '~<!--.*?-->|<script\b[^>]*>.*?</script\s*>|(<form\b[^>]*>.*?</form\s*>)~is';

		$output = preg_replace_callback( $pattern, [ $this, 'add_to_form' ], $content ) ?? $content;

		if ( 'iframe' === ( $context['form_type'] ?? '' ) && false !== strpos( $output, self::NONCE ) ) {
			$output .= $this->iframe_scripts();
		}

		return $output;
	}

	/**
	 * MailPoet prints jQuery in its own iframe head and never runs wp_footer().
	 *
	 * @return string
	 */
	private function iframe_scripts(): string {
		ob_start();
		hcaptcha()->print_footer_scripts();
		$timer = hcaptcha()->get( FormSubmitTime::class );

		if ( $timer instanceof FormSubmitTime ) {
			$timer->enqueue_scripts();
		}

		$this->enqueue_scripts( true );
		DelayedScript::print_observation_script();
		$handles = array_filter(
			[ Main::HANDLE, 'hcaptcha-fst', self::HANDLE ],
			static function ( string $handle ): bool {
				return wp_script_is( $handle );
			}
		);
		if ( $handles ) {
			wp_print_scripts( $handles );
		}

		return (string) ob_get_clean();
	}

	/**
	 * Insert one widget before the native subscription button.
	 *
	 * @param array $matches Full match and optional form capture.
	 * @return string
	 */
	private function add_to_form( array $matches ): string {
		if ( ! isset( $matches[1] ) ) {
			return $matches[0];
		}

		$form = $matches[1];

		if (
			preg_match( '~<h-captcha(?=[\s/>])|<(?:div|span)\b[^>]*\sclass\s*=\s*["\'](?:[^"\']*\s)?h-captcha(?=[\s"\'])~i', $form ) ||
			preg_match( '~<input\b[^>]*\sname\s*=\s*["\']' . HCaptcha::HCAPTCHA_WIDGET_ID . '["\']~i', $form ) ||
			! preg_match( '~<input\b(?=[^>]*\sname=["\']data\[form_id]["\'])[^>]*\svalue=["\'](\d+)["\']~i', $form, $id )
		) {
			return $form;
		}

		// Embedded forms may retain MailPoet's submit class but have a customized action.
		$native_form  = preg_match( '~^<form\b[^>]*\b(?:mailpoet_subscription_form|mailpoet_form)\b~i', $form );
		$submit_class = $native_form ? '' : '(?=[^>]*\sclass=["\'][^"\']*\bmailpoet_submit\b)';
		$submit_tag   = '~<(?:input|button)\b(?=[^>]*\stype=["\']submit["\'])' . $submit_class . '[^>]*>~i';

		if ( ! preg_match( $submit_tag, $form, $submit, PREG_OFFSET_CAPTURE ) ) {
			return $form;
		}

		$widget = HCaptcha::form(
			[
				'action' => self::ACTION,
				'name'   => self::NONCE,
				'id'     => $this->get_expected_id( (int) $id[1] ),
			]
		);

		return substr_replace( $form, $widget, $submit[0][1], 0 );
	}

	/**
	 * MailPoet prints automatic placements at wp_footer priority 10.
	 */
	public function start_footer_buffer(): void {
		ob_start();
	}

	/**
	 * Render footer forms before WordPress prints the scripts they need.
	 */
	public function render_footer_forms(): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Preserve the rendered footer HTML.
		echo $this->the_content_filter( ob_get_clean() );
	}

	/**
	 * Verify MailPoet captcha.
	 *
	 * @param MailPoetAPI $api MailPoet API instance.
	 *
	 * @return void
	 */
	public function verify( MailPoetAPI $api ): void {
		if ( ! self::verifies_ajax_request() ) {
			// Process frontend subscription ajax request only.
			return;
		}

		$error_message = API::verify( $this->get_entry() );

		if ( null === $error_message ) {
			return;
		}

		$code           = array_search( $error_message, hcap_get_error_messages(), true ) ?: 'fail';
		$error_response = $api->createErrorResponse( $code, $error_message, Response::STATUS_UNAUTHORIZED );

		$error_response->send();
	}

	/**
	 * Whether verify() checks hCaptcha for the current MailPoet AJAX request.
	 *
	 * @return bool
	 */
	public static function verifies_ajax_request(): bool {
		// Match the action selected by WordPress admin-ajax.php, including a query-string action.
		// Keep the raw selector: admin-ajax.php dispatches from this exact value.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$action = $_REQUEST['action'] ?? null;
		// MailPoet resolves this normalized name to its Subscribers endpoint class.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$endpoint = $_POST['endpoint'] ?? null;

		// MailPoet prefers mailpoet_method whenever it is set, even if its value is invalid.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$method_name = isset( $_POST['mailpoet_method'] ) ? 'mailpoet_method' : 'method';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$method = $_POST[ $method_name ] ?? null;

		return 'mailpoet' === $action &&
			is_string( $endpoint ) &&
			is_string( $method ) &&
			'subscribe' === trim( $method ) &&
			'Subscribers' === ucfirst( MailPoetHelpers::underscoreToCamelCase( trim( $endpoint ) ) );
	}

	/**
	 * Whether verify_admin_post() checks hCaptcha for the current admin-post request.
	 *
	 * @return bool
	 */
	public static function verifies_admin_post_request(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return Request::is_post() && self::is_native_admin_post_subscription( $_REQUEST['data'] ?? null );
	}

	/**
	 * Verify MailPoet's native admin-post subscription before its submission handler runs.
	 *
	 * @return void
	 * @noinspection ForgottenDebugOutputInspection
	 * @noinspection PhpUnreachableStatementInspection
	 */
	public function verify_admin_post(): void {
		// MailPoet accepts GET form data as a POST API action; retain its bare-GET redirect only.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$data = $_REQUEST['data'] ?? null;

		if ( ! Request::is_post() ) {
			if ( null !== $data ) {
				wp_die(
					esc_html__( 'Invalid request method.', 'hcaptcha-for-forms-and-more' ),
					esc_html__( 'hCaptcha error', 'hcaptcha-for-forms-and-more' ),
					[ 'response' => 405 ]
				);
			}

			return;
		}

		if ( ! self::is_native_admin_post_subscription( $data ) ) {
			return;
		}

		// WordPress gives POST precedence in $_REQUEST. Reject GET-only data on a POST.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! isset( $_POST['data'] ) || ! is_array( $_POST['data'] ) ) {
			wp_die(
				esc_html__( 'Invalid request.', 'hcaptcha-for-forms-and-more' ),
				esc_html__( 'hCaptcha error', 'hcaptcha-for-forms-and-more' ),
				[ 'response' => 403 ]
			);

			return; // For testing purposes.
		}

		$error_message = API::verify( $this->get_entry() );

		if ( null === $error_message ) {
			return;
		}

		wp_die(
			esc_html( $error_message ),
			esc_html__( 'hCaptcha error', 'hcaptcha-for-forms-and-more' ),
			[ 'response' => 403 ]
		);
	}

	/**
	 * Check the request shape that MailPoet's admin-post handler sends to subscribe().
	 *
	 * @param mixed $data Submitted form data.
	 * @return bool
	 */
	private static function is_native_admin_post_subscription( $data ): bool {
		if ( ! is_array( $data ) || ! $data || ( isset( $data['form_id'] ) && ! is_scalar( $data['form_id'] ) ) ) {
			return false;
		}

		// MailPoet prefers the alias whenever it is present.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$method_name = isset( $_REQUEST['mailpoet_method'] ) ? 'mailpoet_method' : 'method';
		$selectors   = [
			'endpoint'   => 'subscribers',
			$method_name => 'subscribe',
		];

		foreach ( $selectors as $name => $expected ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$value = $_REQUEST[ $name ] ?? null;

			if ( ! is_string( $value ) || trim( $value ) !== $expected ) {
				return false;
			}
		}

		foreach ( [ 'api_version', 'token' ] as $name ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$value = $_REQUEST[ $name ] ?? null;

			if ( ! is_string( $value ) || '' === trim( $value ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Enqueue MailPoet script.
	 *
	 * @param bool|mixed $iframe Whether MailPoet supplies jQuery in the iframe head.
	 *
	 * @return void
	 */
	public function enqueue_scripts( $iframe = false ): void {
		if ( ! hcaptcha()->form_shown ) {
			return;
		}

		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-mailpoet$min.js",
			$iframe ? [] : [ 'jquery' ],
			HCAPTCHA_VERSION,
			true
		);
	}

	/**
	 * Get expected hCaptcha widget id.
	 *
	 * @param int $form_id Form id.
	 *
	 * @return array
	 */
	private function get_expected_id( int $form_id ): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => $form_id,
		];
	}

	/**
	 * Get entry.
	 *
	 * @return array
	 */
	private function get_entry(): array {
		global $wpdb;

		$data = (array) Request::filter_input( INPUT_POST, 'data' );

		// MailPoet casts this selector before sanitizing subscription field values.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Mirror the native scalar form selector; it is cast below.
		$raw_id     = $_POST['data']['form_id'] ?? 0;
		$form_id    = is_scalar( $raw_id ) ? (int) $raw_id : 0;
		$fields     = [];
		$obfuscator = ContainerWrapper::getInstance()->get( FieldNameObfuscator::class );

		foreach ( $data as $key => $value ) {
			if ( strpos( $key, 'form_field_' ) !== 0 ) {
				continue;
			}

			$name     = $obfuscator->deobfuscate( $key );
			$fields[] = [
				'name'  => $name,
				'value' => $value,
				'id'    => $key,
			];
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated_at = $wpdb->get_var(
			$wpdb->prepare( "SELECT updated_at FROM {$wpdb->prefix}mailpoet_forms WHERE id = %d", $form_id )
		);

		$entry = [
			'nonce_name'         => self::NONCE,
			'nonce_action'       => self::ACTION,
			'h-captcha-response' => Request::filter_input( INPUT_POST, 'h-captcha-response' ) ?? '',
			'form_date_gmt'      => $updated_at,
			'data'               => [],
			'expected_id'        => $this->get_expected_id( $form_id ),
		];

		foreach ( $fields as $field ) {
			$type  = $field['name'];
			$value = $field['value'];

			if ( EntryData::is_sensitive_field( (string) $type ) ) {
				continue;
			}

			if ( 'email' === $type ) {
				$entry['data']['email'] = $value;
			}

			EntryData::add_field( $entry['data'], (string) $type, $value, (string) $field['id'] );
		}

		return EntryData::with_emails( $entry, [ $entry['data']['email'] ?? '' ] );
	}
}
