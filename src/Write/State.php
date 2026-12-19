<?php
/**
 * Reads and writes small pieces of site state ("cells"), so every write can keep before and after.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Write;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A cell names one stored value:
 *   post   {id, field}     a wp_posts column (title, content, excerpt, status, name, parent, menu_order, date)
 *   meta   {id, key}       one post meta value (single)
 *   terms  {id, taxonomy}  the sorted term ids of a post
 *   option {name}
 *   mod    {name}          theme mod of the active theme
 *   css    {}              Additional CSS of the active theme
 * A snapshot is {cell, exists, value}. Writing a snapshot with exists=false deletes the value.
 * Which cells may be touched is decided by the operations and the deny list, never here.
 */
class State {

	const POST_FIELDS = array( 'title', 'content', 'excerpt', 'status', 'name', 'parent', 'menu_order', 'date' );

	/**
	 * @param array[] $cells Cells.
	 * @return array[] Snapshots in the same order.
	 */
	public static function read( array $cells ) {
		$snapshots = array();
		foreach ( $cells as $cell ) {
			$snapshots[] = self::read_one( $cell );
		}
		return $snapshots;
	}

	/**
	 * Writes snapshots; post columns of the same post are saved together.
	 *
	 * @param array[] $snapshots Snapshots.
	 * @throws \Connectful\Connector\Rest\ApiError When WordPress refuses a post update.
	 */
	public static function write( array $snapshots ) {
		$posts = array();
		foreach ( $snapshots as $snapshot ) {
			$cell = $snapshot['cell'];
			if ( 'post' === $cell['k'] ) {
				$posts[ (int) $cell['id'] ][ $cell['field'] ] = $snapshot['value'];
				continue;
			}
			self::write_one( $cell, ! empty( $snapshot['exists'] ), $snapshot['value'] );
		}
		foreach ( $posts as $id => $fields ) {
			PostWriter::update( $id, $fields );
		}
	}

	/**
	 * @param array[] $expected Snapshots taken right after a write.
	 * @return bool Whether every cell still holds that value.
	 */
	public static function unchanged( array $expected ) {
		$cells = array_column( $expected, 'cell' );
		return self::fingerprint( self::read( $cells ) ) === self::fingerprint( $expected );
	}

	/**
	 * @param array[] $snapshots Snapshots.
	 * @return string Stable hash of their values.
	 */
	public static function fingerprint( array $snapshots ) {
		$parts = array();
		foreach ( $snapshots as $snapshot ) {
			$parts[] = array( $snapshot['cell'], (bool) $snapshot['exists'], self::canonical( $snapshot['value'] ) );
		}
		return hash( 'sha256', (string) wp_json_encode( $parts, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Same value, same JSON: numbers stored as strings compare equal to themselves only.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function canonical( $value ) {
		if ( is_array( $value ) ) {
			if ( array_values( $value ) !== $value ) {
				ksort( $value );
			}
			return array_map( array( self::class, 'canonical' ), $value );
		}
		return $value;
	}

	/**
	 * @param array $cell Cell.
	 * @return array Snapshot.
	 */
	private static function read_one( array $cell ) {
		switch ( $cell['k'] ) {
			case 'post':
				$post = get_post( (int) $cell['id'] );
				return self::snap( $cell, (bool) $post, $post ? (string) $post->{self::column( $cell['field'] )} : null );
			case 'meta':
				$exists = metadata_exists( 'post', (int) $cell['id'], $cell['key'] );
				return self::snap( $cell, $exists, $exists ? self::plain( get_post_meta( (int) $cell['id'], $cell['key'], true ) ) : null );
			case 'terms':
				$ids = wp_get_object_terms( (int) $cell['id'], $cell['taxonomy'], array( 'fields' => 'ids' ) );
				$ids = is_wp_error( $ids ) ? array() : array_map( 'intval', $ids );
				sort( $ids );
				return self::snap( $cell, true, $ids );
			case 'option':
				// update_option() caches the sanitised value (an int) while the database returns a string on the
				// next request; reading past the cache makes "after" equal what later requests see.
				wp_cache_delete( $cell['name'], 'options' );
				wp_cache_delete( 'alloptions', 'options' );
				wp_cache_delete( 'notoptions', 'options' );
				$missing = new \stdClass();
				$value   = get_option( $cell['name'], $missing );
				return self::snap( $cell, $value !== $missing, $value === $missing ? null : self::plain( $value ) );
			case 'mod':
				$mods   = get_theme_mods();
				$exists = is_array( $mods ) && array_key_exists( $cell['name'], $mods );
				return self::snap( $cell, $exists, $exists ? self::plain( $mods[ $cell['name'] ] ) : null );
		}
		throw new \InvalidArgumentException( 'Unknown cell.' );
	}

	/**
	 * @param array $cell   Cell.
	 * @param bool  $exists False deletes.
	 * @param mixed $value  Value.
	 */
	private static function write_one( array $cell, $exists, $value ) {
		switch ( $cell['k'] ) {
			case 'meta':
				if ( $exists ) {
					update_post_meta( (int) $cell['id'], $cell['key'], wp_slash( $value ) );
				} else {
					delete_post_meta( (int) $cell['id'], $cell['key'] );
				}
				return;
			case 'terms':
				wp_set_object_terms( (int) $cell['id'], array_map( 'intval', (array) $value ), $cell['taxonomy'] );
				return;
			case 'option':
				if ( $exists ) {
					update_option( $cell['name'], $value );
				} else {
					delete_option( $cell['name'] );
				}
				return;
			case 'mod':
				if ( $exists ) {
					set_theme_mod( $cell['name'], $value );
				} else {
					remove_theme_mod( $cell['name'] );
				}
				return;
		}
		throw new \InvalidArgumentException( 'Unknown cell.' );
	}

	/**
	 * Objects are not kept: an undo could not rebuild them faithfully.
	 *
	 * @param mixed $value Stored value.
	 * @return mixed JSON-safe value.
	 */
	private static function plain( $value ) {
		return json_decode( (string) wp_json_encode( $value ), true );
	}

	/**
	 * @param string $field Cell field.
	 * @return string wp_posts column.
	 */
	public static function column( $field ) {
		return in_array( $field, array( 'parent', 'menu_order' ), true ) ? ( 'parent' === $field ? 'post_parent' : 'menu_order' ) : 'post_' . $field;
	}

	/**
	 * @param array $cell   Cell.
	 * @param bool  $exists Whether it exists.
	 * @param mixed $value  Value.
	 * @return array
	 */
	private static function snap( array $cell, $exists, $value ) {
		return array(
			'cell'   => $cell,
			'exists' => $exists,
			'value'  => $value,
		);
	}
}
