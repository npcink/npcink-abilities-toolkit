<?php
/**
 * Bounded inventory of saved image references in explicitly selected posts.
 *
 * @package NpcinkAbilitiesToolkit
 */

namespace Npcink_Abilities_Toolkit\Packages\Read_Traits;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait Post_Image_Reference_Read_Methods {
	/** @return array<string,mixed> */
	private function post_image_reference_definition() {
		$id_list = array( 'type' => 'array', 'items' => array( 'type' => 'integer', 'minimum' => 1 ) );
		$count = array( 'type' => 'integer', 'minimum' => 0 );
		$boolean = array( 'type' => 'boolean' );
		$input = array(
			'post_ids'         => $id_list + array( 'minItems' => 1, 'maxItems' => self::POST_IMAGE_MAX_POSTS ),
			'mime_type'        => array( 'type' => 'string', 'pattern' => '^image/[a-z0-9.+-]{1,64}$' ),
			'min_bytes'        => $count,
			'exclude_featured' => $boolean,
			'limit'            => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => self::POST_IMAGE_MAX_ITEMS ),
		);
		$item = array(
			'attachment_id'     => array( 'type' => 'integer', 'minimum' => 1 ),
			'mime_type'         => array( 'type' => 'string' ),
			'bytes'             => $count,
			'body_post_ids'     => $id_list,
			'featured_post_ids' => $id_list,
		);
		$output = array(
			'post_ids'              => $id_list,
			'items'                 => array( 'type' => 'array', 'items' => $this->post_image_schema( $item, array( 'attachment_id', 'mime_type', 'body_post_ids', 'featured_post_ids' ) ) ),
			'matched_count'         => $count,
			'unknown_size_count'    => $count,
			'unresolved_count'      => $count,
			'scan_truncated'        => $boolean,
			'items_truncated'       => $boolean,
		);
		return array(
			'label'            => __( 'List Post Image References', 'npcink-abilities-toolkit' ),
			'description'      => __( 'Reads saved image references and featured images in selected posts, with local file sizes and explicit scan limits.', 'npcink-abilities-toolkit' ),
			'category'         => 'npcink-abilities-toolkit-data',
			'capability'       => 'manage_options',
			'required_scope'   => 'media.read',
			'required_scopes'  => array( 'media.read' ),
			'contract_version' => 'v1',
			'source'           => 'official',
			'channels'         => array( 'local_php' ),
			'meta'             => array( 'show_in_rest' => false, 'mcp' => array( 'public' => false ) ),
			'input_schema'     => $this->post_image_schema( $input, array( 'post_ids' ) ),
			'output_schema'    => $this->post_image_schema( $output, array_keys( $output ) ),
			'execute_callback' => array( $this, 'list_post_image_references' ),
		);
	}

	/** @return array<string,mixed> */
	private function post_image_schema( array $properties, array $required ) {
		return array( 'type' => 'object', 'properties' => $properties, 'required' => $required, 'additionalProperties' => false );
	}

	/**
	 * Inspects literal saved IMG src references and featured-image ids, not rendered content.
	 *
	 * @param mixed $input Ability input.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function list_post_image_references( $input ) {
		$denied = new \WP_Error( 'npcink_post_image_reference_denied', __( 'The selected posts cannot be inspected.', 'npcink-abilities-toolkit' ), array( 'status' => 403 ) );
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'upload_files' ) ) {
			return $denied;
		}
		$input_schema = $this->post_image_reference_definition()['input_schema'];
		if ( ! is_array( $input ) || ! is_array( $input['post_ids'] ?? null )
			|| array_values( $input['post_ids'] ) !== $input['post_ids'] || count( $input['post_ids'] ) > self::POST_IMAGE_MAX_POSTS
			|| array_filter( $input['post_ids'], 'is_int' ) !== $input['post_ids']
			|| ( isset( $input['min_bytes'] ) && ! is_int( $input['min_bytes'] ) )
			|| ( isset( $input['limit'] ) && ! is_int( $input['limit'] ) )
			|| ( isset( $input['exclude_featured'] ) && ! is_bool( $input['exclude_featured'] ) )
			|| true !== rest_validate_value_from_schema( $input, $input_schema, 'post_image_inventory' ) ) {
			return new \WP_Error( 'npcink_post_image_reference_invalid', __( 'Provide a bounded list of post IDs and valid image filters.', 'npcink-abilities-toolkit' ), array( 'status' => 400 ) );
		}
		$post_ids = array_values( array_unique( $input['post_ids'] ) );
		sort( $post_ids, SORT_NUMERIC );
		$posts = array();
		foreach ( $post_ids as $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post || 'post' !== $post->post_type || in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) || ! current_user_can( 'edit_post', $post_id ) ) {
				return $denied;
			}
			$posts[] = $post;
		}

		$uploads = wp_get_upload_dir();
		$base_dir = $uploads['basedir'];
		$uploads_root = ! str_contains( $base_dir, "\0" ) && '' !== $base_dir ? realpath( $base_dir ) : false;
		$uploads_url = wp_parse_url( $uploads['baseurl'] );
		$origin = $this->post_image_origin( $uploads_url );
		$uploads_prefix = '' !== $origin && $origin === $this->post_image_origin( wp_parse_url( home_url( '/' ) ) )
			? rtrim( rawurldecode( $uploads_url['path'] ?? '' ), '/' ) . '/' : '/';
		$refs = array();
		$unresolved = 0;
		$truncated = false;
		$tags = 0;
		$exact_urls = array();
		$attachments = array();
		foreach ( $posts as $post ) {
			$featured = (int) get_post_thumbnail_id( $post );
			if ( $featured > 0 ) {
				$refs[ $featured ]['featured_post_ids'][ $post->ID ] = $post->ID;
			}
			if ( $tags > self::POST_IMAGE_MAX_TAGS || strlen( $post->post_content ) > self::POST_IMAGE_MAX_BODY_BYTES ) {
				$truncated = true;
				continue;
			}
			$html = new \WP_HTML_Tag_Processor( $post->post_content );
			while ( $html->next_tag( 'IMG' ) ) {
				if ( ++$tags > self::POST_IMAGE_MAX_TAGS ) {
					$truncated = true;
					break;
				}
				$relative = $this->post_image_relative_src( $html->get_attribute( 'src' ), $origin, $uploads_prefix );
				$attachment_id = 0;
				if ( '' !== $relative ) {
					$attachment_id = $this->post_image_resolve_src( $relative, (string) $html->get_attribute( 'class' ), $exact_urls, $attachments, $truncated );
				}
				if ( $attachment_id > 0 ) {
					$refs[ $attachment_id ]['body_post_ids'][ $post->ID ] = $post->ID;
				} else {
					++$unresolved;
				}
			}
			$truncated = $truncated || $html->paused_at_incomplete_token();
		}

		ksort( $refs, SORT_NUMERIC );
		$items = array();
		$unknown = 0;
		$matched = 0;
		$limit = (int) ( $input['limit'] ?? 20 );
		$mime_filter = $input['mime_type'] ?? '';
		$exclude_featured = $input['exclude_featured'] ?? false;
		foreach ( $refs as $id => $usage ) {
			$attachment = $this->post_image_read_attachment( $id, $attachments );
			if ( ! $attachment ) {
				// Inaccessible body references were counted when scanning. Count each inspected cover.
				$unresolved += count( $usage['featured_post_ids'] ?? array() );
				continue;
			}
			$featured_ids = array_values( $usage['featured_post_ids'] ?? array() );
			if ( ( $exclude_featured && $featured_ids ) || ( '' !== $mime_filter && $mime_filter !== $attachment->post_mime_type ) ) {
				continue;
			}
			$bytes = $this->post_image_file_bytes( $id, $uploads_root );
			if ( null === $bytes ) {
				++$unknown;
			}
			if ( isset( $input['min_bytes'] ) && ( null === $bytes || $bytes < (int) $input['min_bytes'] ) ) {
				continue;
			}
			++$matched;
			if ( count( $items ) >= $limit ) {
				continue;
			}
			$item = array(
				'attachment_id'     => $id,
				'mime_type'         => $attachment->post_mime_type,
				'body_post_ids'     => array_values( $usage['body_post_ids'] ?? array() ),
				'featured_post_ids' => $featured_ids,
			);
			if ( null !== $bytes ) {
				$item['bytes'] = $bytes;
			}
			$items[] = $item;
		}
		return array(
			'post_ids'           => $post_ids,
			'items'              => $items,
			'matched_count'      => $matched,
			'unknown_size_count' => $unknown,
			'unresolved_count'   => $unresolved,
			'scan_truncated'     => $truncated,
			'items_truncated'    => $matched > count( $items ),
		);
	}

	/** @param array<string,mixed>|false $parts Parsed URL. */
	private function post_image_origin( $parts ): string {
		$scheme = strtolower( $parts['scheme'] ?? '' );
		return isset( $parts['host'] ) && in_array( $scheme, array( 'http', 'https' ), true ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] )
			? $scheme . '://' . strtolower( $parts['host'] ) . ':' . ( $parts['port'] ?? ( 'https' === $scheme ? 443 : 80 ) ) : '';
	}

	/** Returns only a literal src under the same-origin uploads URL prefix. */
	private function post_image_relative_src( $src, string $origin, string $prefix ): string {
		if ( '/' === $prefix || ! is_string( $src ) || '' === $src || strlen( $src ) > 2048 || preg_match( '#[\x00-\x20\x7f\\\\]#', $src ) ) {
			return '';
		}
		$url = wp_parse_url( $src );
		if ( ! is_array( $url ) || ( ( ! str_starts_with( $src, '/' ) || str_starts_with( $src, '//' ) ) && $origin !== $this->post_image_origin( $url ) ) ) {
			return '';
		}
		$path = rawurldecode( $url['path'] ?? '' );
		if ( ! str_starts_with( $path, $prefix ) ) {
			return '';
		}
		$relative = substr( $path, strlen( $prefix ) );
		return '' !== $relative && ! preg_match( '#(?:^|/)\.{1,2}(?:/|$)|//|^/|[\x00-\x1f\x7f\\\\]#', $relative ) ? $relative : '';
	}

	/** A class ID is a hint; conflicting IDs/paths must not silently select an attachment. */
	private function post_image_resolve_src( string $relative, string $classes, array &$exact_urls, array &$attachments, bool &$truncated ): int {
		preg_match_all( '/(?:^|\s)wp-image-([0-9]+)(?=\s|$)/', $classes, $matches );
		$ids = array_values( array_unique( $matches[1] ) );
		if ( count( $ids ) > 1 ) {
			return 0;
		}
		if ( $ids ) {
			$id = (int) $ids[0];
			if ( (string) $id !== $ids[0] || ! $this->post_image_read_attachment( $id, $attachments ) ) {
				return 0;
			}
			$current = get_post_meta( $id, '_wp_attached_file', true );
			if ( ! is_string( $current ) || '' === $current ) {
				return 0;
			}
			if ( $relative === $current ) {
				return $id;
			}
			// An ID hint permits a registered subsize of that file, not any basename match.
			if ( dirname( $relative ) !== dirname( $current ) ) {
				return 0;
			}
			$paths = $this->media_attachment_metadata_relative_paths( $id, $current );
			return in_array( $relative, $paths['sizes'], true ) ? $id : 0;
		}
		if ( ! array_key_exists( $relative, $exact_urls ) ) {
			if ( count( $exact_urls ) >= self::POST_IMAGE_MAX_URL_LOOKUPS ) {
				$truncated = true;
				return 0;
			}
			// Use only the exact-file lookup, not filename guesses or a permission-filtered shortlist.
			$candidates = $this->media_attachment_ids_for_relative_file( $relative );
			$exact_urls[ $relative ] = 0;
			if ( 1 === count( $candidates ) ) {
				$id = (int) reset( $candidates );
				if ( $this->post_image_read_attachment( $id, $attachments ) && $relative === get_post_meta( $id, '_wp_attached_file', true ) ) {
					$exact_urls[ $relative ] = $id;
				}
			}
		}
		return $exact_urls[ $relative ];
	}

	/** @return \WP_Post|false */
	private function post_image_read_attachment( int $id, array &$cache ) {
		if ( ! array_key_exists( $id, $cache ) ) {
			$post = $id > 0 ? get_post( $id ) : null;
			$cache[ $id ] = $post && 'attachment' === $post->post_type && 'inherit' === $post->post_status && preg_match( '#^image/[a-z0-9.+-]{1,64}$#D', $post->post_mime_type ) && current_user_can( 'edit_post', $id ) ? $post : false;
		}
		return $cache[ $id ];
	}

	/** Returns bytes of the canonical local attachment, never cached metadata or a remote file. */
	private function post_image_file_bytes( int $id, $uploads_root ): ?int {
		$raw = get_post_meta( $id, '_wp_attached_file', true );
		if ( ! is_string( $uploads_root ) || ! is_string( $raw ) || '' === $raw || str_contains( $raw, "\0" ) || str_contains( $raw, '://' ) ) {
			return null;
		}
		$file = get_attached_file( $id, true );
		if ( ! is_string( $file ) || '' === $file ) {
			return null;
		}
		$resolved = realpath( $file );
		$prefix = rtrim( wp_normalize_path( $uploads_root ), '/' ) . '/';
		if ( false === $resolved || '/' === $prefix || ! str_starts_with( wp_normalize_path( $resolved ), $prefix ) ) {
			return null;
		}
		clearstatcache( true, $resolved );
		$bytes = is_file( $resolved ) && is_readable( $resolved ) ? filesize( $resolved ) : false;
		return false === $bytes ? null : $bytes;
	}
}
