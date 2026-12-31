<?php
/** Post/page windows, anonymous projection and delivery-time authority. */
use Npcink_Abilities_Toolkit\Packages\Read_Definitions\Public_Content_Sample;
require __DIR__ . '/bootstrap.php';
function expect_sample( $ok ) {
	if ( ! $ok ) { throw new RuntimeException( 'Sample assertion failed at ' . debug_backtrace()[0]['line'] ); }
}
function get_current_blog_id() { return $GLOBALS['sample_blog'] ?? 1; }
function get_post_type( $id ) { return get_post( $id )->post_type; }
function is_post_publicly_viewable( $post ) { return true; }
function home_url( $path ) { return 'https://example.test' . $path; }
function rest_url( $path ) { return home_url( '/' . $path ); }
function add_query_arg( $args, $url ) { return $url; }
function get_permalink( $id ) { return home_url( '/' . $id ); }
function wp_trim_words( $text, $limit, $more ) { return $text; }
class WP_Query {
	public $posts;
	public function __construct( $args ) {
		++$GLOBALS['queries'];
		expect_sample( array( 'post', 'page' ) === $args['post_type'] && 'publish' === $args['post_status'] && false === $args['has_password'] && false === $args['cache_results'] && 'ids' === $args['fields'] && 'modified' === $args['orderby'] );
		$this->posts = $GLOBALS['ids'];
	}
}
$wpdb = new class {
	public $posts = 'wp_posts', $last_error = '', $record, $checks = 0;
	public function prepare( $sql, ...$ids ) {
		expect_sample( array( 8 ) === $ids && str_contains( $sql, "post_type IN ('post','page') AND post_status = 'publish' AND post_password = ''" ) );
		return $sql;
	}
	public function get_results( $sql ) { ++$this->checks; return $this->record ? array( $this->record ) : array(); }
};
$sample = new Public_Content_Sample();
$queries = 0;
$caps = &$GLOBALS['npcink_abilities_toolkit_unit_current_user_caps'];
$caps = array( 'edit_posts' => true, 'read_post' => true, 'edit_post' => true );
expect_sample( $sample->window( 'DESC', 19 ) instanceof WP_Error && 0 === $queries );
foreach ( array( array( 8, 8 ), array( 0 ), array( '8' ), range( 1, 7 ), null ) as $ids ) {
	expect_sample( 'knowledge_unavailable' === $sample->window( 'ASC', 6 )->get_error_code() );
}
$ids = array();
expect_sample( array() === $sample->window( 'DESC', 18 ) );
$ids = array( 8 );
expect_sample( $ids === $sample->window( 'ASC', 6 ) );
$post = (object) array( 'ID' => 8, 'post_type' => 'page', 'post_status' => 'publish', 'post_password' => '0', 'post_title' => 'Page', 'post_modified_gmt' => 'now', 'post_date_gmt' => 'then', 'post_content' => 'STORED' );
$GLOBALS['npcink_abilities_toolkit_unit_style_posts'] = array( 8 => $post );
expect_sample( 'knowledge_denied' === $sample->item( 8 )->get_error_code() );
$post->post_password = '';
expect_sample( 'knowledge_unavailable' === $sample->item( 8 )->get_error_code() );
$GLOBALS['npcink_abilities_toolkit_unit_http_responses'][ rest_url( 'wp/v2/pages/8' ) ] = array( 'body' => '{"id":8,"content":{"protected":false,"rendered":"<p>Public</p>"}}' );
$row = $sample->item( 8 );
expect_sample( 'Public' === $row['content_excerpt'] && ! str_contains( json_encode( $row ), 'STORED' ) );
$GLOBALS['npcink_abilities_toolkit_unit_http_responses'][ rest_url( 'wp/v2/pages/8' ) ]['body'] = json_encode( array( 'id' => 8, 'content' => array( 'protected' => false, 'rendered' => str_repeat( '文', 50000 ) . 'TAIL' ) ) );
$long = ( new Public_Content_Sample() )->item( 8 );
expect_sample( str_repeat( '文', 320 ) === $long['excerpt'] && str_repeat( '文', 540 ) === $long['content_excerpt'] );
$wpdb->record = clone $post;
expect_sample( true === $sample->verify() );

$sample_blog = 2;
expect_sample( 'knowledge_denied' === $sample->verify()->get_error_code() && 1 === $wpdb->checks );
$sample_blog = 1;
$wpdb->record->post_type = 'post';
expect_sample( 'knowledge_denied' === $sample->verify()->get_error_code() );
$wpdb->record = null;
expect_sample( 'knowledge_denied' === $sample->verify()->get_error_code() );
$wpdb->last_error = 'failed';
expect_sample( 'knowledge_unavailable' === $sample->verify()->get_error_code() );
$caps['edit_post'] = false;
expect_sample( 'knowledge_denied' === $sample->verify()->get_error_code() && 4 === $wpdb->checks );
echo "Public content sample passed.\n";

// Local-only inventory shares visibility and database checks, not excerpt budgets.
class WP_Post extends stdClass {}
function wp_count_posts( $type ) { return $GLOBALS['inventory_counts'] ?? (object) array( 'publish' => 9, 'private' => 2 ); }
function inventory_denied( $operation ) {
	try { $operation(); } catch ( RuntimeException|InvalidArgumentException $e ) { return true; }
	return false;
}
$caps['edit_post'] = true;
$caps['manage_options'] = true;
$wpdb->last_error = '';
$page = new WP_Post();
foreach ( $post as $key => $value ) { $page->$key = $value; }
$GLOBALS['npcink_abilities_toolkit_unit_style_posts'] = array( 8 => $page );
$inventory = new Npcink_Abilities_Toolkit\Packages\Read_Definitions\Public_Post_Inventory();
expect_sample( 2 === $inventory->counts()['page']['private'] );
foreach ( array( false, new WP_Error( 'failed', 'Failed' ), (object) array( 'draft' => null ), (object) array( 'private' => 'unknown' ), (object) array( 'future' => -1 ) ) as $inventory_counts ) {
	expect_sample( inventory_denied( fn() => $inventory->counts() ) );
}
$inventory_counts = (object) array( 'publish' => '0' );
expect_sample( 0 === $inventory->counts()['post']['publish'] );
unset( $inventory_counts );
expect_sample( array() === $inventory->selected( array() ) );
expect_sample( inventory_denied( fn() => $inventory->selected( range( 1, 121 ) ) ) );
$page->post_date = '2020-02-01';
$page->post_password = '0';
expect_sample( '' === $inventory->publication_year( 8 ) );
expect_sample( array() === $inventory->oldest_modified( 50 ) );
$page->post_password = '';
expect_sample( array( 8 ) === $inventory->date_ids() );
expect_sample( array( $page ) === $inventory->selected( array( 8 ) ) );
expect_sample( '2020' === $inventory->publication_year( 8 ) );
$wpdb->record = clone $page;
$inventory->verify();
$wpdb->record->post_date = '2025-01-01';
expect_sample( inventory_denied( fn() => $inventory->verify() ) );
$page->post_date = $wpdb->record->post_date;
expect_sample( inventory_denied( fn() => $inventory->oldest_modified( 50 ) ) );
expect_sample( inventory_denied( fn() => $inventory->publication_year( 8 ) ) );
expect_sample( inventory_denied( fn() => $inventory->verify() ) );
$wpdb->record = null;
expect_sample( inventory_denied( fn() => $inventory->verify() ) );
$wpdb->last_error = 'failed';
expect_sample( inventory_denied( fn() => $inventory->date_ids() ) );
$wpdb->last_error = '';
$sample_blog = 2;
expect_sample( inventory_denied( fn() => $inventory->verify() ) );
$sample_blog = 1;
$caps['manage_options'] = false;
expect_sample( inventory_denied( fn() => $inventory->counts() ) );
echo "Local inventory passed.\n";
