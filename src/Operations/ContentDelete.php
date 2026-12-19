<?php
/**
 * Operation content.delete.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Content\Access;
use Connectful\Connector\Content\ContentTypes;
use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Write\Plan;
use Connectful\Connector\Write\State;
use Connectful\Connector\Write\WriteOperation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Moves an item to the trash, or deletes it for good (irreversible). */
class ContentDelete extends WriteOperation {

	/** {@inheritDoc} */
	public function scope( array $args, CallContext $context ) {
		$post = Access::find( ContentUpdate::id( $args ) );
		if ( ContentTypes::MEDIA === $post->post_type ) {
			throw ApiError::invalid( 'Use media.delete for files.' );
		}
		$context->target_id = $post->ID;
		$plan               = new Plan( 'content.' . $post->post_type, array( 'delete' ) );
		$plan->irreversible = isset( $args['permanent'] ) && true === $args['permanent'];
		return $plan;
	}

	/** {@inheritDoc} */
	public function prepare( Plan $plan, array $args, CallContext $context ) {
		$input     = new Arguments( $args, array( 'id', 'permanent' ) );
		$post      = Access::post( $input->positive( 'id' ), 'write', $context->admin_id() );
		$permanent = $input->flag( 'permanent', false );
		if ( ! user_can( $context->admin_id(), 'delete_post', $post->ID ) ) {
			throw ApiError::not_allowed( 'The administrator who connected the site cannot delete this item.' );
		}
		$plan->target = $post->post_type . ' ' . $post->ID;
		$plan->title  = $post->post_title;
		$plan->before = State::read( array( self::status_cell( $post->ID ) ) );
		$plan->data   = array(
			'id'        => $post->ID,
			'permanent' => $permanent,
		);
	}

	/** {@inheritDoc} */
	public function apply( Plan $plan, CallContext $context ) {
		$id = $plan->data['id'];
		if ( $plan->data['permanent'] ) {
			if ( ! wp_delete_post( $id, true ) ) {
				throw new ApiError( 'internal_error', 500, 'The item could not be deleted.' );
			}
			return array(
				'after' => array(),
				'id'    => $id,
			);
		}
		if ( ! wp_trash_post( $id ) ) {
			throw new ApiError( 'internal_error', 500, 'The item could not be moved to the trash.' );
		}
		return array(
			'after' => State::read( array( self::status_cell( $id ) ) ),
			'id'    => $id,
		);
	}

	/**
	 * @param int $id Post id.
	 * @return array
	 */
	private static function status_cell( $id ) {
		return array(
			'k'     => 'post',
			'id'    => $id,
			'field' => 'status',
		);
	}
}
