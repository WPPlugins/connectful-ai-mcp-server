<?php
/**
 * Removes every table and option this plugin created.
 *
 * @package Connectful\Connector
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Storage/Schema.php';

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $connectful_site_id ) {
		switch_to_blog( $connectful_site_id );
		Connectful\Connector\Storage\Schema::remove();
		restore_current_blog();
	}
} else {
	Connectful\Connector\Storage\Schema::remove();
}

