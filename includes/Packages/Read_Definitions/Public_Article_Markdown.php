<?php
/**
 * Anonymous public article projection for bounded reading.
 *
 * @package NpcinkAbilitiesToolkit
 */

namespace Npcink_Abilities_Toolkit\Packages\Read_Definitions;

defined( 'ABSPATH' ) || exit;

trait Public_Article_Markdown {
	private static function markdown_converter(): ?callable {
		$converter = 'WordPress\AI\Experiments\Markdown_Feeds\Markdown_Converter';
		if ( ! function_exists( 'mb_strcut' ) || ! class_exists( 'IntlBreakIterator' ) || ! class_exists( $converter ) ) {
			return null;
		}
		$convert = array( new $converter(), 'convert' );
		return is_callable( $convert ) ? $convert : null;
	}

	public static function supports_article_markdown(): bool {
		return null !== self::markdown_converter();
	}

	/** @phpstan-impure Anonymous fetch and conversion may run hooks that change access. */
	private static function may_read_article( int $id ): bool {
		return self::visible( $id ) && current_user_can( 'manage_options' );
	}

	/** Public rendered HTML only. Keep version evidence local, never send destinations. */
	public static function public_article_markdown( int $id, int $offset, ?string $version ): ?array {
		$converter = self::markdown_converter();
		if ( null === $converter || ! self::may_read_article( $id ) ) {
			return null;
		}
		$html = ( new self() )->public_html( $id );
		if ( null === $html || ! mb_check_encoding( $html, 'UTF-8' ) ) { return null; }
		// Rebuild only the supported tags, not arbitrary attributes, embeds or raw HTML.
		$parser = \WP_HTML_Processor::create_fragment( $html );
		if ( ! $parser ) { return null; }
		$safe = '';
		$links = $images = 0;
		$hidden = null;
		while ( $parser->next_token() ) {
			$tag = $parser->get_token_name();
			$depth = $parser->get_current_depth();
			if ( null !== $hidden ) {
				if ( $depth > $hidden || ( $depth === $hidden && $parser->is_tag_closer() ) ) { continue; }
				$hidden = null;
				if ( $parser->is_tag_closer() ) { continue; }
			}
			if ( '#tag' === $parser->get_token_type() && ! $parser->is_tag_closer()
				&& ( null !== $parser->get_attribute( 'hidden' ) || in_array( $tag, array( 'SCRIPT', 'STYLE', 'TEMPLATE', 'NOSCRIPT', 'IFRAME' ), true ) ) ) {
				$hidden = $depth;
				continue;
			}
			if ( '#text' === $tag ) {
				$safe .= htmlspecialchars( $parser->get_modifiable_text(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
			} elseif ( 'A' === $tag ) {
				$href = $parser->get_attribute( 'href' );
				if ( ! $parser->is_tag_closer() && is_string( $href ) && '' !== trim( $href ) ) {
					$safe .= '〔链接' . ++$links . '〕';
				}
			} elseif ( 'IMG' === $tag ) {
				$safe .= '〔图片' . ++$images . '〕';
			} elseif ( in_array( $tag, array( 'TABLE', 'THEAD', 'TBODY', 'TFOOT', 'TR', 'TH', 'TD', 'P', 'BR', 'DIV', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'PRE', 'CODE', 'UL', 'OL', 'LI', 'BLOCKQUOTE', 'EM', 'STRONG' ), true ) ) {
				$safe .= ( $parser->is_tag_closer() ? '</' : '<' ) . $tag . '>';
			}
		}
		if ( $parser->get_last_error() || $parser->paused_at_incomplete_token() ) { return null; }
		// Omitted inline tags can join URL fragments. Redact before wrapping and after rendering, never per page.
		$address = '~https?://[^\s<>"\'，。；、！？「」『』]*~iu';
		$safe = preg_replace( $address, '〔网址已省略〕', $safe );
		if ( null === $safe ) { return null; }
		$body = preg_replace( $address, '〔网址已省略〕', $converter( $safe ) );
		if ( null === $body ) { return null; }
		$digest = hash( 'sha256', $html . "\0" . $body );
		if ( '' === $body || $offset < 0 || $offset >= strlen( $body ) || ( 0 === $offset ? null !== $version : $digest !== $version )
			|| ! mb_check_encoding( substr( $body, $offset ), 'UTF-8' ) || ! self::may_read_article( $id ) ) {
			return null;
		}
		$remaining = substr( $body, $offset );
		return self::limit_body(
			array(
				'body' => $remaining, 'body_offset' => $offset, 'body_bytes' => strlen( $body ),
				'version' => $digest, 'links' => $links, 'images' => $images,
			),
			strlen( mb_substr( $remaining, 0, 2000, 'UTF-8' ) )
		);
	}
}
