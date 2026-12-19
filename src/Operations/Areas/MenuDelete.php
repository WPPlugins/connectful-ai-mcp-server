<?php
/**
 * Operation menu.delete.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations\Areas;

use Connectful\Connector\Areas\MenuTree;
use Connectful\Connector\Operations\Arguments;
use Connectful\Connector\Operations\CallContext;
use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Write\Plan;
use Connectful\Connector\Write\WriteOperation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Deletes a menu. Needs the delete switch; undo builds it again (with new item ids). */
class MenuDelete extends WriteOperation {

	/** {@inheritDoc} */
	public function scope( array $args, CallContext $context ) {
		return new Plan( 'menus', array( 'delete' ) );
	}

	/** {@inheritDoc} */
	public function prepare( Plan $plan, array $args, CallContext $context ) {
		$input        = new Arguments( $args, array( 'id' ) );
		$state        = MenuTree::state( $input->positive( 'id' ) );
		$plan->target = 'menu ' . $state['id'];
		$plan->title  = $state['name'];
		$plan->before = array( 'menu' => $state );
		$plan->data   = array( 'id' => $state['id'] );
	}

	/** {@inheritDoc} */
	public function apply( Plan $plan, CallContext $context ) {
		$deleted = wp_delete_nav_menu( $plan->data['id'] );
		if ( ! $deleted || is_wp_error( $deleted ) ) {
			throw new ApiError( 'internal_error', 500, 'The menu could not be deleted.' );
		}
		return array(
			'after' => array(),
			'id'    => $plan->data['id'],
		);
	}
}
