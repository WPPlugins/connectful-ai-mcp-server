<?php
/**
 * The exact bytes the server signs.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Wire format v1 and its Ed25519 check. */
class SignedMessage {

	const VERSION_LINE = 'CONNECTFUL-V1';

	/**
	 * @param string $connection_id Connection id.
	 * @param string $timestamp     Header value as received.
	 * @param string $nonce         Header value as received.
	 * @param string $body          Raw request body.
	 * @return string
	 */
	public static function build( $connection_id, $timestamp, $nonce, $body ) {
		return implode( "\n", array( self::VERSION_LINE, $connection_id, $timestamp, $nonce, hash( 'sha256', $body ) ) );
	}

	/**
	 * Uses ext-sodium or the sodium_compat copy shipped with WordPress.
	 *
	 * @param string $message    Built message.
	 * @param string $signature  Base64 signature header.
	 * @param string $public_key Base64 public key.
	 * @return bool
	 */
	public static function verify( $message, $signature, $public_key ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary signature on the wire.
		$raw_signature = base64_decode( (string) $signature, true );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary key in storage.
		$raw_key = base64_decode( (string) $public_key, true );
		if ( false === $raw_signature || false === $raw_key || 64 !== strlen( $raw_signature ) || 32 !== strlen( $raw_key ) ) {
			return false;
		}
		try {
			return true === sodium_crypto_sign_verify_detached( $raw_signature, $message, $raw_key );
		} catch ( \Throwable $error ) {
			return false;
		}
	}
}
