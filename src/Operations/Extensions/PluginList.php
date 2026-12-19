<?php
/**
 * Operation plugin.list.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations\Extensions;

use Connectful\Connector\Extensions\Installed;
use Connectful\Connector\Operations\Arguments;
use Connectful\Connector\Operations\CallContext;
use Connectful\Connector\Operations\Operation;
use Connectful\Connector\Storage\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Installed plugins with version, state and a known update. */
class PluginList implements Operation {

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		new Arguments( $args, array() );
		( new Permissions() )->demand( 'plugins', 'read' );
		$updates = get_site_transient( 'update_plugins' );
		$items   = array();
		foreach ( Installed::plugins() as $slug => $plugin ) {
			$update  = is_object( $updates ) && isset( $updates->response[ $plugin['file'] ]->new_version ) ? $updates->response[ $plugin['file'] ]->new_version : null;
			$items[] = array(
				'slug'           => $slug,
				'name'           => $plugin['name'],
				'version'        => $plugin['version'],
				'active'         => is_plugin_active( $plugin['file'] ),
				'update_version' => null === $update ? null : (string) $update,
			);
		}
		return array( 'items' => $items );
	}
}
