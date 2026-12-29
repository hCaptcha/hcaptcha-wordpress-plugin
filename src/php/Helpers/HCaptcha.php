<?php
/**
 * HCaptcha class file.
 *
 * @package hcaptcha-wp
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */
/** @noinspection PhpUndefinedNamespaceInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\Helpers;

use HCaptcha\Helpers\Minify\CSS;
use HCaptcha\Helpers\Minify\JS;
use HCaptcha\Settings\General;
use HCaptcha\Settings\Integrations;
use HCaptcha\Settings\SettingsStorage;
use WP_Error;

/**
 * Class HCaptcha.
 */
class HCaptcha {
	/**
	 * Count applications of a filter.
	 *
	 * @deprecated 5.7.0 Use did_filter() instead.
	 *
	 * @param string $hook_name Filter name.
	 *
	 * @return int
	 */
	public static function did_filter( string $hook_name ): int {
		_deprecated_function( __METHOD__, '5.7.0', 'did_filter' );

		return did_filter( $hook_name );
	}


	/**
	 * API delayed widget class.
	 */
	public const HCAPTCHA_API_DELAYED_CLASS = 'hcaptcha-api-delayed';

	/**
	 * Widget id.
	 */
	public const HCAPTCHA_WIDGET_ID = 'hcaptcha-widget-id';

	/**
	 * Signature prefix.
	 */
	public const HCAPTCHA_SIGNATURE = 'hcaptcha-signature';

	/**
	 * Default widget id.
	 *
	 * @var array
	 */
	private static array $default_id = [
		'source'  => [],
		'form_id' => 0,
	];

	/**
	 * Optional hCaptcha widget parameter names.
	 */
	private const OPTIONAL_WIDGET_PARAMS = [
		'hl',
		'tabindex',
		'callback',
		'expired-callback',
		'chalexpired-callback',
		'open-callback',
		'close-callback',
		'error-callback',
		'orientation',
	];

	/**
	 * Optional string hCaptcha widget parameter names.
	 */
	private const STRING_WIDGET_PARAMS = [
		'hl',
		'callback',
		'expired-callback',
		'chalexpired-callback',
		'open-callback',
		'close-callback',
		'error-callback',
	];

	/**
	 * Get hCaptcha form.
	 *
	 * @param array $args Arguments.
	 *
	 * @return string
	 */
	public static function form( array $args = [] ): string {
		ob_start();
		self::form_display( $args );

		return (string) ob_get_clean();
	}

	/**
	 * Display hCaptcha form.
	 *
	 * @param array $args Arguments.
	 */
	public static function form_display( array $args = [] ): void {
		$settings = hcaptcha()->settings();

		if ( ! $settings ) {
			// @codeCoverageIgnoreStart
			return;
			// @codeCoverageIgnoreEnd
		}

		$hcaptcha_site_key = $settings->get_site_key();
		$hcaptcha_force    = $settings->is_on( 'force' );
		$hcaptcha_theme    = $settings->get_theme() ?: 'light';
		$hcaptcha_size     = $settings->get( 'size' ) ?: 'normal';

		$args = wp_parse_args(
			$args,
			[
				'action'        => '', // Action name for wp_nonce_field.
				'name'          => '', // Nonce name for wp_nonce_field.
				'sign'          => '', // Signature group.
				'auto'          => self::default_auto( $args ), // Legacy default for AJAX callers.
				'ajax'          => false, // Whether a form is submitted via AJAX.
				'force'         => $hcaptcha_force, // Whether to execute hCaptcha widget before submitting (like for invisible).
				'theme'         => $hcaptcha_theme, // The hCaptcha theme.
				'size'          => $hcaptcha_size, // The hCaptcha widget size.
				'widget_params' => [], // Additional documented hCaptcha render parameters.
				/**
				 * The hCaptcha widget id.
				 * Example of id:
				 * [
				 *   'source'  => ['gravityforms/gravityforms.php'],
				 *   'form_id' => 23
				 * ]
				 */
				'id'            => [],
				'protect'       => true, // Protection status. When true, hCaptcha should be added.
				'mandatory'     => false, // Render the challenge when the verifier cannot bind a per-form exemption.
				'nonce_referer' => true, // Add nonce referer by default.
			]
		);

		/**
		 * Filters the hCaptcha form arguments.
		 *
		 * @param array $args The hCaptcha form arguments.
		 */
		$args = (array) apply_filters( 'hcap_form_args', $args );

		$args = self::validate_args( $args );

		/**
		 * Register hCaptcha form.
		 *
		 * @param array $args The hCaptcha form arguments.
		 */
		do_action( 'hcap_register_form', $args );

		self::display_widget( $args['id'] );

		if ( $args['sign'] ) {
			do_action( 'hcap_signature_' . $args['sign'], $args );
		}

		hcaptcha()->form_shown = true;

		if ( ! self::should_render_challenge( $args ) ) {
			return;
		}

		$hcaptcha_classes = self::get_hcaptcha_classes();
		$widget_params    = self::get_widget_params( $args, $hcaptcha_site_key );

		?>
		<h-captcha
			class="<?php echo esc_attr( implode( ' ', $hcaptcha_classes ) ); ?>"
			data-sitekey="<?php echo esc_attr( $widget_params['sitekey'] ); ?>"
			data-theme="<?php echo esc_attr( $widget_params['theme'] ); ?>"
			data-size="<?php echo esc_attr( $widget_params['size'] ); ?>"<?php self::display_optional_widget_params( $widget_params ); ?>
			data-auto="<?php echo $args['auto'] ? 'true' : 'false'; ?>"
			data-ajax="<?php echo $args['ajax'] ? 'true' : 'false'; ?>"
			data-force="<?php echo $args['force'] ? 'true' : 'false'; ?>">
		</h-captcha>
		<?php

		self::display_invisible_disclosure( $args, $widget_params );

		if ( ! empty( $args['action'] ) && ! empty( $args['name'] ) ) {
			wp_nonce_field( $args['action'], $args['name'], $args['nonce_referer'] );
		}

		self::honeypot_display( self::get_honeypot_override( $args ) );
	}

	/**
	 * Insert the widget before the matches of a pattern.
	 *
	 * The nonce field of the widget has the page address. As a replacement string of preg_replace(), it could refer
	 * to the matched markup with $0 or $1 and break the quotes of the field.
	 *
	 * @param string $pattern  Pattern of the markup that follows the widget.
	 * @param string $hcaptcha Widget markup.
	 * @param string $content  Form markup.
	 * @param int    $limit    Maximum number of insertions, -1 for no limit.
	 *
	 * @return string
	 */
	public static function insert_before( string $pattern, string $hcaptcha, string $content, int $limit = -1 ): string {
		$output = preg_replace_callback(
			$pattern,
			static function ( array $matches ) use ( $hcaptcha ): string {
				return $hcaptcha . $matches[0];
			},
			$content,
			$limit
		);

		return $output ?? $content;
	}

	/**
	 * Match rendering to whether the verifier can honor a per-form exemption.
	 *
	 * @param array $args Validated form arguments.
	 *
	 * @return bool
	 */
	private static function should_render_challenge( array $args ): bool {
		if ( ! $args['protect'] && ! $args['mandatory'] ) {
			return false;
		}

		/**
		 * Filters the protection status of a form.
		 *
		 * @param bool       $value   The protection status of a form.
		 * @param string[]   $source  The source of the form (plugin, theme, WordPress Core).
		 * @param int|string $form_id Form id.
		 */
		$protect = apply_filters( 'hcap_protect_form', true, $args['id']['source'], $args['id']['form_id'] );

		return $args['mandatory'] || $protect;
	}

	/**
	 * Get a honeypot override from form arguments.
	 *
	 * @param array $args Form arguments.
	 *
	 * @return bool|null
	 */
	private static function get_honeypot_override( array $args ): ?bool {
		return $args['honeypot'] ?? ( self::allow_honeypot_and_fst( $args['id'] ) ? null : false );
	}

	/**
	 * Get hCaptcha widget classes.
	 *
	 * @return string[]
	 */
	private static function get_hcaptcha_classes(): array {
		$classes = [ 'h-captcha' ];

		if ( '' !== hcaptcha()->get_delay_api_event() ) {
			$classes[] = self::HCAPTCHA_API_DELAYED_CLASS;
		}

		return $classes;
	}

	/**
	 * Preserve the old auto default when a caller specifies only ajax.
	 *
	 * @param array $args Form arguments.
	 *
	 * @return bool
	 */
	private static function default_auto( array $args ): bool {
		return filter_var( $args['ajax'] ?? false, FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Validate hCaptcha form arguments.
	 *
	 * @param array $args Arguments.
	 *
	 * @return array
	 */
	private static function validate_args( array $args ): array {
		$settings = hcaptcha()->settings();

		if ( ! $settings ) {
			// @codeCoverageIgnoreStart
			return $args;
			// @codeCoverageIgnoreEnd
		}

		$hcaptcha_theme = $settings->get_theme();
		$hcaptcha_size  = $settings->get( 'size' );
		$bg             = $settings->get_custom_theme_background();

		$allowed_themes = [ 'light', 'dark', 'auto' ];
		$allowed_sizes  = [ 'normal', 'compact', 'invisible' ];

		$args['action']        = (string) $args['action'];
		$args['name']          = (string) $args['name'];
		$args['sign']          = (string) $args['sign'];
		$args['auto']          = filter_var( $args['auto'], FILTER_VALIDATE_BOOLEAN );
		$args['ajax']          = filter_var( $args['ajax'], FILTER_VALIDATE_BOOLEAN );
		$args['force']         = filter_var( $args['force'], FILTER_VALIDATE_BOOLEAN );
		$args['theme']         = in_array( (string) $args['theme'], $allowed_themes, true )
			? (string) $args['theme']
			: $hcaptcha_theme;
		$args['theme']         = $bg ? 'custom' : $args['theme'];
		$args['size']          = in_array( (string) $args['size'], $allowed_sizes, true )
			? (string) $args['size']
			: $hcaptcha_size;
		$args['widget_params'] = (array) $args['widget_params'];
		$honeypot              = array_key_exists( 'honeypot', $args )
			? filter_var( $args['honeypot'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE )
			: null;
		$args['id']            = (array) $args['id'];
		$args['id']            = [
			'source'  => (array) ( empty( $args['id']['source'] ) ? self::$default_id['source'] : $args['id']['source'] ),
			'form_id' => $args['id']['form_id'] ?? self::$default_id['form_id'],
		];

		if ( null !== $honeypot ) {
			$args['honeypot']       = $honeypot;
			$args['id']['honeypot'] = $honeypot;
		} else {
			unset( $args['honeypot'] );
		}

		$args['protect']       = filter_var( $args['protect'], FILTER_VALIDATE_BOOLEAN );
		$args['mandatory']     = filter_var( $args['mandatory'], FILTER_VALIDATE_BOOLEAN );
		$args['nonce_referer'] = filter_var( $args['nonce_referer'], FILTER_VALIDATE_BOOLEAN );

		return $args;
	}

	/**
	 * Get documented hCaptcha render parameters for a widget.
	 *
	 * @param array  $args              Form arguments.
	 * @param string $hcaptcha_site_key hCaptcha site key.
	 *
	 * @return array
	 */
	private static function get_widget_params( array $args, string $hcaptcha_site_key ): array {
		$params = array_merge(
			[
				'sitekey' => $hcaptcha_site_key,
				'theme'   => $args['theme'],
				'size'    => $args['size'],
			],
			$args['widget_params']
		);

		/**
		 * Filters documented hCaptcha render parameters for an individual widget.
		 *
		 * The callback parameter is chained after the plugin's internal callback.
		 *
		 * @param array $params hCaptcha render parameters.
		 * @param array $args   Validated hCaptcha form arguments.
		 */
		$params = (array) apply_filters( 'hcap_widget_params', $params, $args );

		$params['sitekey']     = self::get_scalar_widget_param( $params, 'sitekey', $hcaptcha_site_key );
		$params['theme']       = self::get_scalar_widget_param( $params, 'theme', $args['theme'] );
		$params['size']        = self::get_scalar_widget_param( $params, 'size', $args['size'] );
		$params['tabindex']    = self::get_widget_tabindex( $params );
		$params['orientation'] = self::get_widget_orientation( $params );

		foreach ( self::STRING_WIDGET_PARAMS as $param ) {
			$params[ $param ] = trim( self::get_scalar_widget_param( $params, $param ) );
		}

		return $params;
	}

	/**
	 * Get a scalar widget parameter.
	 *
	 * @param array  $params  hCaptcha render parameters.
	 * @param string $param   Parameter name.
	 * @param string $default_value Default value.
	 *
	 * @return string
	 */
	private static function get_scalar_widget_param( array $params, string $param, string $default_value = '' ): string {
		return is_scalar( $params[ $param ] ?? null ) ? (string) $params[ $param ] : $default_value;
	}

	/**
	 * Get a widget tabindex parameter.
	 *
	 * @param array $params hCaptcha render parameters.
	 *
	 * @return string
	 */
	private static function get_widget_tabindex( array $params ): string {
		$tabindex = filter_var( $params['tabindex'] ?? null, FILTER_VALIDATE_INT );

		return false === $tabindex ? '' : (string) $tabindex;
	}

	/**
	 * Get a widget orientation parameter.
	 *
	 * @param array $params hCaptcha render parameters.
	 *
	 * @return string
	 */
	private static function get_widget_orientation( array $params ): string {
		$orientation = self::get_scalar_widget_param( $params, 'orientation' );

		return in_array( $orientation, [ 'portrait', 'landscape' ], true ) ? $orientation : '';
	}

	/**
	 * Display optional hCaptcha widget parameters as data attributes.
	 *
	 * @param array $params hCaptcha render parameters.
	 *
	 * @return void
	 */
	private static function display_optional_widget_params( array $params ): void {
		foreach ( self::OPTIONAL_WIDGET_PARAMS as $param ) {
			if ( '' === $params[ $param ] ) {
				continue;
			}

			printf(
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute names are allowlisted and values are escaped.
				'%1$sdata-%2$s="%3$s"',
				esc_html( "\n\t\t\t" ),
				esc_attr( $param ),
				esc_attr( $params[ $param ] )
			);
		}

		echo esc_html( "\n" );
	}

	/**
	 * Display the invisible hCaptcha disclosure.
	 *
	 * @param array $args          Validated hCaptcha form arguments.
	 * @param array $widget_params Validated hCaptcha widget parameters.
	 *
	 * @return void
	 */
	private static function display_invisible_disclosure( array $args, array $widget_params ): void {
		if ( 'invisible' !== $widget_params['size'] ) {
			return;
		}

		/**
		 * Filters whether to print the invisible hCaptcha disclosure.
		 *
		 * @param bool  $display       Whether to display the disclosure.
		 * @param array $args          Validated hCaptcha form arguments.
		 * @param array $widget_params Validated hCaptcha widget parameters.
		 */
		if ( ! apply_filters( 'hcap_print_invisible_disclosure', false, $args, $widget_params ) ) {
			return;
		}

		?>
		<p class="hcaptcha-invisible-disclosure">
			<?php
			echo esc_html__(
				'This site is protected by hCaptcha.',
				'hcaptcha-for-forms-and-more'
			);
			echo '<br>';
			echo wp_kses_post(
				sprintf(
				/* translators: 1: hCaptcha privacy policy link, 2: hCaptcha terms of service link. */
					__(
						'Its %1$s and %2$s apply.',
						'hcaptcha-for-forms-and-more'
					),
					'<a href="https://www.hcaptcha.com/privacy">' .
						esc_html__( 'Privacy Policy', 'hcaptcha-for-forms-and-more' ) .
						'</a>',
					'<a href="https://www.hcaptcha.com/terms">' .
						esc_html__( 'Terms of Service', 'hcaptcha-for-forms-and-more' ) .
						'</a>'
				)
			);
			?>
		</p>
		<?php
	}

	/**
	 * Display a honeypot for form submissions.
	 *
	 * This method injects a honeypot field with a dynamic name and a signature.
	 *
	 * @param bool|null $honeypot Honeypot override.
	 *
	 * @return void
	 */
	private static function honeypot_display( ?bool $honeypot ): void {
		$settings = hcaptcha()->settings();

		if ( ! $settings ) {
			return;
		}

		$honeypot = $honeypot ?? $settings->is_on( 'honeypot' );

		if ( ! $honeypot ) {
			return;
		}

		$hp_name = self::get_hp_name();
		$hp_sig  = wp_create_nonce( $hp_name );

		?>
		<input
				type="text" id="<?php echo esc_attr( $hp_name ); ?>" name="<?php echo esc_attr( $hp_name ); ?>" value=""
				readonly inputmode="none" autocomplete="new-password" tabindex="-1" aria-hidden="true"
				style="position:absolute; left:-9999px; top:auto; height:0; width:0; opacity:0;"/>
		<input type="hidden" name="hcap_hp_sig" value="<?php echo esc_attr( $hp_sig ); ?>"/>
		<?php
	}

	/**
	 * Get honeypot name.
	 * Made as a separate function to be able to mock it in tests.
	 *
	 * @return string
	 */
	protected static function get_hp_name(): string {
		return 'hcap_hp_' . wp_generate_password( 12, false );
	}

	/**
	 * Get widget id value.
	 *
	 * @param array $id The hCaptcha widget id.
	 *
	 * @return string
	 */
	public static function widget_id_value( array $id ): string {
		$id['source']  = (array) ( $id['source'] ?? [] );
		$id['form_id'] = $id['form_id'] ?? 0;

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$encoded_id = base64_encode( wp_json_encode( $id ) );

		return $encoded_id . '-' . self::hash_id( self::HCAPTCHA_WIDGET_ID, $encoded_id );
	}

	/**
	 * Check a widget ID signature without depending on the current POST layout.
	 *
	 * @param mixed $value Encoded widget ID.
	 * @return bool
	 */
	public static function is_valid_widget_id_value( $value ): bool {
		if ( ! is_string( $value ) || '' === $value ) {
			return false;
		}

		$parts = explode( '-', $value, 2 );

		return 2 === count( $parts ) && hash_equals( self::hash_id( self::HCAPTCHA_WIDGET_ID, $parts[0] ), $parts[1] );
	}

	/**
	 * Display widget.
	 *
	 * @param array $id The hCaptcha widget id.
	 *
	 * @return void
	 */
	private static function display_widget( array $id ): void {
		?>
		<input
				type="hidden"
				class="<?php echo esc_attr( self::HCAPTCHA_WIDGET_ID ); ?>"
				name="<?php echo esc_attr( self::HCAPTCHA_WIDGET_ID ); ?>"
				value="<?php echo esc_attr( self::widget_id_value( $id ) ); ?>">
		<?php
	}

	/**
	 * Get widget.
	 *
	 * @param array $id The hCaptcha widget id.
	 *
	 * @return string
	 */
	public static function get_widget( array $id ): string {
		ob_start();

		self::display_widget( $id );

		return (string) ob_get_clean();
	}

	/**
	 * Get signature.
	 *
	 * @param string     $class_name     Class name.
	 * @param int|string $form_id        Form id.
	 * @param bool       $hcaptcha_shown The hCaptcha was shown.
	 *
	 * @return string
	 */
	public static function get_signature( string $class_name, $form_id, bool $hcaptcha_shown ): string {
		ob_start();
		self::display_signature( $class_name, $form_id, $hcaptcha_shown );

		return (string) ob_get_clean();
	}

	/**
	 * Display signature.
	 *
	 * Signatures route shared verification flows.
	 * When several classes can submit through the same verification hook,
	 * each class writes whether it actually rendered hCaptcha for this form.
	 *
	 * @param string     $class_name     Class name.
	 * @param int|string $form_id        Form id.
	 * @param bool       $hcaptcha_shown The hCaptcha was shown.
	 *
	 * @return void
	 */
	public static function display_signature( string $class_name, $form_id, bool $hcaptcha_shown ): void {
		$name = self::get_signature_name( $class_name );

		?>
		<input
				type="hidden"
				class="<?php echo esc_attr( self::HCAPTCHA_SIGNATURE ); ?>"
				name="<?php echo esc_attr( $name ); ?>"
				value="<?php echo esc_attr( self::encode_signature( $class_name, $form_id, $hcaptcha_shown ) ); ?>">
		<?php
	}

	/**
	 * Check signature.
	 *
	 * @param string          $class_name Class name.
	 * @param int|string|null $form_id    Form id. Do not check if null.
	 *
	 * @return bool|null True if the signature is valid, false if not or does not exist.
	 *                   Null if valid and hCaptcha was shown.
	 */
	public static function check_signature( string $class_name, $form_id = null ): ?bool {
		$info = self::decode_id_info( self::get_signature_name( $class_name ) );

		if (
			! $info['valid'] ||
			! array_key_exists( 'hcaptcha_shown', $info['id'] ) ||
			! is_bool( $info['id']['hcaptcha_shown'] ) ||
			self::get_class_source( $class_name ) !== $info['id']['source']
		) {
			return false;
		}

		if (
			null !== $form_id &&
			$form_id !== $info['id']['form_id']
		) {
			return false;
		}

		return $info['id']['hcaptcha_shown'] ? null : true;
	}

	/**
	 * Whether form protection is enabled/disabled via hCaptcha widget id.
	 *
	 * Return false (protection disabled) in only one case:
	 * when the signed submitted identity matches the server-selected form,
	 * and hcap_protect_form confirms that this form is not protected.
	 * Callers without an expected identity always require protection.
	 *
	 * @param array $expected_id Server-selected form identity.
	 *
	 * @return bool
	 */
	public static function is_protection_enabled( array $expected_id = [] ): bool {
		$info = self::decode_id_info();

		$id = $info['id'];

		if ( ! $info['valid'] ) {
			return true;
		}

		unset( $id['honeypot'] );

		// The default decoded identity is not evidence of a submitted signed widget.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! $expected_id || empty( $_POST[ self::HCAPTCHA_WIDGET_ID ] ) ) {
			return true;
		}

		$expected_id = [
			'source'  => (array) ( $expected_id['source'] ?? [] ),
			'form_id' => $expected_id['form_id'] ?? 0,
		];

		// Only a server-selected identity may change form-specific honeypot and timing settings.
		/** This filter is documented above. */
		return $expected_id !== $id || (bool) apply_filters( 'hcap_protect_form', true, $id['source'], $id['form_id'] );
	}

	/**
	 * Get hcaptcha widget id from $_POST.
	 *
	 * @return array
	 */
	public static function get_widget_id(): array {
		return self::decode_id_info()['id'];
	}

	/**
	 * Get a source which class serves.
	 *
	 * @param string $class_name Class name.
	 *
	 * @return array
	 */
	public static function get_class_source( string $class_name ): array {
		foreach ( hcaptcha()->modules as $module ) {
			if ( in_array( $class_name, (array) $module[2], true ) ) {
				// For WP Core (empty $source string), return WP name.
				return self::formatted_source( $module[1] );
			}
		}

		return [];
	}

	/**
	 * Get a source from status.
	 *
	 * @param string $status Status.
	 *
	 * @return array
	 */
	public static function get_status_source( string $status ): array {
		foreach ( hcaptcha()->modules as $module ) {
			if ( $module[0][0] === $status ) {
				// For WP Core (empty $source string), return WP name.
				return self::formatted_source( $module[1] );
			}
		}

		return [];
	}

	/**
	 * Format source.
	 *
	 * @param string|array $source Source name or array of source names.
	 *
	 * @return array
	 */
	private static function formatted_source( $source ): array {
		return '' === $source ? [ 'WordPress' ] : (array) $source;
	}

	/**
	 * Get the source name.
	 *
	 * Source is written in the database like `["fluentformpro\/fluentformpro.php","fluentform\/fluentform.php"]`.
	 * This method converts it to the source name like `Fluent Forms`.
	 *
	 * @param string $source Source name or empty string if not found.
	 *
	 * @return string
	 */
	public static function get_source_name( string $source ): string {
		$source_arr = Utils::json_decode_arr( $source );

		if ( ! $source_arr ) {
			return '';
		}

		$settings = hcaptcha()->settings();

		foreach ( hcaptcha()->modules as $module ) {
			$module_source = (array) ( '' === $module[1] ? 'WordPress' : $module[1] );

			if ( array_intersect( $source_arr, $module_source ) ) {
				$status = $module[0][0];

				/**
				 * The Integrations class instance.
				 *
				 * @var $integrations Integrations
				 */
				$integrations = $settings ? $settings->get_tab( Integrations::class ) : null;

				if ( ! $integrations ) {
					// @CodeCoverageIgnoreStart
					return implode( ',', $module_source );
					// @CodeCoverageIgnoreEnd
				}

				return $integrations->get_form_fields()[ $status ]['label'] ?? '';
			}
		}

		return implode( ',', $source_arr );
	}

	/**
	 * Get hCaptcha plugin notice.
	 *
	 * @return string[]
	 * @noinspection HtmlUnknownTarget
	 */
	public static function get_hcaptcha_plugin_notice(): array {
		$settings = hcaptcha()->settings();
		$url      = $settings && ( function_exists( 'menu_page_url' ) || SettingsStorage::is_network_wide() ) ? $settings->tab_url( General::class ) : '';

		// Before WordPress registers the menu, tab_url() can return only the tab query.
		if ( '' === $url || '?' === $url[0] ) {
			$url = admin_url( 'options-general.php?page=hcaptcha&tab=general' );
		}

		$notice['label']       = esc_html__( 'hCaptcha plugin is active', 'hcaptcha-for-forms-and-more' );
		$notice['description'] = wp_kses_post(
			sprintf(
			/* translators: 1: link to the General setting page */
				__( 'When hCaptcha plugin is active and integration is on, hCaptcha settings must be modified on the %1$s.', 'hcaptcha-for-forms-and-more' ),
				sprintf(
					'<a href="%1$s" target="_blank">%2$s</a>',
					esc_url( $url ),
					__( 'General settings page', 'hcaptcha-for-forms-and-more' )
				)
			)
		);

		return $notice;
	}

	/**
	 * Add hCaptcha error message to WP_Error object.
	 *
	 * @param WP_Error|mixed $errors        A WP_Error object containing any errors.
	 * @param string|null    $error_message Error message.
	 *
	 * @return WP_Error
	 * @noinspection PhpMissingParamTypeInspection
	 */
	public static function add_error_message( $errors, $error_message ): WP_Error {
		$errors = is_wp_error( $errors ) ? $errors : new WP_Error();

		if ( null === $error_message ) {
			return $errors;
		}

		$code = array_search( $error_message, hcap_get_error_messages(), true ) ?: 'fail';

		if ( ! isset( $errors->errors[ $code ] ) || ! in_array( $error_message, $errors->errors[ $code ], true ) ) {
			$errors->add( $code, $error_message );
		}

		return $errors;
	}

	/**
	 * Display CSS.
	 *
	 * @param string $css  CSS.
	 * @param bool   $wrap Wrap by <style>...</style> tags.
	 *
	 * @return void
	 */
	public static function css_display( string $css, bool $wrap = true ): void {
		$css = trim( $css, " \n\r" );

		if ( $wrap ) {
			echo "<style>\n";
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo self::css_minify( $css ) . "\n";

		if ( $wrap ) {
			echo "</style>\n";
		}
	}

	/**
	 * Minify CSS.
	 *
	 * @param string $css CSS.
	 *
	 * @return string
	 * @noinspection PhpUndefinedMethodInspection
	 */
	public static function css_minify( string $css ): string {
		$css = trim( $css, " \n\r" );

		if ( defined( 'SCRIPT_DEBUG' ) && constant( 'SCRIPT_DEBUG' ) ) {
			return $css;
		}

		$minifier = new CSS();

		$minifier->add( $css );

		return $minifier->minify();
	}

	/**
	 * Display JavaScript.
	 *
	 * @param string $js   JavaScript.
	 * @param bool   $wrap Wrap by <script>...</script> tags.
	 *
	 * @return void
	 * @noinspection PhpUnused
	 */
	public static function js_display( string $js, bool $wrap = true ): void {
		$js = trim( $js, " \n\r" );

		if ( $wrap ) {
			echo "<script>\n";
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo self::js_minify( $js ) . "\n";

		if ( $wrap ) {
			echo "</script>\n";
		}
	}

	/**
	 * Minify JavaScript.
	 *
	 * @param string $js JavaScript.
	 *
	 * @return string
	 * @noinspection PhpUndefinedMethodInspection
	 */
	public static function js_minify( string $js ): string {
		$js = trim( $js, " \n\r" );

		if ( defined( 'SCRIPT_DEBUG' ) && constant( 'SCRIPT_DEBUG' ) ) {
			return $js;
		}

		$minifier = new JS();

		$minifier->add( $js );

		return $minifier->minify();
	}

	/**
	 * Convert WP locale to hCaptcha locale.
	 *
	 * @return string
	 */
	public static function get_hcap_locale(): string {

		// To get all WP locales, use the following statement on the https://translate.wordpress.org/ page
		// and remove all double quotes.
		// phpcs:disable Squiz.Commenting.InlineComment.InvalidEndChar
		// [...document.querySelectorAll( '.locale')].map( (l) => { return "'" + l.querySelector('.english a').text + "' => '" + l.querySelector('.code a').text + "'" } )
		// phpcs:enable Squiz.Commenting.InlineComment.InvalidEndChar
		$wp_locales =
			[
				'Afrikaans'                        => 'af',
				'Albanian'                         => 'sq',
				'Algerian Arabic'                  => 'arq',
				'Amharic'                          => 'am',
				'Arabic'                           => 'ar',
				'Aragonese'                        => 'arg',
				'Armenian'                         => 'hy',
				'Arpitan'                          => 'frp',
				'Assamese'                         => 'as',
				'Asturian'                         => 'ast',
				'Azerbaijani'                      => 'az',
				'Azerbaijani (Turkey)'             => 'az_TR',
				'Balochi Southern'                 => 'bcc',
				'Bashkir'                          => 'ba',
				'Basque'                           => 'eu',
				'Belarusian'                       => 'bel',
				'Bengali (Bangladesh)'             => 'bn_BD',
				'Bengali (India)'                  => 'bn_IN',
				'Bhojpuri'                         => 'bho',
				'Bodo'                             => 'brx',
				'Borana-Arsi-Guji Oromo'           => 'gax',
				'Bosnian'                          => 'bs_BA',
				'Breton'                           => 'bre',
				'Bulgarian'                        => 'bg_BG',
				'Catalan'                          => 'ca',
				'Catalan (Balear)'                 => 'bal',
				'Catalan (Valencian)'              => 'ca_valencia',
				'Cebuano'                          => 'ceb',
				'Chinese (China)'                  => 'zh_CN',
				'Chinese (Hong Kong)'              => 'zh_HK',
				'Chinese (Singapore)'              => 'zh_SG',
				'Chinese (Taiwan)'                 => 'zh_TW',
				'Cornish'                          => 'cor',
				'Corsican'                         => 'co',
				'Croatian'                         => 'hr',
				'Czech'                            => 'cs_CZ',
				'Danish'                           => 'da_DK',
				'Dhivehi'                          => 'dv',
				'Dutch'                            => 'nl_NL',
				'Dutch (Belgium)'                  => 'nl_BE',
				'Dzongkha'                         => 'dzo',
				'Emoji'                            => 'art_xemoji',
				'English (Australia)'              => 'en_AU',
				'English (Canada)'                 => 'en_CA',
				'English (New Zealand)'            => 'en_NZ',
				'English (Pirate)'                 => 'art_xpirate',
				'English (South Africa)'           => 'en_ZA',
				'English (UK)'                     => 'en_GB',
				'Esperanto'                        => 'eo',
				'Estonian'                         => 'et',
				'Ewe'                              => 'ewe',
				'Faroese'                          => 'fo',
				'Finnish'                          => 'fi',
				'Fon'                              => 'fon',
				'French (Belgium)'                 => 'fr_BE',
				'French (Canada)'                  => 'fr_CA',
				'French (France)'                  => 'fr_FR',
				'Frisian'                          => 'fy',
				'Friulian'                         => 'fur',
				'Fulah'                            => 'fuc',
				'Galician'                         => 'gl_ES',
				'Georgian'                         => 'ka_GE',
				'German'                           => 'de_DE',
				'German (Austria)'                 => 'de_AT',
				'German (Switzerland)'             => 'de_CH',
				'Greek'                            => 'el',
				'Greenlandic'                      => 'kal',
				'Gujarati'                         => 'gu',
				'Haitian Creole'                   => 'hat',
				'Hausa'                            => 'hau',
				'Hawaiian'                         => 'haw_US',
				'Hazaragi'                         => 'haz',
				'Hebrew'                           => 'he_IL',
				'Hindi'                            => 'hi_IN',
				'Hungarian'                        => 'hu_HU',
				'Icelandic'                        => 'is_IS',
				'Ido'                              => 'ido',
				'Igbo'                             => 'ibo',
				'Indonesian'                       => 'id_ID',
				'Irish'                            => 'ga',
				'Italian'                          => 'it_IT',
				'Japanese'                         => 'ja',
				'Javanese'                         => 'jv_ID',
				'Kabyle'                           => 'kab',
				'Kannada'                          => 'kn',
				'Karakalpak'                       => 'kaa',
				'Kazakh'                           => 'kk',
				'Khmer'                            => 'km',
				'Kinyarwanda'                      => 'kin',
				'Korean'                           => 'ko_KR',
				'Kurdish (Kurmanji)'               => 'kmr',
				'Kurdish (Sorani)'                 => 'ckb',
				'Kyrgyz'                           => 'kir',
				'Lao'                              => 'lo',
				'Latin'                            => 'la',
				'Latvian'                          => 'lv',
				'Ligurian'                         => 'lij',
				'Limburgish'                       => 'li',
				'Lingala'                          => 'lin',
				'Lithuanian'                       => 'lt_LT',
				'Lombard'                          => 'lmo',
				'Lower Sorbian'                    => 'dsb',
				'Luganda'                          => 'lug',
				'Luxembourgish'                    => 'lb_LU',
				'Macedonian'                       => 'mk_MK',
				'Maithili'                         => 'mai',
				'Malagasy'                         => 'mg_MG',
				'Malay'                            => 'ms_MY',
				'Malayalam'                        => 'ml_IN',
				'Maltese'                          => 'mlt',
				'Maori'                            => 'mri',
				'Marathi'                          => 'mr',
				'Mauritian Creole'                 => 'mfe',
				'Mongolian'                        => 'mn',
				'Montenegrin'                      => 'me_ME',
				'Moroccan Arabic'                  => 'ary',
				'Myanmar (Burmese)'                => 'my_MM',
				'Nepali'                           => 'ne_NP',
				'Nigerian Pidgin'                  => 'pcm',
				'Norwegian (Bokmål)'               => 'nb_NO',
				'Norwegian (Nynorsk)'              => 'nn_NO',
				'N’ko'                             => 'nqo',
				'Occitan'                          => 'oci',
				'Oriya'                            => 'ory',
				'Ossetic'                          => 'os',
				'Panjabi (India)'                  => 'pa_IN',
				'Papiamento (Aruba)'               => 'pap_AW',
				'Papiamento (Curaçao and Bonaire)' => 'pap_CW',
				'Pashto'                           => 'ps',
				'Persian'                          => 'fa_IR',
				'Persian (Afghanistan)'            => 'fa_AF',
				'Picard'                           => 'pcd',
				'Polish'                           => 'pl_PL',
				'Portuguese (Angola)'              => 'pt_AO',
				'Portuguese (Brazil)'              => 'pt_BR',
				'Portuguese (Portugal)'            => 'pt_PT',
				'Rohingya'                         => 'rhg',
				'Romanian'                         => 'ro_RO',
				'Romansh'                          => 'roh',
				'Russian'                          => 'ru_RU',
				'Sakha'                            => 'sah',
				'Sanskrit'                         => 'sa_IN',
				'Saraiki'                          => 'skr',
				'Sardinian'                        => 'srd',
				'Scottish Gaelic'                  => 'gd',
				'Serbian'                          => 'sr_RS',
				'Shona'                            => 'sna',
				'Shqip (Kosovo)'                   => 'sq_XK',
				'Sicilian'                         => 'scn',
				'Silesian'                         => 'szl',
				'Sindhi'                           => 'snd',
				'Sinhala'                          => 'si_LK',
				'Slovak'                           => 'sk_SK',
				'Slovenian'                        => 'sl_SI',
				'Somali'                           => 'so_SO',
				'South Azerbaijani'                => 'azb',
				'Spanish (Argentina)'              => 'es_AR',
				'Spanish (Chile)'                  => 'es_CL',
				'Spanish (Colombia)'               => 'es_CO',
				'Spanish (Costa Rica)'             => 'es_CR',
				'Spanish (Dominican Republic)'     => 'es_DO',
				'Spanish (Ecuador)'                => 'es_EC',
				'Spanish (Guatemala)'              => 'es_GT',
				'Spanish (Honduras)'               => 'es_HN',
				'Spanish (Mexico)'                 => 'es_MX',
				'Spanish (Peru)'                   => 'es_PE',
				'Spanish (Puerto Rico)'            => 'es_PR',
				'Spanish (Spain)'                  => 'es_ES',
				'Spanish (Uruguay)'                => 'es_UY',
				'Spanish (Venezuela)'              => 'es_VE',
				'Sundanese'                        => 'su_ID',
				'Swahili'                          => 'sw',
				'Swati'                            => 'ssw',
				'Swedish'                          => 'sv_SE',
				'Syriac'                           => 'syr',
				'Tagalog'                          => 'tl',
				'Tahitian'                         => 'tah',
				'Tajik'                            => 'tg',
				'Tamazight'                        => 'zgh',
				'Tamazight (Central Atlas)'        => 'tzm',
				'Tamil'                            => 'ta_IN',
				'Tamil (Sri Lanka)'                => 'ta_LK',
				'Tatar'                            => 'tt_RU',
				'Telugu'                           => 'te',
				'Thai'                             => 'th',
				'Tibetan'                          => 'bo',
				'Tigrinya'                         => 'tir',
				'Turkish'                          => 'tr_TR',
				'Turkmen'                          => 'tuk',
				'Tweants'                          => 'twd',
				'Uighur'                           => 'ug_CN',
				'Ukrainian'                        => 'uk',
				'Upper Sorbian'                    => 'hsb',
				'Urdu'                             => 'ur',
				'Uzbek'                            => 'uz_UZ',
				'Venetian'                         => 'vec',
				'Vietnamese'                       => 'vi',
				'Welsh'                            => 'cy',
				'Wolof'                            => 'wol',
				'Xhosa'                            => 'xho',
				'Yoruba'                           => 'yor',
				'Zulu'                             => 'zul',
			];

		// To get all hCaptcha locales, use the following statement on the https://docs.hcaptcha.com/languages page
		// and remove all double quotes.
		// phpcs:disable Squiz.Commenting.InlineComment.InvalidEndChar
		// [...document.querySelectorAll('table tbody tr')].map( r => { return ' + r.querySelector('td:nth-of-type(1)').innerText + ' => ' + r.querySelector('td:nth-of-type(2)').innerText + ' })
		// phpcs:enable Squiz.Commenting.InlineComment.InvalidEndChar
		$hcaptcha_locales = [
			'Afrikaans'           => 'af',
			'Albanian'            => 'sq',
			'Amharic'             => 'am',
			'Arabic'              => 'ar',
			'Armenian'            => 'hy',
			'Azerbaijani'         => 'az',
			'Basque'              => 'eu',
			'Belarusian'          => 'be',
			'Bengali'             => 'bn',
			'Bulgarian'           => 'bg',
			'Bosnian'             => 'bs',
			'Burmese'             => 'my',
			'Catalan'             => 'ca',
			'Cebuano'             => 'ceb',
			'Chinese'             => 'zh',
			'Chinese Simplified'  => 'zh-CN',
			'Chinese Traditional' => 'zh-TW',
			'Corsican'            => 'co',
			'Croatian'            => 'hr',
			'Czech'               => 'cs',
			'Danish'              => 'da',
			'Dutch'               => 'nl',
			'English'             => 'en',
			'Esperanto'           => 'eo',
			'Estonian'            => 'et',
			'Farsi'               => 'fa',
			'Finnish'             => 'fi',
			'French'              => 'fr',
			'Frisian'             => 'fy',
			'Gaelic'              => 'gd',
			'Galician'            => 'gl',
			'Georgian'            => 'ka',
			'German'              => 'de',
			'Greek'               => 'el',
			'Gujarati'            => 'gu',
			'Haitian Creole'      => 'ht',
			'Hausa'               => 'ha',
			'Hawaiian'            => 'haw',
			'Hebrew'              => 'he',
			'Hindi'               => 'hi',
			'Hmong'               => 'hmn',
			'Hungarian'           => 'hu',
			'Icelandic'           => 'is',
			'Igbo'                => 'ig',
			'Indonesian'          => 'id',
			'Irish'               => 'ga',
			'Italian'             => 'it',
			'Japanese'            => 'ja',
			'Javanese'            => 'jw',
			'Kannada'             => 'kn',
			'Kazakh'              => 'kk',
			'Khmer'               => 'km',
			'Kinyarwanda'         => 'rw',
			'Korean'              => 'ko',
			'Kurdish'             => 'ku',
			'Kyrgyz'              => 'ky',
			'Lao'                 => 'lo',
			'Latin'               => 'la',
			'Latvian'             => 'lv',
			'Lithuanian'          => 'lt',
			'Luxembourgish'       => 'lb',
			'Macedonian'          => 'mk',
			'Malagasy'            => 'mg',
			'Malay'               => 'ms',
			'Malayalam'           => 'ml',
			'Maltese'             => 'mt',
			'Maori'               => 'mi',
			'Marathi'             => 'mr',
			'Mongolian'           => 'mn',
			'Montenegrin'         => 'me',
			'Nepali'              => 'ne',
			'Norwegian'           => 'no',
			'Nyanja'              => 'ny',
			'Oriya'               => 'or',
			'Persian'             => 'fa',
			'Polish'              => 'pl',
			'Portuguese'          => 'pt',
			'Portuguese (Brazil)' => 'pt-BR',
			'Pashto'              => 'ps',
			'Punjabi'             => 'pa',
			'Romanian'            => 'ro',
			'Russian'             => 'ru',
			'Samoan'              => 'sm',
			'Shona'               => 'sn',
			'Sindhi'              => 'sd',
			'Sinhala'             => 'si',
			'Serbian'             => 'sr',
			'Slovak'              => 'sk',
			'Slovenian'           => 'sl',
			'Somali'              => 'so',
			'Southern Sotho'      => 'st',
			'Spanish'             => 'es',
			'Sundanese'           => 'su',
			'Swahili'             => 'sw',
			'Swedish'             => 'sv',
			'Tagalog'             => 'tl',
			'Tajik'               => 'tg',
			'Tamil'               => 'ta',
			'Tatar'               => 'tt',
			'Telugu'              => 'te',
			'Thai'                => 'th',
			'Turkish'             => 'tr',
			'Turkmen'             => 'tk',
			'Uyghur'              => 'ug',
			'Ukrainian'           => 'uk',
			'Urdu'                => 'ur',
			'Uzbek'               => 'uz',
			'Vietnamese'          => 'vi',
			'Welsh'               => 'cy',
			'Xhosa'               => 'xh',
			'Yiddish'             => 'yi',
			'Yoruba'              => 'yo',
			'Zulu'                => 'zu',
		];

		$wp_locale = get_locale();

		$locale = str_replace( '_', '-', $wp_locale );

		if ( in_array( $locale, $hcaptcha_locales, true ) ) {
			return $locale;
		}

		$locale_arr = explode( '-', $locale );

		if ( ( count( $locale_arr ) > 1 ) && in_array( $locale_arr[0], $hcaptcha_locales, true ) ) {
			return $locale_arr[0];
		}

		$lang_name = array_search( $wp_locale, $wp_locales, true );

		if ( false === $lang_name ) {
			return '';
		}

		if ( array_key_exists( $lang_name, $hcaptcha_locales ) ) {
			return $hcaptcha_locales[ $lang_name ];
		}

		$lang_name = explode( ' (', $lang_name, 2 )[0];

		return $hcaptcha_locales[ $lang_name ] ?? '';
	}

	/**
	 * Get hCaptcha hashed id info from $_POST.
	 *
	 * @param string $hashed_id_field Hashed id field name in $_POST array.
	 *
	 * @return array
	 */
	public static function decode_id_info( string $hashed_id_field = '' ): array {
		$hashed_id_field = $hashed_id_field ?: self::HCAPTCHA_WIDGET_ID;

		// Nonce is checked in \HCaptcha\Helpers\API::verify_post().
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$hashed_id = isset( $_POST[ $hashed_id_field ] ) ?
			filter_var( wp_unslash( $_POST[ $hashed_id_field ] ), FILTER_SANITIZE_FULL_SPECIAL_CHARS ) :
			'';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( ! $hashed_id ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			$encoded_id = base64_encode( wp_json_encode( self::$default_id ) );
			$hash       = self::hash_id( $hashed_id_field, $encoded_id );

			return [
				'id'         => self::$default_id,
				'encoded_id' => $encoded_id,
				'hash'       => $hash,
				'valid'      => self::HCAPTCHA_WIDGET_ID === $hashed_id_field,
			];
		}

		$hashed_id_arr = explode( '-', $hashed_id, 2 );
		$encoded_id    = $hashed_id_arr[0];
		$hash          = $hashed_id_arr[1] ?? '';
		$expected_hash = self::hash_id( $hashed_id_field, $encoded_id );
		$valid         = hash_equals( $expected_hash, $hash );

		$id = self::$default_id;

		if ( $valid ) {
			$id = wp_parse_args(
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
				Utils::json_decode_arr( base64_decode( $encoded_id, true ) ?: '' ),
				self::$default_id
			);
		}

		return [
			'id'         => $id,
			'encoded_id' => $encoded_id,
			'hash'       => $hash,
			'valid'      => $valid,
		];
	}

	/**
	 * Hash an encoded id in the context of its field.
	 *
	 * @param string $hashed_id_field Hashed id field name.
	 * @param string $encoded_id      Encoded id.
	 *
	 * @return string
	 */
	private static function hash_id( string $hashed_id_field, string $encoded_id ): string {
		$site = get_current_blog_id() . '|' . untrailingslashit( set_url_scheme( (string) get_option( 'home' ), 'https' ) );

		return wp_hash( $site . '|' . $hashed_id_field . '|' . $encoded_id );
	}

	/**
	 * Get a signature field name.
	 *
	 * @param string $class_name Class name.
	 *
	 * @return string
	 */
	public static function get_signature_name( string $class_name ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		return self::HCAPTCHA_SIGNATURE . '-' . base64_encode( $class_name );
	}

	/**
	 * Encode signature.
	 *
	 * @param string     $class_name     Class name.
	 * @param int|string $form_id        Form id.
	 * @param bool       $hcaptcha_shown The hCaptcha was shown.
	 *
	 * @return string
	 */
	private static function encode_signature( string $class_name, $form_id, bool $hcaptcha_shown ): string {
		$id = [
			'source'         => self::get_class_source( $class_name ),
			'form_id'        => $form_id,
			'hcaptcha_shown' => $hcaptcha_shown,
		];

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$encoded_id = base64_encode( wp_json_encode( $id ) );

		return $encoded_id . '-' . self::hash_id( self::get_signature_name( $class_name ), $encoded_id );
	}

	/** Load the jQuery upload integration once, even on pages with multiple forms. */
	public static function enqueue_form_upload(): void {
		$handle = 'hcaptcha-form-upload';

		if ( wp_script_is( $handle ) ) {
			return;
		}

		$min = hcap_min_suffix();
		wp_enqueue_script( $handle, HCAPTCHA_URL . "/assets/js/hcaptcha-form-upload$min.js", [ 'jquery' ], HCAPTCHA_VERSION, true );
		add_filter(
			'script_loader_tag',
			static function ( $tag, $name ) use ( $handle ) {
				return $handle === $name ? self::add_type_module( $tag ) : $tag;
			},
			10,
			2
		);
	}

	/**
	 * Add the type="module" attribute to the script tag.
	 *
	 * @param string $tag Script tag.
	 *
	 * @return string
	 */
	public static function add_type_module( string $tag ): string {
		$search  = [
			'/type=".+?" /',
			'/<script /',
		];
		$replace = [
			'',
			'<script type="module" ',
		];

		return preg_replace( $search, $replace, $tag );
	}

	/**
	 * Save license level in settings.
	 *
	 * @return void
	 */
	public static function save_license_level(): void {
		$live_mode = static function () {
			return General::MODE_LIVE;
		};
		$network   = SettingsStorage::is_network_wide();
		$option    = SettingsStorage::get( $network );

		// The saved license belongs to the stored Live credentials, regardless of the active test mode.
		add_filter( 'hcap_mode', $live_mode, PHP_INT_MAX );

		try {
			$settings = hcaptcha()->settings();

			if ( '' === $settings->get_site_key() || '' === $settings->get_secret_key() ) {
				SettingsStorage::update( [ 'license' => 'free' ], [], $network );

				return;
			}

			// Check the license level.
			$result = hcap_check_site_config();
		} finally {
			remove_filter( 'hcap_mode', $live_mode, PHP_INT_MAX );
		}

		if ( $result['error'] ?? false ) {
			return;
		}

		$pro     = $result['features']['custom_theme'] ?? false;
		$license = $pro ? 'pro' : 'free';

		// Site config cannot distinguish Pro from Enterprise without a siteverify response.
		if ( $pro && 'enterprise' === ( $option['license'] ?? '' ) ) {
			$license = 'enterprise';
		}

		// The derived license belongs to the same active credentials, without a scope transition.
		SettingsStorage::update( [ 'license' => $license ], [], $network );
	}

	/**
	 * Evaluate the current form without changing the settings of subsequent forms.
	 *
	 * @param array $id Server-selected form identity.
	 *
	 * @return bool
	 */
	public static function allow_honeypot_and_fst( array $id ): bool {
		/**
		 * Filters support for honeypot and submission timing on a single form.
		 *
		 * @param bool       $allowed Whether the form supports these checks.
		 * @param array      $source  Form source.
		 * @param int|string $form_id Form identifier.
		 */
		return (bool) apply_filters( 'hcap_allow_honeypot_and_fst', true, (array) ( $id['source'] ?? [] ), $id['form_id'] ?? 0 );
	}
}
