<?php
/** Request-local post/page facts. No transport, workflow or grant ownership. */
namespace Npcink_Abilities_Toolkit\Packages\Read_Definitions;

defined( 'ABSPATH' ) || exit;

/** @internal One instance per sample; the host must check it immediately before each delivery. */
final class Public_Content_Sample {
	private array $versions = array();
	private int $blog;
	private int $user;

	public function __construct() {
		$this->blog = get_current_blog_id();
		$this->user = get_current_user_id();
	}

	/** @phpstan-impure Filters may switch the current site or user. */
	private function authorized(): bool {
		return $this->blog === get_current_blog_id() && $this->user === get_current_user_id() && current_user_can( 'edit_posts' );
	}

	private static function unavailable(): \WP_Error {
		return new \WP_Error( 'knowledge_unavailable', 'Public sample unavailable.', array( 'status' => 503 ) );
	}

	private static function denied(): \WP_Error {
		return new \WP_Error( 'knowledge_denied', 'Access denied.', array( 'status' => 403 ) );
	}

	/** Candidate IDs only. The ordering is by modification, not by publication. */
	public function window( string $order, int $limit ): array|\WP_Error {
		global $wpdb;
		if ( ! $this->authorized() || ! in_array( $order, array( 'ASC', 'DESC' ), true ) || $limit < 1 || $limit > 18 ) {
			return self::denied();
		}
		$query = new \WP_Query(
			array(
				'post_type'           => array( 'post', 'page' ),
				'post_status'         => 'publish',
				'has_password'        => false,
				'fields'              => 'ids',
				'posts_per_page'      => $limit,
				'orderby'             => 'modified',
				'order'               => $order,
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
				'cache_results'       => false,
				'suppress_filters'    => true,
			)
		);
		$ids = $query->posts;
		if ( ! empty( $wpdb->last_error ) || ! is_array( $ids ) || count( $ids ) > $limit
			|| array_filter( $ids, static fn( $id ) => ! is_int( $id ) || $id < 1 ) || count( array_unique( $ids ) ) !== count( $ids ) ) {
			return self::unavailable();
		}
		return $ids;
	}

	/** No authenticated excerpt, block source or stored body, even when anonymous reading fails. */
	public function item( int $id ): array|\WP_Error {
		if ( count( $this->versions ) >= 18 || ! $this->authorized() || ! Smart_Ask_Projection::visible( $id ) ) {
			return self::denied();
		}
		$post = get_post( $id );
		if ( ! $post || $id !== $post->ID ) {
			return self::denied();
		}
		$version = array( $post->post_modified_gmt, $post->post_title, $post->post_type );
		$text = Smart_Ask_Projection::public_article_text( $id );
		if ( null === $text || ! function_exists( 'mb_substr' ) ) {
			return self::unavailable();
		}
		$this->versions[ $id ] = $version;
		return array(
			'post_id'           => $id,
			'post_type'         => $version[2],
			'title'             => sanitize_text_field( $version[1] ),
			'url'               => esc_url_raw( (string) get_permalink( $id ) ),
			'excerpt'           => mb_substr( sanitize_textarea_field( wp_trim_words( $text, 55, '' ) ), 0, 320, 'UTF-8' ),
			'content_excerpt'   => mb_substr( sanitize_textarea_field( wp_trim_words( $text, 90, '' ) ), 0, 540, 'UTF-8' ),
			'word_count_approx' => str_word_count( $text ),
			'modified_gmt'      => $version[0],
			'published_gmt'     => $post->post_date_gmt,
		);
	}

	/** @phpstan-impure The intervening host filter may revoke permission or change the database. */
	public function verify(): bool|\WP_Error {
		if ( ! $this->versions || ! $this->authorized() ) {
			return self::denied();
		}
		foreach ( $this->versions as $id => $version ) {
			if ( ! Smart_Ask_Projection::visible( $id ) ) {
				return self::denied();
			}
		}
		$ids = Public_Article_Search::unchanged_ids( $this->versions, true );
		if ( $ids instanceof \WP_Error ) {
			return self::unavailable();
		}
		return count( $ids ) === count( $this->versions ) && $this->authorized() ? true : self::denied();
	}
}
