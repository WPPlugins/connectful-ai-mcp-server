<?php
/**
 * The site's own global styles of a block theme (Site Editor, Styles).
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Areas;

use Connectful\Connector\Rest\ApiError;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Only "styles" and "settings"; core's own filter removes unsafe CSS before anything is stored. */
class GlobalStyles {

	const MAX_BYTES = 65536;
	const MAX_DEPTH = 20;

	/** @return bool */
	public static function available() {
		return function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() && class_exists( 'WP_Theme_JSON_Resolver' ) && class_exists( 'WP_Theme_JSON' );
	}

	/** @return array|null {styles, settings} or null for classic themes. */
	public static function read() {
		if ( ! self::available() ) {
			return null;
		}
		$post = \WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme() );
		$data = isset( $post['post_content'] ) ? json_decode( (string) $post['post_content'], true ) : null;
		return array(
			'styles'   => isset( $data['styles'] ) && is_array( $data['styles'] ) ? $data['styles'] : array(),
			'settings' => isset( $data['settings'] ) && is_array( $data['settings'] ) ? $data['settings'] : array(),
		);
	}

	/**
	 * @param mixed $value Requested object.
	 * @return array Cleaned {styles, settings}.
	 * @throws ApiError When not a block theme or the value does not fit.
	 */
	public static function clean( $value ) {
		if ( ! self::available() ) {
			throw ApiError::unsupported( 'Global styles exist only for block themes.' );
		}
		if ( ! is_array( $value ) || ( $value && array_values( $value ) === $value ) || array_diff( array_keys( $value ), array( 'styles', 'settings' ) ) ) {
			throw ApiError::value( 'global_styles', 'An object with only "styles" and "settings".' );
		}
		foreach ( array( 'styles', 'settings' ) as $key ) {
			if ( isset( $value[ $key ] ) && ( ! is_array( $value[ $key ] ) || ( $value[ $key ] && array_values( $value[ $key ] ) === $value[ $key ] ) ) ) {
				throw ApiError::value( esc_html( 'global_styles.' . $key ), 'Must be an object.' );
			}
		}
		if ( strlen( Images::json( $value ) ) > self::MAX_BYTES || self::depth( $value ) > self::MAX_DEPTH ) {
			throw ApiError::value( 'global_styles', 'At most 64 KB and 20 levels deep.' );
		}
		// A value the stored styles already hold at the same place is kept as it is (custom CSS an administrator
		// added stays); every other value is checked.
		$stored = self::read();
		self::check_strings( $value, 'global_styles', $stored );
		self::refuse_css( $value, 'global_styles', $stored );
		$theme_json = array(
			'version'  => \WP_Theme_JSON::LATEST_SCHEMA,
			'styles'   => isset( $value['styles'] ) ? $value['styles'] : array(),
			'settings' => isset( $value['settings'] ) ? $value['settings'] : array(),
		);
		$safe = \WP_Theme_JSON::remove_insecure_properties( $theme_json );
		return array(
			'styles'   => isset( $safe['styles'] ) && is_array( $safe['styles'] ) ? $safe['styles'] : array(),
			'settings' => isset( $safe['settings'] ) && is_array( $safe['settings'] ) ? $safe['settings'] : array(),
		);
	}

	/**
	 * @param array $value Cleaned {styles, settings}.
	 * @throws ApiError When WordPress refuses.
	 */
	public static function write( array $value ) {
		$id = \WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
		if ( ! $id ) {
			throw new ApiError( 'internal_error', 500, 'The global styles could not be saved.' );
		}
		$content = array(
			'version'                     => \WP_Theme_JSON::LATEST_SCHEMA,
			'isGlobalStylesUserThemeJSON' => true,
		);
		if ( $value['styles'] ) {
			$content['styles'] = $value['styles'];
		}
		if ( $value['settings'] ) {
			$content['settings'] = $value['settings'];
		}
		$json = Images::json( $content );
		$result = wp_update_post(
			wp_slash(
				array(
					'ID'           => $id,
					'post_content' => $json,
				)
			),
			true
		);
		if ( is_wp_error( $result ) ) {
			throw new ApiError( 'internal_error', 500, 'The global styles could not be saved.' );
		}
		clean_post_cache( $id );
		if ( class_exists( 'WP_Theme_JSON_Resolver' ) && method_exists( 'WP_Theme_JSON_Resolver', 'clean_cached_data' ) ) {
			\WP_Theme_JSON_Resolver::clean_cached_data();
		}
	}

	/**
	 * Core keeps some values as they are, so markup and script-like CSS are refused here first.
	 *
	 * @param mixed  $value  Value.
	 * @param string $path   Dotted path.
	 * @param mixed  $stored The stored value at the same place, null when none.
	 * @throws ApiError invalid_value on the first unsafe string.
	 */
	private static function check_strings( $value, $path, $stored = null ) {
		if ( is_string( $value ) && is_string( $stored ) && $value === $stored ) {
			return;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				if ( ! preg_match( '/^[A-Za-z0-9_:\/.-]{1,100}$/', (string) $key ) ) {
					throw ApiError::value( esc_html( $path ), 'Keys are short names of theme.json.' );
				}
				self::check_strings( $item, $path . '.' . $key, is_array( $stored ) && isset( $stored[ $key ] ) ? $stored[ $key ] : null );
			}
			return;
		}
		if ( is_string( $value ) && preg_match( '/[<>\\\\]|javascript:|expression\s*\(|@import|behavior\s*:|-moz-binding|<\/?style/i', $value ) ) {
			throw ApiError::value( esc_html( $path ), 'This value contains markup or script-like CSS.' );
		}
		// Custom CSS (a "css" key) is whole rules, written only by the edition that writes custom CSS; this edition's
		// own check above still applies to it. Every other value is a design value.
		if ( ! \Connectful\Connector\Data\TypeCheck::REFUSE_CODE && 'css' === substr( (string) strrchr( '.' . $path, '.' ), 1 ) ) {
			return;
		}
		if ( is_string( $value ) && preg_match( '/[\x00-\x1f\x7f]/', $value ) ) {
			throw ApiError::value( esc_html( $path ), 'Control characters are not allowed in design values.' );
		}
		// A design value is one CSS value: braces or a semicolon would end the declaration or the rule it is printed
		// in and start CSS of its own.
		if ( is_string( $value ) && ( preg_match( '/[{};]/', $value ) || \Connectful\Connector\Data\TypeCheck::css_breakout( $value ) || \Connectful\Connector\Data\TypeCheck::script_url( $value ) ) ) {
			throw ApiError::value( esc_html( $path ), 'A design value is a single CSS value: braces, semicolons and script links are not allowed.' );
		}
		// Fonts and images come from this site (its media library or theme files), never from another host.
		if ( is_string( $value ) && preg_match_all( '#(?:https?:)?//([^/\s\'")]+)#i', $value, $hosts ) ) {
			$own = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			foreach ( $hosts[1] as $host ) {
				if ( strtolower( preg_replace( '/:\d+$/', '', $host ) ) !== $own ) {
					throw ApiError::value( esc_html( $path ), 'Fonts and images in global styles come from this site: upload them to the media library first.' );
				}
			}
		}
	}

	/**
	 * @param mixed $value Value.
	 * @return int Nesting depth.
	 */
	private static function depth( $value ) {
		if ( ! is_array( $value ) ) {
			return 0;
		}
		$max = 0;
		foreach ( $value as $item ) {
			$max = max( $max, self::depth( $item ) );
			if ( $max > self::MAX_DEPTH ) {
				break;
			}
		}
		return $max + 1;
	}
	/**
	 * Global styles take design values only: a free-form css string (styles.css, a block's css) is custom CSS,
	 * which this edition does not write.
	 *
	 * @param mixed  $value Part of the request.
	 * @param string $path  Where it sits, for the error.
	 * @param mixed  $stored The stored value at the same place.
	 * @throws ApiError invalid_value on a css key.
	 */
	private static function refuse_css( $value, $path, $stored = null ) {
		if ( ! is_array( $value ) ) {
			return;
		}
		foreach ( $value as $key => $child ) {
			$old = is_array( $stored ) && isset( $stored[ $key ] ) ? $stored[ $key ] : null;
			if ( 'css' === $key && $child !== $old ) {
				throw ApiError::value( esc_html( $path . '.css' ), 'Custom CSS is not written by this edition of the plugin. Use design values.' );
			}
			self::refuse_css( $child, $path . '.' . $key, $old );
		}
	}
}
