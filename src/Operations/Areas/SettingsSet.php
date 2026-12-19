<?php
/**
 * Operation settings.set.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations\Areas;

use Connectful\Connector\Areas\SettingsList;
use Connectful\Connector\Operations\Arguments;
use Connectful\Connector\Operations\CallContext;
use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Write\Plan;
use Connectful\Connector\Write\State;
use Connectful\Connector\Write\WriteOperation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Changes settings of the closed list; every value is checked against its type first. */
class SettingsSet extends WriteOperation {

	/** {@inheritDoc} */
	public function scope( array $args, CallContext $context ) {
		return new Plan( 'settings' );
	}

	/** {@inheritDoc} */
	public function prepare( Plan $plan, array $args, CallContext $context ) {
		$input  = new Arguments( $args, array( 'values', 'revision_hash' ) );
		$hash   = $input->revision();
		$values = $input->raw( 'values' );
		if ( ! is_array( $values ) || ! $values || array_values( $values ) === $values ) {
			throw ApiError::invalid( 'Bad argument: values.' );
		}
		$clean = array();
		foreach ( $values as $key => $value ) {
			$clean[ (string) $key ] = SettingsList::clean( (string) $key, $value );
		}
		if ( ! hash_equals( SettingsList::hash(), $hash ) ) {
			throw ApiError::stale();
		}
		foreach ( $clean as $key => $value ) {
			$cell    = array(
				'k'    => 'option',
				'name' => $key,
			);
			$current = State::read( array( $cell ) )[0];
			if ( $current['exists'] && (string) $current['value'] === $value ) {
				continue;
			}
			$plan->writes[] = array(
				'cell'   => $cell,
				'exists' => true,
				'value'  => $value,
			);
		}
		if ( ! $plan->writes ) {
			throw ApiError::invalid( 'Nothing to change: every value is already the same.' );
		}
		$plan->target = 'settings';
		$plan->title  = implode( ', ', array_column( array_column( $plan->writes, 'cell' ), 'name' ) );
		$plan->before = State::read( array_column( $plan->writes, 'cell' ) );
	}

	/** {@inheritDoc} */
	public function apply( Plan $plan, CallContext $context ) {
		State::write( $plan->writes );
		// sanitize_option() casts some values (posts_per_page to int) only in the cache; later requests read the
		// stored string. Read the stored form, or undo would always see the setting as changed.
		wp_cache_delete( 'alloptions', 'options' );
		foreach ( array_column( array_column( $plan->writes, 'cell' ), 'name' ) as $name ) {
			wp_cache_delete( $name, 'options' );
		}
		return array( 'after' => State::read( array_column( $plan->writes, 'cell' ) ) );
	}
}
