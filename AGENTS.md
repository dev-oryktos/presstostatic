# MANDATORY AGENT OPERATING PROTOCOL

You are building **Open Static Press**, a 100% open-source WordPress static site generator.

## Context Recovery & Handoff Rules (CRITICAL)
1. **FIRST ACTION:** Before writing or modifying any code, ALWAYS read `PROGRESS_LEDGER.md` and run `git status` + `git log -n 3 --oneline`.
2. **ATOMIC EXECUTION:** Complete ONLY ONE checklist task from `PROGRESS_LEDGER.md` per cycle.
3. **VERIFICATION:** After writing PHP files, run `php -l <file>` to verify zero syntax errors. After JS changes, run `npm run build`.
4. **LEDGER UPDATE & COMMIT:** Before finishing any task or when approaching context/token limits:
   - Update `PROGRESS_LEDGER.md` (check off completed task, update "Current Task in Progress", and write clear "Handoff Notes for Next Agent").
   - Stage and commit your work: `git add . && git commit -m "feat(task-X.X): <short summary>"`.
5. **HANDOFF SIGNAL:** Every agent must end its final message with the standalone word "DONE" once the task is committed.
6. **CODING STANDARDS:**
   - PHP 8.1+ with `declare(strict_types=1);` and PSR-4 namespaces (`OpenStaticPress\`).
   - Use WordPress HTTP API (`wp_remote_get`, `wp_remote_post`) instead of raw cURL or heavy SDKs.
   - Escape all outputs (`esc_html`, `esc_url`) and sanitize all inputs (`sanitize_text_field`).
