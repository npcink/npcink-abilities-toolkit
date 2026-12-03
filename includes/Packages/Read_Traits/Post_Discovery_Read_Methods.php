<?php
/**
 * Read-only post target and type discovery.
 *
 * @package NpcinkAbilitiesToolkit
 */

namespace Npcink_Abilities_Toolkit\Packages\Read_Traits;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait Post_Discovery_Read_Methods {
	/**
	 * Resolves exactly one selector without guessing which object the caller meant.
	 *
	 * @param mixed $input Input args.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function resolve_post_target( $input ) {
		$input = is_array( $input ) ? $input : array();
		$selectors = array_intersect_key( $input, array_flip( array( 'url', 'slug', 'title' ) ) );
		if ( 1 !== count( $selectors ) || '' === trim( (string) reset( $selectors ) ) ) {
			return new \WP_Error( 'npcink_abilities_toolkit_resolve_selector_invalid', __( 'Supply exactly one non-empty URL, slug, or title.', 'npcink-abilities-toolkit' ), array( 'status' => 400 ) );
		}
		$selector = (string) key( $selectors );
		$value = (string) current( $selectors );
		$type = (string) ( $input['post_type'] ?? 'any' );
		if ( 'any' !== $type && ! post_type_exists( $type ) ) {
			return new \WP_Error( 'npcink_abilities_toolkit_post_type_invalid', __( 'Post type does not exist.', 'npcink-abilities-toolkit' ), array( 'status' => 400 ) );
		}
		$types = 'any' === $type ? array_values( get_post_types( array( 'public' => true ), 'names' ) ) : array( $type );
		$types = array_values( array_diff( $types, array( 'attachment' ) ) );
		$statuses = array( 'publish', 'draft', 'pending', 'future', 'private' );
		$scan_limit = 50;
		$ids = array();
		$url_target = array();
		$complete = true;
		if ( 'url' === $selector ) {
			$url_target = $this->post_target_url( trim( $value ) );
			if ( empty( $url_target ) ) {
				return new \WP_Error( 'npcink_abilities_toolkit_resolve_url_invalid', __( 'Use an absolute URL on this site.', 'npcink-abilities-toolkit' ), array( 'status' => 400 ) );
			}
			if ( isset( $url_target['path'], $url_target['type'] ) ) {
				$lookup = $this->post_target_hierarchy_ids( $url_target['path'], $url_target['type'], $statuses, $scan_limit );
				$ids = $lookup['ids'];
				// A bounded ancestor scan supplies candidates, not authoritative URL resolution.
				$complete = ! is_post_type_hierarchical( $url_target['type'] ) && $lookup['complete'];
			} elseif ( isset( $url_target['url'] ) ) {
				$lookup = $this->post_target_pretty_ids( $url_target['url'], $types, $scan_limit );
				$ids = $lookup['ids'];
				$complete = $lookup['direct'];
			} else {
				$ids = array( $url_target['id'] ?? 0 );
			}
		} elseif ( ! empty( $types ) ) {
			$args = array(
				'post_type'           => $types,
				'post_status'         => $statuses,
				'posts_per_page'      => $scan_limit,
				'fields'              => 'ids',
				'orderby'             => 'ID',
				'order'               => 'ASC',
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			);
			$query = new \WP_Query();
			if ( 'slug' === $selector ) {
				$value = sanitize_title( trim( $value ) );
				if ( '' === $value ) {
					return new \WP_Error( 'npcink_abilities_toolkit_resolve_selector_invalid', __( 'The post slug is invalid.', 'npcink-abilities-toolkit' ), array( 'status' => 400 ) );
				}
				// The singular `name` selector disables pagination in WP_Query.
				$query->query( $args + array( 'post_name__in' => array( $value ) ) );
			} else {
				// WP_Query trims its built-in `title` argument. Scope a literal comparison to this query only.
				$exact_title = static function ( string $where, \WP_Query $current ) use ( $query, $value ): string {
					global $wpdb;
					return $current === $query ? $where . $wpdb->prepare( " AND CAST({$wpdb->posts}.post_title AS BINARY) = CAST(%s AS BINARY)", $value ) : $where;
				};
				add_filter( 'posts_where', $exact_title, 10, 2 );
				try {
					$query->query( $args );
				} finally {
					remove_filter( 'posts_where', $exact_title, 10 );
				}
			}
			$ids = array_values( array_unique( $query->posts ) );
		}

		$ids = array_filter( array_map( 'intval', array_slice( $ids, 0, $scan_limit ) ) );
		_prime_post_caches( $ids, false, false );
		$candidates = array();
		foreach ( $ids as $id ) {
			$post = get_post( (int) $id );
			if ( ! $post || ! in_array( $post->post_type, $types, true ) || ! in_array( $post->post_status, $statuses, true ) || ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			if ( isset( $url_target['type'] ) && $url_target['type'] !== $post->post_type ) {
				continue;
			}
			if ( ( 'title' === $selector && $value !== $post->post_title ) || ( 'slug' === $selector && $value !== $post->post_name ) ) {
				continue;
			}
			$permalink = esc_url_raw( (string) get_permalink( $post->ID ) );
			if ( isset( $url_target['url'] ) && $this->post_target_url_key( $url_target['url'] ) !== $this->post_target_url_key( $permalink ) ) {
				continue;
			}
			if ( isset( $url_target['query'] ) ) {
				parse_str( (string) wp_parse_url( $permalink, PHP_URL_QUERY ), $canonical_query );
				if ( $url_target['query'] !== $canonical_query ) {
					continue;
				}
			}
			$candidates[] = array(
				'post_id'   => $post->ID,
				'title'     => $post->post_title,
				'post_type' => $post->post_type,
				'status'    => $post->post_status,
				'edit_link' => (string) get_edit_post_link( $post->ID, 'raw' ),
				'permalink' => $permalink,
			);
			if ( 10 === count( $candidates ) ) {
				break;
			}
		}

		// A bounded text lookup cannot imply uniqueness or absence from inaccessible rows.
		$resolution = 'url' === $selector && empty( $candidates ) && ! isset( $url_target['path'] ) ? 'not_found' : 'inconclusive';
		if ( count( $candidates ) > 1 ) {
			$resolution = 'ambiguous';
		} elseif ( 1 === count( $candidates ) && 'url' === $selector && $complete ) {
			$resolution = 'resolved';
		}

		return array(
			'resolution' => $resolution,
			'matched_by' => $selector,
			'candidates' => $candidates,
		);
	}

	/**
	 * @param string   $url        Canonicalized site URL to check.
	 * @param string[] $types      Eligible content types.
	 * @param int      $scan_limit Maximum fallback candidates.
	 * @return array{ids:int[], direct:bool}
	 */
	private function post_target_pretty_ids( string $url, array $types, int $scan_limit ): array {
		if ( 'page' === get_option( 'show_on_front' ) ) {
			$posts_page = absint( get_option( 'page_for_posts' ) );
			if ( $posts_page > 0 && $this->post_target_url_key( $url ) === $this->post_target_url_key( (string) get_permalink( $posts_page ) ) ) {
				return array( 'ids' => array( $posts_page ), 'direct' => true );
			}
		}
		$id = url_to_postid( $url );
		if ( $id > 0 && $this->post_target_url_key( $url ) === $this->post_target_url_key( (string) get_permalink( $id ) ) ) {
			return array( 'ids' => array( $id ), 'direct' => true );
		}

		// A newer draft may shadow a published slug in WordPress's singular query.
		// A fallback hit is only a candidate until its full permalink is checked.
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$slug = sanitize_title_for_query( basename( untrailingslashit( $path ) ) );
		if ( '' === $slug || empty( $types ) ) {
			return array( 'ids' => array(), 'direct' => false );
		}
		$query = new \WP_Query(
			array(
				'post_type'           => $types,
				'post_status'         => array( 'publish', 'private' ),
				'post_name__in'       => array( $slug ),
				'posts_per_page'      => $scan_limit,
				'fields'              => 'ids',
				'orderby'             => 'ID',
				'order'               => 'ASC',
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			)
		);
		return array( 'ids' => array_values( array_map( 'intval', $query->posts ) ), 'direct' => false );
	}

	private function post_target_url_key( string $url ): string {
		// Normalize escape spelling without decoding path separators or changing literal path case.
		return (string) preg_replace_callback( '/%[0-9a-fA-F]{2}/', static function ( array $match ): string {
			return strtolower( $match[0] );
		}, untrailingslashit( $url ) );
	}

	/**
	 * Validates the local origin before WordPress attempts permalink resolution.
	 *
	 * @param string $value Candidate URL.
	 * @return array{url?: string, id?: int, type?: string, path?: non-empty-list<string>, query?: array<string,mixed>}
	 */
	private function post_target_url( $value ) {
		$value = explode( '#', $value, 2 )[0];
		$url = esc_url_raw( $value, array( 'http', 'https' ) );
		// Encode non-ASCII bytes before PHP parses the URL under the request locale.
		$encoded_url = preg_replace_callback( '/[\x80-\xff]+/', static function ( array $match ): string {
			return rawurlencode( $match[0] );
		}, $value );
		$parts = wp_parse_url( $encoded_url );
		$home = wp_parse_url( home_url() );
		if ( ! is_array( $parts ) || ! is_array( $home ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || '' === $url || $value !== $url ) {
			return array();
		}
		$scheme = strtolower( $parts['scheme'] ?? '' );
		$host = strtolower( $parts['host'] ?? '' );
		$default_port = 'https' === $scheme ? 443 : 80;
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || '' === $host || $scheme !== strtolower( $home['scheme'] ?? '' ) || $host !== strtolower( $home['host'] ?? '' ) || ( $parts['port'] ?? $default_port ) !== ( $home['port'] ?? $default_port ) ) {
			return array();
		}

		$home_path = trailingslashit( $home['path'] ?? '/' );
		$path = $parts['path'] ?? '/';
		if ( untrailingslashit( $home_path ) !== $path && ! str_starts_with( $path, $home_path ) ) {
			return array();
		}
		$is_index = in_array( $path, array( $home_path, untrailingslashit( $home_path ), $home_path . 'index.php' ), true );
		$query_string = $parts['query'] ?? '';
		if ( '' !== $query_string ) {
			if ( ! $is_index || ! preg_match( '/\A[a-zA-Z0-9_-]+=[^&;]+(?:&[a-zA-Z0-9_-]+=[^&;]+)?\z/', $query_string ) ) {
				return array();
			}
			parse_str( $query_string, $params );
			return $this->post_target_index_query( $query_string, $params );
		}

		$origin = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		return array( 'url' => $origin . $path );
	}

	/**
	 * Interprets only the ordinary post and custom type forms generated by WordPress.
	 *
	 * @param string              $query  Query string as supplied.
	 * @param array<string,mixed> $params Parsed query parameters.
	 * @return array{id?: int, type?: string, path?: non-empty-list<string>, query?: array<string,mixed>}
	 */
	private function post_target_index_query( $query, array $params ) {
		if ( preg_match( '/\A(p|page_id)=([1-9][0-9]*)\z/', $query, $match ) ) {
			$id = filter_var( $match[2], FILTER_VALIDATE_INT );
			if ( false !== $id ) {
				return array( 'id' => $id, 'type' => 'page_id' === $match[1] ? 'page' : 'post' );
			}
			return array();
		}
		if ( 2 === count( $params ) && 1 === substr_count( $query, '&' ) && is_string( $params['p'] ?? null ) && is_string( $params['post_type'] ?? null ) ) {
			$id = filter_var( $params['p'], FILTER_VALIDATE_INT );
			if ( false !== $id && $params['p'] === (string) $id && $id > 0 && post_type_exists( $params['post_type'] ) ) {
				return array( 'id' => $id, 'type' => $params['post_type'] );
			}
			return array();
		}
		if ( 1 !== count( $params ) || str_contains( $query, '&' ) || isset( $params['p'] ) || isset( $params['page_id'] ) || isset( $params['attachment_id'] ) ) {
			return array();
		}
		$key = key( $params );
		$path = current( $params );
		if ( ! is_string( $path ) || '' === $path || ! is_string( $key ) ) {
			return array();
		}
		$matching_types = array_filter(
			get_post_types( array( 'publicly_queryable' => true, '_builtin' => false ), 'objects' ),
			static function ( \WP_Post_Type $type ) use ( $key ): bool {
				return $key === $type->query_var;
			}
		);
		if ( 1 !== count( $matching_types ) ) {
			return array();
		}
		$type = reset( $matching_types );
		$parts = array_map( 'sanitize_title_for_query', explode( '/', $path ) );
		if ( count( $parts ) > 20 || in_array( '', $parts, true ) || ( ! $type->hierarchical && count( $parts ) > 1 ) ) {
			return array();
		}
		return array( 'type' => $type->name, 'path' => $parts, 'query' => $params );
	}

	/**
	 * Resolves parent segments before searching for a matching leaf.
	 *
	 * @param non-empty-list<string> $path       Slug path from the index query.
	 * @param string                 $type       Registered content type.
	 * @param list<string>           $statuses   Accepted post statuses.
	 * @param int                    $scan_limit Maximum rows per segment.
	 * @return array{ids:list<int>, complete:bool}
	 */
	private function post_target_hierarchy_ids( array $path, string $type, array $statuses, int $scan_limit ) {
		$ids = array( 0 );
		$complete = true;
		$leaf_index = count( $path ) - 1;
		foreach ( $path as $index => $segment ) {
			$args = array(
				'post_type'           => $type,
				'post_status'         => $index === $leaf_index ? array( 'publish', 'private' ) : $statuses,
				'post_name__in'       => array( $segment ),
				'posts_per_page'      => $scan_limit + 1,
				'fields'              => 'ids',
				'orderby'             => 'ID',
				'order'               => 'ASC',
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			);
			if ( is_post_type_hierarchical( $type ) ) {
				$args['post_parent__in'] = $ids;
			}
			$query = new \WP_Query( $args );
			$ids = array_values( array_unique( array_map( 'intval', $query->posts ) ) );
			if ( count( $ids ) > $scan_limit ) {
				$complete = false;
				$ids = array_slice( $ids, 0, $scan_limit );
			}
			if ( empty( $ids ) ) {
				break;
			}
		}

		return array( 'ids' => $ids, 'complete' => $complete );
	}

	/**
	 * Provides safe type-level hints, never permissions for a concrete item.
	 *
	 * @param string $post_type Registered post type.
	 * @return array<string,list<string>>
	 */
	private function post_type_discovery_details( $post_type ) {
		$supports = array();
		foreach ( array( 'title', 'editor', 'author', 'thumbnail', 'excerpt', 'comments', 'revisions', 'page-attributes', 'post-formats', 'custom-fields' ) as $feature ) {
			if ( post_type_supports( $post_type, $feature ) ) {
				$supports[] = $feature;
			}
		}
		$taxonomies = array();
		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
			if ( $taxonomy->public || ( $taxonomy->show_ui && current_user_can( $taxonomy->cap->manage_terms ) ) ) {
				$taxonomies[] = $taxonomy->name;
			}
		}
		sort( $taxonomies );

		$read_ability_ids = array();
		foreach ( array( 'list-posts', 'search-posts', 'get-post' ) as $name ) {
			$id = 'npcink-abilities-toolkit/' . $name;
			$ability = wp_get_ability( $id );
			if ( null !== $ability && true === $ability->check_permissions() ) {
				$read_ability_ids[] = $id;
			}
		}

		return array(
			'supports'         => $supports,
			'taxonomies'       => $taxonomies,
			'read_ability_ids' => $read_ability_ids,
		);
	}
}
