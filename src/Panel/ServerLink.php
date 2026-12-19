<?php
/**
 * Whether an address pushed by the service may be used.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Panel;

use Connectful\Connector\Config\Product;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Only https on the configured server origin, without user info. */
class ServerLink {

	const MAX_LENGTH = 200;

	/**
	 * @param mixed $url Address.
	 * @return bool
	 */
	public static function allows( $url ) {
		if ( ! is_string( $url ) || mb_strlen( $url ) > self::MAX_LENGTH || preg_match( '/[\\\\\s]/', $url ) ) {
			return false;
		}
		$link   = wp_parse_url( $url );
		$server = wp_parse_url( Product::server_url() );
		return isset( $link['scheme'], $link['host'] ) && 'https' === $link['scheme'] && 'https' === $server['scheme']
			&& ! isset( $link['user'] ) && ! isset( $link['pass'] )
			&& strtolower( $link['host'] ) === strtolower( $server['host'] )
			&& ( isset( $link['port'] ) ? $link['port'] : 443 ) === ( isset( $server['port'] ) ? $server['port'] : 443 );
	}
}
