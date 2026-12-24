<?php
/** Local Workspace projections. No REST, MCP or persistent reference catalog. */
namespace Npcink_Abilities_Toolkit\Integration;

use Npcink_Abilities_Toolkit\Packages\Read_Definitions\Smart_Ask_Projection;

defined( 'ABSPATH' ) || exit;

final class Workspace_Readonly {
	private const TOOLS = array(
		'list-posts' => array( 'list-posts', 'List public password-free posts by title, newest five by default. Returns a temporary reference for check-post. References expire at the next user message.', array( 'search', 'page', 'per_page', 'order', 'orderby', 'date_after', 'date_before' ) ),
		'check-post' => array( 'get-article-publish-preflight-context', 'Check whether a manual excerpt, featured image and categories are assigned. Search snippets may be auto-generated and do not prove a manual excerpt exists. Requires a fresh list-posts reference from this user turn, never an earlier turn or numeric ID.', array( 'reference' ) ),
		'list-terms' => array( 'list-taxonomy-terms', 'List categories or tags by association count, including empty terms. Counts can overlap and are not public post totals.', array( 'taxonomy', 'search', 'page', 'per_page' ) ),
	);
	private ?Smart_Ask_Projection $projection = null;
	private string $scope = '';
	private ?Workspace_Public_Read_Policy $public_policy = null;

	public static function enabled(): bool {
		return defined( 'NPCINK_WORKSPACE_READONLY_PILOT' ) && true === NPCINK_WORKSPACE_READONLY_PILOT && in_array( wp_get_environment_type(), array( 'local', 'development' ), true );
	}

	private array $registered = array();

	public function boot(): void {
		if ( ! self::enabled() ) {
			return;
		}
		add_action( 'wp_abilities_api_init', array( $this, 'register' ), 20 );
		add_filter( 'npcink_workspace_public_read_policy', function () {
			if ( ! Workspace_Public_Read_Policy::enabled() ) {
				$this->public_policy?->reset();
				return null;
			}
			return $this->public_policy ??= new Workspace_Public_Read_Policy();
		} );
		// Install before lazy registry initialization, even on the first selector call.
		add_filter( 'wpai_workspace_tool_candidates', function ( $candidates ) {
			$this->public_policy?->reset();
			if ( function_exists( 'wp_has_ability' ) && is_array( $candidates ) && self::enabled() && current_user_can( 'manage_options' ) ) {
				// The selector builds the tool set before the turn's resolver loop.
				$this->projection = null;
				foreach ( self::TOOLS as $key => $_tool ) {
					$name = 'npcink-workspace/' . $key;
					if ( wp_has_ability( $name ) && isset( $this->registered[ $name ] ) && wp_get_ability( $name ) === $this->registered[ $name ] ) {
						$candidates[ $name ] = 'manage_options';
					}
				}
			}
			return $candidates;
		} );
	}

	/** Run after the core read pack; do not advertise missing or conflicting registrations. */
	public function register(): void {
		if ( ! self::enabled() ) {
			return;
		}
		foreach ( self::TOOLS as $key => [ $source, $description, $fields ] ) {
			$name   = 'npcink-workspace/' . $key;
			$source = 'npcink-abilities-toolkit/' . $source;
			if ( wp_has_ability( $name ) || ! wp_has_ability( $source ) ) {
				continue;
			}
			$schema = Smart_Ask_Projection::policy( $source )['parameters'];
			$schema['properties'] = array_intersect_key( $schema['properties'], array_flip( $fields ) );
			if ( 'list-posts' === $key ) {
				$schema['properties']['orderby']['enum'] = array( 'date', 'modified' );
				// Core resolves an empty function call as null before schema validation.
				$schema['default'] = array();
				unset( $schema['required'] );
			}
			$ability = wp_register_ability( $name, array(
				'label'               => $key,
				'description'         => $description,
				'category'            => 'npcink-abilities-toolkit-data',
				'input_schema'        => $schema,
				'output_schema'       => array( 'type' => 'object' ),
				'meta'                => array(
					'show_in_rest' => false,
					'annotations'  => array( 'readonly' => true, 'destructive' => false, 'open_world' => false, 'idempotent' => true ),
				),
				'permission_callback' => fn( $args = null ) => null !== $this->prepare( $key, $args ),
				'execute_callback'    => fn( $args = null ) => $this->execute( $key, $args ),
			) );
			if ( $ability ) {
				$this->registered[ $name ] = $ability;
			}
		}
	}

	/** Check every call without executing it; the selector itself uses only the coarse capability. */
	private function prepare( string $key, $args ): ?array {
		[ $source, , $fields ] = self::TOOLS[ $key ];
		$source = 'npcink-abilities-toolkit/' . $source;
		if ( 'list-posts' === $key && null === $args ) {
			$args = array();
		}
		if ( ! self::enabled() || ! current_user_can( 'manage_options' ) || ! wp_has_ability( $source ) ) {
			return null;
		}
		if ( ! is_array( $args ) || array_diff_key( $args, array_flip( $fields ) ) ) {
			return null;
		}
		$ability = wp_get_ability( $source );
		$annotations = $ability ? $ability->get_meta_item( 'annotations' ) : null;
		if ( ! $ability || true !== ( $annotations['readonly'] ?? null ) || false !== ( $annotations['destructive'] ?? null ) ) {
			return null;
		}
		$scope = get_current_blog_id() . ':' . get_current_user_id();
		if ( ! $this->projection || $scope !== $this->scope ) {
			$this->scope = $scope;
			// Random request-local handles; no text or body operations are admitted.
			$this->projection = Smart_Ask_Projection::with_public_text( static fn() => false );
		}
		if ( 'list-posts' === $key ) {
			if ( array_key_exists( 'orderby', $args ) && ! in_array( $args['orderby'], array( 'date', 'modified' ), true ) ) {
				return null;
			}
			$args['post_type'] = 'post';
			$args['fields'] = 'title,published,modified';
		} elseif ( 'check-post' === $key ) {
			$args['fields'] = 'excerpt,featured_media,categories';
		}
		$input = $this->projection->prepare( $source, $args );
		if ( null === $input || ( 'check-post' === $key && 'post' !== get_post_type( $input['post_id'] ) ) ) {
			return null;
		}
		if ( 'list-terms' === $key ) {
			$taxonomy = get_taxonomy( $input['taxonomy'] );
			if ( ! $taxonomy || ! $taxonomy->public || empty( $taxonomy->cap->manage_terms ) || ! current_user_can( 'manage_categories' ) || ! current_user_can( $taxonomy->cap->manage_terms ) ) {
				return null;
			}
		}
		$prepared = method_exists( $ability, 'prepare_input' ) ? $ability->prepare_input( $input ) : $input;
		if ( $prepared !== $input || true !== $ability->validate_input( $prepared ) || true !== $ability->check_permissions( $prepared ) ) {
			return null;
		}
		return array( $ability, $prepared, $args, $this->projection );
	}

	private function execute( string $key, $args ) {
		$call = $this->prepare( $key, $args );
		$error = new \WP_Error( 'workspace_read_unavailable', 'Read unavailable.' );
		if ( ! $call ) {
			return $error;
		}
		[ $ability, $input, $filters, $projection ] = $call;
		$raw = $ability->execute( $input );
		if ( ! is_array( $raw ) ) {
			return $error;
		}
		// Source hooks can change visibility or invalidate the turn after permission checks.
		if ( 'check-post' === $key ) {
			$current = $this->prepare( $key, $args );
			if ( ! $current || $current[1] !== $input || $current[3] !== $projection ) {
				return $error;
			}
		}
		$result = $projection->project( $ability->get_name(), $filters, $raw );
		if ( 'list-posts' === $key && isset( $result['items'] ) && count( $result['items'] ) !== count( $raw['items'] ) ) {
			// A source total that includes rejected rows is not a public count.
			unset( $result['total'], $result['truncated'] );
			$result['unavailable_fields'] = array( 'total' );
		}
		foreach ( $result['items'] ?? array() as $index => $row ) {
			$field = 'list-terms' === $key ? 'name' : 'title';
			if ( ! is_string( $row[ $field ] ?? null ) ) {
				return $error;
			}
			$result['items'][ $index ][ $field ] = wp_html_excerpt( sanitize_text_field( $row[ $field ] ), 120, '…' );
			if ( 'list-terms' === $key ) {
				unset( $result['items'][ $index ]['reference'] );
			}
		}
		return $result ?: $error;
	}
}
