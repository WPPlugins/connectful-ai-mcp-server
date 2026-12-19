=== Connectful – AI MCP Server ===
Contributors: connectfulai
Tags: mcp, ai, claude, chatgpt, ai agent
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.6.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WordPress MCP server: connect Claude, ChatGPT or another AI assistant or AI agent to write and edit pages, posts, SEO and media, with approvals.

== Description ==

Connectful is an AI MCP server built on the Model Context Protocol (MCP). It connects your WordPress site to Connectful (connectful.ai), a hosted MCP server, so your AI assistant or AI agent can work on your site's content. A Connectful account is required.

You add one MCP connector to your AI app. Your AI agent can then read and edit your site's content within the access level you choose.

This plugin edits content. It does not administer your site: it does not install, activate, update or remove plugins or themes, manage users, update WordPress, run scheduled tasks, change permalinks, search engine visibility or the homepage, or run code. It never adds or changes code: no custom CSS, JavaScript, PHP, raw HTML or code shortcodes in posts, pages, media, page builders, menus, settings or global styles. Code an administrator already added stays exactly as it is.

= What your AI agent can do =

* Pages, posts and public custom post types, with their categories and tags: list, read, create, edit, move to the trash, and delete for good with your approval.
* SEO fields in Yoast SEO, Rank Math, SEOPress, SureRank and SiteSEO: SEO title, meta description, canonical URL, focus keyword, social title, description and image, and noindex. All in One SEO (AIOSEO) fields can be read.
* Page builders: text, images, links and layout in Elementor, Beaver Builder, Bricks, Breakdance and SeedProd. Custom CSS, custom JavaScript, code elements and custom attributes are never written; code already on the page stays as it is. Header and footer conditions for the Elementor Pro and Divi theme builders.
* Block validation: block markup is checked before it is saved. Unknown blocks, broken block comments and bad attributes are refused and nothing changes.
* Menus: list, read, save and delete.
* Media: add from a public https address, edit alt text, caption and title, delete.
* Basic WordPress settings (site title, tagline, date and time format, timezone, posts per page, default category), and appearance: site logo, site icon and global styles (colors, fonts and spacing; no custom CSS).
* Themes and plugins: see which are installed and active, read only.
* Site status: the WordPress version and whether an update is available, the list of scheduled tasks, and clearing the cache of common caching plugins.

= Access levels and approvals =

* View only: your AI can read your site but not change it.
* Edit content (the default): posts, pages, media, menus and SEO.
* Full access: also settings and appearance, and deleting for good.

Deleting something for good waits for your approval on connectful.ai. You can turn on "Skip all approvals" if you want changes to apply right away.

You choose the access level and the approval settings on the Connectful page in wp-admin. In your Connectful account at connectful.ai you can lower the access level or change the approval settings; raising the access level is done only in wp-admin.

Your AI works as the administrator who connected the site, with that person's WordPress permissions.

There is no undo and the plugin makes no backups. Changes apply to your live site. Keep your own backups and approve with care.

= You stay in control =

* Pause AI access from the admin bar at any time. The connection stays; your AI cannot reach the site until you turn access back on.
* Disconnect from the Connectful page. The key is deleted on the site at once.
* The AI never sees passwords, wp-config.php or secret keys. Private and password-protected content is not shared.
* Secure MCP connection with no Application Passwords. The plugin accepts only requests signed with your connection's key and stores only the public half of that key.

= Works with =

Claude, Claude Code, ChatGPT, Cursor and other MCP clients that support remote MCP servers. Setup steps for each AI app are at connectful.ai/setup.

== Installation ==

1. Install and activate the plugin.
2. Open the Connectful menu in wp-admin and click Connect this site.
3. Sign in to Connectful, confirm the connection, and you are back in wp-admin.
4. Choose an access level, then add Connectful to your AI app. Setup steps for Claude, ChatGPT, Claude Code and Cursor are at connectful.ai/setup.

== Frequently Asked Questions ==

= What is MCP? =

The Model Context Protocol (MCP) is an open standard that lets an AI assistant use tools on another system. Connectful is a hosted MCP server; this plugin is the part that runs on your WordPress site.

= Which AI apps can I use? =

Claude, Claude Code, ChatGPT, Cursor and other MCP clients that can add a remote MCP server or connector.

= Do I need an account? =

Yes. The plugin works with a Connectful account at connectful.ai.

= Can the AI change my live site? =

Yes, within the access level you choose. Changes apply right away. Choose View only if you only want answers.

= Which changes wait for my approval? =

Deleting something for good, including a media file. You approve it on connectful.ai. They apply without approval only if you turn on "Skip all approvals".

= Is there an undo or backup? =

No. Connectful does not make backups and cannot undo a change. For posts and pages, the WordPress revisions screen keeps earlier versions. Keep your own backups.

= How do I stop it at once? =

Use Pause AI access in the admin bar, or click Disconnect on the Connectful page.

= What happens if I deactivate or delete the plugin? =

Deactivating closes all access. Deleting removes the plugin's tables and settings.

= Is the MCP connection secure? =

The plugin accepts only requests signed with your connection's key, stores only the public half of that key, and does not create Application Passwords. Your AI never sees passwords, wp-config.php or secret keys.

== External services ==

This plugin connects your site to the Connectful service (https://connectful.ai), a hosted MCP server, so that your AI assistant can work with your site. Nothing is sent before an administrator clicks Connect.

* When you click Connect: your browser is sent to connectful.ai with your site address, REST API address, wp-admin return address and a one-time code.
* When the connection is confirmed: the connection id is sent so the service can mark it active.
* When you change the access level or "Skip all approvals" in wp-admin: the connection id is sent so the service reads the new settings.
* When you click Disconnect or replace a connection: the connection id is sent so the service can remove it.
* While connected: the service calls this site. Answers contain the site name, address, language, WordPress and plugin versions, the permissions in force and the data sources you switched off, and yes/no flags for whether an analytics snippet, a Microsoft Clarity snippet, a Search Console verification tag or WooCommerce is present (the plugin checks this by fetching your site's own home page). Within the access level you chose, answers also contain your content, media details, menus, SEO fields, settings, appearance settings, the names and versions of installed plugins and themes, the PHP version, scheduled tasks (hook names and next run times) and whether a WordPress core update is available. User accounts and passwords are never sent.
* While connected and within your access level: the service asks this site to make changes. To add media, this site downloads files from public https addresses your AI names.
* While connected: the service sends this site a lower access level or new approval settings when you change them on connectful.ai, the approvals you give on connectful.ai for changes that wait for you, and short display data shown in wp-admin.

Terms of Use: https://connectful.ai/legal/terms
Privacy Policy: https://connectful.ai/legal/privacy

== Changelog ==

= 0.6.4 =
* First release on WordPress.org: content, SEO, media, menus, page builders, settings and design. No site administration, no custom code.

== Upgrade Notice ==

= 0.6.4 =
First release on WordPress.org.
