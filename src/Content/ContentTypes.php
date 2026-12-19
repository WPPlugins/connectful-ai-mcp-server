<?php
/**
 * Which post types can be shared at all.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Posts, pages, media and public custom types with an admin screen. Everything else (blocks, templates,
 * revisions, menus, private types) is never reachable, whatever the settings say.
 */
class ContentTypes {

	const MEDIA    = 'attachment';
	const BUILT_IN = array( 'post', 'page', self::MEDIA );

	/** Post types of code plugins whose names do not say so (WPCode, Elementor custom code, Divi code snippets). */
	const CODE_TYPES = array( 'wpcode', 'elementor_snippet', 'et_code_snippet', 'ct_template', 'shortcoder', 'scripts', 'ad-inserter' );

	/** @return array<string,string> Type key to its label in this site's language. */
	public static function offered() {
		$types = array();
		foreach ( self::BUILT_IN as $type ) {
			$object = get_post_type_object( $type );
			if ( $object ) {
				$types[ $type ] = $object->labels->name;
			}
		}
		$custom = get_post_types(
			array(
				'public'   => true,
				'show_ui'  => true,
				'_builtin' => false,
			),
			'objects'
		);
		foreach ( $custom as $object ) {
			if ( preg_match( '/^[a-z0-9_-]{1,20}$/', $object->name ) && ! self::holds_code( $object->name ) ) {
				$types[ $object->name ] = $object->labels->name;
			}
		}
		return $types;
	}

	/**
	 * Types that store code as their content (snippet and custom CSS/JS plugins) are never offered in the
	 * WordPress.org edition, even when a plugin registers them as public.
	 *
	 * @param string $type Type key.
	 * @return bool
	 */
	public static function holds_code( $type ) {
		if ( ! \Connectful\Connector\Data\TypeCheck::REFUSE_CODE ) {
			return false;
		}
		if ( in_array( $type, self::CODE_TYPES, true ) ) {
			return true;
		}
		$words = preg_split( '/[^a-z0-9]+/', strtolower( $type ), -1, PREG_SPLIT_NO_EMPTY );
		return (bool) array_intersect( (array) $words, array( 'css', 'scss', 'js', 'javascript', 'php', 'script', 'scripts', 'snippet', 'snippets', 'code', 'html' ) );
	}

	/**
	 * @param string $type Type key.
	 * @return bool
	 */
	public static function is_offered( $type ) {
		return array_key_exists( $type, self::offered() );
	}

	/**
	 * Whether the connecting or approving user may create this type.
	 *
	 * @param string $type    Type key.
	 * @param int    $user_id User.
	 * @return bool
	 */
	public static function user_can_create( $type, $user_id ) {
		$object = self::MEDIA !== $type && self::is_offered( $type ) ? get_post_type_object( $type ) : null;
		return $object && user_can( $user_id, $object->cap->edit_posts ) && user_can( $user_id, $object->cap->create_posts );
	}
}
