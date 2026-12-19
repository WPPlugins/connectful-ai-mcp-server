<?php
/**
 * Signed call endpoint.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Rest;

use Connectful\Connector\Operations\Dispatcher;
use Connectful\Connector\Security\SignatureVerifier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Runs the full signature check as the permission callback, then dispatches the signed raw body. */
class CallController {

	/**
	 * One verdict per request object: WordPress calls permission callbacks a second time to build the Allow
	 * header, which would otherwise look like a replay.
	 *
	 * @var \SplObjectStorage|null
	 */
	private $verdicts;

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function permit( \WP_REST_Request $request ) {
		$verdict = $this->verdict( $request );
		return $verdict instanceof ApiError ? $verdict->to_wp_error() : true;
	}

	/**
	 * @param \WP_REST_Request $request Request that passed permit().
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle( \WP_REST_Request $request ) {
		$connection = $this->verdict( $request );
		if ( $connection instanceof ApiError ) {
			return $connection->to_wp_error();
		}
		try {
			$result = ( new Dispatcher() )->dispatch( (string) $request->get_body(), $connection );
		} catch ( ApiError $error ) {
			return $error->to_wp_error();
		}
		return new \WP_REST_Response( array( 'result' => $result ), 200 );
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return array|ApiError Active connection, or why the request is refused.
	 */
	private function verdict( \WP_REST_Request $request ) {
		if ( null === $this->verdicts ) {
			$this->verdicts = new \SplObjectStorage();
		}
		if ( ! isset( $this->verdicts[ $request ] ) ) {
			try {
				$this->verdicts[ $request ] = ( new SignatureVerifier() )->verify( $request );
			} catch ( ApiError $error ) {
				$this->verdicts[ $request ] = $error;
			}
		}
		return $this->verdicts[ $request ];
	}
}
