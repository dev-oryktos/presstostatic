# PROGRESS LEDGER (SINGLE SOURCE OF TRUTH)

## Current Status
- **Active Phase:** Phase 5 — Astro Project Export & One-Click Cloud Deployments
- **Last Completed Task:** Tasks 5.4 & 5.5 — Updated `src/Admin/RestController.php` to support export formats (`html` or `astro`), deploy targets (`zip`, `github`, `cloudflare`, `netlify`), saved deployment credentials in `wp_options` (`osp_deploy_settings`), and updated `src/Admin/ui/App.js` with Export Format and Deployment Target selectors, Netlify settings, and built with `npm run build`. Verified with `php -l` and `npm run build`.
- **Current Task in Progress:** None (All Phase 5 tasks completed successfully!)
- **Blocking Issues:** None

## Architecture Decisions & State
- **Namespace:** `OpenStaticPress\` mapped to `src/`
- **Queue Engine:** `woocommerce/action-scheduler` bundled via Composer
- **Admin UI:** `@wordpress/scripts` compiling `src/Admin/ui/index.js` -> `assets/build/`
- **Local WP Symlink Target:** Linked to `~/Local Sites/solara/app/public/wp-content/plugins/open-static-press`

## Task Checklist
### Phase 1: Core Database & Crawler
- [x] Task 0.1: Scaffold Composer, npm, and base plugin header
- [x] Task 1.1: Create `src/Database/Schema.php` (`wp_osp_urls` and `wp_osp_jobs` tables via `dbDelta`)
- [x] Task 1.2: Create `src/Crawler/UrlDiscovery.php` (DOMDocument parser for `<a>`, `<img>`, `<link>`, `<script>`)
- [x] Task 1.3: Create `src/Crawler/CssAssetExtractor.php` (regex `url(...)` extractor for fonts/backgrounds)
- [x] Task 1.4: Create `src/Crawler/UrlRewriter.php` (relative/absolute path rewriting & WP head bloat stripper)
- [x] Task 1.5: Create `src/Crawler/QueueWorker.php` (Action Scheduler batch processor + SHA-256 incremental hash check)

### Phase 2: Exporters & Deployers
- [x] Task 2.1: Create `src/Deployers/ZipDeployer.php` (`ZipArchive` exporter)
- [x] Task 2.2: Create `src/Deployers/GitHubDeployer.php` (GitHub Trees API batch commit uploader)
- [x] Task 2.3: Create `src/Deployers/CloudflareDeployer.php` (Cloudflare Pages Direct Upload API)

### Phase 3: Dynamic Replacements & Admin UI
- [x] Task 3.1: Create `src/Features/SearchIndexGenerator.php` (`search-index.json` + Fuse.js/Pagefind frontend bundle)
- [x] Task 3.2: Create `src/Features/FormHandler.php` (Static JS webhook forwarder)
- [x] Task 3.3: Create REST API endpoints (`src/Admin/RestController.php`) & React Dashboard (`src/Admin/ui/`) (Verified QueueWorker integration, hook init, and deployers usage)
- [x] Task 3.4: Configure local SSL bypass (`sslverify` / `apply_filters('https_local_ssl_verify', false)`) in `QueueWorker.php` and return/display specific WP_Error/exception messages in `RestController.php` and `App.js`.

## Handoff Notes for Next Agent
1. Completed Tasks 5.4 & 5.5: Updated `src/Admin/RestController.php` and `src/Admin/ui/App.js` to fully support export format selection (`html` vs `astro`), deployment targets (`zip`, `github`, `cloudflare`, `netlify`), credential storage, and React UI controls.
2. Verified with `php -l` and `npm run build`. All phases (Phase 1 through Phase 5) are now fully implemented and verified!

### Phase 4: Production Hardening & Bug Fixes
- [x] Task 4.1: Update `src/Crawler/UrlDiscovery.php` so `resolve_url()` strictly rejects external hosts (host !== `parse_url(home_url(), PHP_URL_HOST)` so `fonts.googleapis.com/css2` is skipped), rejects `mailto:`, `tel:`, `javascript:`, and `#` fragments, and rejects WordPress system paths (`/wp-json`, `/xmlrpc.php`, `/wp-admin`, `/wp-login.php`, `/feed`, `?rest_route=`, `?rsd`), while still allowing static asset extensions (`.css`, `.js`, `.png`, `.jpg`, `.webp`, `.svg`, `.woff2`). Verify with `php -l`.
- [x] Task 4.2: Update `src/Crawler/QueueWorker.php` so crawling any HTML page recursively discovers and queues new internal URLs via `UrlDiscovery` and loops batches until zero `pending` rows remain (up to 500 URLs). Verify with `php -l`.
- [x] Task 4.3: Verify `src/Admin/RestController.php` `get_status()` matches `status = 'completed'` written by `QueueWorker.php`, and ensure `crawl()` deletes stale `/wp-json` or `/xmlrpc.php` rows from `wp_osp_urls`. Verify with `php -l`.
- [x] Task 4.4: Fix QueueWorker path mapping & content-type handling (strip `home_url()`, correct extension check for `/index.html` vs assets, only run UrlRewriter / HTML link discovery on `text/html`), and ensure `RestController::export_static()` recursively deletes any existing files inside export directory before fresh export. Verify with `php -l`.
- [x] Task 4.5: Update `src/Crawler/QueueWorker.php` to compute destination file path strictly from `parse_url($url, PHP_URL_PATH)` (avoiding `home_url()` prefix string-matching bugs), validate Content-Type and body (`<html` or `<!DOCTYPE`) when saving root `index.html`, and restrict `UrlRewriter` and `UrlDiscovery` strictly to `text/html` responses. Verify with `php -l`.
- [x] Task 4.5 (Rewrite): Fix `src/Crawler/UrlRewriter.php` (`rewrite_urls()`): require `https?:\/\/` or `\/\/` before matching internal hosts (never optional scheme), and use `preg_replace_callback` on `href`/`src`/`srcset` attributes to strip `?ver=...` query strings from static assets without corrupting extensions or eating closing quotes. Verify with `php -l`.
- [x] Task 4.6: Update `src/Admin/RestController.php` (`start_crawl()`): delete any stale rows in `wp_osp_urls` whose host does not match `parse_url(home_url(), PHP_URL_HOST)` or whose path contains `/css2`, `/wp-json`, or `/xmlrpc.php` before resetting remaining rows to `pending`. Verify with `php -l`.

### Phase 5: Astro Project Export & One-Click Cloud Deployments
- [x] Task 5.1: Create `src/Features/AstroGenerator.php` that converts the crawled static export directory into a valid Astro project (`package.json`, `astro.config.mjs`, `src/layouts/BaseLayout.astro`, `src/pages/**/*.astro` using `set:html` or `is:raw` safely, and `public/` for all assets and `search-index.json`). Verify with `php -l`.
- [x] Task 5.2: Create `src/Deployers/NetlifyDeployer.php` that uploads `static-site.zip` directly to `https://api.netlify.com/api/v1/sites/{site_id}/deploys` with `Content-Type: application/zip` and `Authorization: Bearer {token}`, returning the live deployment URL. Verify with `php -l`.
- [x] Task 5.3: Harden `src/Deployers/GitHubDeployer.php` and `src/Deployers/CloudflareDeployer.php` so both accept the export directory path cleanly, push all files atomically, and return the live deployment/commit URL with descriptive error handling. Verify with `php -l`.
- [x] Task 5.4: Update `src/Admin/RestController.php` to support `export_format` (`html` or `astro`), `deploy_target` (`zip`, `github`, `cloudflare`, `netlify`), saved deployment credentials in `wp_options` (`osp_deploy_settings`), and an optional `auto_deploy_on_save` (`save_post` hook) toggle. Verify with `php -l`.
- [x] Task 5.5: Update `src/Admin/ui/App.js` to add Export Format selector (`Static HTML` vs `Astro Project`), Deployment Target selector (`ZIP`, `GitHub`, `Cloudflare Pages`, `Netlify`), credential inputs with Save Settings button, and one-click Deploy status/live URL display, then run `npm run build`.

### Phase 6: In-App Setup Tutorials & GitHub Repo Documentation
- [ ] Task 6.1: Update `src/Admin/ui/App.js` to add a clean, collapsible **"Setup Guide & Where to Get Credentials"** tutorial section (plus inline "?" helper links next to each credential field) with direct clickable URLs and step-by-step instructions for:
  1. **GitHub Pages / Repo Push**: `https://github.com/settings/tokens?type=beta` (Fine-grained Personal Access Token with `Contents: Read & Write` permission) and `https://github.com/new` (create repository `owner/repo`).
  2. **Cloudflare Pages**: `https://dash.cloudflare.com/profile/api-tokens` (Create Token -> `Cloudflare Pages: Edit` permission) and `https://dash.cloudflare.com/` (copy Account ID from the dashboard URL or right sidebar).
  3. **Netlify**: `https://app.netlify.com/user/applications#personal-access-tokens` (New Access Token) and `https://app.netlify.com/` (Site Configuration -> General -> copy `Site ID` / API ID).
  4. **Astro Build Workflow**: Short guide explaining how choosing `Astro Project` exports a ready-to-deploy `package.json`, `astro.config.mjs`, `src/pages/`, and `public/` folder that builds automatically on Cloudflare Pages, Netlify, or Vercel when pushed to GitHub.
  Run `npm run build` to compile the updated React dashboard.
- [ ] Task 6.2: Create comprehensive GitHub repository documentation in the plugin root:
  - `README.md`: Overview, key features (Static HTML & Astro export, local search index, static form handler, one-click GitHub/Cloudflare/Netlify deployment, auto-deploy on save), system requirements, installation steps, and quick-start tutorial with direct credential links.
  - `DEPLOYMENT_GUIDE.md`: Step-by-step visual walkthroughs with exact URLs and permissions required for GitHub Pages, Cloudflare Pages, Netlify, and Astro CI/CD builds.
  - `PRIVACY.md`: Clear privacy & data handling disclosure explaining that Open Static Press runs 100% locally on the user's WordPress server, stores API tokens in WordPress options, and transmits files only to the user's explicitly configured GitHub/Cloudflare/Netlify endpoints (zero third-party telemetry or tracking).
  - `SECURITY.md` & `CONTRIBUTING.md` & `LICENSE` (GPL-2.0-or-later, standard for WordPress plugins).
- [ ] Task 6.3: Create a standard WordPress `readme.txt` in the plugin root (formatted to WordPress.org Plugin Directory standards with `=== Open Static Press ===`, `Contributors`, `Requires at least`, `Tested up to`, `Requires PHP`, `Stable tag`, `License: GPLv2 or later`, `== Description ==`, `== Installation ==`, `== Frequently Asked Questions ==`, and `== Changelog ==`).

### Phase 7: Fix Cloudflare Pages Direct Upload & Rebrand to StaticPress
- [ ] Task 7.1: Rewrite `src/Deployers/CloudflareDeployer.php` to use the official Cloudflare Pages Direct Upload API flow:
  1. Ensure project exists via `GET /client/v4/accounts/{account_id}/pages/projects/{project_name}` (if 404, auto-create it via `POST /client/v4/accounts/{account_id}/pages/projects` with `{"name": project_name, "production_branch": "main"}`).
  2. Obtain upload JWT via `GET /client/v4/accounts/{account_id}/pages/projects/{project_name}/upload-token` using the user's Bearer API Token.
  3. Upload all files via `POST https://api.cloudflare.com/client/v4/pages/assets/upload` with `Authorization: Bearer {jwt}` and JSON array `[{"key": sha256_or_blake2b_hex_32, "value": base64_encode(content), "metadata": {"contentType": mime}, "base64": true}]`, then register hashes via `POST https://api.cloudflare.com/client/v4/pages/assets/upsert-hashes`.
  4. Finalize deployment via `POST /client/v4/accounts/{account_id}/pages/projects/{project_name}/deployments` with multipart/form-data field `manifest` containing JSON `{"/index.html": hash, ...}` and return `['success' => true, 'url' => $result['url'] ?? "https://{$project_name}.pages.dev"]`.
  Verify with `php -l`.
- [ ] Task 7.2: Update `src/Admin/RestController.php` (`deploy_site()`) so `url` from `$deploy_result['url']` is returned in the JSON response (`'live_url' => $deploy_result['url'] ?? ''`) and included in `message`, and HTTP 400 is returned when `$result` is `false` so `apiFetch` catches and displays errors clearly. Verify with `php -l`.
- [ ] Task 7.3: Rebrand `src/Admin/AdminMenu.php`, `src/Admin/ui/App.js`, `README.md`, `DEPLOYMENT_GUIDE.md`, `PRIVACY.md`, `SECURITY.md`, `CONTRIBUTING.md`, and `readme.txt` to **StaticPress** (`staticpress`), add a clickable **"Open Live Site ↗"** button in `App.js` when `live_url` is returned, and run `npm run build`.

### Phase 7: Fix Cloudflare Pages Direct Upload & Rebrand to StaticPress
- [ ] Task 7.1: Rewrite `src/Deployers/CloudflareDeployer.php` to use the official Cloudflare Pages Direct Upload API flow:
  1. Ensure project exists via `GET /client/v4/accounts/{account_id}/pages/projects/{project_name}` (if 404, auto-create it via `POST /client/v4/accounts/{account_id}/pages/projects` with `{"name": project_name, "production_branch": "main"}`).
  2. Obtain upload JWT via `GET /client/v4/accounts/{account_id}/pages/projects/{project_name}/upload-token` using the user's Bearer API Token.
  3. Upload all files via `POST https://api.cloudflare.com/client/v4/pages/assets/upload` with `Authorization: Bearer {jwt}` and JSON array `[{"key": sha256_or_blake2b_hex_32, "value": base64_encode(content), "metadata": {"contentType": mime}, "base64": true}]`, then register hashes via `POST https://api.cloudflare.com/client/v4/pages/assets/upsert-hashes`.
  4. Finalize deployment via `POST /client/v4/accounts/{account_id}/pages/projects/{project_name}/deployments` with multipart/form-data field `manifest` containing JSON `{"/index.html": hash, ...}` and return `['success' => true, 'url' => $result['url'] ?? "https://{$project_name}.pages.dev"]`.
  Verify with `php -l`.
- [ ] Task 7.2: Update `src/Admin/RestController.php` (`deploy_site()`) so `url` from `$deploy_result['url']` is returned in the JSON response (`'live_url' => $deploy_result['url'] ?? ''`) and included in `message`, and HTTP 400 is returned when `$result` is `false` so `apiFetch` catches and displays errors clearly. Verify with `php -l`.
- [ ] Task 7.3: Rebrand `src/Admin/AdminMenu.php`, `src/Admin/ui/App.js`, `README.md`, `DEPLOYMENT_GUIDE.md`, `PRIVACY.md`, `SECURITY.md`, `CONTRIBUTING.md`, and `readme.txt` to **StaticPress** (`staticpress`), add a clickable **"Open Live Site ↗"** button in `App.js` when `live_url` is returned, and run `npm run build`.
