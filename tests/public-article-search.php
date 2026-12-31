<?php
/** Query and visibility tests; the anonymous transport is covered in smart-ask.php. */
namespace Npcink_Abilities_Toolkit\Packages\Read_Definitions;

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/bootstrap.php';

final class Smart_Ask_Projection {
	public static function public_match( $id, $query ) {
		++$GLOBALS['reads'];
		if ( 'late' === $query ) { $GLOBALS['active'] = false; }
		return 'offline' === $query ? null : 'Anonymous ' . $query;
	}
}
function check( $ok ) {
	if ( ! $ok ) { throw new \RuntimeException( 'Failed at line ' . debug_backtrace()[0]['line'] ); }
}
function get_posts( $args ) {
	++$GLOBALS['queries'];
	check( $args['sentence'] && 'post' === $args['post_type'] && 'publish' === $args['post_status'] && false === $args['has_password'] && 6 === $args['numberposts'] );
	if ( 'error' === $args['s'] ) { $GLOBALS['wpdb']->last_error = 'failed'; return array(); }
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

$wpdb = (object) array( 'last_error' => '' );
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
$result = ( new Public_Article_Search() )->search( 'many', $grant );
check( $result['partial'] && 5 === count( $result['rows'] ) && 8 === $reads );
echo "Bounded local search, cache, error and revocation passed.\n";
check( 'keyword_unavailable' === $reader->search( 'malformed', $grant )->get_error_code() );
