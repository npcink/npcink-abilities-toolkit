<?php
/** Offline keyset paging with the real inventory callback and a controlled database. */
use Npcink_Abilities_Toolkit\Packages\Read_Definitions\Media_Inventory_Cursor as Cursor;
use Npcink_Abilities_Toolkit\Packages\Core_Read_Package;

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/bootstrap.php';
function verify_window( $ok ) {
	if ( ! $ok ) { throw new RuntimeException( 'Failed at line ' . debug_backtrace()[0]['line'] ); }
}
class WP_Query {
	public $posts = array();
	public $found_posts = 0;
	public function __construct( $args ) {
		verify_window( array( 33, 39 ) === $args['post__in'] );
		verify_window( false === $args['cache_results'] );
		$GLOBALS['wpdb']->last_error = $GLOBALS['detail_error'];
	}
}
$wpdb = new class {
	public $posts = 'wp_posts', $last_error = '', $rows = array(), $calls = 0;
	public function prepare( $sql, ...$args ) {
		verify_window( str_contains( $sql, 'ID > %d' ) && str_contains( $sql, 'ORDER BY ID ASC LIMIT %d' ) && array( 32, 'attachment', 'inherit', 'image/%', 3 ) === $args );
		return $sql;
	}
	public function get_col( $sql ) { ++$this->calls; return $this->rows; }
};
$caps = &$GLOBALS['npcink_abilities_toolkit_unit_current_user_caps'];
$caps['upload_files'] = false;
$reads = 0;
$reader = static function ( $args ) use ( &$reads ) {
	++$reads;
	verify_window( array( 33, 39 ) === $args['attachment_ids'] );
	return array( 'items' => array( array( 'attachment_id' => 39 ) ) );
};
verify_window( Cursor::read( 32, 2, $reader ) instanceof WP_Error && 0 === $wpdb->calls );
$caps['upload_files'] = true;
$wpdb->last_error = 'failed';
verify_window( Cursor::read( 32, 2, $reader ) instanceof WP_Error );
$wpdb->last_error = '';
$result = Cursor::read( 32, 2, $reader );
verify_window( ! $result['continuation_has_more'] && 32 === $result['continuation_after_id'] && 0 === $reads );
foreach ( array( null, array( 32 ), array( 34, 33 ), array( 33, 33 ), array( '33x' ) ) as $wpdb->rows ) {
	verify_window( Cursor::read( 32, 2, $reader ) instanceof WP_Error );
}
$wpdb->rows = array( '33', 39, '42' );
$before = $wpdb->calls;
$result = Cursor::read( 32, 2, $reader );
verify_window( $result['continuation_has_more'] && 39 === $result['continuation_after_id'] && 1 === $reads && $before + 1 === $wpdb->calls );
verify_window( Cursor::read( 32, 2, static function () use ( &$caps ) { $caps['upload_files'] = false; return array( 'items' => array() ); } ) instanceof WP_Error );
$caps['upload_files'] = true;
foreach ( array( array( array() ), array( array( 'attachment_id' => 999 ) ), array_fill( 0, 2, array( 'attachment_id' => 39 ) ) ) as $bad ) {
	verify_window( Cursor::read( 32, 2, static fn() => array( 'items' => $bad ) ) instanceof WP_Error );
}
$detail_error = 'detail query failed';
$package = ( new ReflectionClass( Core_Read_Package::class ) )->newInstanceWithoutConstructor();
$error = Cursor::read( 32, 2, array( $package, 'get_media_inventory_health' ) );
verify_window( $error instanceof WP_Error && 'npcink_media_window_unavailable' === $error->get_error_code() && 'detail query failed' === $wpdb->last_error );
$wpdb->last_error = $detail_error = '';
$retry = Cursor::read( 32, 2, static fn( $args ) => $package->get_media_inventory_health( $args )['data'] );
verify_window( array() === $retry['items'] && 39 === $retry['continuation_after_id'] );
echo "Media inventory cursor passed.\n";
