<?php
/**
 * Public addresses only, resolved once and pinned for the download.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Areas;

use Connectful\Connector\Rest\ApiError;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A name is resolved for A and AAAA records once. If any address is not public the name is refused; otherwise
 * the connection goes to one checked address (CURLOPT_RESOLVE), so a second lookup cannot rebind it.
 */
class PublicAddress {

	/** Ranges that are never fetched: private, loopback, link-local, CGNAT, documentation, multicast, reserved. */
	const BLOCKED = array(
		'0.0.0.0/8',
		'10.0.0.0/8',
		'100.64.0.0/10',
		'127.0.0.0/8',
		'169.254.0.0/16',
		'172.16.0.0/12',
		'192.0.0.0/24',
		'192.0.2.0/24',
		'192.88.99.0/24',
		'192.168.0.0/16',
		'198.18.0.0/15',
		'198.51.100.0/24',
		'203.0.113.0/24',
		'224.0.0.0/4',
		'240.0.0.0/4',
		'::/128',
		'::1/128',
		'::ffff:0:0/96',
		'::/96',
		'64:ff9b::/96',
		'64:ff9b:1::/48',
		'100::/64',
		'2001::/23',
		'2001:db8::/32',
		'2002::/16',
		'fc00::/7',
		'fe80::/10',
		'fec0::/10',
		'ff00::/8',
	);

	/**
	 * @param string $host Host name or literal address (IPv6 may be in brackets).
	 * @return string[] Every address of the name; each one is public.
	 * @throws ApiError invalid_value when it does not resolve or any address is not public.
	 */
	public static function resolve( $host ) {
		$host = strtolower( trim( (string) $host, '[]' ) );
		if ( '' === $host || 'localhost' === $host || '.localhost' === substr( $host, -10 ) ) {
			throw ApiError::value( 'url', 'The address does not resolve to a public server.' );
		}
		$ips = filter_var( $host, FILTER_VALIDATE_IP ) ? array( $host ) : self::lookup( $host );
		if ( ! $ips ) {
			throw ApiError::value( 'url', 'The address does not resolve to a public server.' );
		}
		foreach ( $ips as $ip ) {
			if ( ! self::is_public( $ip ) ) {
				throw ApiError::value( 'url', 'Private, local and reserved addresses are not allowed.' );
			}
		}
		return $ips;
	}

	/**
	 * @param string $ip Address.
	 * @return bool
	 */
	public static function is_public( $ip ) {
		$packed = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
		if ( false === $packed ) {
			return false;
		}
		foreach ( self::BLOCKED as $range ) {
			if ( self::in_range( $packed, $range ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * @param string $packed inet_pton() form.
	 * @param string $range  CIDR.
	 * @return bool
	 */
	private static function in_range( $packed, $range ) {
		list( $base, $bits ) = explode( '/', $range );
		$base                = inet_pton( $base );
		if ( false === $base || strlen( $base ) !== strlen( $packed ) ) {
			return false;
		}
		$bits  = (int) $bits;
		$bytes = intdiv( $bits, 8 );
		if ( substr( $packed, 0, $bytes ) !== substr( $base, 0, $bytes ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = ( 0xff << ( 8 - $rest ) ) & 0xff;
		return ( ord( $packed[ $bytes ] ) & $mask ) === ( ord( $base[ $bytes ] ) & $mask );
	}

	/**
	 * @param string $host Name.
	 * @return string[] A and AAAA addresses.
	 */
	private static function lookup( $host ) {
		$ips     = array();
		$records = function_exists( 'dns_get_record' ) ? @dns_get_record( $host, DNS_A | DNS_AAAA ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A failed lookup is a refusal, not a warning.
		foreach ( is_array( $records ) ? $records : array() as $record ) {
			if ( isset( $record['ip'] ) ) {
				$ips[] = $record['ip'];
			}
			if ( isset( $record['ipv6'] ) ) {
				$ips[] = $record['ipv6'];
			}
		}
		$v4 = gethostbynamel( $host );
		if ( is_array( $v4 ) ) {
			$ips = array_merge( $ips, $v4 );
		}
		return array_values( array_unique( $ips ) );
	}

	/**
	 * Runs a request whose cURL connection is pinned to one checked address of the host.
	 *
	 * @param string   $host    Host of the URL.
	 * @param string[] $ips     Addresses returned by resolve().
	 * @param callable $request Makes the HTTP request; returns its result.
	 * @return mixed What $request returned.
	 * @throws ApiError unsupported when cURL is not the transport, so nothing would be pinned.
	 */
	public static function pinned( $host, array $ips, callable $request ) {
		if ( ! class_exists( '\WpOrg\Requests\Transport\Curl' ) || ! \WpOrg\Requests\Transport\Curl::test( array( 'ssl' => true ) ) || ! defined( 'CURLOPT_RESOLVE' ) ) {
			throw ApiError::unsupported( 'This server cannot download files safely (cURL with SSL is needed).' );
		}
		$v4   = array_values( array_filter( $ips, static function ( $ip ) { return false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ); } ) ); // phpcs:ignore Generic.Formatting.MultipleStatementAlignment -- Short filter.
		$ip   = $v4 ? $v4[0] : $ips[0];
		$host = strtolower( trim( $host, '[]' ) );
		$pin  = $host . ':443:' . ( false !== strpos( $ip, ':' ) ? '[' . $ip . ']' : $ip );
		$used = false;
		$hook = static function ( $handle ) use ( $pin, &$used ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Pinning the checked address is the point.
			curl_setopt( $handle, CURLOPT_RESOLVE, array( $pin ) );
			$used = true;
		};
		add_action( 'http_api_curl', $hook, 10, 1 );
		try {
			$result = $request();
		} finally {
			remove_action( 'http_api_curl', $hook, 10 );
		}
		if ( ! $used ) {
			throw ApiError::unsupported( 'The download did not go through a pinned connection.' );
		}
		return $result;
	}
}
