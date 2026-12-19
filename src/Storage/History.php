<?php
/**
 * Every write: who, what, when, before and after.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The changes table. Status moves are conditional updates, so two clicks cannot both win.
 * Snapshots hold stored values (needed for undo); they are only shown escaped and are never logged.
 */
class History {

	const STATUSES = array( 'pending', 'applied', 'rejected', 'stale', 'undone', 'cancelled', 'failed' );
	const KEEP     = 1000;
	const MAX_DAYS = 90;

	/** @return string */
	private function table() {
		global $wpdb;
		return $wpdb->prefix . 'connectful_changes';
	}

	/**
	 * @param array $fields Column values; arrays are stored as JSON.
	 * @return int New id, 0 on failure.
	 */
	public function insert( array $fields ) {
		global $wpdb;
		$fields['created_at'] = gmdate( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
		if ( ! $wpdb->insert( $this->table(), $this->encode( $fields ) ) ) {
			return 0;
		}
		$id = (int) $wpdb->insert_id;
		$this->trim( $id );
		return $id;
	}

	/**
	 * @param int $id Change id.
	 * @return array|null Row with JSON columns decoded.
	 */
	public function find( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Status must be current.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table(), $id ), ARRAY_A );
		return $row ? $this->decode( $row ) : null;
	}

	/**
	 * Moves a change from one status to another; true only for the single caller that made the move.
	 *
	 * @param int    $id    Change id.
	 * @param string $from  Required current status.
	 * @param string $to    New status.
	 * @param array  $extra More columns to set.
	 * @return bool
	 */
	public function transition( $id, $from, $to, array $extra = array() ) {
		global $wpdb;
		$extra['status'] = $to;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Conditional update on own table.
		return 1 === $wpdb->update(
			$this->table(),
			$this->encode( $extra ),
			array(
				'id'     => $id,
				'status' => $from,
			)
		);
	}

	/**
	 * Cancels waiting changes for good: their connection is gone, so they can no longer be applied.
	 *
	 * @param string $keep Connection id whose changes stay, or empty to cancel all.
	 */
	public function cancel_waiting( $keep = '' ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'cancelled', decided_at = %s, decided_by = %d WHERE status = 'pending' AND connection_id <> %s", $this->table(), gmdate( 'Y-m-d H:i:s' ), get_current_user_id(), $keep ) );
	}

	/**
	 * @param string $connection_id Connection id.
	 * @return int Pending changes of this connection.
	 */
	public function pending_count( $connection_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Limit check.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'pending' AND connection_id = %s", $this->table(), $connection_id ) );
	}

	/**
	 * A connection's changes in the given areas, newest first.
	 *
	 * @param string   $connection_id Connection id.
	 * @param string   $status        Status filter or empty.
	 * @param string[] $areas         Areas the caller may still read.
	 * @param int      $page          Page from 1.
	 * @param int      $per_page      Page size.
	 * @return array{0: array[], 1: int} Rows and total.
	 */
	public function for_connection( $connection_id, $status, array $areas, $page, $per_page ) {
		global $wpdb;
		if ( ! $areas ) {
			return array( array(), 0 );
		}
		$like = '' === $status ? '%' : $status;
		$in   = implode( ',', array_fill( 0, count( $areas ), '%s' ) );
		$args = array_merge( array( $this->table(), $connection_id, $like ), $areas );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Own table; $in is only a list of %s placeholders, one per area, so the count of values is known only at run time; every value goes through prepare().
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE connection_id = %s AND status LIKE %s AND area IN ($in) ORDER BY id DESC LIMIT %d OFFSET %d", ...array_merge( $args, array( $per_page, ( $page - 1 ) * $per_page ) ) ), ARRAY_A );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE connection_id = %s AND status LIKE %s AND area IN ($in)", ...$args ) );
		// phpcs:enable
		return array( array_map( array( $this, 'decode' ), (array) $rows ), $total );
	}

	/**
	 * Keeps the newest 1000 rows and nothing older than 90 days; pending ones are never dropped.
	 *
	 * @param int $newest Latest id.
	 */
	private function trim( $newest ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Trim own table.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE created_at < %s AND status <> 'pending'", $this->table(), gmdate( 'Y-m-d H:i:s', time() - self::MAX_DAYS * DAY_IN_SECONDS ) ) );
		if ( $newest > self::KEEP ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Trim own table.
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id <= %d AND status <> 'pending'", $this->table(), $newest - self::KEEP ) );
		}
	}

	/**
	 * @param array $fields Columns.
	 * @return array
	 */
	private function encode( array $fields ) {
		foreach ( array( 'args', 'before_state', 'after_state', 'result', 'switches' ) as $column ) {
			if ( array_key_exists( $column, $fields ) && null !== $fields[ $column ] ) {
				$fields[ $column ] = (string) wp_json_encode( $fields[ $column ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			}
		}
		if ( isset( $fields['undoable'] ) ) {
			$fields['undoable'] = $fields['undoable'] ? 1 : 0;
		}
		return $fields;
	}

	/**
	 * @param array $row Raw row.
	 * @return array
	 */
	private function decode( array $row ) {
		foreach ( array( 'args', 'before_state', 'after_state', 'result', 'switches' ) as $column ) {
			$value          = null === $row[ $column ] ? null : json_decode( (string) $row[ $column ], true );
			$row[ $column ] = is_array( $value ) ? $value : array();
		}
		$row['id']       = (int) $row['id'];
		$row['undoable'] = (bool) (int) $row['undoable'];
		return $row;
	}
}
