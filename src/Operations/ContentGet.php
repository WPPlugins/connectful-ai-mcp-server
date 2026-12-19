<?php
/**
 * Operation content.get.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Content\Access;
use Connectful\Connector\Content\Builders;
use Connectful\Connector\Content\ContentTypes;
use Connectful\Connector\Content\PostSummary;
use Connectful\Connector\Content\Revision;
use Connectful\Connector\Content\Terms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Returns one item with raw content; nothing is rendered, so no shortcode or block runs. */
class ContentGet implements Operation {

	const MAX_CONTENT = 100000;

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		$input              = new Arguments( $args, array( 'id' ) );
		$id                 = $input->positive( 'id' );
		$context->target_id = $id;
		$post               = Access::post( $id, 'read', $context->admin_id() );
		$truncated          = mb_strlen( $post->post_content ) > self::MAX_CONTENT;
		$media              = ContentTypes::MEDIA !== $post->post_type ? array() : array(
			'alt'       => (string) get_post_meta( $post->ID, '_wp_attachment_image_alt', true ),
			'mime_type' => (string) $post->post_mime_type,
		);
		$builder            = ContentTypes::MEDIA === $post->post_type ? null : Builders::managing( $post );
		return array_merge(
			PostSummary::of( $post ),
			$media,
			array(
				'excerpt'        => $post->post_excerpt,
				'content'        => $truncated ? mb_substr( $post->post_content, 0, self::MAX_CONTENT ) : $post->post_content,
				'truncated'      => $truncated,
				'slug'           => $post->post_name,
				'parent'         => (int) $post->post_parent,
				'menu_order'     => (int) $post->menu_order,
				'date'           => mysql2date( 'Y-m-d\TH:i:s', $post->post_date, false ),
				'featured_media' => (int) get_post_meta( $post->ID, '_thumbnail_id', true ),
				'terms'          => Terms::names_of( $post ),
				'builder'        => $builder,
				'revision_hash'  => Revision::hash( $post ),
			)
		);
	}
}
