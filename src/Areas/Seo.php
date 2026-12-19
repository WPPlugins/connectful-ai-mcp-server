<?php
/**
 * SEO fields of the SEO plugin in use.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Areas;

use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Write\State;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Fixed field map per provider: the assistant names fields, never meta keys. */
class Seo {

	const KEYS    = array( 'title', 'description', 'canonical', 'focus_keyword', 'og_title', 'og_description', 'og_image', 'noindex' );
	const URLS    = array( 'canonical', 'og_image' );
	const LIMITS  = array(
		'title'          => 300,
		'description'    => 1000,
		'canonical'      => 2000,
		'focus_keyword'  => 200,
		'og_title'       => 300,
		'og_description' => 1000,
		'og_image'       => 2000,
	);
	const PLUGINS = array(
		'yoast'     => array( 'WPSEO_VERSION', array( 'wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php' ) ),
		'rank_math' => array( 'RANK_MATH_VERSION', array( 'seo-by-rank-math/rank-math.php' ) ),
		'seopress'  => array( 'SEOPRESS_VERSION', array( 'wp-seopress/seopress.php' ) ),
		'aioseo'    => array( 'AIOSEO_VERSION', array( 'all-in-one-seo-pack/all_in_one_seo_pack.php', 'all-in-one-seo-pack-pro/all_in_one_seo_pack.php' ) ),
		'surerank'  => array( 'SURERANK_VERSION', array( 'surerank/surerank.php' ) ),
		'siteseo'   => array( 'SITESEO_VERSION', array( 'siteseo/siteseo.php' ) ),
	);
	/** Providers whose fields live in post meta, so they can be written. */
	const META = array(
		'yoast'     => array(
			'title'          => '_yoast_wpseo_title',
			'description'    => '_yoast_wpseo_metadesc',
			'canonical'      => '_yoast_wpseo_canonical',
			'focus_keyword'  => '_yoast_wpseo_focuskw',
			'og_title'       => '_yoast_wpseo_opengraph-title',
			'og_description' => '_yoast_wpseo_opengraph-description',
			'og_image'       => '_yoast_wpseo_opengraph-image',
			'noindex'        => '_yoast_wpseo_meta-robots-noindex',
		),
		'rank_math' => array(
			'title'          => 'rank_math_title',
			'description'    => 'rank_math_description',
			'canonical'      => 'rank_math_canonical_url',
			'focus_keyword'  => 'rank_math_focus_keyword',
			'og_title'       => 'rank_math_facebook_title',
			'og_description' => 'rank_math_facebook_description',
			'og_image'       => 'rank_math_facebook_image',
			'noindex'        => 'rank_math_robots',
		),
		'seopress'  => array(
			'title'          => '_seopress_titles_title',
			'description'    => '_seopress_titles_desc',
			'canonical'      => '_seopress_robots_canonical',
			'focus_keyword'  => '_seopress_analysis_target_kw',
			'og_title'       => '_seopress_social_fb_title',
			'og_description' => '_seopress_social_fb_desc',
			'og_image'       => '_seopress_social_fb_img',
			'noindex'        => '_seopress_robots_index',
		),
		'siteseo'   => array(
			'title'          => '_siteseo_titles_title',
			'description'    => '_siteseo_titles_desc',
			'canonical'      => '_siteseo_robots_canonical',
			'focus_keyword'  => '_siteseo_analysis_target_kw',
			'og_title'       => '_siteseo_social_fb_title',
			'og_description' => '_siteseo_social_fb_desc',
			'og_image'       => '_siteseo_social_fb_img',
			'noindex'        => '_siteseo_robots_index',
		),
		// SureRank keeps groups of fields in one array meta: "meta/key" names a key inside it.
		'surerank'  => array(
			'title'          => 'surerank_settings_general/page_title',
			'description'    => 'surerank_settings_general/page_description',
			'canonical'      => 'surerank_settings_general/canonical_url',
			'focus_keyword'  => 'surerank_settings_general/focus_keyword',
			'og_title'       => 'surerank_settings_social/facebook_title',
			'og_description' => 'surerank_settings_social/facebook_description',
			'og_image'       => 'surerank_settings_social/facebook_image_url',
			'noindex'        => 'surerank_settings_post_no_index',
		),
	);
	/** Values that say "noindex" for providers storing yes/no text. */
	const YES = array( 'seopress', 'siteseo', 'surerank' );

	/** @return string yoast, rank_math, seopress, aioseo or none. */
	public static function provider() {
		$active = (array) get_option( 'active_plugins', array() );
		foreach ( self::PLUGINS as $name => $plugin ) {
			if ( defined( $plugin[0] ) || array_intersect( $plugin[1], $active ) ) {
				return $name;
			}
		}
		return 'none';
	}

	/**
	 * @param string $provider Provider.
	 * @return string[] Keys seo.set accepts.
	 */
	public static function supported( $provider ) {
		return isset( self::META[ $provider ] ) ? self::KEYS : array();
	}

	/**
	 * @param string $provider Provider.
	 * @param int    $id       Post id.
	 * @return array<string,string|bool>
	 */
	public static function fields( $provider, $id ) {
		if ( 'aioseo' === $provider ) {
			return self::aioseo( $id );
		}
		$fields = array();
		foreach ( self::KEYS as $key ) {
			$fields[ $key ] = 'noindex' === $key ? false : '';
		}
		if ( ! isset( self::META[ $provider ] ) ) {
			return $fields;
		}
		foreach ( self::META[ $provider ] as $key => $slot ) {
			list( $meta, $sub ) = self::slot( $slot );
			$value              = get_post_meta( $id, $meta, true );
			if ( null !== $sub ) {
				$value = is_array( $value ) && isset( $value[ $sub ] ) ? $value[ $sub ] : '';
			}
			if ( 'noindex' === $key ) {
				$fields[ $key ] = self::noindex_of( $provider, $value );
			} else {
				$fields[ $key ] = is_scalar( $value ) ? (string) $value : '';
			}
		}
		return $fields;
	}

	/**
	 * @param string $provider Provider.
	 * @param int    $id       Post id.
	 * @return string Revision hash.
	 */
	public static function hash( $provider, $id ) {
		return Images::hash( Images::json( array( $provider, self::fields( $provider, $id ) ) ) );
	}

	/**
	 * Snapshots to write for the requested fields; '' (or false for noindex) removes the value.
	 *
	 * @param string $provider Meta provider.
	 * @param int    $id       Post id.
	 * @param mixed  $fields   Raw fields object.
	 * @return array[] Snapshots of changed cells.
	 * @throws ApiError On bad values.
	 */
	public static function writes( $provider, $id, $fields ) {
		if ( ! is_array( $fields ) || ! $fields || array_values( $fields ) === $fields ) {
			throw ApiError::invalid( 'Bad argument: fields.' );
		}
		$current = self::fields( $provider, $id );
		$writes  = array();
		$arrays  = array();
		foreach ( $fields as $key => $value ) {
			if ( ! in_array( $key, self::KEYS, true ) ) {
				throw ApiError::unsupported( esc_html( 'The SEO plugin has no field ' . sanitize_key( $key ) . '.' ) );
			}
			list( $meta, $sub ) = self::slot( self::META[ $provider ][ $key ] );
			$cell               = array(
				'k'   => 'meta',
				'id'  => $id,
				'key' => $meta,
			);
			if ( 'noindex' === $key ) {
				if ( ! is_bool( $value ) ) {
					throw ApiError::value( 'fields.noindex', 'noindex is true or false.' );
				}
				if ( $value !== $current['noindex'] ) {
					$writes[] = self::noindex_write( $provider, $cell, $value );
				}
				continue;
			}
			$clean = self::text( $key, $value );
			\Connectful\Connector\Content\CodeGuard::demand( $clean, is_string( $current[ $key ] ) ? $current[ $key ] : '', 'fields.' . $key );
			if ( $clean === $current[ $key ] ) {
				continue;
			}
			if ( null === $sub ) {
				$writes[] = array(
					'cell'   => $cell,
					'exists' => '' !== $clean,
					'value'  => '' === $clean ? null : $clean,
				);
				continue;
			}
			// One array meta holds several fields: change only this key and keep the others.
			if ( ! isset( $arrays[ $meta ] ) ) {
				$stored          = State::read( array( $cell ) )[0]['value'];
				$arrays[ $meta ] = array(
					'cell'  => $cell,
					'value' => is_array( $stored ) ? $stored : array(),
				);
			}
			if ( '' === $clean ) {
				unset( $arrays[ $meta ]['value'][ $sub ] );
			} else {
				$arrays[ $meta ]['value'][ $sub ] = $clean;
			}
			if ( 'facebook_image_url' === $sub ) {
				// The stored id and size belong to the old image.
				unset( $arrays[ $meta ]['value']['facebook_image_id'], $arrays[ $meta ]['value']['facebook_image_width'], $arrays[ $meta ]['value']['facebook_image_height'] );
			}
		}
		foreach ( $arrays as $array ) {
			$writes[] = array(
				'cell'   => $array['cell'],
				'exists' => (bool) $array['value'],
				'value'  => $array['value'] ? $array['value'] : null,
			);
		}
		return $writes;
	}

	/**
	 * @param string $key   Field.
	 * @param mixed  $value Raw.
	 * @return string
	 * @throws ApiError When it does not fit.
	 */
	private static function text( $key, $value ) {
		if ( ! is_string( $value ) || mb_strlen( $value ) > self::LIMITS[ $key ] ) {
			throw ApiError::value( esc_html( 'fields.' . $key ), esc_html( 'A string of at most ' . self::LIMITS[ $key ] . ' characters.' ) );
		}
		if ( '' === $value ) {
			return '';
		}
		if ( in_array( $key, self::URLS, true ) ) {
			$clean = esc_url_raw( $value, array( 'http', 'https' ) );
			if ( '' === $clean || ! preg_match( '#^https?://#i', $value ) ) {
				throw ApiError::value( esc_html( 'fields.' . $key ), 'Use an http or https address.' );
			}
			return $clean;
		}
		return in_array( $key, array( 'description', 'og_description' ), true ) ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
	}

	/**
	 * @param string $provider Provider.
	 * @param mixed  $stored   Meta value.
	 * @return bool
	 */
	private static function noindex_of( $provider, $stored ) {
		if ( 'rank_math' === $provider ) {
			return is_array( $stored ) && in_array( 'noindex', $stored, true );
		}
		return in_array( $provider, self::YES, true ) ? 'yes' === $stored : '1' === (string) $stored;
	}

	/**
	 * @param string $provider Provider.
	 * @param array  $cell     Meta cell.
	 * @param bool   $on       Wanted noindex.
	 * @return array Snapshot.
	 */
	private static function noindex_write( $provider, array $cell, $on ) {
		if ( 'rank_math' === $provider ) {
			$robots   = State::read( array( $cell ) )[0]['value'];
			$robots   = array_values( array_diff( is_array( $robots ) ? $robots : array(), array( 'index', 'noindex' ) ) );
			$robots[] = $on ? 'noindex' : 'index';
			return array(
				'cell'   => $cell,
				'exists' => true,
				'value'  => $robots,
			);
		}
		if ( 'surerank' === $provider ) {
			// SureRank reads "no" as an explicit index that overrides its post type default.
			return array(
				'cell'   => $cell,
				'exists' => true,
				'value'  => $on ? 'yes' : 'no',
			);
		}
		return array(
			'cell'   => $cell,
			'exists' => $on,
			'value'  => $on ? ( in_array( $provider, self::YES, true ) ? 'yes' : '1' ) : null,
		);
	}

	/**
	 * @param string $slot Meta key, or "meta/key" for a key inside an array meta.
	 * @return array{0:string,1:string|null} Meta key and key inside it.
	 */
	private static function slot( $slot ) {
		$parts = explode( '/', $slot, 2 );
		return array( $parts[0], isset( $parts[1] ) ? $parts[1] : null );
	}

	/**
	 * Asks the SEO plugin to refresh its own cached output for the item after a write.
	 *
	 * @param string $provider Provider.
	 * @param int    $id       Post id.
	 */
	public static function purge( $provider, $id ) {
		if ( 'surerank' === $provider && is_callable( array( '\SureRank\Inc\Functions\Cache_Purge', 'purge_post' ) ) ) {
			\SureRank\Inc\Functions\Cache_Purge::purge_post( $id );
		}
	}

	/**
	 * All in One SEO keeps its fields in its own table; they are read, never written.
	 *
	 * @param int $id Post id.
	 * @return array
	 */
	private static function aioseo( $id ) {
		global $wpdb;
		$fields = array_fill_keys( self::KEYS, '' );
		$fields['noindex'] = false;
		$table             = $wpdb->prefix . 'aioseo_posts';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only lookup in another plugin's table.
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
			return $fields;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only lookup in another plugin's table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d', $table, $id ), ARRAY_A );
		if ( ! $row ) {
			return $fields;
		}
		$map = array(
			'title'          => 'title',
			'description'    => 'description',
			'canonical'      => 'canonical_url',
			'og_title'       => 'og_title',
			'og_description' => 'og_description',
			'og_image'       => 'og_image_custom_url',
		);
		foreach ( $map as $key => $column ) {
			$fields[ $key ] = isset( $row[ $column ] ) ? (string) $row[ $column ] : '';
		}
		$phrases                 = isset( $row['keyphrases'] ) ? json_decode( (string) $row['keyphrases'], true ) : null;
		$fields['focus_keyword'] = isset( $phrases['focus']['keyphrase'] ) && is_string( $phrases['focus']['keyphrase'] ) ? $phrases['focus']['keyphrase'] : '';
		$fields['noindex']       = ! empty( $row['robots_noindex'] );
		return $fields;
	}
}
