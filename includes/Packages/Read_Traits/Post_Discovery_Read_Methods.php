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
		$statuses = array( 'publish', 'draft', 'pending', 'future', 'private' );
		$scan_limit = 50;
		$ids = array();
		$url_type = '';
		if ( 'url' === $selector ) {
			$url = $this->post_target_url( trim( $value ) );
			if ( '' === $url ) {
				return new \WP_Error( 'npcink_abilities_toolkit_resolve_url_invalid', __( 'Use an absolute URL on this site.', 'npcink-abilities-toolkit' ), array( 'status' => 400 ) );
			}
			$query_string = (string) wp_parse_url( $url, PHP_URL_QUERY );
			$url_type = str_starts_with( $query_string, 'page_id=' ) ? 'page' : ( str_starts_with( $query_string, 'attachment_id=' ) ? 'attachment' : '' );
			$ids = array( url_to_postid( $url ) );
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

		$candidates = array();
		foreach ( array_slice( $ids, 0, $scan_limit ) as $id ) {
			if ( (int) $id <= 0 ) {
				continue;
			}
			$post = get_post( (int) $id );
			if ( ! $post || ! in_array( $post->post_type, $types, true ) || ! in_array( $post->post_status, $statuses, true ) || ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			if ( '' !== $url_type && $url_type !== $post->post_type ) {
				continue;
			}
			if ( ( 'title' === $selector && $value !== $post->post_title ) || ( 'slug' === $selector && $value !== $post->post_name ) ) {
				continue;
			}
			$candidates[] = array(
				'post_id'   => $post->ID,
				'title'     => sanitize_text_field( $post->post_title ),
				'post_type' => $post->post_type,
				'status'    => $post->post_status,
				'edit_link' => (string) get_edit_post_link( $post->ID, 'raw' ),
				'permalink' => esc_url_raw( (string) get_permalink( $post->ID ) ),
			);
			if ( 10 === count( $candidates ) ) {
				break;
			}
		}

		// No visible matches reveals nothing about the existence of inaccessible objects.
		$resolution = 'not_found';
		if ( count( $candidates ) > 1 ) {
			$resolution = 'ambiguous';
		} elseif ( 1 === count( $candidates ) ) {
			// Do not let the count of inaccessible rows distinguish a lone candidate from an overflow.
			$resolution = 'url' === $selector ? 'resolved' : 'inconclusive';
		}

		return array(
			'resolution' => $resolution,
			'matched_by' => $selector,
			'candidates' => $candidates,
		);
	}

	/**
	 * Validates the local origin before WordPress attempts permalink resolution.
	 *
	 * @param string $value Candidate URL.
	 * @return string
	 */
	private function post_target_url( $value ) {
		$value = explode( '#', $value, 2 )[0];
		$url = esc_url_raw( $value, array( 'http', 'https' ) );
		$parts = wp_parse_url( $value );
		$home = wp_parse_url( home_url() );
		if ( ! is_array( $parts ) || ! is_array( $home ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || '' === $url ) {
			return '';
		}
		$scheme = strtolower( $parts['scheme'] ?? '' );
		$host = strtolower( $parts['host'] ?? '' );
		$default_port = 'https' === $scheme ? 443 : 80;
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || '' === $host || $scheme !== strtolower( $home['scheme'] ?? '' ) || $host !== strtolower( $home['host'] ?? '' ) || ( $parts['port'] ?? $default_port ) !== ( $home['port'] ?? $default_port ) ) {
			return '';
		}

		$home_path = trailingslashit( $home['path'] ?? '/' );
		$path = $parts['path'] ?? '/';
		$is_index = in_array( $path, array( $home_path, untrailingslashit( $home_path ), $home_path . 'index.php' ), true );
		$query_string = $parts['query'] ?? '';
		parse_str( $query_string, $params );
		if ( array_intersect_key( $params, array_flip( array( 'p', 'page_id', 'attachment_id' ) ) ) ) {
			// Core's numeric shortcut is broader than a permalink. Only pass valid index selectors.
			if ( ! $is_index
				|| ! preg_match( '/\A(p|page_id|attachment_id)=([1-9][0-9]*)\z/', $query_string, $matches )
				|| false === filter_var( $matches[2], FILTER_VALIDATE_INT ) ) {
				return '';
			}
		} else {
			// Do not reinterpret an unknown query-style URL as the homepage.
			if ( $is_index && '' !== $query_string ) {
				return '';
			}
			$query_string = '';
		}

		$origin = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		return esc_url_raw( $origin . $path . ( '' === $query_string ? '' : '?' . $query_string ), array( 'http', 'https' ) );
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
