<?php
/** Bounded, local-only snapshots for the optional Smart Ask list projections. */
namespace Npcink_Abilities_Toolkit\Packages\Read_Definitions;

defined( 'ABSPATH' ) || exit;

final class Smart_Ask_Window {
	// A budget on *matching object keys*, not raw attachments/comments or page size.
	private const MAX_KEYS = 16000;
	private const AUTH_CHUNK = 128;
	private const AUTH_SECONDS = 3;
	private const AUTH_BYTES = 48 * 1024 * 1024;
	private const MAX_PAGE = 500;
	private array $handles = array();
	private array $populations = array();

	public static function input_properties( bool $media ): array {
		return array(
			'evidence_window' => array( 'type' => 'boolean', 'default' => false ),
			'evidence_query'  => self::query_schema( $media ),
		);
	}

	public static function output_properties( bool $media ): array {
		return array( 'evidence_rows' => self::rows_schema( $media ), 'evidence_population' => self::population_schema() );
	}

	private static function query_schema( bool $media ): array {
		$properties = array(
			'mode' => array( 'type' => 'string', 'enum' => $media ? array( 'count', 'list', 'detail' ) : array( 'count', 'group' ) ),
			'object_id' => array( 'type' => 'integer', 'minimum' => 1 ),
			'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_PAGE ),
			'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 20 ),
			'order' => array( 'type' => 'string', 'enum' => array( 'asc', 'desc' ) ),
		);
		$properties += $media ? array(
			'mime_type' => array( 'type' => 'string', 'enum' => array( 'image', 'image/png', 'image/jpeg', 'image/webp' ) ),
			'from' => array( 'type' => 'string' ),
			'to' => array( 'type' => 'string' ),
			'has_empty_alt' => array( 'type' => 'boolean' ),
			'has_empty_caption' => array( 'type' => 'boolean' ),
		) : array( 'status' => array( 'type' => 'string', 'enum' => array( 'approve', 'hold' ) ), 'post_type' => array( 'type' => 'string', 'enum' => array( 'post', 'page' ) ) );
		return array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'mode' ), 'properties' => $properties );
	}

	private static function rows_schema( bool $media ): array {
		$properties = array( 'id' => array( 'type' => 'integer', 'minimum' => 1 ) );
		$properties += $media ? array(
			'missing_alt' => array( 'type' => 'boolean' ),
			'missing_caption' => array( 'type' => 'boolean' ),
			'day' => array( 'type' => 'string' ),
			'mime_type' => array( 'type' => 'string' ),
			'has_public_parent' => array( 'type' => 'boolean' ),
		) : array( 'count' => array( 'type' => 'integer', 'minimum' => 1 ) );
		return array(
			'type'     => 'array',
			'maxItems' => 20,
			'items'    => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => $properties,
				'required'             => array_keys( $properties ),
			),
		);
	}

	private static function population_schema(): array {
		return array( 'type' => 'object', 'additionalProperties' => false, 'required' => array( 'digest', 'matched_rows', 'total' ), 'properties' => array(
			'digest' => array( 'type' => 'string', 'pattern' => '^[0-9a-f]{64}$' ),
			'total' => array( 'type' => 'integer', 'minimum' => 0 ),
			'matched_rows' => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => self::MAX_KEYS ),
		) );
	}

	/** @phpstan-impure WordPress re-evaluates capabilities, including filters, on every call. */
	public static function allowed( bool $media ): bool {
		return in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) && current_user_can( 'manage_options' ) && current_user_can( $media ? 'upload_files' : 'moderate_comments' );
	}

	private static function eligible( int $id, bool $media, ?string $type = null ): bool {
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || '' !== $post->post_password || ! current_user_can( 'read_post', $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return false;
		}
		if ( ! $media ) {
			return in_array( $post->post_type, array( 'post', 'page' ), true ) && ( null === $type || $type === $post->post_type ) && 'publish' === $post->post_status && is_post_publicly_viewable( $post );
		}
		return 'attachment' === $post->post_type && 'inherit' === $post->post_status && str_starts_with( $post->post_mime_type, 'image/' ) && ( 0 === $post->post_parent || self::eligible( $post->post_parent, false ) );
	}

	/** The SQL population is intentionally narrower than general Media Library or comment counts. */
	public static function snapshot( bool $media, array $input ): array|\WP_Error {
		global $wpdb;
		$invalid = new \WP_Error( 'npcink_window_unavailable' );
		$args = $input['evidence_query'] ?? null;
		$defaults = array( 'page' => 1, 'per_page' => 10 ) + ( $media ? array( 'has_empty_alt' => false, 'has_empty_caption' => false ) : array( 'status' => 'approve' ) );
		if ( ! self::allowed( $media ) || ! is_array( $args ) || array_diff_key( $input, $defaults + array( 'evidence_window' => true, 'evidence_query' => true ) ) || self::has_overrides( $input, $defaults ) || ! self::valid( $media, $args, true ) ) {
			return $invalid;
		}
		$id = $args['object_id'] ?? 0;
		$type = $args['post_type'] ?? null;
		if ( $id && ! self::eligible( $id, $media, $type ) ) {
			return $invalid;
		}
		$deadline = microtime( true ) + self::AUTH_SECONDS;
		$memory_limit = memory_get_usage() + self::AUTH_BYTES;
		$descending = 'asc' !== ( $args['order'] ?? 'desc' );
		$order = $descending ? 'DESC' : 'ASC';
		$params = array();
		if ( $media ) {
			// An existing WP meta key can have duplicates: match the first value, as get_post_meta(..., true) does.
			$alt = "COALESCE((SELECT m.meta_value FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt' ORDER BY m.meta_id LIMIT 1), '')";
			$mime = $args['mime_type'] ?? 'image';
			$where = "p.post_type = 'attachment' AND p.post_status = 'inherit' AND LENGTH(p.post_password) = 0 AND BINARY p.post_mime_type LIKE %s";
			$params[] = 'image' === $mime ? 'image/%' : $mime;
			$where .= " AND (p.post_parent = 0 OR (parent.post_status = 'publish' AND parent.post_type IN ('post','page') AND LENGTH(parent.post_password) = 0))";
			if ( isset( $args['from'] ) ) {
				$where .= ' AND p.post_date >= %s';
				$params[] = $args['from'] . ' 00:00:00';
			}
			if ( isset( $args['to'] ) ) {
				$where .= ' AND p.post_date <= %s';
				$params[] = $args['to'] . ' 23:59:59';
			}
			if ( ! empty( $args['has_empty_alt'] ) ) {
				$where .= " AND LENGTH($alt) = 0";
			}
			if ( ! empty( $args['has_empty_caption'] ) ) {
				$where .= ' AND LENGTH(TRIM(p.post_excerpt)) = 0';
			}
			if ( $id ) {
				$where .= ' AND p.ID = %d';
				$params[] = $id;
			}
			$where_limit = $id ? 1 : self::MAX_KEYS + 1;
			$sql = "SELECT /*+ MAX_EXECUTION_TIME(1500) */ p.ID AS id, p.post_parent AS parent_id, DATE(p.post_date) AS day, p.post_mime_type AS mime_type, LENGTH($alt) = 0 AS missing_alt, LENGTH(TRIM(p.post_excerpt)) = 0 AS missing_caption FROM {$wpdb->posts} p LEFT JOIN {$wpdb->posts} parent ON parent.ID=p.post_parent WHERE $where ORDER BY day $order, p.ID $order LIMIT %d";
		} else {
			// Group in SQL. Never select comment IDs, authors or text. With a target only its comments join.
			$where = "c.comment_approved = %s AND p.post_status = 'publish' AND p.post_type IN ('post','page') AND LENGTH(p.post_password) = 0";
			$params[] = 'hold' === ( $args['status'] ?? 'approve' ) ? '0' : '1';
			if ( null !== $type ) {
				$where .= ' AND p.post_type = %s';
				$params[] = $type;
			}
			if ( $id ) {
				$where .= ' AND c.comment_post_ID = %d';
				$params[] = $id;
			}
			$where_limit = $id ? 1 : self::MAX_KEYS + 1;
			$sql = "SELECT /*+ MAX_EXECUTION_TIME(1500) */ c.comment_post_ID AS id, COUNT(*) AS n FROM {$wpdb->comments} c INNER JOIN {$wpdb->posts} p ON p.ID=c.comment_post_ID WHERE $where GROUP BY c.comment_post_ID ORDER BY n $order, id $order LIMIT %d";
		}
		$params[] = $where_limit;
		// One SQL statement gives a single population to verify. Slice only after authorization; SQL OFFSET
		// ahead of that check could yield an apparently exact but unauthorized total or ranking.
		if ( false !== stripos( $wpdb->db_server_info(), 'MariaDB' ) ) {
			$sql = 'SET STATEMENT max_statement_time=1.5 FOR ' . $sql;
		}
		$matches = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $matches ) || count( $matches ) > self::MAX_KEYS || microtime( true ) >= $deadline ) {
			return $invalid;
		}
		$total = 0;
		$page_rows = array();
		$size = 'count' === $args['mode'] ? 0 : ( 'detail' === $args['mode'] ? 1 : ( $args['per_page'] ?? 5 ) );
		$offset = ( ( $args['page'] ?? 1 ) - 1 ) * $size;
		$digest = hash_init( 'sha256' );
		for ( $cursor = 0, $length = count( $matches ); $cursor < $length; $cursor += self::AUTH_CHUNK ) {
			$chunk = array_slice( $matches, $cursor, self::AUTH_CHUNK, true );
			$ids = array();
			foreach ( $chunk as $record ) {
				$ids[] = (int) $record['id'];
				if ( ! empty( $record['parent_id'] ) ) {
					$ids[] = (int) $record['parent_id'];
				}
			}
			$uncached = array_keys( array_filter( wp_cache_get_multiple( array_unique( $ids ), 'posts' ), static fn( $value ) => false === $value ) );
			_prime_post_caches( $uncached, false, false );
			try {
				foreach ( $chunk as $index => $record ) {
					$key = (int) $record['id'];
					if ( microtime( true ) >= $deadline || memory_get_usage() > $memory_limit || ! self::eligible( $key, $media, $type ) || ( $media && ! self::date( (string) $record['day'] ) ) ) {
						return $invalid;
					}
					$increment = $media ? 1 : (int) $record['n'];
					if ( $increment < 0 || $total > PHP_INT_MAX - $increment ) {
						return $invalid;
					}
					$total += $increment;
					hash_update( $digest, serialize( $record ) );
					if ( $index >= $offset && $index < $offset + $size ) {
						$row = $media ? array(
							'missing_alt' => '1' === (string) $record['missing_alt'],
							'missing_caption' => '1' === (string) $record['missing_caption'],
							'day' => $record['day'],
							'mime_type' => in_array( $record['mime_type'], array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif' ), true ) ? $record['mime_type'] : 'image/other',
							'has_public_parent' => (int) $record['parent_id'] > 0,
						) : array( 'count' => (int) $record['n'] );
						$page_rows[] = array( 'id' => $key ) + $row;
					}
				}
			} finally {
				// Evict additions only in WordPress's request-local built-in cache. Never delete
				// shared cache entries (even keys that were misses before this read).
				if ( ! wp_using_ext_object_cache() ) {
					foreach ( $uncached as $key ) {
						wp_cache_delete( $key, 'posts' );
					}
				}
			}
		}
		if ( ! self::allowed( $media ) || ( $id && ! self::eligible( $id, $media ) ) ) {
			return $invalid;
		}
		return array( 'items' => array(), 'total' => $total, 'evidence_rows' => $page_rows, 'evidence_population' => array( 'matched_rows' => count( $matches ), 'total' => $total, 'digest' => hash_final( $digest ) ) );
	}

	private static function has_overrides( array $input, array $defaults ): bool {
		foreach ( array_intersect_key( $input, $defaults ) as $key => $value ) {
			if ( $defaults[ $key ] !== $value ) {
				return true;
			}
		}
		return false;
	}

	private static function date( string $day ): bool {
		return 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $day, $date ) && checkdate( (int) $date[2], (int) $date[3], (int) $date[1] );
	}

	private static function valid( bool $media, array $args, bool $internal ): bool {
		$mode = $args['mode'] ?? null;
		$schema = self::query_schema( $media );
		$key = $internal ? 'object_id' : 'reference';
		$keys = $media ? array( 'mode', 'mime_type', 'from', 'to', 'has_empty_alt', 'has_empty_caption' ) : array( 'mode', 'status', 'post_type' );
		if ( 'detail' === $mode && $media ) {
			$keys = array( 'mode', $key );
			if ( ! isset( $args[ $key ] ) ) {
				return false;
			}
		} elseif ( 'count' === $mode && ! $media ) {
			$keys[] = $key;
		} elseif ( in_array( $mode, array( 'list', 'group' ), true ) ) {
			$keys = array_merge( $keys, array( 'page', 'per_page', 'order' ) );
		}
		if ( array_diff( array_keys( $args ), $keys ) || ! in_array( $mode, $schema['properties']['mode']['enum'], true ) ) {
			return false;
		}
		foreach ( $args as $field => $value ) {
			$rule = $schema['properties'][ $field ] ?? array( 'type' => 'string' );
			if ( ( 'integer' === $rule['type'] && ( ! is_int( $value ) || $value < $rule['minimum'] || $value > ( $rule['maximum'] ?? PHP_INT_MAX ) ) ) || ( 'boolean' === $rule['type'] && ! is_bool( $value ) ) || ( 'string' === $rule['type'] && ! is_string( $value ) ) || ( isset( $rule['enum'] ) && ! in_array( $value, $rule['enum'], true ) ) || ( in_array( $field, array( 'from', 'to' ), true ) && ! self::date( $value ) ) ) {
				return false;
			}
		}
		return ( $args['from'] ?? '' ) <= ( $args['to'] ?? '9999-12-31' );
	}

	/** $listed_id is host-only, resolved by the current projection; never a wire argument. */
	public function prepare( bool $media, array $args, ?int $listed_id = null, bool &$unavailable = false ): ?array {
		if ( ! self::valid( $media, $args, false ) ) {
			return null;
		}
		if ( isset( $args['reference'] ) ) {
			$handle = $this->handles[ $args['reference'] ] ?? null;
			if ( $handle && $handle['media'] !== $media ) {
				return null;
			}
			$id = $handle['id'] ?? ( ! $media && 'count' === $args['mode'] ? $listed_id : null );
			if ( null === $id ) {
				return null;
			}
			if ( ! self::allowed( $media ) || ! self::eligible( $id, $media ) || ( ! $media && $handle && $handle['type'] !== get_post_type( $id ) ) ) {
				$unavailable = true;
				return null;
			}
			if ( isset( $args['post_type'] ) && ! self::eligible( $id, $media, $args['post_type'] ) ) {
				return null;
			}
			$args['object_id'] = $id;
			unset( $args['reference'] );
		}
		ksort( $args );
		return array( 'evidence_window' => true, 'evidence_query' => $args );
	}

	public function owns( string $reference ): bool {
		return isset( $this->handles[ $reference ] );
	}

	private function handle( int $id, bool $media ): array {
		foreach ( $this->handles as $ref => $row ) {
			if ( $row['id'] === $id && $row['media'] === $media ) {
				return array( 'reference' => $ref, 'number' => $row['number'] );
			}
		}
		// Alphabetic handles avoid accidental phone-number redaction in the host.
		$ref = strtr( bin2hex( random_bytes( 12 ) ), '0123456789', 'ghijklmnop' );
		$number = count( $this->handles ) + 1;
		$this->handles[ $ref ] = compact( 'id', 'media', 'number' ) + array( 'type' => get_post_type( $id ) );
		return compact( 'number' ) + array( 'reference' => $ref );
	}

	/** Local REST decoration only, never a tool message or persisted continuation. */
	public function location( string $reference ): ?array {
		$row = $this->handles[ $reference ] ?? null;
		if ( ! $row || ! self::allowed( $row['media'] ) || ! self::eligible( $row['id'], $row['media'] ) || ( ! $row['media'] && $row['type'] !== get_post_type( $row['id'] ) ) ) {
			return null;
		}
		return array( 'number' => $row['number'], 'title' => sanitize_text_field( (string) get_the_title( $row['id'] ) ), 'url' => admin_url( 'post.php?post=' . $row['id'] . '&action=edit' ) );
	}

	public function project( bool $media, array $args, array $raw, ?int $listed_id = null ): array {
		$input = $this->prepare( $media, $args, $listed_id );
		$source = $raw['evidence_rows'] ?? null;
		$population = $raw['evidence_population'] ?? null;
		$total = $raw['total'] ?? null;
		if ( ! self::allowed( $media ) || null === $input || ! is_array( $source ) || ! is_array( $population ) || ! is_int( $total ) || $total < 0 || ! is_string( $population['digest'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $population['digest'] ) || ( $population['total'] ?? null ) !== $total || ! is_int( $population['matched_rows'] ?? null ) ) {
			return array();
		}
		$matched = $population['matched_rows'];
		$filters = $input['evidence_query'];
		$target = $filters['object_id'] ?? null;
		$type = $filters['post_type'] ?? null;
		if ( null !== $target && ! self::eligible( $target, $media, $type ) ) {
			return array();
		}
		unset( $filters['mode'], $filters['page'], $filters['per_page'] );
		$filters['order'] ??= 'desc';
		if ( $media ) {
			$filters['mime_type'] ??= 'image';
			unset( $filters['has_empty_alt'], $filters['has_empty_caption'] );
			foreach ( array( 'has_empty_alt', 'has_empty_caption' ) as $flag ) {
				if ( ! empty( $args[ $flag ] ) ) {
					$filters[ $flag ] = true;
				}
			}
		} else {
			$filters['status'] ??= 'approve';
		}
		ksort( $filters );
		$key = ( $media ? 'm' : 'c' ) . serialize( $filters );
		if ( isset( $this->populations[ $key ] ) && $this->populations[ $key ] !== $population ) {
			return array();
		}
		$page = $args['page'] ?? 1;
		$size = 'count' === $args['mode'] ? 0 : ( 'detail' === $args['mode'] ? 1 : ( $args['per_page'] ?? 5 ) );
		$offset = ( $page - 1 ) * $size;
		if ( $matched < 0 || $matched > self::MAX_KEYS || ( $media ? $total !== $matched : $total < $matched || ( 0 === $matched && 0 !== $total ) ) || ( null !== $target && $matched > 1 ) || count( $source ) !== min( $size, max( 0, $matched - $offset ) ) ) {
			return array();
		}
		$checked = array();
		foreach ( $source as $row ) {
			$id = $row['id'] ?? null;
			if ( ! is_int( $id ) || isset( $checked[ $id ] ) || ( null !== $target && $target !== $id ) || ! self::eligible( $id, $media, $type ) ) {
				return array();
			}
			unset( $row['id'] );
			$checked[ $id ] = $row;
		}
		if ( ! $media ) {
			$sum = 0;
			foreach ( $checked as $row ) {
				if ( ! is_int( $row['count'] ?? null ) || $row['count'] < 1 ) {
					return array();
				}
				$sum += $row['count'];
			}
			if ( $sum > $total - ( $matched - count( $checked ) ) || ( count( $checked ) === $matched && $sum !== $total ) ) {
				return array();
			}
		}
		$this->populations[ $key ] = $population;
		if ( 'count' === $args['mode'] ) {
			return array( 'total' => $total );
		}
		if ( 'detail' === $args['mode'] ) {
			return isset( $checked[ $target ] ) ? array( 'item' => $this->handle( $target, true ) + $checked[ $target ] ) : array();
		}
		$items = array();
		foreach ( $checked as $id => $row ) {
			$items[] = $this->handle( $id, $media ) + ( $media ? array_intersect_key( $row, array( 'missing_alt' => true, 'missing_caption' => true ) ) : $row );
		}
		return array(
			'total' => $total,
			'items' => $items,
			'page' => $page,
			'per_page' => $size,
			'matched_rows' => $matched,
			'has_more' => $page < self::MAX_PAGE && $offset + count( $items ) < $matched,
			'truncated' => count( $items ) < $matched,
		) + ( $page === self::MAX_PAGE && $offset + count( $items ) < $matched ? array( 'page_limit_reached' => true ) : array() );
	}
}
