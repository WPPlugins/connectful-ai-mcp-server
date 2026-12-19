<?php
/**
 * Operation connection.close.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Connection\ConnectionStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The service disconnected: drop its key and cancel what is still waiting. */
class ConnectionClose implements Operation {

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		new Arguments( $args, array() );
		( new ConnectionStore() )->close_active();
		return array( 'ok' => true );
	}
}
