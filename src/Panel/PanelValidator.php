<?php
/**
 * Strict schema check of server data.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Panel;

use Connectful\Connector\Rest\ApiError;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Unknown keys, wrong types, long strings or foreign links refuse the whole panel. */
class PanelValidator {

	const MAX_BYTES = 32768;
	const MAX_ITEMS = 10;
	const MAX_TEXT  = 200;
	const SOURCES   = array( 'wordpress', 'search_console', 'google_analytics', 'clarity', 'pagespeed' );

	/**
	 * @param mixed $panel Decoded panel.
	 * @return array The same panel, proven to match the schema.
	 * @throws ApiError When it does not.
	 */
	public function validate( $panel ) {
		$this->keys( $panel, array( 'version', 'generated', 'connected', 'next', 'locked', 'questions' ), array( 'assistant_seen', 'preset', 'ais' ) );
		$bytes = strlen( (string) wp_json_encode( $panel, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		$flag  = ! array_key_exists( 'assistant_seen', $panel ) || is_bool( $panel['assistant_seen'] );
		if ( 1 !== $panel['version'] || $bytes > self::MAX_BYTES || ! $flag ) {
			throw $this->bad();
		}
		$this->text( $panel['generated'] );
		$this->items( $panel['connected'], array( $this, 'source' ) );
		$this->items( $panel['next'], array( $this, 'next_step' ) );
		$this->items( $panel['locked'], array( $this, 'locked' ) );
		$this->items( $panel['questions'], array( $this, 'text' ) );
		if ( array_key_exists( 'preset', $panel ) && ! in_array( $panel['preset'], array( 'view', 'edit', 'full', 'custom' ), true ) ) {
			throw $this->bad();
		}
		if ( array_key_exists( 'ais', $panel ) ) {
			$this->items( $panel['ais'], array( $this, 'ai' ) );
		}
		return $panel;
	}

	/**
	 * @param mixed $ai One connected AI app: {name}.
	 * @throws ApiError When invalid.
	 */
	public function ai( $ai ) {
		$this->keys( $ai, array( 'name' ) );
		if ( ! is_string( $ai['name'] ) || '' === $ai['name'] || mb_strlen( $ai['name'] ) > 60 ) {
			throw $this->bad();
		}
	}

	/**
	 * @param mixed $step One "next" entry.
	 * @throws ApiError When invalid.
	 */
	public function next_step( $step ) {
		$this->keys( $step, array( 'id', 'title', 'why', 'unlocks', 'connect_url' ) );
		$this->source( $step['id'] );
		$this->text( $step['title'] );
		$this->text( $step['why'] );
		$this->items( $step['unlocks'], array( $this, 'text' ) );
		$this->server_link( $step['connect_url'] );
	}

	/**
	 * @param mixed $entry One "locked" entry.
	 * @throws ApiError When invalid.
	 */
	public function locked( $entry ) {
		$this->keys( $entry, array( 'title', 'needs' ) );
		$this->text( $entry['title'] );
		$this->items( $entry['needs'], array( $this, 'source' ) );
	}

	/**
	 * @param mixed $value String.
	 * @throws ApiError When invalid.
	 */
	public function text( $value ) {
		if ( ! is_string( $value ) || mb_strlen( $value ) > self::MAX_TEXT ) {
			throw $this->bad();
		}
	}

	/**
	 * @param mixed $value Source id.
	 * @throws ApiError When invalid.
	 */
	public function source( $value ) {
		if ( ! in_array( $value, self::SOURCES, true ) ) {
			throw $this->bad();
		}
	}

	/**
	 * @param mixed    $value    Object.
	 * @param string[] $keys     All of these must be present.
	 * @param string[] $optional These may be present; nothing else may.
	 * @throws ApiError When invalid.
	 */
	private function keys( $value, array $keys, array $optional = array() ) {
		if ( ! is_array( $value ) || array_diff( array_keys( $value ), $keys, $optional ) || array_diff( $keys, array_keys( $value ) ) ) {
			throw $this->bad();
		}
	}

	/**
	 * @param mixed    $values List.
	 * @param callable $check  Item check.
	 * @throws ApiError When invalid.
	 */
	private function items( $values, $check ) {
		if ( ! is_array( $values ) || count( $values ) > self::MAX_ITEMS || array_values( $values ) !== $values ) {
			throw $this->bad();
		}
		foreach ( $values as $value ) {
			call_user_func( $check, $value );
		}
	}

	/**
	 * @param mixed $url Must be https on the configured server origin.
	 * @throws ApiError When invalid.
	 */
	private function server_link( $url ) {
		if ( ! ServerLink::allows( $url ) ) {
			throw $this->bad();
		}
	}

	/** @return ApiError */
	private function bad() {
		return ApiError::invalid( 'The panel does not match the schema.' );
	}
}
