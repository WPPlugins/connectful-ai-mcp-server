<?php
/**
 * The pending and the active connection.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Connection;

use Connectful\Connector\Storage\History;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Holds only the server's public key, the connection id, the account label and the connecting admin. */
class ConnectionStore {

	const PENDING_TTL = 3600;

	/** @return array|null */
	public function active() {
		$connection = get_option( 'connectful_connection' );
		return is_array( $connection ) && ! empty( $connection['connection_id'] ) ? $connection : null;
	}

	/** @return array|null Pending connection that has not expired. */
	public function pending() {
		$pending = get_option( 'connectful_pending' );
		if ( ! is_array( $pending ) || empty( $pending['created'] ) || $pending['created'] + self::PENDING_TTL < time() ) {
			return null;
		}
		return $pending;
	}

	/** @param array $connection connection_id, public_key, account, admin_id. */
	public function set_pending( array $connection ) {
		$connection['created'] = time();
		update_option( 'connectful_pending', $connection, false );
	}

	/** Makes the pending connection the active one. */
	public function activate_pending() {
		$pending = $this->pending();
		if ( ! $pending ) {
			return;
		}
		update_option( 'connectful_connection', $pending, false );
		( new History() )->cancel_waiting( $pending['connection_id'] );
		$this->clear_pending();
		delete_option( 'connectful_panel' );
		delete_option( 'connectful_catalog' );
		delete_option( 'connectful_state' );
	}

	/** Drops a connection that was never confirmed. */
	public function clear_pending() {
		delete_option( 'connectful_pending' );
	}

	/** Forgets every key at once. */
	public function clear() {
		delete_option( 'connectful_pairing' );
		$this->close_active();
		$this->clear_pending();
	}

	/** Ends the active connection and cancels what it proposed. A pairing in progress is left alone. */
	public function close_active() {
		delete_option( 'connectful_connection' );
		delete_option( 'connectful_panel' );
		delete_option( 'connectful_catalog' );
		delete_option( 'connectful_state' );
		( new History() )->cancel_waiting();
	}
}
