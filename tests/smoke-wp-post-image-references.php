<?php
/**
 * Selected-post image inventory cases for the real WordPress smoke suite.
 *
 * @package NpcinkAbilitiesToolkit
 */

( static function ( $admin_id, $subscriber_id ) {
	$assert = 'npcink_abilities_toolkit_smoke_assert';
	$id = 'npcink-abilities-toolkit/list-post-image-references';
	$ability = wp_get_ability( $id );
	$assert( $ability instanceof WP_Ability, 'Local post image inventory is registered.' );
	$assert( false === $ability->get_meta_item( 'show_in_rest' ) && empty( $ability->get_meta_item( 'mcp' )['public'] ), 'Post image inventory is not exposed through REST or MCP.' );
	$assert( empty( npcink_abilities_toolkit_smoke_local_abilities()[ $id ]['project_to_npcink_catalog'] ), 'Post image inventory does not project to the Core catalog.' );
	$run = 'npcink-inventory-' . wp_generate_uuid4();
	$upload = wp_get_upload_dir();
	$dir = $upload['basedir'] . '/' . $run;
	$base = $upload['baseurl'] . '/' . $run;
	$assert( wp_mkdir_p( $dir ), 'Post image inventory fixture upload directory created.' );
	$create_post = static function ( $body ) use ( $assert, $admin_id, $run ) {
		$post = wp_insert_post( array( 'post_title' => $run, 'post_content' => $body, 'post_type' => 'post', 'post_status' => 'draft', 'post_author' => $admin_id ), true );
		$assert( ! is_wp_error( $post ) && $post > 0, 'Inventory draft fixture created.' );
		npcink_abilities_toolkit_smoke_register_post_fixture( $post );
		return $post;
	};
	$files = array();
	$cleanup_files = static function () use ( &$files, $dir ) {
		foreach ( array_unique( $files ) as $file ) {
			if ( is_link( $file ) || is_file( $file ) ) {
				unlink( $file );
			}
		}
		if ( is_dir( $dir ) ) {
			rmdir( $dir );
		}
	};
	register_shutdown_function( $cleanup_files );
	$create_image = static function ( $name, $mime, $bytes, $parent ) use ( $assert, $admin_id, $dir, $base, $run, &$files ) {
		$path = $dir . '/' . $name;
		if ( null !== $bytes ) {
			$files[] = $path;
			$assert( $bytes === file_put_contents( $path, str_repeat( 'a', $bytes ) ), 'Synthetic image byte fixture written.' );
		}
		$attachment = wp_insert_attachment( array( 'post_title' => $run, 'post_mime_type' => $mime, 'post_status' => 'inherit', 'post_author' => $admin_id, 'guid' => $base . '/' . $name ), $path, $parent, true );
		$assert( ! is_wp_error( $attachment ) && $attachment > 0 && $run . '/' . $name === get_post_meta( $attachment, '_wp_attached_file', true ), 'Inventory attachment fixture created.' );
		npcink_abilities_toolkit_smoke_register_attachment_fixture( $attachment );
		return $attachment;
	};
	$img = static function ( $url, $hint = 0 ) {
		return '<img src="' . esc_attr( $url ) . '"' . ( $hint ? ' class="wp-image-' . $hint . '"' : '' ) . '>';
	};
	$http_attempts = 0;
	$observe_http = static function () use ( &$http_attempts ) {
		++$http_attempts;
		return new WP_Error( 'inventory_fixture_no_network' );
	};
	add_filter( 'pre_http_request', $observe_http );
	try {
		$owner = $create_post( '' );
		$shared = $create_image( 'shared.jpg', 'image/jpeg', 1280, $owner );
		$small = $create_image( 'classless.png', 'image/png', 100, $owner );
		$missing = $create_image( 'offline.jpg', 'image/jpeg', null, $owner );
		$create_image( 'attached-but-unused.jpg', 'image/jpeg', 1500, $owner );
		$create_image( 'ambiguous.jpg', 'image/jpeg', 99, $owner );
		$create_image( 'ambiguous.jpg', 'image/jpeg', null, $owner );
		wp_update_attachment_metadata( $shared, array( 'file' => $run . '/shared.jpg', 'filesize' => 11, 'sizes' => array( 'thumbnail' => array( 'file' => 'shared-150x150.jpg' ) ) ) );
		wp_update_attachment_metadata( $missing, array( 'file' => $run . '/offline.jpg', 'filesize' => 9999 ) );
		$body = '<!-- wp:gallery --><figure><!-- wp:image {"id":' . $shared . '} --><figure>' . $img( $base . '/shared-150x150.jpg', $shared ) . '</figure><!-- /wp:image --></figure><!-- /wp:gallery -->'
			. $img( $base . '/shared.jpg', $shared ) . $img( wp_parse_url( $base, PHP_URL_PATH ) . '/classless.png?cache=1' )
			. $img( $base . '/offline.jpg', $missing ) . $img( 'https://outside.example.invalid/shared.jpg', $shared )
			. $img( $base . '/classless.png', $shared ) . $img( $base . '/ambiguous.jpg' );
		$first = $create_post( $body );
		$second = $create_post( $img( $base . '/shared.jpg' ) );
		update_post_meta( $second, '_thumbnail_id', $shared );
		$args = array( 'post_ids' => array( $second, $first, $owner, $first ) );
		$result = $ability->execute( $args );
		$assert( ! is_wp_error( $result ), 'Post image inventory round-trips via the real ability schema.' );
		$rows = array_column( $result['items'], null, 'attachment_id' );
		$assert( array( $shared, $small, $missing ) === array_keys( $rows ), 'Only identified saved references are listed, not unattached usage, duplicates or ambiguous URLs.' );
		$assert( array( $first, $second ) === $rows[ $shared ]['body_post_ids'] && array( $second ) === $rows[ $shared ]['featured_post_ids'], 'Body references are deduplicated across posts and retain featured usage of the same image.' );
		$assert( 1280 === $rows[ $shared ]['bytes'] && 100 === $rows[ $small ]['bytes'] && ! isset( $rows[ $missing ]['bytes'] ) && 1 === $result['unknown_size_count'], 'Local primary bytes override stale metadata and missing bytes are unknown.' );
		$variant_only_post = $create_post( $img( $base . '/shared-150x150.jpg', $shared ) );
		$variant = $ability->execute( array( 'post_ids' => array( $variant_only_post ) ) );
		$assert( ! is_wp_error( $variant ) && array( $shared ) === array_column( $variant['items'], 'attachment_id' ) && 1280 === $variant['items'][0]['bytes'], 'A saved registered subsize resolves to its attachment and reports the primary size.' );
		$assert( 3 === $result['unresolved_count'] && ! $result['scan_truncated'], 'Offsite, conflicting and ambiguous references remain unresolved.' );
		$assert( ! str_contains( wp_json_encode( $result ), $run ) && ! str_contains( wp_json_encode( $result ), 'outside.example.invalid' ), 'Payload does not contain article content, URLs, file paths or titles.' );
		$filtered = $ability->execute( $args + array( 'mime_type' => 'image/jpeg', 'min_bytes' => 1000 ) );
		$assert( ! is_wp_error( $filtered ) && array( $shared ) === array_column( $filtered['items'], 'attachment_id' ) && 1 === $filtered['unknown_size_count'], 'MIME and byte filters never treat an unknown size as matching.' );
		$no_covers = $ability->execute( $args + array( 'exclude_featured' => true ) );
		$assert( ! is_wp_error( $no_covers ) && array( $small, $missing ) === array_column( $no_covers['items'], 'attachment_id' ), 'Excluding featured images excludes a shared image featured in any selected post.' );
		$limited = $ability->execute( $args + array( 'limit' => 1 ) );
		$assert( ! is_wp_error( $limited ) && 3 === $limited['matched_count'] && 1 === count( $limited['items'] ) && $limited['items_truncated'] && ! $limited['scan_truncated'], 'Result limit and scan truncation are independent.' );
		$outside_file = tempnam( get_temp_dir(), 'npcink-inventory-' );
		$assert( is_string( $outside_file ), 'Outside-root file fixture created.' );
		$link_path = $dir . '/symlink.jpg';
		$files[] = $link_path;
		$files[] = $outside_file;
		file_put_contents( $outside_file, 'outside-root' );
		$assert( symlink( $outside_file, $link_path ), 'Outside-root symlink fixture created.' );
		$link = $create_image( 'symlink.jpg', 'image/jpeg', null, $owner );
		$link_post = $create_post( $img( $base . '/symlink.jpg', $link ) );
		$link_result = $ability->execute( array( 'post_ids' => array( $link_post ) ) );
		$assert( ! is_wp_error( $link_result ) && array( $link ) === array_column( $link_result['items'], 'attachment_id' ) && 1 === $link_result['unknown_size_count'] && ! isset( $link_result['items'][0]['bytes'] ), 'An out-of-root symlink is never measured even if the attachment is authorized.' );
		$many_tags = $create_post( str_repeat( $img( $base . '/shared.jpg', $shared ), 150 ) . $img( $base . '/classless.png', $small ) );
		$tag_limited = $ability->execute( array( 'post_ids' => array( $many_tags ) ) );
		$assert( ! is_wp_error( $tag_limited ) && $tag_limited['scan_truncated'] && array( $shared ) === array_column( $tag_limited['items'], 'attachment_id' ), 'Image-tag budget stops scanning and reports partial evidence.' );
		$huge = $create_post( str_repeat( 'x', 262145 ) . $img( $base . '/classless.png', $small ) );
		update_post_meta( $huge, '_thumbnail_id', $shared );
		$huge_result = $ability->execute( array( 'post_ids' => array( $huge ) ) );
		$assert( ! is_wp_error( $huge_result ) && $huge_result['scan_truncated'] && array( $shared ) === array_column( $huge_result['items'], 'attachment_id' ), 'Oversized bodies are not parsed but their featured images are still checked.' );
		$lookups = '';
		for ( $i = 0; $i < 20; ++$i ) {
			$lookups .= $img( $base . '/unknown-' . $i . '.jpg' );
		}
		$lookup_post = $create_post( $lookups . $img( $base . '/classless.png' ) . $img( $base . '/shared.jpg', $shared ) );
		$lookup_limited = $ability->execute( array( 'post_ids' => array( $lookup_post ) ) );
		$assert( ! is_wp_error( $lookup_limited ) && $lookup_limited['scan_truncated'] && 21 === $lookup_limited['unresolved_count'] && array( $shared ) === array_column( $lookup_limited['items'], 'attachment_id' ), 'Distinct classless exact lookups are capped without blocking ID-backed references.' );
		$assert( is_wp_error( $ability->execute( array( 'post_ids' => array_fill( 0, 6, $first ) ) ) ) && is_wp_error( $ability->execute( array( 'post_ids' => array( $first ), 'commit' => true ) ) ), 'Input schema rejects overscope and write-like directives.' );

		$denied_covers = array( $create_post( '' ), $create_post( '' ) );
		foreach ( $denied_covers as $cover_post ) {
			update_post_meta( $cover_post, '_thumbnail_id', $missing );
		}

		$restricted = static function ( $caps, $cap, $user_id, $params ) use ( $second, $missing ) {
			return 'edit_post' === $cap && in_array( (int) ( $params[0] ?? 0 ), array( $second, $missing ), true ) ? array( 'do_not_allow' ) : $caps;
		};
		add_filter( 'map_meta_cap', $restricted, 10, 4 );
		try {
			$assert( is_wp_error( $ability->execute( $args ) ), 'One denied post fails the entire selected scope without partial results.' );
			$redacted = $ability->execute( array( 'post_ids' => array( $first ) ) );
			$assert( ! is_wp_error( $redacted ) && array( $shared, $small ) === array_column( $redacted['items'], 'attachment_id' ) && 4 === $redacted['unresolved_count'], 'An inaccessible attachment does not expose an ID, MIME or bytes.' );
			$cover_result = $ability->execute( array( 'post_ids' => $denied_covers ) );
			$assert( ! is_wp_error( $cover_result ) && array() === $cover_result['items'] && 2 === $cover_result['unresolved_count'], 'Two posts with the same inaccessible cover count as two unresolved references without disclosing the attachment.' );
		} finally {
			remove_filter( 'map_meta_cap', $restricted, 10 );
		}
		wp_set_current_user( $subscriber_id );
		$assert( is_wp_error( $ability->execute( $args ) ), 'A subscriber cannot run the local ability.' );
		wp_set_current_user( $admin_id );
		$assert( ! npcink_abilities_toolkit_smoke_has_ability_name( npcink_abilities_toolkit_smoke_rest_catalog( 'npcink-abilities-toolkit', 'Provider REST catalog is readable for exposure check.' ), $id ), 'REST catalog does not advertise the local ability.' );
		$rest_run = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/' . $id . '/run' );
		$rest_run->set_param( 'input', $args );
		$assert( 400 <= rest_do_request( $rest_run )->get_status(), 'Even an administrator cannot execute the local-only inventory via REST.' );
		$assert( 0 === $http_attempts && $body === get_post_field( 'post_content', $first, 'raw' ) && $shared === (int) get_post_meta( $second, '_thumbnail_id', true ) && 1280 === filesize( $dir . '/shared.jpg' ), 'Inventory performs no HTTP request and preserves content, cover and local file.' );
	} finally {
		wp_set_current_user( $admin_id );
		remove_filter( 'pre_http_request', $observe_http );
		$cleanup_files();
	}
} )( $admin_id, $subscriber_id );
