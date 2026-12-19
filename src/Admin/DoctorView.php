<?php
/**
 * The site check, shown only when something is wrong.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An empty box that admin.js fills from Ajax::check(). The check calls only this site, and running it after the
 * page has loaded keeps the screen fast.
 */
class DoctorView {

	/** @param string $mode connect: also says when all is fine and can block the Connect button. connected: problems only. */
	public static function show( $mode ) {
		printf(
			'<div class="connectful-check" data-connectful-check="%s" aria-live="polite"%s></div>',
			esc_attr( 'connect' === $mode ? 'connect' : 'connected' ),
			'connect' === $mode ? '' : ' hidden' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed attribute or nothing.
		);
	}
}
