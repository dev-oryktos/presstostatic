# PROGRESS LEDGER (SINGLE SOURCE OF TRUTH)

## Current Status
- **Active Phase:** Phase 3 — Dynamic Replacements & Admin UI
- **Last Completed Task:** Task 3.6 — Reset URLs to 'pending' on Discovery, verified QueueWorker batch export updates status to 'completed' / writes static files, and returned separate `download_url` JSON field with clickable React `<a href={downloadUrl} download>Download ZIP</a>` link in `App.js`.
- **Current Task in Progress:** None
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
1. Updated `RestController::crawl()` (`start_crawl()`) to reset any previously 'failed' or 'completed' URLs in `wp_osp_urls` back to 'pending' so re-running discovery re-crawls all URLs cleanly.
2. Verified `QueueWorker::process_batch()` updates row statuses to 'completed' and writes each fetched HTML/asset file into the export directory (`WP_CONTENT_DIR/uploads/open-static-press/export`).
3. Separated `download_url` into its own JSON field in `RestController::deploy_site()` and updated `App.js` to render a clean, clickable `<a href={downloadUrl} download>Download ZIP</a>` link button instead of raw HTML.
4. Verified all PHP files with `php -l` and rebuilt admin UI bundle via `npm run build`.

### Phase 4: Production Hardening & Bug Fixes
- [ ] Task 4.1: Update `src/Crawler/UrlDiscovery.php` so `resolve_url()` strictly rejects external hosts (host !== `parse_url(home_url(), PHP_URL_HOST)` so `fonts.googleapis.com/css2` is skipped), rejects `mailto:`, `tel:`, `javascript:`, and `#` fragments, and rejects WordPress system paths (`/wp-json`, `/xmlrpc.php`, `/wp-admin`, `/wp-login.php`, `/feed`, `?rest_route=`, `?rsd`), while still allowing static asset extensions (`.css`, `.js`, `.png`, `.jpg`, `.webp`, `.svg`, `.woff2`). Verify with `php -l`.
- [ ] Task 4.2: Update `src/Crawler/QueueWorker.php` so crawling any HTML page recursively discovers and queues new internal URLs via `UrlDiscovery` and loops batches until zero `pending` rows remain (up to 500 URLs). Verify with `php -l`.
- [ ] Task 4.3: Verify `src/Admin/RestController.php` `get_status()` matches `status = 'completed'` written by `QueueWorker.php`, and ensure `crawl()` deletes stale `/wp-json` or `/xmlrpc.php` rows from `wp_osp_urls`. Verify with `php -l`.

### Phase 4: Production Hardening & Bug Fixes
- [ ] Task 4.1: Update `src/Crawler/UrlDiscovery.php` to strictly reject external hosts (such as `fonts.googleapis.com/css2`), anchor/mailto/tel links, and WordPress system endpoints (`/wp-json`, `/xmlrpc.php`, `/wp-admin`, `/wp-login.php`, `/feed`, `?rest_route=`, `?rsd`). Verify with `php -l`.
- [ ] Task 4.2: Update `src/Crawler/QueueWorker.php` so crawling any HTML page recursively discovers and queues new internal URLs via `UrlDiscovery` and drains all `pending` rows in a loop (up to 500 URLs). Verify with `php -l`.
- [ ] Task 4.3: Update `src/Admin/RestController.php` so Step 1 (`crawl`) resets/cleans `wp_osp_urls` to `pending`, `get_status()` matches the exact `crawled` status column written by `QueueWorker`, and `deploy()` returns `download_url` as a separate JSON field instead of raw HTML in `message`. Verify with `php -l`.
- [ ] Task 4.4: Update `src/Admin/ui/App.js` to render a clickable `<a href={downloadUrl} download>Download ZIP</a>` link when `download_url` is returned, run `npm run build`, and verify cleanly.

### Phase 4: Production Hardening & Bug Fixes
- [ ] Task 4.1: Update `src/Crawler/UrlDiscovery.php` so `resolve_url()` strictly rejects external hosts (host !== `parse_url(home_url(), PHP_URL_HOST)` so `fonts.googleapis.com/css2` is skipped), rejects `mailto:`, `tel:`, `javascript:`, and `#` fragments, and rejects WordPress system paths (`/wp-json`, `/xmlrpc.php`, `/wp-admin`, `/wp-login.php`, `/feed`, `?rest_route=`, `?rsd`), while still allowing static asset extensions (`.css`, `.js`, `.png`, `.jpg`, `.webp`, `.svg`, `.woff2`). Verify with `php -l`.
- [ ] Task 4.2: Update `src/Crawler/QueueWorker.php` so crawling any HTML page recursively discovers and queues new internal URLs via `UrlDiscovery` and loops batches until zero `pending` rows remain (up to 500 URLs). Verify with `php -l`.
- [ ] Task 4.3: Verify `src/Admin/RestController.php` `get_status()` matches `status = 'completed'` written by `QueueWorker.php`, and ensure `crawl()` deletes stale `/wp-json` or `/xmlrpc.php` rows from `wp_osp_urls`. Verify with `php -l`.
