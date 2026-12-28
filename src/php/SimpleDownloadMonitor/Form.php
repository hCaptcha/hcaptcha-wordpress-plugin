<?php
/**
 * The Form class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\SimpleDownloadMonitor;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\HCaptcha;
use HCaptcha\Helpers\Request;

/**
 * Class Form.
 */
class Form {

	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_simple_download_monitor';

	/**
	 * Nonce name.
	 */
	private const NONCE = 'hcaptcha_simple_download_monitor_nonce';

	/**
	 * Script handle.
	 */
	private const HANDLE = 'hcaptcha-simple-download-monitor';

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
		add_filter( 'sdm_download_shortcode_output', [ $this, 'add_captcha' ], 10, 2 );
		add_action( 'sdm_download_via_direct_post', [ $this, 'verify' ], 0 );
		add_action( 'wp_print_footer_scripts', [ $this, 'enqueue_scripts' ], 9 );
		add_filter( 'script_loader_tag', [ $this, 'add_type_module' ], 10, 3 );
	}


	/**
	 * Add hcaptcha to a Simple Download Monitor form.
	 *
	 * @param string|mixed $output The shortcode output.
	 * @param array        $atts   The attributes.
	 *
	 * @return string
	 */
	public function add_captcha( $output, array $atts ): string {
		// Nested shortcodes render first. The last download control belongs to this item.
		$output = (string) $output;
		if ( ! preg_match_all( '#<div class="sdm_(?:fancy2_)?download_link">#', $output, $links, PREG_OFFSET_CAPTURE ) ) {
			return $output;
		}

		[ $link, $offset ] = end( $links[0] );
		$position          = $offset + strlen( $link );
		$args              = [
			'action' => self::ACTION,
			'name'   => self::NONCE,
			'id'     => $this->get_id( absint( $atts['id'] ) ),
		];

		// Conditional downloads submit their own form.
		if ( preg_match( '#<form\b[^>]*\bclass="[^"]*\bsdm-download-form\b[^"]*"[^>]*>#i', $output, $matches, PREG_OFFSET_CAPTURE, $position ) ) {
			$position = $matches[0][1] + strlen( $matches[0][0] );
		}

		return substr_replace( $output, HCaptcha::form( $args ), $position, 0 );
	}

	/**
	 * Verify Simple Download Monitor captcha.
	 *
	 * @noinspection ForgottenDebugOutputInspection
	 * @noinspection PhpUnreachableStatementInspection
	 */
	public function verify(): void {
		// The native action fires after Simple Download Monitor selects a download request,
		// and before it validates the item or dispatches the file.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$download_id = isset( $_REQUEST['download_id'] ) ? absint( $_REQUEST['download_id'] ) : 0;
		$expected_id = $this->get_id( $download_id );
		$method      = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- The hCaptcha nonce is verified below.
		$data = 'POST' === $method ? $_POST : $_GET;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checking whether an unsigned direct link needs a challenge.
		if ( 'GET' === $method && ! isset( $data[ self::NONCE ] ) && $download_id ) {
			$this->show_direct_download_challenge( $download_id );

			return; // For testing purposes.
		}

		$error_message = API::verify_post_data( self::NONCE, self::ACTION, $data, $expected_id );

		if ( null === $error_message ) {
			return;
		}

		wp_die(
			esc_html( $error_message ),
			'hCaptcha',
			[
				'back_link' => true,
				'response'  => 403,
			]
		);
	}

	/**
	 * Show a challenge for an unprotected direct download link.
	 *
	 * @param int $download_id Download ID.
	 *
	 * @return void
	 */
	private function show_direct_download_challenge( int $download_id ): void {
		$query_args = [
			'sdm_process_download' => 1,
			'download_id'          => $download_id,
		];

		if ( '1' === Request::filter_input( INPUT_GET, 'sdm_ignore_logging' ) ) {
			$query_args['sdm_ignore_logging'] = 1;
		}

		$url    = add_query_arg( $query_args, home_url( '/' ) );
		$widget = HCaptcha::form(
			[
				'action' => self::ACTION,
				'name'   => self::NONCE,
				'id'     => $this->get_id( $download_id ),
			]
		);

		status_header( 200 );
		nocache_headers();
		echo '<!doctype html><html ';
		language_attributes();
		echo '><head><meta charset="';
		bloginfo( 'charset' );
		echo '"><meta name="viewport" content="width=device-width, initial-scale=1">';
		wp_head();
		echo '</head><body ';
		body_class();
		echo '><main class="sdm_dl_request_intermediate_page_content"><h1>';
		esc_html_e( 'Verify to download', 'hcaptcha-for-forms-and-more' );
		echo '</h1><form class="hcaptcha-sdm-direct-download" method="post" action="' . esc_url( $url ) . '">';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HCaptcha::form() returns trusted widget markup.
		echo $widget;
		echo '<button type="submit">';
		esc_html_e( 'Download', 'hcaptcha-for-forms-and-more' );
		echo '</button></form></main>';
		wp_footer();
		echo '</body></html>';

		exit;
	}

	/**
	 * Get the widget identity for a download.
	 *
	 * @param int $download_id Download ID.
	 *
	 * @return array
	 */
	private function get_id( int $download_id ): array {
		return [
			'source'  => HCaptcha::get_class_source( __CLASS__ ),
			'form_id' => $download_id,
		];
	}

	/**
	 * Enqueue Simple Download Monitor script.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		if ( ! hcaptcha()->form_shown ) {
			return;
		}

		$min = hcap_min_suffix();

		wp_enqueue_script(
			self::HANDLE,
			HCAPTCHA_URL . "/assets/js/hcaptcha-simple-download-monitor$min.js",
			[ 'jquery' ],
			HCAPTCHA_VERSION,
			true
		);
	}

	/**
	 * Load the unbundled source as a module so its imports work with SCRIPT_DEBUG.
	 *
	 * @param string|mixed $tag    Script tag.
	 * @param string       $handle Script handle.
	 * @param string       $src    Script source.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_type_module( $tag, string $handle, string $src ): string {
		$tag = (string) $tag;

		if ( self::HANDLE !== $handle ) {
			return $tag;
		}

		return HCaptcha::add_type_module( $tag );
	}
}
