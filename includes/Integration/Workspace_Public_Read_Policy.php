<?php
/** Request-local projection of native Workspace results. Never execute or render content. */
namespace Npcink_Abilities_Toolkit\Integration;

use Npcink_Abilities_Toolkit\Packages\Read_Definitions\Smart_Ask_Projection;
use Npcink_Abilities_Toolkit\Packages\Read_Definitions\Public_Static_Text;

defined( 'ABSPATH' ) || exit;

final class Workspace_Public_Read_Policy {
	private const SEARCH = 'ai/search-content';
	private const BODY = 'ai/read-content-bodies';
	private array $seen = array();
	private string $scope = '';

	private const MAX_SEARCH = 20;
	private const MAX_POSTS = 5;

	public function max_posts( string $ability = self::BODY ): int {
		return self::SEARCH === $ability ? self::MAX_SEARCH : self::MAX_POSTS;
	}

	/** Partial updates may still have loaded the previous class definitions. */
	private static function available( string $class, string $method ): bool {
		return is_callable( array( $class, $method ) );
	}

	public static function enabled(): bool {
		return self::available( Workspace_Readonly::class, 'enabled' ) && Workspace_Readonly::enabled()
			&& defined( 'NPCINK_WORKSPACE_PUBLIC_READS' ) && true === NPCINK_WORKSPACE_PUBLIC_READS
			&& current_user_can( 'manage_options' );
	}

	public function reset(): void {
		$this->seen = array();
	}

	private function active(): bool {
		$scope = get_current_blog_id() . ':' . get_current_user_id();
		$enabled = self::enabled();
		if ( ! $enabled || $scope !== $this->scope ) {
			$this->reset();
			$this->scope = $scope;
		}
		return $enabled;
	}

	public function allows( string $ability, array $args ): bool {
		if ( ! $this->active() ) {
			return false;
		}
		if ( self::SEARCH === $ability ) {
			$args += array( 'status' => array( 'publish' ), 'per_page' => self::MAX_POSTS, 'page' => 1, 'orderby' => 'date' );
			return ! array_diff_key( $args, array_flip( array( 'post_type', 'status', 'per_page', 'page', 'orderby', 'search' ) ) )
				&& in_array( $args['post_type'] ?? null, array( array( 'post' ), array( 'page' ), array( 'post', 'page' ), array( 'page', 'post' ) ), true )
				&& array( 'publish' ) === $args['status']
				&& is_int( $args['per_page'] ) && $args['per_page'] >= 1 && $args['per_page'] <= self::MAX_SEARCH
				&& is_int( $args['page'] ) && $args['page'] >= 1 && $args['page'] <= 100
				&& in_array( $args['orderby'], array( 'date', 'relevance' ), true )
				&& ( ! array_key_exists( 'search', $args ) || ( is_string( $args['search'] ) && strlen( $args['search'] ) <= 512 && '' !== trim( $args['search'] ) ) );
		}
		// Core JS applies the schema default before dispatch. Never accept raw markup or coerce values.
		if ( self::BODY === $ability && false === ( $args['raw'] ?? null ) ) {
			unset( $args['raw'] );
		}
		$ids = $args['ids'] ?? null;
		if ( self::BODY !== $ability || array( 'ids' ) !== array_keys( $args ) || ! is_array( $ids ) || ! $ids || count( $ids ) > self::MAX_POSTS || array_values( $ids ) !== $ids ) {
			return false;
		}
		foreach ( $ids as $id ) {
			if ( ! is_int( $id ) || ! isset( $this->seen[ $id ] ) || ! self::public_post( $id ) ) {
				return false;
			}
		}
		return count( $ids ) === count( array_unique( $ids ) );
	}

	private static function public_post( int $id ): ?\WP_Post {
		$post = $id > 0 ? get_post( $id ) : null;
		return $post && $post->ID === $id && in_array( $post->post_type, array( 'post', 'page' ), true )
			&& 'publish' === $post->post_status && '' === $post->post_password && is_post_publicly_viewable( $post )
			&& current_user_can( 'read_post', $id ) && current_user_can( 'edit_post', $id ) ? $post : null;
	}

	public function project( string $ability, array $data ): ?array {
		$search = self::SEARCH === $ability;
		$key = $search ? 'results' : 'posts';
		if ( ! $this->active() || ( ! $search && self::BODY !== $ability ) || ! is_array( $data[ $key ] ?? null ) ) {
			return null;
		}
		$rows = array();
		foreach ( $data[ $key ] as $row ) {
			$id = is_array( $row ) ? ( $row['id'] ?? null ) : null;
			if ( ! is_int( $id ) || isset( $rows[ $id ] ) || ( ! $search && ! isset( $this->seen[ $id ] ) ) ) {
				continue;
			}
			$post = self::public_post( $id );
			if ( ! $post ) {
				continue;
			}
			$item = array( 'id' => $id, 'title' => wp_strip_all_tags( $post->post_title ) );
			if ( $search ) {
				$item['link'] = (string) get_permalink( $post );
				$this->seen[ $id ] = true;
			} else {
				$partial = false;
				if ( 'local' === wp_get_environment_type() ) {
					// Preserve the offline static-block probe only. Never fall back to it on development.
					$text = self::static_text( $post->post_content, $partial );
				} else {
					if ( ! self::available( Smart_Ask_Projection::class, 'public_article_text' ) ) {
						return null;
					}
					$text = Smart_Ask_Projection::public_article_text( $id );
					if ( null === $text || '' === $text || strlen( $text ) > Public_Static_Text::MAX_BYTES || ! $this->active() || ! isset( $this->seen[ $id ] ) || ! self::public_post( $id ) ) {
						return null;
					}
				}
				if ( null === $text ) {
					continue;
				}
				$item['content'] = $text;
				$item['truncated'] = $partial;
			}
			$rows[ $id ] = $item;
			if ( count( $rows ) >= $this->max_posts( $ability ) ) {
				break;
			}
		}
		// A later anonymous fetch can outlive an earlier object's visibility or turn binding.
		if ( ! $search && count( $rows ) > 1 && ! $this->allows( self::BODY, array( 'ids' => array_keys( $rows ) ) ) ) {
			return null;
		}
		return array( $key => array_values( $rows ) );
	}

	private static function static_text( string $source, bool &$partial ): ?string {
		if ( strlen( $source ) > Public_Static_Text::MAX_BYTES || ! function_exists( 'parse_blocks' ) ) {
			return null;
		}
		// Join public pages without rendering. The connector budgets the whole request.
		$source = str_replace( '<!--nextpage-->', ' ', $source );
		// Do not flatten executable, hidden, or conditional markup into visible prose.
		if ( preg_match( '~<(?:script|style|template|iframe|object|embed|noscript)\b|\b(?:hidden|aria-hidden|on[a-z]+|style)\s*=|<!\[if|<\?(?:php|=)?|<!--(?!\s*/?wp:)~i', $source ) ) {
			return null;
		}
		$source = Public_Static_Text::without_cards( $source, $partial );
		if ( null === $source || ! Public_Static_Text::literal_brackets( $source ) ) {
			return null;
		}
		$html = self::static_blocks( parse_blocks( $source ), $partial );
		// Keep anchor text only. Reject arbitrary attributes and malformed tags below.
		$html = preg_replace( '~<a(?:\s+(?:href|rel|target|title|data-type|data-id)\s*=\s*(?:"[^"<>]*"|\'[^\'<>]*\'))*\s*>|</a\s*>~i', '', $html );
		if ( null === $html ) {
			return null;
		}
		// Accept only plain formatting, without arbitrary visibility, styling or event attributes.
		$text = preg_replace( '~</?(?:p|strong|b|em|i|u|s|code|pre|blockquote|h[1-6]|ol|ul|li|br|hr|div)(?: class="wp-block-(?:heading|list|quote|group|columns?|preformatted)")?\s*/?>~i', ' ', $html );
		if ( null === $text || str_contains( $text, '<' ) ) {
			return null;
		}
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( str_contains( $text, '<' ) || ! Public_Static_Text::literal_brackets( $text ) ) {
			return null;
		}
		$text = preg_replace( '/\s+/u', ' ', $text );
		return is_string( $text ) && ( ! $partial || '' !== trim( $text ) ) ? trim( $text ) : null;
	}

	/** Drop entire dynamic/unknown subtrees, including fallback HTML and bound placeholders. */
	private static function static_blocks( array $blocks, bool &$partial, int $depth = 0 ): string {
		$html = '';
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) || ! is_array( $block['innerContent'] ?? null ) || ! is_array( $block['innerBlocks'] ?? array() ) ) {
				$partial = true;
				continue;
			}
			$name = $block['blockName'] ?? null;
			$attrs = $block['attrs'] ?? array();
			if ( 'core/heading' === $name && in_array( $attrs['level'] ?? null, array( 1, 2, 3, 4, 5, 6 ), true ) ) {
				unset( $attrs['level'] );
			}
			if ( $depth > 20 || ! empty( $attrs ) || ! in_array( $name, array( null, 'core/paragraph', 'core/heading', 'core/list', 'core/list-item', 'core/quote', 'core/group', 'core/columns', 'core/column', 'core/preformatted' ), true ) ) {
				$partial = true;
				continue;
			}
			// These two core callbacks only add a CSS class. Read stored text; never invoke them.
			$type = $name ? \WP_Block_Type_Registry::get_instance()->get_registered( $name ) : null;
			$formatters = array( 'core/heading' => 'block_core_heading_render', 'core/list' => 'block_core_list_render' );
			if ( $type?->is_dynamic() && ( ! isset( $formatters[ $name ] ) || $type->render_callback !== $formatters[ $name ] ) ) {
				$partial = true;
				continue;
			}
			$index = 0;
			foreach ( $block['innerContent'] as $part ) {
				if ( is_string( $part ) ) {
					$html .= ' ' . $part;
				} elseif ( null === $part && isset( $block['innerBlocks'][ $index ] ) ) {
					$html .= ' ' . self::static_blocks( array( $block['innerBlocks'][ $index++ ] ), $partial, $depth + 1 );
				}
			}
		}
		return $html;
	}
}
