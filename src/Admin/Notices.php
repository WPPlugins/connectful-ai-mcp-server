<?php
/**
 * Result messages on the plugin page.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Fixed list: the URL only picks a key, never supplies text. Pausing needs no message: the card itself says so. */
class Notices {

	/** Prints the notice named in the URL, if it is known. */
	public static function show() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Selects a fixed message.
		$key  = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';
		$list = array(
			'connected'    => array( 'success', __( 'Connected.', 'connectful-ai-mcp-server' ) ),
			'cancelled'    => array( 'success', __( 'The pending connection was discarded.', 'connectful-ai-mcp-server' ) ),
			'disconnected' => array( 'success', __( 'Disconnected. AI access is closed.', 'connectful-ai-mcp-server' ) ),
			'expired'      => array( 'error', __( 'That connection request is no longer valid. Start again.', 'connectful-ai-mcp-server' ) ),
			'stale'        => array( 'error', __( 'It was edited after this change, so it was left as it is. For posts and pages, the revisions screen still has every version.', 'connectful-ai-mcp-server' ) ),
			'forbidden'    => array( 'error', __( 'This is not allowed with the current permissions.', 'connectful-ai-mcp-server' ) ),
			'failed'       => array( 'error', __( 'WordPress could not finish the change.', 'connectful-ai-mcp-server' ) ),
			'closed'       => array( 'error', __( 'The connection that asked for this change was removed, so it was not applied.', 'connectful-ai-mcp-server' ) ),
			'gone'         => array( 'error', __( 'This change was already handled.', 'connectful-ai-mcp-server' ) ),
		);
		if ( isset( $list[ $key ] ) ) {
			// Our own banner, the card's width: a WordPress .notice would be moved to the top and run full width.
			printf( '<div class="cf-notice is-%1$s" role="%2$s">%3$s</div>', esc_attr( $list[ $key ][0] ), esc_attr( 'error' === $list[ $key ][0] ? 'alert' : 'status' ), esc_html( $list[ $key ][1] ) );
		}
	}
}
