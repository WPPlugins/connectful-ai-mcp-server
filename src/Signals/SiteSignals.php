<?php
/**
 * Yes/no facts about tools already on the site.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Signals;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Reads the active plugin list and one cached copy of the home page. Booleans only, never ids or code. */
class SiteSignals {

	const PLUGINS = array(
		'analytics_snippet'   => array( 'google-site-kit', 'google-analytics-for-wordpress', 'ga-google-analytics', 'duracelltomi-google-tag-manager', 'google-analytics-dashboard-for-wp' ),
		'search_console_meta' => array(),
		'clarity_snippet'     => array( 'microsoft-clarity' ),
	);

	const PATTERNS = array(
		'analytics_snippet'   => '#googletagmanager\.com/(gtag/js|gtm\.js)|google-analytics\.com/(analytics|ga)\.js#i',
		'search_console_meta' => '#<meta[^>]+name=["\']google-site-verification["\']#i',
		'clarity_snippet'     => '#clarity\.ms/tag/#i',
	);

	/** @return array<string,bool> */
	public function detect() {
		$cached = get_transient( 'connectful_signals' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$response = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'             => 5,
				'redirection'         => 2,
				'limit_response_size' => 500000,
			)
		);
		$html     = is_wp_error( $response ) ? '' : wp_remote_retrieve_body( $response );
		$active   = array_map( 'dirname', (array) get_option( 'active_plugins', array() ) );
		$signals  = array();
		foreach ( self::PATTERNS as $name => $pattern ) {
			$signals[ $name ] = array_intersect( self::PLUGINS[ $name ], $active ) || 1 === preg_match( $pattern, $html );
		}
		$signals['woocommerce'] = class_exists( 'WooCommerce' );
		set_transient( 'connectful_signals', $signals, 12 * HOUR_IN_SECONDS );
		return $signals;
	}
}
