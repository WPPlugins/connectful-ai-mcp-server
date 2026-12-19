<?php
/**
 * Operation blocks.validate.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Content\BlockValidator;
use Connectful\Connector\Storage\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Dry run of the block checks every write makes: nothing is saved. */
class BlocksValidate implements Operation {

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		$input   = new Arguments( $args, array( 'content' ) );
		$content = (string) $input->text( 'content', 200000, true );
		( new Permissions() )->demand( 'full', 'read' );
		$problems = BlockValidator::problems( $content );
		return array(
			'valid'        => ! $problems,
			'block_markup' => false !== strpos( $content, '<!-- wp:' ) || false !== strpos( $content, '<!-- /wp:' ),
			'problems'     => $problems,
		);
	}
}
