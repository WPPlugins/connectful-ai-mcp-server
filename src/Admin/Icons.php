<?php
/**
 * The in-house line icons, the same set as connectful.ai.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Drawn on a 24 grid with one stroke width (finer-next components/icons/Icon.tsx). Change both together. */
class Icons {

	const PATHS = array(
		'check'    => 'M5 12.5l4.5 4.5L19 7.5',
		'external' => 'M8 16L17 7M9 7h8v8',
		'shield'   => 'M12 3l7 3v5c0 4.5-3 8.5-7 10-4-1.5-7-5.5-7-10V6zM9 12l2 2 4-4',
		'clock'    => 'M12 3a9 9 0 110 18 9 9 0 010-18zM12 7v5l3 2',
		'list'     => 'M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01',
		'spark'    => 'M12 3c.7 4.6 2.4 6.3 7 7-4.6.7-6.3 2.4-7 7-.7-4.6-2.4-6.3-7-7 4.6-.7 6.3-2.4 7-7z',
		'plug'     => 'M9 3v5M15 3v5M6 8h12v3a6 6 0 01-12 0zM12 17v4',
		'cross'    => 'M7 7l10 10M17 7L7 17',
		'more'     => 'M6 12h.01M12 12h.01M18 12h.01',
		'link'     => 'M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1',
		'copy'     => 'M9 9h10v10H9zM5 15V5h10',
		'chevron'  => 'M6 9l6 6 6-6',
		'inbox'    => 'M4 13l2.5-8h11L20 13v6H4zM4 13h4.5l1 2h5l1-2H20',
	);

	/**
	 * Prints one icon.
	 *
	 * @param string $name  Key of PATHS.
	 * @param string $class Extra class.
	 */
	public static function show( $name, $class = '' ) {
		printf(
			'<svg class="cf-icon %1$s" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="%3$s" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="%2$s"/></svg>',
			esc_attr( $class ),
			esc_attr( self::PATHS[ $name ] ),
			esc_attr( 'more' === $name ? '3' : '1.8' )
		);
	}

	/**
	 * An icon on a small rounded tile, as on connectful.ai.
	 *
	 * @param string $name Key of PATHS.
	 * @param string $tone good, warn, accent or plain.
	 * @param string $size sm, md or lg.
	 */
	public static function chip( $name, $tone = 'plain', $size = 'md' ) {
		printf( '<span class="cf-chip is-%1$s is-%2$s" aria-hidden="true">', esc_attr( $tone ), esc_attr( $size ) );
		self::show( $name );
		echo '</span>';
	}
}
