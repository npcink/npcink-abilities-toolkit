<?php
/**
 * Select review facts from an already validated plan, without reads or execution.
 *
 * @package NpcinkAbilitiesToolkit
 */

namespace Npcink_Abilities_Toolkit\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plan_Review_Facts {
	/**
	 * The host selects the section and sanitizes nested data for its own storage.
	 *
	 * @param array<string,mixed> $plan Validated planner output.
	 * @return array<string,mixed>|null Unknown sections are not projected.
	 */
	public static function project( string $section, array $plan ): ?array {
		$summary = is_array( $plan['summary'] ?? null ) ? $plan['summary'] : array();
		$header  = array(
			'artifact_type' => sanitize_key( (string) ( $plan['artifact_type'] ?? ( $plan['plan_type'] ?? '' ) ) ),
			'version'       => absint( $plan['version'] ?? 0 ),
		);
		switch ( $section ) {
			case 'media_optimization':
				return $header + array(
					'optimization_goal'      => sanitize_key( (string) ( $plan['optimization_goal'] ?? 'media_optimization' ) ),
					'attachment_id'          => absint( $plan['attachment_id'] ?? 0 ),
					'derivative_preview'     => $plan['derivative_preview'] ?? array(),
					'metadata_preview'       => $plan['metadata_preview'] ?? array(),
				);
			case 'media_adoption_enhancement':
				$media   = is_array( $plan['media'] ?? null ) ? $plan['media'] : array();
				$reference_repair = is_array( $plan['reference_repair'] ?? null ) ? $plan['reference_repair'] : array();
				return $header + array(
					'post_id'                => absint( $plan['post_id'] ?? ( $reference_repair['post_id'] ?? 0 ) ),
					'attach_to_post_id'      => absint( $plan['attach_to_post_id'] ?? ( $media['attach_to_post_id'] ?? 0 ) ),
					'source_url'             => esc_url_raw( (string) ( $plan['source_url'] ?? ( $media['url'] ?? '' ) ) ),
					'old_url'                => esc_url_raw( (string) ( $plan['old_url'] ?? ( $reference_repair['old_url'] ?? '' ) ) ),
					'action_count'           => absint( $summary['action_count'] ?? ( $plan['action_count'] ?? 0 ) ),
					'reference_repair'       => $reference_repair,
				);
			case 'media_rename':
				return $header + array(
					'attachment_id'          => absint( $plan['attachment_id'] ?? 0 ),
					'preview'                => $plan['preview'] ?? array(),
				);
			case 'article_optimization':
				$post    = is_array( $plan['post'] ?? null ) ? $plan['post'] : array();
				return $header + array(
					'post_id'                => absint( $post['post_id'] ?? 0 ),
					'source_recipe_ref'      => sanitize_text_field( (string) ( $plan['source_recipe_ref'] ?? '' ) ),
					'safe_apply_supported'   => array_values( array_map( 'sanitize_key', (array) ( $summary['safe_apply_supported'] ?? array() ) ) ),
					'advisory_sections'      => array_values( array_map( 'sanitize_key', (array) ( $summary['advisory_sections'] ?? array() ) ) ),
				);
			case 'article_block':
				return $header + array(
					'article_template'       => sanitize_key( (string) ( $plan['article_template'] ?? '' ) ),
					'responsive_profile'     => sanitize_key( (string) ( $plan['responsive_profile'] ?? '' ) ),
					'media_strategy'         => sanitize_key( (string) ( $plan['media_strategy'] ?? '' ) ),
					'block_count'            => absint( $summary['block_count'] ?? 0 ),
					'action_count'           => absint( $summary['action_count'] ?? 0 ),
					'editorial_quality'      => $plan['editorial_quality'] ?? array(),
					'responsive_quality'     => $plan['responsive_quality'] ?? array(),
				);
			case 'pattern_page':
				return $header + array(
					'pattern_id'             => sanitize_key( (string) ( $plan['pattern_id'] ?? '' ) ),
					'style_preset'           => sanitize_key( (string) ( $plan['style_preset'] ?? '' ) ),
					'block_count'            => absint( $summary['block_count'] ?? 0 ),
					'action_count'           => absint( $summary['action_count'] ?? 0 ),
					'allowed_classes'        => array_values(
						array_filter(
							array_map( static function ( $name ): string {
								return function_exists( 'sanitize_html_class' ) ? sanitize_html_class( (string) $name ) : ( preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $name ) ?: '' );
							}, (array) ( $plan['allowed_classes'] ?? array() ) )
						)
					),
				);
			case 'block_theme_site':
				$active_theme = is_array( $plan['active_theme'] ?? null ) ? $plan['active_theme'] : array();
				return $header + array(
					'intent'                   => sanitize_key( (string) ( $plan['intent'] ?? '' ) ),
					'layout_profile'           => sanitize_key( (string) ( $plan['layout_profile'] ?? '' ) ),
					'active_theme'             => $active_theme,
					'affected_templates'       => array_values( array_map( 'sanitize_key', (array) ( $plan['affected_templates'] ?? array() ) ) ),
					'template_layout_contract' => is_array( $plan['template_layout_contract'] ?? null ) ? $plan['template_layout_contract'] : array(),
					'block_count'              => absint( $summary['block_count'] ?? 0 ),
					'action_count'             => absint( $summary['action_count'] ?? 0 ),
					'file_template_write_mode' => 'create_wp_template_override',
				);
			case 'content_metadata_apply':
				$post = is_array( $plan['post'] ?? null ) ? $plan['post'] : array();
				return $header + array(
					'post_id'                => absint( $post['post_id'] ?? ( $plan['target_post_id'] ?? 0 ) ),
					'accepted_choices'       => $plan['accepted_choices'] ?? array(),
					'evidence_refs'          => $plan['evidence_refs'] ?? array(),
					'classification_evidence' => $plan['authorization'] ?? array(),
					'new_term_candidate_count' => count( is_array( $plan['new_term_candidates'] ?? null ) ? $plan['new_term_candidates'] : array() ),
				);
			case 'article_audio_adoption':
				$action = is_array( $plan['write_actions'][0] ?? null ) ? $plan['write_actions'][0] : array();
				$input  = is_array( $action['input'] ?? null ) ? $action['input'] : array();
				return array(
					'artifact_type'          => sanitize_text_field( (string) ( $plan['artifact_type'] ?? '' ) ),
					'post_id'                => absint( $input['post_id'] ?? ( $plan['target_post_id'] ?? 0 ) ),
					'audio_kind'             => sanitize_key( (string) ( $input['audio_kind'] ?? '' ) ),
					'audio_url'              => esc_url_raw( (string) ( $input['audio_url'] ?? '' ) ),
					'audio_title'            => sanitize_text_field( (string) ( $input['audio_title'] ?? '' ) ),
					'duration_seconds'       => is_numeric( $input['duration_seconds'] ?? null ) ? (float) $input['duration_seconds'] : 0.0,
					'provider'               => sanitize_key( (string) ( $input['provider'] ?? '' ) ),
					'model'                  => sanitize_text_field( (string) ( $input['model'] ?? '' ) ),
					'trace_id'               => sanitize_text_field( (string) ( $input['trace_id'] ?? '' ) ),
					'import_media'           => ! empty( $input['import_media'] ),
					'media_file_name'        => sanitize_text_field( (string) ( $input['media_file_name'] ?? '' ) ),
					'storage_mode'           => ! empty( $input['import_media'] ) ? 'wordpress_media_library' : 'remote_url',
				);
		}
		return null;
	}
}
