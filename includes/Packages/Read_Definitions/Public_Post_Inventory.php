<?php
/** Request-local inventory for administrative, local-only structural reads. */
namespace Npcink_Abilities_Toolkit\Packages\Read_Definitions;

defined( 'ABSPATH' ) || exit;

/** @internal Never serialize the returned WP_Post objects. Verify before delivery. */
final class Public_Post_Inventory {
	private int $blog;
	private int $user;
	private array $versions = array();

	public function __construct() {
		$this->blog = get_current_blog_id();
		$this->user = get_current_user_id();
		$this->check_access();
	}

	private function check_access(): void {
		if ( $this->user < 1 || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_posts' ) || $this->blog !== get_current_blog_id() || $this->user !== get_current_user_id() ) {
			throw new \RuntimeException( 'Inventory access denied.' );
		}
	}

	private function check_query(): void {
		global $wpdb;
		if ( ! empty( $wpdb->last_error ) ) {
			throw new \RuntimeException( 'Inventory query failed.' );
		}
		$this->check_access();
	}

	/** Site-wide status aggregates, deliberately not the filtered population. */
	public function counts(): array {
		$out = array();
		foreach ( array( 'post', 'page' ) as $type ) {
			$this->check_access();
			$counts = wp_count_posts( $type );
			$this->check_query();
			$out[ $type ] = self::status_counts( $counts );
		}
		return $out;
	}

	/** Third-party count filters may return malformed data despite the core signature. */
	private static function status_counts( mixed $counts ): array {
		$row = array();
		if ( ! $counts instanceof \stdClass ) {
			throw new \RuntimeException( 'Invalid post counts.' );
		}
		foreach ( array( 'publish', 'draft', 'pending', 'private', 'future' ) as $status ) {
			$value = property_exists( $counts, $status ) ? $counts->$status : 0;
			if ( ! ( is_int( $value ) || is_string( $value ) ) || (string) (int) $value !== (string) $value || (int) $value < 0 ) {
				throw new \RuntimeException( 'Invalid status count.' );
			}
			$row[ $status ] = (int) $value;
		}
		return $row;
	}

	private function query( array $args ): array {
		$this->check_access();
		$rows = get_posts( array(
			'post_type'        => array( 'post', 'page' ),
			'post_status'      => 'publish',
			'has_password'     => false,
			'cache_results'    => false,
			'no_found_rows'    => true,
			'suppress_filters' => false,
		) + $args );
		$this->check_query();
		return $rows;
	}

	/** Candidate IDs only. No per-object content reads for the population. */
	public function date_ids(): array {
		$rows = $this->query( array(
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'orderby'                => array( 'date' => 'ASC', 'ID' => 'ASC' ),
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		) );
		$ids = array();
		foreach ( $rows as $row ) {
			$id = $row instanceof \WP_Post ? $row->ID : $row;
			if ( is_int( $id ) && $id > 0 ) {
				$ids[ $id ] = $id;
			}
		}
		return array_values( $ids );
	}

	/** @return list<\WP_Post> */
	public function selected( array $ids ): array {
		if ( ! $ids ) {
			return array();
		}
		if ( count( $ids ) > 120 || array_filter( $ids, static fn( $id ) => ! is_int( $id ) || $id < 1 ) ) {
			throw new \InvalidArgumentException( 'Invalid post selection.' );
		}
		return $this->rows( array( 'post__in' => $ids, 'orderby' => 'post__in' ), count( $ids ) );
	}

	/** @return list<\WP_Post> */
	public function oldest_modified( int $limit ): array {
		return $this->rows( array( 'orderby' => 'modified', 'order' => 'ASC' ), max( 1, min( 50, $limit ) ) );
	}

	/** @return list<\WP_Post> */
	private function rows( array $args, int $limit ): array {
		$items = array();
		foreach ( $this->query( $args + array( 'posts_per_page' => $limit ) ) as $post ) {
			if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || '' !== $post->post_password || ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
				continue;
			}
			$id = $post->ID;
			if ( isset( $items[ $id ] ) || ( isset( $args['post__in'] ) && ! in_array( $id, $args['post__in'], true ) ) || ! Smart_Ask_Projection::visible( $id ) ) {
				continue;
			}
			$items[ $id ] = $post;
			$this->remember( $post );
			if ( count( $items ) === $limit ) {
				break;
			}
		}
		$this->check_access();
		return array_values( $items );
	}

	private function remember( \WP_Post $post ): void {
		$version = array( $post->post_modified_gmt, $post->post_title, $post->post_type, $post->post_date );
		if ( isset( $this->versions[ $post->ID ] ) && $this->versions[ $post->ID ] !== $version ) {
			throw new \RuntimeException( 'Conflicting inventory versions.' );
		}
		$this->versions[ $post->ID ] = $version;
	}

	/** Only the stratum endpoints need dates. Never overwrite a sampled version. */
	public function publication_year( int $id ): string {
		$this->check_access();
		if ( $id < 1 || ! Smart_Ask_Projection::visible( $id ) ) {
			return '';
		}
		$post = get_post( $id );
		if ( ! $post || $post->ID !== $id || ! preg_match( '/^(\d{4})/', $post->post_date, $matches ) || (int) $matches[1] < 1990 ) {
			return '';
		}
		$this->remember( $post );
		return $matches[1];
	}

	/** Empty inventories still allow separate status aggregates. */
	public function verify(): void {
		$this->check_access();
		foreach ( array_keys( $this->versions ) as $id ) {
			if ( ! Smart_Ask_Projection::visible( $id ) ) {
				throw new \RuntimeException( 'Post access denied.' );
			}
		}
		foreach ( array_chunk( $this->versions, 18, true ) as $chunk ) {
			$ids = Public_Article_Search::unchanged_ids( $chunk, true );
			if ( $ids instanceof \WP_Error || count( $ids ) !== count( $chunk ) ) {
				throw new \RuntimeException( 'Post inventory unavailable or changed.' );
			}
		}
		$this->check_access();
	}
}
