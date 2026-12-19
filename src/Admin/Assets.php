<?php
/**
 * Version strings for the plugin's own CSS and JavaScript.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The file's change time joins the plugin version, so an update never serves a browser's old copy. */
class Assets {

	/**
	 * @param string $path File path inside the plugin, for example assets/admin.css.
	 * @return string For example 0.5.0.1764590000.
	 */
	public static function version( $path ) {
		$file = dirname( CONNECTFUL_CONNECTOR_FILE ) . '/' . $path;
		$time = is_file( $file ) ? (int) filemtime( $file ) : 0;
		return CONNECTFUL_CONNECTOR_VERSION . ( $time ? '.' . $time : '' );
	}
}
