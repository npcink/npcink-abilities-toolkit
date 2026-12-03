<?php
/**
 * Ability Catalog browse and audit views for the admin page.
 *
 * @package NpcinkAbilitiesToolkit
 */

namespace Npcink_Abilities_Toolkit\Admin;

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
	 * Browse-by-task is the default operator view. The paginated audit table
	 * remains available as a developer view.
	 *
	 * @param array<string,array<string,mixed>> $registered Registered abilities.
	 * @return void
	 */
	private function render_ability_catalog( array $registered ) {
		ksort( $registered );
		$filters       = $this->get_catalog_filters();
		$filtered      = $this->filter_ability_catalog( $registered, $filters );
		$total         = count( $filtered );
		$is_audit      = Task_Groups::VIEW_AUDIT === $filters['view'];
		$per_page      = (int) $filters['per_page'];
		$total_pages   = max( 1, (int) ceil( max( 1, $total ) / $per_page ) );
		$current_page  = min( (int) $filters['paged'], $total_pages );
		$offset        = ( $current_page - 1 ) * $per_page;
		$paged_results = array_slice( $filtered, $offset, $per_page, true );
		$catalog_blurb = __( 'Review what AI clients can use on this WordPress site. Technical ability IDs and schema signals stay in Connection.', 'npcink-abilities-toolkit' );
		?>
		<section id="npcink-abilities-toolkit-ability-catalog" aria-labelledby="npcink-abilities-toolkit-ability-catalog-title">
		<h2 id="npcink-abilities-toolkit-ability-catalog-title"><?php echo esc_html__( 'Ability Catalog', 'npcink-abilities-toolkit' ); ?></h2>
		<p class="description npcink-abilities-toolkit-lede"><?php echo esc_html( $catalog_blurb ); ?></p>

		<p class="npcink-abilities-toolkit-catalog-views">
			<?php
			$browse_url = Task_Groups::catalog_url( $this->get_catalog_view_query( $filters, Task_Groups::VIEW_BROWSE ) );
			$audit_url  = Task_Groups::catalog_url( $this->get_catalog_view_query( $filters, Task_Groups::VIEW_AUDIT ) );
			?>
			<a class="<?php echo esc_attr( $is_audit ? '' : 'is-current' ); ?>" href="<?php echo esc_url( $browse_url ); ?>"<?php echo $is_audit ? '' : ' aria-current="page"'; ?>><?php echo esc_html__( 'Browse by task', 'npcink-abilities-toolkit' ); ?></a>
			<span aria-hidden="true"> · </span>
			<a class="<?php echo esc_attr( $is_audit ? 'is-current' : '' ); ?>" href="<?php echo esc_url( $audit_url ); ?>"<?php echo $is_audit ? ' aria-current="page"' : ''; ?>><?php echo esc_html__( 'Audit table', 'npcink-abilities-toolkit' ); ?></a>
		</p>

		<?php if ( empty( $registered ) ) : ?>
			<p><?php echo esc_html__( 'No abilities are registered by this package yet.', 'npcink-abilities-toolkit' ); ?></p>
			</section>
			<?php
			return;
		endif;
		?>

		<?php $this->render_catalog_filters( $registered, $filters ); ?>

		<p class="npcink-abilities-toolkit-catalog-meta">
			<?php
			if ( $total > 0 ) {
				if ( $is_audit ) {
					echo esc_html(
						sprintf(
							/* translators: 1: first visible row, 2: last visible row, 3: total filtered rows. */
							__( 'Showing %1$d-%2$d of %3$d abilities.', 'npcink-abilities-toolkit' ),
							$offset + 1,
							min( $offset + $per_page, $total ),
							$total
						)
					);
				} else {
					echo esc_html(
						sprintf(
							/* translators: %d: total filtered abilities. */
							_n( '%d ability.', '%d abilities.', $total, 'npcink-abilities-toolkit' ),
							$total
						)
					);
				}
			} else {
				echo esc_html__( 'No abilities match the current filters.', 'npcink-abilities-toolkit' );
			}
			?>
		</p>

		<?php
		if ( $total > 0 ) {
			if ( $is_audit ) {
				$this->render_ability_table( $paged_results );
				$this->render_catalog_pagination( $current_page, $total_pages, $filters );
			} else {
				$this->render_catalog_browse( $filtered, $filters );
			}
		}
		?>
		</section>
		<?php
	}

	/**
	 * Renders the default task-grouped catalog browse view.
	 *
	 * @param array<string,array<string,mixed>> $filtered Filtered abilities.
	 * @param array<string,mixed>               $filters Active filters.
	 * @return void
	 */
	private function render_catalog_browse( array $filtered, array $filters ) {
		$groups = Task_Groups::summarize( $filtered );
		$open   = '' !== (string) $filters['query'] || '' !== (string) $filters['group'];
		?>
		<div class="npcink-abilities-toolkit-catalog-browse">
			<?php foreach ( $groups as $group ) : ?>
				<details class="npcink-abilities-toolkit-catalog-group"<?php echo $open ? ' open' : ''; ?>>
					<summary>
						<span class="npcink-abilities-toolkit-catalog-group__label"><?php echo esc_html( $group['label'] ); ?></span>
						<span class="npcink-abilities-toolkit-catalog-group__count"><?php echo esc_html( (string) (int) $group['total'] ); ?></span>
						<?php if ( $group['write'] > 0 ) : ?>
							<span class="npcink-abilities-toolkit-catalog-group__write"><?php echo esc_html( (string) (int) $group['write'] ); ?>&nbsp;<?php echo esc_html__( 'host approval', 'npcink-abilities-toolkit' ); ?></span>
						<?php endif; ?>
					</summary>
					<ul class="npcink-abilities-toolkit-catalog-group__list">
						<?php foreach ( $group['abilities'] as $ability_id => $definition ) : ?>
							<?php
							$has_callback = is_callable( $definition['execute_callback'] ?? null );
							$label        = (string) ( $definition['label'] ?? '' );
							$description  = (string) ( $definition['description'] ?? '' );
							$risk_level   = (string) ( $definition['risk_level'] ?? 'other' );
							?>
							<li>
								<div class="npcink-abilities-toolkit-catalog-group__ability">
									<strong><?php echo esc_html( '' !== $label ? $label : (string) $ability_id ); ?></strong>
									<?php if ( '' !== $description ) : ?>
										<span class="npcink-abilities-toolkit-catalog-group__desc"><?php echo esc_html( $description ); ?></span>
									<?php endif; ?>
								</div>
								<span class="npcink-abilities-toolkit-risk-cell">
									<span class="npcink-abilities-toolkit-badge is-risk-<?php echo esc_attr( $risk_level ); ?>"><?php echo esc_html( $this->get_risk_display_label( $risk_level ) ); ?></span>
									<span class="npcink-abilities-toolkit-risk-cell__sep" aria-hidden="true">·</span>
									<span class="<?php echo esc_attr( $has_callback ? 'npcink-abilities-toolkit-ready' : 'npcink-abilities-toolkit-missing' ); ?>">
										<?php echo esc_html( $has_callback ? __( 'available', 'npcink-abilities-toolkit' ) : __( 'needs attention', 'npcink-abilities-toolkit' ) ); ?>
									</span>
								</span>
							</li>
						<?php endforeach; ?>
					</ul>
				</details>
			<?php endforeach; ?>
		</div>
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
		$per_page         = absint( $this->get_admin_query_arg( 'npcink_abilities_toolkit_per_page', '50' ) );
		$per_page         = in_array( $per_page, $allowed_per_page, true ) ? $per_page : 50;
		$risk             = sanitize_key( $this->get_admin_query_arg( 'npcink_abilities_toolkit_risk' ) );
		$view             = sanitize_key( $this->get_admin_query_arg( 'npcink_abilities_toolkit_view', Task_Groups::VIEW_BROWSE ) );
		$group            = sanitize_key( $this->get_admin_query_arg( 'npcink_abilities_toolkit_group' ) );

		return array(
			'query'    => $this->get_admin_query_arg( 'npcink_abilities_toolkit_query' ),
			'risk'     => in_array( $risk, $allowed_risks, true ) ? $risk : '',
			'category' => sanitize_key( $this->get_admin_query_arg( 'npcink_abilities_toolkit_category' ) ),
			'group'    => Task_Groups::is_valid( $group ) ? $group : '',
			'view'     => Task_Groups::VIEW_AUDIT === $view ? Task_Groups::VIEW_AUDIT : Task_Groups::VIEW_BROWSE,
			'per_page' => $per_page,
			'paged'    => max( 1, absint( $this->get_admin_query_arg( 'npcink_abilities_toolkit_paged', '1' ) ) ),
		);
	}

	/**
	 * Returns query args that preserve catalog filters when switching views.
	 *
	 * @param array<string,mixed> $filters Active filters.
	 * @param string              $view Target view.
	 * @return array<string,scalar>
	 */
	private function get_catalog_view_query( array $filters, $view ) {
		return array(
			'npcink_abilities_toolkit_query'    => (string) $filters['query'],
			'npcink_abilities_toolkit_risk'     => (string) $filters['risk'],
			'npcink_abilities_toolkit_category' => (string) $filters['category'],
			'npcink_abilities_toolkit_group'    => (string) $filters['group'],
			'npcink_abilities_toolkit_view'     => (string) $view,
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
		$reset_url  = Task_Groups::catalog_url(
			array(
				'npcink_abilities_toolkit_view' => (string) $filters['view'],
			)
		);
		// Quiet toolbar: search + reset stay primary; risk/category/page size live under More filters.
		$more_open  = '' !== (string) $filters['risk'] || '' !== (string) $filters['category'] || 50 !== (int) $filters['per_page'];
		$groups     = Task_Groups::summarize( $registered );
		?>
		<form class="npcink-abilities-toolkit-filter" method="get" action="<?php echo esc_url( $base_url ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>" />
			<input type="hidden" name="npcink_abilities_toolkit_tab" value="technical" />
			<input type="hidden" name="npcink_abilities_toolkit_sub" value="catalog" />
			<input type="hidden" name="npcink_abilities_toolkit_paged" value="1" />
			<input type="hidden" name="npcink_abilities_toolkit_view" value="<?php echo esc_attr( (string) $filters['view'] ); ?>" />
			<input type="hidden" name="npcink_abilities_toolkit_group" value="<?php echo esc_attr( (string) $filters['group'] ); ?>" />

			<div class="npcink-abilities-toolkit-filter__primary">
				<label>
					<span class="screen-reader-text"><?php echo esc_html__( 'Search', 'npcink-abilities-toolkit' ); ?></span>
					<input type="search" name="npcink_abilities_toolkit_query" value="<?php echo esc_attr( (string) $filters['query'] ); ?>" placeholder="<?php echo esc_attr__( 'Ability name, description, category, or technical ID', 'npcink-abilities-toolkit' ); ?>" />
				</label>

				<p class="npcink-abilities-toolkit-actions">
					<button type="submit" class="button screen-reader-text"><?php echo esc_html__( 'Apply', 'npcink-abilities-toolkit' ); ?></button>
					<a class="button" href="<?php echo esc_url( $reset_url ); ?>"><?php echo esc_html__( 'Reset', 'npcink-abilities-toolkit' ); ?></a>
				</p>
			</div>

			<?php if ( ! empty( $groups ) ) : ?>
				<p class="npcink-abilities-toolkit-catalog-group-nav">
					<?php
					$all_url     = Task_Groups::catalog_url( $this->get_catalog_view_query( array_merge( $filters, array( 'group' => '' ) ), $filters['view'] ) );
					$all_current = '' === (string) $filters['group'];
					?>
					<a class="<?php echo esc_attr( $all_current ? 'is-current' : '' ); ?>" href="<?php echo esc_url( $all_url ); ?>"<?php echo $all_current ? ' aria-current="page"' : ''; ?>><?php echo esc_html__( 'All groups', 'npcink-abilities-toolkit' ); ?></a>
					<?php foreach ( $groups as $slug => $group ) : ?>
						<span aria-hidden="true"> · </span>
						<?php
						$group_url     = Task_Groups::catalog_url( $this->get_catalog_view_query( array_merge( $filters, array( 'group' => $slug ) ), $filters['view'] ) );
						$group_current = $slug === (string) $filters['group'];
						?>
						<a class="<?php echo esc_attr( $group_current ? 'is-current' : '' ); ?>" href="<?php echo esc_url( $group_url ); ?>"<?php echo $group_current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $group['label'] ); ?></a>
					<?php endforeach; ?>
				</p>
			<?php endif; ?>

			<details class="npcink-abilities-toolkit-filter__more"<?php echo $more_open ? ' open' : ''; ?>>
				<summary><?php echo esc_html__( 'More filters', 'npcink-abilities-toolkit' ); ?></summary>
				<div class="npcink-abilities-toolkit-filter__more-body">
					<label>
						<?php echo esc_html__( 'Risk', 'npcink-abilities-toolkit' ); ?>
						<select name="npcink_abilities_toolkit_risk">
							<option value=""><?php echo esc_html__( 'All risks', 'npcink-abilities-toolkit' ); ?></option>
							<option value="read" <?php selected( $filters['risk'], 'read' ); ?>><?php echo esc_html__( 'Read', 'npcink-abilities-toolkit' ); ?></option>
							<option value="write" <?php selected( $filters['risk'], 'write' ); ?>><?php echo esc_html__( 'Write', 'npcink-abilities-toolkit' ); ?></option>
							<option value="destructive" <?php selected( $filters['risk'], 'destructive' ); ?>><?php echo esc_html__( 'Destructive', 'npcink-abilities-toolkit' ); ?></option>
							<option value="other" <?php selected( $filters['risk'], 'other' ); ?>><?php echo esc_html__( 'Other', 'npcink-abilities-toolkit' ); ?></option>
						</select>
					</label>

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
	 * Renders catalog pagination for the audit table.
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

		$base_url = add_query_arg(
			array(
				'npcink_abilities_toolkit_tab'      => 'technical',
				'npcink_abilities_toolkit_sub'      => 'catalog',
				'npcink_abilities_toolkit_query'    => (string) $filters['query'],
				'npcink_abilities_toolkit_risk'     => (string) $filters['risk'],
				'npcink_abilities_toolkit_category' => (string) $filters['category'],
				'npcink_abilities_toolkit_group'    => (string) $filters['group'],
				'npcink_abilities_toolkit_view'     => (string) $filters['view'],
				'npcink_abilities_toolkit_per_page' => (int) $filters['per_page'],
				'npcink_abilities_toolkit_paged'    => '%#%',
			),
			menu_page_url( self::MENU_SLUG, false )
		);
		$base_url = str_replace( '%25%23%25', '%#%', $base_url );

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
	 * @return void
	 */
	private function render_ability_table( array $abilities ) {
		?>
		<table class="widefat striped npcink-abilities-toolkit-ability-table">
			<colgroup>
				<col class="npcink-abilities-toolkit-ability-table__ability" />
				<col class="npcink-abilities-toolkit-ability-table__description" />
				<col class="npcink-abilities-toolkit-ability-table__risk" />
			</colgroup>
			<thead>
				<tr>
					<th scope="col"><?php echo esc_html__( 'Ability', 'npcink-abilities-toolkit' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'What it allows', 'npcink-abilities-toolkit' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Risk', 'npcink-abilities-toolkit' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $abilities as $ability_id => $definition ) : ?>
					<?php
					$has_callback = is_callable( $definition['execute_callback'] ?? null );
					$label        = (string) ( $definition['label'] ?? '' );
					$description  = (string) ( $definition['description'] ?? '' );
					?>
					<tr>
						<td class="npcink-abilities-toolkit-ability-cell">
							<?php if ( '' !== $label ) : ?>
								<strong><?php echo esc_html( $label ); ?></strong>
							<?php else : ?>
								<strong><?php echo esc_html( (string) $ability_id ); ?></strong>
							<?php endif; ?>
						</td>
						<td>
							<?php echo esc_html( '' !== $description ? $description : __( 'No description provided.', 'npcink-abilities-toolkit' ) ); ?>
						</td>
						<td>
							<?php $risk_level = (string) ( $definition['risk_level'] ?? 'other' ); ?>
							<span class="npcink-abilities-toolkit-risk-cell">
								<span class="npcink-abilities-toolkit-badge is-risk-<?php echo esc_attr( $risk_level ); ?>"><?php echo esc_html( $this->get_risk_display_label( $risk_level ) ); ?></span>
								<span class="npcink-abilities-toolkit-risk-cell__sep" aria-hidden="true">·</span>
								<span class="<?php echo esc_attr( $has_callback ? 'npcink-abilities-toolkit-ready' : 'npcink-abilities-toolkit-missing' ); ?>">
									<?php echo esc_html( $has_callback ? __( 'available', 'npcink-abilities-toolkit' ) : __( 'needs attention', 'npcink-abilities-toolkit' ) ); ?>
								</span>
							</span>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
