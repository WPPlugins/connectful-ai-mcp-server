<?php
/**
 * Operation content.update.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Content\Access;
use Connectful\Connector\Content\ContentTypes;
use Connectful\Connector\Content\Fields;
use Connectful\Connector\Content\Revision;
use Connectful\Connector\Content\Terms;
use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Write\Plan;
use Connectful\Connector\Write\State;
use Connectful\Connector\Write\WriteOperation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Changes fields of an existing item; only the fields that are sent and differ. */
class ContentUpdate extends WriteOperation {

	/** {@inheritDoc} */
	public function scope( array $args, CallContext $context ) {
		$post = Access::find( self::id( $args ) );
		if ( ContentTypes::MEDIA === $post->post_type ) {
			throw ApiError::invalid( 'Use media.update for files.' );
		}
		$context->target_id = $post->ID;
		return new Plan( 'content.' . $post->post_type );
	}

	/** {@inheritDoc} */
	public function prepare( Plan $plan, array $args, CallContext $context ) {
		$input = new Arguments( $args, array_merge( array( 'id', 'revision_hash' ), Fields::KEYS ) );
		$post  = Access::post( $input->positive( 'id' ), 'write', $context->admin_id() );
		$hash  = $input->revision();
		$input->require_one( Fields::KEYS );
		if ( ! hash_equals( Revision::hash( $post ), $hash ) ) {
			throw ApiError::stale();
		}
		$fields = Fields::read( $input, $post->post_type, $post, $context->admin_id(), true );
		$cells  = array();
		$values = array();
		foreach ( $fields['post'] as $field => $value ) {
			if ( (string) $value !== (string) $post->{State::column( $field )} ) {
				$cells[]  = array(
					'k'     => 'post',
					'id'    => $post->ID,
					'field' => $field,
				);
				$values[] = $value;
			}
		}
		foreach ( $fields['terms'] as $taxonomy => $ids ) {
			$cells[]  = array(
				'k'        => 'terms',
				'id'       => $post->ID,
				'taxonomy' => $taxonomy,
			);
			$values[] = $ids;
		}
		if ( null !== $fields['featured'] ) {
			$cells[]  = array(
				'k'   => 'meta',
				'id'  => $post->ID,
				'key' => '_thumbnail_id',
			);
			$values[] = $fields['featured'];
		}
		if ( ! $cells ) {
			throw ApiError::invalid( 'Nothing to change: every value is already the same.' );
		}
		$plan->target = $post->post_type . ' ' . $post->ID;
		$plan->title  = $post->post_title;
		$plan->before = State::read( $cells );
		foreach ( $cells as $i => $cell ) {
			$plan->writes[] = array(
				'cell'   => $cell,
				'exists' => ! ( 'meta' === $cell['k'] && 0 === $values[ $i ] ),
				'value'  => $values[ $i ],
			);
		}
		$plan->data = array(
			'id'    => $post->ID,
			'type'  => $post->post_type,
			'terms' => $input->has( 'terms' ) ? $input->raw( 'terms' ) : null,
		);
	}

	/** {@inheritDoc} */
	public function apply( Plan $plan, CallContext $context ) {
		if ( null !== $plan->data['terms'] ) {
			// Tags that do not exist yet are created only now, when the change really runs.
			$ids = Terms::resolve( $plan->data['type'], $plan->data['terms'], false );
			foreach ( $plan->writes as $i => $write ) {
				if ( 'terms' === $write['cell']['k'] ) {
					$plan->writes[ $i ]['value'] = $ids[ $write['cell']['taxonomy'] ];
				}
			}
		}
		$done        = parent::apply( $plan, $context );
		$done['id']  = $plan->data['id'];
		$done['url'] = (string) get_permalink( $plan->data['id'] );
		return $done;
	}

	/**
	 * @param array $args Raw args.
	 * @return int
	 * @throws ApiError When missing.
	 */
	public static function id( array $args ) {
		if ( ! isset( $args['id'] ) || ! is_int( $args['id'] ) || $args['id'] < 1 ) {
			throw ApiError::invalid( 'Bad argument: id.' );
		}
		return $args['id'];
	}
}
