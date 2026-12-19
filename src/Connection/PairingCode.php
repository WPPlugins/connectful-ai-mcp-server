<?php
/**
 * One-time pairing code.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Connection;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Only the hash is stored; 10 minutes; single use. */
class PairingCode {

	const OPTION = 'connectful_pairing';
	const TTL    = 600;

	/**
	 * @param int $admin_id Admin who clicked Connect.
	 * @return string The code, shown to nobody, sent once to the server through the browser.
	 */
	public function issue( $admin_id ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- base64url of random bytes.
		$code = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
		update_option(
			self::OPTION,
			array(
				'hash'     => hash( 'sha256', $code ),
				'admin_id' => (int) $admin_id,
				'expires'  => time() + self::TTL,
			),
			false
		);
		return $code;
	}

	/**
	 * @param string $code Candidate.
	 * @return array|null Stored record when the code is right and unexpired.
	 */
	public function match( $code ) {
		$record = get_option( self::OPTION );
		if ( ! is_array( $record ) || empty( $record['hash'] ) || $record['expires'] < time() ) {
			return null;
		}
		return hash_equals( $record['hash'], hash( 'sha256', (string) $code ) ) ? $record : null;
	}

	/** @return bool True for exactly one caller: the row delete is the claim. */
	public function consume() {
		return delete_option( self::OPTION );
	}
}
