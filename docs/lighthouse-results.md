# Lighthouse results (storefront, production build)

Run on 2026-11-21 against `next start` with the e2e API and demo data (Edge, Lighthouse 12, simulated throttling for mobile). Targets: accessibility 95 or more, performance 80 or more on mobile for home and detail.

| Page | Mode | Performance | Accessibility | Best practices | SEO | LCP | CLS | TBT |
|---|---|---|---|---|---|---|---|---|
| Home | mobile | 100 | 100 | 100 | 100 | 0.7 s | 0 | 50 ms |
| Home | desktop | 100 | 100 | 100 | 100 | 0.2 s | 0 | 0 ms |
| Medicine list | mobile | 100 | 100 | 100 | 100 | 0.8 s | 0 | 60 ms |
| Medicine list | desktop | 100 | 100 | 100 | 100 | 0.2 s | 0 | 0 ms |
| Medicine detail | mobile | 99 | 100 | 100 | 100 | 0.8 s | 0 | 120 ms |
| Medicine detail | desktop | 100 | 100 | 100 | 100 | 0.2 s | 0 | 0 ms |
| Checkout (not signed in) | mobile | 100 | 100 | 100 | 63 | 0.8 s | 0 | 60 ms |
| Checkout (not signed in) | desktop | 100 | 100 | 100 | 63 | 0.2 s | 0 | 0 ms |

Checkout SEO is 63 on purpose: `/checkout` is disallowed in `robots.txt` (a private page). Without a login the checkout shows the login prompt, so the real form was checked with the Playwright flows instead.

## What was fixed after the first run

First run: medicine list on mobile scored performance 79 with a layout shift of 0.506 (the page jumped when the medicines arrived), best practices 96 (a missing `favicon.ico`, a language button whose accessible name did not contain its visible text).

- The medicine list now shows placeholders the size of real cards while it loads and reserves the result-count line, so nothing jumps: CLS 0.506 to 0, performance 79 to 100.
- A neutral default `icon.svg` (the shop's own favicon still wins when set): no more 404 on `/favicon.ico`.
- The language button's accessible name starts with its visible text ("বাংলা - Switch language").

How to repeat: build with `NEXT_DIST_DIR=.next-lh`, run `next start -p 3011` against the e2e API (`node e2e/api-server.mjs`), then `npx lighthouse http://localhost:3011/ --preset=desktop` (omit the preset for mobile). The JSON reports are in `docs/lighthouse/` (git-ignored).

## Medicine page with a reviewed description and tabs (2026-11-22)

Production build against the e2e API, page `/products/<id>` of a medicine whose generic has a reviewed description (overview, indications, dosage, warnings, storage; plus the always-present Pack and price, Manufacturer and Other brands tabs).

| Page | Mode | Performance | Accessibility | Best practices | SEO | LCP | CLS | TBT |
|---|---|---|---|---|---|---|---|---|
| Medicine detail with description tabs | mobile | 100 | 100 | 100 | 100 | 0.8 s | 0 | 60 ms |
| Medicine detail with description tabs | desktop | 100 | 100 | 100 | 100 | 0.2 s | 0 | 0 ms |

## Redesign with pictures (2026-11-22)

Production build (`NEXT_DIST_DIR=.next-lh`), e2e API with demo data, Edge, Lighthouse mobile with simulated throttling. Raw JSON in `docs/lighthouse/` (git-ignored).

| Page | Performance | Accessibility | Best practices | SEO | LCP | CLS | TBT |
|---|---|---|---|---|---|---|---|
| Home | **83-87 (target 90, missed)** | 100 | 100 | 100 | 4.0-4.6 s simulated | 0 | 90 ms |
| Medicine list | 100 | 100 | 100 | 100 | 0.8 s | 0 | 80 ms |
| Medicine detail | 100 | 100 | 100 | 100 | 0.8 s | 0 | 60 ms |
| Checkout (not signed in) | 100 | 100 | 100 | 63 (on purpose: disallowed in robots.txt) | 0.8 s | 0.004 | 40 ms |

**Home miss, honestly:** the real (observed) LCP is 0.32 s and layout shift is 0; the score drops because the simulated slow-4G run charges the hero picture for about 470 KiB downloaded in parallel (five script files about 170 KB, three fonts, the picture). The hero picture itself is 37 KB (limit 200 KB) and is eager with high priority. Three attempts: (1) the Bengali fonts are no longer preloaded (83 to 87); (2) the taka sign U+09F3 was removed from the Hind Siliguri range so English pages stop downloading Bengali fonts for one glyph (the language button label still loads one weight); (3) no further change. Ideas not done: a smaller hero on phones, fewer chunks. First-load JavaScript is under 300 KB.

## Medicine directory (2026-11-22)

Production build against the e2e API (demo data), the directory switched on and verified (an unverified directory is noindex, which would only lower the SEO score). Mobile, simulated throttling. JavaScript is the transferred size of all scripts on the page.

| Page | Performance | Accessibility | Best practices | SEO | LCP | CLS | TBT | JS |
|---|---|---|---|---|---|---|---|---|
| Directory home | 100 | 100 | 100 | 100 | 0.8 s | 0 | 30 ms | 224 KB |
| Letter page (A) | 100 | 100 | 100 | 100 | 0.7 s | 0 | 50 ms | 224 KB |
| Generic page | 100 | 100 | 100 | 100 | 0.7 s | 0 | 20 ms | 224 KB |
| Medicine page | 100 | 100 | 100 | 100 | 0.7 s | 0 | 20 ms | 224 KB |
| Directory home (desktop) | 100 | 100 | 100 | 100 | | | | |

Fixed after the first run: the empty A to Z letters were faded text (contrast 2.09) and scored accessibility 96; they now use a dashed border with the normal soft text colour. The e2e demo data has about ten medicines; speed with 22,000 rows is covered by the backend test and the EXPLAIN check in docs/decisions.md.

## First screen on phones (2026-12-01)

Production build against the throwaway e2e API (demo data, directory on), Lighthouse mobile with simulated throttling, **median of 3 runs** on the same PC.

| Page | Performance before → after | LCP before → after | Transfer before → after | Accessibility / best practices / SEO |
|---|---|---|---|---|
| Home | 82 → **94** | 4.24 → 3.10 s | 482 → 319 KB | 100 / 100 / 100 |
| Medicine list | 88 → **95** | 3.80 → 2.98 s | 446 → 304 KB | 100 / 100 / 100 |
| Product | 97 → **98** | 0.77 → 0.78 s | 402 → 329 KB | 100 / 100 / 100 |
| Directory | 85 → **93** | 4.16 → 3.22 s | 488 → 388 KB | 100 / 100 / 100 |
| Directory medicine | 86 → **93** | 4.14 → 3.26 s | 434 → 302 KB | 100 / 100 / 100 |
| Checkout (redirects to login) | 100 → 100 (one earlier run 84: footer jump) | | 423 → 332 KB | 100 / 100 / 63 (noindex on purpose) |

What changed (same look): brand photos also at 384 and 768 px, so phones stop downloading the 1280 px files; the language button's one Bangla word uses the phone's own Bangla font, so the 74 KB web font loads only on Bangla pages; the animation code loads at the first scroll, tap or key press (or 4 s after the page loaded) and the home hero's opening is now the same fade in plain CSS; the search popup's code loads only when opened; the login page holds its height so the footer no longer jumps. Rejected: loading the animation code right after "load" or 300 ms later (LCP improved but blocking time rose, listing 86, directory 77).
