<?php
/**
 * Operation permissions.set: the owner changes permissions on connectful.ai.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Storage\AuditLog;
use Connectful\Connector\Storage\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin still enforces every level and switch itself; this only stores what the owner chose on the web.
 * Keys left out keep their current value. A preset fills the levels first; explicit values override it.
 */
class PermissionsSet implements Operation {

	/**
	 * A call may only lower access or change where changes are approved. Opening more (a higher level, the delete
	 * or irreversible switch) is done by the administrator on the Connectful page in wp-admin.
	 */
	const MAY_RAISE = false;

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		$input       = new Arguments( $args, array( 'preset', 'content', 'areas', 'switches', 'origin' ) );
		if ( 'web' !== $input->raw( 'origin' ) ) {
			throw ApiError::not_allowed( 'Permissions are changed only by the owner in the Connectful account.' );
		}
		$permissions = new Permissions();
		$state       = $permissions->state();
		$content     = array();
		$areas       = $state['areas'];
		$switches    = $state['switches'];
		foreach ( array_keys( \Connectful\Connector\Content\ContentTypes::offered() ) as $type ) {
			$content[ $type ] = $permissions->level( 'content.' . $type );
		}
		if ( $input->has( 'preset' ) ) {
			$preset                  = $input->choice( 'preset', Permissions::PRESETS );
			list( $content, $areas ) = Permissions::preset_levels( $preset );
			$switches                = Permissions::preset_switches( $preset, $switches );
		}
		foreach ( array(
			'content'  => &$content,
			'areas'    => &$areas,
			'switches' => &$switches,
		) as $key => &$target ) {
			if ( ! $input->has( $key ) ) {
				continue;
			}
			$sent = $input->raw( $key );
			if ( ! is_array( $sent ) || ( $sent && array_values( $sent ) === $sent ) ) {
				throw ApiError::invalid( esc_html( 'Bad argument: ' . $key . '.' ) );
			}
			foreach ( $sent as $name => $value ) {
				if ( 'areas' === $key && in_array( $name, array( 'code', 'users' ), true ) ) {
					continue; // Areas this plugin does not have are ignored.
				}
				$valid = 'switches' === $key ? in_array( $name, Permissions::SWITCHES, true ) && is_bool( $value )
					: is_string( $value ) && in_array( $value, Permissions::LEVELS, true ) && ( 'content' === $key || in_array( $name, Permissions::AREAS, true ) );
				if ( ! $valid ) {
					throw ApiError::invalid( esc_html( 'Bad value for ' . $key . '.' . $name . '.' ) );
				}
				$target[ $name ] = $value;
			}
		}
		unset( $target );
		if ( ! self::MAY_RAISE && $permissions->raises( $content, $areas, $switches ) ) {
			throw new ApiError( 'raise_in_wp_admin', 403, 'Access can only be lowered from Connectful. Raise it on the Connectful page in wp-admin.' );
		}
		$permissions->save( $content, $areas, $switches );
		( new AuditLog() )->record( 'permissions set on the web' );
		return ( new Permissions() )->wire();
	}
}
