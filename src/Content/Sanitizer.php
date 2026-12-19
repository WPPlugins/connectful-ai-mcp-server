<?php
/**
 * Cleans values written by the assistant.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * New text goes through wp_kses_post. Markup the item already had (an embed, a script an administrator added)
 * is never stripped: an element or tag that appears byte for byte in the stored value is kept as it is, and so is
 * a whole code shortcode. Every cleaned value then passes CodeGuard: in the WordPress.org edition no code is added
 * or changed. This is the one place every post, page and media text the assistant writes goes through.
 */
class Sanitizer {

	/**
	 * @param string      $field title, content or excerpt.
	 * @param string      $value Proposed value.
	 * @param string      $old   Stored value of the same field ('' for new items).
	 * @param string|null $label Field name for errors (default: $field).
	 * @return string
	 * @throws \Connectful\Connector\Rest\ApiError invalid_value when the value would add or change code.
	 */
	public static function clean( $field, $value, $old = '', $label = null ) {
		if ( 'title' === $field ) {
			$clean = trim( preg_replace( '/[\r\n\t]+/', ' ', wp_strip_all_tags( $value ) ) );
		} else {
			$clean = self::keep_existing( (string) $value, (string) $old );
		}
		CodeGuard::demand( $clean, (string) $old, null === $label ? $field : $label );
		return $clean;
	}

	/**
	 * A tag kses would change is kept only if the same bytes are a real tag of the stored value, and only as
	 * many times as it occurs there, and only if it stands outside every shortcode there. Script, style, svg, math,
	 * noscript and template elements count as a whole, body included. A shortcode the stored text has is kept the same
	 * way, as a whole.
	 *
	 * @param string $value New text.
	 * @param string $old   Stored text.
	 * @return string
	 */
	private static function keep_existing( $value, $old ) {
		if ( '' === $old || wp_kses_post( $value ) === $value ) {
			return wp_kses_post( $value );
		}
		// Shortcodes of the stored text count as a whole; the tags that may be kept come only from outside them, as a
		// shortcode may escape or never print what it encloses.
		$shortcodes = array();
		$outside    = '';
		$offset     = 0;
		foreach ( CodeGuard::spans( $old, false ) as $span ) {
			$shortcodes[ $span[1] ] = isset( $shortcodes[ $span[1] ] ) ? $shortcodes[ $span[1] ] + 1 : 1;
			$outside               .= substr( $old, $offset, $span[0] - $offset ) . ' ';
			$offset                 = $span[0] + strlen( $span[1] );
		}
		$outside  .= substr( $old, $offset );
		$available = array();
		foreach ( HtmlTokens::tags( $outside ) as $tag ) {
			$available[ $tag[1] ] = isset( $available[ $tag[1] ] ) ? $available[ $tag[1] ] + 1 : 1;
		}
		$token = 'connectfulkeep' . wp_generate_password( 12, false, false );
		$kept  = array();

		// Whole shortcodes the stored text has, byte for byte.
		$shielded = '';
		$offset   = 0;
		foreach ( CodeGuard::spans( $value, false ) as $span ) {
			list( $start, $raw ) = $span;
			if ( empty( $shortcodes[ $raw ] ) ) {
				continue;
			}
			--$shortcodes[ $raw ];
			$shielded .= substr( $value, $offset, $start - $offset ) . $token . count( $kept ) . 'x';
			$kept[]    = $raw;
			$offset    = $start + strlen( $raw );
		}
		$value = $shielded . substr( $value, $offset );

		// Tags kses would change that the stored text has, byte for byte.
		$output = '';
		$offset = 0;
		foreach ( HtmlTokens::tags( $value ) as $tag ) {
			list( $start, $raw ) = $tag;
			if ( empty( $available[ $raw ] ) || wp_kses_post( $raw ) === $raw ) {
				continue;
			}
			--$available[ $raw ];
			$output .= substr( $value, $offset, $start - $offset ) . $token . count( $kept ) . 'x';
			$kept[]  = $raw;
			$offset  = $start + strlen( $raw );
		}
		$output .= substr( $value, $offset );
		$restored = preg_replace_callback(
			'#' . $token . '(\d+)x#',
			static function ( $match ) use ( $kept ) {
				return $kept[ (int) $match[1] ];
			},
			wp_kses_post( $output )
		);
		if ( null === $restored ) {
			throw \Connectful\Connector\Rest\ApiError::value( 'content', 'This text is too complex to check, so it was not saved. Send simpler text.' );
		}
		return $restored;
	}
}
