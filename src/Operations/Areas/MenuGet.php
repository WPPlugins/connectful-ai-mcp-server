<?php
/**
 * Operation menu.get.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations\Areas;

use Connectful\Connector\Areas\MenuTree;
use Connectful\Connector\Operations\Arguments;
use Connectful\Connector\Operations\CallContext;
use Connectful\Connector\Operations\Operation;
use Connectful\Connector\Storage\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** One menu as a tree. Links to hidden content show neither its title nor its address. */
class MenuGet implements Operation {

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		$input = new Arguments( $args, array( 'id' ) );
		$id    = $input->positive( 'id' );
		( new Permissions() )->demand( 'menus', 'read' );
		$state                  = MenuTree::state( $id );
		$state['revision_hash'] = MenuTree::hash( $state );
		return $state;
	}
}
