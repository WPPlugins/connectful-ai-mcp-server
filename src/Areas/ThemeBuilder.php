<?php
/**
 * Display conditions of theme-builder templates (Elementor Pro, Divi).
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Areas;

use Connectful\Connector\Rest\ApiError;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The storage below follows both builders' documented formats and is covered by the end-to-end tests with stored
 * data in those formats. Every third-party call is guarded and wrapped in try/catch.
 *
 * Elementor Pro: templates are elementor_library posts, _elementor_template_type says the location, and
 *   _elementor_conditions holds strings such as "include/general" or "include/singular/page/12". Pro keeps a
 *   lookup of all conditions in the option elementor_pro_theme_builder_conditions.
 * Divi: templates are et_template posts; _et_use_on and _et_exclude_from hold one value per row, such as
 *   "singular:post_type:page:all". Here they read as "use_on:<value>" and "exclude_from:<value>".
 */
class ThemeBuilder {

	const MAX_CONDITIONS = 50;
	const MAX_TEMPLATES  = 200;

	/** Elementor template types that the theme builder places on the site through conditions. */
	const ELEMENTOR_TYPES = array( 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'search-results', 'error-404', 'product', 'product-archive', 'loop-item' );

	const ELEMENTOR_CACHE_OPTION = 'elementor_pro_theme_builder_conditions';

	const DIVI_META = array(
		'use_on'       => '_et_use_on',
		'exclude_from' => '_et_exclude_from',
	);

	/** Any condition: a lowercase head, then up to six : or / separated parts. */
	const PATTERN = '/^[a-z_]+(?:[:\/][A-Za-z0-9_-]+){0,6}\z/';

	/** @return string|null elementor, divi or null. */
	public static function builder() {
		if ( defined( 'ELEMENTOR_PRO_VERSION' ) && post_type_exists( 'elementor_library' ) ) {
			return 'elementor';
		}
		if ( post_type_exists( 'et_template' ) ) {
			return 'divi';
		}
		return null;
	}

	/**
	 * @param string $builder elementor or divi.
	 * @return array[] {id, kind, title, conditions}
	 */
	public static function templates( $builder ) {
		$query = array(
			'post_type'        => 'elementor' === $builder ? 'elementor_library' : 'et_template',
			'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page'   => self::MAX_TEMPLATES,
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'no_found_rows'    => true,
		);
		if ( 'elementor' === $builder ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Templates are few.
			$query['meta_query'] = array(
				array(
					'key'     => '_elementor_template_type',
					'value'   => self::ELEMENTOR_TYPES,
					'compare' => 'IN',
				),
			);
		}
		$list = array();
		foreach ( get_posts( $query ) as $post ) {
			$list[] = array(
				'id'         => (int) $post->ID,
				'kind'       => self::kind( $builder, $post ),
				'title'      => wp_strip_all_tags( (string) $post->post_title ),
				'conditions' => self::conditions( $builder, (int) $post->ID ),
			);
		}
		return $list;
	}

	/**
	 * @param string   $builder Builder.
	 * @param \WP_Post $post    Template.
	 * @return string
	 */
	private static function kind( $builder, \WP_Post $post ) {
		if ( 'elementor' === $builder ) {
			return (string) get_post_meta( $post->ID, '_elementor_template_type', true );
		}
		return '1' === (string) get_post_meta( $post->ID, '_et_default', true ) ? 'default' : 'template';
	}

	/**
	 * @param string $builder Builder.
	 * @param int    $id      Template id.
	 * @return string[]
	 */
	public static function conditions( $builder, $id ) {
		if ( 'elementor' === $builder ) {
			$stored = get_post_meta( $id, '_elementor_conditions', true );
			return is_array( $stored ) ? array_values( array_filter( array_map( 'strval', $stored ), 'strlen' ) ) : array();
		}
		$list = array();
		foreach ( self::DIVI_META as $prefix => $key ) {
			foreach ( (array) get_post_meta( $id, $key, false ) as $value ) {
				if ( is_string( $value ) && '' !== $value ) {
					$list[] = $prefix . ':' . $value;
				}
			}
		}
		return $list;
	}

	/**
	 * @param string $builder Builder.
	 * @param int    $id      Template id.
	 * @return \WP_Post
	 * @throws ApiError not_found when it is not a template of the builder.
	 */
	public static function template( $builder, $id ) {
		$post = get_post( $id );
		$type = 'elementor' === $builder ? 'elementor_library' : 'et_template';
		if ( ! $post || $type !== $post->post_type || 'trash' === $post->post_status ) {
			throw ApiError::not_found();
		}
		if ( 'elementor' === $builder && ! in_array( (string) get_post_meta( $post->ID, '_elementor_template_type', true ), self::ELEMENTOR_TYPES, true ) ) {
			throw ApiError::not_found();
		}
		return $post;
	}

	/**
	 * @param string $builder Builder.
	 * @param mixed  $sent    Conditions from the request.
	 * @return string[] Unique, in order.
	 * @throws ApiError invalid_value naming the bad entry.
	 */
	public static function validate( $builder, $sent ) {
		if ( ! is_array( $sent ) || ( $sent && array_values( $sent ) !== $sent ) || count( $sent ) > self::MAX_CONDITIONS ) {
			throw ApiError::value( 'conditions', esc_html( 'Expected a list of at most ' . self::MAX_CONDITIONS . ' conditions.' ) );
		}
		$shape = 'elementor' === $builder
			? '/^(?:include|exclude)(?:\/[A-Za-z0-9_-]+){1,3}\z/'
			: '/^(?:use_on|exclude_from):[a-z_]+(?::[A-Za-z0-9_-]+){0,5}\z/';
		$hint  = 'elementor' === $builder ? 'include/<name>[/<sub_name>[/<id>]] or exclude/...' : 'use_on:<value> or exclude_from:<value>';
		$list  = array();
		foreach ( $sent as $i => $condition ) {
			if ( ! is_string( $condition ) || strlen( $condition ) > 200 || ! preg_match( self::PATTERN, $condition ) || ! preg_match( $shape, $condition ) ) {
				throw ApiError::value( esc_html( 'conditions.' . $i ), esc_html( 'Expected a condition like ' . $hint . '.' ) );
			}
			$list[ $condition ] = true;
		}
		return array_keys( $list );
	}

	/**
	 * @param string   $builder    Builder.
	 * @param int      $id         Template id.
	 * @param string[] $conditions Validated conditions.
	 */
	public static function save( $builder, $id, array $conditions ) {
		if ( 'elementor' === $builder ) {
			self::save_elementor( $id, $conditions );
		} else {
			self::save_divi( $id, $conditions );
		}
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
	}

	/**
	 * Through Pro's conditions manager when there is one (it saves the meta and rebuilds its lookup); the meta is
	 * read back and written directly when the manager is missing or stored something else.
	 *
	 * @param int      $id         Template id.
	 * @param string[] $conditions Conditions.
	 */
	private static function save_elementor( $id, array $conditions ) {
		$manager = self::elementor_manager();
		if ( $manager && method_exists( $manager, 'save_conditions' ) ) {
			$parts = array();
			foreach ( $conditions as $condition ) {
				$split   = explode( '/', $condition );
				$parts[] = array(
					'type'     => $split[0],
					'name'     => isset( $split[1] ) ? $split[1] : '',
					'sub_name' => isset( $split[2] ) ? $split[2] : '',
					'sub_id'   => isset( $split[3] ) ? $split[3] : '',
				);
			}
			try {
				$manager->save_conditions( $id, $parts );
			} catch ( \Throwable $error ) {
				unset( $error );
			}
			wp_cache_delete( $id, 'post_meta' );
			if ( self::conditions( 'elementor', $id ) === $conditions ) {
				return;
			}
		}
		if ( $conditions ) {
			update_post_meta( $id, '_elementor_conditions', wp_slash( $conditions ) );
		} else {
			delete_post_meta( $id, '_elementor_conditions' );
		}
		$regenerated = false;
		try {
			if ( $manager && method_exists( $manager, 'get_cache' ) ) {
				$cache = $manager->get_cache();
				if ( is_object( $cache ) && method_exists( $cache, 'regenerate' ) ) {
					$cache->regenerate();
					$regenerated = true;
				}
			}
		} catch ( \Throwable $error ) {
			$regenerated = false;
		}
		if ( ! $regenerated ) {
			// Not verified: Pro is expected to rebuild the lookup when the option is missing.
			delete_option( self::ELEMENTOR_CACHE_OPTION );
		}
	}

	/** @return object|null Elementor Pro's conditions manager. */
	private static function elementor_manager() {
		$module = '\ElementorPro\Modules\ThemeBuilder\Module';
		try {
			if ( class_exists( $module ) && method_exists( $module, 'instance' ) ) {
				$instance = $module::instance();
				if ( is_object( $instance ) && method_exists( $instance, 'get_conditions_manager' ) ) {
					$manager = $instance->get_conditions_manager();
					return is_object( $manager ) ? $manager : null;
				}
			}
		} catch ( \Throwable $error ) {
			return null;
		}
		return null;
	}

	/**
	 * @param int      $id         Template id.
	 * @param string[] $conditions use_on:/exclude_from: conditions.
	 */
	private static function save_divi( $id, array $conditions ) {
		foreach ( self::DIVI_META as $prefix => $key ) {
			delete_post_meta( $id, $key );
			foreach ( $conditions as $condition ) {
				if ( 0 === strpos( $condition, $prefix . ':' ) ) {
					add_post_meta( $id, $key, wp_slash( substr( $condition, strlen( $prefix ) + 1 ) ) );
				}
			}
		}
		try {
			if ( class_exists( '\ET_Core_PageResource' ) && method_exists( '\ET_Core_PageResource', 'remove_static_resources' ) ) {
				\ET_Core_PageResource::remove_static_resources( 'all', 'all' );
			}
			if ( function_exists( 'et_theme_builder_clear_wp_cache' ) ) {
				et_theme_builder_clear_wp_cache( 'all' );
			}
		} catch ( \Throwable $error ) {
			unset( $error );
		}
	}
}
