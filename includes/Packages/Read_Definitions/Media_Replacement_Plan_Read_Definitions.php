<?php
/**
 * Media replacement plan ability definition.
 *
 * @package NpcinkAbilitiesToolkit
 */

namespace Npcink_Abilities_Toolkit\Packages\Read_Definitions;

use Npcink_Abilities_Toolkit\Support\Cloud_Derivative_Artifact;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The read-only, replacement-only intake contract. */
final class Media_Replacement_Plan_Read_Definitions {
	/**
	 * Returns the media replacement plan definition.
	 *
	 * @param object $callbacks Callback owner.
	 * @return array<string,array<string,mixed>>
	 */
	public static function definitions( $callbacks ) {
		return array(
			'npcink-abilities-toolkit/build-media-replacement-plan' => array(
				'label'            => __( 'Build Media Replacement Plan', 'npcink-abilities-toolkit' ),
				'description'      => __( 'Reviews existing WebP results against the current media and article references without changing WordPress.', 'npcink-abilities-toolkit' ),
				'category'         => 'npcink-abilities-toolkit-data',
				'capability'       => 'upload_files',
				'required_scopes'  => array( 'media.read', 'post.read' ),
				'contract_version' => 'v1',
				'source'           => 'official',
				'input_schema'     => array(
					'type'                 => 'object',
					'properties'           => array(
						'items' => array(
							'type'     => 'array',
							'minItems' => 1,
							'maxItems' => 5,
							'items'    => array(
								'type'                 => 'object',
								'properties'           => array(
									'attachment_id'       => array( 'type' => 'integer', 'minimum' => 1 ),
									'derivative_artifact' => Cloud_Derivative_Artifact::schema(),
								),
								'required'             => array( 'attachment_id', 'derivative_artifact' ),
								'additionalProperties' => false,
							),
						),
					),
					'required'             => array( 'items' ),
					'additionalProperties' => false,
				),
				'output_schema'    => array(
					'type'       => 'object',
					'properties' => array(
						'success' => array( 'type' => 'boolean' ),
						'data'    => array( 'type' => 'object', 'additionalProperties' => true ),
						'meta'    => array( 'type' => 'object', 'additionalProperties' => true ),
						'message' => array( 'type' => 'string' ),
					),
					'required'   => array( 'success', 'data' ),
				),
				'execute_callback' => array( $callbacks, 'build_media_replacement_plan' ),
			),
		);
	}
}
