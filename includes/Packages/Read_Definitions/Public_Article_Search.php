<?php
/** Bounded WordPress phrase search. The caller owns consent and rate limiting. */
namespace Npcink_Abilities_Toolkit\Packages\Read_Definitions;

defined( 'ABSPATH' ) || exit;

/** One instance per request or MCP execution. Never reuse a grant. */
final class Public_Article_Search {
	private array $fragments = array();

	/** @internal Ordered local candidates only. No authority to export post fields. */
	public static function recent_ids( int $limit ): array|\WP_Error {
		global $wpdb;
		if ( $limit < 1 || $limit > 150 || ! current_user_can( 'edit_posts' ) ) {
			return new \WP_Error( 'knowledge_denied', 'Access denied.', array( 'status' => 403 ) );
		}
		$query = new \WP_Query(
			array(
				'post_type'           => 'post',
				'post_status'         => 'publish',
				'has_password'        => false,
				'posts_per_page'      => $limit,
				'orderby'             => 'date',
				'order'               => 'DESC',
				'fields'              => 'ids',
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
				'cache_results'       => false,
			)
		);
		$ids = $query->posts;
		if ( ! empty( $wpdb->last_error ) || ! is_array( $ids ) || count( $ids ) > $limit
			|| array_filter( $ids, static fn( $id ) => ! is_int( $id ) || $id <= 0 ) || count( array_unique( $ids ) ) !== count( $ids ) ) {
			return new \WP_Error( 'knowledge_unavailable', 'Local query failed.', array( 'status' => 503 ) );
		}
		if ( ! Smart_Ask_Projection::visible_posts( $ids ) ) {
			return new \WP_Error( 'knowledge_denied', 'Access denied.', array( 'status' => 403 ) );
		}
		return $ids;
	}

	/** @phpstan-impure Hooks and anonymous requests can revoke consent during a read. */
	private static function authorized( callable $grant ): bool {
		return true === $grant();
	}

	public function fragment( int $id, string $query, callable $grant ): ?string {
		if ( ! self::authorized( $grant ) ) {
			return null;
		}
		$post = get_post( $id );
		if ( ! self::authorized( $grant ) || ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password
			|| ! is_post_publicly_viewable( $post ) || ! current_user_can( 'read_post', $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return null;
		}
		$key = implode( ':', array( get_current_blog_id(), get_current_user_id(), $id, $post->post_modified_gmt, $query ) );
		if ( ! array_key_exists( $key, $this->fragments ) ) {
			if ( count( $this->fragments ) >= 5 ) {
				return null;
			}
			$this->fragments[ $key ] = Smart_Ask_Projection::public_match( $id, $query );
		}
		return self::authorized( $grant ) ? $this->fragments[ $key ] : null;
	}

	/** WordPress filters can replace the expected post objects. */
	private static function valid_candidates( $posts ): bool {
		if ( ! is_array( $posts ) ) {
			return false;
		}
		foreach ( array_slice( $posts, 0, 5 ) as $post ) {
			if ( ! isset( $post->ID, $post->post_type, $post->post_status, $post->post_password, $post->post_title ) || ! is_int( $post->ID ) || $post->ID < 1 ) {
				return false;
			}
		}
		return true;
	}

	/** Rows are keyed by post ID for host-side merging. No total is implied. */
	public function search( string $query, callable $grant ): array|\WP_Error {
		if ( ! self::authorized( $grant ) ) {
			return new \WP_Error( 'knowledge_denied', 'Access denied.' );
		}
		$query = trim( $query );
		if ( '' === $query || strlen( $query ) > 720 ) {
			return new \WP_Error( 'keyword_invalid', 'Invalid phrase.' );
		}
		global $wpdb;
		$posts = get_posts(
			array(
				's'                      => $query,
				'sentence'               => true,
				'post_type'              => 'post',
				'post_status'            => 'publish',
				'has_password'           => false,
				'numberposts'            => 6,
				'orderby'                => 'relevance',
				'suppress_filters'       => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		if ( $wpdb->last_error || ! self::valid_candidates( $posts ) ) {
			return new \WP_Error( 'keyword_unavailable', 'Local query failed.' );
		}
		if ( ! self::authorized( $grant ) ) {
			return new \WP_Error( 'knowledge_denied', 'Access revoked.' );
		}
		$rows    = array();
		$partial = count( $posts ) > 5;
		foreach ( array_slice( $posts, 0, 5 ) as $post ) {
			if ( ! self::authorized( $grant ) ) {
				return new \WP_Error( 'knowledge_denied', 'Access revoked.' );
			}
			$id = $post->ID;
			if ( 'post' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password
				|| ! current_user_can( 'read_post', $id ) || ! current_user_can( 'edit_post', $id ) || ! is_post_publicly_viewable( $post ) ) {
				continue;
			}
			$link = get_permalink( $post );
			if ( ! $link ) {
				continue;
			}
			$match   = $this->fragment( $id, $query, $grant );
			$partial = $partial || null === $match;
			$title   = wp_strip_all_tags( $post->post_title );
			if ( ( null === $match || '' === $match ) && false === stripos( $title, $query ) ) {
				continue;
			}
			$rows[ $id ] = array(
				'id'    => $id,
				'title' => $title,
				'link'  => $link,
			);
			if ( null !== $match && '' !== $match ) {
				$rows[ $id ]['match'] = $match;
			}
		}
		if ( ! self::authorized( $grant ) ) {
			return new \WP_Error( 'knowledge_denied', 'Access revoked.' );
		}
		return array( 'rows' => $rows, 'partial' => $partial );
	}
}
