<?php
/**
 * Operation change.confirm.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Write\Decisions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The person said yes in chat: apply a pending change with every check of a new write. */
class ChangeConfirm implements Operation {

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		$input           = new Arguments( $args, array( 'change_id', 'origin' ) );
		$id              = $input->positive( 'change_id' );
		$context->origin = $input->choice( 'origin', array( 'assistant', 'web' ), 'assistant' );
		return ( new Decisions() )->confirm( $id, $context );
	}
}
