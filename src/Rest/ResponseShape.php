<?php
/**
 * Makes every answer of this namespace match the contract.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Rest;

use Connectful\Connector\Config\Product;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Rewrites WordPress errors to {"error":{code,message}} and forbids caching. */
class ResponseShape {

	/** Hooks after the rest_post_dispatch filters of WordPress itself. */
	public function register() {
		add_filter( 'rest_post_dispatch', array( $this, 'shape' ), 20, 3 );
	}

	/**
	 * @param \WP_HTTP_Response $response Response.
	 * @param \WP_REST_Server   $server   Server.
	 * @param \WP_REST_Request  $request  Request.
	 * @return \WP_HTTP_Response
	 */
	public function shape( $response, $server, $request ) {
		if ( 0 !== strpos( (string) $request->get_route(), '/' . Product::REST_NAMESPACE . '/' ) ) {
			return $response;
		}
		$response->header( 'Cache-Control', 'no-store' );
		$data = $response->get_data();
		if ( $response->get_status() >= 400 && is_array( $data ) && isset( $data['code'] ) ) {
			$code  = 'rest_invalid_json' === $data['code'] ? 'invalid_request' : (string) $data['code'];
			$error = array(
				'code'    => $code,
				'message' => isset( $data['message'] ) ? wp_strip_all_tags( (string) $data['message'] ) : '',
			);
			// The two extra fields of the contract survive; nothing else from WordPress does.
			foreach ( array( 'switch', 'field' ) as $extra ) {
				if ( isset( $data['data'][ $extra ] ) && is_string( $data['data'][ $extra ] ) ) {
					$error[ $extra ] = $data['data'][ $extra ];
				}
			}
			$response->set_data( array( 'error' => $error ) );
		}
		return $response;
	}
}
