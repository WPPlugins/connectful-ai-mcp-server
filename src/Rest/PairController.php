<?php
/**
 * Pairing endpoint.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Rest;

use Connectful\Connector\Connection\ConnectionStore;
use Connectful\Connector\Connection\PairingCode;
use Connectful\Connector\Connection\ServerNotifier;
use Connectful\Connector\Storage\AuditLog;
use Connectful\Connector\Storage\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Accepts the server's public key once, and only as a pending connection. */
class PairController {

	const MAX_BODY = 4096;

	/**
	 * Permission: the body must carry the live one-time code.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function permit( \WP_REST_Request $request ) {
		return $this->record( $this->body( $request ) ) ? true : $this->refusal()->to_wp_error();
	}

	/**
	 * @param \WP_REST_Request $request Request that passed permit().
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle( \WP_REST_Request $request ) {
		$body   = $this->body( $request );
		$record = $this->record( $body );
		try {
			$connection = $this->connection_from( $body );
		} catch ( ApiError $error ) {
			return $error->to_wp_error();
		}
		if ( ! $record || ! ( new PairingCode() )->consume() ) {
			return $this->refusal()->to_wp_error();
		}
		$connection['admin_id'] = (int) $record['admin_id'];
		// Contract v3.3: no wp-admin Confirm. The code was issued to the admin who clicked Connect and is single
		// use, so the connection is active at once and replaces an older one.
		$store    = new ConnectionStore();
		$previous = $store->active();
		$store->set_pending( $connection );
		$store->activate_pending();
		( new \Connectful\Connector\Storage\Permissions() )->reset_switches();
		( new Settings() )->remember( 'connected_account', $connection['account'] );
		( new AuditLog() )->record( 'connected' );
		if ( $previous && $previous['connection_id'] !== $connection['connection_id'] ) {
			( new ServerNotifier() )->disconnected( $previous['connection_id'] );
		}
		return new \WP_REST_Response(
			array(
				'ok'             => true,
				'site_name'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'plugin_version' => CONNECTFUL_CONNECTOR_VERSION,
			),
			200
		);
	}

	/** @return ApiError */
	private function refusal() {
		return ApiError::not_allowed( 'The pairing code is wrong, expired or already used.' );
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return array Decoded raw body, empty when invalid.
	 */
	private function body( \WP_REST_Request $request ) {
		$raw  = (string) $request->get_body();
		$body = strlen( $raw ) > self::MAX_BODY ? null : json_decode( $raw, true );
		return is_array( $body ) ? $body : array();
	}

	/**
	 * @param array $body Decoded body.
	 * @return array|null Pairing record matching the code.
	 */
	private function record( array $body ) {
		return isset( $body['code'] ) && is_string( $body['code'] ) ? ( new PairingCode() )->match( $body['code'] ) : null;
	}

	/**
	 * @param array $body Decoded body.
	 * @return array Validated connection fields.
	 * @throws ApiError When a field is invalid.
	 */
	private function connection_from( array $body ) {
		$id      = isset( $body['connection_id'] ) && is_string( $body['connection_id'] ) ? $body['connection_id'] : '';
		$key     = isset( $body['public_key'] ) && is_string( $body['public_key'] ) ? $body['public_key'] : '';
		$account = isset( $body['account'] ) && is_string( $body['account'] ) ? sanitize_text_field( $body['account'] ) : '';
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Validating a binary key.
		$raw_key = base64_decode( $key, true );
		if ( ! preg_match( '/^[A-Za-z0-9_-]{8,64}\z/', $id ) || false === $raw_key || 32 !== strlen( $raw_key ) ) {
			throw ApiError::invalid( 'Bad connection id or public key.' );
		}
		if ( '' === $account || mb_strlen( $account ) > 190 ) {
			throw ApiError::invalid( 'Bad account label.' );
		}
		return array(
			'connection_id' => $id,
			'public_key'    => $key,
			'account'       => $account,
		);
	}
}
