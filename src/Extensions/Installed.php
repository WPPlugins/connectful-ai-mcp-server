<?php
/**
 * Installed plugins and themes, by slug.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Extensions;

use Connectful\Connector\Rest\ApiError;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A plugin slug is its folder name, or the file name without .php for a single-file plugin.
 * A theme slug is its stylesheet (folder) name.
 */
class Installed {

	const SLUG = '/^[a-z0-9][a-z0-9_.-]{0,79}\z/';

	/** Loads the wp-admin plugin functions (signed calls do not run in wp-admin). */
	public static function load() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	/**
	 * @param mixed $slug Requested slug.
	 * @return string
	 * @throws ApiError When it does not match the contract pattern.
	 */
	public static function slug( $slug ) {
		if ( ! is_string( $slug ) || ! preg_match( self::SLUG, $slug ) || false !== strpos( $slug, '..' ) ) {
			throw ApiError::invalid( 'Bad argument: slug.' );
		}
		return $slug;
	}

	/**
	 * @param string $file Plugin basename, e.g. akismet/akismet.php.
	 * @return string
	 */
	public static function slug_of( $file ) {
		return false !== strpos( $file, '/' ) ? dirname( $file ) : basename( $file, '.php' );
	}

	/** @return array<string,array{file: string, name: string, version: string}> Slug to plugin. */
	public static function plugins() {
		self::load();
		$plugins = array();
		foreach ( get_plugins() as $file => $data ) {
			$slug = self::slug_of( $file );
			if ( ! isset( $plugins[ $slug ] ) ) {
				$plugins[ $slug ] = array(
					'file'    => $file,
					'name'    => (string) $data['Name'],
					'version' => (string) $data['Version'],
				);
			}
		}
		return $plugins;
	}

	/**
	 * @param string $slug Slug.
	 * @return array|null
	 */
	public static function plugin( $slug ) {
		$plugins = self::plugins();
		return isset( $plugins[ $slug ] ) ? $plugins[ $slug ] : null;
	}

	/** @return string Slug of this connector, which can never be deactivated or updated. */
	public static function connector_slug() {
		return self::slug_of( plugin_basename( CONNECTFUL_CONNECTOR_FILE ) );
	}

	/**
	 * @param string $slug Stylesheet.
	 * @return \WP_Theme|null An installed theme without errors.
	 */
	public static function theme( $slug ) {
		$theme = wp_get_theme( $slug );
		return $theme->exists() && ! $theme->errors() ? $theme : null;
	}

	/**
	 * @param string $version Raw version header.
	 * @return string Only the characters the contract allows, at most 32.
	 */
	public static function version( $version ) {
		return substr( (string) preg_replace( '/[^0-9A-Za-z.+_-]/', '', (string) $version ), 0, 32 );
	}

}
