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
		$value = trim( (string) current( $selectors ) );
		$type = (string) ( $input['post_type'] ?? 'any' );
		if ( 'any' !== $type && ! post_type_exists( $type ) ) {
			return new \WP_Error( 'npcink_abilities_toolkit_post_type_invalid', __( 'Post type does not exist.', 'npcink-abilities-toolkit' ), array( 'status' => 400 ) );
		}
		$types = 'any' === $type ? array_values( get_post_types( array( 'public' => true ), 'names' ) ) : array( $type );
		$statuses = array( 'publish', 'draft', 'pending', 'future', 'private' );
		$scan_limit = 50;
		$ids = array();
		if ( 'url' === $selector ) {
			$url = $this->post_target_url( $value );
			if ( '' === $url ) {
				return new \WP_Error( 'npcink_abilities_toolkit_resolve_url_invalid', __( 'Use an absolute URL on this site.', 'npcink-abilities-toolkit' ), array( 'status' => 400 ) );
			}
			$ids = array( url_to_postid( $url ) );
		} elseif ( ! empty( $types ) ) {
			$query_key = 'slug' === $selector ? 'name' : 'title';
			// WP_Query unslashes its title argument before comparing it with post_title.
			$lookup = 'slug' === $selector ? sanitize_title( $value ) : wp_slash( $value );
			if ( '' === $lookup ) {
				return new \WP_Error( 'npcink_abilities_toolkit_resolve_selector_invalid', __( 'The post slug is invalid.', 'npcink-abilities-toolkit' ), array( 'status' => 400 ) );
			}
			$query = new \WP_Query(
				array(
					$query_key               => $lookup,
					'post_type'              => $types,
					'post_status'            => $statuses,
					'posts_per_page'         => $scan_limit + 1,
					'fields'                 => 'ids',
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'ignore_sticky_posts'    => true,
					'no_found_rows'          => true,
				)
			);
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
			$resolution = count( $ids ) > $scan_limit ? 'inconclusive' : 'resolved';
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

		return $url;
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
