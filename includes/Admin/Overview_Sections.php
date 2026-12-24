<?php
/**
 * Registration status for the admin page.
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

		$risks = array_column( $registered, 'risk_level' );
		if ( ! Read_Only_Mode::is_enabled() && in_array( 'read', $risks, true ) && ! array_intersect( array( 'write', 'destructive' ), $risks ) ) {
			$messages[] = __( 'No write or destructive abilities are registered. The host or registration settings may restrict them even with read-only mode off.', 'npcink-abilities-toolkit' );
		}

		$issues = array_filter( $registered, array( self::class, 'missing_callback' ) );
		if ( ! empty( $issues ) ) {
			$messages[] = __( 'Some abilities have no callable handler. Check the marked rows below.', 'npcink-abilities-toolkit' );
		}

		if ( empty( $messages ) ) {
			/* translators: %d: total registrations, not client permissions. */
			$summary = __( '%d abilities registered. Registration does not grant client access.', 'npcink-abilities-toolkit' );
			printf( '<p class="description">%s</p>', esc_html( sprintf( $summary, count( $registered ) ) ) );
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
				<?php if ( ! empty( $issues ) ) : ?>
					<a href="<?php echo esc_url( Task_Groups::catalog_url( array( 'atk_callback' => 'missing' ) ) ); ?>"><?php echo esc_html__( 'Show missing callbacks', 'npcink-abilities-toolkit' ); ?></a> ·
				<?php endif; ?>
				<a href="<?php echo esc_url( Docs_Links::troubleshooting() ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Troubleshooting docs', 'npcink-abilities-toolkit' ); ?></a>
			</p>
		</div>
		<?php
	}
}
