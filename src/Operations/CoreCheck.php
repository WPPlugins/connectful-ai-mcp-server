<?php
/**
 * Operation core.check.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Storage\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The WordPress version, the newest offered one, and whether this PHP can run it. */
class CoreCheck implements Operation {

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		new Arguments( $args, array() );
		( new Permissions() )->demand( 'plugins', 'read' );
		$latest = self::latest();
		$offer  = self::offer();
		return array(
			'version'    => get_bloginfo( 'version' ),
			'latest'     => $latest ? (string) $latest->current : null,
			'up_to_date' => $latest ? ! $offer : null,
			'php_ok'     => $offer ? version_compare( PHP_VERSION, (string) $offer->php_version, '>=' ) : true,
		);
	}

	/**
	 * The newest version WordPress.org offers, asking WordPress.org again when the stored answer is missing or old.
	 *
	 * @return object|null Null only when WordPress.org cannot be reached.
	 */
	public static function latest() {
		require_once ABSPATH . 'wp-admin/includes/update.php';
		$stored = get_site_transient( 'update_core' );
		if ( ! is_object( $stored ) || empty( $stored->updates ) || empty( $stored->last_checked ) || time() - (int) $stored->last_checked > HOUR_IN_SECONDS ) {
			wp_version_check( array(), true );
		}
		$preferred = get_preferred_from_update_core();
		return $preferred && ! empty( $preferred->current ) ? $preferred : null;
	}

	/** @return object|null The upgrade offer WordPress would install, or null when up to date. */
	public static function offer() {
		$offer = self::latest();
		return $offer && isset( $offer->response ) && 'upgrade' === $offer->response ? $offer : null;
	}
}
