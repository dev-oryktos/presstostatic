# PROGRESS LEDGER (SINGLE SOURCE OF TRUTH)

## Current Status
- **Active Phase:** Phase 1 — Core Database & Crawler Engine
- **Last Completed Task:** Task 0.1 — Environment & Repo Scaffolding
- **Current Task in Progress:** Task 1.1 — Custom DB Schema (`wp_osp_urls` & `wp_osp_jobs`)
- **Blocking Issues:** None

## Architecture Decisions & State
- **Namespace:** `OpenStaticPress\` mapped to `src/`
- **Queue Engine:** `woocommerce/action-scheduler` bundled via Composer
- **Admin UI:** `@wordpress/scripts` compiling `src/Admin/ui/index.js` -> `assets/build/`
- **Local WP Symlink Target:** Linked to `~/Local Sites/solara/app/public/wp-content/plugins/open-static-press`

## Task Checklist
### Phase 1: Core Database & Crawler
- [x] Task 0.1: Scaffold Composer, npm, and base plugin header
- [ ] Task 1.1: Create `src/Database/Schema.php` (`wp_osp_urls` and `wp_osp_jobs` tables via `dbDelta`)
- [ ] Task 1.2: Create `src/Crawler/UrlDiscovery.php` (DOMDocument parser for `<a>`, `<img>`, `<link>`, `<script>`)
- [ ] Task 1.3: Create `src/Crawler/CssAssetExtractor.php` (regex `url(...)` extractor for fonts/backgrounds)
- [ ] Task 1.4: Create `src/Crawler/UrlRewriter.php` (relative/absolute path rewriting & WP head bloat stripper)
- [ ] Task 1.5: Create `src/Crawler/QueueWorker.php` (Action Scheduler batch processor + SHA-256 incremental hash check)

### Phase 2: Exporters & Deployers
- [ ] Task 2.1: Create `src/Deployers/ZipDeployer.php` (`ZipArchive` exporter)
- [ ] Task 2.2: Create `src/Deployers/GitHubDeployer.php` (GitHub Trees API batch commit uploader)
- [ ] Task 2.3: Create `src/Deployers/CloudflareDeployer.php` (Cloudflare Pages Direct Upload API)

### Phase 3: Dynamic Replacements & Admin UI
- [ ] Task 3.1: Create `src/Features/SearchIndexGenerator.php` (`search-index.json` + Fuse.js/Pagefind frontend bundle)
- [ ] Task 3.2: Create `src/Features/FormHandler.php` (Static JS webhook forwarder)
- [ ] Task 3.3: Create REST API endpoints (`src/Admin/RestController.php`) & React Dashboard (`src/Admin/ui/`)

## Handoff Notes for Next Agent
1. Implement `src/Database/Schema.php` first. Ensure `dbDelta()` uses strict WordPress SQL spacing (two spaces after `PRIMARY KEY`, lowercase column types).
2. Test syntax with `php -l src/Database/Schema.php` before marking Task 1.1 complete.
