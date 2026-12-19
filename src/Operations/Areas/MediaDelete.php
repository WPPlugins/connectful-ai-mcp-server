<?php
/**
 * Operation media.delete.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations\Areas;

use Connectful\Connector\Content\Access;
use Connectful\Connector\Operations\Arguments;
use Connectful\Connector\Operations\CallContext;
use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Write\Plan;
use Connectful\Connector\Write\WriteOperation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Deletes a file and its sizes for good. Needs the delete and irreversible switches. */
class MediaDelete extends WriteOperation {

	/** {@inheritDoc} */
	public function scope( array $args, CallContext $context ) {
		$file               = MediaUpdate::file( $args );
		$context->target_id = $file->ID;
		$plan               = new Plan( 'media', array( 'delete' ) );
		$plan->irreversible = true;
		return $plan;
	}

	/** {@inheritDoc} */
	public function prepare( Plan $plan, array $args, CallContext $context ) {
		$input = new Arguments( $args, array( 'id' ) );
		$file  = Access::post( $input->positive( 'id' ), 'write', $context->admin_id() );
		if ( ! user_can( $context->admin_id(), 'delete_post', $file->ID ) ) {
			throw ApiError::not_allowed( 'The administrator who connected the site cannot delete this file.' );
		}
		$plan->target = 'attachment ' . $file->ID;
		$plan->title  = $file->post_title;
		$plan->before = array(
			'file' => array(
				'title' => $file->post_title,
				'url'   => (string) wp_get_attachment_url( $file->ID ),
			),
		);
		$plan->data   = array( 'id' => $file->ID );
	}

	/** {@inheritDoc} */
	public function apply( Plan $plan, CallContext $context ) {
		if ( ! wp_delete_attachment( $plan->data['id'], true ) ) {
			throw new ApiError( 'internal_error', 500, 'The file could not be deleted.' );
		}
		return array(
			'after' => array(),
			'id'    => $plan->data['id'],
		);
	}
}
