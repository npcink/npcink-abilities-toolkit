<?php
/** Offline WordPress hook fixture; optionally load the extracted official Adapter abilities. */
use Npcink_Abilities_Toolkit\Admin\Article_Search_Access as Access;
use Npcink_Abilities_Toolkit\Integration\Article_Search_Mcp as Search;
use WP\MCP\Abilities\{DiscoverAbilitiesAbility, ExecuteAbilityAbility};

const WP_CLI = true;
const EXECUTOR = 'mcp-adapter/execute-ability';
function verify( $ok ): void { if ( ! $ok ) throw new RuntimeException( 'Check failed at ' . debug_backtrace()[0]['line'] ); }
function wp_has_ability( $name ) { return isset( $GLOBALS['registry'][ $name ] ); }
function wp_get_abilities() { return $GLOBALS['registry']; }
function wp_get_ability( $name ) { return $GLOBALS['registry'][ $name ] ?? null; }
function wp_register_ability( $name, $args ) { return $GLOBALS['registry'][ $name ] = new WP_Ability( $name, $args ); }
class WP_Ability {
	public function __construct( private string $name, public array $args ) {}
	public function get_name() { return $this->name; }
	public function get_label() { return $this->args['label']; }
	public function get_description() { return $this->args['description']; }
	public function get_meta() { return $this->args['meta'] ?? array(); }
	public function get_input_schema() { return $this->args['input_schema']; }
	public function prepare_input( $args ) { return $args; }
	public function check_permissions( $args ) { return ( $this->args['permission_callback'] )( $args ); }
	public function execute( $args ) {
		if ( true !== $this->check_permissions( $args ) ) return new WP_Error( 'denied', 'Denied' );
		do_action( 'wp_before_execute_ability', $this->name, $args );
		$result = ( $this->args['execute_callback'] )( $args );
		do_action( 'wp_after_execute_ability', $this->name, $args, $result );
		return $result;
	}
}
function get_current_blog_id() { return $GLOBALS['site']; }
function get_current_user_id() { return $GLOBALS['user']; }
function wp_set_current_user( $id ) { $GLOBALS['user'] = $id; }
function wp_cache_supports( $key ) { return 'flush_runtime' === $key; }
function wp_cache_flush_runtime() { return $GLOBALS['flush']; }
function is_user_logged_in() { return get_current_user_id() > 0; }
function is_user_member_of_blog( $id ) { return in_array( $id, array( 2, 3 ), true ); }
function user_can( $id, $cap ) { return 3 !== $id && $GLOBALS['blocked'] !== $cap; }
function current_user_can( $cap ) { return user_can( get_current_user_id(), $cap ); }
function get_posts( $args ) {
	global $wpdb, $queries, $state;
	++$queries;
	if ( 'fail' === $state ) $wpdb->last_error = 'query failed';
	if ( 'revoke' === $state ) $wpdb->id = '0';
	return array();
}
function register_setting( $group, $key, $args ) { $GLOBALS['settings'][ $key ] = $args; }
function settings_fields( $group ) { echo $group; }
function wp_dropdown_users( $args ) { verify( Access::OPTION === $args['name'] ); }
function esc_html_e( $text, $domain ) { echo $text; }
function submit_button( ...$args ) {}
require __DIR__ . '/bootstrap.php';
$wpdb = new class {
	public $id = '2', $last_error = '', $options = 'wp_options', $used = 0;
	public function prepare( $sql, ...$values ) { return array( $sql, $values ); }
	public function get_var( $args ) { verify( Access::OPTION === $args[1][0] ); return $this->id; }
	public function query( $args ) {
		[ $sql, $values ] = $args;
		if ( str_starts_with( $sql, 'INSERT IGNORE' ) ) return 0;
		verify( str_starts_with( $sql, 'UPDATE wp_options' ) && 'npcink_toolbox_public_article_rate' === $values[1] && 10 === $values[2] - $values[0] );
		if ( $this->used >= 10 ) return 0;
		++$this->used;
		return 1;
	}
};
$site = 1;
$user = 2;
$queries = 0;
$blocked = $state = '';
$flush = true;
Npcink_Abilities_Toolkit\Plugin::instance()->boot();
do_action( 'admin_init' );
verify( array( Access::class, 'sanitize' ) === $settings[ Access::OPTION ]['sanitize_callback'] );
$blocked = 'manage_options';
ob_start();
Access::render();
verify( '' === ob_get_clean() );
$blocked = '';
ob_start();
Access::render();
verify( str_contains( ob_get_clean(), Access::OPTION ) );
verify( 2 === Access::sanitize( '2' ) && ! Access::sanitize( '3' ) && ! Access::sanitize( 4 ) && ! Access::sanitize( '2x' ) );
do_action( 'wp_abilities_api_init' );
verify( ! wp_has_ability( Search::NAME ) );
update_option( Access::OPTION, 2 );
do_action( 'wp_abilities_api_init' );
$tool = wp_get_ability( Search::NAME );
verify( $tool && ! $tool->get_meta()['show_in_rest'] );
Search::register();
verify( $tool === wp_get_ability( Search::NAME ) );
$args = array( 'mode' => 'keyword', 'query' => '教程' );
$input = array( 'ability_name' => Search::NAME, 'parameters' => $args );
function call_search( $input ) {
	do_action( 'wp_before_execute_ability', EXECUTOR, $input );
	$result = wp_get_ability( Search::NAME )->execute( $input['parameters'] );
	do_action( 'wp_after_execute_ability', EXECUTOR );
	return $result;
}
verify( is_wp_error( $tool->execute( $args ) ) );
do_action( 'wp_before_execute_ability', EXECUTOR, $input );
do_action( 'wp_after_execute_ability', EXECUTOR );
verify( is_wp_error( $tool->execute( $args ) ) );
do_action( 'wp_before_execute_ability', EXECUTOR, $input );
verify( is_wp_error( $tool->execute( array( 'query' => 'changed' ) + $args ) ) );
foreach ( array( array( 'query' => 'x' ), array( 'mode' => 'semantic' ) + $args, $args + array( 'extra' => true ), array( 'query' => str_repeat( '字', 181 ) ) + $args ) as $bad ) {
	verify( is_wp_error( call_search( array( 'parameters' => $bad ) + $input ) ) );
}
$flush = false;
verify( is_wp_error( call_search( $input ) ) );
$flush = true;
do_action( 'wp_before_execute_ability', EXECUTOR, $input );
++$site;
verify( is_wp_error( $tool->execute( $args ) ) );
--$site;
$user = 3;
verify( is_wp_error( call_search( $input ) ) );
$user = 2;
$blocked = 'edit_others_posts';
verify( is_wp_error( call_search( $input ) ) );
$blocked = '';
verify( ! $queries && ! $wpdb->used );
if ( $root = getenv( 'NPCINK_TEST_MCP_ROOT' ) ) {
	spl_autoload_register( static function ( $class ) use ( $root ) {
		if ( str_starts_with( $class, 'WP\\MCP\\' ) ) require $root . '/includes/' . str_replace( '\\', '/', substr( $class, 7 ) ) . '.php';
	} );
	verify( true === DiscoverAbilitiesAbility::check_permission() && in_array( Search::NAME, array_column( DiscoverAbilitiesAbility::execute()['abilities'], 'name' ), true ) );
	ExecuteAbilityAbility::register();
	$wpdb->id = '0';
	verify( true !== ExecuteAbilityAbility::check_permission( $input ) && ! $queries );
	$wpdb->id = '2';
	$response = wp_get_ability( EXECUTOR )->execute( $input );
	verify( $response['success'] && array() === $response['data']['results'] );
	echo "Adapter discovery and execution passed\n";
}
$state = 'fail';
verify( 'keyword_unavailable' === call_search( $input )->get_error_code() );
$wpdb->last_error = '';
$state = 'revoke';
verify( 'knowledge_denied' === call_search( $input )->get_error_code() );
verify( is_wp_error( call_search( $input ) ) && 2 + (int) (bool) $root === $queries );
$wpdb->id = '2';
$state = '';
for ( $i = $queries; $i < 10; ++$i ) verify( array() === call_search( $input )['results'] );
verify( 'knowledge_limited' === call_search( $input )->get_error_code() && 10 === $queries && 10 === $wpdb->used );
class LegacyToolbox {}
class_alias( LegacyToolbox::class, 'Npcink_Toolbox\\Daily_Article_Access' );
verify( ! Access::independent() && ! Access::allows() );
echo "Standalone article search passed\n";
