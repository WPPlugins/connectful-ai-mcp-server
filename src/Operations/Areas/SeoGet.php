<?php
/**
 * Operation seo.get.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations\Areas;

use Connectful\Connector\Areas\Seo;
use Connectful\Connector\Content\Access;
use Connectful\Connector\Operations\Arguments;
use Connectful\Connector\Operations\CallContext;
use Connectful\Connector\Operations\Operation;
use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Storage\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The SEO fields of one visible item, as the active SEO plugin stores them. */
class SeoGet implements Operation {

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		$input              = new Arguments( $args, array( 'id' ) );
		$post               = Access::find( $input->positive( 'id' ) );
		$context->target_id = $post->ID;
		( new Permissions() )->demand( 'seo', 'read' );
		if ( ! user_can( $context->admin_id(), 'edit_post', $post->ID ) ) {
			throw ApiError::not_allowed();
		}
		$provider = Seo::provider();
		return array(
			'id'            => $post->ID,
			'provider'      => $provider,
			'fields'        => Seo::fields( $provider, $post->ID ),
			'supported'     => Seo::supported( $provider ),
			'revision_hash' => Seo::hash( $provider, $post->ID ),
		);
	}
}
