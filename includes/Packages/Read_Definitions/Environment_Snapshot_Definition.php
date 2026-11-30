<?php
/**
 * The bounded environment snapshot ability and its input/output contract.
 *
 * @package NpcinkAbilitiesToolkit
 */

namespace Npcink_Abilities_Toolkit\Packages\Read_Definitions;

defined( 'ABSPATH' ) || exit;

final class Environment_Snapshot_Definition {
	/**
	 * @param object $callbacks Callback owner.
	 * @return array<string,array<string,mixed>>
	 */
	public static function definitions( $callbacks ): array {
		$sections = array( 'runtime', 'theme', 'plugins', 'volume', 'cache_and_debug', 'load', 'opcache' );
		return array(
			'npcink-abilities-toolkit/get-environment-snapshot' => array(
				'label'            => __( 'Get environment snapshot', 'npcink-abilities-toolkit' ),
				'description'      => __( 'Reads only the requested sections: runtime (WordPress, PHP, upload/memory limits, HTTPS), theme, plugins, volume (content, cron and autoload totals), cache_and_debug (WordPress settings), load (1/5/15 minute system load) or opcache (PHP opcode cache state). Use runtime, load and opcache for a short current system overview.', 'npcink-abilities-toolkit' ),
				'category'         => 'npcink-abilities-toolkit-diagnostics',
				'capability'       => 'manage_options',
				'contract_version' => 'v1',
				'source'           => 'official',
				'meta'             => array( 'npcink_smart_ask' => array( 'outbound' => 'summary_v1' ) ),
				'input_schema'     => array(
					'type'                 => 'object',
					'properties'           => array(
						'sections' => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'enum' => $sections ), 'minItems' => 1, 'maxItems' => 7, 'uniqueItems' => true ),
					),
					'required'             => array( 'sections' ),
					'additionalProperties' => false,
				),
				'output_schema'    => array(
					'type'       => 'object',
					'properties' => array( 'observed_at' => array( 'type' => 'string' ) ) + array_fill_keys( $sections, array( 'type' => 'object' ) ),
					'required'   => array( 'observed_at' ),
				),
				'execute_callback' => array( $callbacks, 'get_environment_snapshot' ),
			),
		);
	}
}
