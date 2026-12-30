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
function apply_filters( $hook, $value, ...$args ) { return isset( $GLOBALS['hooks'][ $hook ] ) ? $GLOBALS['hooks'][ $hook ]( $value, ...$args ) : $value; }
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
	class Legacy_Ability {
		public function __construct( private string $name, protected array $args ) {}
		public function get_name() { return $this->name; }
		public function get_output_schema() { return $this->args['output_schema']; }
		public function get_input_schema() { return $this->args['input_schema']; }
		public function get_description() { return $this->args['description']; }
		public function get_meta_item( $k ) { return $this->args['meta'][ $k ]; }
		public function validate_input( $v ) { return is_array( $v ); }
		public function check_permissions( $v ) { return ( $this->args['permission_callback'] )( $v ); }
		public function execute( $v ) {
			return $this->validate_input( $v ) && $this->check_permissions( $v ) ? ( $this->args['execute_callback'] )( $v ) : new WP_Error();
		}
	}
	class WP_Ability extends Legacy_Ability {
		public function prepare_input( $v ) { return $v ?? $this->args['input_schema']['default'] ?? null; }
		public function execute( $v ) { return parent::execute( $this->prepare_input( $v ) ); }
	}
}
$owned_lists = array();
$pilot = new Workspace_Readonly( static function ( $name, $object ) use ( &$owned_lists ) {
	return ( $owned_lists[ $name ] ?? null ) === $object;
} );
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
	if ( isset( $GLOBALS['visitor_pages'] ) ) {
		$GLOBALS['visitor_calls'][] = $url;
		if ( ! empty( $GLOBALS['withdraw_about'] ) && str_ends_with( $url, '/posts/1' ) ) $GLOBALS['posts'][5]->post_status = 'private';
		return $GLOBALS['visitor_pages'][ $url ];
	}
	return $GLOBALS['code'];
}
function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) ? 200 : $r; }
function wp_remote_retrieve_body( $r ) { return json_encode( is_array( $r ) ? $r : array( 'id' => 1, 'content' => array( 'protected' => false, 'rendered' => '<p>Visitor only</p>' ) ) ); }
$code = 200;
$project = fn() => $policy->project( 'ai/read-content-bodies', array( 'posts' => array( array( 'id' => 1, 'content' => 'untrusted' ) ) ) );
verify_read( 'Visitor only' === $project()['posts'][0]['content'], 'development uses anonymous text only' );
// A public About page and an unrelated recent post must remain separate evidence.
$posts[5] = clone $posts[1];
$posts[5]->ID = 5;
$posts[5]->post_type = 'page';
$posts[5]->post_title = 'About';
$pair = array( array( 'id' => 5 ), array( 'id' => 1 ) );
$policy->project( 'ai/search-content', array( 'results' => $pair ) );
verify_read( $policy->allows( 'ai/read-content-bodies', array( 'ids' => array( 5, 1 ), 'raw' => false ) ), 'Both current search hits may be read together' );
$visitor_pages = array(
	rest_url( 'wp/v2/pages/5' ) => array( 'id' => 5, 'content' => array( 'protected' => false, 'rendered' => '<p>We digitize local library archives.</p>' ) ),
	rest_url( 'wp/v2/posts/1' ) => array( 'id' => 1, 'content' => array( 'protected' => false, 'rendered' => '<p>Office hours changed.</p>' ) ),
);
$visitor_calls = array();
$read_pair = fn() => $policy->project( 'ai/read-content-bodies', array( 'posts' => $pair ) );
$projected = $read_pair();
verify_read( array( 5 => 'We digitize local library archives.', 1 => 'Office hours changed.' ) === array_column( $projected['posts'], 'content', 'id' ), 'Only anonymous text, bound to the right site page and article' );
$withdraw_about = true;
verify_read( null === $read_pair(), 'Withdrawal of the earlier page during the second read invalidates the batch' );
verify_read( array_merge( array_keys( $visitor_pages ), array_keys( $visitor_pages ) ) === $visitor_calls, 'One anonymous request per object per batch, including withdrawal' );
unset( $visitor_pages, $visitor_calls, $withdraw_about, $posts[5] );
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
			if ( isset( $GLOBALS['during_read'] ) ) ( $GLOBALS['during_read'] )();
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
foreach ( array(
	array( $terms, $tax, 'term_permission' ),
	array( $list, $filter, 'manage_options' ),
	array( $terms, $tax, 'source' ),
) as [ $tool, $input, $cap ] ) {
	$before_calls = count( $calls );
	$during_read = static function () use ( $cap ) { $GLOBALS['denied'] = $cap; };
	verify_read( is_wp_error( $tool->execute( $input ) ) && count( $calls ) === $before_calls + 1, 'deny revocation during read without retry: ' . $cap );
	unset( $during_read, $denied );
}
$during_read = static function () use ( $hook ) { apply_filters( $hook, array() ); };
verify_read( is_wp_error( $list->execute( $filter ) ), 'No list from a superseded turn' );
unset( $during_read );
$policy_spec = \Npcink_Abilities_Toolkit\Packages\Read_Definitions\Smart_Ask_Projection::policy( 'npcink-abilities-toolkit/list-taxonomy-terms' );
verify_read( $policy_spec['description'] === $terms->get_description() && str_contains( $terms->get_description(), 'date-filtered' ), 'Same count scope in both tool descriptions' );
verify_read( 'Garden' === $terms->execute( $tax )['items'][0]['name'], 'Fresh authorized read still succeeds' );
$fresh_ref = array( 'reference' => $list->execute( null )['items'][0]['reference'] );
verify_read( preflight_read( $check, $fresh_ref ), 'Current list reference works before selector reset' );
apply_filters( $hook, null );
verify_read( ! preflight_read( $check, $fresh_ref ), 'Even an empty selector invalidates the previous turn' );
apply_filters( $hook, array() );
verify_read( ! preflight_read( $check, $ref ), 'fresh selector, no previous handle' );
// Use the registered tools again in an explicitly approved development context.
function get_the_terms( $id, $type ) {
	if ( 'post_tag' === $type ) return $GLOBALS['tag_result'] ?? false;
	return array( (object) array( 'term_id' => 8, 'name' => 'Garden' ) );
}
class Workspace_Window_Fixture {
	public static function instance() { return new self(); }
	public function read_smart_ask_post_window( $input ) {
		$GLOBALS['calls'][] = $input;
		return array( 'total' => 1, 'items' => array( array( 'id' => 1 ) ) );
	}
}
class_alias( Workspace_Window_Fixture::class, 'Npcink_Abilities_Toolkit\Plugin' );
$membership = array( 'membership' => 'categories,tags', 'date_after' => '2026-01-01' );
verify_read( ! preflight_read( $list, $membership ) && ! isset( $list->get_input_schema()['properties']['membership'] ), 'Body access is not membership consent' );
$env = 'development';
$grant = true;
add_filter( 'npcink_workspace_post_relations_allowed', static fn() => $GLOBALS['grant'] );
foreach ( $names as $name ) unset( $registry[ $name ] );
$posts_source = 'npcink-abilities-toolkit/list-posts';
$terms_source = 'npcink-abilities-toolkit/list-taxonomy-terms';
$pilot->register();
[ $list, $check, $terms ] = array_map( 'wp_get_ability', $names );
$before_calls = count( $calls );
verify_read( is_wp_error( $list->execute( $membership ) ) && is_wp_error( $terms->execute( $tax ) ) && count( $calls ) === $before_calls, 'Preoccupied names are not owned sources' );
$owned_lists = array( $posts_source => $registry[ $posts_source ], $terms_source => $registry[ $terms_source ] );
verify_read( isset( $list->get_input_schema()['properties']['membership'] ), 'Discover memberships when authorized' );
foreach ( array( array( 'group_by' => 'month' ), array( 'membership' => 'body' ), array( 'term' => 'category_ref_1' ), array( 'group_by' => 'category', 'page' => 1 ), array( 'group_by' => 'category' ) + $membership ) as $bad ) {
	verify_read( ! preflight_read( $list, $bad ), 'Do not widen membership reads' );
}
$before_calls = count( $calls );
$catalog = $terms->execute( $tax );
$recent = $membership + array( 'term' => $catalog['items'][0]['reference'] );
$joined = $list->execute( $recent );
verify_read( 8 === end( $calls )['term_id'] && 'category' === end( $calls )['taxonomy'] && '2026-01-01' === end( $calls )['date_after'], 'Resolve category in the dated query' );
verify_read( array( 'Garden' ) === $joined['items'][0]['categories'] && array() === $joined['items'][0]['tags'] && ! isset( $joined['total'] ), 'Visible membership and confirmed empty tags; no rejected-row count' );
$group_args = array( 'group_by' => 'category', 'date_after' => '2026-01-01' );
$group = $list->execute( $group_args );
verify_read( 1 === $group['groups'][0]['count'] && 'Garden' === $group['groups'][0]['label'] && $before_calls + 3 === count( $calls ), 'Directory, dated list, bounded grouped window: three source reads' );
$verified = static fn( $args, $data ) => apply_filters( 'npcink_workspace_post_relations_verified', false, 'npcink-workspace/list-posts', $args, $data );
verify_read( $verified( $recent, $joined ) && $verified( $group_args, $group ) && ! $verified( $membership, $joined ) && ! $verified( $recent, $joined + array( 'private' => 1 ) ), 'Exact argument and result binding' );
$listed_ids = static fn( $args, $data ) => apply_filters( 'npcink_workspace_listed_post_ids', null, $args, $data );
verify_read( array( 1 ) === $listed_ids( $recent, $joined ) && null === $listed_ids( $group_args, $group ) && ! $policy->allows( $body, $one ), 'Only visible rows, never aggregate members; resolving alone is not body access' );
verify_read( $before_calls + 3 === count( $calls ), 'No extra list query to resolve the public candidates' );
$terms_verified = static fn() => apply_filters( 'npcink_workspace_post_relations_verified', false, 'npcink-workspace/list-terms', $tax, $catalog );
verify_read( $terms_verified(), 'Owned directory receipt' );
$owned_before = $owned_lists;
$owned_lists = array();
verify_read( ! $terms_verified() && ! $verified( $recent, $joined ) && null === $listed_ids( $recent, $joined ), 'Same registry objects still require ownership at handoff' );
$owned_lists = $owned_before;
$registry[ $terms_source ] = clone $owned_lists[ $terms_source ];
verify_read( ! $terms_verified() && is_wp_error( $terms->execute( $tax ) ), 'Replacement directory cannot reuse or issue references' );
$registry[ $terms_source ] = $owned_lists[ $terms_source ];
$registry[ $posts_source ] = clone $owned_lists[ $posts_source ];
verify_read( ! $verified( $recent, $joined ) && null === $listed_ids( $recent, $joined ), 'Replacement invalidates earlier list receipts' );
verify_read( is_wp_error( $list->execute( $recent ) ) && is_wp_error( $list->execute( $group_args ) ) && count( $calls ) === $before_calls + 3, 'No substitute reads or grouped window' );
$registry[ $posts_source ] = $owned_lists[ $posts_source ];
$posts[1]->post_password = 'changed';
verify_read( ! $verified( $recent, $joined ) && ! $verified( $group_args, $group ), 'Recheck visibility before sending' );
$posts[1]->post_password = '';
$denied = 'term_permission';
verify_read( ! $verified( $recent, $joined ) && ! preflight_read( $list, $recent ), 'Recheck taxonomy permissions' );
$denied = '';
$tag_result = new WP_Error();
verify_read( array( 'tags', 'total' ) === $list->execute( $recent )['unavailable_fields'], 'Retain both unknowns' );
$tag_result = array( (object) array( 'term_id' => 8, 'name' => 'Plant' ) );
$tag_catalog = $terms->execute( array( 'taxonomy' => 'post_tag' ) );
$tagged = $list->execute( array( 'term' => $tag_catalog['items'][0]['reference'] ) + $membership );
verify_read( 'post_tag' === end( $calls )['taxonomy'] && array( 'Plant' ) === $tagged['items'][0]['tags'] && ! $policy->allows( $body, $one ), 'Same numeric ID, distinct taxonomy; no body grant' );
$grant = false;
verify_read( ! $verified( $recent, $joined ) && null === $listed_ids( $recent, $joined ) && ! preflight_read( $list, $membership ), 'Revoked consent' );
$plain = $list->execute( $filter );
$before_calls = count( $calls );
verify_read( array( 1 ) === $listed_ids( $filter, $plain ), 'Owned list can seed IDs without relationship consent' );
$registry[ $posts_source ] = clone $owned_lists[ $posts_source ];
verify_read( null === $listed_ids( $filter, $plain ) && is_wp_error( $list->execute( $filter ) ) && count( $calls ) === $before_calls, 'Unowned plain list cannot seed IDs' );
$registry[ $posts_source ] = $owned_lists[ $posts_source ];
$during_read = static function () use ( &$owned_lists ) { $owned_lists = array(); };
verify_read( is_wp_error( $list->execute( $filter ) ) && count( $calls ) === $before_calls + 1, 'Ownership lost in flight: discard without retry' );
unset( $during_read );
$owned_lists = $owned_before;
$grant = true;
apply_filters( $hook, array() );
$terms->execute( $tax );
verify_read( ! $verified( $recent, $joined ) && ! preflight_read( $list, $recent ), 'Earlier turn cannot reuse even a relisted term' );
// Same wrapper, two existing sources. Discovery is not authorization to execute.
$family = 'npcink-workspace/public-identifiers';
$type_name = 'npcink-abilities-toolkit/list-post-types';
$tax_name = 'npcink-abilities-toolkit/list-taxonomies';
$owned = array();
$choice_calls = array();
foreach ( array( $type_name, $tax_name ) as $source ) {
	$definition = array(
		'label' => $source, 'description' => $source, 'category' => 'data',
		'input_schema' => array( 'type' => 'object' ), 'output_schema' => array( 'type' => 'object' ),
		'meta' => array( 'annotations' => array( 'readonly' => true, 'destructive' => false ) ),
		'permission_callback' => static fn() => current_user_can( 'source' ),
		'execute_callback' => static function ( $input ) {
			$GLOBALS['choice_calls'][] = $input;
			if ( isset( $GLOBALS['change_scope'] ) ) { ( $GLOBALS['change_scope'] )(); }
			if ( isset( $GLOBALS['choice_failure'] ) ) { return new WP_Error( 'unavailable', 'PRIVATE' ); }
			if ( 'page' === ( $input['object_type'] ?? '' ) ) { return array( 'total' => 0, 'items' => array() ); }
			return array( 'total' => 1, 'items' => array( array( 'public' => true, 'post_type' => 'book', 'taxonomy' => 'genre', 'object_types' => array( 'post' ), 'label' => 'PRIVATE' ) ) );
		},
	);
	// Exercise one legacy source alongside a modern source in the same selector.
	$owned[ $source ] = ! $fixtures && $source === $type_name
		? ( $registry[ $source ] = new Legacy_Ability( $source, $definition ) )
		: wp_register_ability( $source, $definition );
}
$identifier_pilot = new Workspace_Readonly( static fn( $name, $object ) => ( $owned[ $name ] ?? null ) === $object );
$identifier_pilot->boot();
$identifier_pilot->register();
verify_read( ! wp_has_ability( $family ), 'No implicit grant from other pilots' );
$read_grant = false;
add_filter( 'npcink_workspace_identifiers_allowed', static fn( $unused, $reading ) => ! $reading || $GLOBALS['read_grant'] );
$identifier_pilot->register();
verify_read( isset( apply_filters( $hook, array() )[ $family ] ), 'One extra tool for the family' );
$tool = wp_get_ability( $family );
$choices = $tool->get_input_schema()['properties']['selection']['enum'];
$type_args = array( 'selection' => 'list-post-types:include_builtin=false' );
$tax_args = array( 'selection' => 'list-taxonomies:object_type=post' );
verify_read( 4 === count( $choices ) && ! preflight_read( $tool, $type_args ) && ! $choice_calls, 'No automatic reading on discovery' );
$read_grant = true;
foreach ( array( $type_args + array( 'include_private' => true ), array( 'selection' => 'list-taxonomies:object_type=book' ), array( 'selection' => 'delete-post' ) ) as $invalid ) {
	verify_read( ! preflight_read( $tool, $invalid ), 'No passthrough input' );
}
foreach ( array( 'blog', 'user' ) as $scope ) {
	$previous = $GLOBALS[ $scope ] ?? null;
	$GLOBALS[ $scope ] = 987;
	verify_read( ! preflight_read( $tool, $type_args ) && ! apply_filters( 'npcink_workspace_identifier_tool', null ) && ! $choice_calls, 'Selection cannot move across sites or users' );
	$GLOBALS[ $scope ] = $previous;
}
$types_read = $tool->execute( $type_args );
$tax_read = $tool->execute( $tax_args );
$receipt_ok = static fn( $args, $data ) => apply_filters( 'npcink_workspace_identifiers_verified', false, $args, $data );
verify_read( array( 'names' => array( 'book' ), 'truncated' => false ) === $types_read && array( 'genre' ) === $tax_read['names'] && 2 === count( $choice_calls ), 'One read per selected source' );
verify_read( ! $choice_calls[0]['include_private'] && ! $choice_calls[0]['include_builtin'] && $choice_calls[1]['public_only'], 'No implicit broadening' );
verify_read( $receipt_ok( $type_args, $types_read ) && $receipt_ok( $tax_args, $tax_read ) && ! $receipt_ok( $type_args, $tax_read ) && 2 === count( $choice_calls ), 'Both receipts reverified without reading' );
$denied = 'source';
verify_read( ! $receipt_ok( $type_args, $types_read ) && ! preflight_read( $tool, $tax_args ), 'Source permission rechecked' );
$denied = '';
$registry[ $type_name ] = $registry[ $tax_name ];
verify_read( ! $receipt_ok( $type_args, $types_read ), 'No substituted ability' );
$registry[ $type_name ] = $owned[ $type_name ];
$empty = $tool->execute( array( 'selection' => 'list-taxonomies:object_type=page' ) );
verify_read( array( 'names' => array(), 'truncated' => false ) === $empty, 'Confirmed empty scope' );
$choice_failure = true;
verify_read( is_wp_error( $tool->execute( $tax_args ) ), 'Failure is not empty' );
unset( $choice_failure );
$change_scope = static function () { $GLOBALS['read_grant'] = false; };
verify_read( is_wp_error( $tool->execute( $type_args ) ) && ! $receipt_ok( $type_args, $types_read ), 'Withdrawal blocks pending and earlier results' );
unset( $change_scope );
$read_grant = true;
apply_filters( $hook, array() );
verify_read( ! $receipt_ok( $tax_args, $tax_read ), 'New selector invalidates old receipts' );
echo "Workspace pilot behavior OK\n";
