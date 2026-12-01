# PharmaFlow — Design Decisions

## Phase 1

### 2026-11-17 — Admin UI: PharmaLy Next.js template
**Decision**: Use the PharmaLy Next.js template in `/admin`, as defined in
`AGENTS.md`.  
**Status (2026-11-18)**: Template added. Login, logout, route protection and the
medicines, brands, categories, units and suppliers pages use the real API. One API
client (`admin/src/lib/api.ts`), currency shown in BDT (৳).

### 2026-11-17 — Auth library: spatie/laravel-permission
**Decision**: Use spatie/laravel-permission for roles and permissions.  
**Reason**: Industry standard for Laravel RBAC; well-tested and maintained.  
**Roles**: Admin, Manager, Pharmacist, Cashier, Delivery.

### 2026-11-17 — Auth mechanism: Sanctum SPA sessions and API tokens
**Decision**: Use Sanctum cookie/session authentication for the stateful browser
admin and bearer tokens for non-stateful API clients.  
**Reason**: The admin is a browser SPA. Local development uses a Next.js
same-origin rewrite because `localhost` cannot share a cookie domain with
`.test` hosts.

### 2026-11-17 — Money format: DECIMAL(12,2)
**Decision**: Store all money as DECIMAL(12,2) in BDT.  
**Reason**: AGENTS.md says "never float". Avoids floating-point rounding errors.

### 2026-11-17 — Timestamps
**Decision**: All timestamps stored UTC in DB; displayed in Asia/Dhaka in the UI.  
**How**: JS Intl.DateTimeFormat with Asia/Dhaka for display.

### 2026-11-17 — Stock principle: FEFO
**Decision**: Always sell from the batch with the earliest expiry date first.  
**Enforcement**: BatchSelector service class (Phase 2).

### 2026-11-17 — Prescription images storage
**Decision**: Stored in storage/app/private/prescriptions/ (not public), with
access logged.

### 2026-11-17 — Categories: self-referential
**Decision**: categories table has nullable parent_id FK to itself, allowing sub-categories.

### 2026-11-17 — API versioning
**Decision**: All routes under /api/ prefix. No versioning in Phase 1.

### 2026-11-18 — Local development: Windows and XAMPP (replaces Laragon)
**Decision**: Develop on the owner's Windows PC with XAMPP (PHP 8.3+, MySQL/MariaDB).
The API runs with `php artisan serve` on `http://127.0.0.1:8000`; the admin with
`npm run dev` on `http://localhost:3000` and proxies `/api` and `/sanctum` to the API.
No Redis locally: queue and cache use the database driver. See `docs/setup.md`.  
**Reason**: The owner already uses XAMPP; no virtual hosts or Redis needed.

### 2026-11-17 — Local Sanctum SPA authentication
**Decision**: Enable Sanctum's stateful API middleware and use session-cookie
authentication for the browser admin. Set stateful domains for the local
origins and allow credentialed CORS from the admin and storefront origins.
Because `localhost` and `.test` cannot share a cookie domain, the admin uses a
same-origin Next.js rewrite/proxy to the API; keep `SESSION_DOMAIN` unset
(`null`) so cookies are scoped to the browser-facing host.

### 2026-11-17 — Package migration compatibility
**Decision**: Keep Sanctum and Spatie permission migrations checked into the
application, but match the migration stubs shipped with the locked package
versions. Sanctum 4.4.0 defines token names as text and indexes `expires_at`;
Spatie Permission 6.25.0 uses configured table/column names and composite pivot
keys.

## Phase 2

### 2026-11-18 - POS selling units: tablet, strip, box
**Decision**: Stock (`batches.qty_available`), movements and `sale_items.base_qty` are all
in the smallest unit (one tablet / capsule / bottle). Each medicine has `units_per_strip`
and `strips_per_box` (default 1). `selling_price` and `mrp` are per smallest unit; a strip
or box price is unit price x pack size. The POS offers Unit / Strip / Box depending on the
pack sizes (strip needs `units_per_strip` > 1; box needs a box of more than one unit that
differs from a strip).  
**Reason**: One number per batch keeps FEFO and stock movements simple; selling a loose
tablet and a full box then draw from the same stock. Per-pack price overrides can be added
later if the owner needs prices that are not exactly proportional.  
**Sales rows**: FEFO can take one cart line from several batches, so `sale_items` has one
row per batch, grouped by `line_no`, with `sale_unit`, `unit_size` and `base_qty`.

### 2026-11-18 - Alternatives (similar products)
**Decision**: Alternatives are a separate, on-demand call (`/pos/medicines/{id}/alternatives`)
so search stays fast. Levels follow AGENTS.md: 1 same generic + strength + form, 2 same
generic with a different strength/form (warning), 3 same drug class (information only, no
add button). Only unexpired in-stock products are listed. Controlled medicines are never
suggested and have no alternatives; prescription items show a "pharmacist must confirm"
note. Matching uses `generic_id`; saving a medicine with a `generic_name` links or creates
the `generics` row automatically.  
**Known gap**: new generics have no drug class until one is set, so level 3 only appears
for generics that have a `drug_class_id` (demo data has some). There is no admin screen for
generics / drug classes yet.

### 2026-11-18 - Expiry and search rules
**Decision**: `expiry_date` is the last valid day: a batch is sellable through that day and
never after. Search is plain `LIKE` matching on name, generic, strength and barcode plus a
small edit-distance fallback for typos, so it works on SQLite (local) and MySQL. Move to
MySQL FULLTEXT only if the 50,000-medicine target of 300 ms is missed (not yet measured).

### 2026-11-18 - Sale safety
**Decision**: A sale is a single DB transaction (stock rows locked, so two cashiers cannot
sell the same tablets). Money is calculated in paisa integers (`App\Support\Money`) and
stored as DECIMAL(12,2). Prescription-only and controlled items need a pharmacist role and
an explicit `pharmacist_confirmed` flag; the full prescription record comes with the
prescriptions module.  
**Not yet built**: see the "Still to do in Phase 2" list in AGENTS.md section 5.
`stock_movements.branch_id` will be added with branches.

### 2026-11-18 - POS page rewrite
**Decision**: The template POS page was rewritten against the API. The original is kept
in git history and in `docs/template-backup/pos-page.original.tsx.txt`. Removed for
now (no backend yet): camera scanner, customer picker, hold/recall. USB barcode
scanners work (they type into the search box). Bring these back as their backends
are built.

### 2026-11-18 - Payment reference and split payment
**Decision**: A sale has one or more `payments` rows, each with `method`, `amount` and a
nullable `reference` (bKash / Nagad transaction ID, card approval code). The reference is
required for card, bKash and Nagad and optional for cash. Only cash may be overpaid, so the
non-cash total can never exceed the bill; the payments together must cover it.
**Reason**: Mobile-money and card payments must be traceable to a transaction at the end of
the day, and a customer often pays part in cash and part by bKash. Change can only come out
of the till, never out of an overpaid bKash/card payment.
**Recording**: payment rows store what the sale received (cash tendered minus change), so
`SUM(payments.amount) = sales.total` and the cash-register totals by method are right.
`sales.amount_paid` keeps the total tendered and `change_given` the change.
**Reuse**: a card / bKash / Nagad reference can be used once per method (trimmed, case-insensitive). It is checked in the sale transaction and enforced by a unique index on `(method, reference_key)`; `reference_key` is NULL for cash, so cash receipt numbers may repeat. A rejected sale does not use up its reference.

### 2026-11-18 - Receive Stock screen: quantity in boxes, strips or tablets
**Decision**: Inventory -> Receive Stock (`/inventory/receive-stock`) lets the user enter the
quantity as boxes, strips or tablets, using the medicine's pack sizes, and converts it to the
smallest unit in the browser before calling `POST /batches` (the API only ever accepts the
smallest unit). The purchase price is entered per smallest unit (the same unit as
`selling_price`); the screen shows the equivalent per strip / box as a check. After saving it
looks the medicine up through the POS search and shows what a cashier will now see.
**Reason**: Stock arrives in boxes but is stored per tablet; converting on screen avoids
arithmetic mistakes, and one price unit avoids rounding errors in DECIMAL(12,2).
**Roles**: Admin, Manager and Pharmacist (same as `POST /batches`).

## Phase 2, part 2

### 2026-11-19 - The shop's "today" is Asia/Dhaka
**Decision**: Expiry checks, expiry windows, `days_to_expiry` and the "expiry must be in the
future" rule use `Batch::today()`, the date in `SHOP_TIMEZONE` (default `Asia/Dhaka`), not UTC.
Timestamps are still stored in UTC.
**Reason**: Expiry dates are calendar dates. With UTC, a batch that expired at Dhaka midnight
would still have been sellable until 6 am. Covered by a test that sets the clock to
02:00 Dhaka / 20:00 UTC.

### 2026-11-19 - Stock pages
**Decision**: Stock levels, batches and expiry come straight from `batches` (no stored stock
flag). Expiry windows are cumulative and only count batches that still hold stock. The
"Mark Disposed" button of the template became a real **write-off** (Admin / Manager, expired
batches only), recorded as an `expiry_write_off` stock movement. "Mark Discounted" was dropped:
there is no discount feature behind it. Near-expiry disposal and adjustments come with the
stock adjustment screen.

### 2026-11-19 - Customers and doctors
**Decision**: `customers` (name, unique phone, address) and `doctors` (name, unique BMDC
registration no, phone, speciality). A sale has an optional `customer_id`. Phone numbers are
normalised before saving so `+8801712345678` and `017-1234 5678` are the same customer.
A customer with sales cannot be deleted, so the sale history never loses its customer.
**POS**: the customer picker searches by phone or name and can add a new customer without
leaving the sale. A cashier may add customers; only a pharmacist, manager or admin may add
doctors (they are needed for controlled medicines, see the controlled-drug register).

### 2026-11-19 - Controlled drug register
**Decision**: `controlled_drug_register` gets one row per batch a controlled medicine was
sold from, written inside the sale transaction. It stores copies of the doctor's name and
registration number, so the entry stays true if the doctor is edited later. A controlled sale
needs the patient name and phone, a doctor and the pharmacist tick (and a pharmacy role).
**Append-only, in three layers**: (1) the Eloquent model throws on update / delete, (2) a custom
query builder blocks mass `update`, `delete`, `increment`, `upsert`, (3) database triggers
(SQLite and MySQL / MariaDB) reject raw `UPDATE` and `DELETE`. Foreign keys are `restrict`, so a
sale, batch, doctor or user that is in the register cannot be deleted.
**Consequences**: `pos:demo --fresh` stops, without deleting anything, if the register refers
to demo sales or batches. The register is not changed by sales returns; the return is a
separate record (the legal entry of what was dispensed stays as it was).
**Not verified here**: the MySQL trigger statements follow the documented
`SIGNAL SQLSTATE '45000'` form but were only run on SQLite in this environment. Check `php
artisan migrate` on the production MySQL (creating triggers can need extra privileges when the
binary log is on).

### 2026-11-19 - Sales returns
**Decision**: Only a Manager or Admin takes a return. A return is limited to what was sold
(tracked per sale row in `sale_items.returned_qty`) and is atomic. Stock returns to the
**same batch** with a `return` movement; a sale line that spans batches is refilled batch by
batch, last batch sold first. Refunds are split across the original payments in proportion to
what each paid, so a bKash payment is refunded to bKash and cash to cash, and the last return
refunds the exact remainder (no rounding loss). The refund includes tax and the line's share of
any discount.
**Why proportional**: it is predictable, needs no extra input at the counter, and keeps
mobile-money and card refunds traceable to their original transaction.
**Template features dropped**: the template's "Delete Sale" and "Edit" actions. A sale is a
financial and stock record and is never edited or deleted; a mistake is corrected with a return.

### 2026-11-19 - Cash register shifts
**Decision**: `cash_shifts` with opening cash, and at closing the expected figures, the
counted cash and the difference. One open shift per user, enforced by a unique `open_user_id`
column that is NULL once the shift is closed. Every sale links to the seller's open shift and
**POS sales are blocked without one**; the shift row is locked while a sale is saved or the shift
is closed, so a sale lands either in the shift or is refused.
**Expected cash** = opening cash + cash received by sales (cash handed over minus change, which is
what the payment rows hold) - cash refunds paid from that shift. Card, bKash and Nagad nets are
saved for matching against statements. `difference` = counted - expected.
**Refunds**: a cash refund comes out of the refunding user's own open shift (or the original
sale's shift if that is still open); otherwise it is refused, because cash cannot leave a drawer
that is not being counted. Non-cash refunds need no shift.
**Template features dropped**: the cash-register page's petty-cash deposit / withdrawal entries and
export. There is no cash in/out feature behind them yet; add it with expenses (Phase 3).
**`pos:demo --fresh`** now also removes the returns of demo sales and write-offs of demo batches;
it still stops if a sale or return that is not demo data refers to demo stock.

### 2026-11-19 - Settings table, BIN and VAT on the receipt
**Decision**: Shop details live in a key / value `settings` table, read by every seller and changed
by Admin / Manager (Settings > Business). `sale_items` now stores the `tax_rate` in force at
the time of sale; the receipt shows VAT per line and a VAT total per rate, plus the BIN, so the
fields an NBR tax invoice needs are all present: seller name, address and BIN, invoice number,
date and time, item, quantity, unit price, VAT and total. The title reads "TAX INVOICE".
**`vat_rate` setting** = the standard rate, used as the default for new medicines. Each medicine
keeps its own `tax_rate`.
**Receipt**: printed from the browser as HTML. 58 mm or 80 mm (`@page` size and fonts) and English or
Bangla labels are chosen at print time and remembered per browser. Numerals stay 0-9. The print window is
opened inside the click, then filled, so pop-up blockers allow it.
**Open questions for the owner / accountant**: (1) In Bangladesh a medicine's MRP normally already
includes VAT. PharmaFlow currently ADDS the medicine's `tax_rate` on top of `selling_price`. If prices
are VAT-inclusive the calculation (and the receipt's "excl. VAT" subtotal) must change. (2) Confirm the
exact layout NBR requires (Mushak-6.3) before relying on the receipt as a tax invoice.
**Template features dropped** from the Business Settings page: Business Type, Operating Hours,
Default Reorder Level and Max Discount Allowed. None is used anywhere yet.

### 2026-11-18 - Online store is a Next.js app
**Decision**: The online store is a Next.js (App Router, TypeScript, Tailwind) app in `/storefront`,
same versions as `/admin`. It talks only to the Laravel `/api/store/*` API and shares no code with the
admin (only the API-client pattern is copied). There is no product / stock sync to keep in step: Laravel is
read live. Customers use a separate Sanctum `customers` guard so they can never reach admin routes.
**Online visibility**: only `is_online` medicines with sellable stock are listed; controlled medicines
are never sold online; Rx online sales stay off until the setting `online_rx_enabled` is turned on
after the owner confirms DGDA rules. The licence number comes from settings and is shown in the footer.
**Providers**: `PaymentProvider` (cash on delivery working; bKash, Nagad, SSLCommerz sandbox only),
`CourierProvider` (`manual` default; Pathao, Steadfast, RedX sandbox only), `MessageProvider` (fake
driver by default, used for OTP later).

### 2026-11-20 - Online store: how it was built
**Auth**: customers get Sanctum **bearer tokens** on a `customer` guard (provider `customers`, the
`customers` table with a nullable password). The storefront keeps the token in `localStorage`; XSS on
the storefront could read it, so the storefront must never render untrusted HTML. Staff routes also
check `actor:staff` and customer routes `actor:customer`, so neither kind of login works on the
other's routes. A shop customer (no password) can claim their record by registering with the phone
number; their in-store data is not shown in the store. Until OTP exists, anybody who knows such a
phone number could claim that record (only name and phone are reachable).
**Update 2026-11-21 (account linking)**: the claim-by-phone behaviour described above was wrong
(anyone knowing a shop customer's number could attach a new login to that record) and has been
replaced. Online logins are now `store_accounts`: unverified at sign-up, separate from `customers`, and
linked to the shop customer with the same phone only after a one-time code proves the number
(`phone_verifications`, `OtpService`). On `orders` and `prescriptions` the `customer` relation is the
store account; `customer_id` is the linked shop customer (nullable). Unverified accounts can browse, but
cannot place orders. Dues will be shown to a linked account once customer dues exist (Phase 3).
**Orders are separate from POS sales** (`orders`, `order_items`, `order_item_allocations`,
`deliveries`): they have no shift or cash drawer. Phase 3 reports must read both. Stock is taken when
staff confirm (movement type `sale`, reference the order), not when the customer orders, so unpaid
or unverified orders never lock stock.
**Prices**: the server prices every order from the medicine record; VAT is added on top of
`selling_price`, like the POS. The open question about VAT-inclusive prices (see the 2026-11-19
settings decision) applies to the store too.
**Prescriptions**: stored on the private `local` disk under random names; the model hides the path;
staff reads are logged. Verifying is for Admin and Pharmacist only. A rejected prescription leaves
the order on hold so the customer can upload another; staff cancel it if nothing usable arrives.
**Online payments**: an order paid online must be paid before staff can confirm it; the gateway is
always asked to confirm (callbacks are never trusted); a paid order that is cancelled becomes
`refund_due` and is refunded by hand. Nothing here touches a live payment account.
**Unverified drivers**: SSLCommerz, bKash, Nagad, Pathao, Steadfast and RedX drivers have only been
tested against faked responses. Nagad especially.
**Search in the store** is plain text matching (name, generic, strength, brand); it does not tolerate
typos like the POS search does.
**API behaviour change**: guests on `/api/*` get a JSON 401 instead of a failed redirect to a login
page that does not exist (this was a 500 for requests without an `Accept: application/json` header).
**Template features dropped** from admin pages: the mock Prescriptions list (`/prescriptions/all`)
was replaced with the real prescription queue (original in `docs/template-backup`). The mock
"Prescription Details" and "Prescription History" pages are still the template's demo data.
**Template features dropped (2026-11-21)**: the mock "Prescription Details" and "Prescription History" pages
were removed from the menu and deleted (originals in `docs/template-backup`). The Prescription Queue page
covers both: its status filter "All" is the history, and opening a row is the detail view. The sitemap entries went too.

### 2026-11-22 - POS bill discount
**Decision**: a bill discount is given as an amount or a percentage and applies to what the customer pays (VAT included, in
either VAT mode). It is spread over the sale_items rows (largest remainder, exact to the paisa) and the VAT of each row is
worked out again from its discounted amount, so `sales.subtotal` is now the net amount AFTER discount and
`subtotal + tax_total = total`. Older sales keep their stored values (their returns still refund proportionally).
`max_discount_percent` (default 10) caps cashiers and pharmacists; a Manager or Admin may exceed it and the sale records who
(`discount_override_by`). `default_reorder_level` (default 10) is prefilled for new medicines.

### 2026-11-22 - Medicine import
**Decision**: `medicine:import {file.csv} {--map=} {--dry-run}` reads the CSV as a stream in chunks of 500 (one transaction per chunk).
"Manufacturer" in the file is the `brands` row (the company); the medicine's own name is the brand name of the product. Matching uses
a new `medicines.import_key` (hash of normalised name + strength + dosage form + manufacturer), so only medicines created by an import
are matched; a hand-made medicine with the same details is not touched and would be duplicated by the first import. Imported medicines
are not shown online until the owner turns `is_online` on. `medicines.dgda_reg_no` was added (the data model lists it).
**Decisions for the owner**: which catalogue file to import (check its licence first); whether imported prices are MRP per tablet.

### 2026-11-23 - Part B started: purchasing
**Libraries added** (free, no service behind them): `openspout/openspout` (Excel files) and `dompdf/dompdf` (PDF) for the report exports.
**Purchase orders** store the supplier's price per ordered pack and the derived cost per smallest unit with four decimals (a box of
30 at 100.00 is 3.3333 per tablet), so `batches.purchase_price` was widened to four decimals. Cost of goods in the profit report will use that.
**Template features dropped**: the mock Purchase Orders page (payment-status column, duplicate / print / export actions, mock data) was replaced
by the real one; the original is in `docs/template-backup/purchases-orders.original.tsx.txt`. A purchase order has no payment status: what is owed
to a supplier is worked out from goods received, returns and payments (supplier dues).
**Template features dropped (goods received / all purchases)**: the mock Goods Received and All Purchases pages (payment-status columns, invoice upload,
export, mock data) were replaced by real ones; originals are in `docs/template-backup`. "All Purchases" is the list of goods receipts.
**Decisions for the owner**: receiving more than the ordered quantity on a purchase order is refused (extra stock is received without an order);
a delivery must carry an expiry date in the future.
**Template features dropped (purchase returns)**: the mock Purchase Returns page (return status workflow, refund-method columns, mock data) was replaced; the original is in `docs/template-backup/purchases-returns.original.tsx.txt`. A supplier return takes effect at once (stock out, credit recorded).
**Decisions for the owner (supplier dues)**: supplier payments and (later) expenses paid in cash are NOT taken out of the cash register shift's expected cash,
because the shift only counts sales and customer cash. If cash for suppliers or expenses comes out of the drawer, the shift difference will show it; say
if you want them linked to the open shift. Overpaying a supplier is refused rather than kept as a credit balance.
**Menu change**: "Supplier Dues" was added under Purchases.

### 2026-11-24 - Customer dues (baki khata)
**Decision**: credit is a ledger (`customer_dues`, append-only) next to a `due` payment method on the sale. The sale keeps summing to its total through its
payment rows; the ledger holds what is still owed. Part payments of cash go into the receiving user's open shift so the drawer count stays right.
**Decisions for the owner**: there is **no credit limit** per customer; a due can only be sold to a customer chosen at the POS (not to "walk-in");
a return after part payment can leave a negative balance (shown as credit in the customer's favour); expenses and supplier payments in cash are not taken from the shift (see supplier dues).
**Menu change**: "Customer Dues" was added under Customers.

**Template features dropped (Expenses page)**: the mock Expenses page (recurring expenses, receipt attachments, approval status, export, mock charts) was replaced by the real list with categories; the original is in `docs/template-backup/finance-expenses.original.tsx.txt`. Expenses are plain entries (date, category, amount, method, note) that Admin and Manager can edit or delete; the audit log (Part E) will record changes.

### 2026-11-24 - Reports
**Decision**: one `ReportService` produces every report as plain data; JSON, Excel (openspout) and PDF (dompdf) are views of the same data. Money is summed
in paisa; revenue and VAT read the amounts stored on each sale and order item, never recompute from today's settings.
**Decisions for the owner**:
- **Profit and loss and online refunds.** The plan says "minus online refunds". An online order is counted as revenue only when delivered, and only
  cancelled orders are ever refunded, so subtracting the refund would count the loss twice. The refund is therefore shown as an information line and not
  subtracted. Say if you want cash-basis treatment instead.
- Online orders are counted on the delivery date; counter returns reduce revenue and cost on the day the return is made.
- The VAT report shows output VAT only (input VAT on purchases is not recorded) and is a working report, not the NBR return layout.
- PDF files label amounts "BDT" because the PDF font has no taka sign.
**Template features dropped**: the mock report pages (charts, scheduled / emailed reports, mock data) for Sales, Purchases, Inventory, Expiry, Profit & Loss,
Tax and Customers were replaced by the real ones; originals are in `docs/template-backup/reports-*.original.tsx.txt`. Menu: "Customer Reports" became
"Customer Dues Report"; "Supplier Dues Report" and "Controlled Drug Report" were added.
**Template features dropped (dashboard)**: the dashboard's demo cards and charts (total purchases, revenue, pending POs mock, sales-and-purchases area chart with Daily/Weekly/Monthly/Yearly switch, category chart) were replaced by real figures; the original components are in `docs/template-backup/` (`dashboard-page`, `dashboard-RecentSalesTable`, `dashboard-TopSellingMedicines`, `charts-*`). The category chart and the period switch are not rebuilt.

### 2026-11-25 - Part D: AI agents
**Decision**: agents are classes behind one rule, "propose, never act": they read data and write `agent_tasks`; the action lives in `execute()` and runs only
after a person approves in the Agent Inbox. The model sits behind `LlmClient`: a fake model by default (no network, no key), a live AI-provider driver only with keys in `.env`.
The audit log keeps the prompt, tools used, result, tokens and cost of every call. **Decisions for the owner**: audit rows store the first 2,000 characters of
each prompt and answer, which for the chat agent can contain customers' messages (phone numbers, medicine names); decide a retention period before launch.
Real model prices must be set in `.env` for the cost column to mean anything. A real AI-provider call costs money: switch `AGENTS_DRIVER` on only on purpose.

### 2026-11-25 - The six agents
**Decisions for the owner**:
- **Prescription images and the AI provider.** The prescription reader is **off** (setting `rx_image_to_ai_enabled`, Admin only, audited). Turning it on (with `AGENTS_DRIVER=live`) sends patients' prescription images to a third party. Decide if that is acceptable under your privacy duties and the DGDA rules before enabling it. With it off, the pharmacist reads every prescription as before.
- **Customer chat cost and risk.** Every chat message with the live driver costs money and can be wrong; the code blocks health advice and dosing text, never offers prescription / controlled medicines and never creates an order without staff approval, but test the real model with your own questions before connecting WhatsApp.
- **Chat orders** are pickup / pay-on-collection only, for a verified online account with the same WhatsApp number; anything else is handled by staff.
- **Reorder suggestions** assume 21 days of cover and the last supplier and price; the manager sends the draft PO.
- **Expiry returns** are suggested for batches that have 15 to 90 days left; check your suppliers' real return windows.
- WhatsApp and Messenger drivers were written from the public documentation and never run live.

### 2026-11-27 - Branches
**Decision**: a request-scoped `BranchContext` plus a global scope on `batches` (stock) keep each branch's stock apart without changing every query; history relations to a batch ignore the scope. Raw
reporting queries are deliberately company-wide. **Decisions for the owner**: (1) reports, the dashboard, supplier dues, customer dues and purchase orders are for the whole company, not per branch
(no branch filter yet); (2) the online store sells the stock of ONE branch (chosen under Settings > Branches); (3) the reorder agent looks at all branches' stock together; (4) a transfer must be approved by the
sending branch's Manager or an Admin, never by the person who asked (an Admin can approve their own); (5) a cashier's cash shift belongs to their branch. `pos:demo` still seeds the main branch.
**Template features dropped**: the mock Stock Transfers page (status workflow with "in transit", shipping details, mock data) was replaced; the original is in `docs/template-backup/inventory-transfers.original.tsx.txt`.
Menu: "Branches" added under Settings. Two lint errors in `AppSidebar.tsx` (from the template) are still there.

### 2026-11-28 - Staff management
**Decision**: roles stay fixed and policy-driven; the Roles and Permissions pages show them (Permissions as a read-only matrix from `config/capabilities.php`, which must be kept in step with the policies). A user-editable permission
set would not change what the policies allow, so it was not built. Accounts are switched off, never deleted. A new or reset account has a temporary password and must change it at the first login.
**Decisions for the owner**: the seeded admin (`admin@pharmaflow.test` / `password123`) must be replaced before going live (see docs/deploy.md checklist); password rule is 10+ characters with letters and numbers; there is no email-based
"forgot my password" for staff (an Admin resets it).
**Template features dropped**: the mock Staff Members, Roles and Permissions pages (invite by email, per-permission toggles, custom roles, activity logs, avatars, mock data) and the mock Profile page (photo upload, notification settings,
phone / department) were replaced; originals are in `docs/template-backup/` (`staff-*`, `profile-page`).

### 2026-11-29 - Security hardening
**Decision**: login is limited per address and per account name; the audit log (append-only) records money, stock, price, staff and agent actions; idle sessions are signed out by a setting. A real **stock adjustment** action was added because the
audit trail needs one and the template's page was a mock. **Decisions for the owner**: the audit log keeps rows forever (no purge job); agent prompts in it can contain customers' messages (see the agents decision); the idle timeout
default is 120 minutes (the POS counter may want a shorter one); two-factor login is not built. **Template features dropped**: the mock Stock Adjustments page (approval workflow, attachments, export, mock data) was replaced; the
original is in `docs/template-backup/inventory-adjustments.original.tsx.txt`. Menu: "Audit Log" added under Settings.

### 2026-11-29 - Backups
**Decision**: `backup:run` makes one zip (SQL dump + private files) in a configurable folder and prunes to the newest N; it is scheduled nightly. It never uploads anywhere, so no paid service or credentials are involved. **Decision for the owner**: copy the backup folder off the machine (second drive or a cloud-synced folder) - a backup on the same disk does not survive a disk failure; consider encrypting it because it contains prescription images and customer data.

### 2026-11-29 - Bangla in the admin
**Decision**: a small `LangProvider` (`admin/src/lib/i18n.tsx`) with an English / বাংলা button in the header, remembered per browser. English text is the key and a missing translation stays English, so no screen breaks. Translated: sidebar and mobile menus, breadcrumbs, Point of Sale (search, cart, discount, payment, similar products, shift prompts). The receipt already has its own English / Bangla option. **Decisions for the owner**: other admin pages (reports, settings, stock screens) are still English only; Bangla wording was written by the assistant and should be read by a Bangla speaker before launch; Bangla text uses the computer's Bangla font (no Bangla web font is loaded, so a PC without one may show boxes).

### Part F findings (bugs found by the new tests and fixed)
- **Dates "not in the future" used the server's UTC day.** `before_or_equal:today` on goods received, supplier payments, expenses and the prescription issue date compared against UTC, so between 00:00 and 06:00 in Dhaka today's date was refused ("must be before or equal to today"). They now compare against the shop's date (`Batch::today()`, Asia/Dhaka). Found by `PurchasingTest`.
- **Stock Adjustments list crashed (HTTP 500).** `StockMovement` had no `user()` relation although the adjustments list loads it. Added. Found by `StaffSecurityTest`.
- **Deleting an expense crashed (HTTP 500)**: `ExpenseController::destroy` used `$request` without receiving it. Fixed. Found by `ReportsDashboardExpensesTest`.
- **Excel export class missing on this PC**: the `openspout` files were in `vendor/` but not in Composer's autoloader, so `format=xlsx` failed with "Class OpenSpout\Writer\XLSX\Writer not found". `composer dump-autoload -o` fixed it. After a `composer install` on any machine the export works; if it ever fails with that message, run `composer dump-autoload -o` in `/api`.

### Part F: MySQL / MariaDB check (done on a scratch MariaDB 10.4 on port 3307, database `pharmaflow_test`)
- **XAMPP's own MariaDB does not start on this PC**: its data folder (`C:\xampp\mysql\data`) contains stray files such as `master-innodb@003a...` and `...relay-bin-...` left by an old crash, and it aborts with "Failed to initialize multi master structures". Nothing was deleted. To repair it, stop MySQL, move those `master-*` / `*relay-bin*` files out of the data folder (or reinstall XAMPP's MySQL data), then start it. A scratch instance (own empty data folder, port 3307) was used for the tests instead.
- **Result: all 486 tests pass on MariaDB 10.4**, including the append-only database triggers of the controlled drug register (raw `UPDATE` / `DELETE` are refused by the database) and the app-level protection. Binary logging was off. If a server has `log_bin` on, creating triggers needs `log_bin_trust_function_creators=1` (or the SUPER privilege for the migration user), see docs/deploy.md.
- **Bug found and fixed (MySQL / MariaDB only): `timestamp` columns that are NOT NULL and have no default silently get `ON UPDATE CURRENT_TIMESTAMP`** (MariaDB, and MySQL with `explicit_defaults_for_timestamp=OFF`). Closing a cash shift rewrote its `opened_at`, and a wrong OTP try would have pushed `phone_verifications.expires_at` forward (so a code would never expire while someone keeps guessing). `cash_shifts.opened_at`, `phone_verifications.expires_at`, `controlled_drug_register.dispensed_at`, `order_refunds.refunded_at` and `supplier_returns.returned_at` are now `dateTime` columns in their migrations. **If a MySQL / MariaDB database was already created with the old migrations, run once:** `ALTER TABLE cash_shifts MODIFY opened_at DATETIME NOT NULL; ALTER TABLE phone_verifications MODIFY expires_at DATETIME NOT NULL; ALTER TABLE order_refunds MODIFY refunded_at DATETIME NOT NULL; ALTER TABLE supplier_returns MODIFY returned_at DATETIME NOT NULL;` (the register table is append-only; its trigger blocks updates anyway, so alter it only on a fresh install). The sqlite dev database is not affected.
- `medicine:seed-bulk` now uses its own small random generator, so the same seed gives the same medicines even when other code calls `mt_rand` in between (the old version produced different names in a full test run).

### Part F: search speed with 50,000 medicines
Measured in-process (no network) with `medicine:seed-bulk 50000` (about 10% in stock, 30% online): 20 queries each (full names, half names, a typo, the first word), after one warm-up request.

| Database | POS search p95 | Store search p95 | Slowest single query |
|---|---|---|---|
| MariaDB 10.4 (scratch, default settings) | 72 ms | 23 ms | 75 ms |
| SQLite file | 31 ms | 21 ms | 32 ms |

The target is under 300 ms, so **no FULLTEXT index or search engine is needed** at this size. Re-measure on the real VPS with real data (more batches, more concurrent users) before launch. The script is `speed.php` in the session scratch folder; to repeat: seed, then time `GET /api/pos/search?q=` and `GET /api/store/products?search=`.
- **`php artisan db:seed` made batches that no screen could see.** `DatabaseSeeder` used `WithoutModelEvents`, which switches off the hook that gives a new batch / stock movement its branch, so demo stock had `branch_id = NULL` and the branch scope hid it (POS showed "Out of stock" for everything). The trait is removed. Found by the first Playwright run. If you seeded a real database that way, fix with: `UPDATE batches SET branch_id = (SELECT id FROM branches WHERE is_main = 1) WHERE branch_id IS NULL; UPDATE stock_movements SET branch_id = (SELECT id FROM branches WHERE is_main = 1) WHERE branch_id IS NULL;`
- **Storefront cart: the quantity box filled the whole row and the product name disappeared.** `.field { width: 100% }` (and `.btn`, `.card`) were written outside Tailwind's CSS layers, so they beat utility classes such as `w-16` on the same element. They now live in `@layer components`, where utilities win. Found by the storefront Playwright run (the product name was "hidden").
- **Test-environment lesson (not an app bug):** the API treats `SANCTUM_STATEFUL_DOMAINS` as cookie-login sites that need CSRF. Only the admin domain belongs there; adding the storefront makes sign-up fail with "CSRF token mismatch". `docs/deploy.md` already lists only `admin.example.com`.

### Settings are Admin-only and fully audited
**Decision**: only an Admin can change Settings > Business and the branch settings (a Manager could before; Managers and everyone who sells can still read the shop details they need). Each change writes one audit row with the acting user and, per setting, the old and the new value, in the same database transaction as the change, so a change without its audit entry cannot happen. The Audit Log page shows `setting: old -> new`. The default reorder level was then split out (`PUT /settings/stock-defaults`) so an Admin or a Manager can change it, with the same audit entry; the discount cap stays Admin-only.

### Owner switches: what exists and what does not (checked after the settings split)
- **Exist, Admin-only and audited with who / old / new:** `max_discount_percent`, `online_rx_enabled`, `rx_image_to_ai_enabled` (new: it replaces the server flag `AGENT_RX_READER`, so the prescription-image-to-AI decision is now made in Settings, not in `.env`), the VAT, BIN, receipt and delivery settings, `session_timeout_minutes`, and the branch settings. `default_reorder_level` is Admin or Manager, also audited.
- **Do not exist in the code:** `cash_paid_affects_shift`, a customer credit limit and `audit_retention_days`. They were only recorded here as open questions (cash paid to suppliers / for expenses is not taken from the shift; there is no credit limit; the audit log is kept forever), so there is nothing to protect or audit yet. Building them needs decisions that are the owner's: whether cash supplier payments and expenses reduce the drawer's expected cash, what the credit limit is and who may override it, and how long audit rows are kept (the audit log is append-only, so a retention job would be the first thing allowed to delete from it).

### Owner controls built: cash and the shift, credit limits, audit privacy, first-login password
**Decisions** (each control is Admin-only to change, audit-logged with who / old / new, and off or unchanged until switched on):
- **`cash_paid_affects_shift`.** Cash supplier payments and expenses are linked to the payer's open shift when they are made, only while the setting is on, so
  past shifts never change and the closed summary stays fixed. A cash payment with no open shift is allowed and counted nowhere. Editing an expense later keeps its
  link (a method changed away from cash stops counting; a deleted one disappears from the sum).
- **Credit limit.** The spec said `customers.credit_limit` defaults to 0 ("no credit") and the shop default `default_credit_limit` fills in when a customer has none.
  Applied literally that would stop every sale on account today, which contradicts "do not change existing behaviour unless a setting is on", so there is a master
  switch `credit_limit_enabled` (default off). When on: limit = the customer's own (if above 0) else the shop default; a limit of 0 means no credit. The check
  runs inside the sale's transaction with the customer row locked (two sales at once cannot both slip under the limit). Only the part on account counts.
  Cashiers and Pharmacists can never override (403 if they try); a Manager or Admin must type a reason (3+ characters), which is audited.
  Only an Admin edits a customer's own limit (a Manager editing the customer's name cannot touch it).
- **Audit privacy.** Scrubbing replaces personal free text and masks phone / e-mail patterns; it never deletes a row and never touches `changes` / `before` / `after`.
  Staff-written `reason` text is kept (accountability: the credit-override reason); phone numbers inside it are masked. IP addresses are kept. `chat_messages` and
  `agent_tasks` (the conversation itself and the pharmacist's hand-off notes) are **not** scrubbed by this command: they are working data, not audit rows. Decide
  separately how long they are kept. The scrub is a plain query on purpose (the model refuses updates); it is the only code allowed to change an audit row.
- **First login.** Only a **new** seeded admin is forced to change the password. The e2e test setup clears the flag for its throw-away database only.
  **Decision for the owner**: the Admin account that already exists on this PC (made before this change) was not forced to change its password; change it from My Profile, or run
  `php artisan tinker --execute="App\\Models\\User::where('email','admin@pharmaflow.test')->update(['must_change_password'=>true]);"`.

### Retention for chat messages and agent tasks
**Decision**: two Admin-only, audited settings (`chat_retention_days`, `task_note_retention_days`, default 90, minimum 30) drive the same nightly job as the audit scrub, now called
`privacy:scrub` (the scheduler runs it; `audit:scrub` still exists for the audit rows alone). Rows are never deleted; only text is blanked. A closed task's age is counted from
when it closed. Open work and anything waiting for a pharmacist's prescription check is skipped, so the pharmacist can still see the whole context; it is cleaned on a later run.
**A chat message's `sender_id` is a phone number**, so it is replaced by a one-way label rather than kept: conversations stay separable but cannot be traced back to a number. This was
a judgement call on "keep the IDs" (the message id stays); say if the sender label should stay as it was.
**Decision for the owner**: `prescriptions.agent_reading` and the prescription images themselves are medical records, outside this job. Their retention (and whether the images may be
kept after delivery) needs a decision under the DGDA rules. Failed-login emails in the audit log are scrubbed by the audit rule.

### Checks after the retention work: chat labels, prescription files, dry run
- **The chat sender label was a plain SHA-256**, which anyone could reverse by trying every Bangladesh phone number (about a billion, minutes of work). It is now **HMAC-SHA256 with its own secret** `PRIVACY_HASH_KEY`
  (`config/privacy.php`; not the APP_KEY, not stored in the database). The scrub refuses to run without a valid key rather than fall back to something weaker. Nothing had been scrubbed yet on any real database, so no old
  weak labels exist. **Decision for the owner**: keep `PRIVACY_HASH_KEY` safe and unchanged (it is in `api/.env` on this PC; set a new one on the server). Losing it only means you can no longer check a guess; it does not make labels reversible.
- **Prescription files** were already on the private disk behind a staff-only route, but the route allowed a **Manager** too and there was no way for the owning customer to open their own file. Now: Admin and Pharmacist for staff
  (the admin page shows Managers a note instead of the image), and `GET /store/prescriptions/{id}/file` for the owner only. The private disk no longer has a `serve` route, so no `/storage/...` URL (signed or not) exists.
  **Decision for the owner**: a Manager can still see prescription details (patient, doctor, status) in the list; say if that should be Admin / Pharmacist only too. The customer route is not logged (the access log table is for staff users).
- **Dry run.** `privacy:scrub --dry-run` now reports per table with up to 3 masked examples and has `--as-of`. On the real `pharmaflow` demo database all three tables are empty (0 rows), so it would change nothing; the same
  command was shown on a scratch database filled with synthetic old rows (dropped afterwards). The demo database was checked before and after: identical.
- **Names in audit text.** A chat request's audit entry used to contain the customer's name (from the task title). Going forward it only says "Chat request (chat_order)".
  Names inside audit rows written before this change are not removed by the scrub (it removes phone numbers, e-mail addresses and the free-text fields).

### Prescription access: Admin and Pharmacist only (owner decisions 1 and 2)
- **Decision 1 (done):** patient name, doctor, items, notes and the image of a prescription are for **Admin and Pharmacist only**. A **Manager** gets 403 on `/prescriptions` (list, detail, file) and, for an online order that needs a prescription,
  sees only the order number, total and status in the list (`restricted: true`); the order detail is 403 and the order search cannot find it by customer name or phone. Orders without a prescription are unchanged for a Manager.
  The Prescription Queue page is hidden from a Manager (a note is shown); the Online Orders list shows "Prescription order: details are for a pharmacist or an Admin" and does not open the dialog.
  Side effects to know: a Manager can still cancel or refund a prescription order (the answer is the restricted shape) but cannot open it to pack or hand it over, so a Pharmacist or Admin does that. A **Delivery** user still sees the order (they need the address).
  The Prescription Queue menu entry is still shown to a Manager (the page explains); say if it should be removed from the menu.
- **Decision 2 (done, nothing to build):** a customer opening their own prescription file is **not** logged. Staff openings stay logged in `prescription_access_logs`.

### Menu by role, and the Delivery view of online orders
- The **Prescriptions** menu group (and its Prescription Queue) is shown only to Admin and Pharmacist (`roles` on the menu item in `admin/src/config/navigation.ts`, filtered by `visibleNavigation`). The API still enforces access; hiding is only for tidiness. Other menu entries are unchanged.
- **Delivery users** (those with only the Delivery role) had the full staff view of an online order. Now `GET /online-orders` and `/online-orders/{id}` give them the delivery view: recipient name and phone, address, items (name, unit, quantity), totals, payment method and status, `cod_amount` (the total of an unpaid cash-on-delivery order, else 0.00) and the courier / tracking.
  They get **no** prescription list, doctor, reject reason, order note (it can hold health details), picked batches, refund, payment reference or confirming staff; `requires_prescription` is sent as false. They already got 403 on every `/prescriptions` endpoint and on confirm / cancel / refund. A user who also has Admin, Manager or Pharmacist keeps that role's view.

### Task 2, Step 1: the storefront lists the whole catalogue
- **What already existed:** store API, search with POS typo tolerance, category filter, level-1 alternatives, English / Bangla pages. It listed only `is_online` medicines that were in stock. **Gaps built now:** whole-catalogue listing, stock status, brand / generic / stock filters, level-2 alternatives, controlled-medicine page, alternatives only from what can be bought.
- **Listing vs ordering.** The list shows every active, non-controlled medicine (so a customer can find and later request one that is out of stock). It can be **ordered** only when it is `is_online`, in stock and, for a prescription medicine, `online_rx_enabled` is on; checkout still enforces this on the server. A medicine that is in stock in the shop but not marked `is_online` shows "In stock in the shop, not sold online" with no add-to-cart. **Decision for the owner:** when the imported catalogue is large, decide which medicines to mark `is_online` (Step 4 import leaves it off).
- **Price** is shown on the card only for medicines in stock; out-of-stock cards show the status. **Low stock** = stock at or below the medicine's reorder level (at least 1). Stock numbers still never leave the server (only the status and the capped pack maximum).
- **Controlled medicines** are never listed and never orderable; a direct link to one shows its name and "Available in store only, with prescription", with no price, no stock status of the shop and no request button.
- **Out-of-stock alternatives:** level 1 plus level 2 (level 2 is flagged "ask the pharmacist"). Only medicines that are in stock, active, online and not controlled are offered. A prescription medicine's alternatives carry the "pharmacist will confirm" note.
- **Speed** (50,000 seeded medicines, SQLite file, in-process, 31 requests: whole list, stock / category / prescription filters, searches by full name, first 4 letters and a typo): p50 71 ms, p95 75 ms; the slowest was a very deep page (page 2000 of 4167) at 304 ms because the in-stock-first sort needs the whole list. Normal use is far below the 300 ms target. Re-measure on MySQL 8 on the VPS.
- **The "Request this medicine" button** is part of Step 2 (it needs the requests table and the OTP rule), so Step 1 only sends `can_request`.

### Bulk "Sell online" (Admin only)
- The Medicines page has a **Sell online** button for an Admin. It needs at least one filter (search text, category, brand or generic), shows a preview (how many match, how many would change, how many are skipped and why), and applies only the previewed count (if the count changed meanwhile it refuses and asks for a new preview).
- **It can switch on only active, over-the-counter, non-controlled medicines.** Prescription-only, controlled and inactive ones are skipped and counted. The controlled refusal is in the write (the UPDATE excludes them, and a controlled medicine that is online after the write rolls the whole action back), so a changed filter or a future screen cannot bypass it. Switching OFF is allowed for any medicine.
- **Prescription medicines are skipped on purpose:** online prescription sales are behind `online_rx_enabled` and a pharmacist check. **Decision for the owner:** if you want to sell some prescription medicines online later, they are switched on one by one in the medicine form, not in bulk.
- One audit entry per action (who, the filter, matched / changed / skipped counts), in the same transaction as the change. The Step 4 import creates every new medicine with `is_online = false`.
- The generic list in this dialog is the first 1,000 generics (same dropdown cap as other screens); use the search text for the rest.

### Task 2, Step 2: medicine requests
- **Who can request:** a logged-in store account whose phone is verified (the OTP at sign-up / on the Verify page). There is no separate guest form: a guest is sent to log in and verify first. This keeps one OTP rule and one place that limits abuse.
- **What can be requested:** an out-of-stock, active, non-controlled catalogue medicine, or free text ("Can't find your medicine? Request it"). A typed name that equals a catalogue medicine is linked to it so demand adds up. A **controlled** medicine is refused by id and also when the typed name (or its generic) matches a controlled medicine. The system has no separate list of controlled generics, so this check uses the controlled medicines already in the catalogue; a controlled medicine missing from the catalogue can still be typed as free text (the pharmacist sees it in the list and can cancel it). **Decision for the owner / Step 4:** the controlled list must come from your file.
- **Duplicates / limits:** one open request per phone and medicine (or per typed name + strength); 5 requests an hour per phone and 10 an hour per IP (HTTP 429). A cancelled, fulfilled request allows a new one.
- **Never reserves stock, never takes payment**, creates no order and no stock movement (tested).
- **Available:** when a sellable batch is created or a batch quantity goes up (receiving, goods received, return to stock), waiting requests (new, contacted) become `available`. A failure in this side effect is reported but never stops the stock being saved. The pharmacist sends the SMS by hand (**Send SMS**, through `MessageProvider`, fake driver by default: written to the log); only an available request can be messaged and the audit entry has no phone number.
- **Visible to:** Admin, Manager and Pharmacist (a request has a name and phone, but no health data). The dashboard card and the reorder agent's information proposal show the most requested missing medicines; the agent orders nothing.
- **Personal data:** requests keep the customer's name, phone and note. They are not yet covered by the nightly `privacy:scrub`. **Decision for the owner:** how long to keep closed requests (suggest 90 days, same as tasks) so the scrub can blank them.

### Request retention and the controlled list (owner decisions after Step 2)
- **Request retention.** `request_retention_days` (Admin only, audited, default 90, minimum 30) is counted from the closing time (`closed_at`, set when a request becomes fulfilled or cancelled, cleared if reopened). The nightly scrub blanks name, phone, note, staff note and IP of closed requests; rows, ids, medicine links, status and timestamps stay; open requests are never touched. It is in the dry run. **Not removed:** `store_account_id` (the link to the customer's store account) stays, because the owner asked to keep ids and links; while that store account exists, the request can be tied to it. Say if the link should be cut as well.
- **One rule for "controlled".** `ControlledList` (flag OR generic on the Admin-managed list). It is used by: the storefront listing and product page, medicine requests (by id and typed name), bulk Sell online (preview and write), online checkout and order confirmation, refill reminders, and the catalogue import command (warning only until Step 4). **Not changed (decision for the owner):** the POS and the controlled drug register still use only the medicine's own flag. A brand of a listed generic whose flag is off is blocked online but is still sold at the counter without the pharmacist confirmation and register entry. Say if the POS should use the list too (it would add confirmation and register capture for those brands).
- **Never pre-filled.** The migration copies only the generics of medicines already flagged controlled on this database; nothing from memory. The official list is loaded by an Admin (CSV, preview first, marked official with a source label). Until then the Admin dashboard, the Sell online dialog and the import command say "Controlled list not loaded from an official source".
- **Matching typed names** ignores case, punctuation and one- or two-letter slips and also checks brand names; it errs on the safe side, so a harmless name very close to a controlled one is refused with "Available in store only". The request limit (5 an hour per phone) also limits guessing.
- **Auto-add:** marking a medicine controlled adds its generic to the list (so its other brands are caught). Removing an entry does not unflag medicines.
- The Admin api client now sends `FormData` (file uploads) without forcing a JSON content type.

### Task 2, Step 3: delivery zones and charges
- **What existed:** one flat `delivery_fee` setting, free-text area / city on the address, the `CourierProvider` drivers. **Built:** locations, partners, zones, dated rates, CSV import / export of rates, area import, zone-aware checkout, admin Delivery page, sample data command.
- **Off by default.** With `delivery_zones_enabled` off nothing changes (flat fee, typed area and city). The requirement "never let an order proceed without a valid zone or pickup" applies once an Admin turns zones on. Turn it on only after real zones and rates are loaded, otherwise no home delivery is possible.
- **Divisions and districts** (8 and 64) were written from the public administrative list, not from your price list; please have someone check the spellings (an Admin can correct a name in the API; there is no rename screen yet). **Areas are not pre-filled**: import them from your own file. Five SAMPLE Dhaka areas are created only by `delivery:demo`.
- **Inside city** = the shop district chosen on the branch that serves the online store (Settings > Branches). Inside zones must be own riders and only cover that district and its areas; outside zones must be a courier and cannot cover it. Without a shop district no inside zone can be saved.
- **One place, one zone**, so a customer's address never matches two prices. The area zone beats the district zone; a switched-off area zone does not fall back to the district.
- **Charge** = base + extra per item for every item after the first (items = packs in the cart). **Per kilogram is not built:** the catalogue has no product weights. Say if you want weights added. Free delivery compares the goods total (with VAT) to the zone's threshold.
- **Rates in time:** a rate cannot start in the past; a new start day adds a row and keeps the old ones; a same-day change replaces that day's row (audited with old and new). The order stores its own charge, zone name and time, so later changes, renames or a switched-off zone never change an old order. A zone used by an order cannot be deleted, only switched off.
- **Rate CSV is all-or-nothing** (one bad row and nothing changes) so a half-applied price list can never happen. The area CSV is also all-or-nothing.
- **VAT:** the delivery charge stays its own line outside the goods VAT in both VAT modes (as the old flat fee did). If the accountant says delivery must carry VAT, say so (it is a small change in the quote).
- **Cash on delivery** can be refused per zone; the storefront then hides it and picks another payment method.
- **Couriers:** zones can point to Pathao, Steadfast or RedX, but those drivers are still sandbox-only and unverified (see the known risks). Own riders use the manual driver.
- The storefront order page shows the zone and time; the printed receipt of a POS sale is unchanged (online orders have no POS receipt). **Decision for the owner:** do you need a printable invoice for online orders with the delivery line? Today it is on the order screens only.

### Owner decisions after Step 3 (items 1 to 8)
- **Item 2, controlled at the counter (done).** The POS now uses the same rule as online: a medicine is controlled when its own flag is on OR its generic is on the controlled list. A brand of a listed generic with its own flag off now needs a pharmacist, the confirmation tick, patient and doctor, and writes one register row per batch, exactly like a flagged medicine. The POS search shows it as controlled (so the screen asks for the details) and gives no substitutes for it. Online listing, checkout, refill reminders (adding and sending) and the chat agent use the same check. **Effect to know:** adding a generic to the list changes how every brand of it is sold at the counter from that moment, so load the official list before go-live and review what it catches. Medicines already sold are not changed. The list is read once per request.
- **Item 1, delivery stays off by default (done).** `php artisan pharmaflow:preflight` is new (it did not exist before): read-only, FAIL (exit code 1) when delivery zones are enabled but there is no active zone, or none with an active partner and a started rate; also checks pending migrations, `PRIVACY_HASH_KEY`, `APP_DEBUG` in production; WARN for the unofficial controlled list, zones that cannot deliver, the shop district and `online_rx_enabled`. Listed in docs/deploy.md section 10.
- **Item 3, no product weights (decided).** Delivery pricing stays base charge plus a charge per extra item. No weight column is added.
- **Item 5, delivery charge outside goods VAT (decided, needs the accountant).** The delivery charge stays a separate line outside the goods VAT in both VAT modes, as the old flat fee was. **This must be confirmed by the owner's accountant before launch** (whether delivery carries VAT, and at which rate). It is a settings-level change in `OrderService::quote` plus the invoice, so it is small to change later. Added to the go-live checklist in docs/deploy.md.
- **Item 4, request retention also cuts the account link (done).** `privacy:scrub` now also sets `medicine_requests.store_account_id` to null on a closed request that is past `request_retention_days` (the column became nullable). The medicine, quantity, status and timestamps stay; open requests keep their link. This replaces the earlier note that the link stayed.
- **Item 6, printable PDF invoice for online orders (done).** `GET /api/online-orders/{id}/invoice` (Admin, Manager and Pharmacist; a Manager not for a prescription order; never the Delivery role) and `GET /api/store/orders/{order_no}/invoice` (the customer's own order, not a cancelled one). It follows the POS receipt rules: the title is "TAX INVOICE" only when `tax_invoice_enabled` is on (otherwise "RECEIPT"); seller name, address, phone, BIN and drug licence; order number and date / time in Asia/Dhaka; customer and delivery address; items with quantity, price per pack, VAT % and VAT; **VAT by rate**; goods total with the order's own VAT mode ("prices include VAT" or "VAT added", remembered on the order); the **delivery charge as its own line** (with zone and time) outside the goods VAT; the total; and the cash to collect for cash on delivery. The PDF is English only (the PDF font has no Bangla and no taka sign; money is BDT). Buttons: "Invoice (PDF)" on the admin order dialog and on the storefront order page.
- **Item 7, locations can be corrected and exported (done).** Settings > Locations (Admin only) lists divisions, districts and areas, and renames one (English and Bangla name) or switches it off; the audit entry (`delivery.location_updated`) has the old and new names. A name cannot repeat under the same parent (ignoring case and punctuation). `GET /delivery/locations/export` downloads every place as a CSV (`type,division,district,area,name_bn,active`) so someone can review the spellings. Orders keep the names they were given. Please have the division and district spellings reviewed from that file.

### Task 2, Step 4: medicine import (in progress: engine and dry run done, apply waits for the owner)
- **The file** (`data/import/medicine.csv`, copied from the owner's Downloads, git-ignored, 21,714 data rows, 10 columns: brand id, brand name, type, slug, dosage form, generic, strength, manufacturer, package container, Package Size) is **for development and testing only**. It carries no source, licence or copyright text, so its origin and licence are unknown. **Before any client goes live the test catalogue must be wiped and replaced with a verified list that the owner has the right to use** (listed in docs/deploy.md section 10 and AGENTS.md).
- **`medicine:import` existed** (simple CSV, applied immediately). It is now built on `App\Services\Import\CatalogueImporter`: CSV or XLSX (`--sheet=`), columns recognised by name or given with `--map=`, a **dry run by default** (`--apply` writes, in one transaction), an errors file (rows not imported, with the reason) and a review file (rows imported but to check). It creates the catalogue only (medicines, generics, manufacturers as brands, categories, units): **never a batch, stock or stock movement, never deletes a medicine, never switches a medicine on for online sale, never decides by itself that a medicine is controlled**. Matching: DGDA registration number when mapped and present, otherwise name + strength + dosage form + manufacturer. New columns: `medicines.import_ref`, `not_in_latest_list`, `controlled_review`, `controlled_review_reason`; table `medicine_imports` (log for the Admin screen).
- **Price and pack text** (`PackParser`): reads only what is written. One price per row is required; "Unit Price" is the price per smallest unit, a container price (bottle, vial...) is the price of one container. One pack size N gives `units_per_strip = N`, `strips_per_box = 1`; two sizes A < B with B divisible by A give A and B / A; anything else is listed as a pack gap and imported with 1 and 1. Several different prices in one row are not imported (listed).
- **Owner answers on the import (done):**
  1. **Multi-price rows are split.** One medicine per distinct container or size, named `Brand (label)` with the label taken from the file's own text ("100 ml bottle", or "30's pack" for unit-price groups). A "Unit Price" plus its pack prices for the same product stays one medicine. A row that cannot be split safely (labels that cannot be told apart) is not imported and stays in the errors file. Every split row is listed in the review file.
  2. **Price limits:** at or above 1,000,000 BDT is a hard block (errors file); everything below is imported; every price of 50,000 BDT or more is also listed in the review file. Zero or missing prices are skipped.
  3. **Identity includes the pack:** brand + strength + form + manufacturer + the container / pack text. Another pack of the same brand stays separate. Identical in everything including price: skipped as a duplicate. Same medicine and pack with another price: not imported (listed, "check which is right"). An existing hand-made medicine is matched on brand + strength + form + manufacturer and keeps its online, reorder and stock settings.
  4. **"Not in latest list"** is set only on medicines an earlier import made (those with an import key) that the new file does not contain. Hand-made medicines (the demo ones) are never flagged. Nothing is ever deleted.
  5. **Catalogue-review gate.** Every imported medicine is marked `imported_unreviewed`. While **no official controlled list** is loaded (no entry marked official), such medicines are hidden from the online store: not listed, product page 404, not orderable, not requestable (by id or typed name), not in refills or chat, and the bulk Sell online tool skips them ("under_review"). **The POS is not affected.** The gate lifts by itself when an official list is imported. "Catalogue under review" shows on the Admin dashboard and the Medicines page (`GET /catalogue/review-status`), and `pharmaflow:preflight` FAILS while the gate holds any medicine back.
  6. **`type` is not the category.** It is stored in `medicines.import_type` next to `import_ref` (the file's own id).
- **Import screen API (Admin only):** `GET/POST /medicine-imports`, `GET /medicine-imports/{id}`, `POST .../dry-run {mapping}`, `POST .../apply {mapping}` (409 unless a dry run of this file with exactly this mapping came first; a second apply of the same upload is refused), `GET .../file/errors|review` (CSV). One audit entry per apply. `GET/POST /medicines/controlled-review` lists and resolves imported medicines whose generic is on the controlled list (`controlled` marks them controlled and prescription-only, `dismiss` only clears the mark; the generic stays on the list so they stay controlled).
- **Admin import screen (done):** Inventory > Import Catalogue (Admin only): upload a CSV or XLSX (type, sheets, row count, columns and 5 sample rows are shown), confirm the column mapping (recognised by name, every field a dropdown), **Dry run** (nothing is saved), the result with counts, the reasons rows were not imported, the "imported but check" list and the download of the **errors file** and the **review file**, **Apply** (enabled only after a dry run with the same mapping; asks for confirmation), the import log, and the list of medicines whose generic is on the controlled list (mark controlled / reviewed). The "Catalogue under review" banner is on this page, the Medicines page, the bulk Sell online dialog and the Admin dashboard. Playwright: `admin/e2e/09-import-catalogue.spec.ts`.
- **Applying on this PC:** the first real import of `data/import/medicine.csv` waits for the owner's "apply". Search speed is re-measured after it.
- **Pack text fix (found by the sample check):** in this file the "Package Size" column only repeats packs that are already in "package container". Reading both made a pack appear in the wrong group of a split row. The price text is now read alone; the pack text is added only when the price text has no pack entries. A regression test covers it. The report now separates "rows that can be imported", "medicines they make" (a split row makes several) and "rows not imported".
- **Applied (2026-11-20, `pharmaflow` database on this PC):** `php artisan medicine:import data/import/medicine.csv --apply` after a dated backup (`C:\Users\Rocky\Backups\pharmaflow\pharmaflow_before-catalogue-import_2026-11-20_0009.sql`). One transaction, 4.7 seconds. 21,714 rows read; **22,671 medicines created**, 0 updated, **100 rows not imported** (88 without a price, 9 duplicates, 1 same pack with another price, 2 that cannot be split: the two Suito rows, kept skipped as decided); **1,645 new generics, 230 new manufacturers, 15 new units**, no new categories. Verified afterwards: batches (10), stock quantity (8,640), stock movements (10) and sales (0) unchanged, so **no stock was created**; the 12 demo medicines are untouched (a checksum of their rows is identical before and after, none has an import key, none is flagged "not in latest list"); 22,671 imported medicines are held by the catalogue-review gate (the gate is on); the storefront lists only the 12 demo medicines and an imported product page is 404. The run is in the audit log (`medicine_import.applied`, actor "artisan"). The errors and review files are in `C:\Users\Rocky\Backups\pharmaflow\import-applied\`.
- **Search speed on MariaDB 10.4 with the real catalogue (22,683 medicines)**, in-process, after a warm-up: POS search (100 queries: full name, first 4 letters, typo, generic name) **p50 41 ms, p95 56 ms, max 65 ms**; storefront search and listing with the gate lifted inside a rolled-back transaction (80 queries: search by name, typo, list pages 1, 5, 20 and 100, stock / brand / generic filters) **p50 99 ms, p95 118 ms, max 275 ms**. All under the 300 ms target; no FULLTEXT index or search engine is needed at this size. Re-measure on MySQL 8 on the VPS.
- **Paging limit:** a customer cannot open a storefront product list page beyond 100 (API 422 with "Use search to find your medicine"; the response has `max_page` and `limited`; the storefront shows the hint and stops the pager at 100). Search is unaffected.

### The test catalogue (`data/import/medicine.csv`) is development and test data only
- `medicine.csv` (21,714 rows, from the owner's Downloads) has **no source, licence or copyright text**, so the right to use it commercially is unknown. It was imported into the **development database on this PC** (`pharmaflow`, 22,671 medicines) only to test the importer, the search speed and the screens.
- **Before any client goes live the test catalogue must be wiped and replaced with a verified list that the owner has the right to use** (and the controlled list must be loaded from an official source). Until then, do not copy this database or file to a client's server. The file stays in `data/import/`, which Git ignores; never commit it.
- How to wipe: on a fresh production database simply do not import it (`medicine:import` needs `--apply`). On this PC use a database restore from a backup taken before the import (`pharmaflow_before-catalogue-import_*.sql`), or ask the assistant to remove the imported medicines (they all have an import key; a medicine with stock or sales history must be kept).

### Pack-size review (owner item 4)
- **Why:** the importer reads a single "N's pack" as ONE strip of N units (1 strip per box). For N of 50 or more this may really be a box of strips. Every such row is now listed in the review file as **"may be a box of strips"** (and counted in the report), next to the rows whose pack sizes could not be worked out ("pack size not worked out"). Both kinds are marked on the medicine (`pack_review` = `maybe_box` / `pack_gap`) until a person has looked at them.
- **The Admin tool** (Inventory > Pack Sizes to Review, Admin only; API `GET /pack-review`, `GET /pack-review/export?kind=`, `POST /pack-review/import`): export the marked medicines as a CSV (id, name, strength, form, manufacturer, the file's own id, kind, units_per_strip, strips_per_box, price per unit / strip / box as they stand, stock in the smallest unit, whether it has stock movements); correct `units_per_strip` and `strips_per_box`; upload with a **preview** (rows that change, rows confirmed as they are, every bad row, example changes); apply in **one transaction**. A file with any bad row (not a whole number from 1 to 100000, unknown id, repeated id) is not applied at all.
- **Stock is never changed by it.** Quantities are kept in the smallest unit; changing the pack sizes only changes how a quantity is written ("5 strips, 40 units" becomes "5 boxes, 4 strips"). A medicine that **already has stock movements** is listed in the preview with a warning and its stock written before and after; the apply is refused (422) until the Admin confirms (`confirm_stock_changes`, a tick box on the screen).
- **Audit:** one entry per changed medicine (`medicine.pack_changed`: old and new units per strip and strips per box, whether it had movements, the stock and its display before and after) plus one summary entry (`medicine.pack_review_applied`).
- **Reviewed means reviewed:** every medicine in an applied file (changed or confirmed as right) leaves the list and gets `pack_reviewed_at`; a later import never flags it again. Prices per unit are never touched.

### Confirm the pack size at goods receipt
- **When:** the first time a medicine marked `maybe_box` ("may be a box of strips") or `pack_gap` ("pack sizes not worked out") by an import is received on **Goods Received**. When the receiver presses **Receive goods** the screen asks the API which of the lines need it (`POST /goods-receipts/pack-check`) and shows a dialog: "How many tablets (units) in a strip? How many strips in a box?", prefilled with the current values. **Cancel** receives nothing (no batch, no change, the marker stays). **Confirm and receive** sends the answer with the receipt (`items[].pack_confirm`).
- **Enforced on the server, before the batch is saved:** a receipt line for a marked medicine without `pack_confirm` is refused (422 on `items.N.pack_confirm`). The answer is applied before the pack size is used for the line (a "box" of the corrected size is what is received). It is all in the receipt's single transaction: if any other line fails, the pack change is rolled back too.
- **Same audited path as the pack-size tool:** a changed value goes through `PackReview::changePack` (one `medicine.pack_changed` entry, old and new values, stock in the smallest unit and how it reads before and after, `via: goods receipt`). The same value as now is a **confirmation**: nothing changes, one `medicine.pack_confirmed` entry. Either way the marker is cleared and `pack_reviewed_at` is set, so **the next receipt is never asked or blocked again** and a later import does not flag the medicine again.
- **A medicine that already has stock** (stock movements) shows a warning in the dialog with its stock in the smallest unit and how it reads now and would read with the new answer (it updates as the receiver types). Changing it needs a tick ("I understand the stock display will change"); the API refuses the change without `pack_confirm.confirm_stock_change` and the message contains the recalculated display. Confirming the **unchanged** sizes needs no tick. The stock quantity never changes.
- **If a line's unit disappears** (a "box" that is no longer a box after the correction) the screen keeps the confirmed answer, resets that line to "unit" with an empty quantity and asks the receiver to check the line before pressing Receive again.
- **Receive Stock on Batches and positive adjustments also ask** (owner decision, see "Every way stock can be added" below for every path and its status).

### Every way stock can be added, and the pack-size question (owner decision)
**The rule:** a medicine an import marked `maybe_box` / `pack_gap` and nobody has checked must have its pack size confirmed or corrected **before** stock is added to it, in the same transaction as the stock, through `PackReview::resolveAtReceipt` (which uses the shared audited `PackReview::changePack`) and the same dialog (`PackConfirmDialog`). **Safety net:** `StockService::receive()` (the only place that creates a batch) and `StockService::adjust()` for an increase throw a `LogicException` for a marked medicine unless the caller asked first (the marker is cleared by asking) or passed the explicit `skipPackCheck: true`. So a path that forgets to ask fails loudly; it cannot silently add stock. `skipPackCheck` is used only by the test helper and the dev-only demo seeder.

| # | Path (code) | Adds stock? | Status |
|---|---|---|---|
| 1 | **Goods Received**, `POST /goods-receipts` (`GoodsReceiptService`) | yes, new batches | **Asks** (`items[].pack_confirm`, before the line's pack size is used) |
| 2 | **Receive Stock on Batches**, `POST /batches` (`BatchController::store`) | yes, a new batch | **Asks** (`pack_confirm`, one transaction with the batch; `POST /batches/pack-check` for the screen) |
| 3 | **Positive stock adjustment**, `POST /stock-adjustments` with `direction: increase` | yes, onto an existing batch, entered in strips or boxes | **Asks** (`pack_confirm`). A **decrease never asks** |
| 4 | **Sales return that restocks** (`ReturnService` -> `StockService::returnToBatch`) | yes, back into the batch it was sold from | **Exempt:** it puts back packs that were already sold from that same batch, in the smallest unit; no pack size is read or entered |
| 5 | **Online order cancelled** (`OrderService` -> `returnToBatch`) | yes, back into the batches reserved for the order | **Exempt:** same reason as 4 |
| 6 | **Stock transfer approved** (`StockTransferService`) | yes in the destination branch, minus the same in the source | **Exempt:** moves existing stock between branches in the smallest unit; the total does not grow |
| 7 | **Supplier return** (`SupplierReturnService`) | no, it removes stock; there is **no reversal** of a supplier return in the code | **Exempt:** nothing is added |
| 8 | **Sales, online order confirmation, expiry write-off, negative adjustment, expiry agent** | no, they remove stock | **Exempt:** nothing is added |
| 9 | **`medicine:import`, controlled-list import, pack-size tool, Admin import screen** | no: they create the catalogue only, never a batch or movement (tested) | **Exempt:** no stock |
| 10 | **AI agents** (reorder, expiry, order assistant, chat, prescription reader, weekly report) | no: the reorder agent only proposes a DRAFT purchase order; the others read or remove stock | **Exempt:** no stock; receiving the purchase order goes through path 1 |
| 11 | **`PosDemoSeeder` / `pos:demo`** | yes, demo batches | **Exempt, dev only** (uses `skipPackCheck`; never run on a real shop; its medicines are not marked) |
| 12 | **`medicine:seed-bulk`** (direct inserts) | yes, 10% of fake medicines get one batch | **Exempt, dev only** (refuses to run outside local / testing; its medicines are never marked) |
| 13 | **Test helpers** (`MakesStoreData::batch`) | yes, in tests only | **Exempt, tests only** (`skipPackCheck`) |
| 14 | **A future route, command or agent that adds stock** | - | **Must ask or fail**: the safety net throws unless it asks first or uses `skipPackCheck` on purpose (and says why) |

- On the screens: **Receive Stock** and **Adjust stock** (increase) open the same dialog as Goods Received before saving; if the confirmed sizes make the chosen pack (for example a box) disappear, the screen resets the pack, keeps the answer and asks the receiver to re-check the quantity (the receiver is never asked twice).
- Audit `via` tells which path asked: `goods receipt`, `receive stock`, `stock adjustment` (or `pack-size review` for the Admin tool).

### The summary line after a pack-size correction (owner decision)
- In all three dialogs that ask the pack-size question (Goods Received, Receive Stock, stock adjustment increase) a **corrected** size now shows a second step, "Check the count before saving", before anything is saved: **"You are receiving 3 strips = 30 tablets (10 per strip)"** (adjustments say "You are adding ...", boxes say "2 boxes = 100 tablets (50 per box: 5 strips of 10)"), with the old reading under it ("Before: 3 strips = 300 tablets (100 per strip)"). The receiver can go **Back** to change the answer, or press **Confirm**; only then is the answer sent and the stock saved. Confirming the sizes **unchanged** has nothing to compare, so it saves straight away ("Confirm and save").
- **Very different:** if the line's total with the corrected sizes is **more than 5 times or less than a fifth** of the old reading (exactly 5 times or exactly a fifth is not), the summary is shown in the warning colour with "This is very different from before. Check the count." The receiver still presses the same single Confirm; there is no extra typing.
- **The typed count is never cleared or retyped.** If the unit the receiver chose no longer exists with the confirmed sizes (a box that is no longer bigger than a strip) the same count is kept and the unit steps down to the next pack (box, then strip, then unit); the summary says so ("A box no longer exists with these sizes, so the same count is kept as strips"). This replaces the earlier behaviour that reset the line and asked for the quantity again.
- The calculation is in `admin/src/lib/packSummary.ts` (pure functions, tested without a browser in `admin/e2e/pack-summary.spec.ts`); the e2e specs 11 and 12 cover the dialogs. The server rules (answer required, audited path, stock-movement tick) are unchanged.

## Bangla review pack (docs/bangla-review.csv, tools/bangla)

**What it is.** A way for a Bangla speaker to check every user-facing text without touching code. No Bangla text was written or changed by the developer: the export only copies what is already in the code, and the import only moves what a reviewer typed.

- `node tools/bangla/export.mjs` writes `docs/bangla-review.csv` (UTF-8 with BOM, opens in Excel). Columns: `key`, `English`, `Bangla`, `where it appears`, `medical/financial term` (yes/no), then `category`, `section`, `stored in`.
- **Section A** = strings that already have Bangla; **Section B** (after the `# SECTION B` line) = strings that exist only in English. In each section the rows marked **yes** (medicine, dosage, expiry, cash, VAT, refund, prescription, controlled; the `category` column says which) come first, so they get checked first. The words that trigger "yes" are a keyword list in `tools/bangla/lib.mjs` (`CATS`); a text can be "yes" for a harmless reason, and a risky text can be missed if it uses none of the words: the reviewer should read the whole file, the flag only sets the order.
- Sources: admin `t()` dictionary (menus, breadcrumbs, POS) and the admin screens' English texts found by a text scan (headings, labels, buttons, placeholders, toasts); storefront dictionary (English + Bangla) and texts typed directly in storefront pages; receipt labels (58/80 mm); API messages (`abort`, `withMessages`, `'message' =>`); SMS / OTP / chat texts (listed by hand in `CURATED_API`; the export stops if one of them disappears from its file); the online-order PDF invoice (English only by decision).
- The scan of the admin and storefront screens is a pattern match, not a compiler: it can miss a text built in code and can list a few non-UI strings. It never changes a file.
- **Where the Bangla goes** (`stored in` column): admin keys -> the `bn` map in `admin/src/lib/i18n.tsx`; storefront keys -> its `bn` block; receipt keys -> `LABELS.bn`; API keys -> `api/lang/bn.json` (English text as key; **the API does not read this file yet**: wiring SMS / error messages to it is a separate task); invoice and `storefront-literal:` rows cannot be imported (a developer must first move the text into a dictionary).
- **A translation for an admin screen text that is not yet in the `bn` map is stored, but the screen shows it only after its code calls `t()`** (today only menus, breadcrumbs and the POS do).
- `node tools/bangla/import.mjs corrected.csv` is a **preview** (nothing written). `--apply` writes, and only if **no row is rejected** (all or nothing). A row is rejected when: the key is missing or unknown; the key is duplicated; the English column no longer matches the source (export again); the Bangla cell is empty where a translation exists (it would delete it); a placeholder (`:name`, `{count}`, `%s`, `%d`, `%1$s`) is missing, renamed, or added; the text has a line break; or the row cannot be imported. An empty Bangla cell on an English-only row is simply skipped.
- Tests: `node --test tools/bangla/bangla.test.mjs` (preview changes nothing, placeholders preserved, unknown / missing keys rejected, one rejected row blocks `--apply`, an untouched export imports as zero changes).
- After an import: `git diff`, then `npx tsc --noEmit` in `/admin` and `/storefront`, and re-export so the CSV matches the code.

## Bangla wired into the screens people read (Step after the review pack)

**Rule that decides everything: only Bangla that a Bangla speaker reviewed is ever shown.** The code is wired so that a text has a Bangla version *when one exists*; until then it is shown in English. The machine drafts in `docs/bangla-review.csv` (column "Bangla draft (machine, unreviewed)", from `tools/bangla/drafts/*.json`) are for the reviewer only: the import script ignores that column, and nothing reads the draft files at run time. So on day one the Bangla screens are: the menus, the POS texts and the storefront texts that already had reviewed Bangla, plus the receipt labels. Everything else turns Bangla as the reviewer returns the corrected CSV (`node tools/bangla/import.mjs corrected.csv`, then `--apply`).

**Where Bangla is wired (priority order from the owner):**
1. **POS, receipts, invoices.** The POS and its dialogs (customer / doctor pickers, sale detail, sales list, receipt options) call `t()`. The thermal receipt embeds Hind Siliguri (`/fonts`, SIL OFL) with `@font-face` so conjuncts print right on a PC without a Bangla font, and the print waits for the font. The online-order **PDF invoice** is now made with **mPDF** (it shapes Bangla; dompdf cannot) with Hind Siliguri embedded; its labels go through `__()`; language = `?lang=` when staff print it, else the customer's saved language, else English. Noto Sans Bengali was tried first and mPDF cannot read its glyph tables (three leftover `NotoSansBengali-*` files and one licence file are in `api/resources/fonts` and `admin/public/fonts`: unused, safe to delete).
2. **Storefront.** Every page already used the dictionary; the texts typed directly in pages (errors, "Menu", "Category", "OK", invoice-not-available, cart check) moved into it. Still typed in code on purpose: page titles / meta descriptions (server-rendered SEO), the "shop not reachable" fallback on the server-rendered home page, and the "Cannot reach the shop" network error in `lib/api.ts`. The storefront Bangla dictionary is now `Partial`: a key without Bangla falls back to English (before, TypeScript forced a Bangla line for every key, which is why drafts could not be used there).
3. **API texts.** Laravel's own JSON translation: `__('English text', [':name' => ...])`, Bangla in `api/lang/bn.json` (empty today). `SetLocale` picks the language: the signed-in user's or customer's **saved language** (`users.language`, `store_accounts.language`, set by `PUT /api/user/language` and `PUT /api/store/me/language` when someone uses the language switch), for a guest the `X-Language` header the storefront sends, otherwise English. 91 error / message texts plus the OTP, "medicine is available", refill reminder and chat texts are wired (`tools/bangla/wrap_php.py` did the wrapping). SMS and chat go in the **customer's** language, not the staff member's. The chat agent answers in Bangla when the customer writes Bangla script. Laravel's built-in validation messages ("The name field is required.") and ~10 texts built by joining pieces ("You can upload at most N files") are still English; the list is in the CSV (`api:` rows without a `__()`). Medicine names, strengths, numbers, phone numbers and order numbers are always passed in as placeholders and never translated.
4. **Admin daily stock screens.** POS, Goods Received, Receive Stock, Batches, Expiry, Stock Adjustments, Customers (all), Sales Returns, Shift History, Cash Register and the dialogs they use (`tools/bangla/wrap_tsx.py` wrapped plain texts, attributes and toasts in `t()`; texts mixed with complex expressions were left in English: re-run the export to see what is left).

**Left in English on purpose for now:** reports, settings and every other back-office admin page (they do not call `t()` yet), and the online-order PDF's words that have no reviewed Bangla yet.

**Language switch.** English / বাংলা button in the admin header and the storefront header. Remembered per browser (admin: localStorage; storefront: cookie) **and**, when signed in, saved on the account so SMS / errors follow it. Switching remounts the admin screen so every number and text is redrawn.

**Digits.** Default is 0-9, as today. Setting `bangla_digits` (Settings > Business, Admin, audited like the others; public in `GET /api/store/settings`) turns on ০-৯ when the language is Bangla, in `t()` texts and numbers, prices, receipts, the PDF invoice and storefront prices. **Never converted:** medicine names and strengths, shop name, address, phone numbers, BIN, licence, invoice / order numbers, payment references, customer names. Amounts sent to or stored by the API are never changed.

**Fit.** Playwright checks, in Bangla, on a phone width and a desktop, that pages have no sideways scroll and no clipped button (admin daily screens, storefront home / products / cart / login). It can only check the Bangla that exists: re-run it after the reviewed Bangla is imported (long Bangla words wrap or clip differently).

**mPDF licence.** mPDF is GPL-2.0. Used only on the shop's own server (nothing is distributed), that is fine; if the system is ever sold or handed to a client as a package, take advice or switch the invoice to another engine. dompdf (LGPL) stays for the report exports.

## Deployment preparation (nothing deployed, no real service called)

**What was prepared.** A complete Ubuntu VPS guide (docs/deploy.md, sections 0 to 18), a plain-language owner checklist (docs/go-live-checklist.md), a licence assessment (docs/licences.md), an extended `pharmaflow:preflight`, `GET /health`, a heartbeat, security headers and a lockout, a secret scanner and a search-speed benchmark.

**Preflight.** Prints PASS / FAIL / WARN per item (`OK` became `PASS`). It now also fails (not warns) when the controlled list is not official, so the preflight can never pass on the development PC: that is intended. Two new Admin settings carry decisions a program cannot know: `vat_confirmed` (accountant) and `catalogue_verified` (owner: the test catalogue was replaced). Demo data is recognised by the `pos:demo` batch numbers and by delivery zones named "SAMPLE...". The queue worker and the scheduler are detected by timestamps they leave in the cache (`pharmaflow:tick` every minute; the worker's loop event); backups by the newest `pharmaflow_*.zip`; the off-server copy by a marker file `.offsite-last-copy` that the copy script touches (FAIL if missing or older than 48 hours).

**The SMS check will FAIL until a real SMS driver exists.** Only the `fake` driver is written. That is true to the facts (no customer can verify a phone number on the live shop without it), and it is the first item of the provider checklist.

**Security.** Staff login lockout: 20 tries per account per 15 minutes from any address (before: only per address and per minute). API security headers (middleware, all answers); admin and storefront CSP / frame / content-type / referrer / permissions / HSTS from `next.config.ts` (verified in a production build with a real browser: no CSP violation on the storefront, the admin, the POS, the Bangla receipt font). CSP keeps `'unsafe-inline'` for scripts and styles because Next.js needs it; a nonce-based CSP is future work. Prescription upload now also checks the detected MIME type (a PHP file renamed `.jpg` is refused: the framework's `fake()` upload hides this, so the test uses real files). Laravel trusts `127.0.0.1` / `::1` as proxies.

**Dependency audit (run during this step).** `composer audit`: no advisories. `npm audit` found a **critical** Next.js advisory set (16.0.0 to 16.4.4, including remote code execution in image optimisation and `use cache`) plus high / moderate ones (sharp, source-map-js, zod, minimatch) in both apps. Fixed by pinning **Next.js 16.3.5 to 16.4.6** (and `eslint-config-next`) and `npm audit fix`: both apps now report 0 vulnerabilities, both builds and both e2e suites pass. This is a patch-level change inside the same major version.

**Secrets.** `node tools/deploy/scan-secrets.mjs`: no `.env` tracked, no key patterns, no long literal passwords, none of the values in `api/.env` in the repository or in the built `admin/.next` / `storefront/.next` files (it prints file names, never secrets; tested with planted secrets). Run it after every build.

**Speed on this PC (production build, `php artisan serve`, MariaDB 10.4, ~22,000 medicines):** POS search p95 259 ms, storefront catalogue p95 212 ms, storefront search p95 479 ms with one 2.3 s outlier (a cold query). That is a single-process development server, not the VPS, and the storefront search is over the target here: **re-measure on the real VPS** with `tools/perf/search-bench.mjs`; if it is still over 300 ms, look at the search query (typo tolerance) and add a FULLTEXT index. The benchmark paces storefront requests because the public catalogue is limited to 120 requests a minute per address (an unpaced run measures the rate limiter).

**Still pending (decisions in the report):** MySQL 8 rehearsal, a real SMS driver, live payment / courier verification, error tracking choice, the desktop-app licence question (mPDF GPL), a nonce-based CSP, the front-end licence inventory.

## The real SMS driver (provider-neutral part; no provider chosen, nothing called)

- **Why only part of it.** The provider's name and official API documentation were not available, and endpoints / fields must not be guessed. So everything that does not depend on the provider is built and tested: the `SmsGateway` interface (`send`, `balance`), the queued `MessageProvider` (`MESSAGE_DRIVER=sms`), `SendSmsJob`, status rows, segment counting, masking, rate limits, the daily cap, preflight balance, `sms:estimate`, `sms:test`. The provider class itself (`GatewayManager::GATEWAYS` is empty) is the one missing piece.
- **Queue and retry.** 5 tries, backoff 10 / 60 / 300 / 900 s. Transient errors retry, permanent errors stop. The job is `ShouldBeEncrypted`: the queue table never holds a phone number or a code in clear text (tested). Duplicate delivery of a finished message sends nothing.
- **Privacy.** `sms_messages` stores a masked number, a keyed hash, the encoding, the character count, the number of parts, status, provider reference and a masked error: no text, no full number. The job rethrows a *cleaned* exception so the queue worker's own report cannot leak (found by a test: the raw provider message reached the log through the worker). The configured API key and URL are removed from any error text.
- **Limits and cost.** OTP per phone per hour (5) and day (10), per address per hour (20), a daily cap (1000), all on top of the old 3-per-10-minutes rule; over a limit: HTTP 429 with `Retry-After` and nothing sent. Sign-up still succeeds when a limit stops the first code (before this change an exception could have aborted it after the account was created).
- **Bangla.** Unicode SMS: 70 characters per part, 67 once longer; GSM-7: 160 / 153; emoji count as two; one non-GSM character changes the whole message to Unicode. `php artisan sms:estimate` prints the parts of every system message. The limits are configurable because providers differ. Cost risk is described in docs/deploy.md section 14.
- **Delivery status.** `SmsDeliveryReports::apply()` is ready; how a report reaches it (callback URL or status lookup) depends on the provider and is added with its gateway class. No webhook route exists yet on purpose (an unauthenticated route written without the provider's signing rules would be a hole).
- **Preflight.** `SMS driver` PASSES only with `MESSAGE_DRIVER=sms`, URL, key, sender ID and a gateway class; `SMS balance` calls the provider (skip with `--no-network`) and FAILS below `SMS_LOW_BALANCE`. The only real-number action is `sms:test <phone> --confirm`, run by a person.

## Step 5: SEO and sharing (storefront)

- **Titles and descriptions.** Layout title is "<shop name> - Online pharmacy" with the template "%s | <shop name>"; content pages use their own title and description (edited in admin); product pages use name, strength, form and stock text. No medical claims.
- **Share image.** `app/opengraph-image.tsx` draws the shop name on the brand colour (PNG, 1200x630). No medicine photo is ever used as a share image.
- **Sitemap and robots.** The sitemap lists home, /products, content pages an Admin has **reviewed** (`indexable` in `GET /api/store/pages`) and product pages from the public product list. That list never holds controlled medicines or medicines held by the catalogue-review gate, and the sitemap skips `controlled` rows anyway. `robots.txt` disallows /api/, cart, checkout, orders, account, login, register, verify, forgot, track, request.
- **Unreviewed pages** (template text) get `noindex` and stay out of the sitemap until an Admin reviews them.
- **Product data (JSON-LD).** Only when the medicine can be ordered online right now (`can_order_online`), with name, BDT price and availability. Never for controlled medicines, whose page is `noindex` and has no price.
- **Canonical and languages.** The language is chosen by a cookie, not by the address, so English and Bangla share one URL. We therefore publish one canonical URL per page, set `<html lang>` and `og:locale` from the visitor's language, and do NOT publish hreflang alternates (they would point to the same address). If the owner wants Bangla pages found in search, separate `/bn/...` addresses are a later, larger change.
- **Site address.** `NEXT_PUBLIC_SITE_URL` (`lib/site.ts`) feeds canonical links, the sitemap and the share image.

## Step 7: tests for the shop basics

Backend feature tests cover identity (hours, overlaps, legacy shape, audit), content pages (sanitiser, review rules, public list `indexable`), image checks (content, size, pixels, controlled never shown), tracking limits and privacy, and the product list the sitemap reads. Admin e2e `14-shop-identity`, `15-content-pages`, `16-medicine-photos`; storefront e2e `04-contact-and-tracking`, `05-seo`. Bangla in the e2e uses ASCII marker text only (no Bangla is written).

## Editable storefront, Step 1 (data model and API)

- **One version = one whole look.** `storefront_versions` (status draft / published / archived, theme, SEO defaults, `is_sample`), `storefront_sections`, `storefront_menu_items` (header / footer, two levels, English and Bangla labels), `storefront_images`. At most one draft and one published version; publishing archives the live one (20 kept) and makes a fresh draft copy. Banners / slides and the announcement bar are fields inside their section (hero slides, announcement section), not separate tables: they are never shared between sections and this keeps a version a simple copy.
- **Fixed section types** (`SectionTypes`): hero (1 to 5 slides), announcement (dates), trust strip (1 to 4, icon from a fixed list), category tiles, medicine row (manual / newest in stock / most requested / category / brand, 1 to 24), request banner, delivery strip, text block, contact and hours, FAQ. Hero, announcement, request banner, delivery strip and contact can be added once. No HTML, script, iframe or style field exists. Plain text is stripped of tags; rich text goes through `SafeHtml` on save and on output; links are https, http, tel, mailto or a path inside the shop (`SafeHtml::link`).
- **Permissions.** Admin and Manager edit sections, menus, pictures and publish. Only an Admin changes the theme and the SEO defaults (a Manager sending the unchanged values back is fine) and publishes with warnings. Cashier, Pharmacist and Delivery get 403. Audit: `storefront.draft.saved` (field names only, never the long text), `storefront.theme.changed` (old / new), `storefront.seo.changed`, `storefront.published`, `storefront.restored`, `storefront.draft.discarded`, picture entries.
- **Theme contrast.** The brand colour is used behind white text and as outline text on white: it must reach 4.5 : 1 with white. The accent carries text in the brand colour: 4.5 : 1 with the brand colour. A stored colour that fails is replaced by the default when drawn.
- **Medicine safety** lives in `StoreCatalogue::sectionMedicines / sectionAllowedIds`: active, not controlled (flag OR controlled list), not held by the catalogue-review gate, prescription-only only when `online_rx_enabled`. Applied at publish (manual picks are filtered, the count is reported) and again every time the config is drawn, so a medicine that becomes controlled later disappears at once.
- **Warnings before publishing:** Bangla empty while English is filled (sections, menu labels, SEO) and picture alt text missing in English or Bangla. A Manager is stopped (HTTP 422 with the list); an Admin can confirm. The starter menus have no Bangla, so the first publish needs an Admin confirmation until Bangla labels are reviewed and entered.
- **Restore previous** copies the chosen version into the draft; nothing goes live until Publish (so it can be previewed first).
- **Preview** is a 30-minute random token (`POST /api/storefront/preview`) read by `GET /api/store/config?preview=TOKEN` (`no-store`, `X-Robots-Tag: noindex`); the public config is always the published version.
- **Public config** `GET /api/store/config` is cached for 10 seconds (medicine rows follow stock); Step 3 adds immediate revalidation on publish.
- **Pictures:** same checks as the medicine photos (content, 5 MB, 200 to 8000 px), redrawn as JPEG 480 / 960 / 1600 px on the private disk with random names, English alt text required, Bangla alt text warned about.
- **Starter content** is created by `StorefrontContent::ensure()` on first use (marked `is_sample`), replaced by the first publish.

## Editable storefront, Step 2 (admin editor screens)

- **Menu "Storefront"** (Admin, Manager): Overview (cards, versions, Restore previous), Home page, Header and footer, Theme and sharing (Admin only). The existing Settings > Content pages screen is linked from the overview, not moved.
- **Draft bar** on every screen: where the draft stands against what is live, Preview, Discard draft, Publish. Publish is disabled while a screen has unsaved edits. Warnings (Bangla missing, alt text missing) are listed in a dialog; only an Admin gets "Publish anyway". Medicines removed at publish are reported.
- **Home editor:** reorder by drag handle or up / down buttons (keyboard), show / hide, add from the fixed types, duplicate (not for the once-only types), delete, open one section at a time, a small live picture of each section (text and colours only; Preview shows the real storefront). Saving sends the whole list; the server's cleaned values replace what was typed.
- **Medicine picker** searches with the storefront catalogue search and offers only allowed medicines; a picked medicine that is no longer allowed is marked and is removed at publish.
- **Preview** opens `<STOREFRONT_URL>/?preview=<30-minute token>`; the storefront reads the draft with that token (Step 3).
- Admin e2e `17-storefront-editor`: hero English / Bangla (ASCII markers), medicine row, reorder, preview address, publish with the warnings dialog, restore previous, Manager limits, theme contrast refusal.

## Editable storefront, Step 3 (the storefront reads the config)

- **One source.** The layout and the home page read `GET /api/store/config` (published version; fetch tag `storefront-config`, revalidate 10 s). It drives the home sections, the announcement bar (the first announcement section, drawn above the header on every page), header and footer menus, theme variables (`--primary`, `--accent`, `--btn-radius`, text size) and the SEO defaults and share picture. Content pages keep their own title, description and text.
- **Fallback.** A config the storefront does not understand (`isConfig`) or an unreachable API gives the built-in starter layout (`lib/starter.ts`: hero, request banner, contact; no medicines, no pictures), never a blank page. Unknown section types are skipped.
- **Sample starter content.** `StorefrontContent::ensure()` (called by `db:seed` and `php artisan storefront:starter`, never overwrites) creates a published version marked `is_sample`. The dashboard shows a warning to Admin and Manager until the first publish; the preflight check is added in Step 4.
- **Instant refresh on publish.** The API calls `POST <storefront>/revalidate` with the shared secret (`STOREFRONT_REVALIDATE_SECRET` / `REVALIDATE_SECRET`) and the storefront calls `revalidateTag(..., { expire: 0 })` plus `revalidatePath("/", "layout")`. Without the secret nothing is called and the 10-second refresh applies. Medicine rows follow stock and the controlled list on that same 10-second cycle.
- **Preview.** `/preview?token=` (from the admin Preview button) stores the 30-minute token in an httpOnly cookie and shows the draft with a "Preview" banner and `noindex`; `/preview-exit` removes it. Nobody without the cookie sees the draft. `/preview`, `/preview-exit` and `/revalidate` are disallowed in robots.txt.
- **Bangla.** Where a Bangla field is empty the English text is shown. Starter menu labels ("Medicines", "Track order", "About", "Contact", "Request a medicine") use the already reviewed Bangla of the storefront dictionary; a link to a content page without a Bangla label uses that page's Bangla title when it has one. No new Bangla was written.
- **Markup contract for the restyle:** every section is `<section data-section="<type>" class="sf-<type> ...">` with parts named `sf-<type>__<part>` (`sf-hero__slides`, `sf-hero__slide`, `sf-hero__title`, `sf-medicine_row__grid`, ...); the announcement bar is `data-section="announcement"`. These names must stay stable.
- **Removed from the storefront:** the hard-coded `HomeView` (home text now comes from the config, starter text in the API); the footer's separate content-page list (now the footer menu).
- Storefront e2e `06-editable`: publish shows without a rebuild (English / Bangla), disabled section hidden, menus with a level, controlled medicine removed at publish and at render time, preview and exit, theme variables.

## Storefront restyle, Step 1 (foundation)

- **Look:** white, airy, thin lines, uppercase Montserrat for navigation, headings and buttons (no uppercase and no letter spacing in Bangla), square buttons by default. Tokens in `globals.css`: `--brand`, `--brand-contrast`, `--accent`, `--ink` `#494949`, `--ink-soft` `#666666`, `--surface` `#f6f6f6`, `--line`. The layout sets `--brand` / `--accent` / `--btn-radius` / text size from the published theme, so a shop recolours itself in Storefront > Theme and sharing.
- **Colour decision:** the reference coral `#ff6060` is only 2.96 : 1 against white, which fails AA for text on buttons. The default brand is the deeper coral `#c8323c` (5.28 : 1), the default accent `#fff1f0`, the default button style square (API `Theme::DEFAULTS`, storefront starter, admin preview). The reference grey `#868686` (3.5 : 1) is not used for text; `#666666` is. Existing installs keep the colours they already published.
- **Stock status** is a word plus an icon (`Badges.tsx`: In stock, Low stock, Out of stock, Prescription required, "Available in store only", Request), never colour alone.
- **Fonts** come from the npm packages through `next/font/local` (self-hosted, no Google call, fits the CSP). Hind Siliguri is loaded only for Bangla letters (unicode-range), Latin text uses Montserrat.
- **Header:** optional preview and announcement rows, a calm top bar (phone, WhatsApp, account links, language), the main bar (logo, menu from the config, search, cart with count). The rows above the main bar scroll away by a negative sticky offset, so nothing in the page moves; the main bar gains a shadow and the logo shrinks (transform only). On a phone: a drawer opened by a GSAP timeline, focus trapped, Escape closes, focus returns to the button.
- **Footer** is light: shop details, the footer menu from the config, opening hours, licence number, no-medical-advice, prescription and delivery notices.
- **Motion module** `lib/motion.ts` (GSAP + ScrollTrigger + `useGSAP`, registered once, at module load because `useGSAP` runs in a layout effect): `useReveal`, `useStagger`, `useHeaderShrink`, `useHeroEntrance`, all with `gsap.matchMedia()` (reduced motion = nothing moves), cleanup on unmount, `ScrollTrigger.refresh()` after fonts and load, timeline paused in a hidden tab. GSAP is not in the first bundle: the animation component `PageMotion` is loaded with `next/dynamic` after the page is shown, and the drawer and fly-to-cart import GSAP when first used. Pages animate only through data attributes (`data-hero`, `data-reveal`, `data-stagger`), never by hiding content in markup; calm pages (cart, checkout, login, register, OTP, account, orders, tracking, requests) get no decorative animation.
- **Replaced:** the old `AnnouncementBar` component (now inside the header), `HomeView`.

## Storefront restyle, Step 2 (pages)

- **Home:** hero on a light surface with the shop name, a big uppercase heading, the slide button and a prominent search box (`HeroSearch`), neutral ring / dot shapes instead of pictures; trust strip; category tiles; medicine rows (two or more rows in a row become accessible tabs, Featured / New / Most requested, arrow keys work); request banner; delivery strip; contact block. The sections are still the ones from the editable config (`data-section`, `sf-` classes unchanged).
- **Medicine list:** filter sidebar on a desktop (search, category, brand, generic, stock, prescription only) that folds into a `<details>` on a phone; grid of cards; pagination capped at 100 pages as before; title band with breadcrumb (`PageHeader`). **Sort is not built:** the API has no sort parameter and sorting only the 12 items of one page would mislead. It needs an additive API change (`sort=name|price`); owner to decide.
- **Medicine detail:** title band, image in a card, pack prices, pack selector, add to cart, call / WhatsApp help box, request button, alternatives row (level 1, and level 2 with its warning). Only one `h1` per page.
- **Other pages** (cart, checkout, orders, tracking, login / register / OTP / forgot, account, content pages, request) keep their structure and flows and take the new look from the tokens: square corners, uppercase page titles with a brand underline, new buttons and fields. New `404` and error pages (`not-found.tsx`, `error.tsx`).
- Bangla: no uppercase and no letter spacing; the language button is in the top bar on a desktop and next to the cart on a phone. Screenshots at 360 / 768 / 1280 px in both languages: `SHOTS=1 npx playwright test e2e/screenshots.spec.ts` (saved to `docs/screenshots`, git-ignored); the run also fails on any sideways scrolling.

## Storefront restyle, Step 3 (GSAP animation)

- **What moves:** home hero entrance (heading, text, button, search box; once per browser session), fade-and-rise of sections and cards on scroll (ScrollTrigger, `once`, small stagger), the medicine grid on first load and page change only (not on filter typing), header shadow and logo shrink after 24 px of scroll, drawer timeline, "fly to cart" dot and badge bump, short success states on the OTP button and the request message. Hover lift and image zoom on cards are CSS, on pointer devices only.
- **What does not move:** cart, checkout, login, register, OTP, forgot password, account, orders, order tracking and the request page (calm pages, no decorative animation). No scroll hijacking, no smooth-scroll library.
- **Safety:** only transform and opacity; content is visible in the HTML and is hidden only by the animation code at the moment it creates the tween (a 5-second safety net clears it if the code did not start); reduced motion (`gsap.matchMedia`) leaves everything as is; tweens and triggers are reverted on unmount; a hidden tab pauses the timeline; `ScrollTrigger.refresh()` runs after fonts and load.
- **Tests:** Playwright runs with `reducedMotion: "reduce"` for stability; `07-motion.spec.ts` runs with motion on (reveals finish, page height unchanged, header shrinks, drawer focus trap and Escape, add to cart) and with reduced motion (no inline opacity or transform left).

## Storefront restyle, Step 4 (quality checks)

- Lighthouse numbers and fixes: `docs/lighthouse-results.md` (accessibility 100 on every page, mobile performance 99 to 100, CLS 0).
- Screenshots at 360 / 768 / 1280 px in English and Bangla: `SHOTS=1 npx playwright test e2e/screenshots.spec.ts` (saved to `docs/screenshots/`, git-ignored). The run fails on any sideways scrolling; none was found.
- Storefront e2e now: `01` store flows (catalogue, out-of-stock alternatives, OTP sign-up and COD order, prescription order), `02` Bangla switch and no clipped text, `03` placeholders, `04` contact and tracking, `05` SEO, `06` editable storefront, `07` motion on and reduced motion (drawer focus trap, no layout change), `08` medicine request with OTP and delivery zones (area charge and time, no-delivery fallback with the pickup choice).
- Keyboard: every control is a native button, link or input with a label; focus is visible (2 px brand outline); the drawer traps focus and Escape closes it; medicine tabs use arrow keys.
- Not built (decision for the owner): sorting the medicine list (needs an additive `sort` parameter in the API), a wishlist, a blog, a newsletter pop-up, the other nine home variants.

## POS, catalogue and prices: Parts 1 and 2 (stock entry from the catalogue, suggested price)

- **Already there, kept:** the POS search lists a catalogue match without stock once, greyed as "Out of stock", with no Add buttons and the existing "Similar products" (alternatives level 1 and 2, then 3 information only). **Added:** `GET /api/pos/suggested` (stocked medicines sold most often in the last 30 days, then recently received) shown when nothing is typed; the list is cleared at once when typing starts so a click can never land on a card that is about to be replaced.
- **Catalogue search** `GET /api/catalogue/search` (Admin, Manager, Pharmacist): brand, generic, strength, manufacturer (the brand / company record: the importer stores the manufacturer as a brand), barcode, typo tolerant; about 40 to 80 ms on 22,683 medicines (MariaDB, `LIKE`). Used by Goods Received (Manager / Admin, as before), Receive Stock and, for positive adjustments, as the first step before choosing one of the medicine's batches (no batch yet: link to Receive Stock). A result fills the line: pack sizes, the pack-confirmation question (unchanged), suggested price, last purchase price.
- **Add a new medicine** (`POST /api/catalogue/medicines`, also for Pharmacists): look-alikes are checked first (same name and strength, or a close spelling) and returned with HTTP 409 until the user confirms; saved with online selling off and never controlled (the flags are changed in the normal medicine screen, controlled flow untouched); the generic and the manufacturer are found by name or created; audit `medicine.created`.
- **Suggested price** = the catalogue selling price, never above the catalogue MRP (an MRP of 0 means no cap); shown per tablet, strip and box (price per unit times the pack size). Setting `round_prices_to_taka` (Admin, default OFF) rounds the strip and box figures to whole taka; the per-tablet price is never rounded (rounding 1.20 per tablet would destroy it).
- **MRP cap** (Admin setting `enforce_mrp_cap`, default ON): a selling price above the catalogue MRP needs a Manager or Admin and a reason; audit `price.above_mrp` with MRP, price and reason. A Pharmacist gets a field error.
- **Batch prices:** each batch stores `mrp` and `selling_price` (per smallest unit) from the stock line (default the catalogue values). The POS keeps selling at the medicine's current price, so no sale or money rule changed. "Make this the current selling price" (Manager / Admin) changes `medicines.selling_price` with audit `medicine.price_changed` (old and new); past sales keep their own `unit_price`.
- **Purchase price** is prefilled from the last delivery of the chosen supplier (Goods Received) or the last batch; the margin (amount and percent per unit) is live and a selling price below the purchase price shows a warning (it does not block).
- Tests: `CatalogueStockEntryTest` (12), admin e2e `18-stock-entry`; the other e2e specs were adapted to the new search box and the "often sold" list.

## e2e runs remove their build cache

`npm run e2e` (admin and storefront) now goes through `e2e/run.mjs`: it runs Playwright and then deletes `.next-e2e` (the Turbopack dev cache, 1 to 3 GB each) whether the run passed or failed, so it no longer piles up on the C: drive. Running `npx playwright test` directly skips the cleanup. The next run rebuilds the cache (a slower first page load).

## Cleanup of unneeded files (2026-11-22)

Safety tag `cleanup-before`; every removal is a separate commit and recoverable from git history (`git show cleanup-before:<path>`). Removed: an empty stray file (`e2e_dummy`) and an unneeded `.gitkeep`; `docs/template-backup/` (copies of the original PharmaLy template pages, which the older entries in this file refer to: they are now only in git history); two one-off Bangla helper scripts (`tools/bangla/wrap_php.py`, `wrap_tsx.py`); six unused template helpers in `admin/src/lib/utils.ts` and the unused `RequestBadge`; the unused `VITE_APP_NAME` key of `api/.env.example`; regenerable output (`.next` of both apps, tsbuildinfo files, PHPUnit cache, generated screenshots and Lighthouse reports, 1.35 GB). `Media/` (licensed stock photos) is no longer tracked by git (the files stay on disk, `Media/` and `Fonts/` are git-ignored); it is still in the older history, which was not rewritten. Kept on purpose: `docs/build-plan.md`, `laravel/pail`, `BROADCAST_CONNECTION`, `BCRYPT_ROUNDS`. Full list and reasons: docs/cleanup-report.md.

## POS, catalogue and descriptions: Part 3 (generic monographs)

- **Data:** `generic_monographs` (one per generic, shared by every brand): ten sections (overview, indications, dosage and administration, contraindications, warnings and precautions, side effects, drug interactions, pregnancy and lactation, overdose, storage), each in English and Bangla as cleaned rich text (`SafeHtml`), plus `source`, `source_url`, `retrieved_at`, `licence_note`, `notice`, `status` (draft / reviewed), edited and reviewed by and when. `generic_components` links a combination generic ("A + B + C") to the generic of each component. Brand-level optional texts on the medicine: `short_description`, `pack_details`, `storage_note`.
- **Review rules:** only an Admin or a Pharmacist edits, reviews, bulk-reviews or imports (a Manager can read the queue). A new text is a draft; a real change of any section in either language sets it back to draft and clears the reviewer; the same text saved again is not a change; a text with no English section cannot be reviewed. Audit entries (`monograph.edited`, `.drafted`, `.reviewed`) name the sections that changed, never the text.
- **Storefront:** facts from the catalogue (manufacturer, pack details, packs and prices, other brands of the same generic with strengths, packs and prices) are always shown; the description sections (and the brand short description and storage note, which only make sense with them) appear **only when the monograph is reviewed**. Without one the page says "Ask the pharmacist" with the Call and WhatsApp buttons. A combination uses its own reviewed text, otherwise the reviewed texts of its components. Bangla where it exists, English otherwise. Layout: accessible tabs (arrow keys), the note "General information, not a substitute for advice from a doctor or pharmacist". The page keeps its SEO: the meta description and the Product structured data use the reviewed overview when there is one.
- **Gate unchanged:** a medicine held by the catalogue review gate is still a 404 online and a controlled one still has its shop-only page without description, price or packs; "other brands" never lists held or controlled medicines. The monograph screen shows the existing gate banner and tells the Admin why imported medicines are not visible yet.
- **openFDA drafts** (`monograph:import-openfda`, and the admin button): dry run unless `--apply` (and `--user=<Admin or Pharmacist e-mail>`); only single generics (no "A + B"), only those with no text or an unedited openFDA draft (a hand-edited or reviewed text is never overwritten); one request at a time with a pause (`OPENFDA_DELAY_MS`, default 1.1 s) and at most 30 generics a run; the web route is throttled to 6 runs a minute; nothing is translated or paraphrased (label text is escaped and split into paragraphs; very long sections are shortened with a pointer to the source); every result is a draft with the source, date, licence note and the notice that US labels can differ from Bangladesh practice. Never called from the storefront or from POS requests. Tests use saved fixtures with `Http::preventStrayRequests()`.
- **openFDA terms (read 2026-11-22, docs/licences.md):** content is public domain (CC0 1.0), commercial use allowed, attribution requested ("Data provided by the U.S. Food and Drug Administration (https://open.fda.gov)"), disclaimer "Do not rely on openFDA to make decisions regarding medical care"; labels may not match currently distributed products. The pages read did not state the rate limits or list the label fields: the importer is deliberately slow and tolerant of missing fields; check the limits before large runs.
- **Queue and coverage:** filters (none / draft / reviewed, search), "best-selling and stocked first, without a reviewed text" (sales of the last 90 days, then stock), bulk "mark as reviewed". The preflight WARN `medicine descriptions` shows the percentage of stocked medicines whose generic has a reviewed text (WARN below 80%, never FAIL).
- **POS:** a "Description" link on every result opens the reviewed text for the pharmacist; a draft or no text shows only the state.

## POS, catalogue and descriptions: Part 4 (photos without scraping)

**Rule: medicine photos must be taken by the shop or supplied with permission.** Nothing is scraped or downloaded: not from Google or Google Images, not from Medex or any other site, and no code in this project fetches pictures from the web. Reason: pictures of packs are copyrighted and often carry a manufacturer's trademark; copying them without permission is a legal risk for the shop (a lawyer should confirm for any source), and a photo from a search is often the wrong strength or pack. Until a photo exists the online store draws a neutral picture for the dosage form.

- **Photo at receiving:** Receive Stock and every Goods Received line show an optional "Add a photo" step for a medicine without one (Admin and Manager, the roles that may upload). It has a "Take a photo" button (a file input with `capture="environment"`, so a phone opens its camera) and "Choose a file". Same checks and resizing as every photo (content check, 5 MB, 100 to 8000 pixels, redrawn as JPEG). A problem only shows a message ("receiving is not affected"): the step never blocks receiving.
- **Photos missing report** (`GET /api/medicine-images/missing`, Inventory > Photos missing): active medicines without a photo, those with stock first, then by sales of the last 90 days; search, "only in stock"; "Add a photo" per row; a link to the bulk attach tool (which links back).
- **Bulk attach now needs a "Source and permission" note** (at least 5 characters), kept in the audit log with the action. Changed API contract: `source_note` is required on `POST /api/medicine-images/bulk/apply`.
- **Manufacturer / distributor pictures** (optional, documented): `php artisan medicine:images-import <folder> [--csv=map.csv] [--replace] [--apply --source="who gave them and under what permission" --user=<Admin or Manager e-mail>]`. It reads a local folder only (no download), matches by an optional CSV (`file` plus `medicine_id` or `barcode`) and otherwise by file name (barcode, or name with strength) as in the bulk tool; only a single clear match is attached; dry run by default; the source note (at least 10 characters) is required to save and is written, with the counts, to the audit log (`medicine_image.import`). Keep the permission itself (an e-mail or letter) with the shop's records.
- Placeholders by dosage form stay for everything else; controlled medicines never show a photo online (unchanged).

## Storefront assets (Part 0 of storefront-assets-redesign)

- **Brand library:** `tools/media/optimise.mjs` turns the owner's `Media/` photos into AVIF / WebP at 640 / 1280 / 1920 px plus a tiny blur placeholder, and writes `api/resources/brand-images.json` and `brand-animations.json`. A picture in a section can be an uploaded image or a `brand:<slug>` reference; `BrandImages` resolves it. Admin's picture field has a "brand library" chooser. Originals are never shipped.
- **New section types:** `promo_banner` (repeatable), `callouts` and `form_tiles` (once each), edited in Storefront > Home. The animation for the empty cart and order confirmation is a theme field (Admin only; "none" shows a plain drawing).
- **Fonts:** Hidophin for Latin headings and brand only (two weights, Bold preloaded); body stays Montserrat, Bangla stays Hind Siliguri. Licence needs owner confirmation (docs/licences.md).
- No stock, money, controlled-drug, prescription or delivery rule was changed.

## Storefront redesign: defaults chosen (Part 6)

- **Manufacturer filter = brand filter.** The medicines table has no manufacturer column; manufacturers are stored as brands. No new column.
- **Sort:** `sort=relevance|name|price_asc|price_desc|newest` on `GET /api/store/products`. In-stock items always come first. Price sort is by price per smallest unit.
- **Tracking stays order number + phone** (rate limited, signed invoice links). Phone-OTP tracking and OTP-only sign-in are not built: they need a real SMS gateway to be meaningful and the fake driver only logs codes. Safe default, easy to add later behind `MessageProvider`.
- **Saved cart for signed-in customers is not built**; the cart stays in the browser. It would change nothing about stock or money, so it is queued in docs/remaining-work.md.
- **Analytics:** none installed; if one is added later it must load only after consent.
- **Structured data:** the home page emits `Pharmacy` JSON-LD from shop settings only (name, address, phone, e-mail, logo, map, licence, social). Nothing is invented: empty fields are left out; no ratings or reviews.

## Audit and dead-code pass (2026-11-22)

- Kept on purpose although knip lists them: Playwright specs, the two fontsource packages (read by path in `layout.tsx`), shadcn building blocks, and exports used only inside their own file. Unused English i18n keys were not removed because some keys are built dynamically.
- No safety code was removed or flagged as unused (pack-size confirmation, controlled checks, stock guards, audit logging, privacy scrub, rate limits, OTP).


## Public Medicine directory (2026-11-22)

- **Separate data path, not a copy.** The directory reads the master catalogue through its own indexed, read-only queries (`MedicineDirectory`), not a duplicated table that would need syncing. New indexes (`medicines_directory_index (is_active, imported_unreviewed, name)`, `dosage_form`, `generic_name`) make A to Z lists, prefix search and the form / generic / brand filters range or ref scans (checked with EXPLAIN on the real 22,683 rows). Search is by prefix (first word starts the brand name, generic name or manufacturer), not "contains", so nothing scans the whole table; typo tolerance reuses the POS matcher only when nothing matched. Letter counts and popular generics walk one index prefix and are cached for 10 minutes.
- **Nothing is merged.** No directory code writes stock, carts, requests or inventory. A test compares the shop list, the POS search, the inventory list and the batches with the directory off and on: identical.
- **Visibility is its own rule, ordering keeps the gate.** The directory shows unreviewed catalogue medicines only through the explicit Admin switch; the shop's gate (`whereVisibleOnline`, `isBlockedOnline`) is untouched, so catalogue-only medicines can still not be ordered or requested. "Request it" appears on a directory page only for a medicine the existing rule allows (`can_request`), and in empty results only when the gate is lifted; otherwise "Ask the pharmacist" with Call and WhatsApp.
- **Defaults are the safe ones** (all recorded in `directory_*` settings): directory OFF, catalogue prices OFF (the test catalogue's licence and accuracy are unverified), "verified" OFF (pages are noindex, no directory sitemap), interim switch OFF.
- **Interim screen (decision and legal caveat).** While the official Bangladesh controlled list is not loaded, an Admin may show the unverified catalogue as information only. The screen (`api/resources/interim-screen.json`, about 170 whole-word names: narcotics, psychotropics, precursors, from the publicly known UN INCB Yellow and Green List names plus a few widely controlled opioids and stimulants) hides any medicine whose generic name (or, with no generic link, its name) contains one of them, combinations included. It was typed in by the developer, is NOT the official Bangladesh list, was NOT checked line by line against the current INCB publication, and the file says so; the Admin switch shows the same warning. It never enables ordering or requests. On the development catalogue it hides 696 of 22,683 medicines. A pharmacy lawyer should confirm that showing the catalogue this way is acceptable; replace it by loading the official list (then the gate lifts and the screen is no longer applied). Known gap: a medicine whose generic LINK points to an unscreened generic but whose typed generic name differs is not caught by the screen (the controlled list rule still catches both).
- **A medicine page is never cached by the storefront.** The first e2e run showed that a 60-second page cache would keep a medicine that just became controlled reachable by URL. Now medicine and generic pages are always fetched live (the API answers 404 at once), lists refresh within 10 seconds, the API drops its own cache the moment a medicine, generic, brand, controlled-list entry or directory setting is saved, and a controlled-list or directory change pings the storefront to drop its cached lists.
- **Public ids are the medicine ids** inside a slug (`123-napa-500-mg`); a wrong slug redirects (301) to the right one. The ids only exist in addresses; the response never carries stock or cost.
- **Shop and directory link both ways:** a stocked medicine shows "View in the shop" on its directory page; the shop page shows a link to its directory entry when the directory is on and lists it. A directory-only medicine says "Not in stock here. Ask the pharmacist" and shows in-stock alternatives of the same generic (the existing level 1 and 2 logic; none for prescription medicines, which say a pharmacist will confirm).
- **SEO:** noindex until "Directory verified"; `/sitemap.xml` is now an index (main sitemap, plus directory files of 5,000 addresses each only when the directory is on AND verified); filtered, paged and search pages are noindex; Drug and BreadcrumbList data only when indexable and only from fields we have (no price, rating or claim).
- **Interface:** reuses the Part 3 monograph tab layout (`descriptionTabs`, `TabPanels` extracted from the shop page, unchanged behaviour), Hidophin headings, brand-library hero, GSAP reveals (reduced motion respected), 360 px layout; each directory page loads 224 KB of JavaScript (limit 300). The empty A to Z letters use a dashed border, not faded text, to keep AA contrast.
- **A flaky existing test seen once** (`MedicineRequestsTest > the demand lists the most requested missing medicines`) failed in one full run and passed in every other run and alone; not caused by this work as far as can be told. Logged in docs/testing-backlog.md.

## Medicines list in catalogue mode and picture banners (2026-11-22)

- **The shop's Medicines list (`GET /api/store/products`) lists the catalogue too, but only while the public Medicine directory is switched on.** It then uses the directory's visibility rule (`MedicineDirectory::applyVisible`): controlled medicines (flag or list) and, with the interim switch, the interim-screen names stay out. Medicines the shop does not sell (unreviewed imports held by the review gate) appear as INFORMATION-ONLY rows (`catalogue_only: true`): no price, no packs, no stock claim, cannot be ordered or requested, `directory: {id, slug}` instead of a shop page. Their product page `GET /api/store/products/{id}` is still a 404, the request endpoint still refuses them (422), the gate and the controlled rule are unchanged, and they are left out of the shop sitemap. With the directory off the list is exactly as before. This is the owner's request to see the whole catalogue in the Medicines page; it changes what is LISTED, never what can be bought. Two earlier tests that asserted "never listed" were updated to "listed only as information".
- **Picture banners:** page headers (Medicines list, directory home, letters, generic and medicine pages) can show a decorative photo from the Media library (`PageHeader banner=...`, `lib/brandImages.ts`): faded in from the right, `alt=""`, the title always on the plain strip. Pictures show no product, so they make no claim. The directory hero defaults to the shelves picture (Admin can change or clear it).

## Photo home page and the search popup (2026-11-22)

- **Home page:** the hero shows a photo (cropped to fill its column, with an offset brand-colour frame), the dosage-form tiles show a picture each, and promo banners keep a fixed height whatever the photo's shape (a tall photo no longer makes a tall banner). The published home content in the development database was replaced through the editor API (hero, trust strip, form tiles with pictures, available medicines, delivery banner, prescription / request call-outs, a "Questions about a medicine?" banner, delivery strip, contact) and "Medicine directory" was added to the header menu. Pictures are the Media library photos (decorative, no product claims); the "Questions" banner text avoids any advice and says not to rely on a website for how to use a medicine.
- **Search popup:** choosing a suggestion in the home search opens a popup (`MedicineQuickView`) with tabs Description (overview), Uses (indications), Dosage, Warnings, Side effects, Overdose, Storage (those that exist) and Details (generic, strength, form, manufacturer, pack, prescription note). No medicine picture. **The text comes only from a pharmacist-reviewed description**, exactly like the product page; without one the popup says so and offers Ask the pharmacist (Call and WhatsApp). Catalogue-only medicines open from the Medicine directory data and link to their directory page. Prices are shown only for medicines in stock.
- **openFDA drafts:** drafts for Ibuprofen, Omeprazole, Esomeprazole and Amoxicillin (including an overdose section) were imported with `monograph:import-openfda --apply` (public-domain FDA labels, US practice, disclaimers kept). No FDA label was found for "Paracetamol" under that name. They stay **drafts**: a Pharmacist or Admin must review them (Inventory > Medicine descriptions) before customers see them. They were not marked reviewed automatically.
- **Bug found by the e2e and fixed:** the popup sat inside the search form and its tab buttons had no `type`, so clicking a tab submitted the search and left the page. Tab buttons are now `type="button"` and the popup is rendered outside the form; the spec checks the page does not navigate.


## Client demo on the owner's Windows PC (2026-11-23, docs/demo-windows.md)

- **One origin, path-based, one local proxy.** A free quick tunnel gives ONE random address, so everything sits behind Caddy on `127.0.0.1:8080`: `/` storefront, `/admin` admin (Next.js `basePath` from `NEXT_PUBLIC_BASE_PATH`, empty by default so normal use is unchanged), `/api`, `/sanctum`, `/health`, `/up` Laravel, `/storage` the demo's public uploads. Alternatives considered: sub-domains (a quick tunnel has only one host name) and a second tunnel per app (two random addresses that would have to learn each other's). Path-based needed small changes: admin hard redirects, raw links and `<img>` sources go through `withBase`; the storefront's absolute address is read at run time (`SITE_URL`) because the tunnel address is only known at start-up; the API has `/api/health`.
- **Caddy, php-cgi, own copy of the code.** Caddy for Windows (one binary, free, reverse proxy, `php_fastcgi`). PHP runs through four `php-cgi` workers on 9101 to 9104 (one `php-cgi` serves one request at a time on Windows). The demo builds from its OWN copy of api, admin and storefront in `deploy/demo/data/release` (robocopy; node_modules, vendor, build output, storage and env files are never copied or deleted), so `composer install --no-dev` and `npm ci` never disturb the development vendor and node_modules or the dev servers on 3000, 3001 and 8000. The copy has only the demo `.env`, so it cannot fall back to the development env file.
- **Pinned, checksummed downloads:** Caddy 2.11.9 (SHA-512 from the release's checksum file) and cloudflared 2026.11.1 (SHA-256 from the release notes); a mismatch deletes the file and stops.
- **The gate is a cookie set after basic auth on `/__gate`**, not basic auth everywhere: the storefront sends `Authorization: Bearer` on its own API calls, which basic auth on every path rejects. Bug found by the first real tunnel test and fixed: Caddy runs `redir` and `header` BEFORE `basic_auth` whatever the order written, so `/__gate` first handed out the cookie to anyone; the three steps now sit in a `route` block, and a test proves no password and a wrong password give 401 and no cookie. A `redir /path 302` also reads the path as a matcher: the redirects use `redir * /path 302`. The cookie token and the password hash are generated at setup and live only in git-ignored files.
- **Sanctum "stateful" only for the admin's pages.** With one address, cookie login (and CSRF) would apply to the storefront's API calls too (customer login failed with "CSRF token mismatch"). `SANCTUM_STATEFUL_DOMAINS` entries are `host/admin`; Sanctum matches the referring page, so only pages under `/admin` use the cookie login. Tested.
- **Demo mode is a hard switch (`DEMO_MODE=true`).** Fake drivers forced and credentials blanked; outbound HTTP to anything but this PC throws; real-data commands (`medicine:import`, `medicine:seed-bulk`, `medicine:images-import`, `sms:test`, `monograph:import-openfda`, `pos:demo`) refuse; the HTTP guard refuses real phone numbers (accepted: `01[3-9]00000` plus three digits, in any field named phone, mobile or whatsapp), prescription uploads and catalogue imports; the app refuses to start with demo mode on and a database not called `*_demo`; `demo:seed` and `demo:reset` refuse without both. Uploads are wiped on reset only inside `deploy/demo/data/`. Real phone rejection is by pattern, not by a list of real numbers: it keeps a real number out of the demo, it does not prove a number is fake.
- **Real security rules stay on in the demo:** the login limit (10 a minute per address) is NOT relaxed; the e2e run reuses tokens to stay under it. A client who types a wrong password many times will see 429 for a minute.
- **Fake data:** `demo:seed` builds 167 invented medicines (made-up brand words, real generic names), batches (some near expiry, one expired, about 10 % without stock), 30 fake customers, 40 orders in six statuses (pending, confirmed, packed, shipped, delivered, cancelled; no "on hold": that needs a prescription upload, which is off), 28 POS sales, sample delivery zones, 10 reviewed generic texts marked DEMO TEXT, the directory on (prices on because they are invented, not verified), a published storefront, and a user per role with generated passwords written to an untracked file and reused by every reset. It goes through StockService, SaleService and OrderService, never writes stock directly, and does not load a controlled list (one demo medicine is flagged controlled to show the counter flow).
- **Reset:** `demo:reset` wipes uploads and the database (`migrate:fresh` on MariaDB; row deletes on SQLite for the tests) and seeds again; a nightly run at 04:00; an Admin-only button exists only in demo mode. The queue worker and scheduler run inside a restart loop (the worker died when a reset dropped its tables).
- **Process model:** hidden processes started with a Windows process, so closing the window does not stop the demo; `stop-demo.ps1` stops only what the demo recorded plus leftovers on its own ports that clearly belong to it. Task Scheduler at logon was not added (an extra moving part; the owner starts the demo on purpose).
- **Not done / limits:** PSScriptAnalyzer could not be run in the build session (installing or loading it was refused by the tool's safety rules): the scripts pass the PowerShell parser and a settings file is provided. Quick-tunnel addresses change on every start and have no uptime promise. The Bangla client page is a draft for a Bangla speaker to review. Cloudflare Access and a named tunnel are documented, not tested (they need a domain).

## Slimming down (2026-11-23, docs/slim-report.md)

- **Rule followed:** no behaviour change. Anything that would change behaviour is listed under "needs my decision" in docs/slim-report.md instead of being done: stripping mPDF's Chinese, Japanese and Korean fonts (about 50 MB; a PDF containing such text would change), removing the WebP duplicates of the brand pictures (older browsers), subsetting or converting the Hind Siliguri TTF files (no WOFF2 tool here, the font licence for modified versions was not re-checked), and rewriting git history (45.7 MB of the 54 MB pack are the Media photos committed once in `ce2d544` and untracked in `1c0f14e`).
- **Regenerable output removed:** the `.next` folders of both apps (no dev server was running), `docs/lighthouse`, tsbuildinfo and PHPUnit caches, the demo's `.next/cache` folders and `caddy.zip` (setup unpacks the zip and deletes it; each build now drops its `.next/cache`). `npm run e2e` already removes `.next-e2e`.
- **Dependencies:** depcheck and knip found nothing to remove: the admin has no unused package; the storefront's two fontsource packages are read by file path in `layout.tsx` (a false positive). The npm packages were already split correctly between dependencies and devDependencies. `laravel/tinker` moved to `require-dev` (a tool; the lock file changed only by its content hash through `composer update --lock`); `dompdf` and `mpdf` are both used (reports and invoices) and stay. JS per page is unchanged (the storefront stays at 222 to 224 KB on its main pages).
- **Hidophin as WOFF2 only** (the two `.woff` fallback files and their `@font-face` lines removed; every browser that can show the page reads WOFF2). **Admin receipt font URL** now goes through `withBase`, so it also works when the admin is served under `/admin` (found while checking the font files).
- **Backups:** `config/backup.php` has a tiered retention rule (7 daily, 4 weekly, 3 monthly, env `BACKUP_KEEP_DAILY/WEEKLY/MONTHLY`), `php artisan backup:prune` is a DRY RUN that only reports unless `--apply` is given, and `backup:run --tiered` also reports it. `backup:run`'s own default behaviour (keep the newest 14) is unchanged. Tested. The prune was NOT run. The compressed copies of the dumps in `C:\Users\Rocky\Backups\pharmaflow` were not made: writing there was refused by the tool's safety rules; nothing in that folder was touched.
- **Repository guard:** `tools/deploy/check-large-files.mjs` fails on any staged file over 1 MB that is not on its allowlist (empty: every tracked file is under 1 MB); `.githooks/pre-commit` runs it and `core.hooksPath` is set to `.githooks` in this clone (`git config core.hooksPath .githooks` in another clone; or run `node tools/deploy/check-large-files.mjs --all` in CI). `.gitignore` also covers `dist/` and `.next-dist/`.
- **Deployable package:** `tools/package/build-dist.ps1` builds `dist\` (api without dev packages and tests, admin and storefront as Next.js `output: "standalone"`, switched on only by `NEXT_OUTPUT=standalone`, so normal builds are unchanged); `tools/package/smoke-dist.ps1` starts it from `dist\` on spare ports (8921, 3921, 3922) against a throwaway database `pharmaflow_pkg_demo` (never the development database), runs 4 browser and API smoke tests (including the invoice PDF and the PDF and Excel report exports) and removes everything it made. The web apps bake the API address in at build time, so build the package for its target (`-ApiProxyTarget`).
- **Lighthouse A/B:** after the changes the pages scored list 88, directory 84, directory medicine 81, product 100, home 86 and checkout 89 (mobile, simulated throttling, accessibility, best practices and SEO 100 everywhere; checkout SEO 63 on purpose). The code exactly as it was at the tag `slim-before` scored list 78, directory 73 and checkout 99 on the same PC the same hour: the simulated score swings by about 10 points from run to run, so the slim changes made no measurable difference (and the pages are about 20 KiB lighter). The scores are lower than the 100s of docs/audit-report.md because of work done after that audit (picture banners, the photo home page); the real (observed) LCP is about 0.3 s on every page.

## Line endings (2026-12-01)

- **Cause:** git stored every text file with LF, but 26 working files had CRLF. This clone hid them (`core.autocrlf=true` plus the stat cache); a tool or machine without that setting showed them as modified with no real change.
- **Fix:** the root `.gitattributes` now says `* text=auto eol=lf` (the same rule `api/.gitattributes` already had), keeps the LF rule for the git hooks and marks pictures, fonts, PDF, XLSX and ZIP files as binary. `git add --renormalize .` changed no file content (only `.gitattributes`); the 26 files were converted to LF on disk and compared byte for byte with the index.
- The Bangla export still writes CRLF CSV (the CSV standard); git stores it as LF and `tools/bangla` reads both. Checked: Bangla tool tests, the large-file guard (staged and all files) and the two converted e2e spec files.

## Medicine pictures: provenance, open licences, ZIP import (2026-12-01)

- **One table, three states.** `medicine_images` gained source, source address, author, licence (code, name, address), attribution line, retrieved date, status, approver, perceptual hash, private original, formats, confidence, match note, the dosage form / strength an illustration may show, batch and "replaced" link; `medicine_id` is no longer unique and may be empty (generic illustration). Photos that existed stay approved (staff uploaded them and they were public). New rows default to **pending**. One approved picture per medicine (and per generic + form + strength); approving another sets the old one aside and remembers it so an undo restores it.
- **Staff uploads stay approved at once** (single upload, receiving step, bulk attach with preview, folder import): a person chose the medicine and gave the source note. The rule "unconfirmed is never public" is about matches made by software: fetched and ZIP-imported pictures are pending (ZIP "approve all matched" covers only exact preview matches; hand-paired ones wait).
- **Formats:** the existing PHP pipeline (not the Node script, which is only for the brand photos) now also writes WebP and AVIF at the same widths (GD supports both here; a format missing on a server is simply not offered) and keeps the original privately. Everything is re-encoded, which removes metadata and anything hidden.
- **DailyMed is off by default.** The prompt calls its images public domain; the official pages say nothing of the kind (docs/licences.md), and the allowlist rule refuses unknown licences. Safe default: not queried at all unless an Admin records a legal clearance; then pending, generic-level only, labelled US.
- **Strict matching.** "High" needs the generic (or a known synonym such as acetaminophen), exactly one strength and form, and a catalogue medicine with both; "medium" is the generic alone. Refused: generic not named, another catalogue ingredient, anything on the controlled list or the interim screen (a real "paracetamol" search returns hydrocodone combinations), combinations, a strength or bare number no medicine of the generic has, several strengths or forms. A brand is linked only for a "high" match that names exactly one brand; otherwise the picture is a generic illustration. Controlled medicines and screened generics are never searched for.
- **Generic illustrations** are shown only on a product page (never in lists, where there is no room for the label), only for the same dosage-form kind (and strength, if the picture names one), always labelled "Illustrative picture ... may look different"; a medicine's own approved photo wins. Controlled medicines still show no picture at all.
- **Placeholders** are twelve inline SVG drawings made for this project (accent in the shop's brand colour). "Editable from the brand library": an Admin may replace any kind with a brand-library or uploaded picture (setting, audited, served in the store config).
- **ZIP safety:** entries are read from the archive (never unpacked under their names), read with a hard byte cap whatever the header says, at most 500 files, 15 MB each, 400 MB unpacked; types are decided by content; a CSV that names a medicine we do not have is never replaced by a guess from the file name; a manifest licence text naming NC / ND / all rights reserved / fair use refuses the file, and CC BY / BY-SA need the Admin switch and an author.
- **The contact** in the fetch User-Agent is empty by default and nothing is sent until the Admin enters one; the User-Agent carries no shop or project name. No live fetch against the catalogue was run while building: only one public search was made to record the real answer used as a test fixture.
- **The demo** refuses the fetch (command and button) and the ZIP import.

## Image worker (tools/image-worker, 2026-12-01, docs/image-worker.md)

- **Node, not Python:** it reuses sharp (the same library and encode loop as `tools/media/optimise.mjs`), the repository already needs Node, and Node 22.13+ has SQLite built in. Dependencies, pinned: sharp (Apache-2.0; its libvips binaries are LGPL-3.0, dynamically loaded), read-excel-file, write-excel-file and fflate (MIT). Their indirect packages are MIT, Apache-2.0, ISC, 0BSD or BlueOak-1.0.0. `npm audit`: none.
- **Only the listed address is fetched:** there is no search, crawl or HTML parsing at all. Allowlist of exact hosts (empty by default); Google, other search engines and Medex are refused even if listed. SSRF: every address of the host's DNS answer must be public (Node `BlockList`: private, loopback, link-local, CGNAT, reserved, IPv4-in-IPv6), the connection is pinned to the checked address (no DNS rebinding), redirects (at most 3) are checked the same way. robots.txt is obeyed; an unreadable robots.txt means nothing from that host.
- **The ZIP holds one WebP per row** (the largest, up to 1920 px) plus `manifest.csv`, which is what the PharmaFlow importer reads (it does not read AVIF); the other sizes and AVIF copies are in `outbox/.../images/`. A real output ZIP is kept as a test fixture so the layout and the importer cannot drift apart.
- **Duplicates** by content hash and a perceptual hash (the same idea as PHP's, not bit-identical). **Resume:** an unfinished sheet (same file content) continues in the same output folder; rows already ok or refused for their content are not downloaded again.
- **The upload page is off** unless run on purpose; it binds 127.0.0.1, needs a 32+ character token, refuses other Host names, cross-site posts (custom header), other file types and large uploads. No outside notifications: `last-run.txt` and logs only.
- **Not tested on Ubuntu:** the install script and systemd units were only syntax-checked on Windows (`bash -n`); no Linux machine was available.

## Saved cart for signed-in customers (2026-12-01)

- The cart stays in the browser; for a signed-in customer it is also saved (`store_cart_items`: account, medicine, pack, quantity only). Prices, limits and "can it be bought" are computed on every read with the shop's rules; nothing is reserved and checkout is unchanged. Controlled / review-held medicines are never kept; unavailable lines stay in the list, marked, and are left out of totals and checkout.
- **Privacy:** a cart shows what someone was looking for. Signing out empties the browser's copy (shared devices); a different account on the same browser never receives another account's lines; lines untouched for 90 days are deleted when the cart is next read. Deleting an account removes its cart (foreign key). The privacy scrub was not changed.
- Signing in merges a guest cart (larger quantity wins, never adds up); changes made while the server was unreachable are sent at the next sign-in.

## Courier and payment drivers: tests, status label, webhooks (2026-12-01)

- **Test answers are shaped from the public docs or from what the drivers expect, not recorded:** there are no sandbox accounts. Fixtures in `api/tests/Fixtures/gateways/` say so. RSA keys for the Nagad and bKash tests are generated at run time; no key is stored in the repository.
- **"Unverified until sandbox-tested":** every gateway and courier shows it in Settings > Business (Admin) until its key is added to `store.verified_drivers` after a documented sandbox run.
- **Webhooks only where public documentation exists:** bKash (developer.bka.sh "Instant Payment Notification", signature per AWS SNS documentation) and SSLCommerz (developer.sslcommerz.com IPN, which gives no signature rules: confirmed with their validation API, plus the documented source address). Both off by default and forced off in the demo. **Money default:** bKash notices change nothing on the order (they carry no payment id our check needs); a person confirms. SSLCommerz can mark an order paid only through the same validation-API check the browser callback already used (the code now shared in `PaymentRecorder`). Replays: unique (provider, event id) in `webhook_events`.
- Owner decisions: whether a bKash notice should ever mark an order paid by itself (needs their sandbox and the accountant); behind a proxy, set the real client address before using the SSLCommerz address check.

## SMS connector template, alerts, backup verification, MySQL 8 readiness (2026-12-01)

- **SMS (docs/sms-connector.md):** added `HttpSmsGateway` (retry rules), `ReportsDelivery` with the route `/api/webhooks/sms/delivery` (404 until the configured gateway takes reports; before this nothing could receive one) and an unregistered, tested `TemplateSmsGateway` with an invented format. No provider chosen or called; `GatewayManager::GATEWAYS` stays empty.
- **Alerts** are log + e-mail through Laravel's mailer (fake by default); a dead scheduler can only be seen from outside (`/health` or the heartbeat with an uptime service). `GET /health` is unchanged; the details are a separate, token-protected address, off by default.
- **backup:verify** needs, on MySQL, an account that may create and drop `pharmaflow_verify_%` (the app's own account usually may not: set `BACKUP_VERIFY_USER`). It never restores into the shop database. `backup:run` now also fails (instead of reporting success) if the zip cannot be written.
- **MySQL 8:** not installed here (XAMPP has MariaDB 10.4), so nothing was run on MySQL 8. The only dialect-specific SQL is the controlled-register trigger migration (sqlite and MySQL / MariaDB branches). MySQL 8 with the binary log on refuses triggers from a normal account (error 1419) unless `log_bin_trust_function_creators=1`: the migration now says so and removes its new empty table so it can be re-run. `tools/db/check-mysql.sh` runs migrate / reset / migrate, the trigger count, the whole test suite and a mysqldump backup + `backup:verify` on any server you give it, in its own throwaway database. **Untested on MySQL 8:** everything, in particular `ONLY_FULL_GROUP_BY` differences from MariaDB, reserved words, the trigger privilege and `mysqldump` 8.
- **Demo kit:** all demo and package PowerShell scripts parse without errors. PSScriptAnalyzer is not installed on this PC (installing it was refused earlier by the session's safety rules), so it was not run. The demo was not rebuilt. Demo mode also forces both payment webhooks off.

## Storefront first screen on phones (2026-12-01, numbers in docs/lighthouse-results.md)

- All measured pages now score 93 to 98 on phones (before 82 to 97); accessibility, best practices and SEO unchanged.
- **Animation:** GSAP loads on the first scroll / tap / key press or 4 s after load. If it arrives after the visitor has already seen content, that content is left as it is (no hide-and-fade). The home hero's entrance is the same fade done in CSS; it now plays on every visit to the home page (before: once per browser session).
- The Bangla word on the language button uses the device's Bangla font (Noto Sans Bengali / Nirmala UI) instead of Hind Siliguri: one word looks slightly different on some devices.

## Bangla on more admin screens (2026-12-01)

- The admin's Bangla dictionary holds only approved texts (101 entries). 48 places showed one of those texts in plain English because the screen never looked it up: the headings of about 30 back-office pages (a shared list page, report page and stat card now translate their titles), totals, "Paid", "Sign Out" and similar. They now use it. **No Bangla was written or changed**; every other text stays English until a reviewer returns `docs/bangla-review.csv`, which was regenerated (330 with Bangla, 1,231 English only; machine drafts stay in their own column that nothing reads).

## Database checks and test portability (2026-12-01)

- `tools/db/check-mysql.sh` was run against this PC's MariaDB 10.4: see the result in docs/progress.md. Running it found that `phpunit.xml` forces SQLite, so the script now makes a temporary test configuration that forces its own throwaway database (named `..._demo`, so the demo-mode tests, which refuse other names, can run). Two tests depended on SQLite and were made portable without changing what they check: the settings-audit test now makes the audit write fail with a model event (dropping the table silently ends a MySQL transaction), and the go-live preflight test sets its own database account.

## Saved cart race found by the final tests (2026-12-01)

The first full storefront run of the final check failed at sign-up with an empty checkout. Cause: the reply to "read the saved cart" replaced the browser's cart even if the customer had added something while it was on its way. Fix: changes made during the request win and are then saved; a different account's leftover cart is dropped before asking. The e2e test delays the reply on purpose. Lesson: that run had passed twice before, so it only shows with unlucky timing.

## Security patch (2026-12-01)

`composer audit` reported five Symfony advisories (http-kernel, mailer, routing, published 2026-11-25). Only those packages and their direct needs were updated (patch versions); tests and audit clean afterwards.

