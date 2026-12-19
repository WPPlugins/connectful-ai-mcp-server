<?php
/**
 * Small JSON answers for the admin screen.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Admin;

use Connectful\Connector\Connection\ConnectionStore;
use Connectful\Connector\Connection\ServerNotifier;
use Connectful\Connector\Doctor\ConnectionDoctor;
use Connectful\Connector\Storage\AuditLog;
use Connectful\Connector\Storage\Permissions;
use Connectful\Connector\Storage\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Every answer needs manage_options and the screen nonce. Only access() changes something: this site's own permissions. */
class Ajax {

	const NONCE = 'connectful_admin_ajax';

	/** Hooks the handlers (logged-in users only). */
	public function register() {
		add_action( 'wp_ajax_connectful_check', array( $this, 'check' ) );
		add_action( 'wp_ajax_connectful_access', array( $this, 'access' ) );
	}

	/** Readiness checks; only the ones that are not fine are sent. */
	public function check() {
		$this->guard();
		$doctor = new ConnectionDoctor();
		$checks = $doctor->checks();
		// Once connected, pairing has shown the site is reachable: warnings are noise, only blockers are worth showing.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by guard().
		$quiet    = isset( $_POST['mode'] ) && 'connected' === sanitize_key( wp_unslash( $_POST['mode'] ) );
		$problems = array_values(
			array_filter(
				$checks,
				static function ( $check ) use ( $quiet ) {
					return $quiet ? 'blocker' === $check['result'] : 'ok' !== $check['result'];
				}
			)
		);
		wp_send_json_success(
			array(
				'blocks'   => $doctor->blocks( $checks ),
				'problems' => $problems,
				'ready'    => __( 'Your site is ready to connect.', 'connectful-ai-mcp-server' ),
				'heading'  => $doctor->blocks( $checks ) ? __( 'Fix this first, then check again', 'connectful-ai-mcp-server' ) : __( 'This may stop the connection', 'connectful-ai-mcp-server' ),
			)
		);
	}

	/**
	 * Changes the access preset or the "Skip all approvals" switch on this site, then tells connectful.ai,
	 * which reads the new state back with a signed site.info (contract: /api/wordpress/access-changed).
	 */
	public function access() {
		$this->guard();
		$active = ( new ConnectionStore() )->active();
		if ( ! $active ) {
			wp_send_json_error( array( 'message' => __( 'This site is not connected.', 'connectful-ai-mcp-server' ) ), 409 );
		}
		$permissions = new Permissions();
		$labels      = array(
			'view' => __( 'View only', 'connectful-ai-mcp-server' ),
			'edit' => __( 'Edit content', 'connectful-ai-mcp-server' ),
			'full' => __( 'Full access', 'connectful-ai-mcp-server' ),
		);
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by guard().
		$preset = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '';
		$skip   = isset( $_POST['skip_approvals'] ) ? sanitize_key( wp_unslash( $_POST['skip_approvals'] ) ) : '';
		// phpcs:enable
		if ( '' !== $preset ) {
			if ( ! isset( $labels[ $preset ] ) || ! $permissions->apply_preset( $preset ) ) {
				wp_send_json_error( array( 'message' => __( 'That access level is not available.', 'connectful-ai-mcp-server' ) ), 400 );
			}
			/* translators: %s: access level, for example "Edit content". */
			$message = sprintf( __( 'Access changed to %s.', 'connectful-ai-mcp-server' ), $labels[ $preset ] );
		} elseif ( in_array( $skip, array( '0', '1' ), true ) ) {
			$permissions = new Permissions();
			$state       = $permissions->state();
			$switches    = $state['switches'];
			$switches['skip_approvals'] = '1' === $skip;
			$switches['ask_first']      = false;
			$permissions->save( $state['content'], $state['areas'], $switches );
			$message = '1' === $skip ? __( 'Approvals are off. Changes apply right away.', 'connectful-ai-mcp-server' ) : __( 'Approvals are on. Risky changes wait for you.', 'connectful-ai-mcp-server' );
		} else {
			wp_send_json_error( array( 'message' => __( 'Nothing to change.', 'connectful-ai-mcp-server' ) ), 400 );
		}
		( new AuditLog() )->record( 'permissions changed' );
		( new ServerNotifier() )->access_changed( $active['connection_id'] );
		$now = new Permissions();
		wp_send_json_success(
			array(
				'preset'         => $now->preset(),
				'skip_approvals' => $now->switched_on( 'skip_approvals' ),
				'message'        => $message,
			)
		);
	}

	/** Capability and nonce. */
	private function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( self::NONCE, 'nonce' );
	}
}
