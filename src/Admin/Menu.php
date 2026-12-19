<?php
/**
 * The single menu item and page frame.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Admin;

use Connectful\Connector\Config\Product;
use Connectful\Connector\Connection\ConnectionStore;
use Connectful\Connector\Storage\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** One page. Changes open in a window on it; the technical log is reachable only by its address, for support. */
class Menu {

	/** Hooks menu, styles and scripts. */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/** The brand mark as one black path; WordPress recolours it for the admin colour scheme. */
	const MENU_ICON = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="19 19 210 210"><path fill="black" d="M21 122a33 33 0 1 0 66 0a33 33 0 1 0 -66 0ZM74 175a29 29 0 1 0 58 0a29 29 0 1 0 -58 0ZM120 133a23 23 0 1 0 46 0a23 23 0 1 0 -46 0ZM161 91a18 18 0 1 0 36 0a18 18 0 1 0 -36 0ZM199 54a14 14 0 1 0 28 0a14 14 0 1 0 -28 0Z"/></svg>';

	/** Adds the menu item. */
	public function add_page() {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- A data URI for the menu icon, as WordPress documents.
		$icon = 'data:image/svg+xml;base64,' . base64_encode( self::MENU_ICON );
		add_menu_page( Product::NAME, Product::NAME, 'manage_options', Product::ADMIN_PAGE, array( $this, 'render' ), $icon, 81 );
	}

	/** @param string $hook Current screen hook. */
	public function assets( $hook ) {
		if ( 'toplevel_page_' . Product::ADMIN_PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'connectful-admin', plugins_url( 'assets/admin.css', CONNECTFUL_CONNECTOR_FILE ), array(), Assets::version( 'assets/admin.css' ) );
		wp_enqueue_script( 'connectful-admin', plugins_url( 'assets/admin.js', CONNECTFUL_CONNECTOR_FILE ), array(), Assets::version( 'assets/admin.js' ), true );
		wp_localize_script(
			'connectful-admin',
			'connectfulAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( Ajax::NONCE ),
				'text'    => array(
					'checking' => __( 'Checking your site…', 'connectful-ai-mcp-server' ),
					'failed'   => __( 'The check could not run. Reload the page to try again.', 'connectful-ai-mcp-server' ),
					'recheck'  => __( 'Check again', 'connectful-ai-mcp-server' ),
					'saveFailed' => __( 'That did not save. Check your connection and try again.', 'connectful-ai-mcp-server' ),
				),
			)
		);
	}

	/** Prints header, notice and the selected screen. */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screens = array(
			'connection'  => array( __( 'Home', 'connectful-ai-mcp-server' ), ConnectScreen::class ),
			'activity'    => array( __( 'Technical log', 'connectful-ai-mcp-server' ), ActivityScreen::class ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab choice.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'connection';
		// The web account links to the 0.2 name of the History tab.
		$tab = isset( $screens[ $tab ] ) ? $tab : 'connection';

		$active = ( new ConnectionStore() )->active();

		echo '<div class="wrap connectful-wrap">';
		$this->header( $active );
		echo '<hr class="wp-header-end">';
		Notices::show();
		echo '<main class="connectful-main">';
		$class = $screens[ $tab ][1];
		( new $class() )->render();
		echo '</main></div>';
	}

	/**
	 * Brand only: status, account, links and Disconnect are on the Home card.
	 *
	 * @param array|null $active Active connection.
	 */
	private function header( $active ) {
		$paused = ( new Settings() )->is_paused();
		echo '<header class="connectful-header">';
		printf(
			'<a class="connectful-brand" href="%s"><span class="connectful-mark" aria-hidden="true"></span><h1>%s</h1></a>',
			esc_url( Links::tab( 'connection' ) ),
			esc_html( Product::NAME )
		);
		if ( ! $active && $paused ) {
			Form::button( 'pause', 'connectful_pause', __( 'Resume AI', 'connectful-ai-mcp-server' ), 'button connectful-header-action', array( 'paused' => '0' ) );
		}
		echo '</header>';
	}
}
