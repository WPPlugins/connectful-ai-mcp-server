<?php
/**
 * Local readiness checks.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Doctor;

use Connectful\Connector\Config\Product;
use Connectful\Connector\Storage\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Runs entirely on this site (the only request is to itself); the server is never contacted. */
class ConnectionDoctor {

	const BLOCKING_PLUGINS = array( 'disable-json-api', 'disable-wp-rest-api', 'wp-rest-api-controller', 'all-in-one-wp-security-and-firewall', 'better-wp-security', 'wordfence', 'sg-security', 'wp-cerber' );

	/** @return array<int,array{label: string, result: string, fix: string}> */
	public function checks() {
		$checks = array( $this->https(), $this->signatures(), $this->rest(), $this->permalinks(), $this->security_plugins() );
		$skew   = ( new Settings() )->fact( 'clock_skew' );
		if ( null !== $skew ) {
			$checks[] = $this->clock( (int) $skew );
		}
		return $checks;
	}

	/**
	 * @param array $checks Result of checks().
	 * @return bool Whether connecting cannot work.
	 */
	public function blocks( array $checks ) {
		return in_array( 'blocker', wp_list_pluck( $checks, 'result' ), true );
	}

	/** @return array */
	private function https() {
		$origins = array();
		foreach ( array( home_url(), rest_url(), admin_url() ) as $url ) {
			$parts     = wp_parse_url( $url );
			$origins[] = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		}
		$good = 1 === count( array_unique( $origins ) ) && preg_match( '#^https://[^:]+(:443)?$#', $origins[0] );
		// A local http server address (set in wp-config.php for development) makes this a warning only.
		$severity = 0 === strpos( Product::server_url(), 'http://' ) ? 'warning' : 'blocker';
		return $this->row( __( 'Secure address (HTTPS)', 'connectful-ai-mcp-server' ), $good ? 'ok' : $severity, __( 'Ask your host to turn on HTTPS for the whole site, including wp-admin.', 'connectful-ai-mcp-server' ) );
	}

	/** @return array */
	private function signatures() {
		$good  = function_exists( 'sodium_crypto_sign_verify_detached' );
		$label = extension_loaded( 'sodium' )
			? __( 'Signature support (PHP sodium)', 'connectful-ai-mcp-server' )
			: __( 'Signature support (WordPress fallback)', 'connectful-ai-mcp-server' );
		return $this->row( $label, $good ? 'ok' : 'blocker', __( 'Ask your host to turn on the PHP sodium extension.', 'connectful-ai-mcp-server' ) );
	}

	/** @return array */
	private function rest() {
		$response = wp_remote_get(
			rest_url(),
			array(
				'timeout'     => 5,
				'redirection' => 0,
			)
		);
		$good     = ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response );
		return $this->row( __( 'WordPress REST API', 'connectful-ai-mcp-server' ), $good ? 'ok' : 'warning', __( 'Something blocks the REST API, which Connectful uses to talk to your site. Check your security plugin or firewall.', 'connectful-ai-mcp-server' ) );
	}

	/** @return array */
	private function permalinks() {
		$label = get_option( 'permalink_structure' )
			? __( 'Permalinks (pretty)', 'connectful-ai-mcp-server' )
			: __( 'Permalinks (plain, supported)', 'connectful-ai-mcp-server' );
		return $this->row( $label, 'ok', '' );
	}

	/** @return array */
	private function security_plugins() {
		$active = array_map( 'dirname', (array) get_option( 'active_plugins', array() ) );
		$found  = array_intersect( self::BLOCKING_PLUGINS, $active );
		/* translators: 1: REST namespace, 2: plugin folder names. */
		$fix = sprintf( __( 'If Connectful cannot reach your site, allow /wp-json/%1$s/ in %2$s.', 'connectful-ai-mcp-server' ), Product::REST_NAMESPACE, implode( ', ', $found ) );
		return $this->row( __( 'A security plugin may block Connectful', 'connectful-ai-mcp-server' ), $found ? 'warning' : 'ok', $fix );
	}

	/**
	 * @param int $skew Seconds of difference seen on a signed request.
	 * @return array
	 */
	private function clock( $skew ) {
		$result = 'ok';
		if ( abs( $skew ) > 120 ) {
			$result = abs( $skew ) > 300 ? 'blocker' : 'warning';
		}
		return $this->row( __( 'Server clock', 'connectful-ai-mcp-server' ), $result, __( 'Your server clock is off. Ask your host to set it right (NTP).', 'connectful-ai-mcp-server' ) );
	}

	/**
	 * @param string $label  Check name.
	 * @param string $result ok, warning or blocker.
	 * @param string $fix    Shown only when not ok.
	 * @return array{label: string, result: string, fix: string}
	 */
	private function row( $label, $result, $fix ) {
		return array(
			'label'  => $label,
			'result' => $result,
			'fix'    => 'ok' === $result ? '' : $fix,
		);
	}
}
