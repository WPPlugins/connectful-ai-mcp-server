<?php
/**
 * Real tags of an HTML string, with their exact bytes.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Uses WordPress's own HTML tokenizer, so text that only looks like a tag (inside a comment, an attribute value, a
 * textarea or a script) is not a tag. Script, style, textarea, title, iframe, xmp, noembed and noframes come back as
 * one token with their contents.
 *
 * Elements that change how a browser reads what they enclose (noscript and template, whose tags do not run where
 * they stand, and svg and math, which switch to foreign content) come back only as a whole element, from opening to
 * matching closing tag. Their inner tags are never returned on their own, and an opening or closing tag without its
 * pair is not returned at all, so a kept tag can never move inert markup into a live place or change how the text
 * after it is parsed.
 */
class HtmlTokens extends \WP_HTML_Tag_Processor {

	/** Elements returned only as a whole. */
	const WHOLE = array( 'NOSCRIPT', 'TEMPLATE', 'SVG', 'MATH' );

	/**
	 * @param string $html HTML.
	 * @return array<int,array{0: int, 1: string}> Start offset and raw bytes of each tag token, in order.
	 */
	public static function tags( $html ) {
		$scanner = new self( (string) $html );
		$tags    = array();
		$open    = null;
		$depth   = 0;
		$start   = 0;
		while ( $scanner->next_token() ) {
			if ( '#tag' !== $scanner->get_token_type() ) {
				continue;
			}
			$name = (string) $scanner->get_tag();
			if ( null !== $open ) {
				if ( $name === $open ) {
					if ( ! $scanner->is_tag_closer() ) {
						$depth += $scanner->has_self_closing_flag() && in_array( $name, array( 'SVG', 'MATH' ), true ) ? 0 : 1;
					} elseif ( 0 === --$depth ) {
						if ( $scanner->set_bookmark( 'here' ) ) {
							$span   = $scanner->bookmarks['here'];
							$tags[] = array( $start, substr( $scanner->html, $start, $span->start + $span->length - $start ) );
						}
						$open = null;
					}
				}
				continue;
			}
			if ( ! $scanner->set_bookmark( 'here' ) ) {
				continue;
			}
			$span = $scanner->bookmarks['here'];
			if ( in_array( $name, self::WHOLE, true ) ) {
				if ( $scanner->is_tag_closer() ) {
					continue;
				}
				if ( $scanner->has_self_closing_flag() && in_array( $name, array( 'SVG', 'MATH' ), true ) ) {
					$tags[] = array( $span->start, substr( $scanner->html, $span->start, $span->length ) );
					continue;
				}
				$open  = $name;
				$depth = 1;
				$start = $span->start;
				continue;
			}
			$tags[] = array( $span->start, substr( $scanner->html, $span->start, $span->length ) );
		}
		return $tags;
	}
}
