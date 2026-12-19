<?php
/**
 * Home tab: the setup guide until it is finished, then the home screen.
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

/**
 * Not connected, waiting for confirmation, or connected. Permissions and AI apps are managed on connectful.ai.
 */
class ConnectScreen {

	/** Prints the screen: connect, a waiting pairing, or the connected status. */
	public function render() {
		$store   = new ConnectionStore();
		$pending = $store->pending();
		$active  = $store->active();
		if ( $pending ) {
			$this->pending( $pending );
			return;
		}
		if ( ! $active ) {
			$this->disconnected();
			return;
		}
		$this->connected_notice( new Settings() );
		$this->connected( $active );
	}

	/**
	 * One calm card: who it is connected as, two rows, one main action. Everything else is one click away.
	 *
	 * @param array $active Active connection.
	 */
	private function connected( array $active ) {
		$paused = ( new Settings() )->is_paused();
		$panel  = get_option( 'connectful_panel' );
		$panel  = is_array( $panel ) ? $panel : array();

		printf( '<section class="connectful-card cf-conn %s">', esc_attr( $paused ? 'is-paused' : 'is-on' ) );
		echo '<div class="cf-conn-head">';
		Icons::chip( $paused ? 'clock' : 'shield', $paused ? 'warn' : 'good', 'lg' );
		echo '<div class="cf-conn-title">';
		printf( '<h2>%s</h2>', esc_html( $paused ? __( 'AI access paused', 'connectful-ai-mcp-server' ) : __( 'Connected', 'connectful-ai-mcp-server' ) ) );
		/* translators: %s: account e-mail address. */
		printf( '<p>%s</p>', esc_html( sprintf( __( 'as %s', 'connectful-ai-mcp-server' ), $active['account'] ) ) );
		echo '</div>';
		$this->more_menu();
		echo '</div>';
		$this->mcp_row();

		if ( $paused ) {
			echo '<div class="cf-conn-paused"><span>' . esc_html__( 'Your AI cannot reach this site until you turn access back on.', 'connectful-ai-mcp-server' ) . '</span>';
			Form::button( 'pause', 'connectful_pause', __( 'Turn on', 'connectful-ai-mcp-server' ), 'button connectful-button is-small', array( 'paused' => '0' ) );
			echo '</div>';
		}

		echo '<dl class="cf-conn-rows">';
		$this->access_row( $panel );
		$apps = array();
		foreach ( isset( $panel['ais'] ) && is_array( $panel['ais'] ) ? $panel['ais'] : array() as $ai ) {
			if ( is_array( $ai ) && ! empty( $ai['name'] ) ) {
				$apps[ strtolower( (string) $ai['name'] ) ] = (string) $ai['name'];
			}
		}
		printf( '<div><dt>%s</dt><dd>', esc_html__( 'AI apps', 'connectful-ai-mcp-server' ) );
		if ( $apps ) {
			foreach ( $apps as $name ) {
				$this->app_icon( $name );
			}
		} else {
			printf( '<span class="cf-muted">%s</span>', esc_html__( 'None yet', 'connectful-ai-mcp-server' ) );
		}
		echo '</dd></div>';
		$this->skip_row();
		echo '</dl>';
		echo '<div class="cf-toast" role="status" aria-live="polite" data-connectful-toast hidden></div>';

		echo '<div class="cf-conn-main">';
		printf(
			'<a class="button connectful-button cf-manage" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s',
			esc_url( Product::connection_url( $active['connection_id'] ) ),
			esc_html__( 'Manage on connectful.ai', 'connectful-ai-mcp-server' )
		);
		Icons::show( 'external' );
		printf( '<span class="screen-reader-text"> %s</span></a>', esc_html__( '(opens in a new tab)', 'connectful-ai-mcp-server' ) );
		echo '</div></section>';
	}

	/**
	 * Access, changeable here: a custom list box, saved on connectful.ai through a signed call (admin.js + Ajax::access).
	 *
	 * @param array $panel Account copy pushed by the server.
	 */
	private function access_row( array $panel ) {
		$current = $this->preset( $panel );
		$choices = array(
			'view' => array( __( 'View only', 'connectful-ai-mcp-server' ), __( 'Your AI can read your site but not change it.', 'connectful-ai-mcp-server' ) ),
			'edit' => array( __( 'Edit content', 'connectful-ai-mcp-server' ), __( 'Posts, pages, media, menus and SEO.', 'connectful-ai-mcp-server' ) ),
			'full' => array( __( 'Full access', 'connectful-ai-mcp-server' ), __( 'Also settings and appearance, and deleting for good.', 'connectful-ai-mcp-server' ) ),
		);
		$label = isset( $choices[ $current ] ) ? $choices[ $current ][0] : __( 'Custom access', 'connectful-ai-mcp-server' );
		printf( '<div class="cf-row-access"><dt id="connectful-access-label">%s</dt><dd>', esc_html__( 'Access', 'connectful-ai-mcp-server' ) );
		printf( '<div class="cf-picker" data-connectful-picker data-value="%s">', esc_attr( $current ) );
		printf( '<button type="button" class="cf-picker-button" aria-haspopup="listbox" aria-expanded="false" aria-labelledby="connectful-access-label connectful-access-value"><span id="connectful-access-value" class="cf-picker-value">%s</span><span class="cf-spinner" aria-hidden="true"></span>', esc_html( $label ) );
		Icons::show( 'chevron' );
		echo '</button><ul class="cf-picker-list" role="listbox" tabindex="-1" aria-labelledby="connectful-access-label" hidden>';
		foreach ( $choices as $key => $choice ) {
			printf(
				'<li role="option" id="connectful-access-%1$s" data-value="%1$s" aria-selected="%2$s"><span><strong>%3$s</strong><span>%4$s</span></span>',
				esc_attr( $key ),
				esc_attr( $key === $current ? 'true' : 'false' ),
				esc_html( $choice[0] ),
				esc_html( $choice[1] )
			);
			Icons::show( 'check', 'cf-picker-tick' );
			echo '</li>';
		}
		echo '</ul></div></dd></div>';
	}

	/** The one switch that turns all approvals off. */
	private function skip_row() {
		$on = ( new \Connectful\Connector\Storage\Permissions() )->switched_on( 'skip_approvals' );
		printf(
			'<div class="cf-row-skip"><dt><span id="connectful-skip-label">%1$s</span><span class="cf-help">%2$s</span></dt><dd><button type="button" class="cf-switch" role="switch" aria-checked="%3$s" aria-labelledby="connectful-skip-label" data-connectful-skip><span class="cf-switch-knob" aria-hidden="true"></span></button></dd></div>',
			esc_html__( 'Skip all approvals', 'connectful-ai-mcp-server' ),
			esc_html__( 'Changes apply right away. Nothing waits for you.', 'connectful-ai-mcp-server' ),
			esc_attr( $on ? 'true' : 'false' )
		);
	}

	/**
	 * An AI app as its mark, named for screen readers and on hover: Claude's spark, a neutral spark for the rest.
	 *
	 * @param string $name App name.
	 */
	private function app_icon( $name ) {
		printf( '<span class="cf-app-icon" title="%1$s">', esc_attr( $name ) );
		Icons::show( 'spark' );
		printf( '<span class="screen-reader-text">%s</span></span>', esc_html( $name ) );
	}

	/** The address an AI app needs, ready to copy (admin.js copies it and says "Copied"). */
	private function mcp_row() {
		echo '<div class="cf-mcp">';
		printf( '<label class="cf-mcp-label" for="connectful-mcp-url">%s</label><div class="cf-mcp-field">', esc_html__( 'MCP URL', 'connectful-ai-mcp-server' ) );
		printf( '<input type="text" id="connectful-mcp-url" class="cf-mcp-input" value="%s" readonly spellcheck="false" aria-describedby="connectful-mcp-help">', esc_attr( Product::mcp_url() ) );
		printf(
			'<button type="button" class="button connectful-button is-small cf-copy" data-connectful-copy="connectful-mcp-url" data-copied="%1$s" aria-label="%2$s">',
			esc_attr__( 'Copied', 'connectful-ai-mcp-server' ),
			esc_attr__( 'Copy MCP URL', 'connectful-ai-mcp-server' )
		);
		Icons::show( 'copy' );
		Icons::show( 'check', 'cf-copy-done' );
		printf( '<span class="cf-copy-text">%s</span></button></div>', esc_html__( 'Copy', 'connectful-ai-mcp-server' ) );
		printf( '<p class="cf-help" id="connectful-mcp-help">%s</p>', esc_html__( 'Paste this into Claude, ChatGPT or another AI app.', 'connectful-ai-mcp-server' ) );
		echo '<span class="screen-reader-text" role="status" aria-live="polite" data-connectful-copy-status></span></div>';
	}

	/** The "…" menu: pause or turn on AI access, and Disconnect (adding to an AI app belongs to setup, not here). */
	private function more_menu() {
		$paused = ( new Settings() )->is_paused();
		echo '<details class="cf-more" data-connectful-more>';
		printf( '<summary aria-label="%s">', esc_attr__( 'More', 'connectful-ai-mcp-server' ) );
		Icons::show( 'more' );
		echo '</summary><div class="cf-more-panel">';
		Form::button( 'pause', 'connectful_pause', $paused ? __( 'Turn on AI access', 'connectful-ai-mcp-server' ) : __( 'Pause AI access', 'connectful-ai-mcp-server' ), 'cf-more-item', array( 'paused' => $paused ? '0' : '1' ) );
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// Switching accounts in place is a development aid; everyone else disconnects and connects again.
			Form::button( 'connect', 'connectful_connect', __( 'Use another account', 'connectful-ai-mcp-server' ), 'cf-more-item' );
		}
		Form::button( 'disconnect', 'connectful_disconnect', __( 'Disconnect', 'connectful-ai-mcp-server' ), 'cf-more-item is-danger' );
		echo '</div></details>';
	}

	/**
	 * @param array $panel Account copy pushed by the server.
	 * @return string view, edit, full or custom.
	 */
	private function preset( array $panel ) {
		// The site's own permissions are the truth: they change here and on connectful.ai alike.
		$preset = ( new \Connectful\Connector\Storage\Permissions() )->preset();
		return in_array( $preset, array( 'view', 'edit', 'full' ), true ) ? $preset : 'custom';
	}

	/**
	 * Once, after coming back from Connectful: which account the site is now connected to.
	 *
	 * @param Settings $settings Runtime facts.
	 */
	private function connected_notice( Settings $settings ) {
		$account = $settings->fact( 'connected_account' );
		if ( ! is_string( $account ) || '' === $account ) {
			return;
		}
		/* translators: %s: account label, usually an e-mail address. */
		printf( '<div class="cf-notice is-success" role="status">%s</div>', esc_html( sprintf( __( 'Connected to Connectful as %s', 'connectful-ai-mcp-server' ), $account ) ) );
		$settings->remember( 'connected_account', null );
	}

	/** Not connected. Nothing has left the site at this point. */
	private function disconnected() {
		echo '<section class="connectful-card connectful-setup">';
		printf( '<h2>%s</h2>', esc_html__( 'Manage this site with AI', 'connectful-ai-mcp-server' ) );
		printf( '<p class="connectful-lead">%s</p>', esc_html__( 'Let your AI assistant write and edit this site\'s content: pages, posts, media, menus and SEO, only as far as you allow.', 'connectful-ai-mcp-server' ) );
		// The check runs first and its result sits above the button: a blocker replaces the button with its fix, a problem
		// that may stop the connection is shown plainly with the button still there.
		DoctorView::show( 'connect' );
		echo '<div class="connectful-setup-action" data-connectful-connect>';
		Form::button( 'connect', 'connectful_connect', __( 'Connect', 'connectful-ai-mcp-server' ), 'button button-primary connectful-button is-large' );
		echo '</div>';
		printf(
			'<p class="connectful-fineprint">%1$s <a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a> · <a href="%4$s" target="_blank" rel="noopener noreferrer">%5$s</a></p>',
			/* translators: %s: product name. */
			esc_html( sprintf( __( 'When you click, your site address and a one-time code go to %s. Nothing is sent before that.', 'connectful-ai-mcp-server' ), Product::NAME ) ),
			esc_url( Product::terms_url() ),
			esc_html__( 'Terms', 'connectful-ai-mcp-server' ),
			esc_url( Product::privacy_url() ),
			esc_html__( 'Privacy', 'connectful-ai-mcp-server' )
		);
		echo '</section>';
	}

	/**
	 * A pairing waiting for the person to confirm the account in wp-admin.
	 *
	 * @param array $pending Pending connection.
	 */
	private function pending( array $pending ) {
		echo '<section class="connectful-card connectful-setup">';
		printf( '<h2>%s</h2>', esc_html__( 'Is this your account?', 'connectful-ai-mcp-server' ) );
		printf( '<div class="connectful-who"><span class="connectful-avatar" aria-hidden="true">%1$s</span><strong>%2$s</strong></div>', esc_html( AccountMenu::initial( (string) $pending['account'] ) ), esc_html( $pending['account'] ) );
		printf( '<p class="connectful-lead">%s</p>', esc_html__( 'Connect only if this is you. If you did not start this, cancel.', 'connectful-ai-mcp-server' ) );
		echo '<div class="connectful-actions">';
		if ( get_current_user_id() === (int) $pending['admin_id'] ) {
			Form::button( 'confirm', 'connectful_confirm_' . $pending['connection_id'], __( 'Yes, connect', 'connectful-ai-mcp-server' ), 'button button-primary connectful-button is-large', array( 'connection_id' => $pending['connection_id'] ) );
		} else {
			printf( '<p>%s</p>', esc_html__( 'Only the administrator who started this can confirm it.', 'connectful-ai-mcp-server' ) );
		}
		Form::button( 'cancel', 'connectful_cancel', __( 'Cancel', 'connectful-ai-mcp-server' ), 'button connectful-button is-large is-quiet' );
		echo '</div></section>';
	}
}
