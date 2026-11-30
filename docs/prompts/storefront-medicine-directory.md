# Task: public Medicine Directory on the storefront (separate from the shop and from the POS)

Read AGENTS.md, docs/decisions.md (catalogue review gate, controlled rule) and docs/licences.md first. Inspect what exists, list the gaps in docs/progress.md, then build only the gaps. Work through all parts in order without waiting for my "continue". Commit each part on its own after lint, types, builds, backend tests and the e2e suites it touches pass; run both full e2e suites with npm run e2e and a plain `git push` (never force) at the end. STOP and report only if a check still fails after two honest attempts, free disk on C: falls below 2 GB, a step needs a real paid service or my credentials, or a decision touches money, legal meaning or deletion of real data that you cannot settle with a safe default (record the default in docs/decisions.md and continue).

## What I want
The 22,671 imported catalogue medicines must appear on the public storefront as a browsable "Medicine directory" (A to Z, search, generic and brand pages) so customers can look medicines up. This must NOT merge with anything else:
- The shop (stocked, orderable medicines) stays exactly as it is.
- The POS and the admin medicine list (inventory) stay exactly as they are. The catalogue remains the suggestion source when adding products, nothing more.
- No catalogue-only medicine ever becomes stock, a cart line, a POS item or an inventory record. Stock still comes only through stock movements.

## Rules that do not change (never bypass)
- Controlled medicines (the flag OR the controlled generics list) are never shown, never searchable, never in the sitemap and never reachable by URL on the storefront.
- Ordering and medicine requests for catalogue-only medicines stay behind the existing catalogue review gate (official controlled list loaded and the catalogue verified). Until then the directory is information only: no cart, no request button, only "Ask the pharmacist" (Call and WhatsApp).
- No stock, money, prescription or delivery rule changes. No fake data, no invented prices, no scraping, no text or pictures copied from other sites.

## PART 1: Separate data path
1. Add a read-only storefront directory API (for example /api/public/directory) backed by a dedicated, indexed query or table/view built from the catalogue. It returns only the safe public fields: brand, generic, strength, dosage form, manufacturer, pack text, and reviewed monograph sections. It never returns controlled items, internal ids that leak stock, purchase prices or batch data.
2. Prices: show the catalogue price only when an Admin setting "Show catalogue prices in the directory" is ON (default OFF, because the test catalogue's licence and accuracy are unverified). Stocked medicines keep their real shop price in the shop.
3. Fast on 22,000+ rows: search as you type with typo tolerance, A to Z letter index, filters (dosage form, generic, manufacturer), pagination, and cached responses with revalidation. No page may do an unindexed scan.
4. A stocked medicine appears once in the shop and links to its directory entry; a directory-only medicine says "Not in stock here. Ask the pharmacist" and shows in-stock alternatives of the same generic where they exist (existing alternative logic).

## PART 2: Admin control (editable, nothing hard-coded)
1. Under the storefront editor add "Medicine directory" settings: Show directory (ON/OFF, default OFF until I turn it on), show catalogue prices (default OFF), page title and intro text (English and Bangla), disclaimer text, hero image from the brand library, and which sections appear.
2. The Admin banner on /inventory/controlled-list explains the three states in plain words: directory visibility, ordering gate, controlled list status. Show counts: how many catalogue medicines are visible in the directory, hidden because controlled, and hidden because of the gate.
3. Interim safety screen: because the official list may take time, add an optional Admin switch "Show unverified catalogue as information only". When ON it exposes catalogue medicines in the directory only, still excludes everything on the controlled generics list and everything matching a built-in conservative interim screen drawn from the publicly published international schedules (UN INCB narcotic and psychotropic lists, stored as data with source, date and a note that it is NOT the official Bangladesh list and must be replaced). It never enables ordering or requests. Record this decision and the legal caveat in docs/decisions.md and show a warning next to the switch. Default OFF.
4. Audit-log every change to these settings.

## PART 3: Storefront pages and design (use my Fonts and Media)
1. Pages: Directory home (search, A to Z, popular generics), letter pages, generic page (all brands, strengths, forms), medicine page (reuses the Part 3 monograph layout and shows only reviewed sections; otherwise facts only plus "Ask the pharmacist"), and links from the main navigation (editable menu).
2. Use the existing Hidophin headings, brand images, GSAP motion and the brand-library picker already built; keep Hind Siliguri for Bangla; keep WCAG AA contrast, reduced motion, and 360 px responsive layout. Mobile first and light: each directory page under 300 KB of JS.
3. Strong disclaimer on every directory page: "General information only. Availability and price are confirmed by the pharmacy. Not a substitute for advice from a doctor or pharmacist."
4. Empty, loading, error and no-results states everywhere; a "Can't find your medicine? Request it" link only where the gate allows requests, otherwise "Ask the pharmacist".

## PART 4: SEO without thin or wrong pages
1. Directory pages are noindex by default until I set "Directory verified" ON in settings (the catalogue licence and accuracy are unconfirmed). Add that setting (default OFF) and a sitemap that includes directory URLs only when it is ON, split into chunked sitemap files (for example 5,000 URLs each) with a sitemap index.
2. Canonical URLs, titles and descriptions per page, structured data (Drug or Product only with fields we actually have), breadcrumbs. Never put controlled items in any sitemap.

## PART 5: Tests, docs and report
1. Backend tests: controlled items never returned (flag, list and interim screen), the gate unchanged, no catalogue item can be added to cart or request while gated, prices hidden by default, audit entries, roles, API speed with 22k rows, shop and POS and inventory results unchanged.
2. e2e: directory search and A to Z, generic page, directory-only medicine shows "Ask the pharmacist", stocked medicine links to the shop, controlled medicine returns 404, settings toggles in admin, mobile layout, reduced motion, Bangla toggle. Lighthouse mobile on the directory home, a generic page and a medicine page (performance 90+, accessibility 100, SEO 100 or the reason).
3. Update docs/api.md, decisions.md, licences.md (catalogue data licence unknown; directory off and noindex until verified), go-live-checklist.md, remaining-work.md, AGENTS.md; regenerate docs/bangla-review.csv (English only).
4. Final reply to me: what was built, commit ids, test results, how many catalogue medicines are visible, hidden as controlled and hidden by the gate, free disk, what I must do (load the official controlled list, confirm the catalogue licence, turn the directory on, review monographs).
