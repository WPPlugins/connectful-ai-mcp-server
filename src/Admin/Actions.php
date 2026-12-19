<?php
/**
 * Form handlers.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Admin;

use Connectful\Connector\Config\Product;
use Connectful\Connector\Connection\ConnectionStore;
use Connectful\Connector\Connection\PairingCode;
use Connectful\Connector\Connection\ServerNotifier;
use Connectful\Connector\Storage\AuditLog;
use Connectful\Connector\Storage\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Every action requires manage_options and its own nonce before anything else happens. */
class Actions {

	// Permissions, presets and data sources are set on connectful.ai (permissions.set); no local form posts them.
	const NAMES = array( 'connect', 'confirm', 'cancel', 'disconnect', 'pause', 'quick_pause' );

	/** Hooks admin-post handlers (logged-in users only). */
	public function register() {
		foreach ( self::NAMES as $name ) {
			add_action( 'admin_post_connectful_' . $name, array( $this, $name ) );
		}
	}

	/** Creates the one-time code and sends the browser to the server. */
	public function connect() {
		$this->guard( 'connectful_connect' );
		$query = http_build_query(
			array(
				'site'   => home_url(),
				'rest'   => rest_url(),
				'code'   => ( new PairingCode() )->issue( get_current_user_id() ),
				'return' => admin_url( 'admin.php?page=' . Product::ADMIN_PAGE ),
			),
			'',
			'&'
		);
		( new AuditLog() )->record( 'connect started' );
		add_filter(
			'allowed_redirect_hosts',
			static function ( $hosts ) {
				$hosts[] = wp_parse_url( Product::server_url(), PHP_URL_HOST );
				return $hosts;
			}
		);
		wp_safe_redirect( Product::server_url() . '/connect/wordpress?' . $query );
		exit;
	}

	/** Activates the pending connection the admin is looking at. */
	public function confirm() {
		$id = $this->posted( 'connection_id' );
		$this->guard( 'connectful_confirm_' . $id );
		$store   = new ConnectionStore();
		$pending = $store->pending();
		if ( ! $pending || ! hash_equals( $pending['connection_id'], $id ) || get_current_user_id() !== (int) $pending['admin_id'] ) {
			$this->back( 'connection', 'expired' );
		}
		$previous = $store->active();
		$store->activate_pending();
		( new AuditLog() )->record( 'connected' );
		$notifier = new ServerNotifier();
		if ( $previous && $previous['connection_id'] !== $id ) {
			$notifier->disconnected( $previous['connection_id'] );
		}
		$notifier->confirmed( $id );
		$this->back( 'connection', 'connected' );
	}

	/** Drops a pending connection. */
	public function cancel() {
		$this->guard( 'connectful_cancel' );
		( new ConnectionStore() )->clear_pending();
		( new AuditLog() )->record( 'pairing cancelled' );
		$this->back( 'connection', 'cancelled' );
	}

	/** Deletes the key at once, then tells the server (best effort). */
	public function disconnect() {
		$this->guard( 'connectful_disconnect' );
		$store  = new ConnectionStore();
		$active = $store->active();
		$store->clear();
		( new AuditLog() )->record( 'disconnected' );
		if ( $active ) {
			( new ServerNotifier() )->disconnected( $active['connection_id'] );
		}
		$this->back( 'connection', 'disconnected' );
	}

	/** Pauses or resumes all AI access. */
	public function pause() {
		$this->guard( 'connectful_pause' );
		$paused = '1' === $this->posted( 'paused' );
		( new Settings() )->set_paused( $paused );
		( new AuditLog() )->record( $paused ? 'paused' : 'resumed' );
		$this->back( 'connection', $paused ? 'paused' : 'resumed' );
	}

	/** Pause or resume from the toolbar link, then back to the page the person was on. */
	public function quick_pause() {
		$this->guard( 'connectful_pause' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified by guard().
		$paused = isset( $_GET['paused'] ) && '1' === sanitize_key( wp_unslash( $_GET['paused'] ) );
		( new Settings() )->set_paused( $paused );
		( new AuditLog() )->record( $paused ? 'paused' : 'resumed' );
		$back = wp_get_referer();
		if ( ! $back || false !== strpos( $back, 'admin.php?page=' . Product::ADMIN_PAGE ) ) {
			$this->back( 'connection', $paused ? 'paused' : 'resumed' );
		}
		wp_safe_redirect( $back );
		exit;
	}

	/** @param string $nonce_action Nonce bound to this action (and item). */
	private function guard( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'connectful-ai-mcp-server' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce_action );
	}

	/**
	 * Read before the nonce check only to build the nonce action name; nothing is changed with it until guard().
	 *
	 * @param string $name Field.
	 * @return string
	 */
	private function posted( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by guard() before any effect.
		return isset( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
	}

	/**
	 * @param string $tab     Tab to return to.
	 * @param string $message Message key.
	 */
	private function back( $tab, $message ) {
		$query = array(
			'page'   => Product::ADMIN_PAGE,
			'tab'    => $tab,
			'notice' => $message,
		);
		wp_safe_redirect( add_query_arg( $query, admin_url( 'admin.php' ) ) );
		exit;
	}
}
