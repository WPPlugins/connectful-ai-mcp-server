<?php
/**
 * Operation data.read.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations\Data;

use Connectful\Connector\Data\Path;
use Connectful\Connector\Data\Target;
use Connectful\Connector\Data\TypeCheck;
use Connectful\Connector\Operations\Arguments;
use Connectful\Connector\Operations\CallContext;
use Connectful\Connector\Operations\Operation;
use Connectful\Connector\Security\Secrets;
use Connectful\Connector\Storage\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Reads one typed location of a component. Secrets come back as null. */
class DataRead implements Operation {

	const MAX_BYTES  = 60000;
	const MAX_STRING = 20000;

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		$input = new Arguments( $args, array( 'component', 'location', 'post_id', 'path' ) );
		$parts = $input->has( 'path' ) ? Path::parse( $input->raw( 'path' ) ) : array();
		list( $area ) = Target::area_of( $args );
		$permissions  = new Permissions();
		$kind         = isset( $args['location']['kind'] ) ? $args['location']['kind'] : '';
		$permissions->demand( $area, 'read' );
		$target = Target::resolve( $args, false, $context->admin_id() );
		foreach ( $target->extra_areas() as $extra ) {
			$permissions->demand( $extra, 'read' );
		}
		if ( $target->post ) {
			$context->target_id = $target->post->ID;
		}
		$current = $target->current();
		$count   = 0;
		$value   = Secrets::mask( TypeCheck::hide_secrets( $target->type, $current['value'] ), $count );
		if ( $parts ) {
			// The hash always covers the whole stored value; only the subtree is returned (and capped).
			$value = Path::get( $value, $parts );
		}
		list( $value, $truncated ) = self::fit( $value );
		return array(
			'exists'        => $current['exists'],
			'value'         => $value,
			'revision_hash' => Target::revision( $current ),
			'truncated'     => $truncated,
		);
	}

	/**
	 * Long strings are cut; a value that is still too large is left out.
	 *
	 * @param mixed $value Masked value.
	 * @return array{0: mixed, 1: bool}
	 */
	public static function fit( $value ) {
		$cut = false;
		$fit = self::cut( $value, $cut );
		if ( strlen( (string) wp_json_encode( $fit ) ) > self::MAX_BYTES ) {
			return array( null, true );
		}
		return array( $fit, $cut );
	}

	/**
	 * @param mixed $value Value.
	 * @param bool  $cut   Set when something was cut.
	 * @return mixed
	 */
	private static function cut( $value, &$cut ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::cut( $item, $cut );
			}
			return $value;
		}
		if ( is_string( $value ) && mb_strlen( $value ) > self::MAX_STRING ) {
			$cut = true;
			return mb_substr( $value, 0, self::MAX_STRING );
		}
		return $value;
	}
}
