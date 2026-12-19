<?php
/**
 * Before/after as shown to the assistant and the owner.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Write;

use Connectful\Connector\Security\Secrets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Snapshots become {label: value}; long strings are cut and secrets masked. */
class View {

	const CUT = 4000;

	/**
	 * @param array $state Snapshots (State) or an operation's own object.
	 * @param int   $cut   Maximum characters per string, 0 for no cut.
	 * @return array
	 */
	public static function of( array $state, $cut = self::CUT ) {
		$view = array();
		foreach ( $state as $key => $entry ) {
			if ( is_array( $entry ) && isset( $entry['cell'] ) ) {
				$label = self::label( $entry['cell'] );
				$value = $entry['exists'] ? $entry['value'] : null;
				$view[ $label ] = Secrets::key_is_secret( $label ) ? null : $value;
				continue;
			}
			$view[ $key ] = $entry;
		}
		$count = 0;
		return self::cut( Secrets::mask( $view, $count ), $cut );
	}

	/**
	 * @param array $cell Cell.
	 * @return string
	 */
	public static function label( array $cell ) {
		switch ( $cell['k'] ) {
			case 'post':
				return $cell['field'];
			case 'meta':
				return 'meta.' . $cell['key'];
			case 'terms':
				return 'terms.' . $cell['taxonomy'];
			case 'option':
				return 'option.' . $cell['name'];
			case 'mod':
				return 'theme_mod.' . $cell['name'];
		}
		return $cell['k'];
	}

	/**
	 * @param mixed $value Value.
	 * @param int   $cut   Limit.
	 * @return mixed
	 */
	private static function cut( $value, $cut ) {
		if ( is_array( $value ) ) {
			return array_map(
				static function ( $item ) use ( $cut ) {
					return self::cut( $item, $cut );
				},
				$value
			);
		}
		return $cut && is_string( $value ) && mb_strlen( $value ) > $cut ? mb_substr( $value, 0, $cut ) . '…' : $value;
	}
}
