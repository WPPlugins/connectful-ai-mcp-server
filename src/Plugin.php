<?php
/**
 * Wires hooks.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector;

use Connectful\Connector\Admin\Actions;
use Connectful\Connector\Admin\AdminBar;
use Connectful\Connector\Admin\Ajax;
use Connectful\Connector\Admin\Menu;
use Connectful\Connector\Privacy\PolicyContent;
use Connectful\Connector\Rest\Routes;
use Connectful\Connector\Storage\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Bootstrap: one job, connect classes to WordPress hooks. */
class Plugin {

	/** Registers all hooks. */
	public function register() {
		add_action( 'init', array( Schema::class, 'maybe_upgrade' ) );
		( new Routes() )->register();
		( new PolicyContent() )->register();
		( new AdminBar() )->register();
		if ( is_admin() ) {
			( new Menu() )->register();
			( new Actions() )->register();
			( new Ajax() )->register();
		}
	}
}
