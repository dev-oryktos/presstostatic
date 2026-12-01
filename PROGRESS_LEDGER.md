# PROGRESS LEDGER (SINGLE SOURCE OF TRUTH)

## Current Status
- **Active Phase:** Phase 1 — Core Database & Crawler Engine
- **Last Completed Task:** Task 2.3 — Create `src/Deployers/CloudflareDeployer.php` (Cloudflare Pages Direct Upload API)
- **Current Task in Progress:** Task 3.1 — Create `src/Features/SearchIndexGenerator.php` (`search-index.json` + Fuse.js/Pagefind frontend bundle)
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
- [ ] Task 3.1: Create `src/Features/SearchIndexGenerator.php` (`search-index.json` + Fuse.js/Pagefind frontend bundle)
- [ ] Task 3.2: Create `src/Features/FormHandler.php` (Static JS webhook forwarder)
- [ ] Task 3.3: Create REST API endpoints (`src/Admin/RestController.php`) & React Dashboard (`src/Admin/ui/`)

## Handoff Notes for Next Agent
1. `src/Deployers/CloudflareDeployer.php` created and verified with `php -l`. Implements Cloudflare Pages Direct Upload API using WordPress HTTP API (`wp_remote_get`, `wp_remote_post`).
2. Implement Task 3.1: Create `src/Features/SearchIndexGenerator.php` (`search-index.json` + Fuse.js/Pagefind frontend bundle).
3. Verify PHP syntax with `php -l` and JS build with `npm run build` after changes, then update ledger and commit.
