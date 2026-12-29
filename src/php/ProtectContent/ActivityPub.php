<?php
/**
 * ActivityPub class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\ProtectContent;

use WP_Post;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Class ActivityPub.
 *
 * The ActivityPub plugin gives other servers own documents of posts, comments and terms. Such a server cannot pass
 * the challenge, so a document of protected content is replaced by its ID.
 */
class ActivityPub {

	/**
	 * Post type of the activities, which the plugin has sent.
	 */
	private const OUTBOX_POST_TYPE = 'ap_outbox';

	/**
	 * Content protection.
	 *
	 * @var ProtectContent
	 */
	private ProtectContent $protection;

	/**
	 * Class constructor.
	 *
	 * @param ProtectContent $protection Content protection.
	 */
	public function __construct( ProtectContent $protection ) {
		$this->protection = $protection;
	}

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	public function init_hooks(): void {
		add_filter( 'activitypub_queried_object', [ $this, 'protect_object' ], PHP_INT_MAX );
		add_filter( 'rest_request_after_callbacks', [ $this, 'protect_collection' ], PHP_INT_MAX, 3 );
	}

	/**
	 * Refuse to show an object as a document at an address, which does not lead to the page of this object.
	 *
	 * The plugin finds objects by parameters, which the main query and its protection do not know.
	 *
	 * @param object|mixed $wp_object Object found by the plugin.
	 *
	 * @return object|mixed|null
	 */
	public function protect_object( $wp_object ) {
		if ( $wp_object instanceof WP_Post && self::OUTBOX_POST_TYPE === $wp_object->post_type ) {
			$is_hidden = $this->is_hidden_id( get_post_meta( $wp_object->ID, '_activitypub_object_id', true ) );
		} else {
			$is_hidden = $this->protection->is_hidden_object( $wp_object );
		}

		return $is_hidden ? null : $wp_object;
	}

	/**
	 * Remove protected content from the outbox, featured posts and other collections.
	 *
	 * @param mixed           $response Existing REST response.
	 * @param array           $handler  Matched route handler.
	 * @param WP_REST_Request $request  REST request.
	 *
	 * @return mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function protect_collection( $response, array $handler, WP_REST_Request $request ) {
		if ( ! $response instanceof WP_REST_Response || 0 !== stripos( $request->get_route(), '/activitypub/' ) ) {
			return $response;
		}

		$data = $response->get_data();
		if ( preg_match( '#^/activitypub/[^/]+/(?:users|actors)/([1-9][0-9]*)/?$#i', $request->get_route(), $match ) ) {
			$user = get_userdata( (int) $match[1] );
			if ( $user && ( $data['url'] ?? '' ) === get_author_posts_url( $user->ID, $user->user_nicename ) && $this->protection->is_hidden_author( $user ) ) {
				$data['summary'] = '';
				unset( $data['summaryMap'] );
			}
		}

		foreach ( [ 'orderedItems', 'items' ] as $key ) {
			if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
				$data[ $key ] = array_map( [ $this, 'protect_item' ], $data[ $key ] );
			}
		}

		$response->set_data( $data );

		return $response;
	}

	/**
	 * Remove protected content from an item of a collection.
	 *
	 * @param array|string|mixed $item An activity with its object, a document or an ID.
	 *
	 * @return array|string|mixed
	 */
	private function protect_item( $item ) {
		if ( ! is_array( $item ) ) {
			return $item;
		}

		if ( isset( $item['object']['id'] ) && $this->is_hidden_id( $item['object']['id'] ) ) {
			$item['object'] = $item['object']['id'];
		}

		return isset( $item['id'] ) && $this->is_hidden_id( $item['id'] ) ? $item['id'] : $item;
	}

	/**
	 * Whether an ID belongs to protected content of this site.
	 *
	 * @param string|mixed $id ID of a document.
	 *
	 * @return bool
	 */
	private function is_hidden_id( $id ): bool {
		if ( ! is_string( $id ) || wp_parse_url( $id, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return false;
		}

		wp_parse_str( (string) wp_parse_url( $id, PHP_URL_QUERY ), $args );

		$comment = empty( $args['c'] ) ? null : get_comment( (int) $args['c'] );

		return $comment ? $this->protection->is_hidden_object( $comment ) : $this->protection->is_hidden_link( 0, $id );
	}
}
