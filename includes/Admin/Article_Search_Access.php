<?php
/** Site-local consent for the public article MCP tool, not a transport credential. */
namespace Npcink_Abilities_Toolkit\Admin;

defined( 'ABSPATH' ) || exit;

final class Article_Search_Access {
	public const OPTION = 'npcink_abilities_toolkit_article_mcp';

	public static function register(): void {
		register_setting( self::OPTION, self::OPTION, array( 'type' => 'integer', 'sanitize_callback' => array( self::class, 'sanitize' ) ) );
	}

	/** Legacy Toolbox and its explicitly paired pilot own the original name when active. */
	public static function independent(): bool {
		$host = 'Npcink_Toolbox\\Daily_Article_Access';
		return ! class_exists( $host ) || ( defined( $host . '::TOOLKIT_MCP' ) && true === $host::TOOLKIT_MCP && is_callable( array( $host, 'pilot' ) ) && ! $host::pilot() );
	}

	public static function sanitize( $input ): int {
		if ( is_string( $input ) && (string) (int) $input === $input ) {
			$input = (int) $input;
		}
		return is_int( $input ) && $input > 0 && self::independent() && is_user_member_of_blog( $input )
			&& user_can( $input, 'edit_posts' ) && user_can( $input, 'edit_others_posts' ) ? $input : 0;
	}

	/** Read through the current site connection, including on long-running stdio turns. */
	public static function allows(): bool {
		global $wpdb;
		$user = get_current_user_id();
		if ( ! $user || ! self::independent() || ! is_user_member_of_blog( $user ) || ! current_user_can( 'edit_posts' ) || ! current_user_can( 'edit_others_posts' ) ) {
			return false;
		}
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", self::OPTION ) );
		return empty( $wpdb->last_error ) && (string) $user === $id;
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'settings_fields' ) ) {
			return;
		}
		$id = (int) get_option( self::OPTION, 0 );
		$independent = self::independent();
		if ( ! $id && ! $independent ) {
			return;
		}
		?>
		<form method="post" action="options.php" id="npcink-article-mcp">
			<?php settings_fields( self::OPTION ); ?>
			<label for="npcink-article-reader"><strong><?php esc_html_e( 'Public article search via MCP Adapter', 'npcink-abilities-toolkit' ); ?></strong></label>
			<?php
			if ( ! $independent ) {
				esc_html_e( 'Toolbox currently owns search. Saving here only revokes the inactive Toolkit grant.', 'npcink-abilities-toolkit' );
			} else {
				wp_dropdown_users( array(
					'id' => 'npcink-article-reader', 'name' => self::OPTION, 'selected' => $id,
					'capability' => 'edit_others_posts', 'show' => 'user_login',
					'show_option_none' => __( 'Off', 'npcink-abilities-toolkit' ), 'option_none_value' => '0',
				) );
			?>
			<p class="description"><?php esc_html_e( 'Choose one account to search public posts it can edit. Titles, links and excerpts may reach the client, its models and history. Local search does not call Cloud. Client models may charge fees. Select Off to revoke future access. The site shares 10 local searches per minute. Reconnect MCP after saving.', 'npcink-abilities-toolkit' ); ?></p>
			<?php } ?>
			<?php submit_button( __( 'Save search access', 'npcink-abilities-toolkit' ), 'secondary' ); ?>
		</form>
		<?php
	}
}
