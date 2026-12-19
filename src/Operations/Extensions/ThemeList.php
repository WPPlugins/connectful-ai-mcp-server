<?php
/**
 * Operation theme.list.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations\Extensions;

use Connectful\Connector\Operations\Arguments;
use Connectful\Connector\Operations\CallContext;
use Connectful\Connector\Operations\Operation;
use Connectful\Connector\Storage\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Installed themes with version, state, parent and a known update. */
class ThemeList implements Operation {

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		new Arguments( $args, array() );
		( new Permissions() )->demand( 'themes', 'read' );
		$updates = get_site_transient( 'update_themes' );
		$active  = get_stylesheet();
		$items   = array();
		foreach ( wp_get_themes() as $slug => $theme ) {
			$item = array(
				'slug'           => (string) $slug,
				'name'           => (string) $theme->get( 'Name' ),
				'version'        => (string) $theme->get( 'Version' ),
				'active'         => $slug === $active,
				'update_version' => is_object( $updates ) && isset( $updates->response[ $slug ]['new_version'] ) ? (string) $updates->response[ $slug ]['new_version'] : null,
			);
			if ( $theme->parent() ) {
				$item['parent'] = $theme->get_template();
			}
			$items[] = $item;
		}
		return array( 'items' => $items );
	}
}
