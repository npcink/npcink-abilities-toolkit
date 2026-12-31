<?php
/** Opt-in, local-only WordPress Ability for the official MCP Adapter. */
namespace Npcink_Abilities_Toolkit\Integration;

use Npcink_Abilities_Toolkit\Admin\Article_Search_Access as Access;
use Npcink_Abilities_Toolkit\Packages\Read_Definitions\Public_Article_Search as Search;

defined( 'ABSPATH' ) || exit;

final class Article_Search_Mcp {
	public const NAME = 'npcink-toolbox/search-public-articles';
	private const EXECUTOR = 'mcp-adapter/execute-ability';
	private ?array $pending = null;

	public static function register(): void {
		if ( ! get_option( Access::OPTION ) || ! Access::independent() || wp_has_ability( self::NAME ) ) {
			return;
		}
		$self = new self();
		$ability = wp_register_ability( self::NAME, array(
			'category' => 'npcink-abilities-toolkit-data',
			'label' => __( 'Search public articles', 'npcink-abilities-toolkit' ),
			'description' => __( 'Use mode=keyword for a local phrase search of editable public posts. At most five candidates. Optional match is an anonymous excerpt. Partial or empty results do not establish site-wide absence. No Cloud search.', 'npcink-abilities-toolkit' ),
			'input_schema' => array(
				'type' => 'object', 'additionalProperties' => false, 'required' => array( 'query', 'mode' ),
				'properties' => array(
					'query' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 180 ),
					'mode' => array( 'type' => 'string', 'enum' => array( 'keyword' ) ),
				),
			),
			'output_schema' => Search::local_search_schema(),
			'meta' => array(
				'show_in_rest' => false, 'mcp' => array( 'public' => true ),
				'annotations' => array( 'readonly' => true, 'destructive' => false, 'open_world' => true, 'idempotent' => false ),
			),
			'permission_callback' => static fn( $args = null ) => ( null === $args || ( is_array( $args ) && 'keyword' === ( $args['mode'] ?? null ) ) ) && Access::allows(),
			'execute_callback' => array( $self, 'execute' ),
		) );
		if ( $ability instanceof \WP_Ability ) {
			add_action( 'wp_before_execute_ability', array( $self, 'begin' ), 10, 2 );
			add_action( 'wp_after_execute_ability', array( $self, 'finish' ) );
		}
	}

	public function finish( $name ): void {
		if ( self::EXECUTOR === $name ) {
			$this->pending = null;
		}
	}

	public function begin( $name, $input ): void {
		if ( self::EXECUTOR !== $name ) {
			return;
		}
		$this->pending = null;
		$args = $input['parameters'] ?? null;
		if ( self::NAME !== ( $input['ability_name'] ?? null ) || ! is_array( $args ) || count( $args ) !== 2
			|| 'keyword' !== ( $args['mode'] ?? null ) || ! is_string( $args['query'] ?? null ) || '' === trim( $args['query'] ) || 1 !== preg_match( '/^.{1,180}$/usD', $args['query'] ) ) {
			return;
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$user = get_current_user_id();
			if ( ! wp_cache_supports( 'flush_runtime' ) || ! wp_cache_flush_runtime() ) {
				return;
			}
			wp_set_current_user( 0 );
			wp_set_current_user( $user );
		}
		if ( Access::allows() ) {
			$this->pending = array( $args['query'], get_current_blog_id(), get_current_user_id() );
		}
	}

	public function execute( $args ) {
		$pending = $this->pending;
		$this->pending = null;
		$grant = static fn() => $pending && $pending[1] === get_current_blog_id() && $pending[2] === get_current_user_id() && Access::allows();
		if ( ! $grant() || ! is_array( $args ) || count( $args ) !== 2 || 'keyword' !== ( $args['mode'] ?? null ) || $pending[0] !== ( $args['query'] ?? null ) ) {
			return new \WP_Error( 'knowledge_denied', 'Access denied.' );
		}
		if ( ! Search::reserve() ) {
			return new \WP_Error( 'knowledge_limited', 'Local search limit reached.' );
		}
		$result = ( new Search() )->search( $args['query'], $grant );
		if ( $result instanceof \WP_Error ) {
			return $result;
		}
		return array( 'results' => array_values( $result['rows'] ), 'partial' => $result['partial'], 'semantic' => 'not_requested', 'degraded' => false );
	}
}
