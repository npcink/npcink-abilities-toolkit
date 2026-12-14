<?php
/**
 * Media read methods for Core_Read_Package.
 *
 * @package NpcinkAbilitiesToolkit
 */

namespace Npcink_Abilities_Toolkit\Packages;

use Npcink_Abilities_Toolkit\Support\Cloud_Derivative_Artifact;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides the reviewed, read-only media replacement planner.
 */
trait Media_Replacement_Plan_Read_Methods {
	/**
	 * Builds a replacement-only Core intake plan using the actual adoption dry run.
	 * The host supplies descriptors from its reviewed Cloud receipts, not from model output.
	 *
	 * @param mixed $input Planner arguments.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function build_media_replacement_plan( $input ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return new \WP_Error( 'npcink_abilities_toolkit_permission_denied', '', array( 'status' => 403 ) );
		}
		$invalid = new \WP_Error( 'npcink_abilities_toolkit_replacement_evidence_invalid', 'The reviewed replacement evidence is incomplete or has changed.', array( 'status' => 422 ) );
		$items = is_array( $input ) && array( 'items' ) === array_keys( $input ) ? $input['items'] : null;
		if ( ! is_array( $items ) || empty( $items ) || count( $items ) > 5 || array_values( $items ) !== $items ) {
			return $invalid;
		}
		$adopt = 'npcink-abilities-toolkit/adopt-cloud-media-derivative';
		if ( ! isset( $this->abilities->all()[ $adopt ] ) ) {
			return new \WP_Error( 'npcink_abilities_toolkit_replacement_ability_unavailable', '', array( 'status' => 409 ) );
		}
		$writer = new Core_Write_Package( $this->categories, $this->abilities );
		$seen_ids = array();
		$seen_artifacts = array();
		$actions = array();
		foreach ( $items as $item ) {
			$id = is_array( $item ) ? ( $item['attachment_id'] ?? null ) : null;
			if ( ! is_int( $id ) || $id < 1 || isset( $seen_ids[ $id ] ) || count( $item ) !== 2 || ! is_array( $item['derivative_artifact'] ?? null ) ) {
				return $invalid;
			}
			$artifact = Cloud_Derivative_Artifact::normalize( $item['derivative_artifact'] );
			if ( is_wp_error( $artifact ) ) {
				return $artifact;
			}
			if ( 'image/webp' !== $artifact['mime_type'] || isset( $seen_artifacts[ $artifact['artifact_id'] ] ) ) {
				return $invalid;
			}
			$facts = $artifact['transform_facts'];
			$reviewed = array(
				'attachment_id'                      => $id,
				'derivative_artifact'                => $artifact,
				'expected_current_media_fingerprint' => $facts['source_checksum'],
				'expected_derivative_mime_type'      => 'image/webp',
				'backup_lifecycle'                   => 'temporary_7_days.v1',
				'dry_run'                            => true,
				'commit'                             => false,
			);
			$preview = $writer->adopt_cloud_media_derivative( $reviewed );
			if ( is_wp_error( $preview ) ) {
				// Dry-run errors may include storage details; do not expose them from this planner.
				return 'npcink_abilities_toolkit_permission_denied' === $preview->get_error_code()
					? new \WP_Error( 'npcink_abilities_toolkit_permission_denied', '', array( 'status' => 403 ) ) : $invalid;
			}
			$repairs = $preview['content_reference_repairs'];
			$posts = array_values( array_unique( array_column( $repairs['repairs'], 'post_id' ) ) );
			sort( $posts, SORT_NUMERIC );
			$count = $repairs['actual_replacement_count'];
			if ( true !== $preview['dry_run'] || false !== $preview['replaced']
				|| $facts['source_checksum'] !== $preview['before']['media_fingerprint']
				|| $facts['source_filesize_bytes'] !== $preview['before']['filesize_bytes']
				|| true !== $repairs['bounded_scan_complete']
				|| count( $posts ) !== $repairs['post_count'] || $count > 1000 ) {
				return $invalid;
			}
			foreach ( $posts as $post_id ) {
				if ( ! current_user_can( 'edit_post', $post_id ) ) {
					return new \WP_Error( 'npcink_abilities_toolkit_permission_denied', '', array( 'status' => 403 ) );
				}
			}
			$seen_ids[ $id ] = true;
			$seen_artifacts[ $artifact['artifact_id'] ] = true;
			$actions[] = array(
				'action_id'         => 'replace_media_' . $id,
				'target_ability_id' => $adopt,
				'input'             => $reviewed + array(
					'expected_content_reference_counting'          => 'exact.v1',
					'expected_content_reference_post_ids'          => $posts,
					'expected_content_reference_post_count'        => count( $posts ),
					'expected_content_reference_replacement_count' => $count,
				),
				'required_scopes'   => array( 'media.write' ),
				'requires_approval' => true,
				'commit_execution'  => false,
			);
		}
		return $this->build_analysis_success_response(
			array(
				'artifact_type'    => 'media_replacement_plan',
				'version'          => 1,
				'batch_id'         => 'media_replacement_' . wp_generate_uuid4(),
				'proposal_mode'    => 'batch',
				'batch_approval'   => true,
				'requires_approval' => true,
				'dry_run'           => true,
				'commit_execution' => false,
				'write_actions'    => $actions,
			),
			array( 'source' => 'local_media_replacement_plan', 'readonly' => true, 'plan_only' => true ),
			'Media replacement plan built.'
		);
	}
}
