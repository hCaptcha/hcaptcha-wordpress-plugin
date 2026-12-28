<?php
/**
 * DownloadManager class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\DownloadManager;

use HCaptcha\Helpers\API;
use HCaptcha\Helpers\HCaptcha;

/**
 * Class DownloadManager.
 */
class DownloadManager {

	/**
	 * Nonce action.
	 */
	private const ACTION = 'hcaptcha_download_manager';

	/**
	 * Nonce name.
	 */
	private const NONCE = 'hcaptcha_download_manager_nonce';

	/**
	 * Number of package table shortcodes currently rendering.
	 *
	 * @var int
	 */
	private int $table_depth = 0;

	/**
	 * DownloadManager constructor.
	 */
	public function __construct() {
		$this->init_hooks();
	}

	/**
	 * Add hooks.
	 *
	 * @return void
	 */
	public function init_hooks(): void {
		add_filter( 'wdm_before_fetch_template', [ $this, 'filter_template_vars' ], 10, 2 );
		add_filter( 'wpdm_download_link', [ $this, 'add_hcaptcha' ], 10, 2 );
		add_filter( 'pre_do_shortcode_tag', [ $this, 'begin_table' ], PHP_INT_MAX, 2 );
		add_filter( 'do_shortcode_tag', [ $this, 'render_table_widgets' ], 9, 2 );
		add_filter( 'do_shortcode_tag', [ $this, 'filter_table_search' ], 10, 3 );
		add_action( 'wpdm_onstart_download', [ $this, 'verify' ] );
		add_action( 'wp_head', [ $this, 'print_inline_styles' ], 20 );
	}

	/**
	 * Download Manager prepares links for every package before selecting the displayed columns.
	 *
	 * @param mixed  $output Short-circuit value.
	 * @param string $tag    Shortcode name.
	 *
	 * @return mixed
	 */
	public function begin_table( $output, string $tag ) {
		if ( 'wpdm_all_packages' === $tag && false === $output ) {
			++$this->table_depth;
		}

		return $output;
	}

	/**
	 * Register widgets only for download controls included in the rendered table.
	 *
	 * @param mixed  $output Shortcode output.
	 * @param string $tag    Shortcode name.
	 *
	 * @return mixed
	 */
	public function render_table_widgets( $output, string $tag ) {
		if ( 'wpdm_all_packages' !== $tag || ! $this->table_depth ) {
			return $output;
		}

		--$this->table_depth;

		if ( ! is_string( $output ) || false === strpos( $output, '<!--hcaptcha-wpdm-' ) ) {
			return $output;
		}

		return preg_replace_callback(
			'~<!--hcaptcha-wpdm-([1-9][0-9]*)-->~',
			function ( $matches ) {
				return $this->get_widget( (int) $matches[1] );
			},
			$output
		) ?? $output;
	}

	/**
	 * Get a package-specific widget.
	 *
	 * @param int $package_id Package ID.
	 *
	 * @return string
	 */
	private function get_widget( int $package_id ): string {
		return HCaptcha::form(
			[
				'action' => self::ACTION,
				'name'   => self::NONCE,
				'id'     => $this->get_expected_id( $package_id ),
			]
		);
	}

	/**
	 * Keep the invisible widget disclosure visible but out of the DataTables search index.
	 *
	 * @param string|mixed $output Shortcode output.
	 * @param string       $tag    Shortcode name.
	 * @param array|string $atts   Shortcode attributes.
	 *
	 * @return mixed
	 */
	public function filter_table_search( $output, string $tag, $atts ) {
		if ( 'wpdm_all_packages' !== $tag || empty( $atts['jstable'] ) || ! is_string( $output ) ||
			false === strpos( $output, 'hcaptcha-invisible-disclosure' ) ) {
			return $output;
		}

		// DataTables detects data-search on the first row, even when that download is locked.
		$columns = explode( '|', $atts['cols'] ?? 'page_link|categories|update_date|download_link' );
		$indexes = [];

		foreach ( $columns as $index => $column ) {
			if ( array_intersect( explode( ',', $column ), [ 'download_link', 'download_link_extended', 'download_link_popup' ] ) ) {
				$indexes[] = $index;
			}
		}

		if ( ! $indexes ) {
			return $output;
		}

		return preg_replace_callback(
			'~<td\b([^>]*\b__dt_col_(?:' . implode( '|', $indexes ) . ')\b[^>]*)>(.*?)</td>~is',
			static function ( $matches ) {
				if ( preg_match( '/\bdata-(?:search|filter)\s*=/i', $matches[1] ) ) {
					return $matches[0];
				}

				$content = preg_replace( '~<p class="hcaptcha-invisible-disclosure">.*?</p>~is', ' ', $matches[2] );
				$search  = wp_strip_all_tags( $content, true );

				return '<td' . $matches[1] . ' data-search="' . esc_attr( $search ) . '">' . $matches[2] . '</td>';
			},
			$output
		) ?? $output;
	}

	/**
	 * Add hCaptcha to the download controls used by this package template.
	 *
	 * @param array|mixed $vars     Package template variables.
	 * @param string      $template Template markup with unresolved tags.
	 *
	 * @return array
	 */
	public function filter_template_vars( $vars, string $template ): array {
		$vars = (array) $vars;

		foreach ( [ 'download_link', 'download_link_extended', 'download_link_popup' ] as $tag ) {
			if ( isset( $vars[ $tag ] ) && false !== strpos( $template, '[' . $tag . ']' ) ) {
				$vars[ $tag ] = $this->add_hcaptcha( $vars[ $tag ], $vars );
			}
		}

		return $vars;
	}

	/**
	 * Turn a native download link into a package-specific POST form.
	 *
	 * @param string|mixed $link Native download control.
	 * @param array        $vars Package data.
	 *
	 * @return string
	 */
	public function add_hcaptcha( $link, array $vars ): string {
		$link       = (string) $link;
		$package_id = $this->get_package_id( $vars );

		if ( ! $package_id || false === strpos( $link, 'wpdm-download-link' ) ) {
			return $link;
		}

		return preg_replace_callback(
			'~<a\s+([^>]+)>(.*?)</a>~is',
			function ( $matches ) use ( $package_id ) {
				$attrs   = wp_kses_hair( $matches[1], wp_allowed_protocols() );
				$classes = wp_parse_list( $attrs['class']['value'] ?? '' );

				if ( ! in_array( 'wpdm-download-link', $classes, true ) || in_array( 'wpdm-download-locked', $classes, true ) ) {
					return $matches[0];
				}

				$url = $attrs['data-downloadurl']['value'] ?? $attrs['href']['value'] ?? '';
				$url = wp_validate_redirect( wp_specialchars_decode( $url, ENT_QUOTES ) );

				if ( '' === $url || '#' === $url[0] ) {
					return $matches[0];
				}

				$widget       = $this->table_depth ? "<!--hcaptcha-wpdm-$package_id-->" : $this->get_widget( $package_id );
				$button_class = implode( ' ', array_diff( $classes, [ 'download-on-click' ] ) );

				return '<form method="post" action="' . esc_url( $url ) . '" class="hcaptcha-download-manager">' . $widget .
					'<button type="submit" class="' . esc_attr( $button_class ) . '">' . $matches[2] . '</button></form>';
			},
			$link
		) ?? $link;
	}

	/**
	 * Verify request.
	 *
	 * @param array|null $package Download Manager package being downloaded.
	 *
	 * @return void
	 * @noinspection ForgottenDebugOutputInspection
	 * @noinspection PhpMissingParamTypeInspection
	 */
	public function verify( $package ): void {
		$package_id = $this->get_package_id( $package );
		$result     = $package_id > 0 ?
			API::verify( $this->get_entry( $package_id ) ) :
			hcap_get_error_messages()['bad-signature'];

		if ( null === $result ) {
			return;
		}

		wp_die(
			esc_html( $result ),
			esc_html__( 'hCaptcha error', 'hcaptcha-for-forms-and-more' ),
			[
				'back_link' => true,
				'response'  => 303,
			]
		);
	}

	/**
	 * Get entry.
	 *
	 * @param int $package_id Download Manager package ID.
	 *
	 * @return array
	 */
	private function get_entry( int $package_id ): array {
		return [
			'nonce_name'   => self::NONCE,
			'nonce_action' => self::ACTION,
			'expected_id'  => $this->get_expected_id( $package_id ),
			'data'         => [ 'package_id' => $package_id ],
		];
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
	 * Get a positive package ID without reinterpreting malformed values.
	 *
	 * @param mixed $package Download Manager package data.
	 *
	 * @return int
	 */
	private function get_package_id( $package ): int {
		if ( ! is_array( $package ) || ! isset( $package['ID'] ) ) {
			return 0;
		}

		$id = $package['ID'];

		if ( is_int( $id ) ) {
			return max( $id, 0 );
		}

		if ( ! is_string( $id ) || ! ctype_digit( $id ) ) {
			return 0;
		}

		$id = ltrim( $id, '0' );

		return '' !== $id && (string) (int) $id === $id ? (int) $id : 0;
	}

	/**
	 * Print inline styles.
	 *
	 * @return void
	 * @noinspection CssUnusedSymbol
	 * @noinspection CssUnresolvedCustomProperty
	 */
	public function print_inline_styles(): void {
		/* language=CSS */
		$css = '
	.hcaptcha-download-manager .h-captcha {
		margin-bottom: 1rem;
	}

	/* Allow the Panel footer to wrap a normal widget and two 15px gutters. */
	.w3eden .card-footer .row > .col-6:has(.hcaptcha-download-manager .h-captcha[data-size="normal"]) {
		flex: 1 0 50%;
		min-width: min(100%, 332px);
		max-width: 100%;
	}

	.w3eden .hcaptcha-download-manager .btn-primary {
		background-color: var(--color-primary) !important;
		color: #fff !important;
	}
';

		HCaptcha::css_display( $css );
	}
}
