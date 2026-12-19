<?php
/**
 * Fingerprint of everything a content write can change.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Opaque to the server (contract v3): a write against an older fingerprint is refused as stale. */
class Revision {

	/**
	 * @param \WP_Post $post Post.
	 * @return string 64 hex characters.
	 */
	public static function hash( \WP_Post $post ) {
		$terms = array();
		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$ids = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );
			$ids = is_wp_error( $ids ) ? array() : array_map( 'intval', $ids );
			sort( $ids );
			$terms[ $taxonomy ] = $ids;
		}
		ksort( $terms );
		$parts = array(
			$post->post_title,
			$post->post_content,
			$post->post_excerpt,
			$post->post_status,
			$post->post_name,
			(int) $post->post_parent,
			(int) $post->menu_order,
			$post->post_date,
			(int) get_post_meta( $post->ID, '_thumbnail_id', true ),
			$terms,
			ContentTypes::MEDIA === $post->post_type ? (string) get_post_meta( $post->ID, '_wp_attachment_image_alt', true ) : '',
		);
		return hash( 'sha256', (string) wp_json_encode( $parts, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}
}
