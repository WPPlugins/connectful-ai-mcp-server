<?php
/**
 * Taxonomy terms named by the assistant.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Content;

use Connectful\Connector\Rest\ApiError;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Only public taxonomies with an admin screen that the content type uses. */
class Terms {

	const MAX_PER_TAXONOMY = 50;
	const MAX_NAME         = 200;

	/**
	 * @param string $type Content type.
	 * @return string[] Taxonomy keys.
	 */
	public static function taxonomies( $type ) {
		$keys = array();
		foreach ( get_object_taxonomies( $type, 'objects' ) as $taxonomy ) {
			if ( $taxonomy->public && $taxonomy->show_ui && 'post_format' !== $taxonomy->name ) {
				$keys[] = $taxonomy->name;
			}
		}
		return $keys;
	}

	/**
	 * @param \WP_Post $post Post.
	 * @return array<string,string[]> Taxonomy to term names.
	 */
	public static function names_of( \WP_Post $post ) {
		$terms = array();
		foreach ( self::taxonomies( $post->post_type ) as $taxonomy ) {
			$names              = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'names' ) );
			$terms[ $taxonomy ] = is_wp_error( $names ) ? array() : array_values( $names );
		}
		return (object) $terms;
	}

	/**
	 * Names to ids. Missing tags are created; a missing category (hierarchical) is refused.
	 *
	 * @param string $type  Content type.
	 * @param mixed  $terms {taxonomy: [name]} from the request.
	 * @param bool   $dry   Only validate; create nothing.
	 * @return array<string,int[]>
	 * @throws ApiError invalid_request or invalid_value.
	 */
	public static function resolve( $type, $terms, $dry ) {
		if ( ! is_array( $terms ) || ( $terms && array_values( $terms ) === $terms ) ) {
			throw ApiError::invalid( 'Bad argument: terms.' );
		}
		$allowed = self::taxonomies( $type );
		$ids     = array();
		foreach ( $terms as $taxonomy => $names ) {
			if ( ! in_array( $taxonomy, $allowed, true ) ) {
				throw ApiError::value( esc_html( 'terms.' . $taxonomy ), 'This content type does not use that taxonomy.' );
			}
			if ( ! is_array( $names ) || array_values( $names ) !== $names || count( $names ) > self::MAX_PER_TAXONOMY ) {
				throw ApiError::value( esc_html( 'terms.' . $taxonomy ), 'Give a list of at most 50 names.' );
			}
			$ids[ $taxonomy ] = array();
			foreach ( $names as $name ) {
				if ( ! is_string( $name ) || '' === trim( $name ) || mb_strlen( $name ) > self::MAX_NAME ) {
					throw ApiError::value( esc_html( 'terms.' . $taxonomy ), 'Each name is a non-empty string of at most 200 characters.' );
				}
				$ids[ $taxonomy ][] = self::id_of( $taxonomy, sanitize_text_field( $name ), $dry );
			}
			$ids[ $taxonomy ] = array_values( array_unique( $ids[ $taxonomy ] ) );
			sort( $ids[ $taxonomy ] );
		}
		return $ids;
	}

	/**
	 * @param string $taxonomy Taxonomy.
	 * @param string $name     Term name.
	 * @param bool   $dry      Only validate.
	 * @return int Term id, 0 for a tag that would be created.
	 * @throws ApiError When a category does not exist or cannot be created.
	 */
	private static function id_of( $taxonomy, $name, $dry ) {
		$term = get_term_by( 'name', $name, $taxonomy );
		if ( $term ) {
			return (int) $term->term_id;
		}
		if ( is_taxonomy_hierarchical( $taxonomy ) ) {
			throw ApiError::value( esc_html( 'terms.' . $taxonomy ), esc_html( 'There is no ' . $taxonomy . ' named "' . esc_html( $name ) . '". Use terms.list.' ) );
		}
		if ( $dry ) {
			return 0;
		}
		$created = wp_insert_term( $name, $taxonomy );
		if ( is_wp_error( $created ) ) {
			throw ApiError::value( esc_html( 'terms.' . $taxonomy ), 'The term could not be created.' );
		}
		return (int) $created['term_id'];
	}
}
