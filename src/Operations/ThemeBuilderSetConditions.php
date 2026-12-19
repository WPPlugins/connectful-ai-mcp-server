<?php
/**
 * Operation theme_builder.set_conditions.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Areas\ThemeBuilder;
use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Write\Plan;
use Connectful\Connector\Write\WriteOperation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Replaces the display conditions of one theme-builder template (Elementor Pro or Divi).
 * Not yet verified on a real site. Not undoable: Divi's conditions are multi-row meta State cannot hold.
 */
class ThemeBuilderSetConditions extends WriteOperation {

	/** {@inheritDoc} */
	public function scope( array $args, CallContext $context ) {
		if ( ! isset( $args['id'] ) || ! is_int( $args['id'] ) || $args['id'] < 1 ) {
			throw ApiError::invalid( 'Bad argument: id.' );
		}
		$context->target_id = $args['id'];
		return new Plan( 'appearance' );
	}

	/** {@inheritDoc} */
	public function prepare( Plan $plan, array $args, CallContext $context ) {
		$input   = new Arguments( $args, array( 'id', 'conditions' ) );
		$id      = $input->positive( 'id' );
		$builder = ThemeBuilder::builder();
		if ( ! $builder ) {
			throw ApiError::unsupported( 'Neither Elementor Pro nor Divi\'s theme builder is active on this site.' );
		}
		if ( ! $input->has( 'conditions' ) ) {
			throw ApiError::invalid( 'Bad argument: conditions.' );
		}
		$post = ThemeBuilder::template( $builder, $id );
		if ( ! user_can( $context->admin_id(), 'edit_post', $post->ID ) ) {
			throw ApiError::not_allowed( 'The administrator who connected the site cannot edit this template.' );
		}
		$new = ThemeBuilder::validate( $builder, $input->raw( 'conditions' ) );
		$old = ThemeBuilder::conditions( $builder, $post->ID );
		$a   = $old;
		$b   = $new;
		sort( $a );
		sort( $b );
		if ( $a === $b ) {
			throw ApiError::invalid( 'Nothing to change: the template already has these conditions.' );
		}
		$plan->undoable = false;
		$plan->target   = $post->post_type . ' ' . $post->ID;
		$plan->title    = wp_strip_all_tags( (string) $post->post_title );
		$plan->before   = array( 'conditions' => $old );
		$plan->writes   = array( 'conditions' => $new );
		$plan->data     = array(
			'builder'    => $builder,
			'id'         => (int) $post->ID,
			'conditions' => $new,
		);
	}

	/** {@inheritDoc} */
	public function apply( Plan $plan, CallContext $context ) {
		$builder = $plan->data['builder'];
		$id      = $plan->data['id'];
		ThemeBuilder::save( $builder, $id, $plan->data['conditions'] );
		return array(
			'after' => array( 'conditions' => ThemeBuilder::conditions( $builder, $id ) ),
			'id'    => $id,
		);
	}
}
