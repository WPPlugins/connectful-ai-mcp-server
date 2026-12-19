<?php
/**
 * Pages whose real content lives in a page builder.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** On these pages post_content is generated or ignored, so writing it would break or be lost. */
class Builders {

	/** Meta key => value that marks the builder as in use ('*' = any non-empty value). */
	const MARKERS = array(
		'_elementor_edit_mode'   => array( 'Elementor', 'builder' ),
		'_et_pb_use_builder'     => array( 'Divi', 'on' ),
		'_fl_builder_enabled'    => array( 'Beaver Builder', '*' ),
		'_bricks_editor_mode'    => array( 'Bricks', 'bricks' ),
		'ct_builder_shortcodes'  => array( 'Oxygen', '*' ),
		'_ct_builder_json'       => array( 'Oxygen', '*' ),
		'_breakdance_data'       => array( 'Breakdance', '*' ),
		'brizy_post_uid'         => array( 'Brizy', '*' ),
		'panels_data'            => array( 'SiteOrigin Page Builder', '*' ),
		'tcb_editor_enabled'     => array( 'Thrive Architect', '*' ),
		'_wpb_vc_js_status'      => array( 'WPBakery', 'true' ),
		'_themify_builder_settings_json' => array( 'Themify Builder', '*' ),
		// SeedProd: landing pages, and WordPress pages edited with SeedProd. Its layout JSON is post_content_filtered.
		'_seedprod_page'                 => array( 'SeedProd', '1' ),
		'_seedprod_edited_with_seedprod' => array( 'SeedProd', '1' ),
	);

	/**
	 * SeedProd marks its pages with meta, or (since 6.x) only by its JSON in post_content_filtered, which other
	 * plugins may also use: the JSON counts only when it carries SeedProd's template_id.
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	public static function is_seedprod( \WP_Post $post ) {
		foreach ( array( '_seedprod_page', '_seedprod_edited_with_seedprod' ) as $key ) {
			if ( '1' === (string) get_post_meta( $post->ID, $key, true ) ) {
				return true;
			}
		}
		if ( '' === (string) $post->post_content_filtered ) {
			return false;
		}
		$decoded = json_decode( (string) $post->post_content_filtered, true );
		return is_array( $decoded ) && isset( $decoded['template_id'] );
	}

	/**
	 * @param \WP_Post $post Post.
	 * @return string|null Builder name, or null when post_content is the real content.
	 */
	public static function managing( \WP_Post $post ) {
		foreach ( self::MARKERS as $key => $marker ) {
			$value = get_post_meta( $post->ID, $key, true );
			if ( ( '*' === $marker[1] && ! empty( $value ) ) || ( '*' !== $marker[1] && $marker[1] === $value ) ) {
				return $marker[0];
			}
		}
		return self::is_seedprod( $post ) ? 'SeedProd' : null;
	}
}
