<?php
/**
 * Operation site.info.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations;

use Connectful\Connector\Signals\SiteSignals;
use Connectful\Connector\Storage\Permissions;
use Connectful\Connector\Storage\Settings;
use Connectful\Connector\Storage\SourceSwitches;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Basic facts and the permissions in force. */
class SiteInfo implements Operation {

	/** {@inheritDoc} */
	public function run( array $args, CallContext $context ) {
		new Arguments( $args, array() );
		$settings = new Settings();
		$permissions = ( new Permissions() )->wire();
		return array(
			'wire'           => 8,
			'name'           => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'url'            => home_url( '/' ),
			'language'       => get_bloginfo( 'language' ),
			'wp_version'     => get_bloginfo( 'version' ),
			'plugin_version' => CONNECTFUL_CONNECTOR_VERSION,
			// Lets the service offer only what this plugin does (content, not site administration).
			'edition'        => 'wporg',
			'permissions'    => $permissions['permissions'],
			'switches'       => $permissions['switches'],
			'sources_off'    => ( new SourceSwitches() )->off(),
			'paused'         => $settings->is_paused(),
			'signals'        => ( new SiteSignals() )->detect(),
		);
	}
}
