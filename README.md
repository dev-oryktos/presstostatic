# Open Static Press

**Open Static Press** is a 100% open-source WordPress static site generator that exports your WordPress blog or website into pure, blazing-fast static HTML or a modern **Astro project**, complete with local search indexing (`search-index.json`), async form forwarding, and one-click direct publishing to **GitHub Pages**, **Cloudflare Pages**, or **Netlify**.

---

## Key Features

1. **Dual Export Formats**:
   - **Static HTML**: Clean, self-contained HTML files with rewritten internal URLs, stripped WP head bloat, and bundled static assets.
   - **Astro Project Export**: Packages your site into a fully structured Astro static site (`package.json`, `astro.config.mjs`, `src/layouts/BaseLayout.astro`, `src/pages/**/*.astro`, and `public/` assets) ready for modern CI/CD pipelines.
2. **Robust URL Crawler & Queue Engine**:
   - Incremental batch crawling powered by Action Scheduler with SHA-256 deduplication.
   - Strict internal host validation (filters out external domains, system paths like `/wp-json`, `/xmlrpc.php`, `/wp-admin`, and anchor/mailto/tel links).
3. **Built-in Search & Forms**:
   - Generates `search-index.json` during export for frontend search integration (Fuse.js / Pagefind).
   - Async JavaScript form handler to forward submissions to webhooks (e.g. Formspree).
4. **One-Click Cloud Deployments**:
   - **ZIP Export**: Direct download link for your static site archive.
   - **GitHub Pages**: Atomic tree commits via GitHub Trees API.
   - **Cloudflare Pages**: Direct ZIP uploads via Cloudflare Pages API.
   - **Netlify**: Direct ZIP deployments via Netlify API.
5. **In-App Setup Guide & Tutorials**:
   - Collapsible setup guides with direct links to obtain tokens and configuration IDs for GitHub, Cloudflare, and Netlify.

---

## System Requirements

- **PHP**: 8.1 or higher with `ZipArchive`, `DOMDocument`, and `curl` extensions.
- **WordPress**: 6.0 or higher.
- **Node.js**: 18+ (only required if building the admin UI from source).

---

## Installation

1. Download the latest release ZIP from GitHub or clone this repository into your WordPress plugins directory (`wp-content/plugins/open-static-press/`).
2. Run `composer install` inside the plugin directory to install dependencies (such as Action Scheduler).
3. Activate **Open Static Press** from the WordPress **Plugins** screen.
4. Navigate to **Static Press** in your WordPress admin menu.

---

## Quick-Start Tutorial & Credentials Guide

### 1. Discover & Queue URLs
Click **1. Discover & Queue URLs** to crawl your WordPress site and queue all internal pages.

### 2. Configure Deployment Targets
Scroll down to **Deployment & Feature Settings** and choose your export format and deployer:
- **GitHub**: Requires a repository (`owner/repo`), branch (`main`), and a Personal Access Token with `Contents: Read & Write` permission (`https://github.com/settings/tokens?type=beta`).
- **Cloudflare Pages**: Requires Account ID (`https://dash.cloudflare.com/`), Project Name, and an API Token with `Cloudflare Pages: Edit` permission (`https://dash.cloudflare.com/profile/api-tokens`).
- **Netlify**: Requires Site ID (found in Site Settings > General) and a Personal Access Token (`https://app.netlify.com/user/applications#personal-access-tokens`).

### 3. Run Export & Deploy
Click **2. Run Static Export & Build Assets** followed by **3. Deploy Static Site**.

---

## License

GPL-2.0-or-later — Free and open-source software.
