<?php
/**
 * The 'Request' class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\Helpers;

use WP_Rewrite;

/**
 * Class Request.
 */
class Request {

	/**
	 * Check if it is a frontend request.
	 *
	 * @param bool $check_rest Whether to check if it is a REST request.
	 *
	 * @return bool
	 */
	public static function is_frontend( bool $check_rest = true ): bool {
		return ! (
			self::is_xml_rpc() || self::is_cli() ||
			is_admin() || wp_doing_ajax() || wp_doing_cron() ||
			( $check_rest && self::is_rest() )
		);
	}

	/**
	 * Check if it is the xml-rpc request.
	 *
	 * @return bool
	 */
	public static function is_xml_rpc(): bool {
		return defined( 'XMLRPC_REQUEST' ) && constant( 'XMLRPC_REQUEST' );
	}

	/**
	 * Check of it is a CLI request
	 *
	 * @return bool
	 */
	public static function is_cli(): bool {
		return defined( 'WP_CLI' ) && constant( 'WP_CLI' ) && class_exists( 'WP_CLI', false );
	}

	/**
	 * Check if it is a WooCommerce AJAX request.
	 *
	 * @return bool
	 */
	public static function is_wc_ajax(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return is_plugin_active( 'woocommerce/woocommerce.php' ) && isset( $_GET['wc-ajax'] );
	}

	/**
	 * Checks if the current request is a WP REST API request.
	 *
	 * Case #1: After WP_REST_Request initialization
	 * Case #2: Support "plain" permalink settings
	 * Case #3: It can happen that WP_Rewrite is not yet initialized,
	 *          so do this (wp-settings.php)
	 * Case #4: URL Path begins with wp-json/ (your REST prefix)
	 *          Also supports WP installations in subfolders
	 *
	 * @return bool
	 * @author matzeeable
	 */
	public static function is_rest(): bool {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return false;
		}

		// Case #1.
		if ( defined( 'REST_REQUEST' ) && constant( 'REST_REQUEST' ) ) {
			return true;
		}

		// Case #2.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing
		$rest_route  = self::filter_input( isset( $_POST['rest_route'] ) ? INPUT_POST : INPUT_GET, 'rest_route' );
		$script_name = self::filter_input( INPUT_SERVER, 'SCRIPT_NAME' );

		// WordPress lets an explicit body/query value override the REST rewrite, including an empty value.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- Classifying a request, not accepting a submission.
		if ( isset( $_POST['rest_route'] ) || isset( $_GET['rest_route'] ) ) {
			return is_string( $rest_route ) && ! empty( $rest_route ) &&
				0 === strpos( $rest_route, '/' ) && is_string( $script_name ) && 'index.php' === basename( $script_name );
		}

		// Case #3.
		global $wp_rewrite;

		$initial_wp_rewrite = $wp_rewrite;

		if ( null === $wp_rewrite ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$wp_rewrite = new WP_Rewrite();
		}

		// Case #4.
		$current_url = (string) wp_parse_url( add_query_arg( [] ), PHP_URL_PATH );
		$rest_url    = rest_url();
		$rest_path   = rtrim( (string) wp_parse_url( $rest_url, PHP_URL_PATH ), '/' );
		$rest_query  = wp_parse_url( $rest_url, PHP_URL_QUERY );

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$wp_rewrite = $initial_wp_rewrite;

		// Plain permalinks route REST via the query, not the /index.php path.
		if ( '' === $rest_path || ( is_string( $rest_query ) && preg_match( '/(?:^|&)rest_route=/', $rest_query ) ) ) {
			return false;
		}

		return $current_url === $rest_path || 0 === strpos( $current_url, $rest_path . '/' );
	}

	/**
	 * Check if it is a POST request.
	 *
	 * @return bool
	 */
	public static function is_post(): bool {
		$request_method = isset( $_SERVER['REQUEST_METHOD'] )
			? strtoupper( filter_var( wp_unslash( $_SERVER['REQUEST_METHOD'] ), FILTER_SANITIZE_FULL_SPECIAL_CHARS ) )
			: '';

		return 'POST' === $request_method;
	}

	/**
	 * Filter input in WP style.
	 * Nonce must be checked in the calling function.
	 *
	 * @param int    $type     Input type.
	 * @param string $var_name Variable name.
	 *
	 * @return array|string
	 */
	public static function filter_input( int $type, string $var_name ) {
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		switch ( $type ) {
			case INPUT_GET:
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return isset( $_GET[ $var_name ] ) ? self::sanitize_data( $_GET[ $var_name ] ) : '';
			case INPUT_POST:
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				return isset( $_POST[ $var_name ] ) ? self::sanitize_data( $_POST[ $var_name ] ) : '';
			case INPUT_SERVER:
				return isset( $_SERVER[ $var_name ] ) ? self::sanitize_data( $_SERVER[ $var_name ] ) : '';
			case INPUT_COOKIE:
				return isset( $_COOKIE[ $var_name ] ) ? self::sanitize_data( $_COOKIE[ $var_name ] ) : '';
			default:
				return '';
		}
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
	}

	/**
	 * Sanitize data.
	 *
	 * @param array|string $data Data to sanitize.
	 *
	 * @return array|string
	 */
	private static function sanitize_data( $data ) {
		if ( is_array( $data ) ) {
			return array_map( [ self::class, 'sanitize_data' ], $data );
		}

		return is_scalar( $data ) ? sanitize_text_field( wp_unslash( $data ) ) : '';
	}

	/**
	 * Check if an IP is in a given range.
	 *
	 * @param string $ip    IP address.
	 * @param string $range IP range.
	 *
	 * @return bool
	 */
	public static function is_ip_in_range( string $ip, string $range ): bool {
		$ip    = trim( $ip );
		$range = trim( $range );

		if ( strpos( $range, '/' ) !== false ) {
			// CIDR range.
			[ $subnet, $bits ] = explode( '/', $range, 2 );

			if ( ! preg_match( '/^[0-9]+$/D', $bits ) ) {
				return false;
			}

			$bits = (int) $bits;

			// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged
			$ip_bin     = @inet_pton( $ip );
			$subnet_bin = @inet_pton( $subnet );
			// phpcs:enable WordPress.PHP.NoSilencedErrors.Discouraged

			if ( false === $ip_bin || false === $subnet_bin || strlen( $ip_bin ) !== strlen( $subnet_bin ) ) {
				return false;
			}

			$max_bits = strlen( $ip_bin ) * 8;

			if ( $bits < 0 || $bits > $max_bits ) {
				return false;
			}

			// Build mask.
			$mask = str_repeat( "\xff", intdiv( $bits, 8 ) );

			if ( $bits % 8 ) {
				$mask .= chr( ( 0xff << ( 8 - $bits % 8 ) ) & 0xff );
			}

			$ip_bin_len = strlen( $ip_bin );
			$mask       = str_pad( $mask, $ip_bin_len, "\0" );

			// Apply mask and check equality.
			for ( $i = 0; $i < $ip_bin_len; $i++ ) {
				$mask_ord = ord( $mask[ $i ] );

				if ( ( ord( $ip_bin[ $i ] ) & $mask_ord ) !== ( ord( $subnet_bin[ $i ] ) & $mask_ord ) ) {
					return false;
				}
			}

			return true;
		}

		if ( strpos( $range, '-' ) !== false ) {
			// IP-IP range.
			[ $start, $end ] = explode( '-', $range, 2 );

			// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged
			$start_dec = @inet_pton( trim( $start ) );
			$end_dec   = @inet_pton( trim( $end ) );
			$ip_dec    = @inet_pton( $ip );
			// phpcs:enable WordPress.PHP.NoSilencedErrors.Discouraged

			if (
				false === $start_dec || false === $end_dec || false === $ip_dec ||
				strlen( $ip_dec ) !== strlen( $start_dec ) || strlen( $ip_dec ) !== strlen( $end_dec )
			) {
				return false;
			}

			return strcmp( $ip_dec, $start_dec ) >= 0 && strcmp( $ip_dec, $end_dec ) <= 0;
		}

		// Compare valid addresses as bytes so equivalent IPv6 spellings have the same policy.
		// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged
		$ip_bin    = @inet_pton( $ip );
		$range_bin = @inet_pton( $range );
		// phpcs:enable WordPress.PHP.NoSilencedErrors.Discouraged

		return false !== $ip_bin && false !== $range_bin && $ip_bin === $range_bin;
	}

	/**
	 * Get the current URL.
	 *
	 * @return string
	 */
	public static function current_url(): string {
		$parsed_home_url = wp_parse_url( home_url() );

		$url = $parsed_home_url['scheme'] . '://' . $parsed_home_url['host'];

		if ( ! empty( $parsed_home_url['port'] ) ) {
			$url .= ':' . $parsed_home_url['port'];
		}

		// Text sanitization strips percent-encoded octets before WordPress can resolve the URL.
		if ( isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The assembled URL is sanitized below.
			$url .= wp_unslash( $_SERVER['REQUEST_URI'] );
		}

		return sanitize_url( $url );
	}
}
