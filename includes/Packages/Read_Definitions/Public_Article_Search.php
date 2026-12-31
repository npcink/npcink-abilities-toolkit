<?php
/** Bounded WordPress phrase search. The host must verify consent and reserve once before querying. */
namespace Npcink_Abilities_Toolkit\Packages\Read_Definitions;

defined( 'ABSPATH' ) || exit;

/** One instance per request or MCP execution. Never reuse a grant. */
final class Public_Article_Search {
	private const RATE = 'npcink_toolbox_public_article_rate';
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

	/** @phpstan-impure A different candidate or an anonymous request can change visibility. */
	private static function current( int $id ): ?object {
		$post = get_post( $id );
		return $post && $id === $post->ID && 'post' === $post->post_type && 'publish' === $post->post_status && '' === $post->post_password
			&& is_post_publicly_viewable( $post ) && current_user_can( 'read_post', $id ) && current_user_can( 'edit_post', $id ) ? $post : null;
	}

	public function fragment( int $id, string $query, callable $grant ): ?string {
		if ( ! self::authorized( $grant ) ) {
			return null;
		}
		$post = self::current( $id );
		if ( ! $post || ! self::authorized( $grant ) ) {
			return null;
		}
		$key = implode( ':', array( get_current_blog_id(), get_current_user_id(), $id, $post->post_modified_gmt, $query ) );
		if ( ! array_key_exists( $key, $this->fragments ) ) {
			if ( count( $this->fragments ) >= 5 ) {
				return null;
			}
			$this->fragments[ $key ] = Smart_Ask_Projection::public_match( $id, $query );
		}
		return self::authorized( $grant ) && self::current( $id ) ? $this->fragments[ $key ] : null;
	}

	/** @phpstan-impure Each query replaces the database error, including queries inside hooks. */
	private static function query_failed(): bool {
		global $wpdb;
		return ! empty( $wpdb->last_error );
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

	/** Disable Core's exclusion operator for this search only, not nested queries. */
	private static function literal_candidates( array $args ): array {
		$target = new \WP_Query();
		$literal = false;
		$columns = static function ( $fields, $text, $query ) use ( $target, &$literal ) {
			$literal = $target === $query;
			return $fields;
		};
		$prefix = static function ( $value ) use ( &$literal ) {
			$override = $literal;
			$literal = false;
			return $override ? '' : $value;
		};
		add_filter( 'post_search_columns', $columns, PHP_INT_MAX, 3 );
		add_filter( 'wp_query_search_exclusion_prefix', $prefix, PHP_INT_MAX );
		try {
			return $target->query( $args + array( 'posts_per_page' => 6, 'ignore_sticky_posts' => true, 'no_found_rows' => true ) );
		} finally {
			remove_filter( 'post_search_columns', $columns, PHP_INT_MAX );
			remove_filter( 'wp_query_search_exclusion_prefix', $prefix, PHP_INT_MAX );
		}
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
		$args = array(
			's'                      => addslashes( $query ), // Core strips one layer in parse_search().
			'cache_results'          => false,
			'sentence'               => true,
			'post_type'              => 'post',
			'post_status'            => 'publish',
			'has_password'           => false,
			'numberposts'            => 6,
			'orderby'                => 'relevance',
			'suppress_filters'       => false,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		$posts = str_starts_with( $query, '-' ) ? self::literal_candidates( $args ) : get_posts( $args );
		if ( self::query_failed() || ! self::valid_candidates( $posts ) ) {
			return new \WP_Error( 'keyword_unavailable', 'Local query failed.' );
		}
		if ( ! self::authorized( $grant ) ) {
			return new \WP_Error( 'knowledge_denied', 'Access revoked.' );
		}
		$versions = array();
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
			$post = self::current( $id );
			if ( ! $post ) {
				$partial = true;
				continue;
			}
			$versions[ $id ] = array( $post->post_modified_gmt, $post->post_title, $post->post_type );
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
		// Even title-only rows must still be public after all anonymous reads.
		foreach ( array_keys( $rows ) as $id ) {
			$current = self::current( $id );
			if ( ! $current || $versions[ $id ] !== array( $current->post_modified_gmt, $current->post_title, $current->post_type ) ) {
				unset( $rows[ $id ] );
				$partial = true;
			}
		}
		// A concurrent edit need not invalidate this request's object cache.
		if ( $rows ) {
			$ids = array_keys( $rows );
			$verified = self::unchanged_ids( array_intersect_key( $versions, $rows ) );
			if ( $verified instanceof \WP_Error ) {
				return $verified;
			}
			foreach ( $ids as $id ) {
				if ( ! in_array( $id, $verified, true ) ) {
					unset( $rows[ $id ] );
					$partial = true;
				}
			}
		}
		if ( ! self::authorized( $grant ) ) {
			return new \WP_Error( 'knowledge_denied', 'Access revoked.' );
		}
		return array( 'rows' => $rows, 'partial' => $partial );
	}

	/** @internal Bypass stale post objects; only compare already selected versions, never grant access. */
	public static function unchanged_ids( array $versions, bool $pages = false ): array|\WP_Error {
		global $wpdb;
		$ids = array_keys( $versions );
		if ( ! $ids || count( $ids ) > ( $pages ? 18 : 5 ) || array_filter( $ids, static fn( $id ) => ! is_int( $id ) || $id < 1 ) ) {
			return new \WP_Error( 'keyword_unavailable', 'Invalid window.' );
		}
		$types = $pages ? "post_type IN ('post','page')" : "post_type = 'post'";
		$in  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$fresh = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_modified_gmt, post_title, post_type, post_date FROM $wpdb->posts WHERE ID IN ($in) AND $types AND post_status = 'publish' AND post_password = ''",
				...$ids
			)
		);
		if ( self::query_failed() || ! is_array( $fresh ) ) {
			return new \WP_Error( 'keyword_unavailable', 'Local query failed.' );
		}
		$verified = array();
		foreach ( $fresh as $record ) {
			$id = (int) $record->ID;
			$verified[ $id ] = array( $record->post_modified_gmt, $record->post_title, $record->post_type );
			// Local inventory also binds publication date; legacy search and excerpt tuples do not.
			if ( isset( $versions[ $id ][3] ) ) {
				$verified[ $id ][] = $record->post_date ?? null;
			}
		}
		return array_values( array_filter( $ids, static fn( $id ) => ( $verified[ $id ] ?? null ) === $versions[ $id ] ) );
	}

	/** One non-autoloaded counter shared by all workers and both destinations. */
	public static function reserve(): bool {
		global $wpdb;
		if ( false === get_option( self::RATE ) ) {
			// Another worker may already have reserved a slot after our cached miss.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- never overwrite a concurrent reservation.
			$created = $wpdb->query(
				$wpdb->prepare( "INSERT IGNORE INTO $wpdb->options (option_name, option_value, autoload) VALUES (%s, '0', 'no')", self::RATE )
			);
			if ( false === $created ) {
				return false;
			}
			wp_cache_delete( 'notoptions', 'options' );
		}
		$base = intdiv( time(), 60 ) * 100;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- conditional atomic increment; cached value only used to check existence.
		return 1 === $wpdb->query(
			$wpdb->prepare(
				"UPDATE $wpdb->options SET option_value = GREATEST(CAST(option_value AS UNSIGNED), %d) + 1 WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d",
				$base,
				self::RATE,
				$base + 10
			)
		);
	}

	/** Shared by local-only clients. The pilot's semantic results have a different shape. */
	public static function local_search_schema(): array {
		return array(
			'type'       => 'object',
			'required'   => array( 'results', 'partial', 'semantic', 'degraded' ),
			'properties' => array(
				'results'  => array(
					'type'        => 'array',
					'description' => '仅为当前授权范围内的候选。没有匹配不代表全站没有。',
					'maxItems'    => 5,
					'items'       => array(
						'type'       => 'object',
						'required'   => array( 'id', 'title', 'link' ),
						'properties' => array(
							'id'    => array( 'type' => 'integer' ),
							'title' => array( 'type' => 'string' ),
							'link'  => array( 'type' => 'string' ),
							'match' => array(
								'type'        => 'string',
								'description' => '匿名访问可见的正文片段，不是全文。仅标题命中时可能没有此字段。',
							),
						),
					),
				),
				'partial'  => array(
					'type'        => 'boolean',
					'description' => 'true 表示已知截断或片段读取不全，即使候选为空也不能判断为未命中。',
				),
				'semantic' => array(
					'type' => 'string',
					'enum' => array( 'not_requested' ),
				),
				'degraded' => array(
					'type' => 'boolean',
					'enum' => array( false ),
				),
			),
		);
	}
}
