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
		add_action( 'wpdm_onstart_download', [ $this, 'verify' ] );
		add_action( 'wp_head', [ $this, 'print_inline_styles' ], 20 );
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

				$widget = HCaptcha::form(
					[
						'action' => self::ACTION,
						'name'   => self::NONCE,
						'id'     => $this->get_expected_id( $package_id ),
					]
				);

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

	.w3eden .hcaptcha-download-manager .btn-primary {
		background-color: var(--color-primary) !important;
		color: #fff !important;
	}
';

		HCaptcha::css_display( $css );
	}
}
