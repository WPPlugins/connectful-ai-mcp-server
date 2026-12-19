<?php
/**
 * Checks block markup before it is saved.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Content;

use Connectful\Connector\Rest\ApiError;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Three rules for any text that carries block comments: the delimiters balance and their JSON attributes parse,
 * every block is registered on this site, and parse_blocks() then serialize_blocks() gives the same tree.
 * Text without block comments (classic HTML) is not checked.
 */
class BlockValidator {

	const DELIMITER = '#<!--\s+(?<closer>/)?wp:(?<namespace>[a-z][a-z0-9_-]*/)?(?<name>[a-z][a-z0-9_-]*)\s+(?<attrs>\{(?:(?!-->).)*?\}\s+)?(?<void>/)?-->#s';

	/**
	 * @param string $content Text to save.
	 * @return array[] Problems: {block, name, problem}; empty when valid or not block markup.
	 */
	public static function problems( $content ) {
		$content = (string) $content;
		if ( false === strpos( $content, '<!-- wp:' ) && false === strpos( $content, '<!-- /wp:' ) ) {
			return array();
		}
		$problems = array();
		$stack    = array();
		$index    = 0;
		if ( preg_match_all( self::DELIMITER, $content, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$name = ( '' !== $match['namespace'] ? $match['namespace'] : 'core/' ) . $match['name'];
				if ( '' !== $match['closer'] ) {
					$open = array_pop( $stack );
					if ( null === $open ) {
						$problems[] = self::problem( $index, $name, 'closes a block that was never opened' );
					} elseif ( $open['name'] !== $name ) {
						$problems[] = self::problem( $open['index'], $open['name'], 'is closed by ' . $name . ' instead of its own closing comment' );
					}
					continue;
				}
				++$index;
				$attrs = isset( $match['attrs'] ) ? trim( $match['attrs'] ) : '';
				if ( '' !== $attrs && ! is_array( json_decode( $attrs, true ) ) ) {
					$problems[] = self::problem( $index, $name, 'has attributes that are not valid JSON' );
				}
				if ( ! \WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) {
					$problems[] = self::problem( $index, $name, 'is not registered on this site' . self::suggest( $name ) );
				}
				if ( empty( $match['void'] ) ) {
					$stack[] = array(
						'name'  => $name,
						'index' => $index,
					);
				}
			}
		}
		foreach ( $stack as $open ) {
			$problems[] = self::problem( $open['index'], $open['name'], 'is never closed' );
		}
		if ( ! $problems ) {
			$tree = parse_blocks( $content );
			if ( self::shape( parse_blocks( serialize_blocks( $tree ) ) ) !== self::shape( $tree ) ) {
				$problems[] = self::problem( 0, '', 'does not survive WordPress parsing and saving unchanged (check nesting and comment syntax)' );
			}
		}
		return array_slice( $problems, 0, 20 );
	}

	/**
	 * @param string $content Text to save.
	 * @param string $field   Field name for the error.
	 * @throws ApiError invalid_value with the first problems spelled out; nothing is saved.
	 */
	public static function demand( $content, $field ) {
		$problems = self::problems( $content );
		if ( ! $problems ) {
			return;
		}
		$lines = array();
		foreach ( array_slice( $problems, 0, 5 ) as $problem ) {
			$lines[] = ( $problem['block'] ? 'Block ' . $problem['block'] . ' (' . $problem['name'] . ') ' : 'The markup ' ) . $problem['problem'];
		}
		throw ApiError::value( esc_html( $field ), esc_html( 'Invalid block markup, nothing was saved: ' . implode( '; ', $lines ) . '. Check it first with blocks.validate.' ) );
	}

	/**
	 * @param array $blocks Parsed blocks.
	 * @return array Names, attributes and nesting only.
	 */
	private static function shape( array $blocks ) {
		$out = array();
		foreach ( $blocks as $block ) {
			if ( null === $block['blockName'] && '' === trim( (string) $block['innerHTML'] ) ) {
				continue;
			}
			$out[] = array( $block['blockName'], $block['attrs'], self::shape( $block['innerBlocks'] ) );
		}
		return $out;
	}

	/**
	 * @param string $name Unknown block name.
	 * @return string ". Did you mean ...?" or ''.
	 */
	private static function suggest( $name ) {
		$scores = array();
		foreach ( array_keys( \WP_Block_Type_Registry::get_instance()->get_all_registered() ) as $known ) {
			$distance = levenshtein( $name, $known );
			if ( $distance <= max( 3, (int) ( strlen( $name ) / 3 ) ) ) {
				$scores[ $known ] = $distance;
			}
		}
		asort( $scores );
		$close = array_slice( array_keys( $scores ), 0, 3 );
		return $close ? '. Did you mean ' . implode( ', ', $close ) . '?' : '';
	}

	/**
	 * @param int    $block   1-based block number (0 = whole markup).
	 * @param string $name    Block name.
	 * @param string $problem What is wrong.
	 * @return array
	 */
	private static function problem( $block, $name, $problem ) {
		return array(
			'block'   => (int) $block,
			'name'    => $name,
			'problem' => $problem,
		);
	}
}
