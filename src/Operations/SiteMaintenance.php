<?php
/**
 * Base of the site maintenance operations: one tidy-up step, recorded like any change.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Write\Plan;
use Connectful\Connector\Write\WriteOperation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Housekeeping writes: nothing to undo, recorded in History like any other change. Area settings. */
abstract class SiteMaintenance extends WriteOperation {

	/** @return string[] What was flushed. */
	abstract protected function flush();

	/** @return string Target label. */
	abstract protected function label();

	/** {@inheritDoc} */
	public function scope( array $args, CallContext $context ) {
		return new Plan( 'settings' );
	}

	/** {@inheritDoc} */
	public function prepare( Plan $plan, array $args, CallContext $context ) {
		new Arguments( $args, array() );
		$plan->undoable = false;
		$plan->target   = $this->label();
		$plan->title    = $this->label();
	}

	/** {@inheritDoc} */
	public function apply( Plan $plan, CallContext $context ) {
		$flushed = $this->flush();
		return array(
			'after' => array( 'flushed' => $flushed ),
			'extra' => array( 'flushed' => $flushed ),
		);
	}
}
