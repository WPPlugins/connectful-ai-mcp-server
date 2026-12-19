<?php
/**
 * Activity log: what happened, never what was in it.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Keeps the newest 500 events. */
class AuditLog {

	const KEEP = 500;

	/**
	 * @param string   $op        Operation or admin action name.
	 * @param int|null $target_id Post or change id.
	 * @param string   $outcome   "ok" or an error code.
	 */
	public function record( $op, $target_id = null, $outcome = 'ok' ) {
		global $wpdb;
		$table = $wpdb->prefix . 'connectful_log';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
		$wpdb->insert(
			$table,
			array(
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
				'op'         => substr( $op, 0, 40 ),
				'target_id'  => $target_id ? (int) $target_id : null,
				'outcome'    => substr( $outcome, 0, 40 ),
			)
		);
		$newest = (int) $wpdb->insert_id;
		if ( $newest > self::KEEP ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Trim own table.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id <= %d', $table, $newest - self::KEEP ) );
		}
	}

	/**
	 * A refused request: at most one entry per reason per minute, so a flood cannot push out real history.
	 *
	 * @param string $outcome Error code.
	 */
	public function refused( $outcome ) {
		$key = 'connectful_refused_' . sanitize_key( $outcome );
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, MINUTE_IN_SECONDS );
		$this->record( 'call refused', null, $outcome );
	}

	/** @return object[] Newest first. */
	public function all() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin screen.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', $wpdb->prefix . 'connectful_log', self::KEEP ) );
	}
}
