# Task: remove dead code, then audit whether everything is finished

Read AGENTS.md, docs/remaining-work.md, docs/progress.md, docs/go-live-checklist.md and every file in docs/prompts first. Run this only after the current work (Part 3 and docs/prompts/storefront-assets-redesign.md) is finished, committed and passing. Work through both phases without waiting for my "continue". STOP and report only if a check still fails after two honest attempts, free disk on C: falls below 2 GB, or something would delete real data or change stock, money, controlled-drug, prescription or delivery behaviour.

NEVER touch: backups, the database, data\, api\storage, .env files, design-reference\, Media\, Fonts\, docs\prompts\, migrations and seeders, lock files, node_modules, vendor, git history. Never rewrite history, never force-push.

## PHASE 1: remove dead code (inside files, not only whole files)
1. Make a safety tag `audit-before`. Work in small groups, one commit each, so any group can be reverted.
2. Find and remove:
   - Unused exports, functions, components, hooks, types, constants and CSS classes in admin and storefront (use knip, ts-prune and the TypeScript compiler with noUnusedLocals and noUnusedParameters; confirm each with ripgrep).
   - Unused PHP code in api: private methods never called, unused imports (use statements), unused service or model methods, unused config keys, unused routes, controllers, form requests, policies, resources, jobs, events, listeners, Blade views and language keys (use Pint, PHPStan or Larastan if present, and ripgrep).
   - Commented-out code blocks, leftover console.log, dd(), dump(), var_dump, debugger, TODO or FIXME notes that are already done, and temporary debug routes or endpoints.
   - Duplicate helpers that do the same thing (merge into one and update callers).
   - Unused i18n keys in the English file (do not touch the Bangla review file or reviewed Bangla text).
3. Treat as USED: Laravel auto-discovery, route files, scheduled commands, queue jobs, policies registered by convention, Next.js file-based routes, dynamic imports, config read by string, and anything referenced by tests.
4. After each group run lint, type check, the build for the app touched, Pint, and the backend tests; run both e2e suites (npm run e2e) at the end. If a check fails, revert that group with git revert and list it as "kept, reason".
5. Never remove safety code only because it looks unused: pack-size confirmation, controlled-medicine checks, stock movement guards, audit logging, privacy scrub, rate limits, OTP checks. If one looks unused, list it under "needs my decision" instead.

## PHASE 2: audit what is finished and what is not
1. Build the checklist from docs/remaining-work.md, docs/progress.md, docs/go-live-checklist.md, AGENTS.md and the goals in every file in docs/prompts. For each item, verify it in the code and by running it (tests, the app on a local port, `php artisan pharmaflow:preflight`, `php artisan route:list`, the health endpoint); do not trust the docs alone.
2. For each item write a status: DONE (with the proof: test name, command output or commit id), PARTIAL (what is missing), NOT STARTED, or BLOCKED BY ME (needs my decision, a provider, credentials, a lawyer, an accountant or DGDA).
3. Cover at least: POS (stocked-only search, alternatives, selling, returns, controlled flow, receipts), stock and batches (FEFO, pack-size confirmation at every stock-adding path, expiry alerts), purchasing and suppliers, catalogue import and review gate, controlled list, medicine monographs and review queue, photos, suggested prices, customers and refills, delivery zones and rates, online orders and checkout, medicine requests, prescriptions access, storefront pages, editable storefront, fonts and media assets, Bangla, SMS driver, payments and courier drivers, reports, roles and permissions, audit log, privacy scrub and retention, backups, health and heartbeat, preflight, deploy docs, go-live checklist, desktop plan, licences.
4. Also run and report: full backend tests, Pint, lint, type checks, both builds, both full e2e suites, secret scan, `npm audit` and `composer audit` (report only, do not force-upgrade), Lighthouse on storefront home, listing, product and checkout, and the preflight result (PASS, WARN, FAIL counts with each FAIL and WARN named).
5. Look for loose ends: TODO or FIXME left in code, features behind a hidden or disabled flag, pages with placeholder text, buttons that do nothing, routes without tests, API endpoints without authorization checks, screens without empty, loading and error states, English text not in the i18n file, and forms without validation.
6. Fix small, safe gaps directly (missing empty state, missing test, dead link, wrong label). Do not start big new features; list those as NOT STARTED or PARTIAL.

## OUTPUT
1. Write docs/audit-report.md with: summary percentages (DONE / PARTIAL / NOT STARTED / BLOCKED BY ME), the full checklist table with proof, the check results, the removed-code list with commit ids, and a short "next 10 steps in order" list. Update docs/remaining-work.md to match, and note the changes in docs/progress.md and docs/decisions.md.
2. Commit, then `git push` (plain, never force). If the Part 3 work-in-progress commit is still local, push it only if every check above passes.
3. Final reply to me: free space on C: before and after, what dead code was removed (counts and the biggest items), the check results, what is finished, what is not, what only I can do, and the top 5 risks before real customers use it.
