<?php
/**
 * ForumFeeds class file.
 *
 * @package hcaptcha-wp
 */

namespace HCaptcha\ProtectContent;

/** Apply content rules before wpForo prepares terminal RSS responses. */
class ForumFeeds {

	/**
	 * Content guard for the current site and visitor.
	 *
	 * @var ProtectContent
	 */
	private ProtectContent $protection;

	/**
	 * Constructor.
	 *
	 * @param ProtectContent $protection Content guard.
	 */
	public function __construct( ProtectContent $protection ) {
		$this->protection = $protection;
	}

	/** Register the native header and final collection boundaries. */
	public function init_hooks(): void {
		add_action( 'wpforo_actions', [ $this, 'protect_headers' ], -PHP_INT_MAX );
		add_filter( 'wpforo_get_topics', [ $this, 'protect_topics' ], PHP_INT_MAX );
		add_filter( 'wpforo_get_posts', [ $this, 'protect_posts' ], PHP_INT_MAX );
	}

	/** Stop selected resource titles from appearing in RSS channel headers. */
	public function protect_headers(): void {
		if ( ! $this->is_rss() ) {
			return;
		}

		$forum_id = (int) ( WPF()->GET['forum'] ?? 0 );
		$topic_id = (int) ( WPF()->GET['topic'] ?? 0 );
		$hidden   = $this->hidden_url( wpforo_home_url() ) ||
			( $forum_id && $this->hidden_url( WPF()->forum->get_forum_url( $forum_id ) ) ) ||
			( $topic_id && $this->hidden_topic( $topic_id ) );
		if ( $hidden ) {
			wp_die(
				esc_html__( 'Complete the content protection challenge before accessing this resource.', 'hcaptcha-for-forms-and-more' ),
				'',
				[ 'response' => 403 ]
			);
		}
	}

	/**
	 * Filter native topic rows after both query and cache selection, before body decoration.
	 *
	 * @param mixed $topics Native topic rows.
	 * @return mixed
	 */
	public function protect_topics( $topics ) {
		if ( ! $this->is_rss() || ! is_array( $topics ) ) {
			return $topics;
		}

		foreach ( $topics as $key => $topic ) {
			if ( is_array( $topic ) && ( $this->hidden_forum( $topic ) || $this->hidden_topic( $topic ) ) ) {
				unset( $topics[ $key ] );
			}
		}

		return $topics;
	}

	/**
	 * Filter native post rows after both query and cache selection, before body decoration.
	 *
	 * @param mixed $posts Native post rows.
	 * @return mixed
	 */
	public function protect_posts( $posts ) {
		if ( ! $this->is_rss() || ! is_array( $posts ) ) {
			return $posts;
		}

		foreach ( $posts as $key => $post ) {
			if ( ! is_array( $post ) || empty( $post['postid'] ) ) {
				continue;
			}
			if (
				$this->hidden_forum( $post ) || $this->hidden_topic( (int) $post['topicid'] ) ||
				$this->hidden_url( WPF()->post->get_url( $post ) ) ||
				$this->hidden_url( WPF()->post->get_full_url( $post ) )
			) {
				unset( $posts[ $key ] );
			}
		}

		return $posts;
	}

	/** Whether wpForo selected its native RSS handler. */
	private function is_rss(): bool {
		return function_exists( 'WPF' ) && 'rss2' === ( WPF()->GET['type'] ?? '' );
	}

	/**
	 * Preserve the parent forum's content rule on its descendant rows.
	 *
	 * @param array $record Native topic or post.
	 */
	private function hidden_forum( array $record ): bool {
		return ! empty( $record['forumid'] ) && $this->hidden_url( WPF()->forum->get_forum_url( $record['forumid'] ) );
	}

	/**
	 * Resolve a topic using wpForo's configured and full canonical URL forms.
	 *
	 * @param int|array $topic Native topic ID or row.
	 */
	private function hidden_topic( $topic ): bool {
		return $topic && (
			$this->hidden_url( WPF()->topic->get_url( $topic ) ) ||
			$this->hidden_url( WPF()->topic->get_full_url( $topic ) )
		);
	}

	/**
	 * Check this actual native resource, independently of the requesting feed URL.
	 *
	 * @param string $url Native resource URL.
	 */
	private function hidden_url( string $url ): bool {
		return $this->protection->is_hidden_link( 0, $url );
	}
}
