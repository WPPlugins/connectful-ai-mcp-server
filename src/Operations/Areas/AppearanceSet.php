<?php
/**
 * Operation appearance.set.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations\Areas;

use Connectful\Connector\Areas\GlobalStyles;
use Connectful\Connector\Areas\Images;
use Connectful\Connector\Operations\Arguments;
use Connectful\Connector\Operations\CallContext;
use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Write\Plan;
use Connectful\Connector\Write\State;
use Connectful\Connector\Write\WriteOperation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Logo, icon and (block themes) global styles. */
class AppearanceSet extends WriteOperation {

	const KEYS = array( 'site_logo', 'site_icon', 'global_styles' );

	/** {@inheritDoc} */
	public function scope( array $args, CallContext $context ) {
		return new Plan( 'appearance' );
	}

	/** {@inheritDoc} */
	public function prepare( Plan $plan, array $args, CallContext $context ) {
		$input = new Arguments( $args, array_merge( array( 'revision_hash' ), self::KEYS ) );
		$hash  = $input->revision();
		$input->require_one( self::KEYS );
		$writes = array();
		if ( $input->has( 'site_logo' ) ) {
			$logo     = Images::check( $input->integer( 'site_logo', 0, PHP_INT_MAX ), 'site_logo' );
			$writes[] = array(
				'cell'   => array(
					'k'    => 'mod',
					'name' => 'custom_logo',
				),
				'exists' => 0 !== $logo,
				'value'  => 0 !== $logo ? $logo : null,
			);
		}
		if ( $input->has( 'site_icon' ) ) {
			$icon     = Images::check( $input->integer( 'site_icon', 0, PHP_INT_MAX ), 'site_icon' );
			$writes[] = array(
				'cell'   => array(
					'k'    => 'option',
					'name' => 'site_icon',
				),
				'exists' => true,
				'value'  => (string) $icon,
			);
		}
		$styles = $input->has( 'global_styles' ) ? GlobalStyles::clean( $input->raw( 'global_styles' ) ) : null;
		if ( ! hash_equals( AppearanceGet::hash(), $hash ) ) {
			throw ApiError::stale();
		}
		$plan->target = 'theme ' . get_stylesheet();
		$plan->title  = wp_strip_all_tags( (string) wp_get_theme()->get( 'Name' ) );
		$plan->writes = $writes;
		$plan->before = State::read( array_column( $writes, 'cell' ) );
		if ( null !== $styles ) {
			$plan->before['global_styles'] = GlobalStyles::read();
			$plan->writes['global_styles'] = $styles;
		}
		$plan->data = array( 'styles' => $styles );
	}

	/** {@inheritDoc} */
	public function apply( Plan $plan, CallContext $context ) {
		$cells = self::snapshots( $plan->writes );
		State::write( $cells );
		// sanitize_option() casts site_icon to an integer only in the cache; read what later requests will see.
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'site_icon', 'options' );
		$after = State::read( array_column( $cells, 'cell' ) );
		if ( null !== $plan->data['styles'] ) {
			GlobalStyles::write( $plan->data['styles'] );
			$after['global_styles'] = GlobalStyles::read();
		}
		return array( 'after' => $after );
	}

	/**
	 * @param array $state Snapshots plus an optional global_styles entry.
	 * @return array[] Only the State snapshots.
	 */
	private static function snapshots( array $state ) {
		return array_values(
			array_filter(
				$state,
				static function ( $entry ) {
					return is_array( $entry ) && isset( $entry['cell'] );
				}
			)
		);
	}
}
