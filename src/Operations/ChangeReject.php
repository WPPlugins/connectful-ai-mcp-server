<?php
/**
 * Operation change.reject.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Storage\History;
use Connectful\Connector\Write\Decisions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The owner turns down a waiting change from the Connectful account. Never from the assistant. */
class ChangeReject implements Operation {

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		$input = new Arguments( $args, array( 'change_id', 'origin' ) );
		$id    = $input->positive( 'change_id' );
		if ( 'web' !== $input->raw( 'origin' ) ) {
			throw ApiError::not_allowed( 'Only the owner can reject a change, from the Connectful account or wp-admin.' );
		}
		$row = ( new History() )->find( $id );
		if ( ! $row || ! hash_equals( $row['connection_id'], $context->connection_id() ) || ! ( new Decisions() )->reject( $id ) ) {
			throw ApiError::not_found();
		}
		return array(
			'change_id' => $id,
			'status'    => 'rejected',
		);
	}
}
