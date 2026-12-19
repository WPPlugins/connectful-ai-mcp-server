<?php
/**
 * REST route registration.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Rest;

use Connectful\Connector\Config\Product;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Two routes: pairing (protected by the one-time code) and calls (protected by signature). */
class Routes {

	/** Hooks registration and error shaping. */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'add_routes' ) );
		( new ResponseShape() )->register();
	}

	/** Registers both routes. */
	public function add_routes() {
		$this->add( '/pair', new PairController() );
		$this->add( '/call', new CallController() );
	}

	/**
	 * @param string                        $path       Route path.
	 * @param PairController|CallController $controller Handler.
	 */
	private function add( $path, $controller ) {
		register_rest_route(
			Product::REST_NAMESPACE,
			$path,
			array(
				'methods'             => 'POST',
				'callback'            => array( $controller, 'handle' ),
				'permission_callback' => array( $controller, 'permit' ),
				'show_in_index'       => false,
			)
		);
	}
}
