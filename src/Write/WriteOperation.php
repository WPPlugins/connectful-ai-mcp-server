<?php
/**
 * Base of every operation that changes the site.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Write;

use Connectful\Connector\Operations\CallContext;
use Connectful\Connector\Operations\Operation;
use Connectful\Connector\Rest\ApiError;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A write runs in Pipeline: scope (area, switches) -> permission and switches -> prepare (arguments, revision
 * hash, snapshot) -> confirm_irreversible -> queue (ask first) or apply -> history.
 */
abstract class WriteOperation implements Operation {

	/** Keys every write accepts besides its own. */
	const COMMON = array( 'note', 'accept_irreversible' );

	/** {@inheritDoc} */
	final public function run( array $args, CallContext $context ) {
		return ( new Pipeline() )->run( $this, $args, $context );
	}

	/**
	 * Decides area and switches. May look up an id to learn its type; reads nothing else.
	 *
	 * @param array       $args    Own arguments (common keys removed).
	 * @param CallContext $context Call.
	 * @return Plan
	 * @throws ApiError not_found or invalid_request.
	 */
	abstract public function scope( array $args, CallContext $context );

	/**
	 * Validates the arguments, checks the revision hash and fills target, title, before and writes.
	 *
	 * @param Plan        $plan    From scope().
	 * @param array       $args    Own arguments.
	 * @param CallContext $context Call.
	 * @throws ApiError On any refusal.
	 */
	abstract public function prepare( Plan $plan, array $args, CallContext $context );

	/**
	 * Default: writes the planned snapshots.
	 *
	 * @param Plan        $plan    Prepared plan.
	 * @param CallContext $context Call.
	 * @return array{after: array, id?: int, url?: string}
	 */
	public function apply( Plan $plan, CallContext $context ) {
		State::write( $plan->writes );
		return array( 'after' => State::read( array_column( $plan->writes, 'cell' ) ) );
	}
}
