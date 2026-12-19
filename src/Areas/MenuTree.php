<?php
/**
 * Navigation menus as a tree of items.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Areas;

use Connectful\Connector\Content\Access;
use Connectful\Connector\Content\ContentTypes;
use Connectful\Connector\Rest\ApiError;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Item = {id?, title, type: custom|post_type|taxonomy, object?, object_id?, url?, target?, children?}.
 * Depth at most 4, at most 200 items. Saving replaces the whole tree: items whose id belongs to the menu are
 * updated in place, others are created, the rest are deleted. Undo writes the old tree the same way.
 */
class MenuTree {

	const MAX_ITEMS = 200;
	const MAX_DEPTH = 4;
	const KEYS      = array( 'id', 'title', 'type', 'object', 'object_id', 'url', 'target', 'children' );

	/**
	 * @param int $id Menu term id.
	 * @return \WP_Term
	 * @throws ApiError not_found.
	 */
	public static function menu( $id ) {
		$menu = wp_get_nav_menu_object( (int) $id );
		if ( ! $menu instanceof \WP_Term || 'nav_menu' !== $menu->taxonomy ) {
			throw ApiError::not_found();
		}
		return $menu;
	}

	/**
	 * @param int $menu_id Menu id.
	 * @return array{id: int, name: string, locations: string[], items: array[]}
	 */
	public static function state( $menu_id ) {
		$menu = self::menu( $menu_id );
		return array(
			'id'        => (int) $menu->term_id,
			'name'      => $menu->name,
			'locations' => self::locations_of( (int) $menu->term_id ),
			'items'     => self::tree( (int) $menu->term_id ),
		);
	}

	/**
	 * @param array $state From state().
	 * @return string
	 */
	public static function hash( array $state ) {
		return Images::hash( Images::json( $state ) );
	}

	/**
	 * @param int $menu_id Menu id.
	 * @return string[] Location keys that show this menu.
	 */
	public static function locations_of( $menu_id ) {
		$keys = array();
		foreach ( (array) get_nav_menu_locations() as $key => $id ) {
			if ( (int) $id === (int) $menu_id ) {
				$keys[] = (string) $key;
			}
		}
		sort( $keys );
		return $keys;
	}

	/**
	 * @param int $menu_id Menu id.
	 * @return array[]
	 */
	public static function tree( $menu_id ) {
		$items = wp_get_nav_menu_items( $menu_id, array( 'update_post_term_cache' => false ) );
		$by    = array();
		foreach ( is_array( $items ) ? $items : array() as $item ) {
			$by[ (int) $item->menu_item_parent ][] = $item;
		}
		return self::branch( $by, 0, 1 );
	}

	/**
	 * @param array $by     Items by parent id.
	 * @param int   $parent Parent id.
	 * @param int   $depth  Depth.
	 * @return array[]
	 */
	private static function branch( array $by, $parent, $depth ) {
		$out = array();
		foreach ( isset( $by[ $parent ] ) ? $by[ $parent ] : array() as $item ) {
			$view             = self::view( $item );
			$view['children'] = $depth < 10 ? self::branch( $by, (int) $item->db_id, $depth + 1 ) : array();
			$out[]            = $view;
		}
		return $out;
	}

	/**
	 * @param \WP_Post $item Decorated menu item.
	 * @return array
	 */
	private static function view( $item ) {
		$own    = (string) get_post_field( 'post_title', (int) $item->db_id );
		$target = '_blank' === $item->target ? '_blank' : '';
		if ( 'post_type' === $item->type ) {
			$visible = Access::is_visible( get_post( (int) $item->object_id ) );
			return array(
				'id'        => (int) $item->db_id,
				'title'     => $visible ? (string) $item->title : ( '' !== $own ? $own : 'Hidden item' ),
				'type'      => 'post_type',
				'object'    => (string) $item->object,
				'object_id' => (int) $item->object_id,
				'url'       => $visible ? (string) $item->url : '',
				'target'    => $target,
			);
		}
		if ( 'taxonomy' === $item->type ) {
			return array(
				'id'        => (int) $item->db_id,
				'title'     => (string) $item->title,
				'type'      => 'taxonomy',
				'object'    => (string) $item->object,
				'object_id' => (int) $item->object_id,
				'url'       => (string) $item->url,
				'target'    => $target,
			);
		}
		// Custom links, and anything else (archives) shown as the link it produces.
		return array(
			'id'     => (int) $item->db_id,
			'title'  => (string) $item->title,
			'type'   => 'custom',
			'url'    => (string) $item->url,
			'target' => $target,
		);
	}

	/**
	 * @param int $menu_id Menu id.
	 * @return array Item id => "object:object_id" for its content links.
	 */
	public static function links( $menu_id ) {
		$links = array();
		foreach ( (array) wp_get_nav_menu_items( $menu_id, array( 'update_post_term_cache' => false ) ) as $item ) {
			if ( 'post_type' === $item->type ) {
				$links[ (int) $item->db_id ] = $item->object . ':' . (int) $item->object_id;
			}
		}
		return $links;
	}

	/**
	 * Validates a tree sent by the assistant.
	 *
	 * @param mixed  $items   Raw value.
	 * @param string $path    Dotted path for errors.
	 * @param int    $depth   Current depth.
	 * @param int    $count   Items seen so far.
	 * @param array  $kept    Item id => "object:object_id" of links already in the menu (may point to hidden content).
	 * @return array[] Clean items.
	 * @throws ApiError On a bad value.
	 */
	public static function clean( $items, $path = 'items', $depth = 1, &$count = 0, array $kept = array() ) {
		if ( ! is_array( $items ) || ( $items && array_values( $items ) !== $items ) ) {
			throw ApiError::value( esc_html( $path ), 'Give a list of items.' );
		}
		if ( $items && $depth > self::MAX_DEPTH ) {
			throw ApiError::value( esc_html( $path ), 'Menus can be at most 4 levels deep.' );
		}
		$out = array();
		foreach ( $items as $i => $item ) {
			$here = $path . '.' . $i;
			if ( ++$count > self::MAX_ITEMS ) {
				throw ApiError::value( esc_html( $path ), 'A menu can have at most 200 items.' );
			}
			if ( ! is_array( $item ) || array_diff( array_keys( $item ), self::KEYS ) ) {
				throw ApiError::invalid( esc_html( 'Unknown key in ' . $here . '.' ) );
			}
			$out[] = self::item( $item, $here, $depth, $count, $kept );
		}
		return $out;
	}

	/**
	 * @param array  $item  Raw item.
	 * @param string $here  Path.
	 * @param int    $depth Depth.
	 * @param int    $count Counter.
	 * @return array
	 * @throws ApiError On a bad value.
	 */
	private static function item( array $item, $here, $depth, &$count, array $kept ) {
		$title = isset( $item['title'] ) && is_string( $item['title'] ) ? sanitize_text_field( $item['title'] ) : '';
		if ( '' === $title || mb_strlen( $item['title'] ) > 300 ) {
			throw ApiError::value( esc_html( $here . '.title' ), 'Each item needs a title of at most 300 characters.' );
		}
		$type   = isset( $item['type'] ) ? $item['type'] : null;
		$target = isset( $item['target'] ) ? $item['target'] : '';
		if ( ! in_array( $target, array( '', '_blank' ), true ) ) {
			throw ApiError::value( esc_html( $here . '.target' ), 'target is "" or "_blank".' );
		}
		$own = isset( $item['id'] ) && is_int( $item['id'] ) && 'nav_menu_item' === get_post_type( $item['id'] ) ? (string) get_post_field( 'post_title', $item['id'] ) : '';
		\Connectful\Connector\Content\CodeGuard::demand( $title, $own, $here . '.title' );
		$clean = array(
			'id'     => isset( $item['id'] ) && is_int( $item['id'] ) ? $item['id'] : 0,
			'title'  => $title,
			'type'   => $type,
			'target' => $target,
		);
		if ( 'custom' === $type ) {
			$clean['url'] = self::url( isset( $item['url'] ) ? $item['url'] : null, $here . '.url' );
		} elseif ( 'post_type' === $type ) {
			$object = isset( $item['object'] ) ? $item['object'] : null;
			$id     = isset( $item['object_id'] ) && is_int( $item['object_id'] ) ? $item['object_id'] : 0;
			$post   = $id ? get_post( $id ) : null;
			$known = $clean['id'] && is_string( $object ) && isset( $kept[ $clean['id'] ] ) && $kept[ $clean['id'] ] === $object . ':' . $id;
			if ( ! $known && ( ! is_string( $object ) || ContentTypes::MEDIA === $object || ! ContentTypes::is_offered( $object ) || ! Access::is_visible( $post ) || $post->post_type !== $object ) ) {
				throw ApiError::value( esc_html( $here . '.object_id' ), 'Link to a visible post, page or other content item of that type.' );
			}
			$clean['object']    = $object;
			$clean['object_id'] = $id;
		} elseif ( 'taxonomy' === $type ) {
			$object   = isset( $item['object'] ) ? $item['object'] : null;
			$id       = isset( $item['object_id'] ) && is_int( $item['object_id'] ) ? $item['object_id'] : 0;
			$taxonomy = is_string( $object ) ? get_taxonomy( $object ) : false;
			$term     = $taxonomy && $taxonomy->public && $taxonomy->show_ui ? get_term( $id, $object ) : null;
			if ( ! $term instanceof \WP_Term ) {
				throw ApiError::value( esc_html( $here . '.object_id' ), 'Link to an existing term of a public taxonomy.' );
			}
			$clean['object']    = $object;
			$clean['object_id'] = $id;
		} else {
			throw ApiError::value( esc_html( $here . '.type' ), 'type is custom, post_type or taxonomy.' );
		}
		$clean['children'] = self::clean( isset( $item['children'] ) ? $item['children'] : array(), $here . '.children', $depth + 1, $count, $kept );
		return $clean;
	}

	/**
	 * @param mixed  $url  Raw.
	 * @param string $path Path.
	 * @return string
	 * @throws ApiError When not http(s), a site path or an anchor.
	 */
	private static function url( $url, $path ) {
		if ( ! is_string( $url ) || '' === trim( $url ) || mb_strlen( $url ) > 2000 || preg_match( '/[\s\x00-\x1f\\\\]/', $url ) ) {
			throw ApiError::value( esc_html( $path ), 'Give a link of at most 2000 characters.' );
		}
		if ( '#' === $url[0] || ( '/' === $url[0] && ( ! isset( $url[1] ) || '/' !== $url[1] ) ) ) {
			return esc_url_raw( $url );
		}
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		$clean  = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( ! in_array( strtolower( (string) $scheme ), array( 'http', 'https' ), true ) || '' === $clean ) {
			throw ApiError::value( esc_html( $path ), 'Only http and https links, site paths and #anchors.' );
		}
		return $clean;
	}

	/**
	 * @param mixed $keys Raw location keys.
	 * @return string[]
	 * @throws ApiError When a key is not a registered location.
	 */
	public static function clean_locations( $keys ) {
		$registered = array_keys( get_registered_nav_menus() );
		if ( ! is_array( $keys ) || ( $keys && array_values( $keys ) !== $keys ) ) {
			throw ApiError::value( 'locations', 'Give a list of location keys.' );
		}
		foreach ( $keys as $key ) {
			if ( ! is_string( $key ) || ! in_array( $key, $registered, true ) ) {
				throw ApiError::value( 'locations', 'This theme has no such menu location. See menu.list.' );
			}
		}
		$keys = array_values( array_unique( $keys ) );
		sort( $keys );
		return $keys;
	}

	/**
	 * Replaces the items of a menu.
	 *
	 * @param int     $menu_id Menu id.
	 * @param array[] $items   Clean tree.
	 * @throws ApiError When WordPress refuses an item.
	 */
	public static function write( $menu_id, array $items ) {
		$existing = array();
		foreach ( (array) wp_get_nav_menu_items( $menu_id, array( 'update_post_term_cache' => false ) ) as $item ) {
			$existing[] = (int) $item->db_id;
		}
		$used     = array();
		$position = 0;
		self::write_branch( $menu_id, $items, 0, $existing, $used, $position );
		foreach ( array_diff( $existing, $used ) as $gone ) {
			wp_delete_post( $gone, true );
		}
	}

	/**
	 * @param int     $menu_id  Menu id.
	 * @param array[] $items    Items.
	 * @param int     $parent   Parent item id.
	 * @param int[]   $existing Item ids of the menu.
	 * @param int[]   $used     Ids written so far.
	 * @param int     $position Running position.
	 * @throws ApiError When WordPress refuses an item.
	 */
	private static function write_branch( $menu_id, array $items, $parent, array $existing, array &$used, &$position ) {
		foreach ( $items as $item ) {
			$db   = isset( $item['id'] ) && in_array( (int) $item['id'], $existing, true ) && ! in_array( (int) $item['id'], $used, true ) ? (int) $item['id'] : 0;
			$args = array(
				'menu-item-title'     => $item['title'],
				'menu-item-type'      => $item['type'],
				'menu-item-target'    => isset( $item['target'] ) ? $item['target'] : '',
				'menu-item-parent-id' => $parent,
				'menu-item-position'  => ++$position,
				'menu-item-status'    => 'publish',
			);
			if ( $db ) {
				// What this plugin does not edit (CSS classes, link relationship, description, title attribute) stays.
				$classes = get_post_meta( $db, '_menu_item_classes', true );
				$args   += array(
					'menu-item-classes'     => is_array( $classes ) ? implode( ' ', $classes ) : '',
					'menu-item-xfn'         => (string) get_post_meta( $db, '_menu_item_xfn', true ),
					'menu-item-description' => (string) get_post_field( 'post_content', $db, 'raw' ),
					'menu-item-attr-title'  => (string) get_post_field( 'post_excerpt', $db, 'raw' ),
				);
			}
			if ( 'custom' === $item['type'] ) {
				$args['menu-item-object'] = 'custom';
				$args['menu-item-url']    = $item['url'];
			} else {
				$args['menu-item-object']    = $item['object'];
				$args['menu-item-object-id'] = (int) $item['object_id'];
			}
			$saved = wp_update_nav_menu_item( $menu_id, $db, wp_slash( $args ) );
			if ( is_wp_error( $saved ) || ! $saved ) {
				throw new ApiError( 'internal_error', 500, 'WordPress could not save a menu item.' );
			}
			$used[] = (int) $saved;
			self::write_branch( $menu_id, isset( $item['children'] ) ? $item['children'] : array(), (int) $saved, $existing, $used, $position );
		}
	}

	/**
	 * Shows the menu in exactly these locations (of the active theme).
	 *
	 * @param int      $menu_id Menu id.
	 * @param string[] $keys    Location keys.
	 */
	public static function set_locations( $menu_id, array $keys ) {
		$locations = (array) get_theme_mod( 'nav_menu_locations', array() );
		foreach ( $locations as $key => $id ) {
			if ( (int) $id === (int) $menu_id && ! in_array( $key, $keys, true ) ) {
				unset( $locations[ $key ] );
			}
		}
		foreach ( $keys as $key ) {
			$locations[ $key ] = (int) $menu_id;
		}
		set_theme_mod( 'nav_menu_locations', $locations );
	}

	/**
	 * Builds a menu again from a state() snapshot (undo of a delete).
	 *
	 * @param array $state Snapshot.
	 * @return int New menu id.
	 * @throws ApiError stale when the name is taken meanwhile.
	 */
	public static function rebuild( array $state ) {
		$id = wp_create_nav_menu( $state['name'] );
		if ( is_wp_error( $id ) ) {
			throw ApiError::stale();
		}
		self::write( (int) $id, self::from_state( $state['items'] ) );
		self::set_locations( (int) $id, array_values( array_intersect( $state['locations'], array_keys( get_registered_nav_menus() ) ) ) );
		return (int) $id;
	}

	/**
	 * A stored tree as writable items; links to content that no longer exists are dropped.
	 *
	 * @param array[] $items Items of a snapshot.
	 * @return array[]
	 */
	public static function from_state( array $items ) {
		$out = array();
		foreach ( $items as $item ) {
			if ( 'post_type' === $item['type'] && ! get_post( (int) $item['object_id'] ) ) {
				continue;
			}
			if ( 'taxonomy' === $item['type'] && ! get_term( (int) $item['object_id'], $item['object'] ) instanceof \WP_Term ) {
				continue;
			}
			$item['children'] = self::from_state( isset( $item['children'] ) ? $item['children'] : array() );
			$out[]            = $item;
		}
		return $out;
	}
}
