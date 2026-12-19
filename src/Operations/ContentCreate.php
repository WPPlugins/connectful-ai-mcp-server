<?php
/**
 * Operation content.create.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Content\ContentTypes;
use Connectful\Connector\Content\Fields;
use Connectful\Connector\Content\Terms;
use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Write\Plan;
use Connectful\Connector\Write\PostWriter;
use Connectful\Connector\Write\State;
use Connectful\Connector\Write\WriteOperation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Creates an item, as a draft unless another status is asked for. Undo moves it to the trash. */
class ContentCreate extends WriteOperation {

	/** {@inheritDoc} */
	public function scope( array $args, CallContext $context ) {
		$type = isset( $args['type'] ) && is_string( $args['type'] ) ? $args['type'] : '';
		if ( ContentTypes::MEDIA === $type ) {
			throw ApiError::invalid( 'Use media.add for files.' );
		}
		if ( ! ContentTypes::is_offered( $type ) ) {
			throw ApiError::invalid( 'Bad argument: type.' );
		}
		return new Plan( 'content.' . $type );
	}

	/** {@inheritDoc} */
	public function prepare( Plan $plan, array $args, CallContext $context ) {
		$input = new Arguments( $args, array_merge( array( 'type' ), Fields::KEYS ) );
		$type  = $input->choice( 'type', array_keys( ContentTypes::offered() ) );
		if ( ! ContentTypes::user_can_create( $type, $context->admin_id() ) ) {
			throw ApiError::not_allowed( 'The administrator who connected the site cannot create this type.' );
		}
		$input->text( 'title', Fields::LIMITS['title'], true );
		$fields = Fields::read( $input, $type, null, $context->admin_id(), true );
		if ( ! isset( $fields['post']['content'] ) ) {
			$fields['post']['content'] = '';
		}
		if ( ! isset( $fields['post']['status'] ) ) {
			$fields['post']['status'] = 'draft';
		}
		$plan->target = $type . ' (new)';
		$plan->title  = $fields['post']['title'];
		$plan->data   = array(
			'type'   => $type,
			'fields' => $fields,
			'terms'  => $input->has( 'terms' ) ? $input->raw( 'terms' ) : null,
		);
		foreach ( $fields['post'] as $field => $value ) {
			$plan->writes[] = array(
				'cell'   => array(
					'k'     => 'post',
					'id'    => 0,
					'field' => $field,
				),
				'exists' => true,
				'value'  => $value,
			);
		}
	}

	/** {@inheritDoc} */
	public function apply( Plan $plan, CallContext $context ) {
		$fields = $plan->data['fields'];
		$post   = array(
			'post_type'   => $plan->data['type'],
			'post_author' => $context->admin_id(),
		);
		foreach ( $fields['post'] as $field => $value ) {
			$post[ State::column( $field ) ] = $value;
		}
		if ( isset( $fields['post']['date'] ) ) {
			$post['post_date_gmt'] = get_gmt_from_date( $fields['post']['date'] );
		}
		$id    = PostWriter::insert( $post );
		$cells = array();
		foreach ( array( 'title', 'content', 'excerpt', 'status', 'name', 'parent', 'menu_order' ) as $field ) {
			$cells[] = array(
				'k'     => 'post',
				'id'    => $id,
				'field' => $field,
			);
		}
		if ( null !== $plan->data['terms'] ) {
			foreach ( Terms::resolve( $plan->data['type'], $plan->data['terms'], false ) as $taxonomy => $ids ) {
				wp_set_object_terms( $id, $ids, $taxonomy );
				$cells[] = array(
					'k'        => 'terms',
					'id'       => $id,
					'taxonomy' => $taxonomy,
				);
			}
		}
		if ( $fields['featured'] ) {
			set_post_thumbnail( $id, $fields['featured'] );
			$cells[] = array(
				'k'   => 'meta',
				'id'  => $id,
				'key' => '_thumbnail_id',
			);
		}
		$context->target_id = $id;
		clean_post_cache( $id );
		return array(
			'after' => State::read( $cells ),
			'id'    => $id,
			'url'   => (string) get_permalink( $id ),
		);
	}
}
