<?php
/**
 * Operator-facing task groups for the ability status page and catalog.
 *
 * @package NpcinkAbilitiesToolkit
 */

namespace Npcink_Abilities_Toolkit\Admin;

use Npcink_Abilities_Toolkit\Packages\Core_Comment_Pack_Classifier;
use Npcink_Abilities_Toolkit\Packages\Core_Read_Pack_Classifier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps registered abilities onto task groups used for browsing, not API risk categories.
 */
final class Task_Groups {
	const OPERATOR_PACKAGE_SLUGS = array(
		'core_read',
		'core_write',
		'core_destructive',
		'core_comment',
	);

	const RUNTIME_PACKAGE_SLUGS = array(
		'npcink_catalog_bridge',
		'admin_test_page',
		'read_cache_hooks',
	);

	/**
	 * Returns task group labels in display order.
	 *
	 * @return array<string,string>
	 */
	public static function labels() {
		return array(
			'articles'    => __( 'Articles', 'npcink-abilities-toolkit' ),
			'pages'       => __( 'Pages', 'npcink-abilities-toolkit' ),
			'media'       => __( 'Media', 'npcink-abilities-toolkit' ),
			'comments'    => __( 'Comments', 'npcink-abilities-toolkit' ),
			'taxonomies'  => __( 'Taxonomies', 'npcink-abilities-toolkit' ),
			'seo'         => __( 'SEO & GEO', 'npcink-abilities-toolkit' ),
			'diagnostics' => __( 'Diagnostics', 'npcink-abilities-toolkit' ),
			'site'        => __( 'Site & WordPress', 'npcink-abilities-toolkit' ),
			'workflows'   => __( 'Workflow recipes', 'npcink-abilities-toolkit' ),
			'other'       => __( 'Other', 'npcink-abilities-toolkit' ),
		);
	}

	/**
	 * Returns whether a slug is a known task group.
	 *
	 * @param string $slug Group slug.
	 * @return bool
	 */
	public static function is_valid( $slug ) {
		return isset( self::labels()[ (string) $slug ] );
	}

	/**
	 * Returns a user-facing label for one task group.
	 *
	 * @param string $slug Group slug.
	 * @return string
	 */
	public static function label( $slug ) {
		$labels = self::labels();

		return $labels[ (string) $slug ] ?? $labels['other'];
	}

	/**
	 * Classifies one ability into an operator-facing task group.
	 *
	 * @param string              $ability_id Ability id.
	 * @param array<string,mixed> $definition Optional ability definition.
	 * @return string
	 */
	public static function classify( $ability_id, array $definition = array() ) {
		unset( $definition );
		$id   = (string) $ability_id;
		$leaf = substr( strrchr( $id, '/' ) ?: '/' . $id, 1 );

		$site_leaves = array(
			'site-info',
			'list-post-types',
			'list-taxonomies',
			'list-users',
			'list-menus',
			'get-menu',
		);
		if ( in_array( $leaf, $site_leaves, true ) ) {
			return 'site';
		}

		if ( preg_match( '/(?:^|-)comments?(?:-|$)/', $leaf ) || isset( Core_Comment_Pack_Classifier::known_pack_map()[ $id ] ) ) {
			return 'comments';
		}

		if ( preg_match( '/(?:^|-)(?:media|images?|attachments?)(?:-|$)/', $leaf ) ) {
			return 'media';
		}

		if ( preg_match( '/(?:^|-)(?:terms?|taxonomy|taxonomies|category|categories|tags?)(?:-|$)/', $leaf ) ) {
			return 'taxonomies';
		}

		if ( preg_match( '/(?:^|-)diagnostics?(?:-|$)/', $leaf ) ) {
			return 'diagnostics';
		}

		if ( preg_match( '/(?:^|-)workflow-recipes?(?:-|$)/', $leaf ) ) {
			return 'workflows';
		}

		if ( preg_match( '/(?:^|-)(?:seo|geo|internal-links?)(?:-|$)/', $leaf ) ) {
			return 'seo';
		}

		$read_pack = Core_Read_Pack_Classifier::known_pack_map()[ $id ] ?? '';
		if ( 'page_governance' === $read_pack ) {
			return 'pages';
		}

		if ( preg_match( '/(?:^|-)(?:gutenberg|block-themes?|templates?|pattern-pages?)(?:-|$)|^(?:list|get|inspect|create|edit|update|publish|unpublish|delete|trash|restore)-pages?(?:-|$)/', $leaf ) ) {
			return 'pages';
		}

		if ( preg_match( '/(?:^|-)(?:articles?|drafts?|publish|revisions?|excerpts?|posts?|content)(?:-|$)/', $leaf ) ) {
			return 'articles';
		}

		$pack_map = array(
			'article_workflow_context'  => 'articles',
			'content_operations'        => 'articles',
			'media_governance'          => 'media',
			'comment_workflow_context'  => 'comments',
			'taxonomy_governance'       => 'taxonomies',
			'seo_geo_support'           => 'seo',
			'wordpress_diagnostics'     => 'diagnostics',
			'workflow_definitions'      => 'workflows',
			'core_wordpress_read'       => 'site',
		);
		if ( isset( $pack_map[ $read_pack ] ) ) {
			return $pack_map[ $read_pack ];
		}

		return 'other';
	}

	/**
	 * Groups registered abilities by task, omitting empty groups.
	 *
	 * @param array<string,mixed> $registered Registered abilities.
	 * @return array<string,array<string,mixed>>
	 */
	public static function summarize( array $registered ) {
		$groups = array();
		foreach ( self::labels() as $slug => $label ) {
			$groups[ $slug ] = array(
				'slug'      => $slug,
				'label'     => $label,
				'total'     => 0,
				'write'     => 0,
			);
		}

		foreach ( $registered as $ability_id => $definition ) {
			$definition = is_array( $definition ) ? $definition : array();
			$slug       = self::classify( (string) $ability_id, $definition );
			if ( ! isset( $groups[ $slug ] ) ) {
				$slug = 'other';
			}
			++$groups[ $slug ]['total'];
			if ( in_array( $definition['risk_level'] ?? '', array( 'write', 'destructive' ), true ) ) {
				++$groups[ $slug ]['write'];
			}
		}

		return array_filter(
			$groups,
			static function ( $group ) {
				return (int) $group['total'] > 0;
			}
		);
	}

	/**
	 * Returns the Ability Catalog URL, including optional filters.
	 *
	 * @param array<string,scalar> $query Extra query args (group, view, search).
	 * @param string               $fragment Optional element fragment.
	 * @return string
	 */
	public static function catalog_url( array $query = array(), $fragment = 'npcink-abilities-toolkit-ability-catalog' ) {
		$base = '';
		if ( function_exists( 'menu_page_url' ) ) {
			$base = menu_page_url( Test_Page::MENU_SLUG, false );
		}
		if ( '' === $base ) {
			$page = self::has_npcink_parent_menu() ? 'admin.php?page=' : 'tools.php?page=';
			$base = function_exists( 'admin_url' ) ? admin_url( $page . Test_Page::MENU_SLUG ) : ( $page . Test_Page::MENU_SLUG );
		}

		$args = array_merge( array( 'npcink_abilities_toolkit_tab' => 'overview' ), $query );
		$args = array_filter(
			$args,
			static function ( $value ) {
				return '' !== $value;
			}
		);

		// WordPress does not encode newly supplied values in add_query_arg().
		$url = function_exists( 'add_query_arg' ) ? add_query_arg( urlencode_deep( $args ), $base ) : $base;
		if ( '' !== $fragment ) {
			$url .= '#' . rawurlencode( (string) $fragment );
		}

		return $url;
	}

	/**
	 * Returns whether a Npcink AI parent menu is registered.
	 *
	 * @return bool
	 */
	private static function has_npcink_parent_menu() {
		global $menu;

		foreach ( (array) $menu as $item ) {
			if ( isset( $item[2] ) && Test_Page::PARENT_MENU_SLUG === $item[2] ) {
				return true;
			}
		}

		return false;
	}
}
