<?php
/**
 * Post discovery cases run by the WordPress smoke suite.
 *
 * @package NpcinkAbilitiesToolkit
 */

( static function ( $admin_id, $subscriber_id ) {
	$assert = 'npcink_abilities_toolkit_smoke_assert';
	$resolve = wp_get_ability( 'npcink-abilities-toolkit/resolve-post-target' );
	$list = wp_get_ability( 'npcink-abilities-toolkit/list-post-types' );
	$assert( $resolve instanceof WP_Ability && $list instanceof WP_Ability, 'Both post discovery abilities are registered.' );
	$assert( ! wp_has_ability( 'npcink-abilities-toolkit/resolve-url-to-post' ), 'The retired resolver has no alias.' );
	$run = wp_generate_uuid4();
	$title = 'Toolkit discovery ' . $run;
	$type = 'npctk_smoke_record';
	$restricted_type = 'npctk_smoke_locked';
	$taxonomy = 'npctk_smoke_subject';
	$author_id = wp_insert_user( array( 'user_login' => 'discovery-' . $run, 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
	$assert( ! is_wp_error( $author_id ), 'Author fixture exists for per-object denial checks.' );
	npcink_abilities_toolkit_smoke_register_user_fixture( $author_id );
	$create = static function ( $args ) use ( $title, $admin_id, $assert ) {
		$id = wp_insert_post( $args + array( 'post_title' => $title, 'post_type' => 'post', 'post_author' => $admin_id, 'post_status' => 'draft' ), true );
		$assert( ! is_wp_error( $id ) && $id > 0, 'Post discovery fixture created.' );
		npcink_abilities_toolkit_smoke_register_post_fixture( $id );
		return $id;
	};

	register_post_type( $type, array( 'public' => true, 'show_in_rest' => true, 'supports' => array( 'title', 'excerpt' ) ) );
	register_post_type( $restricted_type, array( 'public' => true, 'supports' => array( 'title' ), 'capabilities' => array( 'edit_posts' => 'manage_options' ) ) );
	register_taxonomy( $taxonomy, $type, array( 'public' => true ) );
	global $wp_rewrite;
	$original_matches = $wp_rewrite->matches;
	$wp_rewrite->matches = 'matches';
	$rules = $wp_rewrite->rewrite_rules();
	$wp_rewrite->matches = $original_matches;
	$fixture_rules = static function () use ( $rules ) {
		return $rules;
	};
	add_filter( 'pre_option_rewrite_rules', $fixture_rules );
	$custom_id = 0;
	$public_custom_id = 0;
	$private_custom_id = 0;
	$hierarchy_type = 'npctk_smoke_tree';
	$hierarchy_ids = array();
	try {
		$own_id = $create( array( 'post_author' => $author_id, 'post_status' => 'publish', 'post_name' => sanitize_title( $title ), 'post_content' => 'Unchanged fixture.', 'post_date' => '2020-01-01 00:00:00' ) );
		$other_id = $create( array() );
		$custom_id = $create( array( 'post_type' => $type ) );
		$assert( 'ambiguous' === $resolve->execute( array( 'title' => $title ) )['resolution'], 'An exact title can match multiple content types without guessing.' );
		$custom = $resolve->execute( array( 'title' => $title, 'post_type' => $type ) );
		$assert( 'inconclusive' === $custom['resolution'] && $custom_id === $custom['candidates'][0]['post_id'], 'The type filter suggests the matching custom content without claiming uniqueness.' );
		$custom_draft_url = get_permalink( $custom_id );
		$custom_by_id = $resolve->execute( array( 'url' => $custom_draft_url ) );
		$assert( 'resolved' === $custom_by_id['resolution'] && $custom_id === $custom_by_id['candidates'][0]['post_id'], 'A generated custom draft permalink resolves to the correct type and ID.' );
		$duplicate_drafts = array();
		if ( ! get_option( 'permalink_structure' ) ) {
			for ( $i = 0; $i < 51; ++$i ) {
				$duplicate_drafts[] = $create( array( 'post_type' => $type ) );
			}
		}
		$public_custom_id = $create( array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => 'Public ' . $title ) );
		$public_slug = get_post_field( 'post_name', $public_custom_id );
		foreach ( $duplicate_drafts as $draft_id ) {
			$hierarchy_ids[] = $draft_id;
			wp_update_post( array( 'ID' => $draft_id, 'post_name' => $public_slug ) );
			$assert( $draft_id < $public_custom_id && $public_slug === get_post_field( 'post_name', $draft_id ), 'An older draft shares the published custom post slug.' );
		}
		wp_update_post( array( 'ID' => $public_custom_id, 'post_parent' => $own_id ) );
		$public_by_url = $resolve->execute( array( 'url' => get_permalink( $public_custom_id ) ) );
		$assert( 'resolved' === $public_by_url['resolution'] && $public_custom_id === $public_by_url['candidates'][0]['post_id'], 'A generated custom published permalink resolves with plain or pretty permalinks.' );
		$private_custom_id = $create( array( 'post_type' => $type, 'post_status' => 'private', 'post_title' => 'Private ' . $title ) );
		$private_by_url = $resolve->execute( array( 'url' => get_permalink( $private_custom_id ) ) );
		$assert( 'resolved' === $private_by_url['resolution'] && $private_custom_id === $private_by_url['candidates'][0]['post_id'], 'An authorized editor can resolve a generated private custom permalink.' );
		if ( ! get_option( 'permalink_structure' ) ) {
			register_post_type( $hierarchy_type, array( 'public' => true, 'hierarchical' => true ) );
			for ( $i = 0; $i < 52; ++$i ) {
				$parent_id = $create( array( 'post_type' => $hierarchy_type, 'post_status' => 'publish', 'post_name' => sanitize_title( $run . '-' . $i ) ) );
				$child_id = $create( array( 'post_type' => $hierarchy_type, 'post_status' => 'publish', 'post_name' => 'shared-leaf', 'post_parent' => $parent_id ) );
				$hierarchy_ids[] = $parent_id;
				$hierarchy_ids[] = $child_id;
			}
			$tree_url = $resolve->execute( array( 'url' => get_permalink( $child_id ) ) );
			$assert( 'inconclusive' === $tree_url['resolution'] && array( $child_id ) === array_column( $tree_url['candidates'], 'post_id' ), 'A custom hierarchy query suggests the correct leaf without asserting uniqueness.' );
		}
		$url = get_permalink( $own_id );
		$by_url = $resolve->execute( array( 'url' => $url, 'post_type' => 'post' ) );
		$assert( 'resolved' === $by_url['resolution'] && $own_id === $by_url['candidates'][0]['post_id'], 'A same-origin permalink resolves to its exact post.' );
		if ( get_option( 'permalink_structure' ) ) {
			$colliding_draft = $create( array( 'post_name' => get_post_field( 'post_name', $own_id ), 'post_date' => '2020-01-02 00:00:00' ) );
			$assert( get_post_field( 'post_name', $colliding_draft ) === get_post_field( 'post_name', $own_id ), 'The newer draft shares the published post slug.' );
			$after_collision = $resolve->execute( array( 'url' => $url, 'post_type' => 'post' ) );
			$assert( $by_url['candidates'] === $after_collision['candidates'], 'A newer same-slug draft does not hide the canonical published candidate.' );
			wp_update_post( array( 'ID' => $colliding_draft, 'post_name' => $run . '-collision', 'post_title' => $title . ' collision' ) );
			$feed_target = $resolve->execute( array( 'url' => trailingslashit( $url ) . 'feed/' ) );
			$assert( 'not_found' === $feed_target['resolution'], 'A post feed endpoint is not the canonical post permalink.' );
			$encoded_id = $create( array( 'post_status' => 'publish', 'post_name' => '%e6%96%87-' . $run ) );
			$encoded_url = (string) get_permalink( $encoded_id );
			$encoded_variant = str_replace( '%e6%96%87', '%E6%96%87', $encoded_url );
			$assert( $encoded_variant !== $encoded_url, 'The URL fixture changes the case of a percent escape.' );
			$encoded_target = $resolve->execute( array( 'url' => $encoded_variant ) );
			$assert( 'resolved' === $encoded_target['resolution'] && $encoded_id === $encoded_target['candidates'][0]['post_id'], 'Percent escapes with different hex case resolve to the same pretty permalink.' );
			$literal_variant = str_replace( '%e6%96%87', "\u{6587}", $encoded_url );
			$assert( $encoded_target === $resolve->execute( array( 'url' => $literal_variant ) ), 'Literal UTF-8 and its percent-encoded spelling resolve identically.' );
			$rewritten_url = str_replace( '%e6%96%87', '%0a%e6%96%87', $encoded_url );
			$assert( is_wp_error( $resolve->execute( array( 'url' => $rewritten_url ) ) ), 'A path altered by URL sanitization is rejected instead of resolving a different URL.' );
			$posts_page = $create( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Posts ' . $title ) );
			$show_page = static function () {
				return 'page';
			};
			$show_posts_page = static function () use ( $posts_page ) {
				return $posts_page;
			};
			add_filter( 'pre_option_show_on_front', $show_page );
			add_filter( 'pre_option_page_for_posts', $show_posts_page );
			try {
				$posts_page_target = $resolve->execute( array( 'url' => get_permalink( $posts_page ) ) );
				$assert( 'resolved' === $posts_page_target['resolution'] && $posts_page === $posts_page_target['candidates'][0]['post_id'], 'The posts index permalink identifies its backing editable page.' );
			} finally {
				remove_filter( 'pre_option_show_on_front', $show_page );
				remove_filter( 'pre_option_page_for_posts', $show_posts_page );
			}
		}
		$assert( $by_url === $resolve->execute( array( 'url' => $url . '#section-2', 'post_type' => 'post' ) ), 'A URL fragment does not change the selected post.' );
		$home = wp_parse_url( home_url() );
		$default_port = 'https' === $home['scheme'] ? 443 : 80;
		$equivalent_url = $home['scheme'] . '://' . strtoupper( $home['host'] ) . ':' . $default_port . (string) wp_parse_url( $url, PHP_URL_PATH );
		$url_query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		$equivalent_url .= '' === $url_query ? '' : '?' . $url_query;
		if ( ! isset( $home['port'] ) ) {
			$assert( $by_url === $resolve->execute( array( 'url' => $equivalent_url, 'post_type' => 'post' ) ), 'The home authority is canonicalized for an equivalent host and default port.' );
		}
		$assert( 'not_found' === $resolve->execute( array( 'url' => home_url( '/?page_id=' . $own_id ) ) )['resolution'], 'A page selector must identify a page.' );
		$assert( 'not_found' === $resolve->execute( array( 'url' => home_url( '/?p=' . $custom_id ) ) )['resolution'], 'A bare post selector does not resolve a custom type.' );
		$original_home = home_url();
		$subdirectory_home = static function () use ( $original_home ) {
			return $original_home . '/blog';
		};
		add_filter( 'pre_option_home', $subdirectory_home );
		try {
			$assert( is_wp_error( $resolve->execute( array( 'url' => $original_home . '/blogger/example/' ) ) ), 'A sibling path with the same prefix is outside the site.' );
			$subdirectory_target = $resolve->execute( array( 'url' => $original_home . '/blog/?p=' . $own_id ) );
			$assert( 'resolved' === $subdirectory_target['resolution'] && $own_id === $subdirectory_target['candidates'][0]['post_id'], 'An index permalink under the site path remains valid.' );
		} finally {
			remove_filter( 'pre_option_home', $subdirectory_home );
		}
		$assert( is_wp_error( $resolve->execute( array( 'url' => home_url( '/?p=invalid' ) ) ) ), 'A non-numeric plain permalink selector is rejected.' );
		$assert( is_wp_error( $resolve->execute( array( 'url' => home_url( '/?p=1&type=post&extra=1' ) ) ) ), 'Unsupported query shapes are rejected.' );
		$assert( is_wp_error( $resolve->execute( array( 'url' => home_url( '/?s=editorial' ) ) ) ), 'A site search URL does not resolve to a post.' );
		$assert( is_wp_error( $resolve->execute( array( 'url' => home_url( '/content/?preview=true' ) ) ) ), 'A non-index URL with query parameters is not treated as a canonical permalink.' );
		$assert( 'not_found' === $resolve->execute( array( 'url' => $url, 'post_type' => 'page' ) )['resolution'], 'A URL cannot bypass the post type filter.' );
		$assert( is_wp_error( $resolve->execute( array( 'url' => 'https://example.invalid/' . sanitize_title( $title ) ) ) ), 'A foreign URL never falls back to the matching local slug.' );
		$assert( is_wp_error( $resolve->execute( array( 'slug' => sanitize_title( $title ), 'title' => $title ) ) ), 'A request must supply exactly one selector.' );
		$partial = $resolve->execute( array( 'title' => 'Toolkit discovery' ) );
		$assert( 'inconclusive' === $partial['resolution'] && array() === $partial['candidates'], 'A partial title does not return any candidates.' );
		$literal_title = $title . ' \\ example';
		$literal_id = $create( array( 'post_title' => wp_slash( $literal_title ) ) );
		$literal = $resolve->execute( array( 'title' => $literal_title ) );
		$assert( 'inconclusive' === $literal['resolution'] && $literal_id === $literal['candidates'][0]['post_id'], 'Exact title matching preserves literal backslashes.' );
		remove_filter( 'title_save_pre', 'trim' );
		try {
			$padded_id = $create( array( 'post_title' => ' ' . $title ) );
		} finally {
			add_filter( 'title_save_pre', 'trim' );
		}
		$padded = $resolve->execute( array( 'title' => ' ' . $title ) );
		$assert( 'inconclusive' === $padded['resolution'] && array( $padded_id ) === array_column( $padded['candidates'], 'post_id' ), 'Only the title with the requested leading space matches.' );
		$assert( ' ' . $title === $padded['candidates'][0]['title'], 'Candidate responses preserve the literal stored title.' );
		$slug = sanitize_title( $title );
		$slug_limit = '';
		$capture_limit = static function ( $limit, $query ) use ( $slug, &$slug_limit ) {
			if ( array( $slug ) === $query->get( 'post_name__in' ) ) {
				$slug_limit = $limit;
			}
			return $limit;
		};
		add_filter( 'post_limits', $capture_limit, 10, 2 );
		try {
			$by_slug = $resolve->execute( array( 'slug' => $slug, 'post_type' => 'post' ) );
		} finally {
			remove_filter( 'post_limits', $capture_limit, 10 );
		}
		$assert( 'inconclusive' === $by_slug['resolution'] && array( $own_id ) === array_column( $by_slug['candidates'], 'post_id' ), 'Slug matching returns the visible candidate for confirmation.' );
		$assert( 'LIMIT 0, 50' === trim( $slug_limit ), 'Slug discovery applies the scan cap at the SQL query boundary.' );

		$plain = $list->execute( array() );
		$detailed = $list->execute( array( 'include_details' => true ) );
		$plain_types = array_column( $plain['items'], null, 'post_type' );
		$detailed_types = array_column( $detailed['items'], null, 'post_type' );
		$assert( isset( $plain_types[ $type ] ) && ! isset( $plain_types[ $type ]['details'] ), 'Default type discovery returns the original shape.' );
		$details = $detailed_types[ $type ]['details'] ?? array();
		$assert( array( 'title', 'excerpt' ) === ( $details['supports'] ?? array() ), 'Detailed type discovery shows only enabled standard features.' );
		$assert( array( $taxonomy ) === ( $details['taxonomies'] ?? array() ), 'Detailed type discovery names a custom taxonomy.' );
		$assert( array( 'npcink-abilities-toolkit/list-posts', 'npcink-abilities-toolkit/search-posts', 'npcink-abilities-toolkit/get-post' ) === ( $details['read_ability_ids'] ?? array() ), 'Detailed type discovery suggests only registered, permitted Toolkit read IDs.' );

		wp_set_current_user( $author_id );
		$author_type_rows = array_column( $list->execute( array( 'include_details' => true ) )['items'], null, 'post_type' );
		$assert( isset( $author_type_rows[ $type ]['details'], $author_type_rows[ $restricted_type ] ) && ! isset( $author_type_rows[ $restricted_type ]['details'] ), 'Type details are omitted when the caller lacks the type-specific capability.' );
		$scoped = $resolve->execute( array( 'title' => $title, 'post_type' => 'post' ) );
		$assert( 'inconclusive' === $scoped['resolution'] && array( $own_id ) === array_column( $scoped['candidates'], 'post_id' ), 'An author can only see the editable candidate.' );
		$hidden_url = $resolve->execute( array( 'url' => home_url( '/?p=' . $other_id ) ) );
		$assert( 'not_found' === $hidden_url['resolution'] && array() === $hidden_url['candidates'], 'An inaccessible object has the same result as a missing one.' );
		wp_set_current_user( $subscriber_id );
		$assert( is_wp_error( $resolve->execute( array( 'title' => $title ) ) ) && is_wp_error( $list->execute( array( 'include_details' => true ) ) ), 'A subscriber cannot execute either edit_posts-gated discovery ability.' );
		wp_set_current_user( $admin_id );

		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/npcink-abilities-toolkit/resolve-post-target/run' );
		$request->set_query_params( array( 'input' => array( 'url' => $url, 'post_type' => 'post' ) ) );
		$response = rest_do_request( $request );
		$assert( 200 === $response->get_status() && 'resolved' === $response->get_data()['resolution'], 'The Ability runs through the official authenticated REST surface.' );
		$request->set_query_params( array( 'input' => array( 'title' => $title, 'url' => $url ) ) );
		$assert( 400 === rest_do_request( $request )->get_status(), 'The official REST surface rejects conflicting selector inputs.' );

		// Cross the scan limit using only records the author cannot edit.
		for ( $i = 0; $i < 49; ++$i ) {
			$create( array() );
		}
		$limited = $resolve->execute( array( 'title' => $title, 'post_type' => 'post' ) );
		$assert( 'ambiguous' === $limited['resolution'] && 10 === count( $limited['candidates'] ), 'An ambiguous result returns at most ten authorized candidates.' );
		wp_set_current_user( $author_id );
		$limited = $resolve->execute( array( 'title' => $title, 'post_type' => 'post' ) );
		$assert( $scoped === $limited, 'Inaccessible rows do not change the visible result across the scan limit.' );
		$create( array( 'post_author' => $author_id ) );
		$limited = $resolve->execute( array( 'title' => $title, 'post_type' => 'post' ) );
		$assert( 'inconclusive' === $limited['resolution'] && array( $own_id ) === array_column( $limited['candidates'], 'post_id' ), 'A capped scan never falsely claims a unique match.' );
		wp_set_current_user( $admin_id );
		wp_update_post( array( 'ID' => $own_id, 'post_title' => 'Other ' . $title ) );
		wp_set_current_user( $author_id );
		$limited = $resolve->execute( array( 'title' => $title, 'post_type' => 'post' ) );
		$assert( 'inconclusive' === $limited['resolution'] && array() === $limited['candidates'], 'A scan with no visible candidate does not claim absence when the editable item may be beyond the bound.' );
		$assert( 'Unchanged fixture.' === get_post_field( 'post_content', $own_id ) && 'publish' === get_post_status( $own_id ), 'Discovery did not change the post body or status.' );
	} finally {
		wp_set_current_user( $admin_id );
		foreach ( array_reverse( $hierarchy_ids ) as $hierarchy_id ) {
			wp_delete_post( $hierarchy_id, true );
		}
		if ( post_type_exists( $hierarchy_type ) ) {
			unregister_post_type( $hierarchy_type );
		}
		foreach ( array( $custom_id, $public_custom_id, $private_custom_id ) as $fixture_id ) {
			if ( $fixture_id > 0 ) {
				wp_delete_post( $fixture_id, true );
			}
		}
		remove_filter( 'pre_option_rewrite_rules', $fixture_rules );
		unregister_taxonomy( $taxonomy );
		unregister_post_type( $type );
		unregister_post_type( $restricted_type );
	}
} )( $admin_id, $subscriber_id );
