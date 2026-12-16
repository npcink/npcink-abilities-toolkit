<?php
/** Isolated failure tests use real callbacks and stateful taxonomy API doubles. */
function get_term_by( $field, $value, $taxonomy ) {
	foreach ( $GLOBALS['audit_terms'] ?? array() as $term ) {
		if ( $term->$field === $value && $term->taxonomy === $taxonomy ) {
			return $term;
		}
	}
	return false;
}
function wp_insert_term( $name, $taxonomy, $args ) {
	$id = 900 + count( $GLOBALS['audit_terms'] ?? array() );
	$GLOBALS['audit_terms'][ $id ] = (object) array( 'term_id' => $id, 'name' => $name, 'slug' => $args['slug'], 'taxonomy' => $taxonomy );
	return array( 'term_id' => $id );
}
function get_objects_in_term( $ids, $taxonomy ) {
	return 'enumerate' === ( $GLOBALS['audit_fail'] ?? '' ) ? new WP_Error( 'enumerate_failed', 'failure' ) : array( 77 );
}
function wp_get_object_terms( $id, $taxonomy, $args ) {
	return 'read' === ( $GLOBALS['audit_fail'] ?? '' ) ? new WP_Error( 'read_failed', 'failure' ) : ( $GLOBALS['audit_relations'] ?? array( 302 ) );
}
function wp_set_object_terms( $id, $terms, $taxonomy, $append = false ) {
	if ( 'write' === ( $GLOBALS['audit_fail'] ?? '' ) ) {
		return new WP_Error( 'write_failed', 'failure' );
	}
	if ( 'no_op' !== ( $GLOBALS['audit_fail'] ?? '' ) ) {
		$GLOBALS['audit_relations'] = $terms;
	}
	return $terms;
}
class WP_Query {
	public $posts = array( 77 );
	public function __construct( $args ) {}
}
require __DIR__ . '/bootstrap.php';
use Npcink_Abilities_Toolkit\Registry\{Category_Registrar, Ability_Registrar, Contract_Normalizer, Schema_Normalizer};
use Npcink_Abilities_Toolkit\Packages\{Core_Write_Package, Core_Destructive_Package, Core_Read_Package};
$categories = new Category_Registrar();
$abilities = new Ability_Registrar( $categories, new Contract_Normalizer( new Schema_Normalizer() ) );
$write = new Core_Write_Package( $categories, $abilities );
$destructive = new Core_Destructive_Package( $categories, $abilities );
$check = static function ( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
};
$GLOBALS['npcink_abilities_toolkit_unit_style_posts'][77] = (object) array( 'ID' => 77, 'post_type' => 'post', 'post_status' => 'draft' );
foreach ( array( array( $write, 'set_post_terms' ), array( $destructive, 'bulk_update_post_terms' ) ) as $callback ) {
	$GLOBALS['audit_terms'] = array();
	unset( $GLOBALS['npcink_ai_runtime_wp_ability_context'] );
	$input = array( 'post_id' => 77, 'taxonomy' => 'category', 'terms' => array( 'Approval Test' ), 'create_missing' => true, 'commit' => true, 'dry_run' => false );
	$result = call_user_func( $callback, $input );
	$check( is_wp_error( $result ) && 'npcink_abilities_toolkit_host_approval_required' === $result->get_error_code(), $callback[1] . ' denies missing approval' );
	$check( array() === $GLOBALS['audit_terms'], $callback[1] . ' creates no term before approval' );
	$GLOBALS['npcink_ai_runtime_wp_ability_context']['context']['approval_commit_authorized'] = true;
	$result = call_user_func( $callback, $input );
	$check( ! is_wp_error( $result ) && 1 === count( $GLOBALS['audit_terms'] ), $callback[1] . ' creates a missing term only after approval' );
}
foreach ( array( 'enumerate', 'read', 'write', 'no_op', '' ) as $failure ) {
	$GLOBALS['audit_fail'] = $failure;
	$GLOBALS['audit_relations'] = array( 302 );
	$GLOBALS['npcink_abilities_toolkit_unit_deleted_terms'] = array();
	$result = $destructive->merge_terms( array( 'taxonomy' => 'category', 'target_term_id' => 301, 'source_term_ids' => array( 302 ), 'commit' => true ) );
	$check( ! is_wp_error( $result ), 'merge exposes a per-source result' );
	$check( ( '' === $failure ? array( 302 ) : array() ) === $GLOBALS['npcink_abilities_toolkit_unit_deleted_terms'], 'source survives ' . $failure );
	$check( ( '' === $failure ) === empty( $result['failures'] ), 'merge reports ' . $failure );
}
$result = $destructive->delete_media_permanently( array( 'attachment_id' => 77, 'commit' => true ) );
$check( is_wp_error( $result ) && get_post( 77 ), 'a nonattachment never reports successful deletion' );
// Query double preserves WordPress's separate SELECT and COUNT calls. Real WP smoke covers SQL.
function remove_filter( $hook, $callback, $priority = 10 ) {
	foreach ( $GLOBALS['npcink_abilities_toolkit_unit_filters'][ $hook ] ?? array() as $key => $registered ) {
		if ( $callback === $registered ) {
			unset( $GLOBALS['npcink_abilities_toolkit_unit_filters'][ $hook ][ $key ] );
		}
	}
}
function get_terms( $args ) {
	$clauses = array( 'orderby' => 'ORDER BY tt.count', 'order' => 'DESC' );
	if ( 'count' === ( $args['fields'] ?? null ) ) {
		if ( $clauses !== apply_filters( 'terms_clauses', $clauses, array( 'category' ), $args ) ) {
			throw new RuntimeException( 'Ranking filter must not change the count query' );
		}
		return $GLOBALS['term_list_total'];
	}
	if ( $clauses !== apply_filters( 'terms_clauses', $clauses, array( 'category' ), array( 'orderby' => 'count', 'order' => 'DESC' ) ) ) {
		throw new RuntimeException( 'A nested unmarked query must keep its ordering' );
	}
	$terms = $GLOBALS['term_list_items'];
	if ( array( 'orderby' => 'ORDER BY tt.count DESC, t.term_id', 'order' => 'ASC' ) === apply_filters( 'terms_clauses', $clauses, array( 'category' ), $args ) ) {
		usort( $terms, static fn( $a, $b ) => ( $b->count <=> $a->count ) ?: ( $a->term_id <=> $b->term_id ) );
	}
	if ( ! empty( $GLOBALS['term_list_throw'] ) ) {
		throw new RuntimeException( 'Fixture list query interrupted' );
	}
	return array_slice( $terms, $args['offset'], $args['number'] );
}
$read = new Core_Read_Package( $categories, $abilities );
$GLOBALS['term_list_items'] = array_map( static fn( $id ) => (object) array( 'term_id' => $id, 'count' => 4 ), array( 9, 2, 7 ) );
$GLOBALS['term_list_total'] = '3';
$rank = array( 'taxonomy' => 'category', 'by_count_desc' => true, 'per_page' => 2 );
$first = $read->list_taxonomy_terms( $rank );
$second = $read->list_taxonomy_terms( $rank + array( 'page' => 2 ) );
$check( 3 === $first['total'] && array( 2, 7 ) === array_column( $first['items'], 'id' ) && array( 9 ) === array_column( $second['items'], 'id' ), 'Ties use term ID before pagination' );
$legacy = array( 'taxonomy' => 'category', 'per_page' => 2 );
$check( array( 9, 2 ) === array_column( $read->list_taxonomy_terms( $legacy )['items'], 'id' ) && $read->list_taxonomy_terms( $legacy ) === $read->list_taxonomy_terms( $legacy + array( 'by_count_desc' => false ) ), 'Old requests keep their default order' );
foreach ( array( null, '0', 0 ) as $count ) {
	$GLOBALS['term_list_total'] = $count;
	$result = $read->list_taxonomy_terms( $rank );
	$check( is_wp_error( $result ) && 'npcink_abilities_toolkit_taxonomy_count_unavailable' === $result->get_error_code() && 503 === $result->get_error_data()['status'], 'Ranked results cannot claim a zero or unknown total for real rows' );
	$check( 0 === $read->list_taxonomy_terms( $legacy )['total'], 'Default path keeps its count fallback' );
}
$empty = $read->list_taxonomy_terms( $rank + array( 'page' => 5 ) );
$check( 0 === $empty['total'] && array() === $empty['items'], 'A known zero with no rows is allowed' );
foreach ( array( -1, '-1', true, 3.0 ) as $invalid_count ) {
	$GLOBALS['term_list_total'] = $invalid_count;
	$check( is_wp_error( $read->list_taxonomy_terms( $rank ) ), 'Do not coerce an invalid ranked count into a number' );
}
$GLOBALS['term_list_total'] = '3';
$late = $read->list_taxonomy_terms( $rank + array( 'page' => 5 ) );
$check( 3 === $late['total'] && array() === $late['items'], 'Out-of-range pages retain their known nonzero total' );
$GLOBALS['term_list_total'] = new WP_Error( 'count_failed', 'Fixture failure' );
$check( $GLOBALS['term_list_total'] === $read->list_taxonomy_terms( $rank ), 'Ranked lists preserve existing WordPress count errors' );
$GLOBALS['term_list_throw'] = true;
try {
	$read->list_taxonomy_terms( $rank );
	throw new RuntimeException( 'Expected interrupted list' );
} catch ( RuntimeException $error ) {
	$check( 'Fixture list query interrupted' === $error->getMessage(), $error->getMessage() );
}
$check( empty( $GLOBALS['npcink_abilities_toolkit_unit_filters']['terms_clauses'] ), 'Always remove the scoped sort filter' );
echo "OK: taxonomy approval, ranking and failure invariants\n";
