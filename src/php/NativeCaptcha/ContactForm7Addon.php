<?php
/**
 * Contact Form 7 CAPTCHA add-on coordination.
 *
 * @package hcaptcha-wp
 */

// phpcs:ignore Generic.Commenting.DocComment.MissingShort
/** @noinspection PhpUndefinedClassInspection */

namespace HCaptcha\NativeCaptcha;

use HCaptcha\CF7\CF7;
use HCaptcha\MigrationWizard\SurfaceMapping;
use WPCF7_ContactForm;
use WPCF7_Submission;

/**
 * Remove competing CAPTCHA tags and validators when all CF7 forms use hCaptcha.
 */
class ContactForm7Addon {
	/**
	 * Register after the add-on has installed its form tags.
	 */
	public function __construct() {
		add_action( 'wpcf7_init', [ $this, 'disable_other_captcha' ], 100 );
	}

	/**
	 * Replace the add-on's form tags and disable its matching validators.
	 *
	 * @noinspection PhpUndefinedFunctionInspection
	 */
	public function disable_other_captcha(): void {
		if ( ! function_exists( 'wpcf7_add_form_tag' ) ) {
			return;
		}

		$auto_mapping  = SurfaceMapping::get( 'cf7_form' );
		$embed_mapping = SurfaceMapping::get( 'cf7_embed' );
		$auto_enabled  = $auto_mapping && hcaptcha()->settings()->is( $auto_mapping[0], $auto_mapping[1] );
		$embed_enabled = $embed_mapping && hcaptcha()->settings()->is( $embed_mapping[0], $embed_mapping[1] );

		if ( ! $auto_enabled && ! $embed_enabled ) {
			return;
		}

		$tags = [
			'cf7sr_simple_recaptcha',
			'cf7sr_recaptcha',
			'cf7sr_v3_recaptcha',
			'cf7sr_turnstile',
		];

		if ( $auto_enabled ) {
			wpcf7_add_form_tag( $tags, '__return_empty_string', [ 'display-block' => true ] );
		} else {
			wpcf7_add_form_tag( $tags, [ $this, 'render_other_captcha' ], [ 'display-block' => true ] );
		}

		$validators = [
			'cf7sr_recaptcha'        => 'cf7sr_verify_recaptcha',
			'cf7sr_simple_recaptcha' => 'cf7sr_verify_recaptcha',
			'cf7sr_v3_recaptcha'     => 'cf7sr_verify_recaptcha_v3',
			'cf7sr_turnstile'        => 'cf7sr_verify_turnstile',
		];

		foreach ( $validators as $tag => $validator ) {
			$hook     = 'wpcf7_validate_' . $tag;
			$priority = has_filter( $hook, $validator );

			if ( false === $priority ) {
				continue;
			}

			remove_filter( $hook, $validator, $priority );

			if ( ! $auto_enabled ) {
				add_filter( $hook, [ $this, 'validate_other_captcha' ], $priority, 2 );
			}
		}
	}

	/**
	 * Keep the other CAPTCHA's tag only on forms without an embedded hCaptcha.
	 *
	 * @param mixed $tag Form tag.
	 * @return string
	 */
	public function render_other_captcha( $tag ): string {
		$contact_form = WPCF7_ContactForm::get_current();

		if ( $this->has_embedded_hcaptcha( $contact_form ) ) {
			return '';
		}

		$handlers = [
			'cf7sr_simple_recaptcha' => 'cf7sr_recaptcha_form_tag_handler',
			'cf7sr_recaptcha'        => 'cf7sr_recaptcha_form_tag_handler',
			'cf7sr_v3_recaptcha'     => 'cf7sr_recaptcha_v3_form_tag_handler',
			'cf7sr_turnstile'        => 'cf7sr_turnstile_form_tag_handler',
		];
		$handler  = $handlers[ $tag->type ?? '' ] ?? '';

		return function_exists( $handler ) ? (string) $handler( $tag ) : '';
	}

	/**
	 * Keep native validation only for forms without an embedded hCaptcha.
	 *
	 * @param mixed $result Validation result.
	 * @param mixed $tag    Form tag.
	 * @return mixed
	 */
	public function validate_other_captcha( $result, $tag ) {
		$submission   = WPCF7_Submission::get_instance();
		$contact_form = $submission ? $submission->get_contact_form() : null;

		if ( $this->has_embedded_hcaptcha( $contact_form ) ) {
			return $result;
		}

		$handlers = [
			'cf7sr_simple_recaptcha' => 'cf7sr_verify_recaptcha',
			'cf7sr_recaptcha'        => 'cf7sr_verify_recaptcha',
			'cf7sr_v3_recaptcha'     => 'cf7sr_verify_recaptcha_v3',
			'cf7sr_turnstile'        => 'cf7sr_verify_turnstile',
		];
		$handler  = $handlers[ $tag->type ?? '' ] ?? '';

		return function_exists( $handler ) ? $handler( $result, $tag ) : $result;
	}

	/**
	 * Check the raw CF7 form template for our embedded tag.
	 *
	 * @param mixed $contact_form Contact form.
	 * @return bool
	 */
	private function has_embedded_hcaptcha( $contact_form ): bool {
		if ( ! $contact_form instanceof WPCF7_ContactForm ) {
			return false;
		}

		/**
		 * Read the author template while hCaptcha temporarily marks its render positions.
		 *
		 * @param string            $template     Form template.
		 * @param WPCF7_ContactForm $contact_form Contact form.
		 */
		$template = (string) apply_filters( 'hcap_cf7_form_template', (string) $contact_form->prop( 'form' ), $contact_form );

		return CF7::has_embedded_tag( $template );
	}
}
