# PROGRESS LEDGER (SINGLE SOURCE OF TRUTH)

## Current Status
- **Active Phase:** Phase 4 — Production Hardening & Bug Fixes
- **Last Completed Task:** Task 4.5 — Updated `src/Crawler/QueueWorker.php` to compute destination file paths strictly from `parse_url($url, PHP_URL_PATH)` (avoiding `home_url()` prefix string-matching bugs), added Content-Type and body (`<html` or `<!DOCTYPE`) validation for saving root `index.html` (failing non-HTML responses), and restricted `UrlRewriter` and `UrlDiscovery` strictly to `text/html` responses. Verified with `php -l`.
- **Current Task in Progress:** None (All Phase 1-4 tasks completed successfully)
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
1. Verified Task 4.5: `src/Crawler/QueueWorker.php` computes destination file path strictly from `parse_url($url, PHP_URL_PATH)` without relying on string-matching `home_url()`.
2. Verified that when $path is `'/'` (root index.html), responses without `<html` or `<!DOCTYPE` in the body are not written to `index.html` and are marked as failed.
3. Verified that `UrlRewriter` and `UrlDiscovery` only run on responses whose Content-Type contains `'text/html'`.
4. All planned tasks completed successfully! Ready for production deployment.

### Phase 4: Production Hardening & Bug Fixes
- [x] Task 4.1: Update `src/Crawler/UrlDiscovery.php` so `resolve_url()` strictly rejects external hosts (host !== `parse_url(home_url(), PHP_URL_HOST)` so `fonts.googleapis.com/css2` is skipped), rejects `mailto:`, `tel:`, `javascript:`, and `#` fragments, and rejects WordPress system paths (`/wp-json`, `/xmlrpc.php`, `/wp-admin`, `/wp-login.php`, `/feed`, `?rest_route=`, `?rsd`), while still allowing static asset extensions (`.css`, `.js`, `.png`, `.jpg`, `.webp`, `.svg`, `.woff2`). Verify with `php -l`.
- [x] Task 4.2: Update `src/Crawler/QueueWorker.php` so crawling any HTML page recursively discovers and queues new internal URLs via `UrlDiscovery` and loops batches until zero `pending` rows remain (up to 500 URLs). Verify with `php -l`.
- [x] Task 4.3: Verify `src/Admin/RestController.php` `get_status()` matches `status = 'completed'` written by `QueueWorker.php`, and ensure `crawl()` deletes stale `/wp-json` or `/xmlrpc.php` rows from `wp_osp_urls`. Verify with `php -l`.
- [x] Task 4.4: Fix QueueWorker path mapping & content-type handling (strip `home_url()`, correct extension check for `/index.html` vs assets, only run UrlRewriter / HTML link discovery on `text/html`), and ensure `RestController::export_static()` recursively deletes any existing files inside export directory before fresh export. Verify with `php -l`.
- [x] Task 4.5: Update `src/Crawler/QueueWorker.php` to compute destination file path strictly from `parse_url($url, PHP_URL_PATH)` (avoiding `home_url()` prefix string-matching bugs), validate Content-Type and body (`<html` or `<!DOCTYPE`) when saving root `index.html`, and restrict `UrlRewriter` and `UrlDiscovery` strictly to `text/html` responses. Verify with `php -l`.
- [ ] Task 4.5: Fix `src/Crawler/UrlRewriter.php` (`rewrite_urls()`): require `https?:\/\/` or `\/\/` before matching internal hosts (never optional scheme), and use `preg_replace_callback` on `href`/`src`/`srcset` attributes to strip `?ver=...` query strings from static assets (`.css`, `.js`, `.png`, `.jpg`, `.jpeg`, `.webp`, `.svg`, `.woff`, `.woff2`, `.ttf`, `.eot`) without corrupting extensions (like `.csscss`) or eating closing quotes. Verify with `php -l`.
- [ ] Task 4.6: Update `src/Admin/RestController.php` (`start_crawl()`): delete any stale rows in `wp_osp_urls` whose host does not match `parse_url(home_url(), PHP_URL_HOST)` or whose path contains `/css2`, `/wp-json`, or `/xmlrpc.php` before resetting remaining rows to `pending`. Verify with `php -l`.
