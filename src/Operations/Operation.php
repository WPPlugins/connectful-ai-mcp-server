<?php
/**
 * Operation contract.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** One entry of the closed operation list. */
interface Operation {

	/**
	 * @param array       $args    Raw args object.
	 * @param CallContext $context Connection and log target.
	 * @return array Value of "result".
	 * @throws \Connectful\Connector\Rest\ApiError On refusal.
	 */
	public function run( array $args, CallContext $context );
}
