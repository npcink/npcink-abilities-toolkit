<?php
/** Local image inventory window. No run state or transport. */
namespace Npcink_Abilities_Toolkit\Packages\Read_Definitions;

defined( 'ABSPATH' ) || exit;

final class Media_Inventory_Cursor {
	/** @internal Host passes its existing inventory reader. Never expose raw candidates as tool results. */
	public static function read( int $after, int $size, callable $inventory ): array|\WP_Error {
		global $wpdb;
		if ( ! current_user_can( 'upload_files' ) ) {
			return new \WP_Error( 'npcink_abilities_toolkit_permission_denied', __( 'You do not have permission to read media inventory.', 'npcink-abilities-toolkit' ), array( 'status' => 403 ) );
		}
		$failure = new \WP_Error( 'npcink_media_window_unavailable', 'Media inventory unavailable.', array( 'status' => 503 ) );
		if ( $after < 0 || $size < 1 || $size > 10 ) {
			return $failure;
		}
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_type = %s AND post_status = %s AND post_mime_type LIKE %s ORDER BY ID ASC LIMIT %d",
				$after, 'attachment', 'inherit', 'image/%', $size + 1
			)
		);
		if ( $wpdb->last_error || ! is_array( $rows ) || count( $rows ) > $size + 1 || ! current_user_can( 'upload_files' ) ) {
			return $failure;
		}
		$ids = array();
		$previous = $after;
		foreach ( $rows as $value ) {
			if ( ! ( is_int( $value ) || is_string( $value ) ) || (string) (int) $value !== (string) $value || (int) $value <= $previous ) {
				return $failure;
			}
			$previous = (int) $value;
			$ids[] = $previous;
		}
		$more = count( $ids ) > $size;
		$ids = array_slice( $ids, 0, $size );
		$data = $ids ? $inventory( array( 'mime_type' => 'image', 'attachment_ids' => $ids, 'page' => 1, 'per_page' => $size ) ) : array( 'items' => array(), 'total' => 0 );
		if ( $data instanceof \WP_Error ) {
			return $data;
		}
		if ( ! is_array( $data ) || ! is_array( $data['items'] ?? null ) || ! current_user_can( 'upload_files' ) ) {
			return $failure;
		}
		// A filter may replace post__in results. Never advance on a foreign or duplicate row.
		$remaining = array_fill_keys( $ids, true );
		foreach ( $data['items'] as $item ) {
			$id = $item['attachment_id'] ?? null;
			if ( ! is_int( $id ) || ! isset( $remaining[ $id ] ) ) {
				return $failure;
			}
			unset( $remaining[ $id ] );
		}
		$data['continuation_has_more'] = $more;
		$data['continuation_after_id'] = $ids ? end( $ids ) : $after;
		return $data;
	}
}
