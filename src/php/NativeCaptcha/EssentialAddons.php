<?php
/**
 * Essential Addons Login/Register native CAPTCHA coordination.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\NativeCaptcha;

use HCaptcha\EssentialAddons\Login;
use HCaptcha\EssentialAddons\LostPassword;
use HCaptcha\EssentialAddons\Register;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;
use HCaptcha\MigrationWizard\SurfaceMapping;
use JsonException;

/**
 * Mask CAPTCHA switches in Elementor's request-local widget data.
 */
class EssentialAddons {
	/**
	 * Form types and their hCaptcha surfaces.
	 */
	private const FORMS = [
		'login'        => 'essential_addons_login',
		'register'     => 'essential_addons_register',
		'lostpassword' => 'essential_addons_lost_pass',
	];

	/**
	 * Signed widget identities for each form.
	 */
	private const SOURCES = [
		'login'        => [ Login::class, 'login' ],
		'register'     => [ Register::class, 'register' ],
		'lostpassword' => [ LostPassword::class, 'lost_password' ],
	];

	/**
	 * Register Elementor data and markup filters.
	 */
	public function __construct() {
		add_filter( 'get_post_metadata', [ $this, 'filter_elementor_data' ], 10, 5 );
		add_filter( 'elementor/widget/render_content', [ $this, 'filter_widget_content' ], 10, 2 );
	}

	/**
	 * Filter only Elementor's saved widget JSON for protected requests.
	 *
	 * @param mixed        $value     Short-circuit value.
	 * @param int          $object_id Post ID.
	 * @param string|mixed $meta_key  Metadata key.
	 * @param bool|mixed   $single    Whether one value is requested.
	 * @param string       $meta_type Metadata type.
	 *
	 * @return mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function filter_elementor_data( $value, int $object_id, $meta_key, $single, string $meta_type ) {
		$meta_key = (string) $meta_key;
		$single   = (bool) $single;

		if ( null !== $value || '_elementor_data' !== $meta_key || ! $single ) {
			return $value;
		}

		$forms = $this->protected_forms();
		if ( ! $forms ) {
			return null;
		}

		remove_filter( 'get_post_metadata', [ $this, 'filter_elementor_data' ] );
		try {
			$json = get_post_meta( $object_id, $meta_key, true );
		} finally {
			add_filter( 'get_post_metadata', [ $this, 'filter_elementor_data' ], 10, 5 );
		}

		if ( ! is_string( $json ) ) {
			return null;
		}

		try {
			$data = json_decode( $json, true, 512, JSON_THROW_ON_ERROR );
		} catch ( JsonException $e ) {
			return null;
		}

		if ( ! is_array( $data ) ) {
			return null;
		}

		$this->mask_elements( $data, $forms );

		return wp_json_encode( $data );
	}

	/**
	 * Remove v3 controls that are shared by protected and unprotected forms.
	 *
	 * @param string|mixed $content Rendered widget HTML.
	 * @param mixed        $widget  Elementor widget.
	 *
	 * @return string
	 * @noinspection UnnecessaryCastingInspection
	 */
	public function filter_widget_content( $content, $widget ): string {
		$content = (string) $content;

		if (
			! is_object( $widget ) ||
			is_admin() ||
			! method_exists( $widget, 'get_name' ) ||
			'eael-login-register' !== $widget->get_name()
		) {
			return $content;
		}

		foreach ( $this->protected_forms() as $type ) {
			$content = (string) preg_replace(
				'#<input\b[^>]*name=["\']g-recaptcha-enabled["\'][^>]*>\s*<div\b[^>]*id=["\']' . preg_quote( $type, '#' ) . '-recaptcha-node-[^"\']*["\'][^>]*>\s*</div>#i',
				'',
				$content
			);
			$content = str_replace(
				[
					'data-' . $type . '-recaptcha-version="v3"',
					'id="eael-' . $type . '-submit" class="g-recaptcha ',
				],
				[
					'data-' . $type . '-recaptcha-version="v2"',
					'id="eael-' . $type . '-submit" class="',
				],
				$content
			);
		}

		return $content;
	}

	/**
	 * Recursively mask the selected Login/Register widget switches.
	 *
	 * @param array $elements Elementor elements.
	 * @param array $forms    Protected form types.
	 */
	private function mask_elements( array &$elements, array $forms ): void {
		foreach ( $elements as &$element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( 'eael-login-register' === ( $element['widgetType'] ?? '' ) ) {
				$element['settings'] = $this->mask_widget_settings( (array) ( $element['settings'] ?? [] ), $forms );
			}

			if ( is_array( $element['elements'] ?? null ) ) {
				$this->mask_elements( $element['elements'], $forms );
			}
		}
		unset( $element );
	}

	/**
	 * Mask the CAPTCHA switches of one login and register widget.
	 *
	 * @param array $settings Widget settings.
	 * @param array $forms    Protected form types.
	 *
	 * @return array
	 */
	private function mask_widget_settings( array $settings, array $forms ): array {
		foreach ( $forms as $type ) {
			$settings[ 'enable_' . $type . '_recaptcha' ]          = '';
			$settings[ 'enable_cloudflare_turnstile_on_' . $type ] = '';
		}

		if ( $this->is_form_submission() || count( $forms ) === count( self::FORMS ) ) {
			$settings['login_register_recaptcha_version'] = 'v2';
		}

		// Essential Addons checks a login against the register reCAPTCHA v2 switch,
		// so a login without a rendered reCAPTCHA would fail while it is on.
		if ( in_array( 'login', $forms, true ) && $this->is_form_submission() ) {
			$settings['enable_register_recaptcha'] = '';
		}

		return $settings;
	}

	/**
	 * Return protected form types, scoped to the submitted form in admin AJAX.
	 *
	 * @return string[]
	 */
	private function protected_forms(): array {
		$submitted_type = $this->get_submitted_type();

		// Mask only while a page renders or a signed form submits. REST, WP-CLI, and
		// other code that reads and saves Elementor data must get the saved settings.
		if ( ! $submitted_type && ! Request::is_frontend() ) {
			return [];
		}

		if ( $submitted_type && ! $this->is_signed_submission( $submitted_type ) ) {
			return [];
		}

		$forms = [];
		foreach ( self::FORMS as $type => $surface ) {
			if ( $submitted_type && $submitted_type !== $type ) {
				continue;
			}

			if ( 'login' === $type && ! $this->is_login_protected() ) {
				continue;
			}

			$mapping = SurfaceMapping::get( $surface );
			if ( $mapping && hcaptcha()->settings()->is( $mapping[0], $mapping[1] ) ) {
				$forms[] = $type;
			}
		}

		return $forms;
	}

	/**
	 * Confirm that the submitted account form belongs to its hCaptcha widget.
	 *
	 * @param string $type Account form type.
	 */
	private function is_signed_submission( string $type ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- A signed widget ID is required before masking.
		if ( ! isset( $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] ) ) {
			return false;
		}

		$id_info             = HCaptcha::decode_id_info();
		[ $class, $form_id ] = self::SOURCES[ $type ];

		return $id_info['valid'] &&
			HCaptcha::get_class_source( $class ) === ( $id_info['id']['source'] ?? [] ) &&
			( $id_info['id']['form_id'] ?? '' ) === $form_id;
	}

	/**
	 * Return the account form currently being submitted.
	 */
	private function get_submitted_type(): string {
		foreach ( self::FORMS as $type => $surface ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read-only routing; each form verifier checks its nonce.
			$index = 'eael-' . $type . '-submit';

			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( isset( $_POST[ $index ] ) ) {
				return $type;
			}
		}

		return '';
	}

	/**
	 * Keep native CAPTCHA until hCaptcha's login threshold is met.
	 */
	private function is_login_protected(): bool {
		$login = hcaptcha()->get( Login::class );

		return $login instanceof Login && $login->will_show_hcaptcha();
	}

	/**
	 * Whether an Essential Addons account form is being submitted.
	 */
	private function is_form_submission(): bool {
		return '' !== $this->get_submitted_type();
	}
}
