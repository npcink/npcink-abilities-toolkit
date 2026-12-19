<?php
/** Regression on the real HTML API. Only use the smoke suite's own disposable fixture. */
use Npcink_Abilities_Toolkit\Packages\Read_Definitions\Smart_Ask_Projection;

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'npcink_abilities_toolkit_smoke_register_post_fixture' ) || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Requires the WordPress smoke suite.' );
}

( static function () {
	$assert = 'npcink_abilities_toolkit_smoke_assert';
	$body   = '<!-- wp:group --><div class="wp-block-group"><h2 id="piano">钢琴</h2><p class="has-text-align-center has-pale-pink-background-color has-background">分<a target="_blank" href="https://example.invalid/" rel="noopener">声部</a></p></div><!-- /wp:group -->'
		. '<!-- wp:table --><figure class="wp-block-table"><table class="has-fixed-layout"><tbody><tr><td>松树</td><td>海边</td></tr></tbody></table></figure><!-- /wp:table -->';
	$id = wp_insert_post( array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Projection smoke ' . wp_generate_uuid4(),
		'post_content' => $body,
		'post_excerpt' => '<strong>手填</strong>',
	), true );
	$assert( ! is_wp_error( $id ) && $id > 0, 'Static page fixture created.' );
	npcink_abilities_toolkit_smoke_register_post_fixture( $id );
	$projection = Smart_Ask_Projection::with_public_text( static fn( $text ) => ! preg_match( '~https?://|password=|@~i', $text ) );
	$window     = array( 'total' => 1, 'items' => array( array( 'id' => $id ) ) );
	$list       = 'npcink-abilities-toolkit/list-posts';
	$ability    = wp_get_ability( $list );
	$assert( ! array_key_exists( 'public_statistics_window', $ability->get_input_schema()['properties'] ), 'The shared list does not publish a statistics flag.' );
	$ordinary = array( 'post_type' => 'page', 'public_titles_only' => true, 'search' => get_post( $id )->post_title, 'per_page' => 1 );
	$assert( is_wp_error( $ability->execute( $ordinary + array( 'public_statistics_window' => true ) ) ), 'The registered list rejects attempts to enable the local window.' );
	$normal = $ability->execute( $ordinary );
	$assert( is_array( $normal ) && 1 === $normal['per_page'] && array( $id ) === array_column( $normal['items'], 'id' ), 'Ordinary public titles remain a narrow pageable list.' );
	$first_page = $ordinary + array( 'page' => 1 );
	$local = $projection->read_post_window( $first_page );
	if ( in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ) {
		$assert( is_array( $local ) && 500 === $local['per_page'] && array( $id ) === array_column( $local['items'], 'id' ), 'The local Smart Ask sampler keeps the same public predicates.' );
	} else {
		$assert( is_wp_error( $local ), 'A non-development host cannot open the Smart Ask local window.' );
	}
	$assert( is_wp_error( $projection->read_post_window( $ordinary + array( 'page' => 2 ) ) ), 'The local sampler refuses a second page.' );
	$name       = 'npcink-abilities-toolkit/get-post';
	$rows       = $projection->project( $list, array( 'post_type' => 'page' ), $window );
	$args       = array( 'reference' => $rows['items'][0]['reference'], 'fields' => 'body,text_chars,manual_excerpt,link' );
	$input      = $projection->prepare( $name, $args );
	$raw        = wp_get_ability( $name )->execute( $input );
	$assert( is_array( $raw ), 'Page read succeeded.' );
	$url = add_query_arg( array( 'context' => 'view', '_fields' => 'id,content.rendered,content.protected' ), rest_url( 'wp/v2/pages/' . $id ) );
	$rendered = '<h2>公开钢琴</h2><p>合<strong>奏</strong><br>登记</p><p><a href="https://example.invalid/">签名</a></p>';
	$mock = static function ( $pre, $request, $target ) use ( $assert, $id, $url, &$rendered ) {
		$headers = array_change_key_case( $request['headers'], CASE_LOWER );
		$assert( $url === $target && 'GET' === $request['method'] && $request['reject_unsafe_urls'] && 0 === $request['redirection'], 'Only the safe page view request is allowed.' );
		$assert( empty( $request['cookies'] ) && ! array_intersect( array_keys( $headers ), array( 'authorization', 'cookie', 'x-wp-nonce' ) ), 'The page view must be anonymous.' );
		return array(
			'response' => array( 'code' => 200, 'message' => 'OK' ),
			'body'     => wp_json_encode( array( 'id' => $id, 'content' => array( 'protected' => false, 'rendered' => $rendered ) ) ),
		);
	};
	$detail = static function ( $fields ) use ( $mock, $projection, $name, $raw ) {
		add_filter( 'pre_http_request', $mock, 10, 3 );
		try {
			return $projection->project( $name, $fields, $raw );
		} finally {
			remove_filter( 'pre_http_request', $mock, 10 );
		}
	};
	$data = $detail( $args );
	$assert( true === $data['link'] && str_contains( $projection->public_link( $args['reference'] )['url'], '?page_id=' . $id ), 'A page gets a local page link.' );
	if ( function_exists( 'mb_strlen' ) ) {
		$expected = "公开钢琴\n合奏\n登记\n签名";
		$assert( $expected === $data['body'] && '手填' === $data['manual_excerpt'] && ! str_contains( wp_json_encode( $data, JSON_UNESCAPED_SLASHES ), 'https://example.invalid/' ), 'Anonymous rendered text preserves line breaks without Markdown or link targets.' );
		$assert( mb_strlen( '公开钢琴 合奏 登记 签名' ) === $data['text_chars'], 'Count visible text without generated markers.' );
		$prefix = Smart_Ask_Projection::limit_body( $data, 10 );
		$suffix = $detail( $args + array( 'offset' => $prefix['next_offset'] ) );
		$assert( $prefix['body'] . $suffix['body'] === $expected && strlen( $expected ) === $suffix['body_bytes'], 'Rendered text stitches on the exact UTF-8 byte cursor.' );
		foreach ( array( '' => '', '<p>清箱。</p><p>password=<em>DEMO_PRIVATE</em></p>' => null, '<p>清箱 https://example.invalid/readme</p>' => '清箱' ) as $rendered => $expected ) {
			$projected = $detail( $args );
			$assert( $expected === ( $projected['body'] ?? null ) && true === $projected['link'] && ( ( null === $expected ) === in_array( 'body', $projected['unavailable_fields'] ?? array(), true ) ), 'Empty, redacted and unavailable rendered text remain distinct.' );
			$assert( ! str_contains( wp_json_encode( $projected, JSON_UNESCAPED_SLASHES ), 'example.invalid' ) && ! str_contains( wp_json_encode( $projected ), 'DEMO_PRIVATE' ), 'Never send original URL or rejected text.' );
		}
		$match = $projection->project( $list, array( 'post_type' => 'page', 'body_contains' => '分声部' ), $window );
		$assert( 1 === $match['matches'] && ! $match['scan_truncated'], 'Page search uses stored static text independently of the rendered detail.' );
		global $wpdb;
		$table = '<table><caption>排班</caption><tr><th>时间</th><th>值班甲</th><th>值班乙</th></tr>';
		$lead = '<!-- wp:paragraph --><p>清箱</p><!-- /wp:paragraph -->';
		$tail = '<!-- wp:paragraph --><p>登记</p><!-- /wp:paragraph -->';
		$gallery = '<!-- wp:gallery --><figure class="wp-block-gallery">DEMO_PRIVATE</figure><!-- /wp:gallery -->';
		// Null means the static search must not count this page as checked.
		$cases = array(
			$lead . $gallery . $tail => null,
			$gallery => null,
			$lead . '<!-- wp:gallery --><div hidden><!-- /wp:gallery -->' . $tail => null,
			$lead . '<!-- wp:gallery --><div class="private"><!-- /wp:gallery -->' . $tail => null,
			$lead . $gallery . '<!-- wp:paragraph --><p>password=DEMO_PRIVATE</p><!-- /wp:paragraph -->' => null,
			'<ul><li><a href="https://example.invalid/" aria-label="DEMO_PRIVATE">清箱</a></li></ul>' => '清箱',
			'<p aria-hidden="true" aria-label="清箱">DEMO_PRIVATE</p>' => null,
			$lead . '<!-- wp:buttons --><div class="wp-block-buttons">DEMO_PRIVATE</div><!-- /wp:buttons -->' . $tail => null,
			$lead . $gallery . '<!-- wp:shortcode -->[private]DEMO_PRIVATE[/private]<!-- /wp:shortcode -->' . $tail => null,
			$lead . '<!-- wp:shortcode -->[private /]<!-- /wp:shortcode -->' . $tail => null,
			$lead . '<!-- wp:shortcode -->[private]<!-- /wp:shortcode -->' . $tail . '<!-- wp:shortcode -->[/private]<!-- /wp:shortcode -->' => null,
			$lead . '<!-- wp:shortcode -->[private][other]DEMO_PRIVATE[/private]<!-- /wp:shortcode -->' . $tail => null,
			$lead . '<!-- wp:shortcode -->[private]DEMO_PRIVATE[/wrong]<!-- /wp:shortcode -->' . $tail => null,
			$table . '<tr><td>周日</td><td>清箱</td><td></td></tr></table>' => '清箱',
			$table . '<tr><td>周日</td><td></td><td>清箱</td></tr></table>' => '清箱',
			'<h3>交接</h3><ol start="3"><li>清箱</li><li value="8">登记</li><li>签名</li></ol>' => '清箱',
			'<p>清箱[1]。详见 https://example.invalid/readme 。</p>' => '清箱',
			'' => '',
			'<table><tr><td rowspan="2">不能猜归属</td><td>清箱</td></tr><tr><td>登记</td></tr></table>' => null,
			'<table><tr><td>甲</td><td>乙</td></tr><tr><td>丙</td></tr></table>' => null,
			'<ol reversed><li>清箱</li></ol>' => null,
			'<ul><li>清箱<ul><li>登记</li></ul></li></ul>' => '清箱',
			'<ol><li><p>清箱</p><p>登记<br>签名</p></li></ol>' => '清箱',
			'<table><tr><td><p>松树</p><p>海边</p></td><td>时间<br>日期</td></tr></table>' => '松树',
			'<ul><li>清箱<ul><li>登记</li></ul>尾注</li></ul>' => null,
			'https://example.invalid/readme' => '',
			'<table><tr><th>https://example.invalid/readme</th><td>说明</td></tr></table>' => '说明',
			'<p>清箱。</p>[gallery]' => null,
			'<p>清箱。</p><p>password=<em>DEMO_PRIVATE</em></p>' => null,
			'<p>清箱 https://example.invalid/read?token=DEMO_PRIVATE</p>' => null,
			'<p>清箱 http://127.0.0.1/readme</p>' => null,
			'<p>清箱。</p><!-- wp:shortcode --><p>不外发</p><!-- /wp:shortcode -->' => null,
		);
		foreach ( $cases as $source => $needle ) {
			$assert( false !== $wpdb->update( $wpdb->posts, array( 'post_content' => $source ), array( 'ID' => $id ) ), 'Stored structural fixture.' );
			clean_post_cache( $id );
			$matches = $projection->project( $list, array( 'post_type' => 'page', 'body_contains' => $needle ?: 'URL omitted' ), $window );
			$assert( ( null === $needle ) === $matches['scan_truncated'] && (int) (bool) $needle === $matches['matches'], 'Static search excludes unsafe or partial text and never indexes URL placeholders.' );
		}

	}
} )();

// The light profile intentionally exposes core_wordpress_read only.
if ( 'light_core_read' === $npcink_abilities_toolkit_smoke_profile ) {
	npcink_abilities_toolkit_smoke_assert(
		! wp_has_ability( 'npcink-abilities-toolkit/list-media' ),
		'Light profile does not expose the optional media reader.'
	);
	return;
}
( static function () {
	global $wpdb;
	$assert  = 'npcink_abilities_toolkit_smoke_assert';
	$keyword = 'Caption contract ' . wp_generate_uuid4();
	$ids     = array();
	foreach ( array( 'empty' => '', 'space' => '   ', 'control' => "\t\n", 'filled' => 'Caption text' ) as $key => $caption ) {
		$id = wp_insert_attachment( array(
			'post_title'     => "$keyword $key",
			'post_status'    => 'inherit',
			'post_mime_type' => 'image/png',
			'post_date'      => sprintf( '2020-02-%02d 10:00:00', count( $ids ) + 1 ),
		), false, 0, true );
		$assert( ! is_wp_error( $id ) && $id > 0, 'Caption fixture created: ' . $key );
		npcink_abilities_toolkit_smoke_register_attachment_fixture( $id );
		// wp_insert_post can normalize excerpt whitespace; exercise the stored bytes deliberately.
		$assert( false !== $wpdb->update( $wpdb->posts, array( 'post_excerpt' => $caption ), array( 'ID' => $id ) ), 'Stored caption bytes: ' . $key );
		clean_post_cache( $id );
		$ids[ $key ] = $id;
	}
	update_post_meta( $ids['space'], '_wp_attachment_metadata', array( 'width' => 64 ) );
	update_post_meta( $ids['space'], '_wp_attachment_image_alt', 'Present ALT' );
	$ability = wp_get_ability( 'npcink-abilities-toolkit/list-media' );
	$args    = array( 'search' => $keyword, 'mime_type' => 'image/png' );
	$default = $ability->execute( $args );
	$assert( is_array( $default ) && 4 === $default['total'] && $default === $ability->execute( $args + array( 'has_empty_caption' => false ) ), 'Omitting the caption flag and false do not filter.' );
	$alt     = $ability->execute( $args + array( 'has_empty_alt' => true ) );
	$assert( is_array( $alt ) && array( $ids['filled'], $ids['control'], $ids['empty'] ) === array_column( $alt['items'], 'id' ), 'The ALT filter is independent from caption and metadata.' );
	$filtered = $args + array( 'has_empty_caption' => true );
	$both     = $ability->execute( $filtered + array( 'has_empty_alt' => true ) );
	$assert( is_array( $both ) && array( $ids['empty'] ) === array_column( $both['items'], 'id' ), 'Caption and ALT true select their intersection.' );
	foreach ( array( 1 => $ids['space'], 2 => $ids['empty'], 3 => null ) as $page => $expected ) {
		$out = $ability->execute( $filtered + array( 'page' => $page, 'per_page' => 1 ) );
		$assert( is_array( $out ) && ( $expected ? 2 : 0 ) === $out['total'] && ( $expected ? array( $expected ) : array() ) === array_column( $out['items'], 'id' ), 'Caption paging keeps empty/space, not tabs/newlines, and preserves raw out-of-range behavior.' );
	}
	$deny = static function ( $caps, $cap, $user, $args ) use ( $ids ) {
		return 'edit_post' === $cap && in_array( $args[0] ?? null, array( $ids['empty'], $ids['space'] ), true ) ? array( 'do_not_allow' ) : $caps;
	};
	add_filter( 'map_meta_cap', $deny, 30, 4 );
	try {
		$out = $ability->execute( $filtered );
		$assert( is_array( $out ) && 2 === $out['total'] && array() === $out['items'], 'The raw caption total is not the count of objects this caller can edit.' );
	} finally {
		remove_filter( 'map_meta_cap', $deny, 30 );
	}
} )();
