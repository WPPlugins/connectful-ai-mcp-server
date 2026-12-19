<?php
/**
 * Carries text changed in a SeedProd layout over to the HTML SeedProd rendered from it.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Data;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SeedProd keeps its layout JSON in post_content_filtered and the HTML its editor rendered in the browser in
 * post_content; the front end shows post_content. Only the editor can render the layout again, so a changed
 * string leaf (old -> new) is replaced in post_content where the old text stands on its own: a whole text node
 * piece, a whole quoted attribute value, or a markup fragment. Anything else is reported as not mirrored.
 * Verified against the SeedProd Lite source (app/lpage.php seedprod_lite_save_lpage).
 */
class SeedProdMirror {

	const NOTICE = 'Open the page in SeedProd and save it once so the change shows everywhere.';

	/** Shorter plain strings are replaced only when they are a whole text node. */
	const MIN_SUBSTRING = 4;

	/** Attributes that hold a link: the new value goes through esc_url, and one esc_url empties is not written. */
	const URL_ATTRIBUTES = array( 'href', 'src', 'action', 'formaction', 'poster', 'cite', 'data', 'background', 'xlink:href', 'srcset' );

	/** @var array<string,string> Old string => new string. */
	private $pairs = array();

	/** @var array<string,bool> Strings of leaves that did not change. */
	private $kept = array();

	/** @var bool Some difference cannot be carried over. */
	private $missed = false;

	/**
	 * @param mixed  $old  Stored tree.
	 * @param mixed  $new  New tree.
	 * @param string $html post_content.
	 * @return array{html: string, complete: bool} The new post_content and whether every change was carried over.
	 */
	public static function mirror( $old, $new, $html ) {
		$self = new self();
		$self->diff( $old, $new );
		$html = (string) $html;
		$keys = array_keys( $self->pairs );
		usort(
			$keys,
			static function ( $a, $b ) {
				return strlen( (string) $b ) - strlen( (string) $a );
			}
		);
		foreach ( $keys as $from ) {
			$from = (string) $from;
			$to   = $self->pairs[ $from ];
			if ( '' === trim( $from ) || isset( $self->kept[ $from ] ) ) {
				// The same text also stands in a leaf that did not change: replacing it would change that one too.
				$self->missed = true;
				continue;
			}
			$done = 0;
			$html = self::replace( $html, $from, $to, $done );
			if ( 0 === $done ) {
				$self->missed = true;
			}
		}
		return array(
			'html'     => $html,
			'complete' => ! $self->missed,
		);
	}

	/**
	 * Pairs leaves by path.
	 *
	 * @param mixed $old Old node.
	 * @param mixed $new New node.
	 */
	private function diff( $old, $new ) {
		if ( is_array( $old ) && is_array( $new ) ) {
			foreach ( $new as $key => $item ) {
				if ( array_key_exists( $key, $old ) ) {
					$this->diff( $old[ $key ], $item );
				} else {
					$this->missed = true;
				}
			}
			if ( array_diff_key( $old, $new ) ) {
				$this->missed = true;
			}
			return;
		}
		if ( $old === $new ) {
			if ( is_string( $new ) ) {
				$this->kept[ $new ] = true;
			}
			return;
		}
		if ( ! is_string( $old ) || ! is_string( $new ) ) {
			$this->missed = true;
			return;
		}
		if ( isset( $this->pairs[ $old ] ) && $this->pairs[ $old ] !== $new ) {
			// One old text became two different texts: which occurrence is which is unknown.
			$this->missed = true;
			$this->kept[ $old ] = true;
			return;
		}
		$this->pairs[ $old ] = $new;
	}

	/**
	 * @param string $html HTML.
	 * @param string $from Old text.
	 * @param string $to   New text.
	 * @param int    $done Replacements made.
	 * @return string
	 */
	private static function replace( $html, $from, $to, &$done ) {
		if ( false !== strpos( $from, '<' ) ) {
			// A markup fragment (a text block's HTML) is specific enough to replace wherever it stands.
			$count = 0;
			$html  = str_replace( $from, $to, $html, $count );
			$done += $count;
			return $html;
		}
		$forms = array(
			array( $from, $to ),
			array( htmlspecialchars( $from, ENT_NOQUOTES, 'UTF-8', false ), htmlspecialchars( $to, ENT_NOQUOTES, 'UTF-8', false ) ),
			array( esc_html( $from ), esc_html( $to ) ),
		);
		$attrs = array_unique( array( $from, esc_attr( $from ) ) );
		$parts = preg_split( '/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts ) {
			return $html;
		}
		foreach ( $parts as $i => $part ) {
			if ( '' === $part ) {
				continue;
			}
			if ( '<' === $part[0] ) {
				foreach ( $attrs as $form ) {
					$parts[ $i ] = self::replace_attribute( $parts[ $i ], $form, $to, $done );
				}
				continue;
			}
			foreach ( $forms as $form ) {
				if ( '' === $form[0] || false === strpos( $parts[ $i ], $form[0] ) ) {
					continue;
				}
				if ( strlen( $form[0] ) < self::MIN_SUBSTRING && trim( $parts[ $i ] ) !== $form[0] ) {
					continue;
				}
				$count       = 0;
				$parts[ $i ] = str_replace( $form[0], $form[1], $parts[ $i ], $count );
				$done       += $count;
				break;
			}
		}
		return implode( '', $parts );
	}

	/**
	 * Replaces a whole quoted attribute value in one tag. The new value is always escaped for the attribute;
	 * event handlers (on*) and style are never written.
	 *
	 * @param string $tag  One tag.
	 * @param string $from Old value as it stands in the tag.
	 * @param string $to   New text.
	 * @param int    $done Replacements made.
	 * @return string
	 */
	private static function replace_attribute( $tag, $from, $to, &$done ) {
		$pattern = '/(\s)([^\s=\/>"\']+)(\s*=\s*)(["\'])' . preg_quote( $from, '/' ) . '\4/';
		return (string) preg_replace_callback(
			$pattern,
			static function ( $match ) use ( $to, &$done ) {
				$name = strtolower( $match[2] );
				if ( 0 === strpos( $name, 'on' ) || 'style' === $name ) {
					return $match[0];
				}
				if ( in_array( $name, self::URL_ATTRIBUTES, true ) ) {
					$value = esc_url( $to );
					if ( '' === $value && '' !== $to ) {
						return $match[0];
					}
				} else {
					$value = esc_attr( $to );
				}
				++$done;
				return $match[1] . $match[2] . '="' . $value . '"';
			},
			$tag
		);
	}
}
