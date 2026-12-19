<?php
/**
 * Reads the writable fields of content.create and content.update.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Content;

use Connectful\Connector\Operations\Arguments;
use Connectful\Connector\Rest\ApiError;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Never a password, private status, author or GUID: those keys do not exist here. */
class Fields {

	const KEYS     = array( 'title', 'content', 'excerpt', 'status', 'slug', 'parent', 'menu_order', 'date', 'terms', 'featured_media' );
	const STATUSES = array( 'publish', 'draft', 'pending', 'future' );
	const LIMITS   = array(
		'title'   => 300,
		'content' => 100000,
		'excerpt' => 5000,
	);

	/**
	 * @param Arguments     $input    Request.
	 * @param string        $type     Content type.
	 * @param \WP_Post|null $post     Item being changed, null for a new one.
	 * @param int           $admin_id Connecting admin.
	 * @param bool          $dry      Validate only (create no terms).
	 * @return array{post: array<string,mixed>, terms: array<string,int[]>, featured: int|null}
	 * @throws ApiError On a bad value.
	 */
	public static function read( Arguments $input, $type, $post, $admin_id, $dry ) {
		$fields = array();
		foreach ( self::LIMITS as $field => $max ) {
			$value = $input->text( $field, $max );
			if ( null === $value ) {
				continue;
			}
			if ( 'content' === $field ) {
				// Checked as sent, then again after cleaning.
				BlockValidator::demand( $value, 'content' );
			}
			$old              = $post ? (string) $post->{'post_' . $field} : '';
			// Sanitizer also refuses new code (CodeGuard) in title, content and excerpt.
			$fields[ $field ] = Sanitizer::clean( $field, $value, $old, $field );
		}
		if ( isset( $fields['content'] ) ) {
			BlockValidator::demand( $fields['content'], 'content' );
		}
		if ( isset( $fields['title'] ) && '' === $fields['title'] ) {
			throw ApiError::value( 'title', 'The title cannot be empty.' );
		}
		if ( isset( $fields['content'] ) && $post ) {
			self::check_content_writable( $post );
		}
		if ( $input->has( 'slug' ) ) {
			$slug = sanitize_title( (string) $input->text( 'slug', 200 ) );
			if ( '' === $slug ) {
				throw ApiError::value( 'slug', 'The slug is empty after cleaning.' );
			}
			$fields['name'] = $slug;
		}
		if ( $input->has( 'parent' ) ) {
			$fields['parent'] = self::parent( $input->integer( 'parent', 0, PHP_INT_MAX ), $type, $post );
		}
		if ( $input->has( 'menu_order' ) ) {
			$fields['menu_order'] = $input->integer( 'menu_order', -100000, 100000 );
		}
		$date = $input->has( 'date' ) ? self::date( (string) $input->text( 'date', 40 ) ) : null;
		if ( null !== $date ) {
			$fields['date'] = $date;
		}
		if ( $input->has( 'status' ) ) {
			$fields['status'] = self::status( $input->choice( 'status', self::STATUSES ), $date ? $date : ( $post ? $post->post_date : null ), $type, $admin_id );
		}
		return array(
			'post'     => $fields,
			'terms'    => $input->has( 'terms' ) ? Terms::resolve( $type, $input->raw( 'terms' ), $dry ) : array(),
			'featured' => $input->has( 'featured_media' ) ? self::featured( $input->integer( 'featured_media', 0, PHP_INT_MAX ), $type ) : null,
		);
	}

	/**
	 * Pages built with a page builder keep their content in builder data; post_content is not theirs to write.
	 *
	 * @param \WP_Post $post Item.
	 * @throws ApiError invalid_value for field content.
	 */
	public static function check_content_writable( \WP_Post $post ) {
		$builder = Builders::managing( $post );
		if ( $builder ) {
			throw ApiError::value( 'content', esc_html( 'This item is built with ' . $builder . '. Its content is not post_content: change it through the builder data (data.write) or ask the owner.' ) );
		}
		if ( mb_strlen( $post->post_content ) > \Connectful\Connector\Operations\ContentGet::MAX_CONTENT ) {
			throw ApiError::invalid( 'This item is too long to replace safely: its content was truncated.' );
		}
	}

	/**
	 * @param string      $status   Wanted status.
	 * @param string|null $date     Local date in force.
	 * @param string      $type     Content type.
	 * @param int         $admin_id Admin.
	 * @return string
	 * @throws ApiError When not allowed or inconsistent.
	 */
	private static function status( $status, $date, $type, $admin_id ) {
		$object = get_post_type_object( $type );
		if ( in_array( $status, array( 'publish', 'future' ), true ) && ! user_can( $admin_id, $object->cap->publish_posts ) ) {
			throw ApiError::not_allowed( 'The administrator who connected the site cannot publish this type.' );
		}
		if ( 'future' === $status && ( ! $date || strtotime( get_gmt_from_date( $date ) . ' UTC' ) <= time() ) ) {
			throw ApiError::value( 'date', 'A scheduled item needs a date in the future.' );
		}
		return $status;
	}

	/**
	 * @param string $iso ISO 8601, with or without offset (without: site time).
	 * @return string Local MySQL datetime.
	 * @throws ApiError When unreadable.
	 */
	private static function date( $iso ) {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:\d{2})?$/', $iso ) ) {
			throw ApiError::value( 'date', 'Use ISO 8601, for example 2026-12-01T09:00:00Z.' );
		}
		$has_zone = (bool) preg_match( '/(Z|[+-]\d{2}:\d{2})$/', $iso );
		$time     = rest_parse_date( $iso, ! $has_zone );
		if ( false === $time ) {
			throw ApiError::value( 'date', 'The date cannot be read.' );
		}
		return $has_zone ? get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $time ) ) : gmdate( 'Y-m-d H:i:s', $time );
	}

	/**
	 * @param int           $id   Parent id, 0 for none.
	 * @param string        $type Content type.
	 * @param \WP_Post|null $post Item.
	 * @return int
	 * @throws ApiError When not a visible item of the same hierarchical type.
	 */
	private static function parent( $id, $type, $post ) {
		if ( 0 === $id ) {
			return 0;
		}
		$parent = get_post( $id );
		if ( ! is_post_type_hierarchical( $type ) || ! Access::is_visible( $parent ) || $parent->post_type !== $type || ( $post && $parent->ID === $post->ID ) || ( $post && in_array( $post->ID, get_post_ancestors( $parent ), true ) ) ) {
			throw ApiError::value( 'parent', 'The parent must be another visible item of the same hierarchical type.' );
		}
		return $id;
	}

	/**
	 * @param int    $id   Attachment id, 0 removes.
	 * @param string $type Content type.
	 * @return int
	 * @throws ApiError When not a visible image or the type has no featured image.
	 */
	private static function featured( $id, $type ) {
		if ( ! post_type_supports( $type, 'thumbnail' ) ) {
			throw ApiError::value( 'featured_media', 'This content type has no featured image.' );
		}
		if ( 0 === $id ) {
			return 0;
		}
		$file = get_post( $id );
		if ( ! Access::is_visible( $file ) || ContentTypes::MEDIA !== $file->post_type || ! wp_attachment_is_image( $id ) ) {
			throw ApiError::value( 'featured_media', 'Use the id of a visible image in the media library.' );
		}
		return $id;
	}
}
