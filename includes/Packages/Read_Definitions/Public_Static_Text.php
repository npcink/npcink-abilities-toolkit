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
