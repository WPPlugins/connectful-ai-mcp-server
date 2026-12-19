<?php
/**
 * Addresses of the plugin screens.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Admin;

use Connectful\Connector\Config\Product;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** One place that builds wp-admin links to the plugin. */
class Links {

	/**
	 * @param string $tab   Screen key.
	 * @param array  $extra More query arguments.
	 * @return string
	 */
	public static function tab( $tab, array $extra = array() ) {
		$query = array_merge(
			array(
				'page' => Product::ADMIN_PAGE,
				'tab'  => $tab,
			),
			$extra
		);
		if ( 'connection' === $tab && ! $extra ) {
			unset( $query['tab'] );
		}
		return add_query_arg( $query, admin_url( 'admin.php' ) );
	}

	/**
	 * Pause or resume from a plain link (the admin bar), back to where the person was.
	 *
	 * @param bool $pause True to pause.
	 * @return string
	 */
	public static function pause( $pause ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'connectful_quick_pause',
					'paused' => $pause ? '1' : '0',
				),
				admin_url( 'admin-post.php' )
			),
			'connectful_pause'
		);
	}
}
