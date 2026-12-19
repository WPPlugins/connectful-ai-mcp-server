<?php
/**
 * What the connection may see and draft.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Content;

use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Storage\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Single source of truth for visibility. Granted actions live in Storage\Permissions. */
class Access {

	const STATUSES = array( 'publish', 'draft', 'pending', 'future' );

	/**
	 * Only published or draft content of an offered type without a password. Private content never qualifies.
	 *
	 * @param \WP_Post|null $post Post.
	 * @return bool
	 */
	public static function is_visible( $post ) {
		if ( ! $post instanceof \WP_Post || ! ContentTypes::is_offered( $post->post_type ) || '' !== (string) $post->post_password ) {
			return false;
		}
		if ( ContentTypes::MEDIA === $post->post_type ) {
			return 'inherit' === $post->post_status && self::is_open_parent( (int) $post->post_parent );
		}
		return in_array( $post->post_status, self::STATUSES, true );
	}

	/**
	 * A file follows what it is attached to. MediaQuery applies the same rule in SQL.
	 *
	 * @param int $id Parent id, 0 when unattached.
	 * @return bool
	 */
	private static function is_open_parent( $id ) {
		if ( ! $id ) {
			return true;
		}
		$parent = get_post( $id );
		return $parent instanceof \WP_Post && ContentTypes::MEDIA !== $parent->post_type && self::is_visible( $parent );
	}

	/**
	 * A visible item the admin may edit, within the granted permissions.
	 *
	 * @param int    $id       Post id.
	 * @param string $level    read or write.
	 * @param int    $admin_id Connecting admin.
	 * @return \WP_Post
	 * @throws ApiError When hidden, missing or not granted.
	 */
	public static function post( $id, $level, $admin_id ) {
		$post = self::find( $id );
		( new Permissions() )->demand( self::area( $post->post_type ), $level );
		if ( ! user_can( $admin_id, 'edit_post', $post->ID ) ) {
			throw ApiError::not_allowed();
		}
		return $post;
	}

	/**
	 * @param int $id Post id.
	 * @return \WP_Post A visible item.
	 * @throws ApiError not_found otherwise.
	 */
	public static function find( $id ) {
		$post = get_post( $id );
		if ( ! self::is_visible( $post ) ) {
			throw ApiError::not_found();
		}
		return $post;
	}

	/**
	 * @param string $type Post type.
	 * @return string Permission area: media for files, content.<type> otherwise.
	 */
	public static function area( $type ) {
		return ContentTypes::MEDIA === $type ? 'media' : 'content.' . $type;
	}
}
