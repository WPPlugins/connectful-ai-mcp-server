<?php
/**
 * The gate in front of every operation.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Security;

use Connectful\Connector\Connection\ConnectionStore;
use Connectful\Connector\Operations\Dispatcher;
use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Storage\AuditLog;
use Connectful\Connector\Storage\NonceStore;
use Connectful\Connector\Storage\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The order is part of the contract: size, connection, pause, time, signature, nonce, rate.
 */
class SignatureVerifier {

	const MAX_BODY  = 307200;
	const MAX_SKEW  = 300;
	const MAX_CALLS = 120;

	/**
	 * @param \WP_REST_Request $request Incoming call.
	 * @return array The active connection.
	 * @throws ApiError When any check fails.
	 */
	public function verify( \WP_REST_Request $request ) {
		$body = (string) $request->get_body();
		if ( strlen( $body ) > self::MAX_BODY ) {
			throw new ApiError( 'too_large', 413, 'Request body is too large.' );
		}
		$connection = $this->match_connection( (string) $request->get_header( 'x_connectful_connection' ) );
		try {
			$this->check_signed( $request, $connection, $body );
		} catch ( ApiError $error ) {
			// Only requests that name the real connection are logged, and throttled.
			( new AuditLog() )->refused( $error->error_code() );
			throw $error;
		}
		return $connection;
	}

	/**
	 * @param string $connection_id Header value.
	 * @return array
	 * @throws ApiError When there is no such active connection.
	 */
	private function match_connection( $connection_id ) {
		$connection = ( new ConnectionStore() )->active();
		if ( ! $connection || '' === $connection_id || ! hash_equals( $connection['connection_id'], $connection_id ) ) {
			throw new ApiError( 'bad_signature', 401, 'Signature check failed.' );
		}
		return $connection;
	}

	/**
	 * @param \WP_REST_Request $request    Incoming call.
	 * @param array            $connection Active connection.
	 * @param string           $body       Raw body.
	 * @throws ApiError When any check fails.
	 */
	private function check_signed( \WP_REST_Request $request, array $connection, $body ) {
		$closing = $this->closes( $body );
		if ( ! $closing && ( new Settings() )->is_paused() ) {
			throw new ApiError( 'paused', 423, 'The site owner paused AI access.' );
		}
		$timestamp = (string) $request->get_header( 'x_connectful_timestamp' );
		$nonce     = (string) $request->get_header( 'x_connectful_nonce' );
		$signature = (string) $request->get_header( 'x_connectful_signature' );
		$message   = SignedMessage::build( $connection['connection_id'], $timestamp, $nonce, $body );
		$formed    = preg_match( '/^\d{1,12}\z/', $timestamp ) && preg_match( '/^[A-Za-z0-9_-]{22}\z/', $nonce );
		$skew      = (int) $timestamp - time();
		if ( ! $formed || abs( $skew ) > self::MAX_SKEW ) {
			// A correctly signed but late request tells the owner that the clocks disagree.
			if ( $formed && SignedMessage::verify( $message, $signature, $connection['public_key'] ) ) {
				$this->note_skew( $skew );
			}
			throw new ApiError( 'stale_request', 401, 'Request time is outside the allowed window.' );
		}
		if ( ! SignedMessage::verify( $message, $signature, $connection['public_key'] ) ) {
			throw new ApiError( 'bad_signature', 401, 'Signature check failed.' );
		}
		$this->check_freshness( $connection['connection_id'], $nonce, $closing );
		$this->note_skew( $skew );
	}

	/**
	 * Read before the signature check only to skip pause and the call limit; the signature is still required.
	 *
	 * @param string $body Raw request body.
	 * @return bool
	 */
	private function closes( $body ) {
		$data = json_decode( $body, true );
		return is_array( $data ) && isset( $data['op'] ) && Dispatcher::CLOSE === $data['op'];
	}

	/** @param int $skew Seconds between the signed time and this server's clock. */
	private function note_skew( $skew ) {
		$settings = new Settings();
		$known    = $settings->fact( 'clock_skew' );
		if ( null === $known || abs( $skew - (int) $known ) > 30 ) {
			$settings->remember( 'clock_skew', $skew );
		}
	}

	/**
	 * @param string $connection_id Connection id.
	 * @param string $nonce         Nonce of a correctly signed request.
	 * @param bool   $closing       Whether the call only ends the connection.
	 * @throws ApiError On replay or too many calls.
	 */
	private function check_freshness( $connection_id, $nonce, $closing ) {
		$nonces = new NonceStore();
		if ( ! $nonces->claim( $connection_id, $nonce ) ) {
			throw new ApiError( 'replayed', 401, 'This request was already used.' );
		}
		if ( ! $closing && $nonces->recent_count() > self::MAX_CALLS ) {
			throw new ApiError( 'rate_limited', 429, 'Too many calls. Try again in a few minutes.' );
		}
	}
}
