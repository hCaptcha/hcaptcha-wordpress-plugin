<?php
/**
 * ArchiveUrls class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\ProtectContent;

use WP_Query;
use WP_Term;

/**
 * Class ArchiveUrls.
 *
 * WordPress shows the same list of posts at its own address and, selected by parameters, at any other one.
 */
class ArchiveUrls {

	/**
	 * Main query.
	 *
	 * @var WP_Query
	 */
	private WP_Query $query;

	/**
	 * Parameters of the request, before plugins and themes change the query.
	 *
	 * @var array
	 */
	private array $vars;

	/**
	 * Class constructor.
	 *
	 * @param WP_Query $query Main query.
	 */
	public function __construct( WP_Query $query ) {
		$this->query = $query;
		$this->vars  = (array) $query->query;
	}

	/**
	 * Get own addresses of every list selected by the request.
	 *
	 * @return array[] Equal addresses of each list.
	 */
	public function get(): array {
		$urls = array_merge(
			$this->get_term_urls(),
			$this->get_post_type_urls(),
			$this->get_author_urls(),
			$this->get_date_urls(),
			$this->get_posts_page_urls()
		);

		$archives   = array_chunk( array_unique( array_filter( $urls, 'is_string' ) ), 1 );
		$archives[] = $this->get_search_urls();

		return $archives;
	}

	/**
	 * Get addresses of all selected terms. WordPress reports only the first one, and none on the posts page.
	 *
	 * @return array
	 */
	private function get_term_urls(): array {
		$object = $this->query->get_queried_object();
		$terms  = [ $object instanceof WP_Term ? [ $object ] : [] ];

		$query             = new WP_Query();
		$query->query_vars = $query->fill_query_vars( $this->vars );

		$query->parse_tax_query( $query->query_vars );

		foreach ( $query->tax_query->queries as $clause ) {
			$terms[] = $this->get_clause_terms( (array) $clause );
		}

		return array_map( 'get_term_link', array_merge( ...$terms ) );
	}

	/**
	 * Get terms selected by a clause of a taxonomy query.
	 *
	 * @param array $clause Clause.
	 *
	 * @return array
	 */
	private function get_clause_terms( array $clause ): array {
		$values = array_filter( (array) ( $clause['terms'] ?? [] ) );

		if ( ! $values || 'NOT IN' === $clause['operator'] ) {
			return [];
		}

		$field = in_array( $clause['field'], [ 'slug', 'name', 'term_taxonomy_id' ], true ) ? $clause['field'] : 'include';
		$terms = get_terms(
			[
				'get'      => 'all',
				'taxonomy' => $clause['taxonomy'],
				$field     => $values,
			]
		);

		return is_array( $terms ) ? $terms : [];
	}

	/**
	 * Get addresses of selected post types. A list of types is not reported as an archive.
	 *
	 * @return array
	 */
	private function get_post_type_urls(): array {
		$types = array_filter( (array) ( $this->vars['post_type'] ?? [] ), 'is_string' );

		if ( $this->query->is_post_type_archive( 'product' ) ) {
			// WooCommerce selects the products itself when the shop is the front page.
			$types[] = 'product';
		}

		// Posts have the posts page instead of an archive.
		return array_map( [ self::class, 'get_post_type_url' ], array_diff( array_unique( $types ), [ 'post' ] ) );
	}

	/**
	 * Get address of a post type archive.
	 *
	 * @param string $type Post type.
	 *
	 * @return string|false
	 */
	public static function get_post_type_url( string $type ) {
		$shop = 'product' === $type && function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'shop' ) : 0;

		return $shop > 0 ? get_permalink( $shop ) : get_post_type_archive_link( $type );
	}

	/**
	 * Get addresses of selected authors.
	 *
	 * @return array
	 */
	private function get_author_urls(): array {
		if ( ! $this->query->is_author() && empty( $this->vars['author'] ) && empty( $this->vars['author_name'] ) ) {
			return [];
		}

		$author = (string) $this->query->get( 'author' );

		// A request can also name several authors or exclude some.
		$authors = ctype_digit( $author ) ? [ $author ] : array_unique( $this->get_post_fields( 'post_author' ) );

		return array_map( 'get_author_posts_url', $authors );
	}

	/**
	 * Get addresses of selected dates. A request can leave out the year or the month.
	 *
	 * @return array
	 */
	private function get_date_urls(): array {
		$date = (string) $this->query->get( 'm' );

		if ( $this->query->get( 'day' ) || $this->query->get( 'w' ) || strlen( $date ) > 7 ) {
			$link = 'get_day_link';
		} elseif ( $this->query->get( 'monthnum' ) || strlen( $date ) > 5 ) {
			$link = 'get_month_link';
		} elseif ( $this->query->get( 'year' ) || $date ) {
			$link = 'get_year_link';
		} else {
			return [];
		}

		return array_map(
			static function ( string $post_date ) use ( $link ) {
				return $link( substr( $post_date, 0, 4 ), substr( $post_date, 5, 2 ), substr( $post_date, 8, 2 ) );
			},
			$this->get_post_fields( 'post_date' )
		);
	}

	/**
	 * Get both addresses of the search.
	 *
	 * @return array
	 */
	private function get_search_urls(): array {
		if ( ! isset( $this->vars['s'] ) && ! $this->query->is_search() ) {
			return [];
		}

		return [
			get_search_link(),
			home_url( '/?s=' . rawurlencode( get_search_query( false ) ) ),
		];
	}

	/**
	 * Get address of the page with the latest posts.
	 *
	 * @return array
	 */
	private function get_posts_page_urls(): array {
		if ( ! $this->query->is_home() || ! ( $this->query->is_posts_page || $this->is_selected_by_parameters() ) ) {
			return [];
		}

		$page_id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_for_posts' ) : 0;

		return [ $page_id ? get_permalink( $page_id ) : home_url( '/' ) ];
	}

	/**
	 * Check whether parameters of the request, and not its path, selected the list.
	 *
	 * WordPress also reports the latest posts at addresses added by plugins. Those have own paths and content.
	 *
	 * @return bool
	 */
	private function is_selected_by_parameters(): bool {
		global $wp;

		if ( '' === (string) $wp->request ) {
			return true;
		}

		wp_parse_str( (string) $wp->matched_query, $path_vars );

		// phpcs:ignore WordPress.Security.NonceVerification
		return (bool) array_intersect_key( $path_vars, $_GET + $_POST );
	}

	/**
	 * Get a field of every listed post.
	 *
	 * @param string $field Field name.
	 *
	 * @return string[]
	 */
	private function get_post_fields( string $field ): array {
		return array_map(
			static function ( $post ) use ( $field ): string {
				return (string) get_post_field( $field, $post, 'raw' );
			},
			(array) $this->query->posts
		);
	}
}
