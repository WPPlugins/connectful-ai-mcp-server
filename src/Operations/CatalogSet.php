<?php
/**
 * Operation catalog.set.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Panel\CatalogValidator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The server pushes the list of data sources; it is validated strictly and only ever shown as data. */
class CatalogSet implements Operation {

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		new Arguments( $args, array( 'catalog' ) );
		$catalog = ( new CatalogValidator() )->validate( isset( $args['catalog'] ) ? $args['catalog'] : null );
		update_option( 'connectful_catalog', $catalog, false );
		return array( 'ok' => true );
	}
}
