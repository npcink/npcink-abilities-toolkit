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
	$custom_id = 0;
	try {
		$own_id = $create( array( 'post_author' => $author_id, 'post_status' => 'publish', 'post_name' => sanitize_title( $title ), 'post_content' => 'Unchanged fixture.' ) );
		$other_id = $create( array() );
		$custom_id = $create( array( 'post_type' => $type ) );
		$assert( 'ambiguous' === $resolve->execute( array( 'title' => $title ) )['resolution'], 'An exact title can match multiple content types without guessing.' );
		$custom = $resolve->execute( array( 'title' => $title, 'post_type' => $type ) );
		$assert( 'resolved' === $custom['resolution'] && $custom_id === $custom['candidates'][0]['post_id'], 'The type filter uniquely resolves the custom content.' );
		$url = get_permalink( $own_id );
		$by_url = $resolve->execute( array( 'url' => $url, 'post_type' => 'post' ) );
		$assert( 'resolved' === $by_url['resolution'] && $own_id === $by_url['candidates'][0]['post_id'], 'A same-origin permalink resolves to its exact post.' );
		$assert( 'not_found' === $resolve->execute( array( 'url' => $url, 'post_type' => 'page' ) )['resolution'], 'A URL cannot bypass the post type filter.' );
		$assert( is_wp_error( $resolve->execute( array( 'url' => 'https://example.invalid/' . sanitize_title( $title ) ) ) ), 'A foreign URL never falls back to the matching local slug.' );
		$assert( is_wp_error( $resolve->execute( array( 'slug' => sanitize_title( $title ), 'title' => $title ) ) ), 'A request must supply exactly one selector.' );
		$assert( 'not_found' === $resolve->execute( array( 'title' => 'Toolkit discovery' ) )['resolution'], 'A partial title is not a match.' );
		$literal_title = $title . ' \\ example';
		$literal_id = $create( array( 'post_title' => wp_slash( $literal_title ) ) );
		$literal = $resolve->execute( array( 'title' => $literal_title ) );
		$assert( 'resolved' === $literal['resolution'] && $literal_id === $literal['candidates'][0]['post_id'], 'Exact title matching preserves literal backslashes.' );
		$assert( 'resolved' === $resolve->execute( array( 'slug' => sanitize_title( $title ), 'post_type' => 'post' ) )['resolution'], 'Slug matching remains available.' );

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
		$assert( 'resolved' === $scoped['resolution'] && array( $own_id ) === array_column( $scoped['candidates'], 'post_id' ), 'Another author cannot see the administrator draft or its count.' );
		$hidden_url = $resolve->execute( array( 'url' => home_url( '/?p=' . $other_id ) ) );
		$assert( 'not_found' === $hidden_url['resolution'] && array() === $hidden_url['candidates'], 'An inaccessible object has the same result as a missing one.' );
		wp_set_current_user( $subscriber_id );
		$assert( is_wp_error( $resolve->execute( array( 'title' => $title ) ) ) && is_wp_error( $list->execute( array( 'include_details' => true ) ) ), 'A subscriber cannot execute either edit_posts-gated discovery ability.' );
		wp_set_current_user( $admin_id );

		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/npcink-abilities-toolkit/resolve-post-target/run' );
		$request->set_query_params( array( 'input' => array( 'title' => $title, 'post_type' => $type ) ) );
		$response = rest_do_request( $request );
		$assert( 200 === $response->get_status() && 'resolved' === $response->get_data()['resolution'], 'The Ability runs through the official authenticated REST surface.' );

		// Force a capped scan with one visible early match and a second past the scan limit.
		for ( $i = 0; $i < 49; ++$i ) {
			$create( array() );
		}
		$create( array( 'post_author' => $author_id ) );
		$limited = $resolve->execute( array( 'title' => $title, 'post_type' => 'post' ) );
		$assert( 'ambiguous' === $limited['resolution'] && 10 === count( $limited['candidates'] ), 'An ambiguous result returns at most ten authorized candidates.' );
		wp_set_current_user( $author_id );
		$limited = $resolve->execute( array( 'title' => $title, 'post_type' => 'post' ) );
		$assert( 'inconclusive' === $limited['resolution'] && array( $own_id ) === array_column( $limited['candidates'], 'post_id' ), 'A capped scan never falsely claims a unique match.' );
		$assert( 'Unchanged fixture.' === get_post_field( 'post_content', $own_id ) && 'publish' === get_post_status( $own_id ), 'Discovery did not change the post body or status.' );
	} finally {
		wp_set_current_user( $admin_id );
		if ( $custom_id > 0 ) {
			wp_delete_post( $custom_id, true );
		}
		unregister_taxonomy( $taxonomy );
		unregister_post_type( $type );
		unregister_post_type( $restricted_type );
	}
} )( $admin_id, $subscriber_id );
