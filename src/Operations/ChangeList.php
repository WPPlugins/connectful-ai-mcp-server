<?php
/**
 * Operation change.list.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Storage\History;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** This connection's changes, only in areas it may still read. */
class ChangeList implements Operation {

	const PER_PAGE = 20;

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		$input  = new Arguments( $args, array( 'status', 'page' ) );
		$status = $input->choice( 'status', array_merge( array( '' ), History::STATUSES ), '' );
		$page   = $input->positive( 'page', 1, 10000 );

		list( $rows, $total ) = ( new History() )->for_connection( $context->connection_id(), $status, ChangeShape::readable_areas(), $page, self::PER_PAGE );
		return array(
			'items'    => array_map( array( ChangeShape::class, 'of' ), $rows ),
			'page'     => $page,
			'per_page' => self::PER_PAGE,
			'total'    => $total,
		);
	}
}
