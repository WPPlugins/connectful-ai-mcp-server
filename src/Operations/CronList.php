<?php
/**
 * Operation cron.list.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Storage\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Scheduled events: hook, next run, schedule. Arguments are counted, never shown (they can hold private data). */
class CronList implements Operation {

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		new Arguments( $args, array() );
		( new Permissions() )->demand( 'settings', 'read' );
		$events = array();
		foreach ( (array) _get_cron_array() as $time => $hooks ) {
			foreach ( (array) $hooks as $hook => $instances ) {
				foreach ( (array) $instances as $event ) {
					$events[] = array(
						'hook'       => (string) $hook,
						'next_run'   => gmdate( 'Y-m-d\TH:i:s\Z', (int) $time ),
						'schedule'   => empty( $event['schedule'] ) ? null : (string) $event['schedule'],
						'args_count' => isset( $event['args'] ) ? count( (array) $event['args'] ) : 0,
					);
				}
			}
		}
		return array( 'events' => array_slice( $events, 0, 1000 ) );
	}

}
