<?php
/**
 * Plugin Name:       Connectful – AI MCP Server
 * Description:       Lets your AI assistant work on your site from Claude, ChatGPT or Cursor, within the permissions you set. Risky changes wait for your approval.
 * Version:           0.6.4
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            Connectful
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       connectful-ai-mcp-server
 *
 * @package Connectful\Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CONNECTFUL_CONNECTOR_VERSION', '0.6.4' );
define( 'CONNECTFUL_CONNECTOR_FILE', __FILE__ );

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'Connectful\\Connector\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$path = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_file( $path ) ) {
			require $path;
		}
	}
);

register_activation_hook( __FILE__, array( 'Connectful\\Connector\\Storage\\Schema', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Connectful\\Connector\\Storage\\Schema', 'deactivate' ) );
add_action( 'plugins_loaded', array( new Connectful\Connector\Plugin(), 'register' ) );
