<?php
/**
 * Admin page for Abilities API endpoints.
 *
 * @package NpcinkAbilitiesToolkit
 */

namespace Npcink_Abilities_Toolkit\Admin;

use Npcink_Abilities_Toolkit\Registry\Ability_Registrar;
use Npcink_Abilities_Toolkit\Registry\Category_Registrar;
use Npcink_Abilities_Toolkit\Support\Docs_Links;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders a compact operator-facing Abilities surface.
 */
final class Test_Page {
	use Overview_Sections;
	use Catalog_Sections;

	const PARENT_MENU_SLUG    = 'npcink-ai';
	const MENU_SLUG           = 'npcink-abilities-toolkit';
	private const DIAGNOSTICS_ID = 'npcink-abilities-toolkit/wp-diagnostics-summary';
	const ADMIN_REQUEST_ACTION = 'npcink_abilities_admin_request';

	/**
	 * Ability registrar.
	 *
	 * @var Ability_Registrar
	 */
	private $abilities;

	/**
	 * Category registrar.
	 *
	 * @var Category_Registrar
	 */
	private $categories;

	/**
	 * Admin hook suffixes that should load this page's assets.
	 *
	 * @var array<int,string>
	 */
	private $hook_suffixes = array();

	/**
	 * Constructor.
	 *
	 * @param Ability_Registrar  $abilities Ability registrar.
	 * @param Category_Registrar $categories Category registrar.
	 */
	public function __construct( Ability_Registrar $abilities, Category_Registrar $categories ) {
		$this->abilities  = $abilities;
		$this->categories = $categories;
	}

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function boot() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 40 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_npcink_abilities_toolkit_readonly_check', array( $this, 'run_readonly_check' ) );
		Read_Only_Mode::boot();
		add_action( 'admin_init', array( Article_Search_Access::class, 'register' ) );
		( new Welcome_Notice() )->boot();
	}

	/**
	 * Enqueues the admin page assets.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( ! in_array( (string) $hook_suffix, $this->hook_suffixes, true ) ) {
			return;
		}

		$handle  = 'npcink-abilities-toolkit-admin';
		$version = defined( 'NPCINK_ABILITIES_TOOLKIT_VERSION' ) ? NPCINK_ABILITIES_TOOLKIT_VERSION : '1.0.0';

		wp_enqueue_style(
			$handle,
			plugins_url( 'assets/admin.css', NPCINK_ABILITIES_TOOLKIT_FILE ),
			array(),
			$this->asset_version( 'assets/admin.css', $version )
		);

		wp_enqueue_script(
			$handle,
			plugins_url( 'assets/admin.js', NPCINK_ABILITIES_TOOLKIT_FILE ),
			array(),
			$this->asset_version( 'assets/admin.js', $version ),
			true
		);
	}

	/**
	 * Returns a cache-busting version for one bundled asset: the file
	 * modification time busts stale browser caches between releases.
	 *
	 * @param string $relative_path Path relative to the plugin root.
	 * @param string $fallback_version Fallback when the file is unreadable.
	 * @return string
	 */
	private function asset_version( $relative_path, $fallback_version ) {
		$path = plugin_dir_path( NPCINK_ABILITIES_TOOLKIT_FILE ) . $relative_path;
		$mtime = file_exists( $path ) ? filemtime( $path ) : false;
		return false !== $mtime ? (string) $mtime : (string) $fallback_version;
	}

	/**
	 * Adds the Tools submenu page.
	 *
	 * @return void
	 */
	public function register_menu() {
		if ( $this->has_npcink_parent_menu() ) {
			$this->hook_suffixes[] = add_submenu_page(
				self::PARENT_MENU_SLUG,
				__( 'AI Ability Set', 'npcink-abilities-toolkit' ),
				__( 'AI Ability Set', 'npcink-abilities-toolkit' ),
				'manage_options',
				self::MENU_SLUG,
				array( $this, 'render' ),
				40
			);
			return;
		}

		$this->hook_suffixes[] = add_management_page(
			__( 'AI Ability Set', 'npcink-abilities-toolkit' ),
			__( 'AI Ability Set', 'npcink-abilities-toolkit' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Returns whether a Npcink AI parent menu was registered by a host plugin.
	 *
	 * @return bool
	 */
	private function has_npcink_parent_menu() {
		global $menu;

		foreach ( (array) $menu as $item ) {
			if ( isset( $item[2] ) && self::PARENT_MENU_SLUG === $item[2] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Renders the page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'npcink-abilities-toolkit' ) );
		}

		$registered = $this->abilities->all();
		?>
		<div class="wrap npcink-abilities-toolkit-admin">
			<h1><?php echo esc_html__( 'AI Ability Set', 'npcink-abilities-toolkit' ); ?></h1>
			<?php
			$this->render_status_attention( $this->get_environment_status(), $registered );
			$this->render_save_notice( $this->get_admin_query_arg( 'atk_saved' ) );
			Read_Only_Mode::render();
			Article_Search_Access::render();
			$this->render_ability_catalog( $registered );
			$this->render_developer_info( $registered );
			?>
		</div>
		<?php
	}

	/**
	 * Returns a sanitized admin query arg.
	 *
	 * @param string $key Query arg key.
	 * @return string
	 */
	private function get_admin_query_arg( $key ) {
		$value = filter_input( INPUT_GET, $key, FILTER_UNSAFE_RAW );
		return is_string( $value ) ? sanitize_text_field( $value ) : '';
	}

	private function render_save_notice( string $result ): void {
		$enabled = Read_Only_Mode::is_enabled();
		if ( 'failed' === $result ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Could not save read-only mode. Reload and try again.', 'npcink-abilities-toolkit' ) . '</p></div>';
		} elseif ( ( $enabled ? 'on' : 'off' ) === $result ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html( $enabled ? __( 'Read-only mode enabled.', 'npcink-abilities-toolkit' ) : __( 'Read-only mode disabled.', 'npcink-abilities-toolkit' ) ) . '</p></div>';
		}
	}

	private static function missing_callback( array $definition ): bool {
		return ! is_callable( $definition['execute_callback'] ?? null );
	}

	/**
	 * @param array<string,mixed> $registered Registered abilities.
	 */
	private function render_developer_info( array $registered ) {
		$available = isset( $registered[ self::DIAGNOSTICS_ID ] );
		$endpoints = array(
			'npcink-abilities-toolkit-abilities-endpoint' => array(
				'label' => __( 'Abilities Endpoint', 'npcink-abilities-toolkit' ),
				'copy'  => __( 'Copy Abilities Endpoint', 'npcink-abilities-toolkit' ),
				'url'   => rest_url( 'wp-abilities/v1/abilities' ),
			),
			'npcink-abilities-toolkit-contract-endpoint' => array(
				'label' => __( 'Contract Endpoint', 'npcink-abilities-toolkit' ),
				'copy'  => __( 'Copy Contract Endpoint', 'npcink-abilities-toolkit' ),
				'url'   => rest_url( 'npcink-abilities-toolkit/v1/contract' ),
			),
		);
		?>
		<details class="npcink-abilities-toolkit-developer"
			data-running="<?php echo esc_attr__( 'Running', 'npcink-abilities-toolkit' ); ?>"
			data-failed="<?php echo esc_attr__( 'Request failed', 'npcink-abilities-toolkit' ); ?>"
			data-copied-label="<?php echo esc_attr__( 'Copied', 'npcink-abilities-toolkit' ); ?>"
			data-copy-failed-label="<?php echo esc_attr__( 'Copy failed', 'npcink-abilities-toolkit' ); ?>">
			<summary><?php echo esc_html__( 'Developer information', 'npcink-abilities-toolkit' ); ?></summary>
			<table class="form-table" role="presentation">
				<tbody>
				<?php foreach ( $endpoints as $id => $endpoint ) : ?>
					<tr>
						<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $endpoint['label'] ); ?></label></th>
						<td>
							<div class="npcink-abilities-toolkit-endpoint">
								<input type="text" class="code" dir="ltr" readonly id="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( $endpoint['url'] ); ?>" />
								<button type="button" class="button" data-npcink-abilities-toolkit-copy="<?php echo esc_attr( $id ); ?>" aria-label="<?php echo esc_attr( $endpoint['copy'] ); ?>"><?php echo esc_html__( 'Copy', 'npcink-abilities-toolkit' ); ?></button>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description">
				<?php echo esc_html__( 'The REST check uses your admin session. It does not verify external client or MCP access.', 'npcink-abilities-toolkit' ); ?>
				<a href="<?php echo esc_url( Docs_Links::quickstart() ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'REST client quickstart', 'npcink-abilities-toolkit' ); ?></a>
			</p>
			<p>
				<button type="button" class="button" id="npcink-abilities-toolkit-rest-check"
					data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"
					data-unreachable="<?php echo esc_attr__( 'No response. Check the site address and network.', 'npcink-abilities-toolkit' ); ?>"
					data-ok="<?php echo esc_attr__( 'Ability list received.', 'npcink-abilities-toolkit' ); ?>"
					data-count="<?php echo esc_attr__( 'Toolkit abilities found:', 'npcink-abilities-toolkit' ); ?>"
					data-empty="<?php echo esc_attr__( 'No Toolkit abilities found.', 'npcink-abilities-toolkit' ); ?>"
					data-invalid="<?php echo esc_attr__( 'Expected a JSON list of abilities.', 'npcink-abilities-toolkit' ); ?>"
					data-denied="<?php echo esc_attr__( 'Check your session and REST permissions.', 'npcink-abilities-toolkit' ); ?>">
					<?php echo esc_html__( 'Check REST API', 'npcink-abilities-toolkit' ); ?>
				</button>
				<span role="status"></span>
			</p>
			<p>
				<button type="button" class="button" id="npcink-abilities-toolkit-diagnose" <?php disabled( ! $available ); ?>
					data-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
					data-nonce="<?php echo esc_attr( wp_create_nonce( self::ADMIN_REQUEST_ACTION ) ); ?>">
					<?php echo esc_html__( 'Run Redacted Diagnostics', 'npcink-abilities-toolkit' ); ?>
				</button>
				<span role="status"></span>
			</p>
			<?php if ( ! $available ) : ?>
				<p class="description"><?php echo esc_html__( 'A disabled check means its ability is not registered on this site. A host product or site filter may have turned that package off.', 'npcink-abilities-toolkit' ); ?></p>
			<?php endif; ?>
			<div hidden>
				<textarea id="npcink-abilities-toolkit-admin-output" aria-label="<?php echo esc_attr__( 'Raw response for support', 'npcink-abilities-toolkit' ); ?>" class="large-text code" readonly rows="10"></textarea>
				<button type="button" class="button" data-npcink-abilities-toolkit-copy="npcink-abilities-toolkit-admin-output"><?php echo esc_html__( 'Copy response', 'npcink-abilities-toolkit' ); ?></button>
			</div>
		</details>
		<?php
	}

	public function run_readonly_check() {
		if ( ! check_ajax_referer( self::ADMIN_REQUEST_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Reload the page and try again.', 'npcink-abilities-toolkit' ) ), 403 );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to run this check.', 'npcink-abilities-toolkit' ) ), 403 );
		}

		$check = isset( $_POST['check'] ) ? sanitize_key( wp_unslash( $_POST['check'] ) ) : '';
		if ( 'diagnostics-summary' !== $check ) {
			wp_send_json_error( array( 'message' => __( 'Unknown read-only check.', 'npcink-abilities-toolkit' ) ), 400 );
		}

		$request = new \WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/' . self::DIAGNOSTICS_ID . '/run' );
		$input = array(
			'include_plugins'      => false,
			'include_theme'        => true,
			'include_cron'         => false,
			'include_updates'      => false,
			'include_current_user' => false,
			'include_object_cache' => true,
			'include_rewrite'      => true,
			'include_https'        => true,
		);
		$request->set_query_params( array( 'input' => $input ) );
		$response = rest_do_request( $request );

		$status = is_object( $response ) && method_exists( $response, 'get_status' ) ? (int) $response->get_status() : 500;
		$body   = is_object( $response ) && method_exists( $response, 'get_data' ) ? $response->get_data() : null;

		wp_send_json(
			array(
				'ability_id' => self::DIAGNOSTICS_ID,
				'status'     => $status,
				'body'       => $body,
			),
			$status >= 400 ? $status : 200
		);
	}

	/**
	 * Returns environment status for the admin page.
	 *
	 * @return array<string,mixed>
	 */
	private function get_environment_status() {
		$routes = array();
		if ( function_exists( 'rest_get_server' ) ) {
			$server = rest_get_server();
			$routes = is_object( $server ) && method_exists( $server, 'get_routes' ) ? $server->get_routes() : array();
		}

		return array(
			'home_url'                   => function_exists( 'home_url' ) ? (string) home_url() : '',
			'site_url'                   => function_exists( 'site_url' ) ? (string) site_url() : '',
			'has_ability_registration'   => function_exists( 'wp_register_ability' ),
			'has_category_registration'  => function_exists( 'wp_register_ability_category' ),
			'has_rest_abilities_route'   => isset( $routes['/wp-abilities/v1/abilities'] ),
			'has_rest_categories_route'  => isset( $routes['/wp-abilities/v1/categories'] ),
		);
	}

}
