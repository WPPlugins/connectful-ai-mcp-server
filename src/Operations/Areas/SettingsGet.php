<?php
/**
 * Operation settings.get.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations\Areas;

use Connectful\Connector\Areas\SettingsList;
use Connectful\Connector\Operations\Arguments;
use Connectful\Connector\Operations\CallContext;
use Connectful\Connector\Operations\Operation;
use Connectful\Connector\Storage\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The plugin's closed list of core settings with types and current values. */
class SettingsGet implements Operation {

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		new Arguments( $args, array() );
		( new Permissions() )->demand( 'settings', 'read' );
		return array(
			'fields'        => SettingsList::fields(),
			'revision_hash' => SettingsList::hash(),
		);
	}
}
