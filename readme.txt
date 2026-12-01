=== Open Static Press ===
Contributors: openstaticpress
Tags: static site generator, static html, astro, cloudflare pages, netlify, github pages, export
Requires at least: 6.0
Tested up to: 6.5
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Open Static Press is a 100% open-source WordPress static site generator that exports your site to pure static HTML or Astro.

== Description ==

Open Static Press converts your dynamic WordPress website into blazing-fast static HTML or a modern Astro project. 

### Key Features
* **Dual Export Formats**: Choose between standard static HTML or an Astro project structure.
* **Incremental Crawler**: Powered by Action Scheduler with SHA-256 deduplication and robust URL filtering.
* **Local Search**: Automatically generates `search-index.json` for client-side search.
* **Static Form Handler**: Forwards contact form submissions asynchronously via webhooks.
* **One-Click Cloud Deployments**: Deploy instantly to GitHub Pages, Cloudflare Pages, or Netlify, or download as a ZIP archive.
* **In-App Setup Guide**: Clear documentation and direct links to get API tokens.

== Installation ==

1. Upload the `open-static-press` folder to the `/wp-content/plugins/` directory.
2. Run `composer install` in the plugin directory to load dependencies.
3. Activate the plugin through the 'Plugins' menu in WordPress.
4. Go to **Static Press** in your admin menu to configure export and deployment settings.

== Frequently Asked Questions ==

= Does it support custom post types? =
Yes! The crawler automatically discovers internal links across your site, including posts, pages, and custom post types.

= Where are my credentials stored? =
API tokens and deployment settings are stored securely in your WordPress database (`wp_options`).

== Changelog ==

= 1.0.0 =
* Initial release with Static HTML & Astro exports, local search index, webhook form handler, and GitHub, Cloudflare, and Netlify deployers.
