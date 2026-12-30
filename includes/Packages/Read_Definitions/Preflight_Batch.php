<?php
/** Shared local authorization and outbound projection for plural article checks. */
namespace Npcink_Abilities_Toolkit\Packages\Read_Definitions;

use Npcink_Abilities_Toolkit\Plugin;

defined( 'ABSPATH' ) || exit;

trait Preflight_Batch {
	/** Only the existing preflight gains a plural form. Never expose the raw bulk ability. */
	public static function batch_policy( object $single, array $policy, ?\Closure $owns = null ): array {
		if ( self::PREFLIGHT !== $single->get_name() || ! self::batch_source( $single, $owns ) ) {
			return $policy;
		}
		$policy['description'] .= ' Use reference OR references (CSV of 1-5 distinct current list handles). Batch fields: excerpt,featured_media,categories (default all three).';
		$policy['parameters']['properties']['references'] = array( 'type' => 'string', 'maxLength' => 80, 'description' => 'CSV: current list references only, never IDs.' );
		$policy['parameters']['required'] = array();
		return $policy;
	}

	private static function batch_source( object $single, ?\Closure $owns ): ?object {
		if ( 'development' !== wp_get_environment_type() || ! current_user_can( 'manage_options' ) || ! wp_has_ability( self::BULK ) || ! wp_has_ability( self::PREFLIGHT ) || wp_get_ability( self::PREFLIGHT ) !== $single ) {
			return null;
		}
		$owns ??= \Closure::fromCallable( array( Plugin::instance(), 'owns_read' ) );
		$bulk = wp_get_ability( self::BULK );
		foreach ( array( self::PREFLIGHT => $single, self::BULK => $bulk ) as $name => $ability ) {
			if ( ! $ability || ! $owns( $name, $ability ) ) {
				return null;
			}
			$meta = $ability->get_meta_item( 'annotations' );
			if ( true !== ( $meta['readonly'] ?? null ) || false !== ( $meta['destructive'] ?? null ) ) {
				return null;
			}
		}
		return $bulk;
	}

	/** A local receipt for permission checks before execution, after hooks and before delivery. */
	public function prepare_batch( object $single, array $args, ?\Closure $owns = null ): ?array {
		if ( array_diff_key( $args, array_flip( array( 'references', 'fields' ) ) )
			|| ! is_string( $args['references'] ?? null )
			|| ! preg_match( '/^post_[0-9]{9}(?:, ?post_[0-9]{9}){0,4}$/D', $args['references'] ) ) {
			return null;
		}
		if ( array_key_exists( 'fields', $args ) && ( ! is_string( $args['fields'] ) || ! preg_match( '/^[a-z_]+(?:, ?[a-z_]+){0,2}$/D', $args['fields'] ) ) ) {
			return null;
		}
		$refs = array_map( 'trim', explode( ',', $args['references'] ) );
		$fields = isset( $args['fields'] ) ? array_map( 'trim', explode( ',', $args['fields'] ) ) : self::BATCH_FIELDS;
		if ( array_diff( $fields, self::BATCH_FIELDS ) || array_unique( $fields ) !== $fields ) {
			return null;
		}
		// Canonical order keeps field selection independent of transport object order.
		$fields = array_values( array_intersect( self::BATCH_FIELDS, $fields ) );
		$bulk = self::batch_source( $single, $owns );
		$ids = array_map( fn( $ref ) => 'post' === ( $this->article_types[ $ref ] ?? null ) ? $this->listed_id( array( 'reference' => $ref ) ) : null, $refs );
		if ( ! $bulk || array_unique( $ids ) !== $ids || ! self::visible_posts( $ids ) ) {
			return null;
		}
		foreach ( $ids as $id ) {
			$post = array( 'post_id' => $id );
			if ( true !== $single->validate_input( $post ) || true !== $single->check_permissions( $post ) ) {
				return null;
			}
		}
		$input = array( 'post_ids' => $ids, 'target_status' => 'publish' );
		if ( true !== $bulk->validate_input( $input ) || true !== $bulk->check_permissions( $input ) ) {
			return null;
		}
		return compact( 'bulk', 'input', 'refs', 'fields', 'single' ) + array( 'site' => get_current_blog_id(), 'user' => get_current_user_id() );
	}

	/** Never infer a pass from the absence of a warning. */
	public static function project_batch( array $call, $raw ): ?array {
		[ 'input' => $input, 'refs' => $refs, 'fields' => $fields ] = $call;
		$items = $raw['data']['items'] ?? null;
		if ( true !== ( $raw['success'] ?? null ) || ! is_array( $items ) || array_values( $items ) !== $items || count( $refs ) !== count( $items ) || count( $refs ) !== ( $raw['data']['total'] ?? null ) ) {
			return null;
		}
		$out = array();
		foreach ( $items as $i => $item ) {
			if ( ( $item['post_id'] ?? null ) !== $input['post_ids'][ $i ] ) {
				return null;
			}
			$rows = array();
			foreach ( $fields as $key ) {
				if ( ! isset( $item['error'] ) && isset( $item['check_statuses'][ $key ] ) ) {
					$rows[] = array( 'key' => $key, 'status' => $item['check_statuses'][ $key ] );
				}
			}
			$checks = self::checks( $rows, $fields, true );
			if ( ! $checks ) {
				return null;
			}
			foreach ( $fields as $key ) {
				unset( $checks[ $key ]['severity'] );
			}
			$out[] = array( 'reference' => $refs[ $i ] ) + $checks;
		}
		return array( 'items' => $out );
	}
}
