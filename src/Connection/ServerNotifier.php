<?php
/**
 * The only outbound requests to the service: unauthenticated hints.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Connection;

use Connectful\Connector\Config\Product;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Best effort; the server verifies with a signed call before believing either hint. */
class ServerNotifier {

	/** @param string $connection_id Id of the connection that was just confirmed. */
	public function confirmed( $connection_id ) {
		$this->send( '/api/wordpress/confirmed', $connection_id );
	}

	/**
	 * The owner changed the access preset or the approvals switch in wp-admin. The server reads the new state back
	 * with a signed site.info; this hint carries nothing else.
	 *
	 * @param string $connection_id Active connection id.
	 */
	public function access_changed( $connection_id ) {
		// Fire and forget, so the wp-admin toast shows at once even on a slow host.
		$this->send( '/api/wordpress/access-changed', $connection_id, false );
	}

	/** @param string $connection_id Id of the connection that was just removed. */
	public function disconnected( $connection_id ) {
		$this->send( '/api/wordpress/disconnected', $connection_id );
	}

	/**
	 * The address comes from code or wp-config.php, never from user input, so a local test server works.
	 *
	 * @param string $path          Server path.
	 * @param string $connection_id Connection id, the only data sent.
	 * @param bool   $blocking      Wait for the answer (false: fire and forget).
	 */
	private function send( $path, $connection_id, $blocking = true ) {
		wp_remote_post(
			Product::server_url() . $path,
			array(
				'timeout'     => $blocking ? 5 : 1,
				'blocking'    => $blocking,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/json' ),
				'body'        => wp_json_encode( array( 'connection_id' => $connection_id ) ),
			)
		);
	}
}
