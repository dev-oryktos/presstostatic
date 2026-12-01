# PROGRESS LEDGER (SINGLE SOURCE OF TRUTH)

## Current Status
- **Active Phase:** Phase 4 — Production Hardening & Bug Fixes
- **Last Completed Task:** Task 4.1 — Updated `src/Crawler/UrlDiscovery.php` `resolve_url()` to strictly reject external hosts, protocol-relative/absolute URLs with non-matching hosts, `mailto:`, `tel:`, `javascript:`, `#` fragments, and WP system paths (`/wp-json`, `/xmlrpc.php`, `/wp-admin`, `/wp-login.php`, `/feed`, `?rest_route=`, `?rsd`), while allowing valid static assets and internal pages. Verified with `php -l`.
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
1. Updated `src/Crawler/UrlDiscovery.php` to strictly reject external hosts, protocol-relative or absolute URLs pointing outside base host, `mailto:`, `tel:`, `javascript:`, `#` fragments, and WordPress system paths (`/wp-json`, `/xmlrpc.php`, `/wp-admin`, `/wp-login.php`, `/feed`, `?rest_route=`, `?rsd`), while keeping valid static assets and internal pages.
2. Verified syntax of `src/Crawler/UrlDiscovery.php` with `php -l`.
3. Ready for Task 4.2: Update `src/Crawler/QueueWorker.php` so crawling any HTML page recursively discovers and queues new internal URLs via `UrlDiscovery` and loops batches until zero `pending` rows remain (up to 500 URLs).

### Phase 4: Production Hardening & Bug Fixes
- [x] Task 4.1: Update `src/Crawler/UrlDiscovery.php` so `resolve_url()` strictly rejects external hosts (host !== `parse_url(home_url(), PHP_URL_HOST)` so `fonts.googleapis.com/css2` is skipped), rejects `mailto:`, `tel:`, `javascript:`, and `#` fragments, and rejects WordPress system paths (`/wp-json`, `/xmlrpc.php`, `/wp-admin`, `/wp-login.php`, `/feed`, `?rest_route=`, `?rsd`), while still allowing static asset extensions (`.css`, `.js`, `.png`, `.jpg`, `.webp`, `.svg`, `.woff2`). Verify with `php -l`.
- [ ] Task 4.2: Update `src/Crawler/QueueWorker.php` so crawling any HTML page recursively discovers and queues new internal URLs via `UrlDiscovery` and loops batches until zero `pending` rows remain (up to 500 URLs). Verify with `php -l`.
- [ ] Task 4.3: Verify `src/Admin/RestController.php` `get_status()` matches `status = 'completed'` written by `QueueWorker.php`, and ensure `crawl()` deletes stale `/wp-json` or `/xmlrpc.php` rows from `wp_osp_urls`. Verify with `php -l`.
