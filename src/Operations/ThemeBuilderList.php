<?php
/**
 * Operation theme_builder.list.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Areas\ThemeBuilder;
use Connectful\Connector\Storage\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Theme-builder templates and their display conditions (Elementor Pro or Divi). Not yet verified on a real site.
 */
class ThemeBuilderList implements Operation {

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		new Arguments( $args, array() );
		( new Permissions() )->demand( 'appearance', 'read' );
		$builder = ThemeBuilder::builder();
		return array(
			'builder'   => $builder,
			'templates' => $builder ? ThemeBuilder::templates( $builder ) : array(),
		);
	}
}
