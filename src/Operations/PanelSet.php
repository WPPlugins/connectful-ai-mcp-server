<?php
/**
 * Operation panel.set.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Panel\PanelValidator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The server pushes display-only data; it is validated strictly and only ever printed as text. */
class PanelSet implements Operation {

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		new Arguments( $args, array( 'panel' ) );
		$panel = ( new PanelValidator() )->validate( isset( $args['panel'] ) ? $args['panel'] : null );
		update_option( 'connectful_panel', $panel, false );
		return array( 'ok' => true );
	}
}
