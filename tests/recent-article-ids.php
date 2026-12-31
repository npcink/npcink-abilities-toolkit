<?php
/** Bounded recent IDs: local candidates only, no grants or transport. */
use Npcink_Abilities_Toolkit\Packages\Read_Definitions\Public_Article_Search;

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/bootstrap.php';
function check_recent( $ok ) {
	if ( ! $ok ) { throw new RuntimeException( 'Failed at line ' . debug_backtrace()[0]['line'] ); }
}
function get_post_type( $id ) { return get_post( $id )->post_type; }
function is_post_publicly_viewable( $post ) { return true; }
class WP_Query {
	public $posts;
	public static int $calls = 0;
	public function __construct( $args ) {
		++self::$calls;
		check_recent( 150 === $args['posts_per_page'] && 'post' === $args['post_type'] && 'publish' === $args['post_status'] && false === $args['has_password'] && false === $args['cache_results'] );
		$this->posts = $GLOBALS['candidate_ids'];
	}
}
$wpdb = (object) array( 'last_error' => '' );
$caps = &$GLOBALS['npcink_abilities_toolkit_unit_current_user_caps'];
$caps = array( 'edit_posts' => false, 'read_post' => true, 'edit_post' => true );
check_recent( Public_Article_Search::recent_ids( 150 ) instanceof WP_Error );
$caps['edit_posts'] = true;
check_recent( Public_Article_Search::recent_ids( 151 ) instanceof WP_Error && 0 === WP_Query::$calls );
$candidate_ids = array();
$wpdb->last_error = 'failed';
check_recent( 'knowledge_unavailable' === Public_Article_Search::recent_ids( 150 )->get_error_code() );
$wpdb->last_error = '';
check_recent( array() === Public_Article_Search::recent_ids( 150 ) );
foreach ( array( array( 7, 7 ), array( -7 ), array( '7' ), null, range( 1, 151 ) ) as $candidate_ids ) {
	check_recent( Public_Article_Search::recent_ids( 150 ) instanceof WP_Error );
}
$candidate_ids = array( 7 );
$post = (object) array( 'post_type' => 'post', 'post_status' => 'publish', 'post_password' => '0' );
$GLOBALS['npcink_abilities_toolkit_unit_style_posts'] = array( 7 => $post );
check_recent( Public_Article_Search::recent_ids( 150 ) instanceof WP_Error );
$post->post_password = '';
$caps['edit_post'] = false;
check_recent( Public_Article_Search::recent_ids( 150 ) instanceof WP_Error );
$caps['edit_post'] = true;
check_recent( array( 7 ) === Public_Article_Search::recent_ids( 150 ) );
echo "Recent article selection passed.\n";
