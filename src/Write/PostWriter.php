<?php
/**
 * The single place that saves wp_posts rows.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Write;

use Connectful\Connector\Rest\ApiError;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Values reaching here were already cleaned by Content\Sanitizer. The plugin never turns WordPress's own HTML
 * filter off: WordPress applies it as it would for the administrator the call acts for (kses_init() runs when
 * the Dispatcher sets that user), so an administrator without unfiltered_html gets the save filtered as usual.
 */
class PostWriter {

	/**
	 * @param int                  $id     Post id.
	 * @param array<string,string> $fields State::POST_FIELDS keys.
	 * @throws ApiError When WordPress refuses.
	 */
	public static function update( $id, array $fields ) {
		$update = array(
			'ID'            => (int) $id,
			// An empty template keeps the stored one; otherwise a template the theme lost makes the save fail.
			'page_template' => '',
		);
		foreach ( $fields as $field => $value ) {
			$update[ State::column( $field ) ] = $value;
		}
		if ( isset( $fields['date'] ) ) {
			$update['post_date_gmt'] = get_gmt_from_date( $fields['date'] );
			$update['edit_date']     = true;
		}
		$result = wp_update_post( wp_slash( $update ), true );
		if ( is_wp_error( $result ) ) {
			throw new ApiError( 'internal_error', 500, 'WordPress could not save the item.' );
		}
		clean_post_cache( (int) $id );
	}

	/**
	 * @param array $post wp_insert_post() arguments, already cleaned.
	 * @return int New id.
	 * @throws ApiError When WordPress refuses.
	 */
	public static function insert( array $post ) {
		$id = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $id ) || ! $id ) {
			throw new ApiError( 'internal_error', 500, 'WordPress could not create the item.' );
		}
		return (int) $id;
	}
}
