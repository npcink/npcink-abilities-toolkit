<?php
/** Query and visibility tests; the anonymous transport is covered in smart-ask.php. */
namespace Npcink_Abilities_Toolkit\Packages\Read_Definitions;

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/bootstrap.php';

final class Smart_Ask_Projection {
	public static function public_match( $id, $query ) {
		++$GLOBALS['reads'];
		if ( 'Title' === $query ) { $GLOBALS['posts'][1]->post_password = 'changed'; return null; }
		if ( 'late' === $query ) { $GLOBALS['active'] = false; }
		return 'offline' === $query ? null : 'Anonymous ' . $query;
	}
}
function check( $ok ) {
	if ( ! $ok ) { throw new \RuntimeException( 'Failed at line ' . debug_backtrace()[0]['line'] ); }
}
function get_posts( $args ) {
	++$GLOBALS['queries'];
	if ( str_starts_with( $args['s'], 'C:' ) ) { check( 'C:\Temp' === stripslashes( $args['s'] ) ); }
	check( false === $args['cache_results'] && $args['sentence'] && 'post' === $args['post_type'] && 'publish' === $args['post_status'] && false === $args['has_password'] && 6 === $args['numberposts'] );
	if ( 'error' === $args['s'] && empty( $GLOBALS['retry'] ) ) { $GLOBALS['wpdb']->last_error = 'failed'; return array(); }
	if ( 'malformed' === $args['s'] ) { return array( 1 ); }
	if ( 'early' === $args['s'] ) { $GLOBALS['active'] = false; }
	return 'empty' === $args['s'] ? array() : $GLOBALS['posts'];
}
function get_post( $id ) { return $GLOBALS['posts'][ $id ]; }
function current_user_can( $cap, $id ) { return ( $GLOBALS['deny'] ?? '' ) !== $cap; }
function get_current_blog_id() { return 1; }
function get_current_user_id() { return 7; }
function is_post_publicly_viewable( $post ) { return true; }
function get_permalink( $post ) { return '/post/' . $post->ID; }

$wpdb = new class {
	public $posts = 'wp_posts', $last_error = '', $checks = 0, $ids, $database, $fail = false;
	public function prepare( $sql, ...$ids ) {
		check( count( $ids ) <= 5 && count( $ids ) === substr_count( $sql, '%d' ) );
		$this->ids = $ids;
		return $sql;
	}
	public function get_results( $sql ) {
		++$this->checks;
		check( str_contains( $sql, "AND post_type = 'post' AND post_status = 'publish' AND post_password = ''" ) );
		if ( $this->fail ) { $this->last_error = 'failed'; return array(); }
		return array_filter( $this->database ?? $GLOBALS['posts'], fn( $p ) => in_array( $p->ID, $this->ids, true ) && '' === $p->post_password && 'publish' === $p->post_status && 'post' === $p->post_type );
	}
};
$posts = array( 1 => (object) array( 'ID' => 1, 'post_status' => 'publish', 'post_type' => 'post', 'post_password' => '', 'post_title' => 'Title', 'post_modified_gmt' => 'now' ) );
$queries = $reads = 0;
$active = false;
$grant = static fn() => $GLOBALS['active'];
$reader = new Public_Article_Search();
check( 'knowledge_denied' === $reader->search( 'test', $grant )->get_error_code() && 0 === $queries );
$active = true;
check( 'keyword_invalid' === $reader->search( ' ', $grant )->get_error_code() && 0 === $queries );
check( array( 'rows' => array(), 'partial' => false ) === $reader->search( 'empty', $grant ) );
check( 'keyword_unavailable' === $reader->search( 'error', $grant )->get_error_code() );
$wpdb->last_error = '';
check( 'knowledge_denied' === $reader->search( 'early', $grant )->get_error_code() && 0 === $reads );
$active = true;
check( 'Anonymous test' === $reader->search( 'test', $grant )['rows'][1]['match'] && 4 === $queries );
check( 'Anonymous test' === $reader->fragment( 1, 'test', $grant ) && 1 === $reads );
$posts[1]->post_password = 'protected';
check( null === $reader->fragment( 1, 'test', $grant ) && ! $reader->search( 'Title', $grant )['rows'] );
$posts[1]->post_password = '';
foreach ( array( 'read_post', 'edit_post' ) as $deny ) {
	check( ! $reader->search( 'Title', $grant )['rows'] && 1 === $reads );
}
$deny = '';
check( array( 'rows' => array(), 'partial' => true ) === $reader->search( 'offline', $grant ) );
foreach ( range( 2, 6 ) as $id ) { $posts[ $id ] = clone $posts[1]; $posts[ $id ]->ID = $id; }
check( 'knowledge_denied' === $reader->search( 'late', $grant )->get_error_code() && 3 === $reads );
$active = true;
$before = $wpdb->checks;
$result = ( new Public_Article_Search() )->search( 'many', $grant );
check( $before + 1 === $wpdb->checks && range( 1, 5 ) === $wpdb->ids );
check( $result['partial'] && 5 === count( $result['rows'] ) && 8 === $reads );
echo "Bounded local search, cache, error and revocation passed.\n";
check( 'keyword_unavailable' === $reader->search( 'malformed', $grant )->get_error_code() );

$posts = array( 1 => $posts[1] );
$retry = true;
check( 'Anonymous error' === ( new Public_Article_Search() )->search( 'error', $grant )['rows'][1]['match'] );
check( array( 'rows' => array(), 'partial' => true ) === ( new Public_Article_Search() )->search( 'Title', $grant ) );

// Simulate the two consecutive Core parse_search hooks on nested and target queries.
function remove_filter( $hook, $callback, $priority ) {
	$callbacks = &$GLOBALS['npcink_abilities_toolkit_unit_filters'][ $hook ];
	unset( $callbacks[ array_search( $callback, $callbacks, true ) ] );
}
class Literal_Query {
	public function query( $args ) {
		check( '-foo' === $args['s'] && false === $args['cache_results'] );
		apply_filters( 'post_search_columns', array(), '-foo', new self() );
		check( '-' === apply_filters( 'wp_query_search_exclusion_prefix', '-' ) );
		apply_filters( 'post_search_columns', array(), '-foo', $this );
		check( '' === apply_filters( 'wp_query_search_exclusion_prefix', '-' ) );
		return $GLOBALS['posts'];
	}
}
class_alias( Literal_Query::class, 'WP_Query' );
$posts[1]->post_password = '';
check( 'Anonymous -foo' === ( new Public_Article_Search() )->search( '-foo', $grant )['rows'][1]['match'] );
check( empty( $GLOBALS['npcink_abilities_toolkit_unit_filters']['post_search_columns'] ) && empty( $GLOBALS['npcink_abilities_toolkit_unit_filters']['wp_query_search_exclusion_prefix'] ) );

check( 'Anonymous C:\Temp' === ( new Public_Article_Search() )->search( 'C:\Temp', $grant )['rows'][1]['match'] );
foreach ( array( 'post_password' => 'locked', 'post_status' => 'private', 'post_type' => 'page', 'post_title' => 'new', 'post_modified_gmt' => 'later' ) as $field => $value ) {
	$wpdb->database = array( 1 => clone $posts[1] );
	$wpdb->database[1]->$field = $value;
	check( array( 'rows' => array(), 'partial' => true ) === ( new Public_Article_Search() )->search( 'title', $grant ) );
}
$wpdb->fail = true;
check( 'keyword_unavailable' === ( new Public_Article_Search() )->search( 'test', $grant )->get_error_code() );
