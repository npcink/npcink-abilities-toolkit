<?php
/**
 * Pure review projection for one replacement planner input. No live reads or grants.
 *
 * @package NpcinkAbilitiesToolkit
 */

namespace Npcink_Abilities_Toolkit\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Media_Replacement_Review {
	/**
	 * @param array<string,mixed> $input Exact proposed adoption input.
	 * @return array<string,mixed>|null Null rejects stale or non-canonical facts.
	 */
	public static function row( array $input ): ?array {
		$keys = array( 'attachment_id', 'derivative_artifact', 'expected_current_media_fingerprint', 'expected_derivative_mime_type', 'expected_content_reference_post_ids', 'expected_content_reference_post_count', 'expected_content_reference_replacement_count', 'expected_content_reference_counting', 'backup_lifecycle', 'dry_run', 'commit' );
		if ( count( $input ) !== count( $keys ) || array_diff( $keys, array_keys( $input ) ) || ! is_int( $input['attachment_id'] ) || $input['attachment_id'] < 1
			|| 'image/webp' !== $input['expected_derivative_mime_type']
			|| 'exact.v1' !== $input['expected_content_reference_counting']
			|| 'temporary_7_days.v1' !== $input['backup_lifecycle'] || true !== $input['dry_run'] || false !== $input['commit'] ) {
			return null;
		}
		$ids          = $input['expected_content_reference_post_ids'];
		$replacements = $input['expected_content_reference_replacement_count'];
		if ( ! is_array( $ids ) || array_values( $ids ) !== $ids || count( $ids ) > 50
			|| count( $ids ) !== $input['expected_content_reference_post_count']
			|| ! is_int( $replacements ) || $replacements < count( $ids ) || $replacements > 1000 || ( empty( $ids ) && 0 !== $replacements ) ) {
			return null;
		}
		$previous = 0;
		foreach ( $ids as $id ) {
			if ( ! is_int( $id ) || $id <= $previous ) {
				return null;
			}
			$previous = $id;
		}
		$artifact = Cloud_Derivative_Artifact::normalize( $input['derivative_artifact'] );
		if ( is_wp_error( $artifact ) || 'image/webp' !== $artifact['mime_type']
			|| $artifact['transform_facts']['source_checksum'] !== $input['expected_current_media_fingerprint'] ) {
			return null;
		}
		// Object order is immaterial, but normalizing away a warning is not.
		foreach ( $artifact as $key => $value ) {
			if ( $value !== $input['derivative_artifact'][ $key ] ) {
				return null;
			}
		}
		$facts = $artifact['transform_facts'];
		if ( array_values( $facts['decision_reasons'] ) !== $facts['decision_reasons'] ) {
			return null;
		}
		foreach ( array( 'quality_score', 'quality_threshold' ) as $key ) {
			if ( null !== $facts[ $key ] && ! is_int( $facts[ $key ] ) && ! is_float( $facts[ $key ] ) ) {
				return null;
			}
		}
		return array(
			'attachment_id'   => $input['attachment_id'],
			'artifact_id'     => $artifact['artifact_id'],
			'expires_at'      => $artifact['expires_at'],
			'format'          => $artifact['format'],
			'width'           => $artifact['width'],
			'height'          => $artifact['height'],
			'filesize_bytes'  => $artifact['filesize_bytes'],
			'reference_posts' => $ids,
			'reference_count' => $replacements,
		);
	}
}
