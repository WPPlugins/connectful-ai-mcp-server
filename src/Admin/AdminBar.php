<?php
/**
 * Connectful in the WordPress toolbar.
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

/** Shown in wp-admin and on the site, to administrators only. Reads two options and one count query. */
class AdminBar {

	/** Hooks the toolbar node and its style. */
	public function register() {
		add_action( 'admin_bar_menu', array( $this, 'nodes' ), 80 );
		add_action( 'admin_enqueue_scripts', array( $this, 'style' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'style' ) );
	}

	/** @return bool */
	private function wanted() {
		return is_admin_bar_showing() && current_user_can( 'manage_options' );
	}

	/** Loads the toolbar style. */
	public function style() {
		if ( $this->wanted() ) {
			wp_enqueue_style( 'connectful-admin-bar', plugins_url( 'assets/admin-bar.css', CONNECTFUL_CONNECTOR_FILE ), array( 'admin-bar' ), Assets::version( 'assets/admin-bar.css' ) );
		}
	}

	/** @param \WP_Admin_Bar $bar Toolbar. */
	public function nodes( $bar ) {
		if ( ! $this->wanted() ) {
			return;
		}
		$active = ( new ConnectionStore() )->active();
		$paused = ( new Settings() )->is_paused();
		$state  = ! $active ? 'is-off' : ( $paused ? 'is-paused' : 'is-on' );
		$status = ! $active ? __( 'Not connected', 'connectful-ai-mcp-server' ) : ( $paused ? __( 'AI access: Paused', 'connectful-ai-mcp-server' ) : __( 'AI access: On', 'connectful-ai-mcp-server' ) );
		$bar->add_node(
			array(
				'id'    => 'connectful',
				'title' => sprintf(
					'<span class="ab-icon" aria-hidden="true"></span><span class="ab-label">%1$s</span><span class="connectful-ab-dot %2$s" aria-hidden="true"></span><span class="screen-reader-text">%3$s</span>',
					esc_html( Product::NAME ),
					esc_attr( $state ),
					esc_html( $status )
				),
				'href'  => Links::tab( 'connection' ),
				'meta'  => array( 'class' => 'connectful-ab' ),
			)
		);
		if ( ! $active ) {
			$this->link( $bar, 'connectful-setup', __( 'Connect this site', 'connectful-ai-mcp-server' ), Links::tab( 'connection' ) );
			return;
		}
		// One switch: "AI access" and its on/off state. A click flips it.
		$bar->add_node(
			array(
				'parent' => 'connectful',
				'id'     => 'connectful-toggle',
				'title'  => sprintf(
					'<span class="connectful-ab-switch %1$s" aria-hidden="true"></span><span class="connectful-ab-state">%2$s</span><span class="screen-reader-text">%3$s</span>',
					esc_attr( $state ),
					esc_html__( 'AI access', 'connectful-ai-mcp-server' ),
					esc_html( $paused ? __( 'Off', 'connectful-ai-mcp-server' ) : __( 'On', 'connectful-ai-mcp-server' ) )
				),
				'href'   => Links::pause( ! $paused ),
				'meta'   => array(
					'class' => 'connectful-ab-toggle',
					'title' => $paused ? __( 'Let your AI reach this site again', 'connectful-ai-mcp-server' ) : __( 'Stop your AI from reaching this site until you turn it back on', 'connectful-ai-mcp-server' ),
				),
			)
		);
		$this->external( $bar, 'connectful-manage', __( 'Manage on connectful.ai', 'connectful-ai-mcp-server' ), Product::connection_url( $active['connection_id'] ) );
	}

	/**
	 * @param \WP_Admin_Bar $bar   Toolbar.
	 * @param string        $id    Node id.
	 * @param string        $title Plain text.
	 * @param string        $href  Address on connectful.ai.
	 */
	private function external( $bar, $id, $title, $href ) {
		$bar->add_node(
			array(
				'parent' => 'connectful',
				'id'     => $id,
				'title'  => esc_html( $title ),
				'href'   => $href,
				'meta'   => array(
					'target' => '_blank',
					'rel'    => 'noopener noreferrer',
				),
			)
		);
	}

	/**
	 * @param \WP_Admin_Bar $bar   Toolbar.
	 * @param string        $id    Node id.
	 * @param string        $title Plain text.
	 * @param string        $href  Address.
	 */
	private function link( $bar, $id, $title, $href ) {
		$bar->add_node(
			array(
				'parent' => 'connectful',
				'id'     => $id,
				'title'  => esc_html( $title ),
				'href'   => $href,
			)
		);
	}
}
