<?php
/**
 * Activity tab.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Admin;

use Connectful\Connector\Storage\AuditLog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Newest 500 events: time, what, item, result. No content is ever stored here. */
class ActivityScreen {

	/** Prints the log. */
	public function render() {
		$events = ( new AuditLog() )->all();
		printf( '<a class="connectful-back" href="%s">%s</a><h2>%s</h2><p class="connectful-note">%s</p>', esc_url( Links::tab( 'connection' ) ), esc_html__( 'Back', 'connectful-ai-mcp-server' ), esc_html__( 'Technical log', 'connectful-ai-mcp-server' ), esc_html__( 'Every request to this site, newest first. Content is never stored here.', 'connectful-ai-mcp-server' ) );
		if ( ! $events ) {
			printf( '<p>%s</p>', esc_html__( 'Nothing has happened yet.', 'connectful-ai-mcp-server' ) );
			return;
		}
		printf(
			'<div class="connectful-table-wrap"><table class="widefat striped connectful-table"><thead><tr><th>%s</th><th>%s</th><th>%s</th><th>%s</th></tr></thead><tbody>',
			esc_html__( 'Time', 'connectful-ai-mcp-server' ),
			esc_html__( 'Action', 'connectful-ai-mcp-server' ),
			esc_html__( 'Item', 'connectful-ai-mcp-server' ),
			esc_html__( 'Result', 'connectful-ai-mcp-server' )
		);
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		foreach ( $events as $event ) {
			printf(
				'<tr><td>%s</td><td><code>%s</code></td><td>',
				esc_html( wp_date( $format, strtotime( $event->created_at . ' UTC' ) ) ),
				esc_html( $event->op )
			);
			$this->item( (int) $event->target_id );
			printf( '</td><td>%s</td></tr>', esc_html( 'ok' === $event->outcome ? __( 'OK', 'connectful-ai-mcp-server' ) : $event->outcome ) );
		}
		echo '</tbody></table></div>';
	}

	/** @param int $id Post id or 0. */
	private function item( $id ) {
		if ( ! $id ) {
			return;
		}
		$link = get_edit_post_link( $id );
		if ( $link ) {
			printf( '<a href="%s">#%d</a>', esc_url( $link ), (int) $id );
			return;
		}
		printf( '#%d', (int) $id );
	}
}
