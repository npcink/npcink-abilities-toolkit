<?php
/** Draft block planner choices and review checks. @package NpcinkAbilitiesToolkit */

namespace Npcink_Abilities_Toolkit\Support;

defined( 'ABSPATH' ) || exit;

final class Draft_Block_Contract {
	public const ARTICLE_TEMPLATES = array( 'editorial-longform', 'how-to-guide', 'comparison-review' );
	public const ARTICLE_PROFILE   = 'article_standard';
	public const PATTERN           = 'openai-style-landing';
	public const PRESET            = 'minimal-dark-light';
	public const PATTERN_CLASSES   = array(
		'npcink-ai-page',
		'npcink-ai-hero',
		'npcink-ai-eyebrow',
		'npcink-ai-title',
		'npcink-ai-lede',
		'npcink-ai-cta',
		'npcink-ai-button-primary',
		'npcink-ai-button-secondary',
		'npcink-ai-hero-layout',
		'npcink-ai-hero-copy',
		'npcink-ai-hero-dashboard',
		'npcink-ai-dashboard-card',
		'npcink-ai-dashboard-mock',
		'npcink-ai-hero-media-card',
		'npcink-ai-dashboard-label',
		'npcink-ai-dashboard-value',
		'npcink-ai-dashboard-row',
		'npcink-ai-proof-strip',
		'npcink-ai-proof-card',
		'npcink-ai-media-section',
		'npcink-ai-media-text',
		'npcink-ai-feature-grid',
		'npcink-ai-feature-bento',
		'npcink-ai-feature-card',
		'npcink-ai-feature-spotlight',
		'npcink-ai-visual-delta',
		'npcink-ai-section-title-light',
		'npcink-ai-feature-proof',
		'npcink-ai-feature-proof-row',
		'npcink-ai-feature-rail',
		'npcink-ai-workflow',
		'npcink-ai-workflow-step',
		'npcink-ai-comparison',
		'npcink-ai-comparison-grid',
		'npcink-ai-comparison-card',
		'npcink-ai-section-title-center',
		'npcink-ai-faq',
		'npcink-ai-faq-list',
		'npcink-ai-faq-item',
		'npcink-ai-final-cta',
		'npcink-ai-section-title',
		'npcink-ai-card-title',
		'npcink-ai-card-text',
		'openclaw-template-layout',
		'openclaw-template-layout-article_standard',
		'openclaw-template-layout-page_standard',
		'openclaw-template-layout-homepage_landing',
		'openclaw-template-title-stack',
		'openclaw-template-page-title-band',
		'openclaw-template-meta',
		'openclaw-template-meta-label',
		'openclaw-template-meta-separator',
		'openclaw-template-featured-image',
		'openclaw-template-media-band',
		'openclaw-template-content-stack',
		'openclaw-template-page-content-panel',
		'openclaw-template-section-title',
		'openclaw-template-related',
		'openclaw-template-post-navigation',
		'openclaw-home-hero',
		'openclaw-home-hero-title',
		'openclaw-home-hero-description',
		'openclaw-home-cta',
		'openclaw-home-cta-button',
		'openclaw-home-latest-posts',
		'openclaw-home-categories',
		'openclaw-home-content',
		'openclaw-home-empty-fallback',
	);

	/**
	 * Check presentation only. The host validates action targets and authority.
	 *
	 * @param array<string,mixed> $plan   Reviewed artifact.
	 * @param array<int,mixed>    $blocks Blocks from the host-bound update action.
	 * @return true|array<string,string> Stable rejection reason and safe details.
	 */
	public static function check( string $section, array $plan, array $blocks ) {
		$allowed = array();
		if ( 'article_block' === $section ) {
			$template = $plan['article_template'] ?? '';
			if ( ! in_array( $template, self::ARTICLE_TEMPLATES, true ) ) {
				return array( 'reason' => 'template', 'article_template' => is_string( $template ) ? sanitize_key( $template ) : '' );
			}
			if ( self::ARTICLE_PROFILE !== ( $plan['responsive_profile'] ?? '' ) ) {
				return array( 'reason' => 'profile' );
			}
			if ( true !== ( $plan['editorial_quality']['uses_native_blocks'] ?? null ) || false !== ( $plan['editorial_quality']['custom_css_required'] ?? null ) ) {
				return array( 'reason' => 'editorial' );
			}
			if ( false !== ( $plan['responsive_quality']['custom_css_required'] ?? null ) ) {
				return array( 'reason' => 'responsive' );
			}
		} elseif ( 'pattern_page' === $section ) {
			$pattern = $plan['pattern_id'] ?? '';
			$preset  = $plan['style_preset'] ?? '';
			if ( self::PATTERN !== $pattern || self::PRESET !== $preset ) {
				return array( 'reason' => 'style', 'pattern_id' => is_string( $pattern ) ? sanitize_key( $pattern ) : '', 'style_preset' => is_string( $preset ) ? sanitize_key( $preset ) : '' );
			}
			$declared = $plan['allowed_classes'] ?? null;
			if ( ! is_array( $declared ) || empty( $declared ) || array_values( $declared ) !== $declared ) {
				return array( 'reason' => 'allowlist' );
			}
			foreach ( $declared as $name ) {
				if ( ! in_array( $name, self::PATTERN_CLASSES, true ) ) {
					return array( 'reason' => 'pattern_class' );
				}
				$allowed[ $name ] = true;
			}
		} else {
			return array( 'reason' => 'unsupported' );
		}

		while ( $blocks ) {
			$block = array_pop( $blocks );
			$attrs = $block['attrs'] ?? array();
			$inner = $block['innerBlocks'] ?? array();
			$names = $attrs['className'] ?? '';
			if ( ! is_array( $block ) || ! is_array( $attrs ) || ! is_array( $inner ) || ! is_string( $names ) ) {
				return array( 'reason' => 'article_block' === $section ? 'article_class' : 'pattern_class' );
			}
			foreach ( preg_split( '/\s+/', $names, -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $name ) {
				if ( ! isset( $allowed[ $name ] ) ) {
					return 'article_block' === $section ? array( 'reason' => 'article_class' ) : array( 'reason' => 'pattern_class', 'class_name' => sanitize_text_field( $name ) );
				}
			}
			foreach ( $inner as $child ) {
				$blocks[] = $child;
			}
		}
		return true;
	}
}
