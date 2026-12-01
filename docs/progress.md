# Progress log

(date, step, commit, result)
- 2026-11-21 | storefront-shop-basics Step 4 (shop essentials) | 10df3d3 | backend 798 tests, storefront e2e 19/19 x3, lint/types/build ok
- 2026-11-21 | storefront-shop-basics Step 5 (SEO and sharing) | e970222 | backend ContentPagesTest 14 ok, storefront e2e 22/22, tsc ok
- 2026-11-21 | storefront-shop-basics Step 6 (per-client domain and settings, docs/deploy.md 7b) | 44940ce | docs only, nothing hard-coded found except the 'PharmaFlow Pharmacy' fallback shown only when no shop name is saved
- 2026-11-21 | storefront-shop-basics Step 7 (tests, docs, admin e2e for identity, pages, photos) | see git log | backend 800 tests, pint ok, admin e2e 45/45, storefront e2e 22/22, scan ok
- 2026-11-21 | storefront-editable Step 1 (data model and API) | 1897127 | backend 817 tests, pint ok
- 2026-11-21 | storefront-editable Step 2 (admin editor screens) | see git log | backend 819 tests, pint ok, admin e2e 48/48, tsc/lint/build ok
- 2026-11-21 | storefront-editable Step 3 (storefront reads the config) | see git log | backend 822 tests, pint ok, storefront e2e 28/28, admin e2e 48/48, tsc/lint/builds ok
- 2026-11-21 | storefront-editable Step 4 (docs and checks: api.md, go-live checklist, preflight, AGENTS.md) | see git log | backend 823 tests, pint ok, storefront e2e 28/28, admin e2e 48/48, secret scan ok
- 2026-11-21 | storefront-restyle Step 1 (foundation: tokens, fonts, header, drawer, footer, badges, motion module) | see git log | storefront e2e green, tsc/lint/build ok
- 2026-11-21 | storefront-restyle Step 2 (pages) | see git log | storefront e2e 28/28, tsc/lint/build ok
- 2026-11-21 | storefront-restyle Step 3 (GSAP animation) | see git log | motion spec 5/5, tsc/lint ok
- 2026-11-21 | storefront-restyle Step 4 (quality checks: Lighthouse, screenshots, e2e 07 and 08) | see git log | Lighthouse a11y 100, mobile perf 99-100; storefront e2e + backend + admin e2e at end of item 3
- 2026-11-21 | work item 4: docs/bangla-review.csv regenerated (1405 rows, +108 new English strings), no Bangla written | see git log | tools/bangla tests ok
- 2026-11-21 | work item 5: docs/desktop-plan.md (plan only, no code) | see git log | docs only
- 2026-11-21 | work item 6: preflight run (PASS 14, FAIL 24, WARN 4 on the dev PC) and docs/remaining-work.md; preflight no longer crashes before the storefront migration (isSample guard); dev DB migrated | see git log | backend tests, pint ok
- 2026-11-21 | pos-catalogue-descriptions Parts 1+2 (catalogue stock entry, suggested prices, MRP cap) | see git log | backend 835, admin e2e 53/53
- 2026-11-22 | cleanup of unneeded files (tag cleanup-before; Media/ untracked, template-backup and stray files removed, 1.35 GB regenerable output deleted) | see git log | backend 835 tests, storefront e2e 35/35, admin e2e 52/53 then 11/11 on rerun of the failing spec group (a slow cold-cache run); pint fails only on the unfinished WIP file api/app/Services/Monographs.php
- 2026-11-22 | pos-catalogue-descriptions Part 3 (generic monographs: queue, editor, openFDA drafts, storefront tabs, POS panel) | see git log | backend 850, admin e2e 19-monographs 3/3, storefront e2e 09-monographs 2/2
- 2026-11-22 | pos-catalogue-descriptions Part 4 (photos: receiving step with camera, missing report, source note, folder import) | see git log | backend photos tests 17, admin e2e 20-photos-part4 2/2
- 2026-11-22 | pos-catalogue-descriptions Part 5 (docs, Bangla review pack regenerated, e2e, Lighthouse for the medicine page) | see git log | backend 854, storefront e2e 37/37, admin e2e 57/57, Lighthouse detail page 100/100/100/100

## Storefront assets and redesign: what existed, what was added, what is still missing (2026-11-22)

Inspected before building (Part 6 of docs/prompts/storefront-assets-redesign.md).

Already there: header with top bar and mobile drawer from editable menus, footer with licence, home sections from the published config, product list with category / brand / generic / stock / Rx filters, product page with tabs, alternatives and JSON-LD, cart page, checkout (pickup and delivery zones), order page and tracking by order number + phone (rate limited, no login), account (phone + password, OTP verify and reset), addresses, order history, prescriptions upload, medicine requests, refill reminders (opt-in), contact page, 404, sitemap, robots, Open Graph image, GSAP motion (reduced motion aware), English / Bangla.

Added in this work: Hidophin headings (licence to confirm), optimised brand pictures and a lazy Lottie, brand library chooser in the admin editor, promo banner / call-outs / dosage-form tiles sections, hero with live search suggestions, cart drawer, sticky mobile bottom bar, 404 search box, dosage form and price range filters, API `sort` parameter (name, price, newest) with a sort box, Pharmacy structured data on the home page, order-success art.

Still missing (recorded as defaults in docs/decisions.md and docs/remaining-work.md): cart saved on the server for signed-in customers (the cart stays in the browser); sign-in by phone OTP alone (password plus OTP verification and reset exist; OTP-only sign-in needs a real SMS gateway to be meaningful); OTP-protected tracking (order number + phone with rate limit stays); analytics (none is installed, so there is no consent banner to build); GSAP page transitions (not added: calm pages stay untouched); manufacturer filter (manufacturers are the brands: the brand filter does it).
- 2026-11-22 | storefront-assets-redesign Parts 0 and 6 (assets, brand library, new sections, cart drawer, mobile bar, filters and sort, Pharmacy JSON-LD) | see git log (1033066, c1e0745, cc6ba0e and the header fix) | backend 860, storefront e2e 42/42, admin e2e 55/55 (17-storefront-editor rerun after restoring the starter delivery strip), Lighthouse home mobile 83-87 (missed 90, see docs/lighthouse-results.md), list / product / checkout 100
- 2026-11-22 | audit-and-code-cleanup (tag audit-before; dead code removed in 9894e09; audit report docs/audit-report.md) | see git log | backend 860, storefront e2e 42, admin e2e 55/56 then the failing spec fixed and re-run 5/5, secret scan PASS, composer / npm audit clean, preflight incomplete (dev database not running)

## Public Medicine directory: what existed and what was missing (2026-11-22)

Inspected before building (docs/prompts/storefront-medicine-directory.md).

Already there: the master catalogue of 22,683 medicines (22,671 imported, held back from the online store by the catalogue review gate until an official controlled list is loaded), the one controlled rule (`ControlledList`), generic monographs with a reviewed-only rule, the shop list and product pages (`/api/store/*`), the POS search, brand library pictures, Hidophin headings, GSAP motion, editable header / footer menus, content pages.

Missing (built in this work): a public read-only directory API separate from the shop; a directory visibility rule that is not the shop's rule (information only, ordering and requests stay behind the gate); Admin settings (off by default, prices off, noindex until verified, interim switch); the three-state banner with counts; storefront directory pages (home, letters, generics, medicines, search); chunked sitemap with an index; noindex handling; interim screen data; tests, e2e and Lighthouse for the pages.
- 2026-11-23 | client-demo-windows Parts 1 to 4 (demo mode and guards, demo:seed / demo:reset, one-origin Caddy layout, Windows launcher kit, docs/demo-windows.md) | see git log (98850f8, aedddac, f2b30cc and the docs commit) | backend 893, demo doctor all PASS locally and through a real quick tunnel, demo e2e 10/10 through the tunnel; PSScriptAnalyzer could not be run here
- 2026-11-23 | slim-down Parts 0 to 6 (working folder 3,642 to 2,895 MB, .git 59 to 55 MB, deployable package about 1.9 GB to 207 MB; tiered backup retention as a dry-run command; large-file pre-commit guard; dist builder and smoke test) | e4cd61b, 9d75822, 4a0a085, 8561a0b, 6d94cde and the report commit | backend 897, storefront e2e 55/55, admin e2e 57/58 then the failing spec passed alone, preflight unchanged (PASS 15 / FAIL 23 / WARN 5), package smoke 4/4; see docs/slim-report.md

## Finish-everything (2026-12-01, docs/prompts/finish-everything.md)

- Part 0: folder intact (dependencies present); C: 10.55 GB free at the start; MariaDB started; 897 tests, Pint, types, lint (0 errors) and both builds passed.
- Part 1: one line-ending rule | 0ee080f | 26 files differed only by CRLF; no content change.
- Part 2: medicine pictures | 7e25a6e | existing before: single photo, bulk attach, folder import, receiving step, missing report; built: provenance and review queue, open-licence fetch, ZIP import with undo, 12 placeholders, coverage. Image worker | 406f97f | 12 tests, its ZIP imports in a backend test. Not run on a real Ubuntu server.
- Part 3.1: saved cart | 974bc56 | backend 924.
- Part 3.2: phone performance | ac7c7ae | Lighthouse 93 to 98 on all measured pages (docs/lighthouse-results.md); storefront e2e 57/57.
- Part 3.3 to 3.8: Bangla wiring, gateway tests and webhooks, SMS template, monitoring and backup:verify, MySQL 8 script, demo script parse check | 0eb7682 | backend 945. `check-mysql.sh` on MariaDB 10.4: migrate / reset / migrate and triggers ok, backup and backup:verify PASS; test suite on MariaDB 944 of 945 in the full run, the one failure was a test that checked nothing on SQLite (fixed, passes on both). MySQL 8 itself: not run.
- Part 4: final check | c0df320 (saved-cart race fixed), 1050e43 (Symfony security patch, picture e2e) and the handover commit | backend 945, admin e2e 60/60, storefront e2e 58/58, image worker 12/12, package smoke 4/4, Lighthouse 93 to 100, audits clean, secret scan PASS, preflight 14 / 24 / 6 (development database not migrated); docs/audit-report.md
