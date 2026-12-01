# Audit report

## Final check after "finish everything" (2026-12-01)

Written for: the owner (and the next developer). Runs are on the development PC, on the final code. Nothing is deployed and no real provider was called. The older audit of 2026-11-22 follows below and is kept as history.

| Check | Before (docs/slim-report.md, 2026-11-23) | Now |
|---|---|---|
| Backend tests | 897 passed | **945 passed** |
| Same suite on MariaDB 10.4 (`tools/db/check-mysql.sh`) | not run | full run 944 of 945; the one failure was a test that checked nothing on SQLite, since fixed and passing on both. Migrations, roll-back, both register triggers, and a `mysqldump` backup restored by `backup:verify`: passed. **MySQL 8 was not run** |
| Pint, type checks, lint | clean | clean (lint: 0 errors; the storefront has the same few warnings it had at the start of this work) |
| Both builds | ok | ok |
| Admin browser tests | 57 of 58, then the failure passed alone | **60 of 60** in the last full run |
| Storefront browser tests | 55 of 55 | **58 of 58** (6 optional screenshot runs skipped) |
| Image worker tests | did not exist | 12 of 12 (local fake server) |
| Lighthouse mobile, median of 3: home / list / product / directory / directory medicine / checkout | 86 / 88 / 100 / 84 / 81 / 89 | **94 / 95 / 100 / 93 / 93 / 100**; accessibility, best practices and SEO 100 (checkout SEO 63 on purpose) |
| Secret scan | PASS | PASS |
| `composer audit` | clean | five new Symfony advisories (published 2026-11-25) found today, **patched**; clean |
| `npm audit` (admin, storefront, image worker) | 0 | 0 |
| Preflight (development database) | PASS 15, FAIL 23, WARN 5 | PASS 14, FAIL 24, WARN 6. The two differences: FAIL `migrations` (three new migrations are not applied because the development database is not to be touched) and the new WARN `photo coverage` |
| Package smoke test | 4 of 4, 207 MB | **4 of 4, 205 MB** |
| Working folder / `.git` | 2,895 MB / 55 MB | 1,716 MB / 57 MB (less rebuildable output on disk now; not a change to the code) |

**Found and fixed during the final check**

- **Saved cart lost items (real bug, mine, fixed).** The server's copy of the cart arrived after the customer had added something and overwrote it: a quick customer reached an empty checkout. A sign-up test failed on it; a new test holds the reply back and fails on the old code (commit 1a6de7f).
- The picture-review browser test failed in full runs because earlier tests leave approved photos: the test now looks only for its own.
- One content-pages browser test failed once under load and passed in the next full runs.

**Status changes to the checklist below:** row 22 (saved cart) is DONE. Row 25: pictures now have provenance, a review queue and openly licensed / ZIP import. Row 26 (Bangla) stays PARTIAL: every approved text is now used; the rest waits for a reviewer. Rows 23 and 27: SMS connector template and delivery reports built; no provider. Row 28 stays BLOCKED: webhooks for bKash and SSLCommerz built and off; sandbox accounts needed. Row 32: `backup:verify` added. Row 38: alerts built; a server is needed. Public pages: performance gap of row "home 83-87" is closed.

**Not done, and why:** MySQL 8 (not installed here); the image worker's install script on a real Ubuntu server (none available); PSScriptAnalyzer (not installed; installing it was refused by this tool's safety rules: all demo and package scripts parse without errors); the client demo was not rebuilt (as asked); no live open-licence fetch against the catalogue (needs your contact address, and the development database was not to be touched).

---

# Earlier audit (2026-11-22)

Written for: the owner (and the next developer). Scope: docs/prompts/audit-and-code-cleanup.md. Safety tag before the dead-code work: `audit-before`.

How this was checked: every run below was done on 2026-11-22 on the development PC. "Proof" names the test class, the command or the commit. Test classes live in `api/tests/Feature`, browser flows in `admin/e2e` and `storefront/e2e`. What could not be run here (the development database is not running, no real providers) is marked.

## Summary

| Status | Items | Share |
|---|---|---|
| DONE | 25 | 66 % |
| PARTIAL | 6 | 16 % |
| NOT STARTED | 2 | 5 % |
| BLOCKED BY ME (needs the owner, a provider, a lawyer, an accountant or DGDA) | 5 | 13 % |
| Total | 38 | 100 % |

DONE means built and covered by a passing test or a run today. It does not mean launched: nothing is deployed, no real SMS, payment or courier call has been made, and no live data exists.

## Check results

| Check | Result |
|---|---|
| Backend tests (`php artisan test`) | **860 passed** (6830 assertions) |
| Pint (`pint --test`) | passed |
| Admin: `tsc --noEmit` (also with `--noUnusedLocals --noUnusedParameters`), eslint, build | no errors (eslint: 4 existing warnings, 0 errors) |
| Storefront: same | no errors (eslint: warnings only) |
| Storefront e2e (`npm run e2e`) | **42 passed** (after fixing a 6 px header overflow at 360 px that the new phone test found) |
| Admin e2e (`npm run e2e`) | 55 of 56 passed; the one failure (`17-storefront-editor`, the starter home lost its delivery strip in my redesign) was fixed and the spec re-run: 5 of 5 passed. A second full admin run was not repeated |
| Secret scan (`tools/deploy/scan-secrets.mjs`) | PASS: no secrets in 865 tracked files or the built front ends |
| `composer audit` | no advisories |
| `npm audit` (admin, storefront) | 0 vulnerabilities each |
| Lighthouse mobile (production build, simulated throttling) | list 100/100/100/100, product 100/100/100/100, checkout 100/100/100/63 (63 on purpose: robots.txt), **home performance 83-87 (target 90, missed)**, accessibility / best practices / SEO 100. Real LCP 0.32 s. Details and causes in docs/lighthouse-results.md |
| `php artisan pharmaflow:preflight` | **PASS 7, FAIL 10, WARN 3, incomplete**: the development database (MariaDB) is not running on this PC, so every database-based check (catalogue, controlled list, content pages, storefront content, demo stock, VAT confirmed, BIN, licence) could not run. FAIL: APP_ENV, APP_DEBUG, HTTPS URLs, public domains, secure cookies, Sanctum domains, SMS driver (fake), database user (root), database password, database (cannot be read). WARN: chat driver (fake), AI driver (fake), payment and courier drivers (sandbox only). The 24-FAIL run of 2026-11-21 in docs/remaining-work.md is the complete list; these local FAILs are expected on a development PC |
| Routes | 267 API routes; 23 without an auth middleware, all intended: logins, store catalogue / content / locations / images, order tracking (rate limited), payment callback, signed invoice link, chat webhooks (signature checked). No debug or test routes |
| Loose ends | no `console.log`, `dd()`, `dump()`, `debugger` or TODO / FIXME in code (the matches were phone-number placeholders) |

## Removed code (Phase 1)

Safety tag `audit-before`. One commit: **61c0bc6**.

| Removed | Where |
|---|---|
| unused private method `norm` (duplicate of an inline closure) | api/app/Services/Import/CatalogueImporter.php |
| unused re-export of `gsap` and `ScrollTrigger` | storefront/src/lib/motion.ts |
| unused re-export of `StockBadge`, `RxBadge` | storefront/src/components/ProductCard.tsx |
| unused helper `errorFor` | admin/src/components/storefront/fields.tsx |

Why so little: the project was already cleaned on 2026-11-22 (docs/cleanup-report.md) and `tsc --noUnusedLocals --noUnusedParameters` finds nothing in either app. knip lists more, all kept on purpose:
- 14 storefront and 1 admin "unused files" are the Playwright specs and set-up file (run by Playwright, not imported).
- `@fontsource-variable/montserrat` and `@fontsource/hind-siliguri` are read by path in `storefront/src/app/layout.tsx` (not an import).
- About 20 exported-but-only-used-in-their-own-file constants, functions and types (for example `shopClock`, `DAY_KEYS`, `MOTION_OK`, `PosBatch`): harmless; un-exporting them was not worth the churn.
- shadcn building blocks (`DialogClose`, `DialogTrigger`, `buttonVariants`, `ButtonProps`...) kept as a standard set.
- Not done: unused English i18n keys (keys are also built dynamically, for example `sort.${v}`, so a script cannot be trusted), PHP unused routes / policies / language keys beyond the private-method scan (no PHPStan or Larastan installed).

Needs my decision: nothing was found that looks unused but is safety code.

## Checklist

| # | Item | Status | Proof / what is missing |
|---|---|---|---|
| 1 | POS: stocked-only search, typo tolerance, alternatives levels 1-3 | DONE | PosSearchTest, admin e2e 01-pos, 02-pos-more |
| 2 | POS: selling by tablet / strip / box, FEFO, split payment, references used once | DONE | PosSaleTest, PosDiscountVatDueTest |
| 3 | POS: receipts (58 / 80 mm, English / Bangla, TAX INVOICE) and reprint | DONE | BanglaInvoiceTest, admin e2e receipt-bangla |
| 4 | Sales returns and cash register shifts | DONE | SalesReturnsApiTest, CashShiftsApiTest, admin e2e 03-sales-flow |
| 5 | Controlled flow at the counter, register (append-only) | PARTIAL | ControlledAtCounterTest, ControlledRegisterTest pass; the prescription image / number is still not captured in the register (AGENTS.md) |
| 6 | Stock, batches, FEFO, expiry alerts and write-off | DONE | StockPagesApiTest, PosSaleTest, admin e2e |
| 7 | Pack-size confirmation at every stock-adding path | DONE | PackReviewTest, GoodsReceiptPackConfirmTest, StockPathsPackConfirmTest, admin e2e 10, 11, 12 |
| 8 | Purchasing, goods received, supplier returns and dues | DONE | PurchasingTest, admin e2e 04 |
| 9 | Catalogue import and the review gate | DONE | CatalogueImporterTest, ImportSeedBackupCommandsTest, admin e2e 09 |
| 10 | Master catalogue search speed under 300 ms with 50,000 medicines | PARTIAL | `tools/perf/search-bench.mjs` exists and was run on earlier data; not re-run today because the development database is down |
| 11 | Controlled list (one rule, Admin-managed) | DONE (loading the official list: BLOCKED BY ME, row 33) | ControlledListTest, BulkOnlineSaleTest |
| 12 | Generic monographs, review queue, openFDA drafts | DONE | MonographTest, admin e2e 19, storefront e2e 09 |
| 13 | Medicine photos (no scraping, receiving step, missing report) | DONE | MedicineImagesTest, MedicinePhotosReportTest, admin e2e 16, 20 |
| 14 | Suggested prices, MRP cap with override | DONE | CatalogueStockEntryTest, admin e2e 18 |
| 15 | Customers, doctors, credit limits and customer dues | DONE | CustomersDoctorsApiTest, OwnerControlsTest, PosDiscountVatDueTest |
| 16 | Refill reminders | DONE | ChatAndRemindersTest |
| 17 | Delivery zones and rates | DONE | DeliveryZonesTest, LocationAdminTest, storefront e2e 08. Real zones and rates: BLOCKED BY ME (row 34) |
| 18 | Online orders and checkout (FEFO confirmation, prescription hold, refunds) | DONE | OnlineOrdersApiTest, OnlineRefundsAndSearchTest, OnlineInvoiceTest, storefront e2e 01 |
| 19 | Medicine requests | DONE | MedicineRequestsTest, RequestRetentionTest, storefront e2e 08 |
| 20 | Prescription access (private storage, logged) | DONE | OnlineOrdersApiTest, PrivacyChecksTest |
| 21 | Storefront pages: home, list with filters and sort, product, cart drawer, checkout, tracking, account, content pages, 404, JSON-LD | DONE | StoreCatalogueApiTest (filters, sort), storefront e2e 01-10 |
| 22 | Storefront: saved cart for signed-in customers | NOT STARTED | cart stays in the browser (docs/decisions.md "Storefront redesign: defaults") |
| 23 | Storefront: OTP-only sign-in and OTP-protected tracking | NOT STARTED | tracking is order number + phone (rate limited); needs a real SMS gateway to be meaningful |
| 24 | Editable storefront (draft, preview, publish, restore) and brand library | DONE | StorefrontEditorTest, StorefrontBrandTest, admin e2e 17 |
| 25 | Fonts and media assets | PARTIAL | optimised pictures and Lottie shipped; Hidophin and stock-media licences must be confirmed by the owner (docs/licences.md) |
| 26 | Bangla (reviewed text only) | PARTIAL | machinery done (BanglaTextsTest, admin e2e 13, storefront e2e 02); the review file `docs/bangla-review.csv` is regenerated, English only; nothing new is shown in Bangla until a Bangla speaker reviews it; other admin screens still English |
| 27 | SMS driver | PARTIAL | SmsDriverTest: fake driver works; no real gateway class exists |
| 28 | Payment and courier drivers | BLOCKED BY ME | StorePaymentsCouriersTest passes against fakes; sandbox credentials and live test runs are needed |
| 29 | Reports (nine, Excel / PDF) and dashboard | DONE | ReportsDashboardExpensesTest |
| 30 | Roles, permissions, staff accounts | DONE | StaffSecurityTest, SecurityHardeningTest, admin e2e 05, 07 |
| 31 | Audit log, privacy scrub, retention | DONE | RetentionTest, PrivacyChecksTest, OwnerControlsTest |
| 32 | Backups, health and heartbeat | DONE | BackupCommandTest, HealthAndHeartbeatTest. Encrypted off-site copies: not built (Phase 6) |
| 33 | Official controlled list loaded | BLOCKED BY ME | owner / DGDA must supply the list |
| 34 | Real delivery zones and rates | BLOCKED BY ME | owner must supply the price list |
| 35 | VAT settings and delivery-charge VAT confirmed | BLOCKED BY ME | accountant |
| 36 | `online_rx_enabled` (prescription medicines online) | BLOCKED BY ME | DGDA / lawyer |
| 37 | Preflight, deploy docs, go-live checklist, desktop plan, licences | DONE | PreflightCommandTest, PreflightGoLiveTest; docs/deploy.md, go-live-checklist.md, desktop-plan.md, licences.md exist. The deployment itself has not been done and the MySQL 8 trigger SQL is untested on MySQL 8 (BLOCKED until a server exists) |
| 38 | Real monitoring / alerting on the server; desktop app | PARTIAL | `GET /health` and the heartbeat command exist; real monitoring and alerting need a server. The desktop app (NativePHP) is a plan only (docs/desktop-plan.md) and is built only if the owner asks |

Rows 11, 17 and 37 are counted DONE for what is built; the part that only the owner can do is listed separately (rows 33, 34 and docs/remaining-work.md).

## Small gaps fixed during the audit

- The new phone-width e2e test found a header that was 6 px too wide at 360 px with a logo: fixed (29c8070).
- The starter home had lost its delivery strip in the redesign, which broke an admin e2e spec: restored (29c8070).
- `docs/remaining-work.md` said the medicine-list `sort` was not built; it is built now (8bc8f1d) and the file was updated.

## Next 10 steps, in order

1. Owner: confirm the Hidophin licence (web embedding, several clients) and keep the repository private until then.
2. Owner: start the local database, then run `php artisan migrate` on it (the two new migrations of 2026-12-15 and 2026-12-16) and `php artisan pharmaflow:preflight` again for the full list.
3. Owner: enter the shop identity (BIN, DGDA licence), review and mark the eight content pages, publish the storefront content.
4. Owner / DGDA: supply the official controlled list; then choose which medicines are sold online.
5. Accountant: confirm VAT settings and the delivery-charge VAT.
6. Owner: replace the development catalogue with the verified list and remove the demo stock.
7. Owner: choose an SMS provider and send its API documentation; then build the gateway class and run `sms:test` with the owner's go-ahead.
8. Owner / me: sandbox credentials for bKash, Nagad, SSLCommerz, Pathao, Steadfast, RedX; real sandbox runs.
9. Me: home page performance on a throttled phone (smaller hero on phones, fewer script files) to reach 90; saved cart; the controlled register prescription capture.
10. When a server exists: production `.env`, HTTPS, MySQL 8 trigger run, monitoring and encrypted off-site backups, then the go-live checklist.
