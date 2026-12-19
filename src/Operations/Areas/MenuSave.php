<?php
/**
 * Operation menu.save.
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

/** Creates a menu, or renames it, replaces its items and its locations. Undo writes the old menu back. */
class MenuSave extends WriteOperation {

	/** {@inheritDoc} */
	public function scope( array $args, CallContext $context ) {
		return new Plan( 'menus' );
	}

	/** {@inheritDoc} */
	public function prepare( Plan $plan, array $args, CallContext $context ) {
		$input = new Arguments( $args, array( 'id', 'revision_hash', 'name', 'items', 'locations' ) );
		$id    = $input->has( 'id' ) ? $input->positive( 'id' ) : 0;
		$state = null;
		if ( $id ) {
			$state = MenuTree::state( $id );
			$hash  = $input->revision();
			$input->require_one( array( 'name', 'items', 'locations' ) );
			if ( ! hash_equals( MenuTree::hash( $state ), $hash ) ) {
				throw ApiError::stale();
			}
		} elseif ( $input->has( 'revision_hash' ) ) {
			throw ApiError::invalid( 'revision_hash belongs to an existing menu (id).' );
		}
		$name = null;
		if ( $input->has( 'name' ) || ! $id ) {
			$name = sanitize_text_field( (string) $input->text( 'name', 200, true ) );
			$menu = $id ? wp_get_nav_menu_object( $id ) : false;
			\Connectful\Connector\Content\CodeGuard::demand( $name, $menu ? (string) $menu->name : '', 'name' );
			$same = '' === $name ? false : wp_get_nav_menu_object( $name );
			if ( '' === $name || ( $same && (int) $same->term_id !== $id ) ) {
				throw ApiError::value( 'name', 'Give a name no other menu uses.' );
			}
		}
		$count     = 0;
		$items     = $input->has( 'items' ) ? MenuTree::clean( $input->raw( 'items' ), 'items', 1, $count, $id ? MenuTree::links( $id ) : array() ) : null;
		$locations = $input->has( 'locations' ) ? MenuTree::clean_locations( $input->raw( 'locations' ) ) : null;

		$plan->target = $id ? 'menu ' . $id : 'menu (new)';
		$plan->title  = null !== $name ? $name : $state['name'];
		$plan->before = $state ? array( 'menu' => $state ) : array();
		$planned      = array();
		foreach ( array(
			'name'      => $name,
			'items'     => $items,
			'locations' => $locations,
		) as $key => $value ) {
			if ( null !== $value ) {
				$planned[ $key ] = $value;
			}
		}
		$plan->writes = array( 'menu' => $planned );
		$plan->data   = array(
			'id'        => $id,
			'name'      => $name,
			'items'     => $items,
			'locations' => $locations,
		);
	}

	/** {@inheritDoc} */
	public function apply( Plan $plan, CallContext $context ) {
		$data = $plan->data;
		$id   = $data['id'];
		if ( ! $id ) {
			$id = wp_create_nav_menu( $data['name'] );
			if ( is_wp_error( $id ) ) {
				throw ApiError::value( 'name', 'WordPress could not create a menu with this name.' );
			}
			$id = (int) $id;
		} elseif ( null !== $data['name'] && MenuTree::menu( $id )->name !== $data['name'] ) {
			$saved = wp_update_nav_menu_object( $id, wp_slash( array( 'menu-name' => $data['name'] ) ) );
			if ( is_wp_error( $saved ) ) {
				throw ApiError::value( 'name', 'WordPress could not rename the menu.' );
			}
		}
		if ( null !== $data['items'] ) {
			MenuTree::write( $id, $data['items'] );
		}
		if ( null !== $data['locations'] ) {
			MenuTree::set_locations( $id, $data['locations'] );
		}
		$context->target_id = $id;
		return array(
			'after' => array( 'menu' => MenuTree::state( $id ) ),
			'id'    => $id,
		);
	}
}
