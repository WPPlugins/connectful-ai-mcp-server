<?php
/**
 * Dotted paths into a stored value (contract v3.1).
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Data;

use Connectful\Connector\Rest\ApiError;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** "0.elements.1.settings.title": object keys and list indices, at most 32 parts. */
class Path {

	const PATTERN = '/^[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+){0,31}\z/';

	/**
	 * @param mixed $path Request value.
	 * @return string[] Parts.
	 * @throws ApiError invalid_request when malformed.
	 */
	public static function parse( $path ) {
		if ( ! is_string( $path ) || ! preg_match( self::PATTERN, $path ) ) {
			throw ApiError::invalid( 'Bad argument: path.' );
		}
		return explode( '.', $path );
	}

	/**
	 * @param mixed    $value Whole value.
	 * @param string[] $parts Path.
	 * @return mixed The node.
	 * @throws ApiError not_found when the node does not exist.
	 */
	public static function get( $value, array $parts ) {
		foreach ( $parts as $part ) {
			if ( ! is_array( $value ) || ! array_key_exists( self::key( $value, $part ), $value ) ) {
				throw ApiError::not_found();
			}
			$value = $value[ self::key( $value, $part ) ];
		}
		return $value;
	}

	/**
	 * Replaces an existing node; nothing is created.
	 *
	 * @param array    $value Whole value.
	 * @param string[] $parts Path, at least one part.
	 * @param mixed    $node  New node.
	 * @return array
	 * @throws ApiError not_found when the node does not exist.
	 */
	public static function set( array $value, array $parts, $node ) {
		$part = array_shift( $parts );
		$key  = self::key( $value, $part );
		if ( ! array_key_exists( $key, $value ) ) {
			throw ApiError::not_found();
		}
		if ( $parts ) {
			if ( ! is_array( $value[ $key ] ) ) {
				throw ApiError::not_found();
			}
			$value[ $key ] = self::set( $value[ $key ], $parts, $node );
		} else {
			$value[ $key ] = $node;
		}
		return $value;
	}

	/**
	 * @param array  $value Container.
	 * @param string $part  Path part.
	 * @return int|string Index for lists, key for objects.
	 */
	private static function key( array $value, $part ) {
		$list = array() === $value || array_values( $value ) === $value;
		return $list && ctype_digit( $part ) ? (int) $part : $part;
	}
}
