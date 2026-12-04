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
	const VIEW_BROWSE = 'browse';
	const VIEW_AUDIT  = 'audit';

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
		$leaf = (string) substr( $id, (int) strrpos( $id, '/' ) + 1 );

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

		if ( false !== strpos( $id, 'comment' ) || isset( Core_Comment_Pack_Classifier::known_pack_map()[ $id ] ) ) {
			return 'comments';
		}

		if ( false !== strpos( $id, 'media' ) || false !== strpos( $id, 'image' ) || false !== strpos( $id, 'attachment' ) ) {
			return 'media';
		}

		if ( false !== strpos( $id, 'term' ) || false !== strpos( $id, 'taxonomy' ) || false !== strpos( $id, 'categor' ) || false !== strpos( $id, '-tag' ) || false !== strpos( $id, 'tags' ) ) {
			return 'taxonomies';
		}

		if ( false !== strpos( $id, 'diagnostic' ) ) {
			return 'diagnostics';
		}

		if ( false !== strpos( $id, 'workflow-recipe' ) || 'list-workflow-recipes' === $leaf || 'get-workflow-recipe' === $leaf ) {
			return 'workflows';
		}

		if ( false !== strpos( $id, 'seo' ) || false !== strpos( $id, 'geo' ) || false !== strpos( $id, 'internal-link' ) ) {
			return 'seo';
		}

		$read_pack = Core_Read_Pack_Classifier::classify( $id );
		if ( 'page_governance' === $read_pack ) {
			return 'pages';
		}

		if ( false !== strpos( $id, 'gutenberg' ) || false !== strpos( $id, 'block-theme' ) || false !== strpos( $id, 'template' ) || false !== strpos( $id, 'pattern-page' ) || 0 === strpos( $leaf, 'list-pages' ) || 0 === strpos( $leaf, 'get-page' ) || 0 === strpos( $leaf, 'inspect-page' ) ) {
			return 'pages';
		}

		if ( false !== strpos( $id, 'article' ) || false !== strpos( $id, 'draft' ) || false !== strpos( $id, 'publish' ) || false !== strpos( $id, 'revision' ) || false !== strpos( $id, 'excerpt' ) || false !== strpos( $id, 'post' ) || false !== strpos( $id, 'content' ) ) {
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
				'abilities' => array(),
			);
		}

		foreach ( $registered as $ability_id => $definition ) {
			$definition = is_array( $definition ) ? $definition : array();
			$slug       = self::classify( (string) $ability_id, $definition );
			if ( ! isset( $groups[ $slug ] ) ) {
				$slug = 'other';
			}
			$groups[ $slug ]['abilities'][ $ability_id ] = $definition;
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

		$args = array_merge(
			array(
				'npcink_abilities_toolkit_tab' => 'technical',
				'npcink_abilities_toolkit_sub' => 'catalog',
			),
			$query
		);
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

	/**
	 * Renders the Overview task map.
	 *
	 * @param array<string,mixed> $registered Registered abilities.
	 * @return void
	 */
	public static function render_map( array $registered ) {
		$groups = self::summarize( $registered );
		if ( empty( $groups ) ) {
			return;
		}
		?>
		<section id="npcink-abilities-toolkit-capability-summary" class="npcink-abilities-toolkit-capability-summary" aria-labelledby="npcink-abilities-toolkit-capability-summary-title">
			<h2 id="npcink-abilities-toolkit-capability-summary-title"><?php echo esc_html__( 'What AI can do on this site', 'npcink-abilities-toolkit' ); ?></h2>
			<p class="description"><?php echo esc_html__( 'Grouped by the work they support. Open a group to review those abilities in the catalog.', 'npcink-abilities-toolkit' ); ?></p>
			<ul class="npcink-abilities-toolkit-capability-summary__groups">
				<?php foreach ( $groups as $slug => $group ) : ?>
					<li>
						<a href="<?php echo esc_url( self::catalog_url( array( 'npcink_abilities_toolkit_group' => $slug ) ) ); ?>">
							<strong><?php echo esc_html( $group['label'] ); ?></strong>
							<span class="npcink-abilities-toolkit-capability-summary__count"><?php echo esc_html( (string) (int) $group['total'] ); ?></span>
							<?php if ( $group['write'] > 0 ) : ?>
								<span class="npcink-abilities-toolkit-capability-summary__write" aria-label="<?php echo esc_attr__( 'Requires host approval', 'npcink-abilities-toolkit' ); ?>"><?php echo esc_html( (string) (int) $group['write'] ); ?>&nbsp;<?php echo esc_html__( 'host approval', 'npcink-abilities-toolkit' ); ?></span>
							<?php endif; ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}
}
