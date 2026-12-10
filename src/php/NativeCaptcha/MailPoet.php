<?php
/**
 * MailPoet native CAPTCHA coordination.
 *
 * @package hcaptcha-wp
 */

// phpcs:disable Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedNamespaceInspection */
/** @noinspection PhpUndefinedClassInspection */
// phpcs:enable Generic.Commenting.DocComment.MissingShort

namespace HCaptcha\NativeCaptcha;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\MailPoet\Form;
use HCaptcha\MigrationWizard\SurfaceMapping;
use MailPoet\DI\ContainerWrapper;
use MailPoet\Settings\SettingsController;
use ReflectionProperty;
use Throwable;

/**
 * Hide MailPoet's CAPTCHA type in its request-local settings cache.
 */
class MailPoet {
	/**
	 * Register before frontend forms and protected submissions are processed.
	 */
	public function __construct() {
		add_action( 'wp', [ $this, 'mask_frontend' ], 0 );
		add_action( 'mailpoet_api_setup', [ $this, 'mask_submission' ], 0 );
		add_action( 'admin_post_mailpoet_subscription_form', [ $this, 'mask_submission' ], -1 );
		add_action( 'admin_post_nopriv_mailpoet_subscription_form', [ $this, 'mask_submission' ], -1 );
	}

	/**
	 * Disable competing providers while MailPoet forms are rendered.
	 */
	public function mask_frontend(): void {
		if ( ! is_admin() && $this->is_enabled() ) {
			$this->mask_settings();
		}
	}

	/**
	 * Disable MailPoet validation for a signed hCaptcha subscription request.
	 */
	public function mask_submission(): void {
		if ( ! $this->is_enabled() || ! $this->is_verified_submission() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The form verifier checks the nonce after this read-only routing step.
		if ( ! isset( $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] ) ) {
			return;
		}

		$id_info = HCaptcha::decode_id_info();
		if ( ! $id_info['valid'] || HCaptcha::get_class_source( Form::class ) !== ( $id_info['id']['source'] ?? [] ) ) {
			return;
		}

		$this->mask_settings();
	}

	/**
	 * Check that the MailPoet form verifier checks hCaptcha later in this request.
	 *
	 * Requests that the verifier skips keep MailPoet's own CAPTCHA.
	 *
	 * @return bool
	 */
	private function is_verified_submission(): bool {
		return doing_action( 'mailpoet_api_setup' )
			? Form::verifies_ajax_request()
			: Form::verifies_admin_post_request();
	}

	/**
	 * Check that hCaptcha protects MailPoet subscription forms.
	 */
	private function is_enabled(): bool {
		$mapping = SurfaceMapping::get( 'mailpoet_form' );

		return $mapping && hcaptcha()->settings()->is( $mapping[0], $mapping[1] );
	}

	/**
	 * Change only the in-memory settings object; never write to MailPoet's table.
	 */
	private function mask_settings(): void {
		if ( ! class_exists( ContainerWrapper::class ) || ! class_exists( SettingsController::class ) ) {
			return;
		}

		try {
			$settings = ContainerWrapper::getInstance()->get( SettingsController::class );
			$settings->get( 'captcha' );

			$property = new ReflectionProperty( SettingsController::class, 'settings' );
			if ( PHP_VERSION_ID < 80100 ) {
				$property->setAccessible( true );
			}
			$cache = $property->getValue( $settings );

			if ( ! is_array( $cache ) || ! is_array( $cache['captcha'] ?? null ) ) {
				return;
			}

			// Unknown types skip both provider verification and MailPoet's built-in fallback.
			$cache['captcha']['type'] = 'hcaptcha-managed';
			$property->setValue( $settings, $cache );
		} catch ( Throwable $e ) {
			// Leave MailPoet's own protection in place if its internals change.
			return;
		}
	}
}
