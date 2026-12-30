<?php
/** Offline policy tests; real WP validates schemas a second time before execution. */
use Npcink_Abilities_Toolkit\Packages\Core_Read_Package;
use Npcink_Abilities_Toolkit\Registry\{Ability_Registrar, Category_Registrar, Contract_Normalizer, Schema_Normalizer};
use Npcink_Abilities_Toolkit\Packages\Read_Definitions\Smart_Ask_Projection;

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ );
}
require_once dirname( __DIR__ ) . '/includes/Packages/Read_Definitions/Public_Static_Text.php';
require dirname( __DIR__ ) . '/includes/Packages/Read_Definitions/Smart_Ask_Projection.php';
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function rest_validate_value_from_schema( $value, $schema, $key ) {
	return ( ! isset( $schema['enum'] ) || in_array( $value, $schema['enum'], true ) ) && ( ! is_int( $value ) || ( $value >= $schema['minimum'] && $value <= $schema['maximum'] ) );
}
function get_post( $id ) { return $GLOBALS['posts'][ $id ] ?? null; }
function get_post_type( $id ) { return get_post( $id )->post_type; }
function current_user_can( $cap, $id = 0 ) { return 4 !== $id && ( $GLOBALS['denied'] ?? '' ) !== $cap; }
function get_the_terms( $id, $type ) { return $GLOBALS['terms_by_post'][ $id ][ $type ] ?? array( (object) array( 'term_id' => 17, 'name' => 'Garden' ), (object) array( 'term_id' => 22, 'name' => 'Spring' ) ); }
function is_post_publicly_viewable( $post ) { return true; }
function expect_projection( $ok, $why ) { if ( ! $ok ) throw new RuntimeException( $why ); }
$projection = new Smart_Ask_Projection();
$prefix = 'npcink-abilities-toolkit/';
$site_tool = $prefix . 'site-info';
$profile_args = array( 'field' => 'profile' );
expect_projection( null === $projection->prepare( $site_tool, $profile_args ), 'No profile by default' );
$opt_in = new Smart_Ask_Projection();
$opt_in->set_public_profile( static function ( $raw ) {
	expect_projection( ! isset( $raw['theme'] ), 'No unrelated raw fields' );
	return array( 'name' => $raw['name'], 'tagline' => '', 'language' => false, 'extra' => 'private' );
} );
expect_projection( array() === $opt_in->prepare( $site_tool, $profile_args ), 'Same zero-argument site ability' );
expect_projection( array( 'name' => 'Library', 'tagline' => '' ) === $opt_in->project( $site_tool, $profile_args, array( 'name' => 'Library', 'theme' => 'private' ) ), 'Bounded public profile only' );
$GLOBALS['denied'] = 'manage_options';
expect_projection( array() === $opt_in->project( $site_tool, $profile_args, array() ), 'Revoked host permission' );
unset( $GLOBALS['denied'] );
$list = $prefix . 'list-posts';
$comments = $prefix . 'list-comments';
$args = array( 'post_type' => 'post' );
foreach ( array( 'core/get-user-info', 'third-party/list-posts', $prefix . 'list-users', $prefix . 'get-post', $prefix . 'create-draft' ) as $name ) {
	expect_projection( null === $projection->policy( $name ), 'Unaudited ability: ' . $name );
}
foreach ( array( array( 'status' => 'draft' ), array( 'page' => '1' ), array( 'per_page' => 11 ), array( 'date_before' => '2026-02-29' ), array( 'date_before' => '2026-01-01', 'date_after' => '2026-01-02' ), array( 'term' => 'category_ref_1' ), array( 'post_type' => 'revision' ) ) as $bad ) {
	expect_projection( null === $projection->prepare( $list, $bad + $args ), 'Invalid input must not widen a query' );
}
expect_projection( true === $projection->prepare( $list, $args )['public_titles_only'], 'No content or password search' );
$issue = '';
foreach ( array(
	array( array( 'metric' => 'avg_comments' ), 'metric requires' ),
	array( array( 'group_by' => 'month', 'page' => 2 ), 'pagination' ),
	array( array( 'fields' => 'title,PRIVATE_FIELD' ), 'CSV' ),
	array( array( 'date_after' => '2020-05-02', 'date_before' => '2020-05-01' ), 'start date' ),
	array( array( 'date_after' => '2020-02-30' ), 'calendar' ),
	array( array( 'term' => 'PRIVATE_HANDLE' ), 'list_taxonomy_terms' ),
) as list( $bad, $expected ) ) {
	expect_projection( null === $projection->prepare( $list, $bad + $args, $issue ) && str_contains( $issue, $expected ) && ! str_contains( $issue, 'PRIVATE' ), 'Bounded correction without invalid input' );
}
expect_projection( null !== $projection->prepare( $list, $args, $issue ) && '' === $issue, 'No prior error after a corrected call' );
$rows = array();
foreach ( array( 1, 2, 3, 4 ) as $id ) {
	$GLOBALS['posts'][ $id ] = (object) array( 'post_type' => 'post', 'post_status' => 2 === $id ? 'draft' : 'publish', 'post_password' => 3 === $id ? 'hidden' : '', 'post_title' => 'Public', 'post_date' => '2026-01-01 00:00:00', 'post_modified' => '2026-01-02 00:00:00' );
	$rows[] = array( 'id' => $id, 'excerpt' => 'PRIVATE', 'author' => 'PRIVATE', 'edit_link' => 'PRIVATE' );
}
$page = $projection->project( $list, $args, array( 'total' => 4, 'items' => $rows ) );
expect_projection( 1 === count( $page['items'] ) && $page['truncated'] && ! str_contains( json_encode( $page ), 'PRIVATE' ), 'Scope and outbound fields' );
$ref = array( 'reference' => $page['items'][0]['reference'] );
expect_projection( 1 === $projection->prepare( $comments, $ref )['post_id'], 'Resolve request handle' );
expect_projection( null === ( new Smart_Ask_Projection() )->prepare( $comments, $ref ), 'No cross-request handle' );
$GLOBALS['posts'][1]->post_password = 'changed';
expect_projection( null === $projection->prepare( $comments, $ref ), 'Revalidate before each read' );
// Check source row cardinality before filtering, truncating, sampling or exposing a total.
$empty = array( 'total' => 0, 'items' => array() );
foreach ( array(
	array( $list, $args + array( 'per_page' => 1 ) ),
	array( $list, $args + array( 'group_by' => 'all' ) ),
	array( $list, $args + array( 'group_by' => 'year' ) ),
	array( $list, $args + array( 'body_contains' => 'Public' ) ),
	array( $prefix . 'list-taxonomy-terms', array( 'taxonomy' => 'category' ) ),
	array( $prefix . 'list-media', array() ),
	array( $comments, array() ),
	array( $prefix . 'count-posts', $args ),
) as [ $checked_ability, $filters ] ) {
	foreach ( array( 0, 1 ) as $underreported ) {
		$rejected = $projection->project( $checked_ability, $filters, array( 'total' => $underreported, 'items' => $rows ) );
		expect_projection( array() === $rejected && ! isset( $projection->meaning( $checked_ability, $filters, $rejected )['total'] ), 'Contradictory raw list cardinality is not evidence: ' . $checked_ability . ' ' . json_encode( $filters ) );
	}
}
foreach ( array( $comments, $prefix . 'list-media', $prefix . 'count-posts' ) as $count_ability ) {
	expect_projection( array( 'total' => 0 ) === $projection->project( $count_ability, array(), $empty ), 'True zero with an empty list' );
	expect_projection( array( 'total' => 0 ) === $projection->project( $count_ability, array(), array( 'total' => 0 ) ), 'True zero in a count-only reply' );
	expect_projection( array( 'total' => 7 ) === $projection->project( $count_ability, array(), array( 'total' => 7, 'items' => $rows ) ), 'A list can be shorter than its matching total' );
}
expect_projection( array( 'total' => 0 ) === $projection->project( $list, $args + array( 'group_by' => 'all' ), $empty ), 'A verified empty first-page count is still exact' );
expect_projection( array() === $projection->project( $comments, array(), array() ), 'Unknown is not zero' );
expect_projection( ! isset( $projection->project( $list, $args + array( 'page' => 2 ), array( 'total' => 0, 'items' => array() ) )['total'] ), 'Empty later page does not prove zero' );
foreach ( array(
	array( 'fields' => 'title,author' ), array( 'fields' => 'title,title' ), array( 'fields' => 'title,' ),
	array( 'fields' => 'categories', 'post_type' => 'page' ), array( 'group_by' => 'category', 'post_type' => 'page' ),
	array( 'metric' => 'avg_comments' ), array( 'group_by' => 'month', 'page' => 2 ),
	array( 'group_by' => 'all', 'fields' => 'title' ), array( 'group_by' => 'author' ),
) as $bad ) {
	expect_projection( null === $projection->prepare( $list, $bad + $args ), 'Never broaden an invalid aggregate or field request' );
}
$env = $prefix . 'get-environment-snapshot';
$runtime = array( 'section' => 'runtime', 'fields' => 'php_version' );
expect_projection( null === $projection->prepare( $env, array( 'fields' => 'wp_debug' ) + $runtime ), 'Reject fields outside requested section' );
expect_projection( array( 'sections' => array( 'runtime' ) ) === $projection->prepare( $env, $runtime ), 'Projection-only field is not an ability input' );
expect_projection( array( 'php_version' => '8.4' ) === $projection->project( $env, $runtime, array( 'runtime' => array( 'php_version' => '8.4', 'memory_limit' => '128M' ) ) ), 'One field only' );
expect_projection( array( 'unavailable_fields' => array( 'php_version' ) ) === $projection->project( $env, $runtime, array() ), 'Missing fields are unknown' );
$GLOBALS['posts'][1]->post_password = '';
$GLOBALS['posts'][1]->comment_count = '6';
$GLOBALS['posts'][5] = clone $GLOBALS['posts'][1];
$GLOBALS['posts'][5]->comment_count = '0';
$sample = array( 'items' => array( array( 'id' => 1 ), array( 'id' => 5 ) ), 'total' => 2 );
$group = array( 'group_by' => 'month' ) + $args;
$post_window = false;
$prepared = $projection->prepare( $list, $group, $issue, $post_window );
expect_projection( $post_window && ! array_key_exists( 'public_statistics_window', $prepared ), 'Select a local window out of band, never through the shared schema' );
expect_projection( null === $projection->prepare( $list, $group + array( 'page' => 2 ), $issue, $post_window ) && ! $post_window, 'Statistics rejects pagination and clears the local dispatch decision' );
expect_projection( null === $projection->prepare( $list, $args + array( 'public_statistics_window' => true ), $issue, $post_window ) && ! $post_window, 'A model cannot select the local window flag' );
$total_input = $projection->prepare( $list, $args + array( 'group_by' => 'all' ), $issue, $post_window );
expect_projection( ! $post_window && 1 === $total_input['per_page'] && ! isset( $total_input['public_statistics_window'] ), 'Simple filtered counts use the ordinary list without the local sample' );
foreach ( array( 'count' => 2, 'sum_comments' => 6, 'min_comments' => 0, 'max_comments' => 6, 'avg_comments' => 3.0 ) as $metric => $expected ) {
	$result = $projection->project( $list, $group + array( 'metric' => $metric ), $sample );
	expect_projection( ! $result['truncated'] && $expected === $result['groups'][0][ $metric ] && '2026-01' === $result['groups'][0]['label'] && ! isset( $result['items'] ), 'Local aggregation ' . $metric );
}
$bundle = array( 'metric' => 'count, avg_comments, max_comments, min_comments, sum_comments', 'group_by' => 'all' ) + $args;
$input = $projection->prepare( $list, $bundle, $issue, $post_window );
expect_projection( $post_window && ! array_intersect_key( $input, array_fill_keys( array( 'public_statistics_window', 'metric', 'group_by' ), true ) ), 'Combined metrics use one existing local window without extending ability inputs' );
$summary = $projection->project( $list, $bundle, $sample );
expect_projection( array( 'label' => 'all', 'n' => 2, 'count' => 2, 'avg_comments' => 3.0, 'max_comments' => 6, 'min_comments' => 0, 'sum_comments' => 6 ) === $summary['groups'][0] && ! $summary['truncated'], 'One denominator including real zero for all metrics' );
$pair = array( 'metric' => 'avg_comments,min_comments' ) + $group;
$partial = $projection->project( $list, $pair, array( 'total' => 3 ) + $sample );
expect_projection( 3 === $partial['total'] && $partial['truncated'] && 2 === $partial['included'] && array( 'label' => '2026-01', 'n' => 2, 'avg_comments' => 3.0, 'min_comments' => 0 ) === $partial['groups'][0], 'Only selected metrics, no inflation of incomplete coverage' );
expect_projection( array() === $projection->project( $list, $pair, array( 'total' => 0, 'items' => array() ) )['groups'], 'No fabricated extrema or average for empty population' );
foreach ( array( 'avg_comments,', 'count, count', 'sum_comments,,min_comments', 'count,PRIVATE_FIELD', 'avg_comments,median' ) as $bad_metric ) {
	$invalid = array( 'metric' => $bad_metric ) + $group;
	expect_projection( null === $projection->prepare( $list, $invalid, $issue ) && ! str_contains( $issue, 'PRIVATE' ) && array() === $projection->project( $list, $invalid, $sample ), 'Invalid CSV rejects the complete selection' );
}
$GLOBALS['posts'][5]->comment_count = null;
expect_projection( array() === $projection->project( $list, $bundle, $sample ), 'Missing counts must not become zeros in a mixed selection' );
$GLOBALS['posts'][5]->comment_count = '0';
$result = $projection->project( $list, array( 'group_by' => 'category' ) + $args, array( 'total' => 4, 'items' => $rows ) );
expect_projection( $result['truncated'] && 1 === $result['included'] && 4 === $result['total'] && 2 === count( $result['groups'] ), 'Category overlap, password and capability omissions do not inflate coverage' );
$result = $projection->project( $list, array( 'fields' => 'categories, comment_count' ) + $args, $sample );
expect_projection( ! isset( $result['items'][0]['title'] ) && 6 === $result['items'][0]['comment_count'] && array( 'Garden', 'Spring' ) === $result['items'][0]['categories'], 'Join only selected fields' );
$check = $prefix . 'get-article-publish-preflight-context';
$raw = array( 'success' => true, 'data' => array( 'publishing_checklist' => array(
	'post_id' => 1, 'missing' => array(), 'warnings' => array( 'seo_description' ),
	'checks' => array(
		array( 'key' => 'seo_description', 'status' => 'warning', 'detail' => 'DO_NOT_SEND' ),
		array( 'key' => 'excerpt', 'status' => 'pass' ),
		array( 'key' => 'categories', 'status' => 'warning' ),
		array( 'key' => 'content', 'status' => 'fail' ),
	),
) ) );
$one = $projection->project( $check, $ref + array( 'fields' => 'seo_description' ), $raw );
expect_projection( array( 'seo_description' => array( 'metadata_present' => false, 'severity' => 'warning' ) ) === $one, 'A nonblocking negative check is not positive evidence' );
$many = $projection->project( $check, $ref + array( 'fields' => 'excerpt,content,categories,featured_media' ), $raw );
expect_projection( $many['excerpt']['present'] && false === $many['content']['passed'] && array( 'categories', 'featured_media' ) === $many['unavailable_fields'], 'Presence, thresholds and unavailable checks must not be conflated' );
$raw['data']['publishing_checklist']['checks'][] = array( 'key' => 'excerpt', 'status' => 'warning' );
expect_projection( array() === $projection->project( $check, $ref + array( 'fields' => 'excerpt' ), $raw ), 'Conflicting checks fail closed' );
$meaning = $projection->meaning( $list, $group, array( 'total' => 700, 'truncated' => true, 'groups' => array() ) );
expect_projection( 'not_observed' === $meaning['history'] && 'exact_for_filter' === $meaning['total'] && 'partial_groups_or_sample' === $meaning['window'], 'Evidence scope independent from total' );
$meaning = $projection->meaning( $prefix . 'wp-ops-diagnostics-detail', array( 'section' => 'database' ), array( 'estimated_size_bytes' => 101 ) );
expect_projection( 'estimated_size_bytes' === $meaning['estimate'], 'Estimated bytes not reported as a measurement' );
$ops = $prefix . 'wp-ops-diagnostics-detail';
$meaning = $projection->meaning( $ops, array( 'section' => 'cron_events' ), array( 'due_events_total' => 0, 'disabled' => false ) );
expect_projection( str_contains( $meaning['due_events_total'], 'trigger_and_completion_unknown' ) && str_contains( $meaning['disabled'], 'setting_not_scheduler_activity' ), 'Queue observations are not activity even for zero or false' );
$meaning = $projection->meaning( $ops, array( 'section' => 'cron_events' ), array( 'scheduled_events_total' => 2 ) );
expect_projection( ! isset( $meaning['due_events_total'] ) && ! isset( $meaning['disabled'] ), 'Omitted fields cannot imply facts' );
$meaning = $projection->meaning( $list, array( 'group_by' => 'category', 'metric' => 'avg_comments' ), array( 'groups' => array() ) );
expect_projection( str_contains( $meaning['metric'], 'including_zero' ) && str_contains( $meaning['groups'], 'may_overlap' ), 'Explain group population and metrics' );
$GLOBALS['denied'] = 'moderate_comments';
expect_projection( null === $projection->prepare( $list, $bundle ) && array() === $projection->project( $list, $bundle, $sample ), 'Mixed metrics require moderation before dispatch and at projection' );
expect_projection( null !== $projection->prepare( $list, $group ) && 2 === $projection->project( $list, $group, $sample )['groups'][0]['count'], 'Non-comment counts remain independent' );
expect_projection( array() === $projection->project( $list, $group + array( 'metric' => 'max_comments' ), $sample ), 'Comment metric requires moderation' );
$GLOBALS['denied'] = 'manage_options';
expect_projection( null === $projection->prepare( $list, $group ), 'Aggregate window is administrator only' );
$raw['data']['publishing_checklist']['checks'][] = array( 'key' => 'categories', 'status' => 'pass' );
expect_projection( array() === $projection->project( $check, $ref + array( 'fields' => 'categories' ), $raw ), 'Unavailable followed by pass must not suppress a conflict' );

// Exercise both actual ability callbacks, not synthetic pass/fail rows. Also run
// with -d disable_functions=mb_strlen to cover Core_Read_Package's byte fallback.
unset( $GLOBALS['denied'] );
require_once __DIR__ . '/bootstrap.php';
$categories = new Category_Registrar();
$reader = new Core_Read_Package( $categories, new Ability_Registrar( $categories, new Contract_Normalizer( new Schema_Normalizer() ) ) );
// Feed real source callbacks through both policy modes; one query per fact, not per consumer.
function get_post_types( $args, $output ) {
	++$GLOBALS['type_queries'];
	return array(
		'post' => (object) array( 'public' => true, '_builtin' => true ),
		'book' => (object) array( 'public' => true, 'label' => 'PRIVATE' ),
		'note' => (object) array( 'public' => false ),
	);
}
function get_taxonomies( $args, $output ) {
	++$GLOBALS['taxonomy_queries'];
	return array(
		'genre' => (object) array( 'public' => true, 'object_type' => array( 'book' ) ),
		'category' => (object) array( 'public' => true, 'object_type' => array( 'post' ) ),
		'internal' => (object) array( 'public' => false, 'object_type' => array( 'post' ) ),
	);
}
$type_queries = $taxonomy_queries = 0;
( static function () use ( $reader, $projection, $prefix ) {
	global $type_queries, $taxonomy_queries;
	$types = $prefix . 'list-post-types';
	$taxonomies = $prefix . 'list-taxonomies';
	$public_sources = Smart_Ask_Projection::public_identifier_sources();
	expect_projection( array( $types, $taxonomies ) === $public_sources, 'Only reviewed identifier reads, not every read-only ability' );
	$workspace = Smart_Ask_Projection::for_workspace( false );
	foreach ( array(
		array( $types, array(), array( 'book', 'post' ) ),
		array( $types, array( 'include_builtin' => false ), array( 'book' ) ),
		array( $taxonomies, array( 'object_type' => 'post' ), array( 'category' ) ),
		array( $taxonomies, array( 'object_type' => 'page' ), array() ),
	) as [ $source, $args, $expected ] ) {
		$input = $projection->prepare( $source, $args );
		expect_projection( null !== $input && $input === $workspace->prepare( $source, $args ), 'Shared public input with no private or detail option' );
		$raw = $types === $source ? $reader->list_post_types( $input ) : $reader->list_taxonomies( $input );
		foreach ( array( $projection, $workspace ) as $consumer ) {
			$result = $consumer->project( $source, $args, $raw );
			expect_projection( array( 'names' => $expected, 'truncated' => false ) === $result, 'Names only, including a verified empty scope' );
			expect_projection( ! $consumer->project( $source, $args, array( 'items' => array() ) ), 'Missing total is not a verified zero' );
			expect_projection( $consumer->project( $source, $args, array( 'items' => array(), 'total' => 1 ) )['truncated'], 'Incomplete input cannot establish absence' );
		}
	}
	expect_projection( 2 === $type_queries && 2 === $taxonomy_queries, 'Projection never re-executes the query' );
	foreach ( array( 'include_private', 'include_details', 'show_ui_only' ) as $flag ) {
		expect_projection( null === $projection->prepare( $types, array( $flag => true ) ), 'No raw ability options' );
	}
	expect_projection( null === $workspace->prepare( $taxonomies, array( 'object_type' => 'book' ) ), 'Discovering a type does not grant a wider taxonomy scope' );
	foreach ( array( array( 'public' => false ), array( 'public' => true, 'object_types' => array( 'book' ) ), array( 'public' => true, 'taxonomy' => 'not an identifier' ) ) as $invalid ) {
		$row = $invalid + array( 'taxonomy' => 'internal', 'object_types' => array( 'post' ) );
		expect_projection( ! $workspace->project( $taxonomies, array( 'object_type' => 'post' ), array( 'total' => 1, 'items' => array( $row ) ) ), 'Reject private, mismatched or malformed rows, not an empty success' );
	}
	$many = array_map( static fn( $i ) => array( 'post_type' => 'type_' . $i, 'public' => true ), range( 1, 21 ) );
	$limited = $projection->project( $types, array(), array( 'total' => 21, 'items' => $many ) );
	expect_projection( 20 === count( $limited['names'] ) && $limited['truncated'], 'Bounded identifiers report incomplete coverage' );
} )();
$post = $GLOBALS['posts'][1];
$post->ID = 1;
$post->post_name = 'test';
$post->post_excerpt = '';
$post->post_author = 1;
foreach ( array( 11, 12, 13 ) as $id ) {
	$GLOBALS['posts'][ $id ] = clone $post;
	$GLOBALS['posts'][ $id ]->ID = $id;
	$GLOBALS['posts'][ $id ]->post_content = str_repeat( 'word ', 40 );
}
$GLOBALS['terms_by_post'][12]['category'] = false;
$GLOBALS['terms_by_post'][13]['category'] = new WP_Error( 'failed', 'PRIVATE' );
$batch = $reader->get_bulk_publishing_checklist( array( 'post_ids' => array( 11, 12, 13, 11, 4 ) ) )['data']['items'];
expect_projection( array( 'pass', 'fail', 'warning' ) === array_column( array_column( $batch, 'check_statuses' ), 'categories' ) && isset( $batch[3]['error'] ), 'Assigned, confirmed absent, failed and denied are distinct' );
expect_projection( ! $batch[2]['ready'] && ! in_array( 'categories', $batch[2]['missing'], true ) && ! str_contains( json_encode( $batch ), 'PRIVATE' ), 'Unknown category blocks readiness without asserting absence' );
$full = $reader->get_article_publish_preflight_context( array( 'post_id' => 13 ) );
expect_projection( in_array( 'categories_unavailable', $batch[2]['warnings'], true ) && ! $full['data']['summary']['ready_for_host_approval'], 'Failed lookup is a distinct review issue, never ready' );
$batch_call = array( 'refs' => array( 'a', 'b', 'c', 'd' ), 'fields' => array( 'categories' ), 'input' => array( 'post_ids' => array( 11, 12, 13, 4 ) ) );
$raw_batch = array( 'success' => true, 'data' => array( 'items' => $batch, 'total' => 4 ) );
$projected = Smart_Ask_Projection::project_batch( $batch_call, $raw_batch )['items'];
expect_projection( array( 'reference' => 'a', 'categories' => array( 'assigned' => true ) ) === $projected[0] && false === $projected[1]['categories']['assigned'], 'Selection only, no summary or severity' );
foreach ( array( 2, 3 ) as $i ) {
	expect_projection( array( 'reference' => $batch_call['refs'][ $i ], 'unavailable_fields' => array( 'categories' ) ) === $projected[ $i ], 'No error or reason disclosed' );
}
$raw_batch['data']['items'] = array_reverse( $batch );
expect_projection( null === Smart_Ask_Projection::project_batch( $batch_call, $raw_batch ), 'No cross-object substitution' );
$mb = function_exists( 'mb_strlen' );
foreach ( array( 'content' => 120, 'content_depth' => 320 ) as $field => $minimum ) {
	$preflight = 'content' === $field;
	$source = $preflight ? $check : $prefix . 'get-post-seo-geo-readiness';
	$selection = $ref + array( 'fields' => $field );
	$prepared = $projection->prepare( $source, $selection );
	expect_projection( 1 === ( $prepared['post_id'] ?? null ), 'Prepare real checker input' );
	foreach ( array( $minimum - 3, $minimum - 2, $minimum - 1, $minimum, $minimum + 1 ) as $size ) {
		$post->post_content = '<p>汉' . str_repeat( 'x', $size - 1 ) . '</p>';
		$output = $preflight ? $reader->get_article_publish_preflight_context( $prepared ) : $reader->get_post_seo_geo_readiness( $prepared );
		$value = $projection->project( $source, $selection, $output );
		$actual = $value[ $field ] ?? array();
		expect_projection( array( $field ) === array_keys( $value ) && 'plain_text_minimum_length' === ( $actual['check'] ?? null ), 'Only the requested predicate is projected' );
		expect_projection( $minimum === $actual['minimum'] && ( $mb ? 'characters' : 'bytes' ) === $actual['unit'], 'Length threshold and unit match runtime' );
		expect_projection( ( ( $mb ? $size : $size + 2 ) >= $minimum ) === $actual['passed'], 'Inclusive threshold on stripped multibyte text' );
		expect_projection( ! isset( $actual['present'] ) && ! str_contains( json_encode( $value ), 'xxxxx' ), 'No presence inference or body egress' );
	}
}

// Opting in exposes no arbitrary post IDs, raw HTML or generated excerpts.
function comments_open( $id ) { return false; }
function is_main_query() { return true; }
function is_singular( $types ) { return true; }
function is_user_logged_in() { return false; }
function is_preview() { return false; }
function is_feed() { return false; }
function in_the_loop() { return true; }
function get_the_ID() { return 1; }
function get_queried_object_id() { return 1; }
function nocache_headers() {}
$_SERVER['HTTP_X_NPCINK_PUBLIC_BODY'] = str_repeat( 'a', 32 );
Smart_Ask_Projection::mark_public_content();
$GLOBALS['numpages'] = 2;
expect_projection( 'first' === apply_filters( 'the_content', 'first' ), 'Dynamic multi-page content is not a complete body' );
$GLOBALS['numpages'] = 1;
expect_projection( str_contains( apply_filters( 'the_content', 'one' ), '<!--npcink:1:' ), 'Single-page front-end body is marked' );
unset( $_SERVER['HTTP_X_NPCINK_PUBLIC_BODY'], $GLOBALS['numpages'], $GLOBALS['npcink_abilities_toolkit_unit_filters']['the_content'] );
function rest_url( $path ) { return ( $GLOBALS['origin'] ?? 'https://site.invalid' ) . '/wp-json/' . $path; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function wp_strip_all_tags( $html ) { return trim( strip_tags( $html ) ); }
function is_wp_error( $response ) { return $response instanceof WP_Error; }
function get_permalink( $id ) { return $GLOBALS['permalink'] ?? 'https://site.invalid/article/'; }
function wp_remote_retrieve_response_code( $response ) { if ( is_array( $response ) ) return $response[0]; return $GLOBALS['code'] ?? 200; }
function wp_remote_retrieve_body( $response ) { return is_array( $response ) ? $response[1] : $response; }
function wp_safe_remote_get( $url, $args ) {
	if ( isset( $args['headers']['X-Npcink-Public-Body'] ) ) {
		$token = $args['headers']['X-Npcink-Public-Body'];
		expect_projection( 'https://site.invalid/article/' === $url && 0 === $args['redirection'] && ! $args['cookies'] && ! isset( $args['headers']['Authorization'] ), 'Anonymous permalink only' );
		return array( $GLOBALS['page_status'] ?? 200, str_replace( 'TOKEN', $token, $GLOBALS['front'] ?? '' ) );
	}
	expect_projection( str_starts_with( $url, 'https://site.invalid/wp-json/wp/v2/posts/1?context=view&' ) && 0 === $args['redirection'] && ! $args['cookies'] && array( 'Accept' => 'application/json' ) === $args['headers'], 'Anonymous fixed REST route only' );
	return $GLOBALS['fixture'] ?? json_encode( array( 'id' => 1, 'content' => array( 'protected' => false, 'rendered' => get_post( 1 )->post_content ) ), JSON_UNESCAPED_UNICODE );
}
function home_url( $path ) { return 'https://site.invalid' . $path; }
$detail = $prefix . 'get-post';
$text = Smart_Ask_Projection::with_public_text( static fn( $value ) => ! str_contains( $value, '@' ) );
$lookup = array( 'post_type' => 'post', 'body_contains' => '松树' );
expect_projection( null === $projection->prepare( $list, $lookup ) && null === $projection->prepare( $detail, $ref ), 'Default contract stays metadata-only' );
expect_projection( null === $text->prepare( $detail, $ref ) && null === $text->prepare( $detail, array( 'post_id' => 1 ) ), 'No stale or guessed ID before listing' );
$results = $text->project( $list, $args, $sample );
expect_projection( null === $text->prepare( $detail, $ref ), 'A prior sequential list handle cannot resolve to the new list' );
$first = array( 'reference' => $results['items'][0]['reference'] );
$second = array( 'reference' => $results['items'][1]['reference'] );
expect_projection( $first['reference'] === $text->project( $list, $args, $sample )['items'][0]['reference'], 'Relisting the same object preserves its request-local detail identity' );
expect_projection( array( 'post_id' => 1, 'include_content' => false ) === $text->prepare( $detail, $first ), 'Raw body never requested' );
expect_projection( array( 'post_id' => 5, 'include_content' => false ) === $text->prepare( $detail, $second + array( 'fields' => 'manual_excerpt,tags' ) ), 'Second reference, no implicit body' );
foreach ( array( array( 'offset' => 0 ), array( 'offset' => 1048577 ), array( 'offset' => 2, 'fields' => 'comments_open' ), array( 'fields' => 'excerpt' ), array( 'fields' => 'author' ), array( 'fields' => 'link,edit_link' ), array( 'include_content' => false ) ) as $invalid ) {
	expect_projection( null === $text->prepare( $detail, $first + $invalid ), 'Reject invalid detail shape' );
}
$input = $text->prepare( $list, $lookup + array( 'page' => 2, 'per_page' => 1 ), $issue, $post_window );
expect_projection( $post_window && 1 === $input['page'] && ! array_intersect_key( $input, array_fill_keys( array( 'public_statistics_window', 'body_contains' ), true ) ) && null === $text->prepare( $list, $lookup + array( 'group_by' => 'all' ) ), 'Search only a bounded local window; never send body search to raw SQL' );
$local = array( 'id' => 1, 'post_type' => 'post', 'status' => 'publish', 'author' => 'PRIVATE', 'edit_link' => 'PRIVATE', 'excerpt' => 'PRIVATE' );
// With Core's HTML API preloaded the exact same assertions exercise the real tokenizer.
$has_html = class_exists( 'WP_HTML_Tag_Processor' );
$post->post_content = $has_html ? '<!-- wp:paragraph --><p>松树<strong>下</strong> &amp; 海边</p><!-- /wp:paragraph --><!-- PRIVATE -->' : '松树下 &amp; 海边';
$post->post_excerpt = '作者原摘';
$other = $GLOBALS['posts'][5];
$other->post_content = $has_html ? '石头<!-- 松树 -->' : '石头';
// Follow a term to recent articles, then reuse the selected article for evidence.
$recent = $args + array( 'date_after' => '2026-01-01', 'fields' => 'title,published,categories' );
foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
	$terms = $text->project( $prefix . 'list-taxonomy-terms', array( 'taxonomy' => $taxonomy ), array( 'total' => 1, 'items' => array( array( 'id' => 17, 'name' => 'Garden', 'count' => 90 ) ) ) );
	$filter = array( 'term' => $terms['items'][0]['reference'] );
	$prepared = $text->prepare( $list, $recent + $filter );
	$meaning = Smart_Ask_Projection::meaning( $list, $recent + $filter, array( 'total' => 2 ) );
	expect_projection( ( 'category' === $taxonomy ) === ( 'category_including_descendants' === ( $meaning['term'] ?? null ) ), 'Only category filters include descendant categories' );
	expect_projection( $taxonomy === $prepared['taxonomy'] && 17 === $prepared['term_id'] && '2026-01-01' === $prepared['date_after'], 'Use the issued taxonomy and date together' );
	expect_projection( null === $text->prepare( $list, array( 'post_type' => 'page' ) + $filter ) && null === $projection->prepare( $list, $recent + $filter ), 'No page or cross-request reuse' );
}
$GLOBALS['terms_by_post'][5]['category'] = array( (object) array( 'term_id' => 17, 'name' => 'Garden' ) );
$ranking = $text->project( $list, $args + array( 'date_after' => '2026-01-01', 'group_by' => 'category' ), $sample );
expect_projection( 2 === $ranking['included'] && array( 'Garden' => 2, 'Spring' => 1 ) === array_column( $ranking['groups'], 'count', 'label' ), 'Two recent articles, three direct memberships, not the directory count' );
$GLOBALS['terms_by_post'][5]['category'] = new WP_Error( 'failed', 'PRIVATE' );
$joined = $text->project( $list, $recent, $sample );
expect_projection( array( 'categories' ) === ( $joined['unavailable_fields'] ?? null ) && $second['reference'] === $joined['items'][1]['reference'] && isset( $joined['items'][1]['title'], $joined['items'][1]['published'] ) && ! isset( $joined['items'][1]['categories'] ) && array( 'Garden', 'Spring' ) === $joined['items'][0]['categories'], 'One unavailable membership must not erase both articles or imply no category' );
expect_projection( ! $text->project( $list, $args + array( 'group_by' => 'category' ), $sample ), 'No ranking with unknown membership' );
$matched = $text->project( $list, $recent + array( 'body_contains' => '石头' ), $sample );
if ( $mb ) {
	expect_projection( array( 'categories' ) === $matched['unavailable_fields'] && 1 === $matched['matches'], 'Local body matches retain unknown membership' );
} else {
	expect_projection( 0 === $matched['checked'] && $matched['scan_truncated'], 'No text support is not a verified miss' );
}
$GLOBALS['terms_by_post'][5]['category'] = false;
$joined = $text->project( $list, $recent, $sample );
expect_projection( array() === $joined['items'][1]['categories'] && ! isset( $joined['unavailable_fields'] ), 'Known empty membership' );
$GLOBALS['terms_by_post'][1]['post_tag'] = array( (object) array( 'term_id' => 17, 'name' => 'Garden' ) );
$evidence = $text->project( $detail, array( 'reference' => $joined['items'][0]['reference'], 'fields' => 'tags,body,link' ), $local );
expect_projection( array( 'Garden' ) === $evidence['tags'] && $evidence['link'], 'Selected article supplies its own tags and link marker' );
expect_projection( $mb ? str_contains( $evidence['body'], '松树' ) : array( 'body' ) === $evidence['unavailable_fields'], 'Unsupported text stays unavailable' );
unset( $GLOBALS['terms_by_post'] );
$detail_args = $first + array( 'fields' => 'body,text_chars,manual_excerpt,comments_open,tags,link' );
$value = $text->project( $detail, $detail_args, $local + array( 'content' => $post->post_content ) );
expect_projection( false === $value['comments_open'] && true === $value['link'] && ! str_contains( json_encode( $value ), 'PRIVATE' ) && ! str_contains( json_encode( $value ), 'https' ), 'Closed is evidence even with existing comments. No raw fields or URLs' );
expect_projection( 'https://site.invalid/?p=1' === $text->public_link( $first['reference'] )['url'], 'Local links come from WordPress' );
if ( $mb ) {
	expect_projection( '松树下 & 海边' === $value['body'] && 8 === $value['text_chars'] && '作者原摘' === $value['manual_excerpt'], 'Static visible text vs actual excerpt' );
	$GLOBALS['fixture'] = json_encode( array( 'id' => 1, 'content' => array( 'protected' => false, 'rendered' => '<p>仅匿名 <a href="https://site.invalid/private-anchor">WP-Optimize</a> 清理数据库</p>' ) ) );
	expect_projection( '仅匿名 WP-Optimize 清理数据库' === Smart_Ask_Projection::public_article_text( 1 ), 'No links or stored text in editor input' );
	expect_projection( '仅匿名 WP-Optimize 清理数据库' === Smart_Ask_Projection::public_match( 1, 'wp-optimize' ), 'Match rendered public text only' );
	expect_projection( '' === Smart_Ask_Projection::public_match( 1, '松树' ), 'Stored-only match is not public evidence' );
	$GLOBALS['fixture'] = json_encode( array( 'id' => 1, 'content' => array( 'protected' => true, 'rendered' => 'PRIVATE' ) ) );
	expect_projection( null === Smart_Ask_Projection::public_article_text( 1 ), 'Never return protected content' );
	expect_projection( null === Smart_Ask_Projection::public_match( 1, 'PRIVATE' ), 'Unreadable body differs from a miss' );
	unset( $GLOBALS['fixture'] );
	$match = $text->project( $list, $lookup, $sample );
	expect_projection( 2 === $match['checked'] && 1 === $match['matches'] && ! $match['scan_truncated'] && ! isset( $match['total'] ) && ! str_contains( json_encode( $match ), 'PRIVATE' ), 'No hidden comment matches or whole-site total' );
	$past_end = array( 'page' => 2, 'per_page' => 1 );
	$empty_page = $text->project( $list, $lookup + $past_end, $sample );
	expect_projection( 1 === $empty_page['matches'] && empty( $empty_page['items'] ) && ! $empty_page['scan_truncated'] && true === ( $empty_page['truncated'] ?? null ), 'Empty page beyond a real match must retain partial list coverage' );
	$no_hits = $text->project( $list, array( 'body_contains' => '从未命中' ) + $lookup + $past_end, $sample );
	expect_projection( 0 === $no_hits['matches'] && false === ( $no_hits['truncated'] ?? null ) && ! isset( $no_hits['unavailable_fields'] ), 'Complete empty result is not an incomplete page' );
	$limited = $text->project( $list, $lookup, array( 'total' => 501, 'items' => array_fill( 0, 501, array( 'id' => 5 ) ) ) );
	expect_projection( 500 === $limited['checked'] && 0 === $limited['matches'] && $limited['scan_truncated'] && ! isset( $limited['total'] ), 'Zero in a sample is not a site-wide absence' );
	$other->post_content = '松树旁';
	$match = $text->project( $list, $lookup + array( 'page' => 2, 'per_page' => 1 ), $sample );
	expect_projection( 2 === $match['matches'] && 5 === $text->prepare( $detail, array( 'reference' => $match['items'][0]['reference'] ) )['post_id'], 'Page after filtering, not before' );
	$post->post_content = 'PRIVATE SOURCE';
	$fixture = json_encode( array( 'id' => 1, 'content' => array( 'protected' => false, 'rendered' => '<article><p>[legacy] 公开</p><p>正文</p></article>' ) ) );
	expect_projection( "[legacy] 公开\n正文" === $text->project( $detail, $first, $local )['body'], 'Use rendered public text, not raw source or shortcode rules' );
	$original_fixture = $fixture;
	$fixture = str_replace( '[legacy]', 'x@example.org https://example.org 192.0.2.1 /etc/demo/', $fixture );
	expect_projection( str_contains( $text->project( $detail, $first, $local )['body'], 'x@example.org https://example.org 192.0.2.1 /etc/demo/' ), 'Public REST prose is not reclassified by keyword' );
	$fixture = $original_fixture;
	$origin = 'https://site.invalid.evil';
	expect_projection( ! isset( $text->project( $detail, $first, $local )['body'] ), 'Foreign endpoint rejected before HTTP' );
	unset( $origin );
	$code = 403;
	expect_projection( ! isset( $text->project( $detail, $first, $local )['body'] ), 'REST denial cannot fall back to raw' );
	$good = '<!--npcink:1:TOKEN--><p>公开前台正文</p><!--/npcink:1:TOKEN-->';
	foreach ( array( 401, 403, 404, 405, 410 ) as $code ) {
		$front = 'MENU' . $good . 'COMMENTS';
		expect_projection( '公开前台正文' === $text->project( $detail, $first, $local )['body'], 'Only the marked front-end content is returned' );
	}
	foreach ( array( 'login', $good . $good, str_replace( ':1:', ':5:', $good ), str_replace( 'TOKEN', 'old', $good ), str_repeat( 'a', 1048577 ) . $good ) as $front ) {
		expect_projection( ! isset( $text->project( $detail, $first, $local )['body'] ), 'No stale, ambiguous or oversized page' );
	}
	$front = $good;
	$permalink = 'https://site.invalid.evil/path';
	expect_projection( ! isset( $text->project( $detail, $first, $local )['body'] ), 'Offsite permalink rejected' );
	unset( $permalink );
	$page_status = 302;
	expect_projection( ! isset( $text->project( $detail, $first, $local )['body'] ), 'Redirects never followed' );
	unset( $page_status, $code );
	foreach ( array( 'invalid', str_repeat( ' ', 1048577 ) . $fixture, str_replace( 'false', 'true', $fixture ), str_replace( '"id":1', '"id":5', $fixture ) ) as $fixture ) {
		expect_projection( ! isset( $text->project( $detail, $first, $local )['body'] ), 'Invalid or guarded REST response' );
	}
	unset( $fixture );
	if ( $has_html ) {
		foreach ( array(
			'<!-- wp:paragraph {"align":"center","backgroundColor":"pale-pink"} --><p class="has-text-align-center has-pale-pink-background-color has-background">松树</p><!-- /wp:paragraph -->' => '松树',
			'<p>松树</p><p class="has-background has-vivid-purple-background-color">海边</p>' => '松树 海边',
			'<h2 id="chapter" class="wp-block-heading">松树</h2><p>海边</p>' => array( '松树 海边', '## 松树 海边' ),
			'<p class="has-text-align-center">松<a href="https://private.invalid/" target="_blank" rel="noopener noreferrer">树</a></p>' => '松树',
			'<!-- wp:table --><figure class="wp-block-table"><table class="has-fixed-layout"><tbody><tr><td>松树</td><td>海边</td></tr></tbody></table></figure><!-- /wp:table -->' => array( '松树 海边', '| 松树 | 海边 |' ),
			'<!-- wp:columns --><div class="wp-block-columns"><div class="wp-block-column"><blockquote><p>松树</p><cite>海边</cite></blockquote></div></div><!-- /wp:columns -->' => '松树 海边',
			'<ol start="3"><li>松树</li><li>海边</li></ol>' => array( '松树 海边', '3. 松树 4. 海边' ),
			'<p>松树</p><hr class="wp-block-separator"/><pre class="wp-block-code"><code>海边</code></pre>' => '松树 海边',
		) as $source => $expected ) {
			$post->post_content = $source;
			$post->post_excerpt = $source;
			$rich = $text->project( $detail, $detail_args, $local + array( 'content' => $source ) );
			list( $excerpt, $projected ) = is_array( $expected ) ? $expected : array( $expected, $expected );
			expect_projection( $excerpt === $rich['manual_excerpt'], 'Manual excerpt remains static' );
			expect_projection( 2 === $text->project( $list, $lookup, $sample )['matches'], 'Full-field search must use the same visible text' );
		}
		$post->post_excerpt = '作者原摘';
	}
	$post->post_content = str_repeat( '雨', 10000 ) . "\n\n末尾唯一事实。";
	$body = $local + array( 'content' => $post->post_content );
	$a = $text->project( $detail, $first, $body );
	expect_projection( $post->post_content === $a['body'] && ! $a['truncated'] && 0 === $a['body_offset'] && ! isset( $a['next_offset'] ), 'One default detail reads all ordinary and medium-long safe text, retaining paragraphs' );
	$a = Smart_Ask_Projection::limit_body( $a, 12001 );
	$b = $text->project( $detail, $first + array( 'offset' => $a['next_offset'] ), $body );
	expect_projection( 12000 === $a['next_offset'] && 12000 === $b['body_offset'] && $a['truncated'] && $b['truncated'] && $post->post_content === $a['body'] . $b['body'] && ! isset( $b['next_offset'] ), 'Byte continuation on character boundaries covers the source once; a suffix alone is partial' );
	expect_projection( ! isset( $text->project( $detail, $first + array( 'offset' => 12001 ), $body )['body'] ), 'Offset within a UTF-8 character never returns corrupt text' );
	foreach ( array( 'body,manual_excerpt,comments_open,link', 'link,comments_open,manual_excerpt,body' ) as $fields ) {
		$partial = $text->project( $detail, $first + array( 'offset' => 99999, 'fields' => $fields ), $body );
		expect_projection( array( 'body' ) === $partial['unavailable_fields'] && true === $partial['link'] && false === $partial['comments_open'] && '作者原摘' === $partial['manual_excerpt'], 'Missing text never erases sibling fields in either order' );
	}
	$post->post_content = str_repeat( '雪', 10000 ) . "\n\n末尾唯一事实。";
	$fresh = $local + array( 'content' => $post->post_content );
	$changed = $text->project( $detail, $first + array( 'offset' => $a['next_offset'], 'fields' => 'body,comments_open' ), $fresh );
	expect_projection( ! isset( $changed['body'] ) && array( 'body' ) === $changed['unavailable_fields'] && false === $changed['comments_open'], 'A fresh matching raw response cannot continue a different snapshot of the same byte length' );
	$post->post_content = str_repeat( '雨', 42000 );
	$limit = $text->project( $detail, $first, $local + array( 'content' => $post->post_content ) );
	expect_projection( 126000 === $limit['body_bytes'] && $limit['body'] === $post->post_content && ! $limit['truncated'], 'Public text may exceed the old static source ceiling' );
	$post->post_content = '';
	expect_projection( '' === $text->project( $detail, $first, $local + array( 'content' => '' ) )['body'], 'Empty public body is observable' );
} else {
	expect_projection( ! isset( $value['body'] ), 'No byte-sliced body when multibyte support is unavailable' );
}
foreach ( array( '[b2_insert_post id=2]&nbsp;', '<p>[b2_insert_post id=2]</p>', '<p class="has-background has-private-background-color">松树</p>', '<p class="has-background hidden">松树</p>', '<p class="has-pale-pink-background-color has-background" hidden>松树</p>', '<script>松树</script>', '<a hidden href="#">松树</a>', '<div class="wp-block-group hidden">松树</div>', '<p style="display:none">松树</p>', '<div aria-hidden="true">松树</div>', '<!-- wp:paragraph {"metadata":{"bindings":{}}} --><p>松树</p>', '<!-- wp:block {"ref":42} /--><p>松树</p>', '<p>松树</p><div', '<p>松树&#91;private&#93;</p>', '<p>松树a<sup>&#64;</sup>b.invalid</p>', '[private]松树[/private]', '<p hidden>松树</p>', '<!-- wp:private -->松树<!-- /wp:private -->', str_repeat( 'x', 50000 ) . 'a&#64;b.invalid 松树', str_repeat( 'x', 120001 ) ) as $unsafe ) {
	$post->post_content = $unsafe;
	expect_projection( $text->project( $list, $lookup, $sample )['scan_truncated'], 'Static scan rejects ambiguous source' );
}
expect_projection( array() === $text->project( $detail, $first, array( 'id' => 5 ) + $local ), 'Reject mismatched ability output' );
$post->post_password = 'changed';
expect_projection( array() === $text->project( $detail, $first, $local ) && null === $text->public_link( $first['reference'] ) && null === $text->prepare( $detail, $first ), 'Visibility rechecked even for cached reads and links' );
$post->post_password = '';

// Moderation state, attachment caption and image ALT are independent evidence.
$pending = array( 'status' => 'hold' );
expect_projection( null === $projection->prepare( $comments, $pending ) && 'hold' === $text->prepare( $comments, $pending )['status'] && 'pending_comments' === Smart_Ask_Projection::meaning( $comments, $pending, array() )['kind'], 'Opt-in pending count, never comment records' );
expect_projection( null === $text->prepare( $comments, array( 'status' => 'all' ) ) && array( 'total' => 5 ) === $text->project( $comments, $pending, array( 'total' => 5, 'items' => array( 'PRIVATE' ) ) ), 'No arbitrary status or comment text' );
$media = $prefix . 'list-media';
$alt = array( 'has_empty_alt' => true );
expect_projection( 'image' === $text->prepare( $media, $alt )['mime_type'] && null === $text->prepare( $media, $alt + array( 'mime_type' => 'video' ) ), 'Do not count audio or documents as images missing ALT' );
function remove_filter( $hook, $callback, $priority ) {
	foreach ( $GLOBALS['npcink_abilities_toolkit_unit_filters'][ $hook ] ?? array() as $key => $installed ) {
		if ( $callback === $installed ) unset( $GLOBALS['npcink_abilities_toolkit_unit_filters'][ $hook ][ $key ] );
	}
}
class WP_Query {
	public array $posts = array();
	public int $found_posts = 0;
	public function query( $args ) {
		$where = apply_filters( 'posts_where', '', $this );
		expect_projection( str_contains( $where, 'LENGTH(TRIM(wp_posts.post_excerpt)) = 0' ) && ! str_contains( json_encode( $args ), '_wp_attachment_metadata' ), 'Filter real captions before pagination' );
		expect_projection( '' === apply_filters( 'posts_where', '', new self() ), 'Do not change nested queries' );
		expect_projection( str_contains( json_encode( $args ), '_wp_attachment_image_alt' ), 'Preserve independent ALT predicate' );
		throw new RuntimeException( 'fixture query interrupted' );
	}
}
$GLOBALS['wpdb'] = (object) array( 'posts' => 'wp_posts' );
try {
	$reader->list_media( $alt + array( 'has_empty_caption' => true ) );
	throw new RuntimeException( 'Expected caption query' );
} catch ( RuntimeException $error ) {
	expect_projection( 'fixture query interrupted' === $error->getMessage(), $error->getMessage() );
}
expect_projection( empty( $GLOBALS['npcink_abilities_toolkit_unit_filters']['posts_where'] ), 'Remove caption filter even on failure' );
// The query pilot must not expand either of the previous catalog variants.
function wp_get_environment_type() { return $GLOBALS['query_env'] ?? 'local'; }
function admin_url( $path ) { return 'https://fixture.invalid/wp-admin/' . $path; }
$scoped = Smart_Ask_Projection::with_queries( static fn( $value ) => true );
$query  = array( 'mode' => 'list', 'has_empty_alt' => true, 'per_page' => 1 );
expect_projection( null === $text->prepare( $media, $query ) && null === $projection->prepare( $media, $query ), 'No change to default and text pilots' );
expect_projection( array( 'evidence_window' => true, 'evidence_query' => array( 'has_empty_alt' => true, 'mode' => 'list', 'per_page' => 1 ) ) === $scoped->prepare( $media, $query ), 'Raw request is a server-owned bounded window' );
foreach ( array( array( 'mode' => 'list', 'per_page' => 21 ), array( 'mode' => 'count', 'page' => 1 ), array( 'mode' => 'list', 'mime_type' => 'video' ), array( 'mode' => 'list', 'from' => '2026-02-30' ), array( 'mode' => 'count', 'from' => '2026-01-02', 'to' => '2026-01-01' ), array( 'from' => '2026-01-01' ), array( 'mode' => 'detail' ), array( 'evidence_window' => true ) ) as $bad ) {
	expect_projection( null === $scoped->prepare( $media, $bad ), 'Never broaden invalid request' );
}
foreach ( array( 61, 62 ) as $id ) {
	$GLOBALS['posts'][ $id ] = (object) array( 'ID' => $id, 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_password' => '', 'post_parent' => 0, 'post_title' => 'PRIVATE_FILE', 'post_date' => '2026-01-12 08:00:00', 'post_mime_type' => 'image/jpeg', 'post_excerpt' => 61 === $id ? '   ' : 'PRIVATE_CAPTION' );
}
function window_page( int $total, int $matched, array $rows, string $revision = 'a' ): array {
	return array( 'total' => $total, 'items' => array(), 'evidence_rows' => $rows, 'evidence_population' => array( 'matched_rows' => $matched, 'total' => $total, 'digest' => str_repeat( $revision, 64 ) ) );
}
$media_facts = array( 'missing_alt' => true, 'day' => '2026-01-12', 'mime_type' => 'image/jpeg', 'has_public_parent' => false );
$row_a = array( 'id' => 62, 'missing_caption' => false ) + $media_facts;
$row_b = array( 'id' => 61, 'missing_caption' => true ) + $media_facts;
$window = window_page( 2, 2, array( $row_a ) );
$one = $scoped->project( $media, $query, $window );
$changed = $scoped->project( $media, $query + array( 'page' => 2 ), window_page( 2, 2, array( $row_b ), 'b' ) );
$two = $scoped->project( $media, $query + array( 'page' => 2 ), window_page( 2, 2, array( $row_b ) ) );
$end = $scoped->project( $media, $query + array( 'page' => 3 ), window_page( 2, 2, array() ) );
expect_projection( ! $changed && 2 === $one['total'] && $one['has_more'] && ! $two['has_more'] && $two['truncated'] && 2 === $end['total'] && ! $end['items'], 'Refuse changed populations across pages, distinguish window from exact total' );
expect_projection( ! $one['items'][0]['missing_caption'] && $two['items'][0]['missing_caption'] && $one['items'][0]['reference'] !== $two['items'][0]['reference'], 'Stable tie break and distinct handles' );
$handle = $one['items'][0]['reference'];
$detail = array( 'mode' => 'detail', 'reference' => $handle );
expect_projection( array( 'mode' => 'detail', 'object_id' => 62 ) === $scoped->prepare( $media, $detail )['evidence_query'], 'Current media handle becomes one exact local ID, never a group reread' );
$detail_window = window_page( 1, 1, array( $row_a ) );
$item = $scoped->project( $media, $detail, $detail_window );
expect_projection( $handle === $item['item']['reference'] && ! str_contains( json_encode( array( $one, $item ) ), 'PRIVATE' ) && 'PRIVATE_FILE' === $scoped->location( $handle )['title'], 'Local identification is not outward evidence' );
expect_projection( null === Smart_Ask_Projection::with_queries( static fn( $s ) => true )->prepare( $media, $detail ) && null === $scoped->prepare( $comments, array( 'mode' => 'count', 'reference' => $handle ) ), 'No stale or cross-domain handles' );
expect_projection( array( 'total' => 1 ) === $scoped->project( $media, array( 'mode' => 'count', 'has_empty_caption' => true, 'from' => '2026-01-12', 'to' => '2026-01-12' ), window_page( 1, 1, array() ) ), 'Inclusive day filters before paging' );
$last = $scoped->project( $media, array( 'mode' => 'list', 'page' => 500, 'per_page' => 1 ), window_page( 10001, 10001, array( $row_a ) ) );
expect_projection( ! $last['has_more'] && $last['truncated'] && $last['page_limit_reached'] && 10001 === $last['total'], 'Terminal page distinguishes not fully listed from continuation' );
expect_projection( null === $scoped->prepare( $media, array( 'mode' => 'list', 'page' => 501 ) ), 'Unreachable next page rejected' );
$GLOBALS['posts'][62]->post_parent = 3;
$GLOBALS['posts'][3]->post_password = 'blocked';
expect_projection( ! $scoped->project( $media, $detail, $detail_window ) && null === $scoped->location( $handle ), 'Recheck protected parent after listing' );
$GLOBALS['posts'][62]->post_parent = 0;
$GLOBALS['posts'][1]->post_status = $GLOBALS['posts'][5]->post_status = 'publish';
$GLOBALS['posts'][1]->post_password = $GLOBALS['posts'][5]->post_password = '';
$pending_rows = window_page( 4, 2, array( array( 'id' => 5, 'count' => 3 ), array( 'id' => 1, 'count' => 1 ) ) );
$grouped = array( 'mode' => 'group', 'status' => 'hold' );
$groups = $scoped->project( $comments, $grouped, $pending_rows );
expect_projection( 4 === $groups['total'] && 2 === $groups['matched_rows'] && array( 3, 1 ) === array_column( $groups['items'], 'count' ), 'Count comments, rank visible parents' );
$follow = array( 'mode' => 'count', 'reference' => $groups['items'][0]['reference'], 'status' => 'approve' );
foreach ( array( $handle, $follow['reference'] ) as $wrong ) {
	foreach ( array( 'title', 'body' ) as $field ) {
		$issue = '';
		$bad_detail = array( 'reference' => $wrong, 'fields' => $field );
		expect_projection( null === $scoped->prepare( $prefix . 'get-post', $bad_detail, $issue ) && str_contains( $issue, '#number' ) && str_contains( $issue, 'list_comments mode=count' ) && ! str_contains( $issue, $wrong ), 'Reject cross-tool reads with a static local-link correction before field selection' );
	}
}
expect_projection( null === $scoped->prepare( $prefix . 'get-post', array( 'reference' => 'unknown', 'fields' => 'title' ), $issue ) && str_contains( $issue, 'list_posts' ) && ! str_contains( $issue, 'unknown' ), 'Unrecognized references do not expose invalid fields or suggest grouping posts' );
expect_projection( array( 'total' => 0 ) === $scoped->project( $comments, $follow, window_page( 0, 0, array() ) ), 'An authorized parent without approved rows really is zero' );
expect_projection( array( 'mode' => 'count', 'object_id' => 5, 'status' => 'approve' ) === $scoped->prepare( $comments, $follow )['evidence_query'], 'Status follow-up uses exact current parent only' );
expect_projection( ! $scoped->project( $comments, $follow, window_page( 2, 0, array() ) ), 'No nonzero count with zero groups' );
expect_projection( ! $scoped->project( $comments, $grouped, window_page( 5, 2, $pending_rows['evidence_rows'] ) ), 'Complete group sum must match total' );
foreach ( array( array( 'total' => 2 ), array( 'evidence_rows' => array_fill( 0, 201, array( 'id' => 1, 'count' => 1 ) ) ), array( 'evidence_rows' => array( array( 'id' => 1, 'count' => 2 ), array( 'id' => 1, 'count' => 2 ) ) ) ) as $bad ) {
	expect_projection( ! $scoped->project( $comments, $grouped, $bad + $pending_rows ), 'Reject incomplete or duplicated counts' );
}

$issued = $scoped->project( $prefix . 'list-posts', array( 'post_type' => 'post' ), array( 'total' => 1, 'items' => array( array( 'id' => 1 ) ) ) );
$post_ref = $issued['items'][0]['reference'];
$by_article = array( 'mode' => 'count', 'reference' => $post_ref, 'status' => 'hold', 'post_type' => 'post' );
expect_projection( array( 'mode' => 'count', 'object_id' => 1, 'post_type' => 'post', 'status' => 'hold' ) === $scoped->prepare( $comments, $by_article )['evidence_query'], 'Explicit count accepts an issued article reference' );
expect_projection( array( 'total' => 1 ) === $scoped->project( $comments, $by_article, window_page( 1, 1, array() ) ), 'An authorized bound article has its own exact total' );
expect_projection( 1 === $scoped->prepare( $comments, array( 'reference' => $post_ref, 'status' => 'hold' ) )['post_id'], 'Omitted mode retains legacy input' );
expect_projection( null === $scoped->prepare( $comments, array( 'post_type' => 'post' ), $issue ) && str_contains( $issue, 'explicit mode' ), 'Post type never falls back to an unfiltered legacy count' );
expect_projection( null === $scoped->prepare( $comments, array_replace( $by_article, array( 'post_type' => 'page' ) ), $issue ) && str_contains( $issue, 'must match' ), 'A narrower type cannot redefine an article reference' );
expect_projection( null === Smart_Ask_Projection::with_queries( static fn( $s ) => true )->prepare( $comments, $by_article ), 'Stale article handle fails closed' );
$local_window = $unavailable = false;
$GLOBALS['posts'][5]->post_type = 'page';
expect_projection( ! $scoped->project( $comments, $grouped + array( 'post_type' => 'post' ), $pending_rows ), 'A wrong-type row cannot back an exact total or ranking' );
expect_projection( null === $scoped->prepare( $comments, $follow, $issue, $local_window, $unavailable ) && $unavailable, 'Retyped parent invalidates a previously issued group handle' );
$GLOBALS['posts'][5]->post_type = 'post';
$GLOBALS['posts'][1]->post_type = 'page';
expect_projection( null === $scoped->prepare( $comments, array( 'reference' => $post_ref ), $issue, $local_window, $unavailable ) && $unavailable && null === $scoped->prepare( $comments, $by_article, $issue, $local_window, $unavailable ), 'Retyping invalidates the article reference with explicit and omitted mode' );
expect_projection( ! $scoped->project( $comments, array( 'reference' => $post_ref ), array( 'total' => 0, 'items' => array() ) ), 'If the type changed after execute, even a raw legacy zero is unavailable' );
$GLOBALS['posts'][1]->post_type = 'post';
$GLOBALS['posts'][1]->post_password = 'protected';
expect_projection( null === $scoped->prepare( $comments, $by_article, $issue, $local_window, $unavailable ) && $unavailable && ! $scoped->project( $comments, $by_article, window_page( 0, 0, array() ) ), 'Lost visibility is unavailable, never zero or safe correction' );
$GLOBALS['posts'][1]->post_password = '';
$term_meaning = Smart_Ask_Projection::meaning( $prefix . 'list-taxonomy-terms', array( 'taxonomy' => 'category' ), array( 'total' => 1 ) );
expect_projection( str_contains( $term_meaning['count'], 'Not a public article or date-window total' ) && 'exact_for_filter' === $term_meaning['total'], 'Association counts and filtered term cardinality have separate meanings' );
$GLOBALS['denied'] = 'moderate_comments';
expect_projection( ! $scoped->project( $comments, $grouped, $pending_rows ), 'Review permission rechecked' );
unset( $GLOBALS['denied'] );
$GLOBALS['query_env'] = 'production';
expect_projection( ! $scoped->project( $media, $query, $window ) && ! $scoped->project( $comments, $grouped, $pending_rows ), 'No controlled window in production' );
echo "Smart Ask projection checks passed.\n";
