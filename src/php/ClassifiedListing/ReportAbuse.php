<?php
/**
 * Classified Listing report abuse class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\ClassifiedListing;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\EntryData;
use HCaptcha\Helpers\HCaptcha;
use WP_Error;

/** Protects the listing abuse report form. */
class ReportAbuse {
	use RefreshTokens;

	/** Nonce action. */
	private const ACTION = 'hcaptcha_classified_listing_report_abuse';

	/** Nonce name. */
	private const NONCE = 'hcaptcha_classified_listing_report_abuse_nonce';

	/** Constructor. */
	public function __construct() {
		add_action( 'rtcl_before_template_part', [ $this, 'before_template_part' ], 10, 3 );
		add_action( 'rtcl_after_template_part', [ $this, 'after_template_part' ], 10, 3 );
		add_action( 'rtcl_listing_report_abuse_form_validation', [ $this, 'verify' ], 10, 2 );
		add_filter( 'rtcl_report_abuse_rate_limit', [ $this, 'verify_before_quota' ], 0 );
	}

	/**
	 * Verify after the native nonce and listing checks, before the report counter changes.
	 *
	 * @param mixed $limit Native report limit.
	 * @return mixed
	 */
	public function verify_before_quota( $limit ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- These are the native values after the report handler's nonce check.
		$data = [
			'post_id' => absint( $_POST['post_id'] ?? 0 ),
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Match the escaped value delivered to the native validation hook.
			'message' => esc_textarea( wp_unslash( $_POST['message'] ?? '' ) ),
		];
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$error = new WP_Error();
		$this->verify( $error, $data );

		if ( $error->has_errors() ) {
			wp_send_json_error( [ 'error' => apply_filters( 'rtcl_listing_report_abuse_form_error', $error->get_error_message(), $error ) ] );
		}

		return $limit;
	}

	/**
	 * Start capturing the template that holds the report form.
	 *
	 * @param string|mixed $template_name Template name.
	 * @param string|mixed $located       Template path.
	 * @param mixed        $args          Template arguments.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function before_template_part( $template_name, $located, $args ): void {
		$template_name = (string) $template_name;

		if ( $this->is_report_template( $template_name ) ) {
			ob_start();
		}
	}

	/**
	 * Add hCaptcha to the report form in either listing layout.
	 *
	 * @param string|mixed $template_name Template name.
	 * @param string|mixed $located       Template path.
	 * @param mixed        $args          Template arguments.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function after_template_part( $template_name, $located, $args ): void {
		$template_name = (string) $template_name;

		if ( ! $this->is_report_template( $template_name ) ) {
			return;
		}

		$html       = (string) ob_get_clean();
		$form_start = strpos( $html, '<form id="rtcl-report-abuse-form"' );

		if ( false !== $form_start ) {
			$button = strpos( $html, '<button type="submit"', $form_start );

			if ( false !== $button ) {
				$this->enqueue_refresh_tokens_script();
				$widget = HCaptcha::form(
					[
						'action' => self::ACTION,
						'name'   => self::NONCE,
						'id'     => $this->get_expected_id(),
					]
				);
				$html   = substr_replace( $html, $widget, $button, 0 );
			}
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Native template markup with a trusted widget.
		echo $html;
	}

	/**
	 * Validate before Classified Listing sends the report email.
	 *
	 * @param WP_Error $error Native errors.
	 * @param array    $data  Report data.
	 *
	 * @return void
	 */
	public function verify( WP_Error $error, array $data ): void {
		$message = API::verify_post(
			self::NONCE,
			self::ACTION,
			$this->get_expected_id(),
			[ 'data' => EntryData::from_array( $data, [ 'message' => 'message' ] ) ]
		);

		HCaptcha::add_error_message( $error, $message );
	}

	/**
	 * Check the two report templates.
	 *
	 * @param string $name Template name.
	 *
	 * @return bool
	 */
	private function is_report_template( string $name ): bool {
		return in_array( $name, [ 'listing/actions', 'single-layout/elements/listing-actions' ], true );
	}

	/** Get the signed form identity. */
	private function get_expected_id(): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => 'report_abuse',
		];
	}
}
