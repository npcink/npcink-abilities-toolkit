<?php
/**
 * Paginated ability catalog for the admin page.
 *
 * @package NpcinkAbilitiesToolkit
 */

namespace Npcink_Abilities_Toolkit\Admin;

use Npcink_Abilities_Toolkit\Workflow\Entrypoint_Status;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Catalog rendering used only by Test_Page.
 *
 * @mixin Test_Page
 */
trait Catalog_Sections {
	/**
	 * Renders the registered ability catalog.
	 *
	 * @param array<string,array<string,mixed>> $registered Registered abilities.
	 * @return void
	 */
	private function render_ability_catalog( array $registered ) {
		ksort( $registered );
		$filters       = $this->get_catalog_filters();
		$filtered      = $this->filter_ability_catalog( $registered, $filters );
		$total         = count( $filtered );
		$per_page      = (int) $filters['per_page'];
		$total_pages   = max( 1, (int) ceil( max( 1, $total ) / $per_page ) );
		$current_page  = min( (int) $filters['paged'], $total_pages );
		$offset        = ( $current_page - 1 ) * $per_page;
		$paged_results = array_slice( $filtered, $offset, $per_page, true );
		?>
		<section id="npcink-abilities-toolkit-ability-catalog" aria-labelledby="npcink-abilities-toolkit-ability-catalog-title">
			<h2 id="npcink-abilities-toolkit-ability-catalog-title"><?php echo esc_html__( 'Ability Catalog', 'npcink-abilities-toolkit' ); ?></h2>
			<?php if ( ! empty( $registered ) ) : ?>
				<?php $this->render_catalog_filters( $registered, $filters ); ?>
				<p class="npcink-abilities-toolkit-catalog-meta">
					<?php
					if ( $total > 0 ) {
						echo esc_html( sprintf(
							/* translators: 1: first row, 2: last row, 3: total. */
							__( 'Showing %1$d-%2$d of %3$d abilities.', 'npcink-abilities-toolkit' ),
							$offset + 1,
							min( $offset + $per_page, $total ),
							$total
						) );
					} else {
						echo esc_html__( 'No abilities match the current filters.', 'npcink-abilities-toolkit' );
					}
					?>
				</p>
				<?php
				if ( $total > 0 ) {
					$this->render_ability_table( $paged_results, $registered );
					$this->render_catalog_pagination( $current_page, $total_pages, $filters );
				}
				?>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Returns catalog request filters.
	 *
	 * @return array<string,mixed>
	 */
	private function get_catalog_filters() {
		$allowed_per_page = array( 5, 10, 25, 50, 100 );
		$allowed_risks    = array( '', 'read', 'write', 'destructive', 'other' );
		$requested_size   = $this->get_admin_query_arg( 'npcink_abilities_toolkit_per_page' );
		$requested_page   = $this->get_admin_query_arg( 'npcink_abilities_toolkit_paged' );
		$view             = sanitize_key( $this->get_admin_query_arg( 'npcink_abilities_toolkit_view' ) );
		// Old table links specified page or page size without a view.
		$legacy_audit = '' === $view && ( '' !== $requested_size || '' !== $requested_page );
		$per_page     = absint( $requested_size );
		$per_page     = in_array( $per_page, $allowed_per_page, true ) ? $per_page : ( $legacy_audit ? 10 : 25 );
		$risk         = sanitize_key( $this->get_admin_query_arg( 'npcink_abilities_toolkit_risk' ) );
		$group        = sanitize_key( $this->get_admin_query_arg( 'npcink_abilities_toolkit_group' ) );

		return array(
			'callback' => 'missing' === $this->get_admin_query_arg( 'atk_callback' ) ? 'missing' : '',
			'query'    => $this->get_admin_query_arg( 'npcink_abilities_toolkit_query' ),
			'risk'     => in_array( $risk, $allowed_risks, true ) ? $risk : '',
			'category' => sanitize_key( $this->get_admin_query_arg( 'npcink_abilities_toolkit_category' ) ),
			'group'    => Task_Groups::is_valid( $group ) ? $group : '',
			'per_page' => $per_page,
			'paged'    => max( 1, absint( $requested_page ) ),
		);
	}

	/**
	 * Returns query args that preserve catalog filters during pagination.
	 *
	 * @param array<string,mixed> $filters Active filters.
	 * @return array<string,scalar>
	 */
	private function get_catalog_view_query( array $filters ) {
		return array(
			'atk_callback' => $filters['callback'],
			'npcink_abilities_toolkit_query'    => (string) $filters['query'],
			'npcink_abilities_toolkit_risk'     => (string) $filters['risk'],
			'npcink_abilities_toolkit_category' => (string) $filters['category'],
			'npcink_abilities_toolkit_group'    => (string) $filters['group'],
			'npcink_abilities_toolkit_per_page' => (int) $filters['per_page'],
		);
	}

	/**
	 * Renders catalog filter controls.
	 *
	 * @param array<string,array<string,mixed>> $registered Registered abilities.
	 * @param array<string,mixed>               $filters Active filters.
	 * @return void
	 */
	private function render_catalog_filters( array $registered, array $filters ) {
		$categories = $this->get_catalog_categories( $registered );
		$base_url   = menu_page_url( self::MENU_SLUG, false );
		$reset_url  = Task_Groups::catalog_url();
		$groups     = Task_Groups::summarize( $registered );
		?>
		<form class="npcink-abilities-toolkit-filter" method="get" action="<?php echo esc_url( $base_url ); ?>#npcink-abilities-toolkit-ability-catalog">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>" />
			<?php if ( 'missing' === $filters['callback'] ) : ?>
				<input type="hidden" name="atk_callback" value="missing" />
				<strong><?php echo esc_html__( 'Callback missing', 'npcink-abilities-toolkit' ); ?></strong>
			<?php endif; ?>
			<div class="npcink-abilities-toolkit-filter__primary">
				<label>
					<span class="screen-reader-text"><?php echo esc_html__( 'Search', 'npcink-abilities-toolkit' ); ?></span>
					<input type="search" name="npcink_abilities_toolkit_query" value="<?php echo esc_attr( (string) $filters['query'] ); ?>" placeholder="<?php echo esc_attr__( 'Ability name, description, category, or technical ID', 'npcink-abilities-toolkit' ); ?>" />
				</label>
				<select name="npcink_abilities_toolkit_group" aria-label="<?php echo esc_attr__( 'Task group', 'npcink-abilities-toolkit' ); ?>">
					<option value=""><?php echo esc_html__( 'All groups', 'npcink-abilities-toolkit' ); ?></option>
					<?php foreach ( $groups as $slug => $group ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $filters['group'], $slug ); ?>><?php echo esc_html( $group['label'] . ' (' . $group['total'] . ')' ); ?></option>
					<?php endforeach; ?>
				</select>
				<select name="npcink_abilities_toolkit_risk" aria-label="<?php echo esc_attr__( 'Risk', 'npcink-abilities-toolkit' ); ?>">
					<option value=""><?php echo esc_html__( 'All risks', 'npcink-abilities-toolkit' ); ?></option>
					<option value="read" <?php selected( $filters['risk'], 'read' ); ?>><?php echo esc_html__( 'Read', 'npcink-abilities-toolkit' ); ?></option>
					<option value="write" <?php selected( $filters['risk'], 'write' ); ?>><?php echo esc_html__( 'Write', 'npcink-abilities-toolkit' ); ?></option>
					<option value="destructive" <?php selected( $filters['risk'], 'destructive' ); ?>><?php echo esc_html__( 'Destructive', 'npcink-abilities-toolkit' ); ?></option>
					<option value="other" <?php selected( $filters['risk'], 'other' ); ?>><?php echo esc_html__( 'Other', 'npcink-abilities-toolkit' ); ?></option>
				</select>
				<p class="npcink-abilities-toolkit-actions">
					<button type="submit" class="button"><?php echo esc_html__( 'Search', 'npcink-abilities-toolkit' ); ?></button>
					<a class="button" href="<?php echo esc_url( $reset_url ); ?>"><?php echo esc_html__( 'Reset', 'npcink-abilities-toolkit' ); ?></a>
				</p>
			</div>
			<details class="npcink-abilities-toolkit-filter__more"<?php echo '' !== $filters['category'] || 25 !== $filters['per_page'] ? ' open' : ''; ?>>
				<summary><?php echo esc_html__( 'More filters', 'npcink-abilities-toolkit' ); ?></summary>
				<div class="npcink-abilities-toolkit-filter__more-body">
					<label>
						<?php echo esc_html__( 'Category', 'npcink-abilities-toolkit' ); ?>
						<select name="npcink_abilities_toolkit_category">
							<option value=""><?php echo esc_html__( 'All categories', 'npcink-abilities-toolkit' ); ?></option>
							<?php foreach ( $categories as $category_id => $category_label ) : ?>
								<option value="<?php echo esc_attr( $category_id ); ?>" <?php selected( $filters['category'], $category_id ); ?>>
									<?php echo esc_html( $category_label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</label>

					<label>
						<?php echo esc_html__( 'Per page', 'npcink-abilities-toolkit' ); ?>
						<select name="npcink_abilities_toolkit_per_page">
							<?php foreach ( array( 5, 10, 25, 50, 100 ) as $per_page ) : ?>
								<option value="<?php echo esc_attr( (string) $per_page ); ?>" <?php selected( $filters['per_page'], $per_page ); ?>>
									<?php echo esc_html( (string) $per_page ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</label>
				</div>
			</details>
		</form>
		<?php
	}

	/**
	 * Returns sorted categories for catalog filters.
	 *
	 * @param array<string,array<string,mixed>> $registered Registered abilities.
	 * @return array<string,string>
	 */
	private function get_catalog_categories( array $registered ) {
		$categories = array();

		foreach ( $registered as $definition ) {
			$category = (string) ( $definition['category'] ?? '' );
			if ( '' !== $category ) {
				$categories[ $category ] = $this->get_category_display_label( $category );
			}
		}

		asort( $categories );

		return $categories;
	}

	/**
	 * Filters registered abilities for catalog display.
	 *
	 * @param array<string,array<string,mixed>> $registered Registered abilities.
	 * @param array<string,mixed>               $filters Active filters.
	 * @return array<string,array<string,mixed>>
	 */
	private function filter_ability_catalog( array $registered, array $filters ) {
		$query    = strtolower( (string) $filters['query'] );
		$risk     = (string) $filters['risk'];
		$category = (string) $filters['category'];
		$group    = (string) $filters['group'];
		$filtered = array();

		foreach ( $registered as $ability_id => $definition ) {
			if ( 'missing' === $filters['callback'] && ! self::missing_callback( $definition ) ) {
				continue;
			}

			$definition_risk     = (string) ( $definition['risk_level'] ?? 'other' );
			$definition_category = (string) ( $definition['category'] ?? '' );
			$definition_group    = Task_Groups::classify( (string) $ability_id, $definition );

			if ( '' !== $risk && $definition_risk !== $risk ) {
				continue;
			}

			if ( '' !== $category && $definition_category !== $category ) {
				continue;
			}

			if ( '' !== $group && $definition_group !== $group ) {
				continue;
			}

			if ( '' !== $query ) {
				$haystack = strtolower(
					implode(
						' ',
						array(
							(string) $ability_id,
							$definition_category,
							$this->get_category_display_label( $definition_category ),
							Task_Groups::label( $definition_group ),
							(string) ( $definition['label'] ?? '' ),
							(string) ( $definition['description'] ?? '' ),
						)
					)
				);

				if ( false === strpos( $haystack, $query ) ) {
					continue;
				}
			}

			$filtered[ $ability_id ] = $definition;
		}

		return $filtered;
	}

	/**
	 * Renders catalog pagination for the ability list.
	 *
	 * @param int                 $current_page Current page number.
	 * @param int                 $total_pages Total page count.
	 * @param array<string,mixed> $filters Active filters.
	 * @return void
	 */
	private function render_catalog_pagination( $current_page, $total_pages, array $filters ) {
		if ( $total_pages <= 1 ) {
			return;
		}

		$args = $this->get_catalog_view_query( $filters );
		$args['npcink_abilities_toolkit_paged'] = '%#%';
		$base_url = str_replace(
			'npcink_abilities_toolkit_paged=%25%23%25',
			'npcink_abilities_toolkit_paged=%#%',
			Task_Groups::catalog_url( $args, '' )
		);

		$links = paginate_links(
			array(
				'base'      => $base_url,
				'current'   => $current_page,
				'total'     => $total_pages,
				'prev_text' => __( 'Previous', 'npcink-abilities-toolkit' ),
				'next_text' => __( 'Next', 'npcink-abilities-toolkit' ),
				'show_all'  => $total_pages <= 9,
			)
		);

		if ( empty( $links ) ) {
			return;
		}
		?>
		<div class="npcink-abilities-toolkit-pagination">
			<?php echo wp_kses_post( $links ); ?>
		</div>
		<?php
	}

	/**
	 * Returns a user-facing ability category label.
	 *
	 * @param string $category_id Category id.
	 * @return string
	 */
	private function get_category_display_label( $category_id ) {
		$categories = $this->categories->all();
		$label      = (string) ( $categories[ $category_id ]['label'] ?? '' );

		return '' !== $label ? $label : $category_id;
	}

	/**
	 * Returns a user-facing risk label.
	 *
	 * @param string $risk Risk level.
	 * @return string
	 */
	private function get_risk_display_label( $risk ) {
		$labels = array(
			'read'        => __( 'Read-only', 'npcink-abilities-toolkit' ),
			'write'       => __( 'Requires host approval', 'npcink-abilities-toolkit' ),
			'destructive' => __( 'High risk, approval required', 'npcink-abilities-toolkit' ),
			'other'       => __( 'Review required', 'npcink-abilities-toolkit' ),
		);

		return $labels[ $risk ] ?? $labels['other'];
	}

	/**
	 * Renders one ability table.
	 *
	 * @param array<string,array<string,mixed>> $abilities Ability definitions.
	 * @param array<string,array<string,mixed>> $registered Full registered ability map.
	 * @return void
	 */
	private function render_ability_table( array $abilities, array $registered ) {
		?>
		<table class="widefat striped npcink-abilities-toolkit-ability-table">
			<thead><tr>
				<th scope="col"><?php echo esc_html__( 'Ability', 'npcink-abilities-toolkit' ); ?></th>
				<th scope="col"><?php echo esc_html__( 'Task group', 'npcink-abilities-toolkit' ); ?></th>
				<th scope="col"><?php echo esc_html__( 'Risk', 'npcink-abilities-toolkit' ); ?></th>
				<th scope="col"><?php echo esc_html__( 'Source', 'npcink-abilities-toolkit' ); ?></th>
			</tr></thead>
			<tbody>
				<?php foreach ( $abilities as $ability_id => $definition ) : ?>
					<?php
					$channels = Entrypoint_Status::describe( (string) $ability_id, $registered );
					$copy_id  = 'atk-id-' . rawurlencode( (string) $ability_id );
					$label  = (string) ( $definition['label'] ?? '' );
					$risk   = (string) ( $definition['risk_level'] ?? 'other' );
					$source = explode( '/', (string) $ability_id )[0];
					$ready  = ! self::missing_callback( $definition );
					?>
					<tr>
						<td>
							<strong><?php echo esc_html( '' !== $label ? $label : (string) $ability_id ); ?></strong>
							<?php if ( ! $ready ) : ?>
								<span class="npcink-abilities-toolkit-missing"><?php echo esc_html__( 'Callback missing', 'npcink-abilities-toolkit' ); ?></span>
							<?php endif; ?>
							<p><?php echo esc_html( (string) ( $definition['description'] ?? '' ) ); ?></p>
							<details>
								<summary><?php echo esc_html__( 'Technical details', 'npcink-abilities-toolkit' ); ?></summary>
								<code id="<?php echo esc_attr( $copy_id ); ?>"><?php echo esc_html( (string) $ability_id ); ?></code>
								<button type="button" class="button button-small" data-npcink-abilities-toolkit-copy="<?php echo esc_attr( $copy_id ); ?>"><?php echo esc_html__( 'Copy ID', 'npcink-abilities-toolkit' ); ?></button>
								<code><?php echo esc_html( (string) ( $definition['category'] ?? '-' ) ); ?></code>
								<p><?php echo esc_html( $ready ? __( 'Callback ready', 'npcink-abilities-toolkit' ) : __( 'Callback missing', 'npcink-abilities-toolkit' ) ); ?></p>
								<?php foreach ( array( 'input_schema' => __( 'Input', 'npcink-abilities-toolkit' ), 'output_schema' => __( 'Output', 'npcink-abilities-toolkit' ) ) as $key => $title ) : ?>
									<p><?php echo esc_html( $title . ': ' . ( is_array( $definition[ $key ] ?? null ) ? __( 'yes', 'npcink-abilities-toolkit' ) : __( 'no', 'npcink-abilities-toolkit' ) ) ); ?></p>
								<?php endforeach; ?>
								<?php foreach ( array( 'rest_exposed' => __( 'REST API declared', 'npcink-abilities-toolkit' ), 'mcp_public' => __( 'MCP public access declared', 'npcink-abilities-toolkit' ) ) as $key => $title ) : ?>
									<p><?php echo esc_html( $title . ': ' . ( $channels[ $key ] ? __( 'yes', 'npcink-abilities-toolkit' ) : __( 'no', 'npcink-abilities-toolkit' ) ) ); ?></p>
								<?php endforeach; ?>
								<p class="description"><?php echo esc_html__( 'Declarations do not grant user or client access.', 'npcink-abilities-toolkit' ); ?></p>
							</details>
						</td>
						<td><?php echo esc_html( Task_Groups::label( Task_Groups::classify( (string) $ability_id, $definition ) ) ); ?></td>
						<td><?php echo esc_html( $this->get_risk_display_label( $risk ) ); ?></td>
						<td><?php echo esc_html( 'npcink-abilities-toolkit' === $source ? __( 'Built-in', 'npcink-abilities-toolkit' ) : $source ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
