# AGENTS.md — PharmaFlow: Agentic Pharmacy Management + E-commerce

Read this whole file before writing code. It is the source of truth for scope,
stack, structure and rules. If something here conflicts with a request in chat,
ask the owner before proceeding.

---

## 1. What we are building

One system for a pharmacy (single shop first, multi-branch later) with three parts:

1. **Back office (admin)** — inventory, batches & expiry, POS, purchases,
   suppliers, prescriptions, customers, finance, reports, staff roles.
2. **Online store** — customers browse medicines/health products, upload
   prescriptions, order, pay, and track delivery.
3. **AI agent layer** — agents that watch the data and do routine work
   (reorder suggestions, expiry actions, prescription reading, customer chat),
   always with a human approving anything that changes money, stock or orders.

Launch market: **Bangladesh** (BDT, Bangla + English, local payments and couriers).
Worldwide version later — keep payments, couriers and tax behind interfaces.

Goal: lowest running cost. The current development environment is a Windows PC
using XAMPP (C:\xampp). Production should remain deployable to one small Linux VPS.

---

## 2. Stack (decided)

| Layer | Choice | Notes |
|---|---|---|
| Backend API | **Laravel 12 (PHP 8.3)** | REST API, Sanctum auth, queues, scheduler |
| Database | **MySQL 8** | Redis for cache + queues |
| Admin UI | **PharmaLy Next.js template** (Envato) | Lives in `/admin`. Replace its mock data with API calls. Keep its design. |
| Online store | **Next.js storefront** (App Router, TypeScript, Tailwind; same versions as `/admin`) | Lives in `/storefront`. Reads products, stock and orders only through the Laravel `/api/store/*` API — Laravel is the master. Shares no code with `/admin`. |
| AI agents | **Claude API** (tool use) | Agent code lives in Laravel (`app/Agents`). Model name in `.env`, never hard-coded. |
| Messaging | WhatsApp Cloud API, Facebook Messenger | For the customer chat agent |
| Local development | **XAMPP on Windows** (C:\xampp) | PHP 8.3+, MySQL/MariaDB, Apache virtual hosts; Redis optional locally (use database/file drivers if absent) |
| Production | One small Linux VPS | nginx, php-fpm, MySQL, Redis, Supervisor, cron, two Next.js apps (docs/deploy.md) |

Do not add new frameworks, databases or paid services without asking.

---

## 3. Repository layout

```
/api            Laravel backend (the only thing that writes to the main DB)
/admin          Next.js admin (PharmaLy template)
/storefront     Next.js online store (customers' app, talks to /api/store/*)
/docs           setup.md, decisions.md, api.md (keep updated)
/tools          helper tools (bangla, deploy, media, package, perf, image-worker: separate Node tool for picture downloads)
AGENTS.md       project rules (CLAUDE.md imports this file)
```

---

## 4. Core data model (Laravel migrations)

- `branches` (start with one)
- `users`, `roles`, `permissions` — roles: Admin, Manager, Pharmacist, Cashier, Delivery
- `medicines` — name (brand name), generic_id, brand_id, category_id, dosage_form,
  strength, manufacturer, dgda_reg_no, unit_id, barcode, `requires_prescription` (bool),
  `is_controlled` (bool), mrp, selling_price, tax_rate, reorder_level,
  is_online (show in store), image, `units_per_strip`, `strips_per_box`
  (both default 1). **mrp and selling_price are per smallest unit** (one tablet,
  capsule, bottle).
- `generics` — name, drug_class_id (e.g. Paracetamol)
- `drug_classes` — therapeutic class (e.g. Analgesic / Antipyretic)
- `brands`, `categories`, `units`, `suppliers`
- `batches` — medicine_id, batch_no, mfg_date, expiry_date, purchase_price,
  qty_received, qty_available, branch_id
- `stock_movements` — every change to stock (sale, purchase, return, adjustment,
  transfer, expiry write-off) with user_id and reason. **Stock is never edited
  directly; it is always the result of movements.**
- `purchase_orders`, `purchase_order_items`, `goods_received`
- `customers`, `customer_groups`
- `prescriptions` — customer_id, image_path, doctor_name, issued_date, status
  (pending / verified / rejected), verified_by (pharmacist user_id)
- `sales` — invoice_no, user_id, customer_id (later), subtotal, tax_total, discount,
  total, amount_paid, change_given, status
- `sale_items` — one row **per batch used**, grouped by `line_no`; sale_unit
  (unit / strip / box), unit_size, base_qty (smallest units), unit_price (per
  smallest unit), tax_amount, line_total
- `payments` — sale_id, method (cash / card / bkash / nagad), amount, reference
  (transaction ID for bKash / Nagad / card). Several rows per sale = split payment.
- `returns`, `return_items`
- `controlled_drug_register` — append-only (never edited or deleted): sold_at,
  medicine_id, batch_id, base_qty, patient name + phone, doctor name + reg. no,
  prescription_id, sale_id, pharmacist_id
- `doctors` — name, registration_no, phone, speciality
- `customer_dues` / due payments — credit sales (baki khata) and part payments
- `orders` (online), `order_items`, `deliveries`
- `expenses`, `cash_registers`
- `agent_tasks` — agent name, input, proposed action, status
  (proposed / approved / rejected / done), approved_by
- `audit_logs` (append-only; `audit:scrub` removes personal free text after `audit_retention_days`, never rows)

Sell from the batch with the **earliest expiry first (FEFO)**. Never sell an expired batch.
`expiry_date` is the last valid day: sellable through that day, never after.

### Selling units: tablet, strip, box
- Stock (`batches.qty_available`), `stock_movements` and `sale_items.base_qty` are always
  in the **smallest unit**. Selling 1 strip of 10 removes 10 from stock.
- The POS offers Tablet/Unit, Strip and Box depending on `units_per_strip` and
  `strips_per_box`. Strip price = unit price × units_per_strip; box price = unit
  price × units_per_strip × strips_per_box.
- One cart line may draw from several batches (FEFO); each batch gets its own
  `sale_items` row with the same `line_no`.
- Show stock in a friendly way, e.g. "5 boxes · 54 strips · 540 tablets".
- Later (only if the owner asks): per-pack price overrides and per-pack barcodes.

### Master catalogue vs stock
- `medicines` is the **master catalogue of ALL medicines** available in Bangladesh
  (tens of thousands), whether the shop stocks them or not.
- Stock comes **only** from `batches` (qty_available > 0 and not expired).
  "In stock" is always calculated, never a manual flag.
- Import the master list with an artisan command `medicine:import {csv}`.
  Column mapping is configurable; the data source is chosen by the owner
  (check its licence first — never scrape sites without permission).

### POS search and alternatives
- One search endpoint matching brand name, generic name, partial text, typos and
  barcode (MySQL FULLTEXT first; add a search engine only if it is too slow).
- Results: in-stock items first, with quantity, batch, expiry and price.
- If the searched medicine has **no stock**, return in-stock alternatives in levels:
  1. **Same generic + same strength + same dosage form** (other brands) — main substitutes.
  2. **Same generic, different strength or form** — flagged with a warning.
  3. **Same drug class** — information only, clearly marked.
- Only in-stock, non-expired batches count as alternatives.
- The pharmacist always chooses. Prescription-only and controlled items are never
  substituted automatically.
- Target: search over 50,000 medicines responds in under 300 ms (test with seeded data).

### Online store visibility
- Only medicines with `is_online = true` and stock > 0 are sold online.
- Out-of-stock product pages show **level-1 alternatives only**; for prescription
  items show "pharmacist will confirm".

---

## 5. Build phases — finish and test each before the next

**Phase 1 — Foundation**
Windows/XAMPP setup, Laravel API with auth and roles, medicines/brands/categories/units/
suppliers CRUD, connect PharmaLy login + medicines pages to the API.

**Phase 2 — Inventory & POS**

Done:
- Generics and drug classes (tables; generic auto-linked from `generic_name`)
- Batches, stock movements, FEFO across batches, expired stock never sold
- Selling units: tablet / strip / box
- POS search (brand, generic, strength, barcode, typo-tolerant) with stock and prices
- Similar products (alternatives) levels 1–3
- Sale saved in one transaction; cash / card / bKash / Nagad; receipt print
- Pharmacist confirmation for prescription and controlled items
- Admin screens for generics and drug classes (assign a class so level 3 works)
- Receive Stock screen (quantity in boxes / strips / tablets) on top of `POST /batches`
- `payments.reference` (required for bKash / Nagad / card) and split payment
- `php artisan pos:demo [--fresh]` to reset the demo stock safely
- A card / bKash / Nagad reference can be used only once per method
- Batches, Stock Levels and Expiry Management pages on real data (boxes / strips / tablets);
  expiry tabs: expired, 7, 30, 60, 90 days; dashboard expiry alert card; write-off of expired batches
- Customers and doctors (API + pages); optional customer on a sale with search and quick-add
- Controlled drug register: patient, doctor and pharmacist captured at sale time, one append-only
  row per batch used (model, query builder and database triggers); read-only register page
- Sales list, invoice view and receipt reprint (search by invoice no or customer phone);
  sales returns (Manager / Admin): stock back into the same batch, refund by the original payment
  method, never more than was sold
- Cash register shifts: open with opening cash, POS blocked without one, close with counted cash
  and the difference; Shift History page
- Settings > Business on real data; receipt with shop details, BIN and VAT per rate, 58 mm and
  80 mm layouts, English / Bangla labels

Still to do in Phase 2:
- Controlled drug register: the prescription itself (image / number) is not captured yet
- Confirm with the accountant that "prices include VAT" (the default) is right; it is a setting (Settings > Business)
- Master catalogue import command `medicine:import {csv}`
- Measure search speed with 50,000 seeded medicines (target < 300 ms); switch to MySQL
  FULLTEXT if slower

**Phase 3 — Purchasing & finance**
Purchase orders, goods received (creates batches), supplier returns, expenses,
customer dues (baki khata), reports (sales, purchase, stock value, expiry,
profit & loss, VAT), controlled-drug register report (PDF / Excel for DGDA).

**Phase 4 — Online store**
Store API in Laravel (`/api/store/*`): public catalogue endpoints plus customer endpoints
behind Sanctum login on a separate `customers` guard (customers never get admin access).
Customer account: phone + password (OTP later through `MessageProvider`, fake driver by
default), profile, addresses, order history. Checkout creates the order; prescriptions are
uploaded to private storage. Online order statuses: pending → on hold (needs prescription) →
confirmed → packed → shipped → delivered / cancelled. Confirming reserves and picks stock by
FEFO; prescription orders stay on hold until a pharmacist verifies them in admin.
Storefront app in `/storefront` (Next.js, mobile-first, English / Bangla, prices in ৳, SEO).
Payments behind `PaymentProvider`: cash on delivery (working); bKash, Nagad, SSLCommerz in
sandbox only. Couriers behind `CourierProvider`: Pathao, Steadfast, RedX in sandbox only,
`manual` driver by default; tracking number and status stored on the delivery.
Compliance: controlled medicines are never sold online; Rx online sales stay behind the
setting `online_rx_enabled` (default off) until the owner confirms DGDA rules; the pharmacy
licence number (from settings) is shown in every page footer.

Owner controls (Admin-only to change, audit-logged with who / old / new; see docs/api.md "Owner controls"): `cash_paid_affects_shift`, customer credit limits
(`credit_limit_enabled`, `default_credit_limit`, `customers.credit_limit`, Manager / Admin override with a reason), `audit_retention_days` (min 90), `chat_retention_days` and `task_note_retention_days` (min 30; nightly `privacy:scrub` blanks text, never deletes rows), the discount cap,
`online_rx_enabled`, `rx_image_to_ai_enabled`. The seeded admin must change the password at the first login and `db:seed` refuses weak passwords in production.

Done in Phase 4 (sandbox / test mode only; see docs/api.md and docs/decisions.md):
- Store API, separate `customer` guard, catalogue with level-1 alternatives, account, addresses, checkout,
  online orders with FEFO confirmation, private prescription upload, pharmacist verification
- Admin pages: Online Orders, Prescriptions, online-store settings
- Next.js storefront in `/storefront` (English / Bangla, mobile first, SEO, licence in footer)
- `PaymentProvider` (cash on delivery working; bKash, Nagad, SSLCommerz sandbox, unverified) and
  `CourierProvider` (manual default; Pathao, Steadfast, RedX sandbox, unverified)

Also done: separate unverified store accounts linked to the shop customer only after an OTP-verified phone,
password reset by OTP (fake SMS driver logs the code), "Mark refunded" for cancelled paid orders, store search
with the POS typo tolerance, VAT mode (`prices_include_vat`, default on) and "Receipt" vs "TAX INVOICE".

Phase 4 additions (storefront, requests, delivery; see docs/api.md and docs/decisions.md):
- **Catalogue on the storefront:** the whole active, non-controlled master catalogue is listed with a stock status (In stock / Low stock / Out of stock, calculated from batches),
  brand / generic / category / stock filters, and level 1 and 2 alternatives from buyable stock only. A medicine can be **ordered** only when it is `is_online`, in stock and
  (prescription) `online_rx_enabled` is on. Controlled medicines are never listed, ordered or requested: their page says "Available in store only, with prescription".
- **Medicine requests:** a verified customer requests an out-of-stock or typed medicine (rate limited per phone and IP, one open request per medicine); never reserves stock or takes
  payment; the staff Requests page marks contacted / available / fulfilled; stock arriving flags requests "available"; the pharmacist sends the SMS through `MessageProvider`;
  demand shows on the dashboard and in a reorder-agent suggestion. Retention: `request_retention_days` (Admin only, audited, default 90, minimum 30) blanks name, phone, note and the
  account link of closed requests in `privacy:scrub`.
- **Bulk "Sell online"** (Admin only, preview, one audit entry per action): switches on only active, over-the-counter, non-controlled medicines; prescription-only stay one by one.
- **Controlled list:** ONE rule (`ControlledList`): a medicine is controlled when its own flag is on OR its generic is on the Admin-managed `controlled_generics` table. It is used by the
  storefront, requests (typed names matched ignoring case and spelling), bulk Sell online, online checkout, refills, the chat agent, the POS (pharmacist confirmation, patient and doctor)
  and the controlled drug register. Never pre-filled from memory; the Admin loads it by CSV (preview, marked official). Until an official list is loaded the Admin dashboard, the Sell
  online dialog and the import say "Controlled list not loaded from an official source".
- **Delivery zones and rates** (off by default, `delivery_zones_enabled`): 8 divisions and 64 districts seeded, areas imported; partners (own riders or a courier), inside / outside city
  zones, dated rates (audited, CSV import / export, all-or-nothing), free-delivery threshold, cash-on-delivery rule, estimated time; with zones on an order needs a deliverable area or
  pickup. The charge is its own line on the order, outside goods VAT (the accountant must confirm), with a PDF invoice. Admin screens: Settings > Delivery and Settings > Locations.
- `php artisan pharmaflow:preflight` (read-only go-live check; FAIL when delivery is enabled but no zone can deliver) and `php artisan delivery:demo` (SAMPLE zones, not real prices).

Also done (2026-12-01): saved cart for signed-in customers (`/api/store/me/cart`, docs/api.md; nothing reserved).

Still to do in Phase 4: a real SMS gateway behind `MessageProvider`, real gateway / courier sandbox runs, courier
status webhooks, DGDA confirmation before `online_rx_enabled` is turned on, customer dues shown to linked accounts.

**Slim-down (done, docs/slim-report.md):** the project was made smaller without changing behaviour: regenerable build output removed, `laravel/tinker` in `require-dev`, Hidophin WOFF2 only, a tiered backup retention rule (`php artisan backup:prune`, a DRY RUN unless `--apply`; never run it without the owner's say), a pre-commit check against files over 1 MB (`tools/deploy/check-large-files.mjs`, `.githooks`), and a deployable package of about 207 MB (`tools/package/build-dist.ps1`, proved by `smoke-dist.ps1`). Open owner decisions (CJK fonts, history rewrite, backup compression, the demo's 1.3 GB copy) are listed in the report. Git history is never rewritten.

**Client demo on the owner's Windows PC (done, docs/demo-windows.md, docs/decisions.md "Client demo"):** a free, working demo with fake data only, published through a free Cloudflare quick tunnel and a password gate; NOT production. `DEMO_MODE=true` is a hard switch (fake or sandbox drivers, no outbound calls, fake phone numbers only, no prescription upload or catalogue import, real-data commands refuse, the app refuses to start on a database not called `*_demo`). `php artisan demo:seed` and `demo:reset` build and rebuild the invented pharmacy (167 medicines, orders in six statuses, a login per role); an Admin "Reset demo" button and a nightly reset exist in demo mode only. One public address, one local Caddy proxy on 127.0.0.1:8080: `/` storefront, `/admin` admin (Next.js base path), `/api` `/sanctum` `/health` Laravel through php-cgi. The kit is `deploy/demo/*.ps1` (setup, start, stop, update, reset, doctor); the demo builds from its OWN copy of the code in `deploy/demo/data/release` and its own database `pharmaflow_demo`, so the development folders, servers (3000, 3001, 8000) and database are never touched. Browser tests of the running demo: `npm run e2e:demo` in `/storefront`.

**Public Medicine directory (done, docs/api.md "Public Medicine directory", docs/decisions.md "Public Medicine directory"):** a read-only, information-only A to Z directory of the master catalogue on the storefront (`/directory`, letters, search, generic and medicine pages), SEPARATE from the shop, the POS and the inventory (no catalogue-only medicine ever becomes stock, a cart line, a POS item or an inventory record). Off by default; Admin settings under Storefront > Medicine directory (show, catalogue prices default OFF, verified default OFF = noindex and no sitemap, title / intro / disclaimer in English and Bangla, hero from the brand library, sections, an interim switch "show unverified catalogue as information only" with a screen of international schedule names that is NOT the Bangladesh list); every change is audited; a three-state banner with counts is on the controlled-list page. Controlled medicines (flag or list) are never returned, searchable, in a sitemap or reachable by URL; ordering and requests stay behind the existing catalogue review gate; medicine pages are never cached by the storefront. `/sitemap.xml` is now an index with chunked directory files.

**Medicine pictures (done, docs/api.md "Pictures", docs/decisions.md "Medicine pictures", docs/licences.md "Open-licence medicine pictures"):** every picture has provenance (source, author, licence, attribution, hash, private original) and a status; **only approved pictures are public**. Staff uploads for a chosen medicine are approved at once; the open-licence fetch (`images:fetch-open` / Admin button, official Wikimedia Commons API only, dry run first, nothing sent without a contact) and the Admin ZIP import (preview, pairing, undo) create **pending** pictures that an Admin or Pharmacist approves in Picture review. Allowlist: PD and CC0; CC BY / BY-SA only if the Admin switches them on (credit shown); never NC / ND / unknown. DailyMed is off unless an Admin records a legal clearance (it states no public-domain licence). Generic illustrations appear only on product pages, same dosage form, labelled. Photo coverage on the dashboard and as a preflight WARN. Never scrape.

**Image worker (done, docs/image-worker.md):** `tools/image-worker/` (Node 22.13+, runs on an Ubuntu server, never touches the PharmaFlow database) turns a spreadsheet with permission notes into a ZIP for the Admin import: exact-host allowlist (empty by default; search engines and Medex refused), SSRF protection, robots.txt, rate limits, resume; no search or crawl. `npm test` there (local fake server). Not yet run on a real Ubuntu server.

**Editable storefront (done, see docs/api.md and docs/decisions.md "Editable storefront"):** Admin and Manager edit a draft of the home sections (hero, announcement, trust strip, category tiles, medicine rows, request banner, delivery strip, text block, contact and hours, FAQ), the header and footer menus and pictures in the admin (Storefront menu); only an Admin changes the theme (contrast checked) and the search / sharing defaults. Draft, Preview, Publish (warnings for missing Bangla / alt text, Admin can confirm), Restore previous. The storefront reads the published `GET /api/store/config`; medicine rows apply the controlled / review-gate rule at publish and at render. Starter content is SAMPLE (`storefront:starter`, dashboard warning, preflight FAIL `storefront content`) until the owner publishes. Section markup uses `data-section` and stable `sf-` class names for the restyle.

**Storefront look (done, docs/decisions.md "Storefront restyle", docs/lighthouse-results.md):** the "Schön"-inspired look rebuilt in React + Tailwind (template is design reference only, git-ignored, never shipped); Montserrat + Hind Siliguri self-hosted; brand colour from the theme with AA contrast (default deep coral `#c8323c`); header with top bar and mobile drawer, tabbed medicine rows, filter sidebar; GSAP animation (lazy loaded, reduced-motion aware, calm pages untouched). Lighthouse accessibility 100, mobile performance 99-100. Sorting the medicine list is not built (needs an API change).

Bangla (decided): only Bangla a Bangla speaker reviewed is shown (`docs/bangla-review.csv`, `tools/bangla`, docs/decisions.md "Bangla wired into the screens"); machine drafts are for the reviewer only. API texts use `__()` + `api/lang/bn.json` and the saved language of the user / customer; medicine names, strengths and numbers are never translated; digits stay 0-9 unless the `bangla_digits` setting is on.

Deployment preparation (done, nothing deployed): docs/deploy.md (VPS guide), docs/go-live-checklist.md (owner), docs/licences.md, `pharmaflow:preflight` (PASS / FAIL per item), `GET /health`, `pharmaflow:heartbeat` (off unless HEARTBEAT_URL), `tools/deploy/scan-secrets.mjs`, `tools/perf/search-bench.mjs`. mPDF is GPL-2.0: never ship it inside a desktop app (docs/licences.md).

**Phase 5 — AI agents** (see section 6), plus SMS/WhatsApp refill reminders.

**Phase 6 — Hardening**
Done (build + tests): login / API rate limits, audit log with viewer, idle timeout, stock adjustments, `backup:run` (nightly, local folder),
multi-branch (branch-scoped stock, approved transfers), staff accounts / roles, Bangla admin for menus and POS, offline Option A (shop PC on
the local network, docs/setup.md 5c), deployment guide (docs/deploy.md).
Still to do: real monitoring / alerting on the VPS, Bangla for the other admin screens, encrypted off-site backup copies, a desktop / offline
app (NativePHP) only if the owner asks. Offline billing decision: Option A is the supported approach; browser offline mode with sync is NOT built.

---

## 6. AI agents

Each agent is a class in `api/app/Agents/` with: a system prompt, a list of
tools (Laravel methods it may call), and a schedule or trigger.
Agents **propose**; humans **approve**. Proposals go into `agent_tasks` and
show in an "Agent inbox" page in the admin.

| Agent | Trigger | Does | Needs approval |
|---|---|---|---|
| Reorder agent | Daily 8am | Checks stock vs reorder level and sales speed, drafts purchase orders per supplier | Yes — Manager |
| Expiry agent | Daily | Lists batches near expiry, suggests discount, return to supplier, or write-off | Yes — Manager |
| Prescription reader | On upload | Reads prescription image, extracts medicines/dose, matches to catalogue, flags unclear items | Yes — Pharmacist always verifies |
| Order assistant | New online order | Checks stock, picks batches, books courier draft | Yes — staff confirms |
| Customer chat agent | WhatsApp / Messenger message | Answers stock, price, order status; takes orders into "pending" | Never gives medical advice; hands to a pharmacist for any health question |
| Report agent | Weekly | Writes a plain summary of sales, margins, slow movers | No (read-only) |

Agent rules:
- Read-only tools by default. Write tools only create **proposals**.
- Never dispense, sell or approve prescription-only or controlled medicines on its own.
- Never give dosing or medical advice to customers.
- Log every agent call (prompt, tools used, result, cost) in `audit_logs`.
- API key and model name only in `.env`.

---

## 7. Rules for the coding agent

- Work one phase at a time. At the end of each task, list what changed and how to test it.
- Write Laravel feature tests for every API endpoint touching stock, money or prescriptions.
- Use migrations and seeders; include demo seed data (BD brands, BDT prices).
- Money as integers (paisa) or DECIMAL(12,2) — never float.
- All dates stored UTC; display in Asia/Dhaka.
- Validate every request; use Laravel policies for permissions.
- Secrets only in `.env`; commit `.env.example`, never `.env`.
- Use `docs/setup.md` for the supported Windows/XAMPP development workflow.
- Local work needs only Windows + XAMPP (docs/setup.md); production is a plain Linux VPS (docs/deploy.md).
- Keep `/docs/decisions.md` updated with any design choice you make.
- **Everything is in git**: `api/`, `admin/` and `docs/`. Commit after each finished task.
- Update the Phase checklist in section 5 when a task is done.
- Don't remove template features from admin pages without listing them in your summary.
- Ask before: deleting data, changing the stack, adding a paid service,
  or anything touching real payments.

---

## 8. Compliance notes (confirm with the owner before launch)

- Online sale of prescription-only medicines must follow DGDA (Bangladesh)
  rules — check current requirements before enabling online orders for them.
- Controlled medicines: in-store only unless the owner confirms otherwise.
- Keep prescription images private (not in public storage), access logged.
- Show the pharmacy's licence number in every storefront page footer.

---

## 9. Where the last session stopped (read this first)

**Finish-all autopilot is complete (docs/prompts/finish-all.md; commit ids in docs/progress.md):** shop basics, the editable storefront, the Schön restyle with GSAP, the regenerated Bangla review pack, docs/desktop-plan.md (plan only) and docs/remaining-work.md (every remaining preflight FAIL / WARN grouped by who must act). Read docs/remaining-work.md first; nothing else is queued.

**POS, catalogue, prices, descriptions, photos (done, docs/decisions.md "POS, catalogue and descriptions", docs/api.md):** stock entry (Receive Stock, Goods Received, positive adjustments) starts from a search over the whole catalogue with "add a new medicine" (duplicate check, audited); the catalogue price is the suggested price per tablet / strip / box with live margin, a price above the catalogue MRP needs a Manager / Admin and a reason (Admin setting `enforce_mrp_cap`, default ON), each batch stores its MRP and selling price; the POS shows stocked items when nothing is typed. Generic monographs (drug-reference texts) are drafts until a Pharmacist or Admin reviews them (any edit resets), can be drafted from public-domain openFDA labels (`monograph:import-openfda`, dry run first), and the storefront shows description sections ONLY for reviewed texts (otherwise catalogue facts and "Ask the pharmacist"); the catalogue review gate and controlled rules are unchanged. Photos: only taken by the shop or supplied with permission; optional photo step at receiving, "Photos missing" report, source note on bulk attach, `medicine:images-import`.

**Cleanup (2026-11-22, docs/cleanup-report.md):** unused files and generated output were removed under tag `cleanup-before` (recoverable from git); `Media/` and `Fonts/` are git-ignored and never to be committed; `docs/template-backup/` now lives only in git history. `npm run e2e` deletes its `.next-e2e` cache when it ends. **In progress:** Part 3 of docs/prompts/pos-catalogue-descriptions.md (monographs; a local, unpushed commit "WIP Part 3 monographs" holds the unfinished start), then Parts 4 and 5, then docs/prompts/storefront-assets-redesign.md. Parts 1 and 2 are done.

**Next step to do:** the owner reads the **Final report** (end of the last chat message and the Part F notes in `docs/decisions.md`: "Decisions for the
owner", bugs found by the tests, MySQL result, speed numbers), then works through the "Before going live" checklist in `docs/deploy.md`.
Parts A to F are finished: 490+ feature / unit tests pass on SQLite and MariaDB, `pint --test` passes, both Next.js apps build, and the
Playwright flows in `admin/e2e` and `storefront/e2e` pass (`npm run e2e` in each app; they use a throw-away database and fake drivers).
Open items are listed in `docs/testing-backlog.md` ("Status after Part F") and in the final report.

Working mode (from the plan): no new tests until Part F; `php -l` on changed PHP files, `npx tsc --noEmit` in `/admin` and `/storefront` at
the end of each Part; running the existing test suite as a regression check is allowed; commit after each step; add skipped tests to
`docs/testing-backlog.md`; list removed template features and "Decisions for the owner" in `docs/decisions.md`; never call real paid
services or send real messages (fake / sandbox drivers by default).

Done since the plan was added: VAT mode, POS discount, medicine import and bulk seeder, purchase orders, goods received, supplier returns,
supplier dues and payments, customer dues (baki khata), expenses, nine reports with Excel / PDF export, dashboard on real data, the six AI
agents with the Agent Inbox and chat webhooks, refill reminders, plus
OTP / separate store accounts, store search typo tolerance, "Mark refunded" and the real prescription queue.

Open decisions for the owner (details in docs/decisions.md): the accountant must confirm VAT on the delivery charge and "prices include VAT"; the official controlled list must be loaded
before go-live (it changes how brands of a listed generic are sold at the counter); DGDA confirmation before `online_rx_enabled`; which medicines to mark sold online after the catalogue
import; the district / division spellings (export from Settings > Locations); real zones and rates from the delivery price list; real SMS gateway and courier / payment sandbox runs.
The test medicine catalogue (Step 4) is for development only and must be wiped and replaced with a verified list before any client goes live.

Known risks: payment and courier drivers are unverified against live sandboxes (Nagad least certain); the MySQL trigger SQL now runs on MariaDB
10.4 (all tests pass) but not yet on the production MySQL 8; XAMPP's own MariaDB on this PC does not start (stray replication files in its data
folder, see docs/decisions.md); `openspout` and `dompdf` (free libraries) are used for report exports (after `composer install` run
`composer dump-autoload -o` if "OpenSpout class not found" appears).