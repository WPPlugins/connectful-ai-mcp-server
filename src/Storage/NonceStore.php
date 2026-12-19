<?php
/**
 * Replay protection and call counting.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Seen nonces in an own table; the unique key makes "first use" atomic. */
class NonceStore {

	/** A request stamped now+300 stays valid until now+600, so rows live a little longer than that. */
	const TTL = 601;

	/**
	 * Records a nonce. False when it was seen before or the insert failed (fail closed).
	 *
	 * @param string $connection_id Connection id.
	 * @param string $nonce         Nonce header value.
	 * @return bool
	 */
	public function claim( $connection_id, $nonce ) {
		global $wpdb;
		$table = $wpdb->prefix . 'connectful_nonces';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Replay store must hit the database.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %d', $table, time() - self::TTL ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic insert against the unique key.
		$inserted = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (nonce_hash, created_at) VALUES (%s, %d)', $table, hash( 'sha256', $connection_id . '|' . $nonce ), time() ) );
		return 1 === $inserted;
	}

	/** @return int Signed calls accepted in the last ten minutes. */
	public function recent_count() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live counter.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at > %d', $wpdb->prefix . 'connectful_nonces', time() - 600 ) );
	}
}
