<?php
/**
 * The only place that knows the brand and the server address.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Brand and endpoints. Renaming the product starts here. */
class Product {

	const NAME = 'Connectful';

	/** Name used inside AI clients (lowercase, no spaces). */
	const CLIENT_KEY = 'connectful';

	/** The Connectful service. A development copy may point elsewhere with CONNECTFUL_SERVER_URL in wp-config.php. */
	const SERVER_URL = 'https://connectful.ai';

	const ADMIN_PAGE     = 'connectful';
	const REST_NAMESPACE = 'connectful/v1';

	/** @return string Server base URL without a trailing slash. */
	public static function server_url() {
		$url = defined( 'CONNECTFUL_SERVER_URL' ) ? (string) constant( 'CONNECTFUL_SERVER_URL' ) : self::SERVER_URL;
		return untrailingslashit( $url );
	}

	/** @return string */
	public static function mcp_url() {
		return self::server_url() . '/mcp';
	}

	/** @return string Where the person manages their account and sites. */
	public static function account_url() {
		return self::server_url() . '/account';
	}

	/**
	 * @param string $connection_id Active connection id.
	 * @return string The account page of this site's connection, where its permissions are managed.
	 */
	public static function connection_url( $connection_id ) {
		return self::server_url() . '/account/connections/' . rawurlencode( $connection_id );
	}

	/** @return string Where the person adds Connectful to an AI app. */
	public static function setup_url() {
		return self::server_url() . '/setup';
	}

	/** @return string */
	public static function terms_url() {
		return self::server_url() . '/legal/terms';
	}

	/** @return string */
	public static function privacy_url() {
		return self::server_url() . '/legal/privacy';
	}
}
