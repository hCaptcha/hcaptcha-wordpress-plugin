<?php
/**
 * NativeExports class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\ProtectContent;

use WP_Error;
use WP_Post;

/**
 * Apply the source object's protection at serializers that bypass WP_Query filters.
 */
class NativeExports {

	/**
	 * Content protection for the current site and visitor.
	 *
	 * @var ProtectContent
	 */
	private ProtectContent $protection;

	/**
	 * Constructor.
	 *
	 * @param ProtectContent $protection Content protection.
	 */
	public function __construct( ProtectContent $protection ) {
		$this->protection = $protection;
	}

	/** Register the native final-output boundaries. */
	public function init_hooks(): void {
		add_filter( 'edd_api_products_product', [ $this, 'protect_record' ], PHP_INT_MAX );
		add_filter( 'edd_api_products', [ $this, 'protect_collections' ], PHP_INT_MAX );
		add_filter( 'give_api_forms_form', [ $this, 'protect_record' ], PHP_INT_MAX );
		add_filter( 'give_api_output_data', [ $this, 'protect_collections' ], PHP_INT_MAX );
		add_filter( 'elementor/markdown/should_serve', [ $this, 'protect_markdown' ], PHP_INT_MAX, 2 );
		add_filter( 'post_password_required', [ $this, 'protect_markdown_password' ], PHP_INT_MAX, 2 );
		add_filter( 'wp_pre_execute_ability', [ $this, 'protect_ability' ], PHP_INT_MAX, 3 );
		add_action( 'wp_before_execute_ability', [ $this, 'protect_ability_execution' ], -PHP_INT_MAX, 2 );
		add_filter( 'em_object_json_encode_pre', [ $this, 'protect_map' ], PHP_INT_MAX );
		add_action( 'wp_ajax_nopriv_eael_product_quickview_popup', [ $this, 'protect_quick_view' ], -PHP_INT_MAX );
		add_action( 'wp_ajax_eael_product_quickview_popup', [ $this, 'protect_quick_view' ], -PHP_INT_MAX );
	}

	/**
	 * Remove the whole native record rather than only its main content field.
	 *
	 * @param mixed $record Serialized native form or product.
	 * @return mixed
	 */
	public function protect_record( $record ) {
		$id = is_array( $record ) ? ( $record['info']['id'] ?? 0 ) : 0;

		return is_scalar( $id ) && $id && $this->protection->is_hidden_object( get_post( (int) $id ) ) ? [] : $record;
	}

	/**
	 * Omit hidden records from collections and retain the native array representation.
	 *
	 * @param mixed $data Native API response.
	 * @return mixed
	 */
	public function protect_collections( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}

		foreach ( [ 'products', 'forms' ] as $key ) {
			if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
				$data[ $key ] = array_values( array_filter( array_map( [ $this, 'protect_record' ], $data[ $key ] ) ) );
			}
		}

		return $data;
	}

	/**
	 * A different representation of a post retains its own clearance requirement.
	 *
	 * @param bool    $allowed Native permission.
	 * @param WP_Post $post Selected post.
	 * @return bool
	 */
	public function protect_markdown( $allowed, WP_Post $post ): bool {
		return $allowed && ! $this->protection->is_hidden_object( $post );
	}

	/**
	 * Agent Ready checks the selected post's native password boundary before exporting.
	 *
	 * Its .md resolver does not replace the main queried object. Keep this adapter
	 * limited to markdown requests so ordinary WordPress password forms are unchanged.
	 *
	 * @param bool    $required Native password requirement.
	 * @param WP_Post $post Selected post.
	 * @return bool
	 */
	public function protect_markdown_password( $required, $post ): bool {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read only to classify the native serializer.
		$uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read only to classify the native serializer.
		$accept = isset( $_SERVER['HTTP_ACCEPT'] ) && is_string( $_SERVER['HTTP_ACCEPT'] ) ? wp_unslash( $_SERVER['HTTP_ACCEPT'] ) : '';
		$path   = rawurldecode( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Strict read-only representation comparison, not output or a submission.
		$markdown = '.md' === substr( $path, -3 ) || 'markdown' === ( $_GET['format'] ?? null ) || false !== stripos( $accept, 'text/markdown' );

		return (bool) $required || ( $markdown && $post instanceof WP_Post && $this->protection->is_hidden_object( $post ) );
	}

	/**
	 * Deny the native public read-page-content ability before its callback runs.
	 *
	 * @param mixed  $pre Existing short-circuit result.
	 * @param string $name Ability name.
	 * @param mixed  $input Ability input.
	 * @return mixed
	 */
	public function protect_ability( $pre, string $name, $input ) {
		return ! is_wp_error( $pre ) && $this->is_hidden_ability_input( $name, $input ) ? $this->access_error() : $pre;
	}

	/**
	 * Retain the same boundary on core versions without a short-circuit filter.
	 *
	 * @param string $name Ability name.
	 * @param mixed  $input Validated ability input.
	 */
	public function protect_ability_execution( string $name, $input ): void {
		if ( $this->is_hidden_ability_input( $name, $input ) ) {
			wp_die( esc_html( $this->access_error()->get_error_message() ), '', [ 'response' => 403 ] );
		}
	}

	/**
	 * Match only the native tool and its validated integer source selector.
	 *
	 * @param string $name Ability name.
	 * @param mixed  $input Ability input.
	 * @return bool
	 */
	private function is_hidden_ability_input( string $name, $input ): bool {
		if ( 'elementor-webmcp/read-page-content' !== $name || ( ! is_array( $input ) && ! is_object( $input ) ) ) {
			return false;
		}

		$id = ( (array) $input )['id'] ?? null;
		if ( true !== rest_validate_value_from_schema(
			$id,
			[
				'type'    => 'integer',
				'minimum' => 1,
			]
		) ) {
			return false;
		}

		return $this->protection->is_hidden_object( get_post( (int) $id ) );
	}

	/**
	 * Check location pins at the common serializer, including native password fallbacks.
	 *
	 * @param mixed $data Native JSON data.
	 * @return mixed
	 */
	public function protect_map( $data ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Selecting a read-only native map operation.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Strict comparison with the native selector.
		$single   = 'get_location' === ( $_REQUEST['em_ajax_action'] ?? null );
		$multiple = ( ! empty( $_REQUEST['em_ajax'] ) || ! empty( $_REQUEST['em_ajax_action'] ) ) &&
			in_array( $_REQUEST['query'] ?? null, [ 'GlobalMapData', 'GlobalEventsMapData' ], true );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! is_array( $data ) || ! function_exists( 'em_get_location' ) || ( ! $single && ! $multiple ) ) {
			return $data;
		}

		if ( $single ) {
			return $this->is_hidden_location( $data ) ? [
				'location_id'        => 0,
				'location_latitude'  => 0,
				'location_longitude' => 0,
				'location_name'      => __( 'Undisclosed Location', 'hcaptcha-for-forms-and-more' ),
			] : $data;
		}

		return array_values(
			array_filter(
				$data,
				function ( $location ): bool {
					return ! $this->is_hidden_location( $location );
				}
			)
		);
	}

	/**
	 * Resolve a native location ID to its owning WordPress source, not a submitted post ID.
	 *
	 * @param mixed $data Serialized map pin.
	 * @return bool
	 */
	private function is_hidden_location( $data ): bool {
		$id = is_array( $data ) ? ( $data['location_id'] ?? 0 ) : 0;
		if ( ! is_scalar( $id ) || ! $id ) {
			return false;
		}
		$location = em_get_location( (int) $id );

		return ! empty( $location->post_id ) && $this->protection->source_hidden( (int) ( $location->blog_id ?? 0 ), (int) $location->post_id );
	}

	/** Stop the native quick-view renderer before it reads the selected product. */
	public function protect_quick_view(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read-only guard; the native callback still validates its own nonce.
		$id     = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$post   = $id ? get_post( $id ) : null;
		$parent = $post && 'product_variation' === $post->post_type ? get_post( $post->post_parent ) : null;

		if ( $this->protection->is_hidden_object( $post ) || $this->protection->is_hidden_object( $parent ) ) {
			wp_send_json_error( $this->access_error(), 403 );
		}
	}

	/** Return the ordinary content-protection error for machine-readable requests. */
	private function access_error(): WP_Error {
		return new WP_Error(
			'hcaptcha_content_protected',
			__( 'Complete the content protection challenge before accessing this resource.', 'hcaptcha-for-forms-and-more' ),
			[ 'status' => 403 ]
		);
	}
}
