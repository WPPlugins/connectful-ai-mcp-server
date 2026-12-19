<?php
/**
 * Operation seo.set.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations\Areas;

use Connectful\Connector\Areas\Seo;
use Connectful\Connector\Content\Access;
use Connectful\Connector\Operations\Arguments;
use Connectful\Connector\Operations\CallContext;
use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Write\Plan;
use Connectful\Connector\Write\State;
use Connectful\Connector\Write\WriteOperation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Writes some SEO fields of one item through the fixed field map of the active SEO plugin. */
class SeoSet extends WriteOperation {

	/** {@inheritDoc} */
	public function scope( array $args, CallContext $context ) {
		if ( ! isset( $args['id'] ) || ! is_int( $args['id'] ) || $args['id'] < 1 ) {
			throw ApiError::invalid( 'Bad argument: id.' );
		}
		$context->target_id = Access::find( $args['id'] )->ID;
		return new Plan( 'seo' );
	}

	/** {@inheritDoc} */
	public function prepare( Plan $plan, array $args, CallContext $context ) {
		$input = new Arguments( $args, array( 'id', 'revision_hash', 'fields' ) );
		$post  = Access::find( $input->positive( 'id' ) );
		$hash  = $input->revision();
		if ( ! user_can( $context->admin_id(), 'edit_post', $post->ID ) ) {
			throw ApiError::not_allowed();
		}
		$provider = Seo::provider();
		if ( ! Seo::supported( $provider ) ) {
			throw ApiError::unsupported( 'none' === $provider ? 'No supported SEO plugin is active on this site.' : 'The SEO fields of this plugin can only be read.' );
		}
		if ( ! hash_equals( Seo::hash( $provider, $post->ID ), $hash ) ) {
			throw ApiError::stale();
		}
		$plan->writes = Seo::writes( $provider, $post->ID, $input->raw( 'fields' ) );
		if ( ! $plan->writes ) {
			throw ApiError::invalid( 'Nothing to change: every value is already the same.' );
		}
		$plan->target = $post->post_type . ' ' . $post->ID;
		$plan->title  = $post->post_title;
		$plan->before = State::read( array_column( $plan->writes, 'cell' ) );
		$plan->data   = array( 'id' => $post->ID );
	}

	/** {@inheritDoc} */
	public function apply( Plan $plan, CallContext $context ) {
		$done       = parent::apply( $plan, $context );
		$done['id'] = $plan->data['id'];
		Seo::purge( Seo::provider(), $plan->data['id'] );
		return $done;
	}
}
