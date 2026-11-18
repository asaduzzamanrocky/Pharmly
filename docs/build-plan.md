# PharmaFlow — Complete Build Plan (Parts A–F)

This is the source of truth for the remaining work. Read CLAUDE.md, AGENTS.md and
docs/decisions.md first. Work through the parts **in order**, skipping steps marked
✅ DONE. Commit after each step. Update AGENTS.md checklists, docs/api.md and
docs/decisions.md as you go.

## Working mode

- **Build mode (Parts A–E):** do not write new tests yet. Check syntax only
  (`php -l` on changed PHP files; `npx tsc --noEmit` in `/admin` and `/storefront`
  at the end of each Part, fixing errors before moving on). Running the existing
  test suite as a quick regression check is allowed.
- Add every skipped test to `docs/testing-backlog.md`.
- List removed template features in docs/decisions.md (originals in `docs/template-backup/`).
- **Never** call real paid services, send real messages or take real payments.
  Build behind interfaces with a fake/sandbox driver as default; real drivers only
  via `.env` (keys empty in `.env.example`).
- **Ask the owner before:** deleting real data, changing the stack, adding a paid
  service or new framework, or anything touching real money.
- If a decision is needed, choose the safest reasonable option, note it under
  **"Decisions for the owner"** in docs/decisions.md, and continue.
- If you stop for any reason, write the next step at the top of AGENTS.md section 9.

Stack reminder: Laravel API (`/api`), Next.js admin (`/admin`, port 3000), Next.js
storefront (`/storefront`, port 3001). **No WordPress.**

---

## Part A — Finish Phase 2

1. ✅ DONE — VAT mode (`prices_include_vat`, `tax_invoice_enabled`, shared `Vat` calculator).
2. **POS discount.** Settings `max_discount_percent` (default 10) and
   `default_reorder_level` (default 10, prefilled on new medicines). Cart discount as
   amount or %, capped by the setting; Manager/Admin can override. Store on the sale,
   show on receipt, keep VAT correct after discount (use the `Vat` calculator).
3. **Medicine import.** `php artisan medicine:import {file.csv} {--dry-run}` with a
   column-mapping file. Match on brand + strength + dosage form + manufacturer (no
   duplicates on re-run). Chunked reading. Summary: created / updated / skipped with
   reasons. Sample CSV in `api/database/import-samples/`.
4. **Bulk seeder.** `php artisan medicine:seed-bulk {count}` (local only). Build, don't run.

## Part B — Phase 3: Purchasing & finance

5. **Purchase orders** per supplier: lines in box/strip/tablet; statuses draft → sent →
   partially received → received / cancelled. Connect template Purchase Orders and All
   Purchases pages.
6. **Goods received** against a PO or without one: batch no, mfg/expiry date, quantity,
   purchase price → creates batches + `purchase` stock movements; updates PO status.
   Connect template Goods Received page.
7. **Supplier returns** from a specific batch (`supplier_return` movement, reason).
   Connect template Purchase Returns page.
8. **Supplier dues** from goods received, and supplier payments (cash, bank, bKash,
   Nagad, with reference).
9. **Customer dues (baki khata):** "Due" payment at POS when a customer is selected;
   due balance, part payments, history. Show dues on the verified storefront account page.
10. **Expenses:** categories and entries (date, category, amount, method, note).
    Connect template Expenses page.
11. **Reports** (date filter + Excel/PDF export, use the `Vat` calculator):
    sales (by day, cashier, method, medicine); purchases (by supplier); stock value
    (purchase and selling price); expiry (with value); profit & loss (sales − cost of
    goods from batch purchase price − expenses, minus online refunds); VAT; controlled
    drug register (for DGDA); customer dues; supplier dues.
12. **Dashboard** on real data: today/month sales, low stock, near expiry, dues, top
    sellers, sales chart.

## Part C — Phase 4: Online store (Next.js)

✅ DONE — store API, online orders, prescriptions queue, storefront app, payment and
courier drivers (sandbox), compliance switches, OTP + separate `store_accounts`,
store search with typo tolerance, mark refunded.

Remaining notes (no action unless listed elsewhere): payment/courier drivers are
unverified until real sandbox accounts exist; keep `online_rx_enabled` off.

## Part D — Phase 5: AI agents

13. **Agent framework** in `api/app/Agents/`: base class (system prompt, tools,
    schedule); Claude API client (model + key from `.env`, fake client by default);
    `agent_tasks` table (proposed / approved / rejected / done); every call logged in
    `audit_logs` with tokens and cost; **Agent Inbox** page in admin to approve/reject.
14. **Agents** — propose only; write actions run only after human approval:
    - **Reorder** (daily): drafts POs per supplier from stock vs reorder level and sales speed.
    - **Expiry** (daily): suggests discount, return to supplier, or write-off.
    - **Prescription reader:** reads uploaded prescription image, matches catalogue,
      flags unclear items. Pharmacist always verifies.
    - **Order assistant:** for new online orders, checks stock, drafts batch picking and
      courier booking.
    - **Customer chat:** WhatsApp Cloud API + Messenger webhooks; answers stock, price,
      order status; creates pending orders. **Never gives medical or dosing advice** —
      hands health questions to a pharmacist. Fake channel driver by default.
    - **Weekly report:** plain-language summary of sales, margins, slow movers.
15. **Refill reminders:** customer opt-in; SMS/WhatsApp via `MessageProvider` (fake by default).

## Part E — Phase 6: Hardening

16. **Branches:** `branches` table; `branch_id` on batches, stock movements, sales,
    shifts, orders; users belong to a branch; stock transfers between branches with
    approval (connect template Transfers page). Existing data → "Main Branch".
17. **Staff management:** connect template Staff Members, Roles, Permissions pages to
    real users and Spatie roles; password change/reset.
18. **Security:** rate limiting on login, store and webhook endpoints; webhook signature
    checks; audit log of important actions (price changes, stock adjustments, returns,
    register entries, role changes, refunds); session timeout setting.
19. **Backups:** `php artisan backup:run` (DB dump + private storage to a configurable
    folder, keep last N); instructions for Windows Task Scheduler and Linux cron.
20. **Bangla:** i18n in admin (English/Bangla toggle), Bangla for POS, receipt, main menus.
21. **Offline:** document Option A (shop PC on the local network) in docs/setup.md as the
    current approach. A separate desktop app (NativePHP) will be a later project — do not build it now.
22. **Deployment:** `docs/deploy.md` for a small Ubuntu VPS: nginx, PHP-FPM, MySQL,
    Redis, Supervisor (queues), cron (scheduler), HTTPS; storefront on the main domain,
    admin on `admin.` subdomain; fixed server IP (needed by Nagad). `/docker` optional.

## Part F — Final testing (only after A–E)

Switch to testing mode and work through `docs/testing-backlog.md`:

1. Write missing feature tests, first for **stock, money, VAT, discounts, returns, dues,
   controlled register, permissions, store accounts/OTP, online orders, refunds, agents
   (approval required)**.
2. `php artisan test` — fix every failure (fix code, not tests, unless the test is
   wrong — say which).
3. `vendor\bin\pint` and make `pint --test` pass.
4. **MySQL check:** run migrations + full suite against XAMPP MySQL/MariaDB using
   `.env.testing`. Report trigger/permission issues and the fix (e.g.
   `log_bin_trust_function_creators`); ensure app-level append-only protection works
   without triggers. If a command hangs > 2 minutes, stop and report.
5. **Speed test:** seed 50,000 medicines; measure p95 of `/pos/search` and store search
   for 20 queries. If > 300 ms, optimise (e.g. MySQL FULLTEXT) and re-measure. Record
   numbers in docs/decisions.md.
6. `npm run build` in `/admin` and `/storefront`; fix errors.
7. **Playwright e2e** in `admin/e2e/` and `storefront/e2e/` (`npm run e2e`) on a scratch
   database: login; receive stock; POS sale (tablet/strip/box, split payment, discount);
   alternatives; controlled sale; return; shift close; PO → goods received; customer due
   + payment; storefront sign-up + OTP, browse, cart, COD checkout, prescription upload
   → admin verifies and confirms; agent inbox approval.
8. **"Before going live" checklist** in docs/deploy.md: change seeded admin password,
   delete demo data, real payment/courier/SMS keys, accountant's VAT confirmation,
   DGDA confirmation for online Rx, backups scheduled, HTTPS, fixed IP registered with Nagad.

**Final report:** summary per Part, test counts, speed-test numbers, the "Decisions for
the owner" list, and anything not finished.
