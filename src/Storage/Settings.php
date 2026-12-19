<?php
/**
 * The pause switch and small runtime facts.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Pause and state flags. Permissions have their own class. */
class Settings {

	/** @return bool */
	public function is_paused() {
		return (bool) get_option( 'connectful_paused', false );
	}

	/** @param bool $paused New value. */
	public function set_paused( $paused ) {
		update_option( 'connectful_paused', $paused ? 1 : 0, false );
	}

	/**
	 * @param string $key Fact name.
	 * @return mixed|null
	 */
	public function fact( $key ) {
		$state = (array) get_option( 'connectful_state', array() );
		return isset( $state[ $key ] ) ? $state[ $key ] : null;
	}

	/**
	 * @param string $key   Fact name.
	 * @param mixed  $value Value.
	 */
	public function remember( $key, $value ) {
		$state         = (array) get_option( 'connectful_state', array() );
		$state[ $key ] = $value;
		update_option( 'connectful_state', $state, false );
	}
}
