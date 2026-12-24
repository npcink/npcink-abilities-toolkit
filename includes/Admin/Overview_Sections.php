<?php
/**
 * Registration status and runtime information for the admin page.
 *
 * @package NpcinkAbilitiesToolkit
 */

namespace Npcink_Abilities_Toolkit\Admin;

use Npcink_Abilities_Toolkit\Support\Docs_Links;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @mixin Test_Page */
trait Overview_Sections {
	private function render_status_summary( array $status, array $registered ) {
		$this->render_status_attention( $status, $registered );
		Read_Only_Mode::render();
		$this->render_ability_catalog( $registered );
	}

	private function render_runtime( array $status, array $registered ) {
		?>
		<h2><?php echo esc_html__( 'Runtime', 'npcink-abilities-toolkit' ); ?></h2>
		<p>WordPress <?php echo esc_html( (string) $status['wp_version'] ); ?></p>
		<p><?php echo esc_html( Catalog_Presentation::registry_summary( $registered ) ); ?></p>
		<p><?php echo esc_html( $status['has_host_menu'] ? __( 'A Npcink AI host menu is available.', 'npcink-abilities-toolkit' ) : __( 'Standalone', 'npcink-abilities-toolkit' ) ); ?></p>
		<?php
		$this->render_package_status();
	}

	private function render_status_attention( array $status, array $registered ) {
		$messages = array();

		if ( ! $status['has_ability_registration'] || ! $status['has_category_registration'] ) {
			$messages[] = __( 'Abilities API registration functions are unavailable.', 'npcink-abilities-toolkit' );
		}

		if ( ! $status['has_rest_abilities_route'] || ! $status['has_rest_categories_route'] ) {
			$messages[] = __( 'Abilities API REST discovery routes are missing.', 'npcink-abilities-toolkit' );
		}

		if ( empty( $registered ) ) {
			$messages[] = __( 'No abilities are registered by this package yet.', 'npcink-abilities-toolkit' );
		}

		if ( isset( $status['home_url'], $status['site_url'] ) && $status['home_url'] !== $status['site_url'] ) {
			$messages[] = __( 'Home URL and Site URL differ; verify local site routing before testing endpoint values.', 'npcink-abilities-toolkit' );
		}

		if ( $this->get_callback_issue_count( $registered ) > 0 ) {
			$messages[] = __( 'Some abilities have no callable handler. Check the marked rows below.', 'npcink-abilities-toolkit' );
		}

		if ( empty( $messages ) ) {
			printf(
				'<p class="description">%s</p>',
				esc_html( sprintf(
					/* translators: %d: total registrations, not client permissions. */
					__( '%d abilities registered. Registration does not grant client access.', 'npcink-abilities-toolkit' ),
					count( $registered )
				) )
			);
			return;
		}
		?>
		<div class="notice notice-warning inline">
			<ul>
				<?php foreach ( $messages as $message ) : ?>
					<li><?php echo esc_html( $message ); ?></li>
				<?php endforeach; ?>
			</ul>
			<p>
				<a href="<?php echo esc_url( Docs_Links::troubleshooting() ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Troubleshooting docs', 'npcink-abilities-toolkit' ); ?></a>
			</p>
		</div>
		<?php
	}

}
