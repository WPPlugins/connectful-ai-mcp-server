<?php
/**
 * Operation menu.list.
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

/** Every navigation menu and every menu location of the active theme. */
class MenuList implements Operation {

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		new Arguments( $args, array() );
		( new Permissions() )->demand( 'menus', 'read' );
		$menus = array();
		foreach ( wp_get_nav_menus() as $menu ) {
			$menus[] = array(
				'id'          => (int) $menu->term_id,
				'name'        => $menu->name,
				'items_count' => (int) $menu->count,
				'locations'   => MenuTree::locations_of( (int) $menu->term_id ),
			);
		}
		$assigned  = (array) get_nav_menu_locations();
		$locations = array();
		foreach ( get_registered_nav_menus() as $key => $label ) {
			$id          = isset( $assigned[ $key ] ) ? (int) $assigned[ $key ] : 0;
			$locations[] = array(
				'key'     => (string) $key,
				'label'   => wp_strip_all_tags( (string) $label ),
				'menu_id' => $id && wp_get_nav_menu_object( $id ) ? $id : null,
			);
		}
		return array(
			'menus'       => $menus,
			'locations'   => $locations,
			'block_theme' => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(),
		);
	}
}
