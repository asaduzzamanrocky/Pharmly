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
