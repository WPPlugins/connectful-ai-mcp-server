<?php
/**
 * Suggested privacy policy text.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Privacy;

use Connectful\Connector\Config\Product;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Tells the site owner what leaves the site. */
class PolicyContent {

	/** Hooks the suggestion. */
	public function register() {
		add_action( 'admin_init', array( $this, 'add' ) );
	}

	/** Adds the text to the privacy policy guide. */
	public function add() {
		$text = sprintf(
			/* translators: 1: product name, 2: server address. */
			__( 'This site can be connected to %1$s (%2$s) by an administrator. While connected, the service can read, and where the administrator allows it change, site content that is not private or password protected (posts, pages, custom content types, media, menus, SEO fields), site and appearance settings, and the list of installed plugins and themes, within the permissions set by the administrator, and passes them to the AI assistant the administrator uses. Visitor data and user accounts are not collected or sent.', 'connectful-ai-mcp-server' ),
			Product::NAME,
			Product::server_url()
		);
		wp_add_privacy_policy_content( Product::NAME, wp_kses_post( '<p>' . $text . '</p>' ) );
	}
}
