<?php
/**
 * Custom tables and their removal.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Creates, upgrades and drops the plugin's storage. Self-contained so uninstall.php can load it alone. */
class Schema {

	const VERSION        = '3';
	const VERSION_OPTION = 'connectful_db_version';
	const TABLES         = array( 'connectful_nonces', 'connectful_changes', 'connectful_log' );
	const OPTIONS        = array(
		'connectful_db_version',
		'connectful_permissions',
		'connectful_paused',
		'connectful_connection',
		'connectful_pending',
		'connectful_pairing',
		'connectful_panel',
		'connectful_catalog',
		'connectful_sources_off',
		'connectful_state',
	);
	const TRANSIENTS     = array(
		'connectful_signals',
		// One per refusal reason, see AuditLog::refused().
		'connectful_refused_paused',
		'connectful_refused_stale_request',
		'connectful_refused_bad_signature',
		'connectful_refused_replayed',
		'connectful_refused_rate_limited',
	);

	/** Activation: tables and defaults only, no remote requests. */
	public static function activate() {
		self::create_tables();
		update_option( self::VERSION_OPTION, self::VERSION, false );
	}

	/** Deactivation: cached data goes; tables and settings stay until uninstall. */
	public static function deactivate() {
		foreach ( self::TRANSIENTS as $transient ) {
			delete_transient( $transient );
		}
	}

	/** Covers network activation and updates, where the activation hook does not run per site. */
	public static function maybe_upgrade() {
		$stored = get_option( self::VERSION_OPTION );
		if ( $stored === self::VERSION ) {
			return;
		}
		if ( $stored && version_compare( (string) $stored, '3', '<' ) ) {
			// 0.2 kept proposals in another shape. They were never applied, so they are dropped, not converted.
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Own table.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'connectful_changes' ) );
		}
		self::activate();
	}

	/** Drops tables and deletes options and transients of the current site. */
	public static function remove() {
		global $wpdb;
		foreach ( self::TABLES as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall drops the plugin's own table.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) );
		}
		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}
		self::deactivate();
	}

	/** Creates the three tables with dbDelta. */
	private static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}connectful_nonces (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  nonce_hash char(64) NOT NULL,
  created_at bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY nonce_hash (nonce_hash),
  KEY created_at (created_at)
) $charset;"
		);
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}connectful_changes (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  connection_id varchar(64) NOT NULL,
  op varchar(40) NOT NULL,
  area varchar(40) NOT NULL,
  target varchar(200) NOT NULL,
  title varchar(300) NOT NULL,
  status varchar(10) NOT NULL,
  undoable tinyint(1) NOT NULL DEFAULT 0,
  switches text DEFAULT NULL,
  args longtext DEFAULT NULL,
  before_state longtext DEFAULT NULL,
  after_state longtext DEFAULT NULL,
  result text DEFAULT NULL,
  note text DEFAULT NULL,
  origin varchar(20) NOT NULL DEFAULT 'assistant',
  created_at datetime NOT NULL,
  decided_at datetime DEFAULT NULL,
  decided_by bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY status (status),
  KEY connection_id (connection_id)
) $charset;"
		);
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}connectful_log (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  op varchar(40) NOT NULL,
  target_id bigint(20) unsigned DEFAULT NULL,
  outcome varchar(40) NOT NULL,
  PRIMARY KEY  (id)
) $charset;"
		);
	}
}
