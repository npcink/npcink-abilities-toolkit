<?php
/**
 * Read-only mode form, separate from option and permission handling.
 *
 * @package NpcinkAbilitiesToolkit
 */

namespace Npcink_Abilities_Toolkit\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the operator's narrowing-only package choice.
 */
final class Read_Only_Mode_View {
	/**
	 * @param bool $enabled Whether read-only mode is enabled.
	 * @return void
	 */
	public static function render( $enabled ) {
		?>
		<form class="npcink-abilities-toolkit-readonly-mode" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( Read_Only_Mode::TOGGLE_ACTION ); ?>" />
			<input type="hidden" name="redirect_to" value="<?php echo esc_attr( menu_page_url( Test_Page::MENU_SLUG, false ) ); ?>" />
			<?php echo wp_nonce_field( Read_Only_Mode::TOGGLE_ACTION, '_wpnonce', true, false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php echo esc_html__( 'Read-only mode', 'npcink-abilities-toolkit' ); ?></th>
					<td>
						<label for="npcink-abilities-toolkit-readonly-mode">
							<input id="npcink-abilities-toolkit-readonly-mode" type="checkbox" name="read_only_mode" value="1" aria-describedby="npcink-readonly-help" <?php checked( $enabled ); ?> />
							<?php echo esc_html__( 'Disable write and destructive packages', 'npcink-abilities-toolkit' ); ?>
						</label>
						<p class="description" id="npcink-readonly-help"><?php echo esc_html__( 'Takes effect on the next request. Hosts cannot override this restriction. Reads and comment helpers remain available. Turning off read-only mode does not bypass host approval.', 'npcink-abilities-toolkit' ); ?></p>
					</td>
				</tr>
			</table>
			<p class="submit"><button type="submit" class="button button-primary"><?php echo esc_html__( 'Save Changes', 'npcink-abilities-toolkit' ); ?></button></p>
		</form>
		<?php
	}
}
