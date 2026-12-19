<?php
/**
 * Data sources the owner switched off for this site.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** A list of source ids. The service reads it with site.info and refuses those sources for this site. */
class SourceSwitches {

	const OPTION = 'connectful_sources_off';
	const LIMIT  = 30;

	/** @return string[] */
	public function off() {
		return array_values( array_filter( (array) get_option( self::OPTION, array() ), 'is_string' ) );
	}

	/**
	 * @param string $id      Source id.
	 * @param bool   $enabled Whether the assistant may use it for this site.
	 */
	public function set( $id, $enabled ) {
		$off = array_diff( $this->off(), array( $id ) );
		if ( ! $enabled ) {
			$off[] = $id;
		}
		update_option( self::OPTION, array_slice( array_values( $off ), -self::LIMIT ), false );
	}
}
