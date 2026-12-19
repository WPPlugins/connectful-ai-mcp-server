<?php
/**
 * Operation change.get.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Storage\History;
use Connectful\Connector\Storage\Permissions;
use Connectful\Connector\Write\Pipeline;
use Connectful\Connector\Write\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** One change of this connection with before and after. */
class ChangeGet implements Operation {

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		$input = new Arguments( $args, array( 'change_id' ) );
		$row   = ( new History() )->find( $input->positive( 'change_id' ) );
		if ( ! $row || ! hash_equals( $row['connection_id'], $context->connection_id() ) ) {
			throw ApiError::not_found();
		}
		( new Permissions() )->demand( $row['area'], 'read' );
		\Connectful\Connector\Write\Decisions::demand_visible( $row );
		$change = array_merge(
			ChangeShape::of( $row ),
			array(
				'before' => (object) View::of( $row['before_state'] ),
				'after'  => (object) View::of( $row['after_state'] ),
			)
		);
		return $change;
	}
}
