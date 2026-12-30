<?php
/** Local Workspace projections. No REST, MCP or persistent reference catalog. */
namespace Npcink_Abilities_Toolkit\Integration;

use Npcink_Abilities_Toolkit\Packages\Read_Definitions\Smart_Ask_Projection;

defined( 'ABSPATH' ) || exit;

final class Workspace_Readonly {
	private const IDENTIFIERS = 'npcink-workspace/public-identifiers';
	private array $choices = array();
	private array $identifier_receipts = array();
	private ?object $selection = null;

	/** @phpstan-impure Source callbacks may switch the current site or user. */
	private function selected_here(): bool {
		return $this->selection && $this->selection->site === get_current_blog_id() && $this->selection->user === get_current_user_id();
	}

	public function __construct( private ?\Closure $owns = null ) {}

	private function identifier_source( string $source, bool $reading ): ?object {
		if ( ! $this->owns || ! self::enabled() || 'development' !== wp_get_environment_type() || ! current_user_can( 'manage_options' )
			|| true !== apply_filters( 'npcink_workspace_identifiers_allowed', false, $reading ) || ! wp_has_ability( $source ) ) {
			return null;
		}
		$ability = wp_get_ability( $source );
		if ( ! $ability || ! ( $this->owns )( $source, $ability ) ) {
			return null;
		}
		$annotations = $ability->get_meta_item( 'annotations' );
		return true === ( $annotations['readonly'] ?? null ) && false === ( $annotations['destructive'] ?? null ) ? $ability : null;
	}

	/** Only finite single-axis choices from the reviewed family. Never parse an ability name from model input. */
	private function register_identifiers(): void {
		if ( ! $this->owns || wp_has_ability( self::IDENTIFIERS ) ) {
			return;
		}
		$choices = array();
		$hints = array();
		foreach ( Smart_Ask_Projection::public_identifier_sources() as $source ) {
			if ( ! $this->identifier_source( $source, false ) ) {
				continue;
			}
			$policy = Smart_Ask_Projection::policy( $source );
			$fields = $policy['parameters']['properties'] ?? array();
			if ( 1 !== count( $fields ) ) {
				continue;
			}
			$key = array_key_first( $fields );
			$rule = $fields[ $key ];
			$values = 'boolean' === $rule['type'] ? array( true, false ) : ( $rule['enum'] ?? array() );
			$slug = substr( $source, strlen( 'npcink-abilities-toolkit/' ) );
			foreach ( $values as $value ) {
				$choice = $slug . ':' . $key . '=' . ( is_bool( $value ) ? ( $value ? 'true' : 'false' ) : $value );
				$choices[ $choice ] = array( $source, array( $key => $value ) );
			}
			$hints[] = $slug . ': ' . $policy['description'];
		}
		if ( ! $choices || count( $choices ) > 20 ) {
			return;
		}
		$this->choices = $choices;
		$tool = wp_register_ability( self::IDENTIFIERS, array(
			'label' => 'public-identifiers',
			'description' => 'List public identifiers. Check truncated before claiming full coverage. ' . implode( ' ', $hints ),
			'category' => 'npcink-abilities-toolkit-data',
			'input_schema' => array(
				'type' => 'object', 'additionalProperties' => false, 'required' => array( 'selection' ),
				'properties' => array( 'selection' => array( 'type' => 'string', 'enum' => array_keys( $choices ) ) ),
			),
			'output_schema' => array( 'type' => 'object' ),
			'meta' => array( 'show_in_rest' => false, 'annotations' => array( 'readonly' => true, 'destructive' => false, 'open_world' => false, 'idempotent' => true ) ),
			'permission_callback' => fn( $args = null ) => null !== $this->identifier_call( $args ),
			'execute_callback' => fn( $args = null ) => $this->read_identifiers( $args ),
		) );
		if ( $tool ) {
			$this->registered[ self::IDENTIFIERS ] = $tool;
		}
	}

	private static function accepts_input( object $ability, array $input ): bool {
		$prepared = method_exists( $ability, 'prepare_input' ) ? $ability->prepare_input( $input ) : $input;
		return $prepared === $input && true === $ability->validate_input( $input ) && true === $ability->check_permissions( $input );
	}

	private function identifier_call( $args ): ?array {
		$selection = $this->selection;
		if ( ! $this->selected_here() || ! is_array( $args ) || array( 'selection' ) !== array_keys( $args ) || ! is_string( $args['selection'] )
			|| ! isset( $this->choices[ $args['selection'] ] ) || ! $this->identifier_tool() ) {
			return null;
		}
		[ $source, $filters ] = $this->choices[ $args['selection'] ];
		$ability = $this->identifier_source( $source, true );
		$input = Smart_Ask_Projection::for_workspace( false )->prepare( $source, $filters );
		if ( ! $ability || null === $input || ! self::accepts_input( $ability, $input ) ) {
			return null;
		}
		return $selection === $this->selection && $this->selected_here() ? array( $ability, $input, $selection ) : null;
	}

	private function identifier_tool(): ?object {
		$tool = $this->registered[ self::IDENTIFIERS ] ?? null;
		return $tool && wp_has_ability( self::IDENTIFIERS ) && wp_get_ability( self::IDENTIFIERS ) === $tool ? $tool : null;
	}

	private function read_identifiers( $args ) {
		$error = new \WP_Error( 'workspace_read_unavailable', 'Read unavailable.' );
		$call = $this->identifier_call( $args );
		if ( ! $call ) {
			return $error;
		}
		[ $ability, $input ] = $call;
		$raw = $ability->execute( $input );
		if ( ! is_array( $raw ) || true !== rest_validate_value_from_schema( $raw, $ability->get_output_schema(), 'result' ) || $call !== $this->identifier_call( $args ) ) {
			return $error;
		}
		[ $source, $filters ] = $this->choices[ $args['selection'] ];
		$data = Smart_Ask_Projection::for_workspace( false )->project( $source, $filters, $raw );
		if ( ! $data ) {
			return $error;
		}
		$this->identifier_receipts[ self::receipt( self::IDENTIFIERS, $args, $data ) ] = $call;
		return $data;
	}

	private const TOOLS = array(
		'list-posts' => array( 'list-posts', 'List public password-free posts. Search titles only; dates filter publication, inclusive. Default newest five. References are for check-post only in this turn. For body reads use a returned ID, never the reference. If no ID, use search-content in this turn when available.', array( 'search', 'page', 'per_page', 'order', 'orderby', 'date_after', 'date_before' ) ),
		'check-post' => array( 'get-article-publish-preflight-context', 'Check whether a manual excerpt, featured image and categories are assigned. Search snippets may be auto-generated and do not prove a manual excerpt exists. Requires a fresh list-posts reference from this user turn, never an earlier turn or numeric ID.', array( 'reference' ) ),
		'list-terms' => array( 'list-taxonomy-terms', null, array( 'taxonomy', 'search', 'page', 'per_page' ) ),
	);
	private const RELATIONS = array( 'membership', 'term', 'group_by' );
	private const MEMBERSHIP = array( 'categories', 'tags', 'categories,tags' );
	private array $receipts = array();

	/** @phpstan-impure Recheck host consent after callbacks, including revocation. */
	private static function relations( bool $reading = true ): bool {
		return self::enabled() && 'development' === wp_get_environment_type() && current_user_can( 'manage_options' )
			&& true === apply_filters( 'npcink_workspace_post_relations_allowed', false, $reading );
	}

	private static function receipt_scopes( string $key, array $args, bool $relations ): array {
		$related = $relations && ( 'list-terms' === $key || array_intersect( self::RELATIONS, array_keys( $args ) ) );
		$listed = 'list-posts' === $key && 'development' === wp_get_environment_type()
			&& defined( 'NPCINK_WORKSPACE_PUBLIC_READS' ) && true === NPCINK_WORKSPACE_PUBLIC_READS;
		return array( $related, $listed );
	}

	private ?Smart_Ask_Projection $projection = null;
	private string $scope = '';
	private ?Workspace_Public_Read_Policy $public_policy = null;

	public static function enabled(): bool {
		return defined( 'NPCINK_WORKSPACE_READONLY_PILOT' ) && true === NPCINK_WORKSPACE_READONLY_PILOT && in_array( wp_get_environment_type(), array( 'local', 'development' ), true );
	}

	private bool $batch_checks = false;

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
		add_filter( 'npcink_workspace_checks_verified', function ( $unused, $args, $data ) {
			return isset( $args['references'] ) && null !== $this->verified_ids( 'check-post', $args, $data );
		}, 10, 3 );
		// Bind outbound relationships to this selector, user, site, arguments and exact projection.
		add_filter( 'npcink_workspace_post_relations_verified', function ( $unused, $ability, $args, $data ) {
			$key = substr( $ability, strlen( 'npcink-workspace/' ) );
			return self::relations() && null !== $this->verified_ids( $key, $args, $data ) && self::relations();
		}, 10, 4 );
		// Only a real, still-authorized list can seed the separate public reading policy.
		add_filter( 'npcink_workspace_listed_post_ids', function ( $unused, $args, $data ) {
			if ( 'development' !== wp_get_environment_type() || isset( $args['group_by'] ) || ! Workspace_Public_Read_Policy::enabled() ) {
				return null;
			}
			return $this->verified_ids( 'list-posts', $args, $data );
		}, 10, 3 );
		add_filter( 'npcink_workspace_identifier_tool', function () {
			if ( ! $this->selected_here() || ! self::enabled() || 'development' !== wp_get_environment_type() || ! current_user_can( 'manage_options' )
				|| true !== apply_filters( 'npcink_workspace_identifiers_allowed', false, true ) ) {
				return null;
			}
			return $this->identifier_tool();
		} );
		add_filter( 'npcink_workspace_identifiers_verified', function ( $unused, $args, $data ) {
			$receipt = $this->identifier_receipts[ self::receipt( self::IDENTIFIERS, $args, $data ) ] ?? null;
			return null !== $receipt && $receipt === $this->identifier_call( $args );
		}, 10, 3 );
		// Install before lazy registry initialization, even on the first selector call.
		add_filter( 'wpai_workspace_tool_candidates', function ( $candidates ) {
			$this->public_policy?->reset();
			$this->selection = null;
			$this->identifier_receipts = array();
			$this->projection = null;
			$this->receipts = array();
			if ( function_exists( 'wp_has_ability' ) && is_array( $candidates ) && self::enabled() && current_user_can( 'manage_options' ) ) {
				foreach ( self::TOOLS as $key => $_tool ) {
					$name = 'npcink-workspace/' . $key;
					if ( wp_has_ability( $name ) && isset( $this->registered[ $name ] ) && wp_get_ability( $name ) === $this->registered[ $name ] ) {
						$candidates[ $name ] = 'manage_options';
					}
				}
				if ( 'development' === wp_get_environment_type() && $this->identifier_tool() && true === apply_filters( 'npcink_workspace_identifiers_allowed', false, false ) ) {
					$this->selection = (object) array( 'site' => get_current_blog_id(), 'user' => get_current_user_id() );
					$candidates[ self::IDENTIFIERS ] = 'manage_options';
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
		$this->register_identifiers();
		$relations = self::relations( false );
		foreach ( self::TOOLS as $key => [ $source, $description, $fields ] ) {
			$name   = 'npcink-workspace/' . $key;
			$source = 'npcink-abilities-toolkit/' . $source;
			if ( wp_has_ability( $name ) || ! wp_has_ability( $source ) ) {
				continue;
			}
			$policy = Smart_Ask_Projection::policy( $source );
			if ( $relations && 'list-posts' === $key ) {
				$fields = array_merge( $fields, self::RELATIONS );
				$policy['parameters']['properties']['membership'] = array( 'type' => 'string', 'enum' => self::MEMBERSHIP );
				$policy['parameters']['properties']['group_by']['enum'] = array( 'category' );
				$policy['parameters']['properties']['term']['description'] = 'Current list-terms reference. Category filters include descendants.';
				$description .= ' Request membership for direct names. Missing is unknown. For overlapping direct category counts use group_by=category without membership, paging or sorting. Up to 500 posts and 30 groups; truncated means partial.';
			} elseif ( $relations && 'list-terms' === $key ) {
				$description = $policy['description'] . ' Pass a current reference as term to list-posts for dated results.';
			}
			if ( 'check-post' === $key && $this->owns && true === apply_filters( 'npcink_workspace_batch_checks', false, false ) ) {
				$policy['description'] = $description;
				$policy = Smart_Ask_Projection::batch_policy( wp_get_ability( $source ), $policy, $this->owns );
				$this->batch_checks = isset( $policy['parameters']['properties']['references'] );
				if ( $this->batch_checks ) {
					$fields[] = 'references';
					$fields[] = 'fields';
					$policy['parameters']['properties']['fields']['description'] = 'Batch only: excerpt,featured_media,categories (CSV)';
					$description = $policy['description'];
				}
			}
			$schema = $policy['parameters'];
			$schema['properties'] = array_intersect_key( $schema['properties'], array_flip( $fields ) );
			if ( 'list-posts' === $key ) {
				$schema['properties']['orderby']['enum'] = array( 'date', 'modified' );
				// Core resolves an empty function call as null before schema validation.
				$schema['default'] = array();
				unset( $schema['required'] );
			}
			$ability = wp_register_ability( $name, array(
				'label'               => $key,
				'description'         => $description ?? $policy['description'],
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
		$relations = self::relations();
		if ( $relations && 'list-posts' === $key ) {
			$fields = array_merge( $fields, self::RELATIONS );
		}
		$batch = $this->batch_checks && 'check-post' === $key && isset( $args['references'] );
		if ( $batch ) {
			$fields = array( 'references', 'fields' );
		}
		if ( ! is_array( $args ) || array_diff_key( $args, array_flip( $fields ) ) ) {
			return null;
		}
		$ability = wp_get_ability( $source );
		// prepare() runs before reading, after source callbacks and on receipt verification.
		if ( ! $ability ) {
			return null;
		}
		[ $related, $listed ] = self::receipt_scopes( $key, $args, $relations );
		if ( ( $related || $listed ) && ( ! $this->owns || ! ( $this->owns )( $source, $ability ) ) ) {
			return null;
		}
		$annotations = $ability->get_meta_item( 'annotations' );
		if ( true !== ( $annotations['readonly'] ?? null ) || false !== ( $annotations['destructive'] ?? null ) ) {
			return null;
		}
		$scope = get_current_blog_id() . ':' . get_current_user_id() . ':' . (int) $relations;
		if ( ! $this->projection || $scope !== $this->scope ) {
			$this->scope = $scope;
			$this->receipts = array();
			// Random request-local handles; no text or body operations are admitted.
			$this->projection = Smart_Ask_Projection::for_workspace( $relations );
		}
		if ( 'list-posts' === $key ) {
			if ( array_key_exists( 'orderby', $args ) && ! in_array( $args['orderby'], array( 'date', 'modified' ), true ) ) {
				return null;
			}
			$args['post_type'] = 'post';
			if ( array_key_exists( 'group_by', $args ) ) {
				if ( 'category' !== $args['group_by'] || array_key_exists( 'membership', $args ) ) {
					return null;
				}
			} else {
				$args['fields'] = 'title,published,modified';
				if ( array_key_exists( 'membership', $args ) ) {
					if ( ! in_array( $args['membership'], self::MEMBERSHIP, true ) ) {
						return null;
					}
					$args['fields'] .= ',' . $args['membership'];
					unset( $args['membership'] );
				}
			}
		} elseif ( 'check-post' === $key ) {
			if ( $batch ) {
				if ( true !== apply_filters( 'npcink_workspace_batch_checks', false, true ) ) {
					return null;
				}
				$call = $this->projection->prepare_batch( $ability, $args, $this->owns );
				return $call ? array( $call['bulk'], $call['input'], $args, $this->projection, false, false, $call ) : null;
			}
			$args['fields'] = 'excerpt,featured_media,categories';
		}
		$issue = '';
		$window = false;
		$input = $this->projection->prepare( $source, $args, $issue, $window );
		if ( null === $input || ( 'check-post' === $key && 'post' !== get_post_type( $input['post_id'] ) ) ) {
			return null;
		}
		$taxonomies = isset( $input['taxonomy'] ) ? array( $input['taxonomy'] ) : array();
		if ( 'list-posts' === $key ) {
			if ( $window || str_contains( $args['fields'] ?? '', 'categories' ) ) { $taxonomies[] = 'category'; }
			if ( str_contains( $args['fields'] ?? '', 'tags' ) ) { $taxonomies[] = 'post_tag'; }
		}
		foreach ( array_unique( $taxonomies ) as $name ) {
			$taxonomy = get_taxonomy( $name );
			if ( ! $taxonomy || ! $taxonomy->public || empty( $taxonomy->cap->manage_terms ) || ! current_user_can( 'manage_categories' ) || ! current_user_can( $taxonomy->cap->manage_terms ) ) {
				return null;
			}
		}
		if ( ! self::accepts_input( $ability, $input ) ) {
			return null;
		}
		return array( $ability, $input, $args, $this->projection, $window, $relations );
	}

	private function verified_ids( string $key, array $args, array $data ): ?array {
		$receipt = $this->receipts[ self::receipt( $key, $args, $data ) ] ?? null;
		if ( ! $receipt ) {
			return null;
		}
		$current = $this->prepare( $key, $args );
		return $current && $current[3] === $receipt[0] && $current[0] === $receipt[1]
			&& $current[1] === $receipt[2] && ( $current[6] ?? null ) === ( $receipt[4] ?? null ) && Smart_Ask_Projection::visible_posts( $receipt[3] )
			&& $this->projection === $receipt[0] ? $receipt[3] : null;
	}

	private static function receipt( string $key, array $args, array $data ): string {
		ksort( $args );
		return hash( 'sha256', json_encode( array( $key, $args, $data ), JSON_THROW_ON_ERROR ) );
	}

	private function execute( string $key, $args ) {
		$call = $this->prepare( $key, $args );
		$error = new \WP_Error( 'workspace_read_unavailable', 'Read unavailable.' );
		if ( ! $call ) {
			return $error;
		}
		[ $ability, $input, $filters, $projection, $window, $relations ] = $call;
		$raw = $window ? $projection->read_post_window( $input ) : $ability->execute( $input );
		if ( ! is_array( $raw ) ) {
			return $error;
		}
		// Source hooks can change visibility or invalidate the turn after permission checks.
		$current = $this->prepare( $key, $args );
		if ( ! $current || $current[0] !== $ability || $current[1] !== $input || $current[3] !== $projection ) {
			return $error;
		}
		if ( isset( $call[6] ) ) {
			$result = $current[6] === $call[6] ? Smart_Ask_Projection::project_batch( $call[6], $raw ) : null;
			if ( ! $result ) {
				return $error;
			}
			$this->receipts[ self::receipt( $key, $args, $result ) ] = array( $projection, $ability, $input, $input['post_ids'], $call[6] );
			return $result;
		}
		$result = $projection->project( $ability->get_name(), $filters, $raw );
		if ( 'list-posts' === $key && isset( $result['items'] ) && count( $result['items'] ) !== count( $raw['items'] ) ) {
			// A source total that includes rejected rows is not a public count.
			unset( $result['total'], $result['truncated'] );
			$result['unavailable_fields'][] = 'total';
		}
		foreach ( $result['items'] ?? array() as $index => $row ) {
			$field = 'list-terms' === $key ? 'name' : 'title';
			if ( ! is_string( $row[ $field ] ?? null ) ) {
				return $error;
			}
			$result['items'][ $index ][ $field ] = wp_html_excerpt( sanitize_text_field( $row[ $field ] ), 120, '…' );
			if ( 'list-terms' === $key && ! $relations ) {
				unset( $result['items'][ $index ]['reference'] );
			}
		}
		[ $related, $listed ] = self::receipt_scopes( $key, $args ?? array(), $relations );
		if ( $result && ( $related || ( $listed && ! empty( $result['items'] ) ) ) ) {
			$ids = 'list-posts' === $key ? array_column( $raw['items'], 'id' ) : array();
			if ( $window && ( $result['included'] !== min( 500, $raw['total'] ) || count( $ids ) !== $result['included'] ) ) {
				return $error;
			}
			if ( ! $window && $ids ) {
				$ids = $projection->listed_posts( $result['items'] );
			}
			if ( ( $related && ! self::relations() ) || ! Smart_Ask_Projection::visible_posts( $ids ) ) {
				return $error;
			}
			$this->receipts[ self::receipt( $key, $args ?? array(), $result ) ] = array( $projection, $ability, $input, $ids );
		}
		return $result ?: $error;
	}
}
