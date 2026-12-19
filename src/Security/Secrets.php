<?php
/**
 * Recognises values that must never leave the site.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Key names and value shapes that look secret. Masked values are returned as null. */
class Secrets {

	const KEY_PATTERN   = '/(pass(word|wd|phrase)?|secret|token|api[_-]?key|apikey|private[_-]?key|credential|salt|auth[_-]?key|license[_-]?key|licence|client[_-]?id|webhook|signature|cookie|session|nonce)/i';
	const VALUE_PATTERN = '/^(?:(?:sk|rk|pk)_(?:live|test)_[A-Za-z0-9]{8,}|AKIA[0-9A-Z]{16}|AIza[0-9A-Za-z_-]{30,}|gh[pousr]_[A-Za-z0-9]{20,}|xox[abpr]-[A-Za-z0-9-]{10,}|eyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]*|-----BEGIN [A-Z ]*PRIVATE KEY-----.*)$/s';

	/**
	 * @param string $key Option name, meta key or object key.
	 * @return bool
	 */
	public static function key_is_secret( $key ) {
		return 1 === preg_match( self::KEY_PATTERN, (string) $key );
	}

	/**
	 * @param mixed $value Scalar.
	 * @return bool
	 */
	public static function value_is_secret( $value ) {
		return is_string( $value ) && 1 === preg_match( self::VALUE_PATTERN, trim( $value ) );
	}

	/**
	 * Replaces secret-looking entries with null, at any depth.
	 *
	 * @param mixed $value Value.
	 * @param int   $count Incremented per masked entry.
	 * @param int   $depth Current depth.
	 * @return mixed
	 */
	public static function mask( $value, &$count = 0, $depth = 0 ) {
		if ( is_array( $value ) ) {
			if ( $depth > 32 ) {
				++$count;
				return null;
			}
			foreach ( $value as $key => $item ) {
				if ( is_string( $key ) && self::key_is_secret( $key ) && null !== $item && '' !== $item && array() !== $item ) {
					$value[ $key ] = null;
					++$count;
					continue;
				}
				$value[ $key ] = self::mask( $item, $count, $depth + 1 );
			}
			return $value;
		}
		if ( self::value_is_secret( $value ) ) {
			++$count;
			return null;
		}
		return $value;
	}
}
