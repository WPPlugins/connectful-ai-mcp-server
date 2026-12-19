<?php
/**
 * Strict schema check of the source catalog.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Panel;

use Connectful\Connector\Rest\ApiError;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ids, states and auth types are checked by pattern, so a new source needs no plugin release.
 * Unknown keys, wrong types, long strings or foreign links refuse the whole catalog.
 */
class CatalogValidator {

	const MAX_BYTES   = 32768;
	const MAX_SOURCES = 30;
	const REQUIRED    = array( 'id', 'name', 'description', 'status', 'auth' );
	const OPTIONAL    = array( 'icon_url', 'connect_url' );
	const PATTERNS    = array(
		'id'     => '/^[a-z][a-z0-9_]{1,31}\z/',
		'status' => '/^[a-z_]{1,20}\z/',
		'auth'   => '/^[a-z0-9_]{1,20}\z/',
	);
	const LENGTHS     = array(
		'name'        => 60,
		'description' => 200,
	);

	/**
	 * @param mixed $catalog Decoded catalog.
	 * @return array The same catalog, proven to match the schema.
	 * @throws ApiError When it does not.
	 */
	public function validate( $catalog ) {
		$this->keys( $catalog, array( 'version', 'generated', 'sources' ), array() );
		$bytes = strlen( (string) wp_json_encode( $catalog, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		$list  = $catalog['sources'];
		if ( 1 !== $catalog['version'] || $bytes > self::MAX_BYTES || ! is_string( $catalog['generated'] ) || mb_strlen( $catalog['generated'] ) > 40 ) {
			throw $this->bad();
		}
		if ( ! is_array( $list ) || count( $list ) > self::MAX_SOURCES || array_values( $list ) !== $list ) {
			throw $this->bad();
		}
		foreach ( $list as $source ) {
			$this->source( $source );
		}
		if ( count( array_unique( wp_list_pluck( $list, 'id' ) ) ) !== count( $list ) ) {
			throw $this->bad();
		}
		return $catalog;
	}

	/**
	 * @param mixed $source One card.
	 * @throws ApiError When invalid.
	 */
	private function source( $source ) {
		$this->keys( $source, self::REQUIRED, self::OPTIONAL );
		foreach ( self::PATTERNS as $key => $pattern ) {
			if ( ! is_string( $source[ $key ] ) || 1 !== preg_match( $pattern, $source[ $key ] ) ) {
				throw $this->bad();
			}
		}
		foreach ( self::LENGTHS as $key => $max ) {
			if ( ! is_string( $source[ $key ] ) || mb_strlen( $source[ $key ] ) > $max ) {
				throw $this->bad();
			}
		}
		foreach ( self::OPTIONAL as $key ) {
			if ( array_key_exists( $key, $source ) && ! ServerLink::allows( $source[ $key ] ) ) {
				throw $this->bad();
			}
		}
	}

	/**
	 * @param mixed    $value    Object.
	 * @param string[] $keys     All of these must be present.
	 * @param string[] $optional These may be present; nothing else may.
	 * @throws ApiError When invalid.
	 */
	private function keys( $value, array $keys, array $optional ) {
		if ( ! is_array( $value ) || array_diff( array_keys( $value ), $keys, $optional ) || array_diff( $keys, array_keys( $value ) ) ) {
			throw $this->bad();
		}
	}

	/** @return ApiError */
	private function bad() {
		return ApiError::invalid( 'The catalog does not match the schema.' );
	}
}
