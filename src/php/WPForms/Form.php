<?php
/**
 * The Form class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
/** @noinspection PhpUndefinedFunctionInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\WPForms;

use Exception;
use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use WPForms\Vendor\TrueBV\Punycode;

/**
 * Class Form.
 */
class Form {

	/**
	 * Nonce action.
	 */
	public const ACTION = 'hcaptcha_wpforms';

	/**
	 * Nonce name.
	 */
	public const NAME = 'hcaptcha_wpforms_nonce';

	/**
	 * Script handle.
	 */
	private const HANDLE = 'hcaptcha-wpforms';

	/**
	 * Whether hCaptcha should be auto-added to any form.
	 *
	 * @var bool
	 */
	private bool $mode_auto = false;

	/**
	 * Whether hCaptcha can be embedded into form in the WPForms form editor.
	 * WPForms settings are blocked in this case.
	 *
	 * @var bool
	 */
	private bool $mode_embed = false;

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
	protected function init_hooks(): void {
		if ( ! function_exists( 'wpforms' ) ) {
			return;
		}

		$this->mode_auto  = hcaptcha()->settings()->is( 'wpforms_status', 'form' );
		$this->mode_embed =
			hcaptcha()->settings()->is( 'wpforms_status', 'embed' ) &&
			$this->is_wpforms_provider_hcaptcha();

		if ( ! $this->mode_auto && ! $this->mode_embed ) {
			return;
		}

		if ( $this->mode_embed ) {
			add_filter(
				'wpforms_admin_settings_captcha_enqueues_disable',
				[ $this, 'wpforms_admin_settings_captcha_enqueues_disable' ]
			);
			add_filter( 'hcap_print_hcaptcha_scripts', [ $this, 'hcap_print_hcaptcha_scripts' ], 0 );
			add_filter( 'wpforms_settings_fields', [ $this, 'wpforms_settings_fields' ], 10, 2 );
		}

		add_action( 'wp_head', [ $this, 'print_inline_styles' ], 20 );
		add_action( 'wpforms_wp_footer', [ $this, 'block_assets_recaptcha' ], 0 );

		add_action( 'wpforms_frontend_output', [ $this, 'wpforms_frontend_output' ], 19, 5 );
		add_filter( 'wpforms_process_captcha_providers', [ $this, 'wpforms_process_captcha_providers' ] );
		add_filter( 'secure_auth_redirect', [ $this, 'verify_richtext_upload' ], 0 );
		add_action( 'wpforms_process_before', [ $this, 'defer_richtext_cleanup' ], 0, 2 );
		add_action( 'wpforms_process', [ $this, 'verify' ], 10, 3 );
		foreach ( [ 'wpforms_upload_chunk_init', 'wpforms_upload_chunk', 'wpforms_file_chunks_uploaded' ] as $action ) {
			add_action( 'wp_ajax_' . $action, [ $this, 'verify_upload' ], 0 );
			add_action( 'wp_ajax_nopriv_' . $action, [ $this, 'verify_upload' ], 0 );
		}
		foreach ( [ 'wpforms_paypal_commerce_create_order', 'wpforms_paypal_commerce_create_subscription', 'wpforms_paypal_commerce_subscription_processor_create' ] as $action ) {
			add_action( 'wp_ajax_' . $action, [ $this, 'verify_payment' ], 0 );
			add_action( 'wp_ajax_nopriv_' . $action, [ $this, 'verify_payment' ], 0 );
		}

		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
	}

	/**
	 * Action that fires during form entry processing after initial field validation.
	 *
	 * @link         https://wpforms.com/developers/wpforms_process/
	 *
	 * @param array|mixed $fields    Sanitized entry field: values/properties.
	 * @param array       $entry     Original $_POST global.
	 * @param array       $form_data Form data and settings.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function verify( $fields, array $entry, array $form_data ): void {
		$fields = (array) $fields;

		if ( ! $this->process_hcaptcha( $form_data ) ) {
			return;
		}

		$wpforms_error_message = '';

		if ( ! $this->mode_embed && $this->form_has_hcaptcha( $form_data ) ) {
			$this->use_wpforms_settings();

			$wpforms_error_message = wpforms_setting( 'hcaptcha-fail-msg' );
		}

		$error_message = API::verify( $this->get_entry( $entry, $form_data, $fields ) );

		if ( null !== $error_message ) {
			wpforms()->obj( 'process' )->errors[ $form_data['id'] ]['footer'] = $wpforms_error_message ?: $error_message;
		}
	}

	/**
	 * Verify an independent proof before PayPal creates an order or subscription for the protected form.
	 *
	 * @return void
	 */
	public function verify_payment(): void {
		// Match the native saved-form lookup before its priority-ten payment callback.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Native fields are normalized by get_entry(); verification includes the widget nonce.
		$submitted = isset( $_POST['wpforms'] ) && is_array( $_POST['wpforms'] ) ? wp_unslash( $_POST['wpforms'] ) : [];
		$form_id   = absint( $submitted['id'] ?? 0 );
		$form_data = wpforms()->obj( 'form' )->get( $form_id, [ 'content_only' => true ] );

		if ( ! is_array( $form_data ) || ! $this->process_hcaptcha( $form_data ) ) {
			return;
		}

		if ( ! $this->mode_embed && $this->form_has_hcaptcha( $form_data ) ) {
			$this->use_wpforms_settings();
		}
		$entry             = $this->get_entry( $submitted, $form_data );
		$entry['keep_fst'] = true;
		$error             = API::verify( $entry );

		if ( null !== $error ) {
			wp_send_json_error( $error, 403 );
		}
	}

	/**
	 * Replace only native CAPTCHA verification for forms handled by this integration.
	 * Keep WPForms' independent submission-time and spam checks active.
	 *
	 * @param array|mixed $providers Native CAPTCHA providers.
	 *
	 * @return array
	 */
	public function wpforms_process_captcha_providers( $providers ): array {
		$providers = (array) $providers;

		$process   = wpforms()->obj( 'process' );
		$form_data = is_object( $process ) ? ( $process->form_data ?? null ) : null;

		if ( ! is_array( $form_data ) || ! $this->process_hcaptcha( $form_data ) ) {
			return $providers;
		}

		$captcha_settings = wpforms_get_captcha_settings();
		$provider         = $captcha_settings['provider'] ?? '';

		unset( $providers[ $provider ] );

		return $providers;
	}

	/**
	 * Print inline styles.
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 */
	public function print_inline_styles(): void {
		/* language=CSS */
		$css = '
	div.wpforms-container-full .wpforms-form .h-captcha {
		position: relative;
		display: block;
		margin-bottom: 0;
		padding: 0;
		clear: both;
	}

	div.wpforms-container-full .wpforms-form .h-captcha[data-size="normal"] {
		width: 302px;
		height: 76px;
	}
	
	div.wpforms-container-full .wpforms-form .h-captcha[data-size="compact"] {
		width: 158px;
		height: 138px;
	}
	
	div.wpforms-container-full .wpforms-form .h-captcha[data-size="invisible"] {
		display: none;
	}

	div.wpforms-container-full .wpforms-form .h-captcha iframe {
		position: relative;
	}
';

		HCaptcha::css_display( $css );
	}

	/**
	 * Lock the hCaptcha keys in WPForms settings.
	 *
	 * @param array|mixed $fields Fields.
	 * @param string      $view   View name.
	 *
	 * @return array
	 */
	public function wpforms_settings_fields( $fields, string $view ): array {
		$fields = (array) $fields;

		if ( 'captcha' !== $view ) {
			return $fields;
		}

		// WPForms clears the site key if the browser omits it from the submission.
		$inputs      = [
			'hcaptcha-site-key'   => 'readonly',
			'hcaptcha-secret-key' => 'disabled',
		];
		$search      = [
			'class="wpforms-setting-field',
			'<input ',
		];
		$notice      = HCaptcha::get_hcaptcha_plugin_notice();
		$label       = $notice['label'];
		$description = $notice['description'];

		foreach ( $inputs as $input => $attribute ) {
			if ( ! isset( $fields[ $input ] ) ) {
				continue;
			}

			$replace = [
				'style="opacity: 0.4;" ' . $search[0],
				$search[1] . $attribute . ' ',
			];

			$fields[ $input ] = str_replace( $search, $replace, $fields[ $input ] );
		}

		if ( isset( $fields['hcaptcha-heading'] ) ) {
			$notice_content = '
<div
		id="wpforms-setting-row-hcaptcha-heading"
		class="wpforms-setting-row wpforms-setting-row-content wpforms-clear section-heading specific-note">
	<span class="wpforms-setting-field">
		<div class="wpforms-specific-note-wrap">
			<div class="wpforms-specific-note-lightbulb">
				<svg viewBox="0 0 14 20">
					<path d="M3.75 17.97c0 .12 0 .23.08.35l.97 1.4c.12.2.32.28.51.28H8.4c.2 0 .39-.08.5-.27l.98-1.41c.04-.12.08-.23.08-.35v-1.72H3.75v1.72Zm3.13-5.47c.66 0 1.25-.55 1.25-1.25 0-.66-.6-1.25-1.26-1.25-.7 0-1.25.59-1.25 1.25 0 .7.55 1.25 1.25 1.25Zm0-12.5A6.83 6.83 0 0 0 0 6.88c0 1.75.63 3.32 1.68 4.53.66.74 1.68 2.3 2.03 3.59H5.6c0-.16 0-.35-.08-.55-.2-.7-.86-2.5-2.42-4.25a5.19 5.19 0 0 1-1.21-3.32c-.04-2.86 2.3-5 5-5 2.73 0 5 2.26 5 5 0 1.2-.47 2.38-1.26 3.32a11.72 11.72 0 0 0-2.42 4.25c-.07.2-.07.35-.07.55H10a10.56 10.56 0 0 1 2.03-3.6A6.85 6.85 0 0 0 6.88 0Zm-.4 8.75h.75c.3 0 .58-.23.62-.55l.5-3.75a.66.66 0 0 0-.62-.7H5.98a.66.66 0 0 0-.63.7l.5 3.75c.05.32.32.55.63.55Z"></path>
				</svg>
			</div>
			<div class="wpforms-specific-note-content">
				<p><strong>' . $label . '</strong></p>
				<p>' . $description . '</p>
			</div>
		</div>
	</span>
</div>
';

			$fields['hcaptcha-heading'] .= $notice_content;
		}

		if ( isset( $fields['captcha-preview'] ) ) {
			$fields['captcha-preview'] = preg_replace(
				'#<div class="wpforms-captcha wpforms-captcha-hcaptcha".+?</div>#',
				HCaptcha::form(),
				$fields['captcha-preview']
			);
		}

		return $fields;
	}

	/**
	 * Filter whether to print hCaptcha scripts.
	 *
	 * @param bool|mixed $status Status.
	 *
	 * @return bool
	 */
	public function hcap_print_hcaptcha_scripts( $status ): bool {
		return $this->is_wpforms_hcaptcha_settings_page() || $status;
	}

	/**
	 * Disable enqueuing wpforms hCaptcha.
	 *
	 * @param bool|mixed $status Status.
	 *
	 * @return bool
	 */
	public function wpforms_admin_settings_captcha_enqueues_disable( $status ): bool {
		return $this->is_wpforms_hcaptcha_settings_page() || $status;
	}

	/**
	 * Block recaptcha assets on the frontend.
	 *
	 * @return void
	 */
	public function block_assets_recaptcha(): void {
		if ( ! $this->mode_auto && ! $this->is_wpforms_provider_hcaptcha() ) {
			return;
		}

		$captcha = wpforms()->obj( 'captcha' );

		if ( ! $captcha ) {
			// @codeCoverageIgnoreStart
			return;
			// @codeCoverageIgnoreEnd
		}

		remove_action( 'wpforms_wp_footer', [ $captcha, 'assets_recaptcha' ] );
	}

	/**
	 * Output embedded hCaptcha.
	 *
	 * @param array|mixed $form_data   Form data and settings.
	 * @param null        $deprecated  Deprecated in v1.3.7, previously was $form object.
	 * @param bool        $title       Whether to display form title.
	 * @param bool        $description Whether to display form description.
	 * @param array       $errors      List of all errors filled in WPForms_Process::process().
	 *
	 * @noinspection HtmlUnknownAttribute
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function wpforms_frontend_output( $form_data, $deprecated, bool $title, bool $description, array $errors ): void {
		$form_data = (array) $form_data;

		if ( ! $this->process_hcaptcha( $form_data ) ) {
			return;
		}

		if ( $this->mode_embed || $this->mode_auto ) {
			$captcha = wpforms()->obj( 'captcha' );

			if ( $captcha ) {
				// Block the native CAPTCHA output on forms protected by this plugin.
				remove_action( 'wpforms_frontend_output', [ $captcha, 'recaptcha' ], 20 );
			}

			$this->show_hcaptcha( $form_data );

			return;
		}
	}

	/**
	 * Enqueue scripts.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		if ( ! hcaptcha()->form_shown ) {
			return;
		}

		HCaptcha::enqueue_form_upload();
		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-wpforms$min.js",
			[ 'jquery', 'hcaptcha' ],
			HCAPTCHA_VERSION,
			true
		);
	}

	/**
	 * Show hCaptcha.
	 *
	 * @param array $form_data Form data and settings.
	 *
	 * @return void
	 * @noinspection HtmlUnknownAttribute
	 */
	private function show_hcaptcha( array $form_data ): void {
		$frontend_obj = wpforms()->obj( 'frontend' );

		if ( ! $frontend_obj ) {
			// @codeCoverageIgnoreStart
			return;
			// @codeCoverageIgnoreEnd
		}

		$args = [
			'action' => self::ACTION,
			'name'   => self::NAME,
			'id'     => $this->get_expected_id( (int) $form_data['id'] ),
		];

		if ( ! $this->mode_embed && $this->form_has_hcaptcha( $form_data ) ) {
			$args['theme'] = 'light';
			$site_key      = wpforms_get_captcha_settings()['site_key'] ?? '';

			if ( '' !== $site_key ) {
				$args['widget_params']['sitekey'] = $site_key;
			}
		}

		printf(
			'<div class="wpforms-recaptcha-container wpforms-is-hcaptcha" %s>',
			$frontend_obj->pages ? 'style="display:none;"' : ''
		);

		HCaptcha::form_display( $args );

		echo '</div>';
	}

	/**
	 * Whether form has hCaptcha.
	 *
	 * @param array $form_data Form data and settings.
	 *
	 * @return bool
	 */
	private function form_has_hcaptcha( array $form_data ): bool {
		$captcha_settings = wpforms_get_captcha_settings();
		$provider         = $captcha_settings['provider'] ?? '';

		if ( 'hcaptcha' !== $provider ) {
			return false;
		}

		// Check that the CAPTCHA is configured for the specific form.
		$recaptcha = $form_data['settings']['recaptcha'] ?? '';

		return '1' === $recaptcha;
	}

	/**
	 * Check if the current page is wpforms captcha settings page and the current provider is hCaptcha.
	 *
	 * @return bool
	 */
	private function is_wpforms_hcaptcha_settings_page(): bool {
		if ( ! function_exists( 'get_current_screen' ) || ! is_admin() ) {
			return false;
		}

		$screen = get_current_screen();
		$id     = $screen->id ?? '';

		if ( 'wpforms_page_wpforms-settings' !== $id ) {
			return false;
		}

		return $this->is_wpforms_provider_hcaptcha();
	}

	/**
	 * Check if the current captcha provider is hCaptcha.
	 *
	 * @return bool
	 */
	private function is_wpforms_provider_hcaptcha(): bool {
		$captcha_settings = wpforms_get_captcha_settings();
		$provider         = $captcha_settings['provider'] ?? '';

		return 'hcaptcha' === $provider;
	}

	/**
	 * Process hCaptcha in the form.
	 * Returns true if the form has hCaptcha or hCaptcha will be auto-added.
	 *
	 * @param array $form_data Form data.
	 *
	 * @return bool
	 */
	protected function process_hcaptcha( array $form_data ): bool {
		return (
			$this->mode_auto ||
			( $this->mode_embed && $this->form_has_hcaptcha( $form_data ) )
		);
	}

	/**
	 * Use WPForms keys for verification.
	 *
	 * @return void
	 */
	private function use_wpforms_settings(): void {
		$captcha_settings = wpforms_get_captcha_settings();
		$site_key         = $captcha_settings['site_key'] ?? '';
		$secret_key       = $captcha_settings['secret_key'] ?? '';

		add_filter(
			'hcap_site_key',
			static function () use ( $site_key ) {
				return $site_key;
			}
		);

		add_filter(
			'hcap_secret_key',
			static function () use ( $secret_key ) {
				return $secret_key;
			}
		);
	}

	/**
	 * Get entry.
	 *
	 * @param array $wpforms_entry WPForms entry.
	 * @param array $form_data     Form data.
	 * @param array $fields        Native formatted fields.
	 *
	 * @return array
	 */
	private function get_entry( array $wpforms_entry, array $form_data, array $fields = [] ): array {
		$post   = get_post( $wpforms_entry['id'] );
		$entry  = [
			'nonce_name'    => self::NAME,
			'nonce_action'  => self::ACTION,
			'form_date_gmt' => $post->post_modified_gmt ?? null,
			'expected_id'   => $this->get_expected_id( (int) $form_data['id'] ),
			'data'          => [],
		];
		$emails = [];

		foreach ( $form_data['fields'] as $id => $field ) {
			if ( ! array_key_exists( $id, $wpforms_entry['fields'] ?? [] ) ) {
				continue;
			}

			$this->add_email( $emails, $field, $fields[ $id ]['value'] ?? $wpforms_entry['fields'][ $id ] );

			$this->add_entry_field( $entry, $field, $wpforms_entry['fields'][ $id ], (string) $id );
		}

		$entry = EntryData::with_emails( $entry, $emails );
		unset( $entry['email'] );

		if ( isset( $entry['data']['email'] ) ) {
			$entry['email'] = $entry['data']['email'];
		}

		return $entry;
	}

	/**
	 * Collect the primary native email before filtering generic field metadata.
	 *
	 * @param array $emails Email addresses.
	 * @param array $field  Saved field settings.
	 * @param mixed $value  Native formatted value or submitted primary value.
	 *
	 * @return void
	 */
	private function add_email( array &$emails, array $field, $value ): void {
		if ( 'email' !== ( $field['type'] ?? '' ) ) {
			return;
		}

		$value = is_array( $value ) ? ( $value['primary'] ?? '' ) : $value;

		if ( is_string( $value ) ) {
			$emails[] = $this->normalize_email( sanitize_text_field( $value ) );
		}
	}

	/**
	 * Match native WPForms international domain validation for email policy.
	 *
	 * @param string $email Native formatted email.
	 *
	 * @return string
	 */
	private function normalize_email( string $email ): string {
		$parts = explode( '@', $email, 2 );

		if ( ! class_exists( '\WPForms\Vendor\TrueBV\Punycode' ) || 2 !== count( $parts ) ) {
			return $email;
		}

		try {
			$punycode = new Punycode();

			return $parts[0] . '@' . $punycode->encode( $parts[1] );
		} catch ( Exception $exception ) {
			return '';
		}
	}

	/**
	 * Add one submitted WPForms field to the anti-spam entry.
	 *
	 * @param array  $entry Entry data.
	 * @param array  $field Field settings.
	 * @param mixed  $value Submitted value.
	 * @param string $id    Field identifier.
	 *
	 * @return void
	 */
	private function add_entry_field( array &$entry, array $field, $value, string $id ): void {
		$type  = (string) ( $field['type'] ?? '' );
		$label = (string) ( $field['label'] ?? '' );
		$name  = (string) ( $field['name'] ?? '' );

		if ( ! EntryData::is_content_field_type( $type ) || EntryData::has_sensitive_field( $label, $name, $id ) ) {
			return;
		}

		if ( 'name' === $type ) {
			$entry['name'] = $value;
		}

		if ( 'email' === $type ) {
			$entry['email'] = $value;
		}

		EntryData::add_field( $entry['data'], $label ?: $name ?: $type, $value, $id );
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
			'source'  => HCaptcha::get_class_source( static::class ),
			'form_id' => $form_id,
		];
	}

	/** Authorize the native file before WPForms creates metadata or writes chunks. */
	public function verify_upload(): void {
		$stage = preg_replace( '/^wp_ajax_(?:nopriv_)?/', '', current_action() );
		// Match the native form and field lookups before evaluating embed settings.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$form_id = intval( $_POST['form_id'] ?? 0 );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$field_id = absint( $_POST['field_id'] ?? 0 );
		$uuid     = Request::filter_input( INPUT_POST, 'dzuuid' );
		$size     = (int) Request::filter_input( INPUT_POST, 'dztotalfilesize' );
		$offset   = (int) Request::filter_input( INPUT_POST, 'dzchunkbyteoffset' );

		$form = wpforms()->obj( 'form' )->get( $form_id, [ 'content_only' => true ] );
		if ( ! is_array( $form ) || ! $this->process_hcaptcha( $form ) ) {
			return;
		}

		if ( 'wpforms_upload_chunk_init' === $stage ) {
			if ( ! $this->mode_embed && $this->form_has_hcaptcha( $form ) ) {
				$this->use_wpforms_settings();
			}
			$error = API::verify_upload( self::NAME, self::ACTION, $this->get_expected_id( $form_id ) );
			if ( null !== $error ) {
				wp_send_json_error( $error, 403 );
				return;
			}
		} elseif ( 'wpforms_upload_chunk' === $stage ) {
			$size = $this->chunk_bytes();
		}

		$settings = (array) ( $form['fields'][ $field_id ] ?? [] );

		if ( ! is_string( $uuid ) || ! Upload::allow( $form_id, $field_id, $uuid, $stage, $size, $offset, $settings ) ) {
			wp_send_json_error( __( 'Upload expired or upload limit reached. Please try again later.', 'hcaptcha-for-forms-and-more' ), 403 );
		}
	}

	/** Use the byte count supplied by PHP for the single uploaded chunk. */
	private function chunk_bytes(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified against the upload grant.
		$file = 1 === count( $_FILES ) ? current( $_FILES ) : [];

		return is_int( $file['size'] ?? null ) ? $file['size'] : 0;
	}

	/**
	 * Check Rich Text media before WPForms handles the async upload.
	 *
	 * @param bool $secure Whether to use a secure authentication redirect.
	 *
	 * @return bool
	 */
	public function verify_richtext_upload( $secure ) {
		if ( ! isset( $_FILES['async-upload'], $_POST['post_id'], $_POST['action'], $_POST['_wpnonce'] ) ||
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.NonceVerification.Missing -- WPForms runs sanitize_key on slashed selectors.
			'upload-attachment' !== sanitize_key( $_POST['action'] ) ||
			! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ), 'media-form' )
		) {
			return $secure;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Keep the exact digit sequence consumed by WPForms.
		$post_id = sanitize_key( $_POST['post_id'] );

		if ( 0 !== strpos( $post_id, 'wpforms-' ) || ! preg_match( '/\d+/', $post_id, $matches ) ) {
			return $secure;
		}

		$id = (int) $matches[0];

		// The entry screen in the admin has the same editor, but no widget.
		if ( wpforms_current_user_can( 'edit_entries_form_single', $id ) ) {
			return $secure;
		}

		$post = wpforms()->obj( 'form' )->get( $id, [ 'cap' => false ] );
		$form = $post ? wpforms_decode( $post->post_content ) : [];

		if ( ! $form || ! $this->process_hcaptcha( $form ) ) {
			return $secure;
		}

		if ( ! $this->mode_embed && $this->form_has_hcaptcha( $form ) ) {
			$this->use_wpforms_settings();
		}

		$error = API::verify_upload( self::NAME, self::ACTION, $this->get_expected_id( $id ) );

		if ( null !== $error ) {
			// The WordPress uploader shows a message only from a successful response.
			wp_send_json_error( [ 'message' => $error ] );
		}

		return $secure;
	}

	/**
	 * Preserve the native orphan cleanup task until a protected entry is saved.
	 *
	 * @param array $entry     Submitted entry.
	 * @param array $form_data Saved form definition.
	 */
	public function defer_richtext_cleanup( $entry, $form_data ): void {
		global $wp_filter;

		if ( ! $this->process_hcaptcha( $form_data ) ) {
			return;
		}

		// WPForms Pro registers its field instance directly on this action.
		foreach ( $wp_filter['wpforms_process_before']->callbacks[10] ?? [] as $hook ) {
			$callback = $hook['function'];

			if ( ! is_array( $callback ) || 'process_submitted_images' !== $callback[1] ||
				! $callback[0] instanceof \WPForms\Pro\Forms\Fields\Richtext\Field
			) {
				continue;
			}

			remove_action( 'wpforms_process_before', $callback );

			$keep_images = static function ( $fields, $submitted, $form ) use ( $callback ) {
				$callback( $submitted, $form );
			};

			// An entry stored as spam is saved, but not completed. WPForms before 1.7.7 reports only the completion.
			add_action( 'wpforms_process_entry_saved', $keep_images, 10, 3 );
			add_action( 'wpforms_process_complete', $keep_images, 10, 3 );
		}
	}
}
