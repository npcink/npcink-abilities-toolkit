<?php
/** Offline behavior tests. Optional WORKSPACE_FIXTURES points to extracted wordpress/ and ai/ archives. */
use Npcink_Abilities_Toolkit\Integration\Workspace_Readonly;
use WordPress\AI\Experiments\AI_Workspace\{Tool_Selector, Proposal_Store};
use WordPress\AiClient\Tools\DTO\FunctionCall;

define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'ABSPATH', __DIR__ );
require_once dirname( __DIR__ ) . '/includes/Packages/Read_Definitions/Public_Static_Text.php';
require dirname( __DIR__ ) . '/includes/Packages/Read_Definitions/Smart_Ask_Projection.php';
require dirname( __DIR__ ) . '/includes/Integration/Workspace_Readonly.php';
function shortcode_exists( $name ) { return '42' === $name; }
function verify_read( $ok, $label ) { if ( ! $ok ) throw new RuntimeException( $label ); }
function add_action( $hook, $callback ) { $GLOBALS['hooks'][ $hook ] = $callback; }
function add_filter( $hook, $callback ) { add_action( $hook, $callback ); }
function apply_filters( $hook, $value ) { return isset( $GLOBALS['hooks'][ $hook ] ) ? $GLOBALS['hooks'][ $hook ]( $value ) : $value; }
function do_action( $hook, ...$args ) { if ( 'wp_ability_invoked' === $hook ) $GLOBALS['invocations'][] = $args[1]; }
function wp_has_ability( $name ) {
	static $initialized = false;
	if ( ! $initialized ) {
		$initialized = true;
		$GLOBALS['hooks']['wp_abilities_api_init']();
	}
	return isset( $GLOBALS['registry'][ $name ] );
}
function wp_get_ability( $name ) { return $GLOBALS['registry'][ $name ]; }
function wp_register_ability( $name, $args ) { return $GLOBALS['registry'][ $name ] = new WP_Ability( $name, $args ); }
function current_user_can( $cap ) { return $cap !== ( $GLOBALS['denied'] ?? '' ); }
function wp_get_environment_type() { return $GLOBALS['env'] ?? 'local'; }
function get_current_blog_id() { return $GLOBALS['blog'] ?? 1; }
function get_current_user_id() { return $GLOBALS['user'] ?? 9; }
function get_post( $id ) { return $GLOBALS['posts'][ $id ] ?? null; }
function get_post_type( $id ) { return get_post( $id )->post_type; }
function is_post_publicly_viewable( $post ) { return true; }
require dirname( __DIR__ ) . '/includes/Integration/Workspace_Public_Read_Policy.php';
#[AllowDynamicProperties]
class WP_Post {}
class WP_Block_Type_Registry {
	static function get_instance() { return new self(); }
	function get_registered( $name ) {
		if ( 'core/heading' !== $name ) return null;
		return new class {
			public $render_callback = 'block_core_heading_render';
			public function is_dynamic() { return true; }
		};
	}
}
if ( $parser = getenv( 'WORKSPACE_PARSER' ) ) {
	foreach ( array( 'html-api/class-wp-html-span', 'class-wp-block-processor', 'class-wp-block-parser' ) as $file ) require "$parser/$file.php";
}
function parse_blocks( $s ) {
	if ( class_exists( 'WP_Block_Parser' ) ) return ( new WP_Block_Parser() )->parse( $s );
	return array_map( static fn( $part ) => array( 'blockName' => 'fallback' === $part ? 'core/query' : null, 'innerContent' => array( $part ) ), preg_split( '/<!--.*?-->/', $s ) );
}
function get_permalink( $post ) { return 'https://example.test/?p=' . $post->ID; }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function get_taxonomy( $name ) { return (object) array( 'public' => true, 'cap' => (object) array( 'manage_terms' => 'term_permission' ) ); }
function sanitize_text_field( $s ) { return trim( strip_tags( $s ) ); }
function wp_html_excerpt( $s, $length ) { return substr( $s, 0, $length ); }
function rest_validate_value_from_schema( $v, $s, $key ) {
	return ( ! isset( $s['enum'] ) || in_array( $v, $s['enum'], true ) ) && ( ! is_int( $v ) || ( $v >= $s['minimum'] && $v <= $s['maximum'] ) );
}
function rest_sanitize_value_from_schema( $v ) { return $v; }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function wp_parse_args( $args, $defaults ) { return $args + $defaults; }
function is_user_logged_in() { return true; }
function get_option( $name, $default ) { return $default; }
function wp_prepare_json_value_for_client( $v ) { return $v; }
function __( $s ) { return $s; }
function esc_html( $s ) { return $s; }
$fixtures = getenv( 'WORKSPACE_FIXTURES' );
if ( $fixtures ) {
	$wp = $fixtures . '/wordpress/wp-includes';
	foreach ( array( 'class-wp-error', 'class-wp-filter-sentinel', 'abilities-api/class-wp-ability', 'ai-client/class-wp-ai-client-ability-function-resolver' ) as $file ) require "$wp/$file.php";
	spl_autoload_register( static function ( $class ) use ( $wp ) {
		if ( str_starts_with( $class, 'WordPress\\AiClient\\' ) ) require "$wp/php-ai-client/src/" . str_replace( '\\', '/', substr( $class, strlen( 'WordPress\\AiClient\\' ) ) ) . '.php';
	} );
	require "$fixtures/ai/includes/Abilities/AI_Workspace/Ask_User.php";
	foreach ( array( 'Tool_Policy', 'Proposal_Store', 'Tool_Selector' ) as $file ) require "$fixtures/ai/includes/Experiments/AI_Workspace/$file.php";
} else {
	class WP_Error {}
	class WP_Ability {
		public function __construct( private string $name, private array $args ) {}
		public function get_name() { return $this->name; }
		public function get_meta_item( $k ) { return $this->args['meta'][ $k ]; }
		public function prepare_input( $v ) { return $v ?? $this->args['input_schema']['default'] ?? null; }
		public function validate_input( $v ) { return is_array( $v ); }
		public function check_permissions( $v ) { return ( $this->args['permission_callback'] )( $v ); }
		public function execute( $v ) {
			$v = $this->prepare_input( $v );
			return $this->validate_input( $v ) && $this->check_permissions( $v ) ? ( $this->args['execute_callback'] )( $v ) : new WP_Error();
		}
	}
}
$pilot = new Workspace_Readonly();
$pilot->boot();
verify_read( empty( $hooks ), 'off by default' );
define( 'NPCINK_WORKSPACE_READONLY_PILOT', true );
foreach ( array( 'production', 'staging' ) as $env ) {
	$pilot->boot();
	verify_read( empty( $hooks ), 'no live or staging access' );
}
$env = 'development';
$pilot->boot();
verify_read( null === apply_filters( 'npcink_workspace_public_read_policy', null ), 'second opt-in required' );
define( 'NPCINK_WORKSPACE_PUBLIC_READS', true );
verify_read( is_object( apply_filters( 'npcink_workspace_public_read_policy', null ) ), 'development public read opt-in' );
$env = 'local';
verify_read( Workspace_Readonly::enabled(), 'local probe preserved' );
$env = 'development';
$policy = apply_filters( 'npcink_workspace_public_read_policy', null );
verify_read( is_object( $policy ) && $policy === apply_filters( 'npcink_workspace_public_read_policy', null ), 'shared policy object' );
verify_read( $policy->allows( 'ai/search-content', array( 'post_type' => array( 'post', 'page' ), 'per_page' => 5 ) ), 'search bounds' );
$bounded = array( 'post_type' => array( 'post' ), 'page' => 100, 'search' => str_repeat( 'a', 512 ) );
verify_read( $policy->allows( 'ai/search-content', $bounded ), 'allow bounded search' );
verify_read( ! $policy->allows( 'ai/search-content', array( 'page' => 101 ) + $bounded ), 'reject deep offset' );
verify_read( ! $policy->allows( 'ai/search-content', array( 'search' => str_repeat( 'a', 513 ) ) + $bounded ), 'reject oversized search' );
foreach ( array( array(), array( 'post_type' => array( 'post', 'attachment' ) ), array( 'post_type' => array( 'post' ), 'status' => array( 'draft' ) ), array( 'post_type' => array( 'post' ), 'per_page' => 21 ), array( 'post_type' => array( 'post' ), 'excerpt' => true ) ) as $bad_policy_args ) { verify_read( ! $policy->allows( 'ai/search-content', $bad_policy_args ), 'reject search bounds' ); }
verify_read( ! $policy->allows( 'ai/read-content-bodies', array( 'ids' => array( 1 ) ) ), 'body requires current search' );
$posts[1] = new WP_Post();
foreach ( array( 'ID' => 1, 'post_type' => 'post', 'post_status' => 'publish', 'post_password' => '', 'post_title' => 'Public', 'post_date' => '2026-01-01 12:00:00', 'post_modified' => '2026-02-01 12:00:00' ) as $field => $value ) $posts[1]->$field = $value;
$posts[1]->post_content = '<p>Hello <strong>public</strong></p><!-- wp:query -->fallback<!-- /wp:query --><!-- wp:paragraph -->Keep<!-- /wp:paragraph -->';
$posts[2] = clone $posts[1];
$posts[2]->ID = 2;
$posts[2]->post_password = 'protected';
$posts[3] = clone $posts[1];
$posts[3]->ID = 3;
$posts[3]->post_status = 'draft';
$posts[4] = clone $posts[1];
$posts[4]->ID = 4;
$posts[4]->post_status = 'private';

$posts[1]->post_author = 99;
$calls = array();
$search_projection = $policy->project( 'ai/search-content', array( 'results' => array( array( 'id' => 1, 'title' => 'untrusted', 'excerpt' => 'do not use' ), array( 'id' => 2, 'title' => 'hidden' ), array( 'id' => 3, 'title' => 'draft' ) ) ) );
verify_read( array( array( 'id' => 1, 'title' => 'Public', 'link' => 'https://example.test/?p=1' ) ) === $search_projection['results'], 'public search projection' );
verify_read( $policy->allows( 'ai/read-content-bodies', array( 'ids' => array( 1 ) ) ), 'searched body id' );
// The Core JS validator supplies raw=false; the PHP path omits the same field.
$client_input = array( 'raw' => false, 'ids' => array( 1 ) );
verify_read( $policy->allows( 'ai/read-content-bodies', $client_input ), 'literal client default' );
foreach ( array( true, 0, 1, 'false', '', null, array() ) as $bad_raw ) {
	verify_read( ! $policy->allows( 'ai/read-content-bodies', array( 'ids' => array( 1 ), 'raw' => $bad_raw ) ), 'no coercion or raw access' );
}
verify_read( ! $policy->allows( 'ai/read-content-bodies', $client_input + array( 'extra' => false ) ), 'do not strip arbitrary defaults' );
verify_read( ! $policy->allows( 'ai/read-content-bodies', array( 'ids' => array( 2 ), 'raw' => false ) ), 'client defaults never grant unseen ids' );
verify_read( ! $policy->allows( 'ai/search-content', array( 'post_type' => array( 'post' ), 'raw' => false ) ), 'not a search field' );
function home_url( $path ) { return 'https://example.test' . $path; }
function rest_url( $path ) { return home_url( '/' . $path ); }
function add_query_arg( $args, $url ) { return $url; }
function wp_safe_remote_get( $url, $opts ) {
	verify_read( empty( $opts['cookies'] ) && 0 === $opts['redirection'], 'no credentials or redirect' );
	if ( ! empty( $GLOBALS['revoke'] ) ) $GLOBALS['denied'] = 'read_post';
	return $GLOBALS['code'];
}
function wp_remote_retrieve_response_code( $r ) { return $r; }
function wp_remote_retrieve_body( $r ) { return json_encode( array( 'id' => 1, 'content' => array( 'protected' => false, 'rendered' => '<p>Visitor only</p>' ) ) ); }
$code = 200;
$project = fn() => $policy->project( 'ai/read-content-bodies', array( 'posts' => array( array( 'id' => 1, 'content' => 'untrusted' ) ) ) );
verify_read( 'Visitor only' === $project()['posts'][0]['content'], 'development uses anonymous text only' );
$code = 503;
verify_read( null === $project(), 'no stored fallback' );
$code = 200;
$revoke = true;
verify_read( null === $project() && ! $policy->allows( 'ai/read-content-bodies', array( 'ids' => array( 1 ) ) ), 'read revoked during projection' );
verify_read( ! $policy->allows( 'ai/read-content-bodies', $client_input ), 'default cannot bypass revocation' );
$revoke = false;
$denied = '';
$env = 'local';
$body_projection = $policy->project( 'ai/read-content-bodies', array( 'posts' => array( array( 'id' => 1, 'content' => 'untrusted', 'truncated' => false ), array( 'id' => 2, 'content' => 'hidden', 'truncated' => false ) ) ) );
verify_read( 1 === count( $body_projection['posts'] ) && 'Hello public Keep' === $body_projection['posts'][0]['content'], 'static body projection' );
$body = 'ai/read-content-bodies';
$one = array( 'ids' => array( 1 ) );
foreach ( array( array(), array( 1, 1 ), array( '1' ), array( 2 ), array( 1, 2, 3 ) ) as $ids ) verify_read( ! $policy->allows( $body, array( 'ids' => $ids ) ), 'deny invalid ids' );
verify_read( ! $policy->allows( $body, $one + array( 'raw' => true ) ), 'no raw' );
$native = array( 'posts' => array( array( 'id' => 1 ) ) );
$posts[1]->post_content = '甲 [1, 2] <!-- wp:shortcode -->[b2_insert_post id=&quot;https://example.org/42%22]<!-- /wp:shortcode --> 乙';
$card = $policy->project( $body, $native )['posts'][0];
verify_read( '甲 [1, 2] 乙' === $card['content'] && $card['truncated'], 'Keep prose, omit card and mark partial' );
foreach ( array( '<p>[b2_insert_post id=2]</p>', '[42]', '甲 [content_hide]secret[/content_hide]', '[b2_insert_post id=2]secret[/b2_insert_post]', '[zrz_insert_post id=2]', '[unknown]secret[/unknown]', '<script>secret</script>', '<style>secret</style>', '<div hidden>secret</div>', '&#91;hidden&#93;secret', '<!--[if IE]>secret<![endif]-->' ) as $unsafe ) {
	$posts[1]->post_content = $unsafe;
	verify_read( array() === $policy->project( $body, $native )['posts'], 'unsafe markup omitted' );
}
verify_read( $body_projection['posts'][0]['truncated'], 'omitted dynamic block marks partial text' );
foreach ( array( '<a hidden href="/">secret</a>', '<a href="/" class="private">secret</a>', '<a onclick="x">secret</a>' ) as $unsafe ) {
	$posts[1]->post_content = $unsafe;
	verify_read( array() === $policy->project( $body, $native )['posts'], 'reject unsafe links' );
}
$posts[1]->post_content = '<p>见<a href="/private" rel="nofollow">首页</a></p><!--nextpage-->第二页';
$linked = $policy->project( $body, $native )['posts'][0];
verify_read( '见首页 第二页' === $linked['content'] && ! $linked['truncated'], 'visible anchor label and public page text only' );
if ( class_exists( 'WP_Block_Parser' ) ) {
	$posts[1]->post_content = '<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">标题</h3><!-- /wp:heading --><!-- wp:heading {"className":"private"} --><h2>SECRET</h2><!-- /wp:heading -->';
	$heading = $policy->project( $body, $native )['posts'][0];
	verify_read( '标题' === $heading['content'] && $heading['truncated'], 'retain plain heading but not custom attributes' );
}
$posts[1]->post_content = "<a>甲</a><a href = '/secret' title='hidden metadata'>乙</a>";
verify_read( '甲乙' === $policy->project( $body, $native )['posts'][0]['content'], 'plain and single-quoted anchor labels' );
$posts[1]->post_content = str_repeat( '好', 17000 ) . '尾部';
$long = $policy->project( $body, $native )['posts'][0];
verify_read( ! $long['truncated'] && $posts[1]->post_content === $long['content'], 'Long body keeps the last fact' );
$batch = array();
foreach ( range( 51, 71 ) as $id ) {
	$posts[ $id ] = clone $posts[1];
	$posts[ $id ]->ID = $id;
	$batch[] = array( 'id' => $id );
}
verify_read( $policy->allows( 'ai/search-content', array( 'post_type' => array( 'post' ), 'per_page' => 20 ) ), 'Explicit twenty allowed' );
verify_read( 20 === count( $policy->project( 'ai/search-content', array( 'results' => $batch ) )['results'] ), 'Twenty search hits, not twenty bodies' );
verify_read( $policy->allows( $body, array( 'ids' => array( 70 ) ) ) && ! $policy->allows( $body, array( 'ids' => array( 71 ) ) ), 'Authorize only returned hits' );
verify_read( $policy->allows( $body, array( 'ids' => range( 51, 55 ) ) ), 'Five public search hits allowed' );
verify_read( ! $policy->allows( $body, array( 'ids' => range( 51, 56 ) ) ), 'Six known IDs rejected' );
verify_read( ! $policy->allows( $body, array( 'ids' => array( 51, 52, 53, 54, 52 ) ) ), 'Reject nonadjacent duplicates' );
verify_read( range( 51, 55 ) === array_column( $policy->project( $body, array( 'posts' => $batch ) )['posts'], 'id' ), 'Projection also bounds result count' );
foreach ( range( 51, 71 ) as $id ) unset( $posts[ $id ] );
$posts[1]->post_content = 'PRIVATE';
$posts[1]->post_password = '0';
verify_read( ! $policy->allows( $body, $one ) && array( 'posts' => array() ) === $policy->project( $body, $native ), 'recheck protection' );
$posts[1]->post_password = '';
foreach ( array( 'user', 'blog' ) as $scope ) {
	$GLOBALS[ $scope ] = 22;
	verify_read( ! $policy->allows( $body, $one ), 'scope isolation' );
	unset( $GLOBALS[ $scope ] );
	$policy->project( 'ai/search-content', $search_projection );
}
apply_filters( 'wpai_workspace_tool_candidates', null );
verify_read( ! $policy->allows( $body, $one ), 'no reference after selector' );
$denied = 'manage_options';
verify_read( null === apply_filters( 'npcink_workspace_public_read_policy', null ) && null === $policy->project( $body, $native ), 'deny retained policy' );
$denied = '';
foreach ( array( 'list-posts', 'get-article-publish-preflight-context', 'list-taxonomy-terms' ) as $source ) {
	wp_register_ability( 'npcink-abilities-toolkit/' . $source, array(
		'label' => $source, 'description' => $source, 'category' => 'data', 'input_schema' => array( 'type' => 'object' ),
		'meta' => array( 'annotations' => array( 'readonly' => true, 'destructive' => false ) ),
		'permission_callback' => static function ( $input ) { $GLOBALS['checked'] = $input; return current_user_can( 'source' ); },
		'execute_callback' => static function ( $input ) use ( $source ) {
			$GLOBALS['calls'][] = $input;
			if ( 'list-posts' === $source ) return array( 'items' => array( array( 'id' => 1, 'title' => 'PRIVATE', 'body' => 'PRIVATE', 'author' => 99 ), array( 'id' => 2 ), array( 'id' => 3 ), array( 'id' => 4 ) ), 'total' => 4 );
			if ( 'list-taxonomy-terms' === $source ) return array( 'items' => array( array( 'id' => 8, 'name' => 'Garden', 'count' => 3, 'description' => 'PRIVATE', 'user_email' => 'PRIVATE' ) ), 'total' => 1 );
			if ( isset( $GLOBALS['during_check'] ) ) ( $GLOBALS['during_check'] )();
			$rows = array_map( static fn( $k ) => array( 'key' => $k, 'status' => 'pass', 'message' => 'PRIVATE' ), array( 'excerpt', 'featured_media', 'categories', 'title', 'content', 'author' ) );
			return array( 'success' => true, 'data' => array( 'publishing_checklist' => array( 'post_id' => 1, 'checks' => $rows ) ) );
		},
	) );
}
$names = array( 'npcink-workspace/list-posts', 'npcink-workspace/check-post', 'npcink-workspace/list-terms' );
$hook = 'wpai_workspace_tool_candidates';
if ( $fixtures ) {
	$selector = new Tool_Selector( null, new Proposal_Store( array() ) );
	verify_read( $names === $selector->get_tool_names( 'site' ) && ! $selector->get_tool_names( 'general' ), 'official selector' );
}
$existing = array( 'other/tool' => 'read' );
verify_read( $existing + array_fill_keys( $names, 'manage_options' ) === apply_filters( $hook, $existing ), 'additive discovery' );
[ $list, $check, $terms ] = array_map( 'wp_get_ability', $names );
function preflight_read( $tool, $args ) {
	$v = $tool->prepare_input( $args );
	return ! is_wp_error( $v ) && true === $tool->validate_input( $v ) && true === $tool->check_permissions( $v );
}
foreach ( array( array( 'status' => 'draft' ), array( 'post_type' => 'page' ), array( 'orderby' => 'title' ), array( 'per_page' => 11 ), array( 'date_after' => '2026-02-30' ), array( 'date_after' => '2026-02-01', 'date_before' => '2026-01-01' ) ) as $bad ) verify_read( ! preflight_read( $list, $bad ), 'reject unsafe filters' );
verify_read( ! preflight_read( $check, array( 'reference' => 'post_1' ) ) && ! preflight_read( $check, array( 'post_id' => 1 ) ), 'no guessed references' );
verify_read( preflight_read( $list, null ) && ! $calls, 'preflight never executes' );
$before = $checked;
if ( $fixtures ) {
	$resolver = new WP_AI_Client_Ability_Function_Resolver( ...$names );
	$page = $resolver->execute_ability( new FunctionCall( 'test', $resolver::ability_name_to_function_name( $names[0] ), array() ) )->getResponse();
	verify_read( null === $invocations[0], 'Core passed null' );
} else {
	$page = $list->execute( null );
}
verify_read( $before === $calls[0] && $before['public_titles_only'] && 'post' === $before['post_type'] && 5 === $before['per_page'], 'same default input' );
verify_read( 1 === count( $page['items'] ) && array( 'reference', 'title', 'published', 'modified' ) === array_keys( $page['items'][0] ), 'public fields only' );
$ref = array( 'reference' => $page['items'][0]['reference'] );
verify_read( preflight_read( $check, $ref ) && array( 'post_id' => 1 ) === $checked, 'check permission on resolved object' );
verify_read( array(
	'excerpt' => array( 'present' => true ),
	'featured_media' => array( 'assigned' => true ),
	'categories' => array( 'assigned' => true ),
) === $check->execute( $ref ), 'only presence flags, no content or user details' );
foreach ( array( array( 'post_status', 'private' ), array( 'post_status', 'draft' ), array( 'post_password', '0' ) ) as [ $field, $value ] ) {
	$original = $posts[1]->$field;
	$before_calls = count( $calls );
	$posts[1]->$field = $value;
	verify_read( ! preflight_read( $check, $ref ) && is_wp_error( $check->execute( $ref ) ) && count( $calls ) === $before_calls, 'deny stale reference before source: ' . $value );
	$posts[1]->$field = $original;
	$during_check = static function () use ( $field, $value ) { $GLOBALS['posts'][1]->$field = $value; };
	verify_read( is_wp_error( $check->execute( $ref ) ) && count( $calls ) === $before_calls + 1, 'deny visibility change during source: ' . $value );
	unset( $during_check );
	$posts[1]->$field = $original;
}
verify_read( 'Public' === $page['items'][0]['title'] && ! str_contains( json_encode( $page ), 'PRIVATE' ), 'use public post title only' );
verify_read( ! array_key_exists( 'total', $page ) && ! array_key_exists( 'truncated', $page ), 'filtered rows cannot leak through counts' );
$filter = array( 'date_after' => '2026-01-01', 'date_before' => '2026-01-31', 'orderby' => 'modified' );
verify_read( preflight_read( $list, $filter ), 'date filter' );
$before = $checked;
$list->execute( $filter );
verify_read( $before === end( $calls ) && $filter === array_intersect_key( $before, $filter ), 'same filtered input' );
$tax = array( 'taxonomy' => 'category' );
foreach ( array( 'manage_options', 'manage_categories', 'term_permission', 'source' ) as $denied ) verify_read( ! preflight_read( $terms, $tax ), 'deny ' . $denied );
verify_read( ! preflight_read( $list, array() ) && ! preflight_read( $check, $ref ), 'source denied' );
$denied = '';
verify_read( ! preflight_read( $terms, array( 'taxonomy' => 'private' ) ) && array( 'name' => 'Garden', 'count' => 3 ) === $terms->execute( $tax )['items'][0], 'terms only' );
apply_filters( $hook, array() );
verify_read( ! preflight_read( $check, $ref ), 'fresh selector, no previous handle' );
echo "Workspace pilot behavior OK\n";
