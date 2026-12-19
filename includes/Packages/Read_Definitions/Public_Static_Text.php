<?php
/** Shared static text boundaries. No rendering, URL resolution or shortcode callbacks. */
namespace Npcink_Abilities_Toolkit\Packages\Read_Definitions;

defined( 'ABSPATH' ) || exit;

final class Public_Static_Text {
	public const MAX_BYTES = 120000;

	/** Omit only standalone legacy post cards, never a generic opening or closing tag. */
	public static function without_cards( string $source, bool &$partial ): ?string {
		$card = '\[(?:b2|zrz)_insert_post[ \t]+id=(?:[0-9]+|&quot;https?://[^\s<>\[\]"&]+(?:&quot;|%22)|https?://[^\s<>\[\]"&]+)\]';
		// Remove only a complete card block or a standalone card. Never unwrap a fallback.
		$pattern = '~<!--\s*wp:shortcode\s*-->\s*' . $card . '\s*<!--\s*/wp:shortcode\s*-->|' . $card . '~';
		if ( str_contains( $source, '[/b2_insert_post' ) || str_contains( $source, '[/zrz_insert_post' ) ) {
			return null;
		}
		$clean = preg_replace( $pattern, ' ', $source, -1, $count );
		if ( null === $clean || ( $count && '' === trim( $clean ) ) ) {
			return null;
		}
		$partial = $partial || $count > 0;
		return $clean;
	}

	/** Retry only canonical block documents. Never render, resolve references or unwrap a subtree. */
	public static function prose_blocks( string $source ): ?string {
		if ( ! function_exists( 'parse_blocks' ) || ! function_exists( 'serialize_blocks' ) || ! method_exists( '\WP_HTML_Processor', 'get_breadcrumbs' ) || ! str_contains( $source, '<!-- wp:' )
			|| strlen( $source ) > self::MAX_BYTES || substr_count( $source, '<!--' ) > 1000
			|| ! self::literal_brackets( $source )
			|| 0 !== preg_match( '~<(?:script|style|template|iframe|object|embed|noscript)\b|\b(?:hidden|aria-hidden|on[a-z]+|style)\s*=~i', $source ) ) {
			return null;
		}
		$blocks = parse_blocks( $source );
		$keep = array();
		foreach ( $blocks as $block ) {
			$name = $block['blockName'];
			if ( null === $name && '' !== trim( $block['innerHTML'] ) ) {
				return null; // No classic wrapper may span the omitted section.
			}
			if ( ! in_array( $name, array( 'core/image', 'core/gallery', 'core/video', 'core/audio', 'core/embed', 'core/code', 'core/block', 'core/file' ), true ) ) {
				$keep[] = $block;
			}
		}
		if ( count( $keep ) === count( $blocks ) || ! self::separate_blocks( $source ) || serialize_blocks( $blocks ) !== $source ) {
			return null;
		}
		return serialize_blocks( $keep );
	}

	/** The block parser alone cannot tell whether an HTML wrapper spans siblings. */
	private static function separate_blocks( string $source ): bool {
		$html = \WP_HTML_Processor::create_fragment( $source );
		if ( ! $html ) {
			return false;
		}
		$depth = 0;
		$comments = 0;
		while ( $html->next_token() ) {
			if ( '#comment' !== $html->get_token_type() ) {
				continue;
			}
			++$comments;
			$comment = trim( $html->get_modifiable_text() );
			$close = str_starts_with( $comment, '/wp:' );
			if ( $close ) {
				--$depth;
			}
			if ( $depth < 0 || ( 0 === $depth && array( 'HTML', 'BODY', '#comment' ) !== $html->get_breadcrumbs() ) ) {
				return false;
			}
			if ( ! $close && str_starts_with( $comment, 'wp:' ) && ! str_ends_with( $comment, '/' ) ) {
				if ( ++$depth > 20 ) {
					return false;
				}
			}
		}
		return 0 === $depth && $comments === substr_count( $source, '<!--' ) && ! $html->get_last_error();
	}

	/** Permit numeric references and lists only when they cannot invoke a registered tag. */
	public static function literal_brackets( string $text ): bool {
		$registered = false;
		$rest = preg_replace_callback( '/\[([0-9]{1,9}(?:, *[0-9]{1,9})*)\]/', static function ( array $match ) use ( &$registered ): string {
			$registered = $registered || ( function_exists( 'shortcode_exists' ) && shortcode_exists( explode( ' ', $match[1], 2 )[0] ) );
			return '';
		}, $text );
		return ! $registered && null !== $rest && false === strpbrk( $rest, '[]' );
	}
}
