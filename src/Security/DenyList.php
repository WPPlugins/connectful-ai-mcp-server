<?php
/**
 * Names the assistant can never read or write, whatever a schema says.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Applied to typed reads and writes alike. A schema can never widen it. */
class DenyList {


	const META = array( '_wp_attached_file', '_wp_attachment_metadata', '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_desired_post_slug', '_encloseme', '_pingme' );

	const META_PREFIXES = array( '_wp_trash_meta_', '_connectful' );


	/** ASCII only: the database compares these columns without regard to case or accents. */
	const NAME_PATTERN = '/^[A-Za-z0-9_.:-]{1,191}\z/';


	/**
	 * @param string $key Post meta key (also builder data keys).
	 * @return bool
	 */
	public static function meta( $key ) {
		$lower = strtolower( (string) $key );
		if ( self::common( $lower ) || in_array( $lower, self::META, true ) ) {
			return true;
		}
		foreach ( self::META_PREFIXES as $prefix ) {
			if ( 0 === strpos( $lower, $prefix ) ) {
				return true;
			}
		}
		return false;
	}


	/**
	 * @param string $name Option, theme mod or meta key.
	 * @return bool Whether the name is plain ASCII the database cannot match to another row.
	 */
	public static function plain_name( $name ) {
		return is_string( $name ) && 1 === preg_match( self::NAME_PATTERN, $name );
	}


	/**
	 * @param string $lower Lower-case name.
	 * @return bool
	 */
	private static function common( $lower ) {
		return '' === $lower || false !== strpos( $lower, '{' ) || Secrets::key_is_secret( $lower ) || preg_match( '/[\x00-\x1f\x7f]/', $lower );
	}
}
