<?php
/**
 * Builder-specific storage shapes and cache clears for Bricks, Breakdance and Beaver Builder.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Data;

use Connectful\Connector\Write\State;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The storage formats and the cache functions below follow each builder's public documentation and are covered
 * by the end-to-end tests with stored data in those formats. Every third-party call
 * is guarded by class_exists/function_exists/method_exists and wrapped in try/catch: the data is already saved
 * when a cache clear runs, so a failed clear never fails the write. Nothing here comes from the request.
 *
 * Storage, as known:
 *   Bricks      _bricks_page_content_2 / _header_2 / _footer_2: a PHP array of element arrays (serialized meta).
 *   Breakdance  _breakdance_data: JSON text {"tree_json_string": "<the tree as JSON text>"}.
 *   Beaver      _fl_builder_data / _fl_builder_draft: a PHP array node_id => stdClass node, settings stdClass;
 *               _fl_builder_data_settings / _fl_builder_draft_settings: a stdClass.
 */
class BuilderSaves {

	/** Keys stored as a PHP structure, never as JSON text. */
	const NATIVE_PREFIXES = array( '_bricks_page_', '_fl_builder_' );

	/** Beaver: the published key and the draft key the editor opens. */
	const BEAVER_DRAFT = array(
		'_fl_builder_data'          => '_fl_builder_draft',
		'_fl_builder_data_settings' => '_fl_builder_draft_settings',
	);

	/**
	 * @param string $name Builder key.
	 * @return bool Whether the builder keeps this key as a PHP structure.
	 */
	public static function native( $name ) {
		foreach ( self::NATIVE_PREFIXES as $prefix ) {
			if ( 0 === strpos( (string) $name, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Breakdance keeps its tree as JSON text inside the JSON: read it as a tree, so every string in it is a leaf
	 * (cleaned one by one on write) instead of one big string.
	 *
	 * @param string $name  Builder key.
	 * @param mixed  $value Decoded stored value.
	 * @return array{0: mixed, 1: bool} Value, whether it was unwrapped.
	 */
	public static function unwrap( $name, $value ) {
		if ( '_breakdance_data' !== $name || ! is_array( $value ) || ! isset( $value['tree_json_string'] ) || ! is_string( $value['tree_json_string'] ) ) {
			return array( $value, false );
		}
		$tree = json_decode( $value['tree_json_string'], true );
		if ( ! is_array( $tree ) ) {
			return array( $value, false );
		}
		$value['tree_json_string'] = $tree;
		return array( $value, true );
	}

	/**
	 * @param mixed $value Tree from unwrap(), possibly changed.
	 * @return mixed The shape Breakdance stores.
	 */
	public static function wrap( $value ) {
		if ( is_array( $value ) && isset( $value['tree_json_string'] ) && is_array( $value['tree_json_string'] ) ) {
			$value['tree_json_string'] = (string) wp_json_encode( $value['tree_json_string'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
		return $value;
	}

	/**
	 * @param Target $target Location.
	 * @return bool Whether save() writes this location instead of the generic State write.
	 */
	public static function saves_itself( Target $target ) {
		return 'builder_data' === $target->kind && 0 === strpos( $target->name, '_fl_builder_' );
	}

	/**
	 * Beaver Builder (verified with Beaver Builder Lite 2.11 in Playground: front end, path edit, the editor's
	 * own Publish keeps the change): nodes go back to stdClass as Beaver reads them
	 * ($node->type, $node->settings), and the published data is also written as the draft so the editor opens
	 * the same layout.
	 *
	 * @param Target $target Location.
	 * @param array  $value  Checked tree.
	 * @return array{after: array, id: int}
	 */
	public static function save( Target $target, array $value ) {
		$id     = (int) $target->post->ID;
		$stored = 0 === substr_compare( $target->name, '_settings', -9 ) ? self::objects( $value ) : self::beaver_nodes( $value );
		$keys   = array( $target->name );
		if ( isset( self::BEAVER_DRAFT[ $target->name ] ) ) {
			$keys[] = self::BEAVER_DRAFT[ $target->name ];
		}
		$settings = 0 === substr_compare( $target->name, '_settings', -9 );
		if ( class_exists( '\FLBuilderModel' ) && method_exists( '\FLBuilderModel', 'update_layout_data' ) && method_exists( '\FLBuilderModel', 'update_layout_settings' ) ) {
			// Beaver's own writers (verified with Beaver Builder Lite 2.11): they clean and slash the data the
			// way the editor does, for the published layout and the draft the editor opens.
			foreach ( array( 'published', 'draft' ) as $status ) {
				if ( $settings ) {
					\FLBuilderModel::update_layout_settings( $stored, $status, $id );
				} else {
					\FLBuilderModel::update_layout_data( $stored, $status, $id );
				}
			}
		} else {
			foreach ( $keys as $key ) {
				// wp_slash() skips objects but update_post_meta() unslashes them, so strings are slashed here.
				update_post_meta( $id, $key, self::slash_deep( $stored ) );
			}
		}
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		return array(
			'after' => State::read( array( $target->cell() ) ),
			'id'    => $id,
		);
	}

	/**
	 * @param array $value node_id => node.
	 * @return array node_id => stdClass.
	 */
	private static function beaver_nodes( array $value ) {
		$nodes = array();
		foreach ( $value as $node_id => $node ) {
			$object = is_array( $node ) ? self::objects( $node ) : $node;
			if ( is_object( $object ) && isset( $object->settings ) && is_array( $object->settings ) ) {
				$object->settings = (object) $object->settings;
			}
			$nodes[ $node_id ] = $object;
		}
		return $nodes;
	}

	/**
	 * @param mixed $value Array tree.
	 * @return mixed Maps as stdClass, lists as arrays (as json_decode without assoc).
	 */
	private static function objects( $value ) {
		$object = json_decode( (string) wp_json_encode( $value ) );
		if ( is_array( $object ) && is_array( $value ) && $value && array_values( $value ) !== $value ) {
			$object = (object) $object;
		}
		return null === $object ? $value : $object;
	}

	/**
	 * @param mixed $value Value with objects.
	 * @return mixed
	 */
	private static function slash_deep( $value ) {
		return map_deep(
			$value,
			static function ( $item ) {
				return is_string( $item ) ? addslashes( $item ) : $item;
			}
		);
	}

	/**
	 * Cache clears after builder data changed.
	 *
	 * @param Target $target Location just written.
	 */
	public static function after( Target $target ) {
		if ( 'builder_data' !== $target->kind || ! $target->post ) {
			return;
		}
		$id = (int) $target->post->ID;
		try {
			if ( 0 === strpos( $target->name, '_bricks_page_' ) ) {
				self::bricks( $id );
			} elseif ( '_breakdance_data' === $target->name ) {
				self::breakdance( $id );
			} elseif ( 0 === strpos( $target->name, '_fl_builder_' ) ) {
				self::beaver( $id );
			}
		} catch ( \Throwable $error ) {
			// The data is saved; the builder rebuilds its files on its next own save.
			unset( $error );
		}
	}

	/**
	 * Bricks writes external CSS per post to uploads/bricks/css/post-<id>.min.css when "CSS loading: external
	 * files" is on. The stale file is removed; Bricks' own generator is called when its signature is the known one.
	 *
	 * @param int $id Post id.
	 */
	private static function bricks( $id ) {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['basedir'] ) ) {
			$file = trailingslashit( $uploads['basedir'] ) . 'bricks/css/post-' . $id . '.min.css';
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
		if ( class_exists( '\Bricks\Assets_Files' ) && method_exists( '\Bricks\Assets_Files', 'generate_post_css_file' ) ) {
			$method = new \ReflectionMethod( '\Bricks\Assets_Files', 'generate_post_css_file' );
			if ( $method->isStatic() && $method->getNumberOfRequiredParameters() <= 1 ) {
				\Bricks\Assets_Files::generate_post_css_file( $id );
			}
		}
	}

	/**
	 * Breakdance caches the generated CSS file paths of a post in meta; without it Breakdance renders again.
	 *
	 * @param int $id Post id.
	 */
	private static function breakdance( $id ) {
		foreach ( array( '_breakdance_css_file_paths_cache', 'breakdance_css_file_paths_cache' ) as $key ) {
			delete_post_meta( $id, $key );
		}
		if ( function_exists( '\Breakdance\Render\generateCacheForPost' ) ) {
			\Breakdance\Render\generateCacheForPost( $id );
		}
	}

	/**
	 * Beaver Builder caches each layout's CSS and JS under uploads/bb-plugin/cache.
	 *
	 * @param int $id Post id.
	 */
	private static function beaver( $id ) {
		if ( ! class_exists( '\FLBuilderModel' ) ) {
			return;
		}
		if ( method_exists( '\FLBuilderModel', 'delete_all_asset_cache' ) ) {
			\FLBuilderModel::delete_all_asset_cache( $id );
		} elseif ( method_exists( '\FLBuilderModel', 'delete_asset_cache_for_all_posts' ) ) {
			\FLBuilderModel::delete_asset_cache_for_all_posts();
		}
	}
}
