<?php
/**
 * Public shape of a post.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Fields shared by content.list and content.get. */
class PostSummary {

	/**
	 * @param \WP_Post $post Post.
	 * @return array
	 */
	public static function of( \WP_Post $post ) {
		$modified = '0000-00-00 00:00:00' === $post->post_modified_gmt ? $post->post_modified : $post->post_modified_gmt;
		return array(
			'id'       => $post->ID,
			'type'     => $post->post_type,
			'title'    => $post->post_title,
			'status'   => $post->post_status,
			'modified' => mysql2date( 'Y-m-d\TH:i:s\Z', $modified, false ),
			'url'      => (string) ( ContentTypes::MEDIA === $post->post_type ? wp_get_attachment_url( $post->ID ) : get_permalink( $post ) ),
		);
	}
}
