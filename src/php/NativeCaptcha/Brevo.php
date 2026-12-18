<?php
/**
 * Brevo native CAPTCHA coordination.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\NativeCaptcha;

use HCaptcha\Helpers\HCaptcha;
use HCaptcha\MigrationWizard\SurfaceMapping;
use HCaptcha\Sendinblue\Sendinblue;

/**
 * Mask Brevo's CAPTCHA flag while its protected forms are read.
 */
class Brevo {
	/**
	 * Register the read-only SQL filter.
	 */
	public function __construct() {
		add_filter( 'query', [ $this, 'filter_form_query' ] );
	}

	/**
	 * Select the original form with an in-memory disabled CAPTCHA flag.
	 *
	 * @param string|mixed $query SQL query.
	 * @return string
	 */
	public function filter_form_query( $query ): string {
		$query = (string) $query;

		global $wpdb;

		$table  = $wpdb->prefix . 'sib_model_forms';
		$prefix = 'SELECT * from ' . $table . ' where id = ';

		if ( 0 !== stripos( $query, $prefix ) ) {
			return $query;
		}

		if ( ! $this->should_filter() ) {
			return $query;
		}

		return 'SELECT *, 0 AS gCaptcha from ' . $table . ' where id = ' . substr( $query, strlen( $prefix ) );
	}

	/**
	 * Keep other Brevo settings and admin previews unchanged.
	 */
	private function should_filter(): bool {
		$mapping = SurfaceMapping::get( 'sendinblue_form' );

		if ( ! $mapping || ! hcaptcha()->settings()->is( $mapping[0], $mapping[1] ) ) {
			return false;
		}

		if ( ! is_admin() ) {
			return true;
		}

		if ( ! wp_doing_ajax() || ! Sendinblue::is_signup_request() ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The signed widget ID selects the request; Brevo and hCaptcha verify their nonces.
		if ( ! isset( $_POST[ HCaptcha::HCAPTCHA_WIDGET_ID ] ) ) {
			return false;
		}

		$id_info = HCaptcha::decode_id_info();

		return $id_info['valid'] &&
			HCaptcha::get_class_source( Sendinblue::class ) === ( $id_info['id']['source'] ?? [] );
	}
}
