# Testing backlog

Tests that were deliberately **not written yet** while building ("syntax checks only" mode). Part F
(full testing) writes and runs them. Each item says what to prove. Existing tests were run after each
step only as a regression check.

## Status after Part F (read this first)

Written and passing (486 feature / unit tests on SQLite and on MariaDB 10.4, plus Playwright end-to-end tests):
VAT unit tests; POS discount, VAT mode and due (baki khata); purchasing (orders, goods received, supplier returns, supplier dues);
agents (approval rules, nothing changes before approval, who may decide, audit log append-only); staff, login hardening, audit log, idle
timeout and stock adjustments; reports, exports, dashboard and expenses; branches and transfers; store accounts, OTP and password reset;
online refunds, VAT mode online and store search; chat guard rails, webhook signatures and refill reminders; medicine import, seed-bulk,
pos:demo safety and backup:run.

**Not written (left on purpose, still listed below):** a populated-database migration run (branches, store accounts: needs a copy of real
data); the prescription reader and the order assistant against `Http::fake` (the AI provider client itself and the tool loop are tested); real payment and courier
sandboxes; a real MySQL restore of a backup; most screens' pixel-level behaviour (only the flows in `admin/e2e` and `storefront/e2e` are
covered); the Bangla toggle and phone-width layouts; idle timeout in the browser. They remain as the lists below.

---

## VAT mode (prices_include_vat)
- `Vat::line`: inclusive and exclusive, rates 0 / 5 / 15, odd paisa rounding; `net + tax = gross` always.
- POS sale with prices inclusive (default): total equals the sum of prices, `sale_items.line_total` is the
  net amount, `tax_amount` the VAT inside it, `sales.prices_include_vat` is true.
- Same sale with the setting off: VAT added on top (the old behaviour), flag false.
- Flipping the setting after a sale does not change that sale, its receipt data or its return refund.
- Return of an inclusive-VAT sale refunds exactly the price paid (with and without a bill discount, partial returns).
- Online order quote and order in both modes; `orders.prices_include_vat` stored; the storefront quote returns the flag.
- `PUT /settings/business` saves `prices_include_vat` and `tax_invoice_enabled` as "1"/"0".
- Receipt (admin, Playwright): title "Receipt" by default, "TAX INVOICE" when `tax_invoice_enabled`; item lines show the
  price paid in inclusive mode; the note "Prices include VAT" appears.

## Store search (typo tolerance)
- `GET /store/products?search=paracetmol` finds Paracetamol; a controlled, offline, inactive or out-of-stock medicine
  never appears even when its name is the closest match; multi-word search; very short terms (under 3 letters) do not use typo matching.

## Store accounts, OTP and password reset
- Register creates an unverified account; a shop customer with the same phone is untouched, not linked, and `me/history` says `linked:false`.
- Registering again on an unverified number replaces it and revokes its old tokens; on a verified number it is refused.
- OTP: 6 digits; valid for 5 minutes (use `Carbon::setTestNow`); the 5th wrong try burns the code even if the 6th is right;
  a code works once; a new code cancels the older one; the 4th request in 10 minutes is refused; hash only stored (no plain code in the table).
- The fake driver writes the code to the log (assert with `Log::spy()` or a log handler).
- Verify links the shop customer (same phone) and `me/history` then lists that customer's sales; a different phone stays unlinked.
- Placing an order with an unverified account: 403 `phone_not_verified`, nothing created; after verifying it works.
- Password reset: `forgot` answers the same for unknown and known numbers; reset needs the `reset` code (a `verify` code does not work);
  reset revokes old tokens, marks the phone verified, new password works, old one does not.
- Rate limits: `otp/send`, `forgot` (5 per minute) return 429 on the 6th call.
- Migration: an old `customers.password` row becomes an unverified `store_accounts` row with its addresses, orders and prescriptions moved (run against a copy of a populated database).
- Storefront (Playwright): sign-up leads to /verify; code from the log verifies; checkout banner for unverified; forgot/reset pages.

## Online refunds ("Mark refunded")
- Only an order with payment status `refund_due` can be refunded; paid-and-delivered, unpaid and already refunded orders are refused (422).
- Manager and Admin only (Pharmacist, Cashier, Delivery get 403); non-cash methods need a reference; cash does not.
- Creates exactly one `order_refunds` row for the full order total, sets payment status `refunded`; a second call is refused.
- `GET /online-orders/refunds?from=&to=` sums refunds in the shop-timezone date range and is Manager/Admin only.
- Cancel paid online order, then refund: end-to-end with the admin dialog (Playwright).

## POS discount (Part A step 2)
- Discount by amount and by percent; both together is refused; percent stored in `sales.discount_percent`.
- Cashier/Pharmacist: refused above `max_discount_percent` (422 on `discount`), allowed at exactly the cap; Manager/Admin allowed above it
  and `discount_override_by` is saved; cap 0 and cap 100 edge cases; discount over the bill total refused.
- VAT after discount, both modes, rates 0/5/15, many batches per line: sum of rows equals total; shares add up to the discount to the paisa
  (largest remainder); `sales.subtotal + tax_total = total` always.
- Return after a discounted sale refunds exactly what was paid (full and partial), receipt data stays the same after changing the setting.
- `default_reorder_level` is saved by `PUT /settings/business` (integer, 0 or more) and prefilled in the new-medicine form (Playwright).
- Receipt shows "Discount (10%)" for percent discounts; POS blocks Charge and shows the cap message for a cashier above the cap (Playwright).

## medicine:import (Part A step 3)
- Sample CSV: first run creates 4, second run creates 0 and reports them `unchanged`; changing a price in the file updates exactly that row.
- Match key: same name/strength/form/manufacturer with different case or extra spaces is one medicine; a different manufacturer is another.
- `--dry-run` writes nothing (no medicines, brands, generics, categories or units) and reports the same created/updated counts as a real run.
- Skip reasons with line numbers: missing name/strength/form, non-numeric or negative price, tax over 100, non-integer pack size,
  barcode used by another medicine, the same medicine twice in the file. A bad row never stops the rest.
- Mapping file (`--map`) with other header names; a missing required column fails with a clear message; BOM and CRLF files; quoted commas.
- Controlled => requires_prescription forced on; imported rows are `is_online` false, `reorder_level` from `default_reorder_level`, tax from `vat_rate` when blank.
- Chunking: a 2,000-row file is processed in chunks (progress lines), a failing chunk rolls back as a unit.
- Brands, generics (with drug class), categories and units are created once and reused.

## medicine:seed-bulk (Part A step 4)
- Refuses outside local/testing; `seed-bulk 2000` makes 2,000 medicines; running it again with the same seed makes 0 new ones.
- About `--stock`% have one batch and a matching `purchase` movement of 500; `--online`% are online; no controlled medicines.
- 50,000 rows finish in a reasonable time on SQLite and on MySQL (used by the Part F speed test).

## Purchase orders (Part B step 5)
- Create with lines in box/strip/tablet: `base_qty`, `unit_cost` (4 decimals) and `total` correct; a strip on a medicine with no strip pack, or the same medicine+unit twice, is a 422 with the line's field.
- Only a draft can be edited (PUT on a sent order is 422); send needs at least one item; cancel only draft/sent; no receipts.
- Permissions: Admin/Manager manage; Pharmacist can list and view but not create/send/cancel (403); Cashier/Delivery 403 on all; guests 401.
- `batches.purchase_price` migration to 4 decimals keeps old values; list search by PO number and by supplier name; status filter.
- Admin (Playwright): create a draft, edit, send, cancel; the "Receive goods" button appears only for sent / partly received.

## Goods received (Part B step 6)
- Receive without a PO: batches and `purchase` movements are created, `purchase_price` has 4 decimals, receipt total is exact, GRN number format.
- Receive against a sent PO: `received_base_qty` goes up, status `partially_received` then `received`; over-receiving a line is 422; a line from another PO / wrong medicine is 422;
  supplier mismatch, a draft / cancelled / received PO is 422.
- Expired or today's expiry date refused (also at Dhaka midnight with `Carbon::setTestNow`); duplicate batch no (existing and inside the same request) refused and nothing is saved (rollback).
- Permissions: Admin/Manager receive; Pharmacist can list and view only; Cashier/Delivery 403.
- `pos:demo --fresh` still works after a receipt of demo stock (see supplier-returns step: it must refuse when goods received refer to demo batches).
- Admin (Playwright): receive against a PO shows only the outstanding lines and the PO turns "Received"; receive without a PO.

## Supplier returns (Part B step 7)
- Return part of a batch: `qty_available` drops, one negative `supplier_return` movement references the return, credit defaults to cost x qty (4-decimal cost, rounded to paisa) and a typed credit overrides it.
- Cannot return more than is left (also with box/strip conversion), nothing changes on refusal; a reason is required; wrong supplier for a delivered batch is refused; expired batches can be returned; depleted batch refused.
- Permissions: Admin/Manager create; Pharmacist list only; others 403.
- Stock pages (Batches, Stock Levels) show the reduced quantity; the stock movement list explains it.
- `pos:demo --fresh` refuses when goods received / supplier returns refer to demo batches.

## Supplier dues and payments (Part B step 8)
- Balance = receipts - return credits - payments, to the paisa, with several receipts / returns / payments; a supplier with no activity is absent from `supplier-dues`.
- Pay part, then the rest: balance 0; paying more than owed is 422 and writes nothing; two payments at the same moment cannot overpay (lock on the supplier row).
- Non-cash payment without a reference is 422; cash needs none; future dates refused.
- Ledger running balance matches `totals()`; ordering by date then creation time; return credit appears as a negative entry.
- Permissions: Admin/Manager pay; Pharmacist can view; Cashier/Delivery 403.
- Admin (Playwright): receive goods, see the supplier owed, record a payment, balance drops.

## Customer dues (Part B step 9)
- POS: `due` without a customer is 422; cash + due, card + due, due for the whole bill; due above the bill is 422; sale total = sum of payment rows; one `charge` per sale with that sale's invoice.
- Shift totals ignore `due` sales (nothing in the drawer) but include cash / card / bKash / Nagad due payments taken during the shift; close-shift difference matches.
- Part payments: reduce the balance; paying more than owed is 422; cash without an open shift is 422 and writes nothing; non-cash needs a reference; a reused reference (also one used on a normal sale) is refused; two payments at once cannot overpay.
- Return of a sale made partly on account: due share becomes a `credit`, cash / card share refunded as before, refund total never above what was paid; return after the customer already paid part gives a negative balance.
- Dues list: search by name and phone (`+880` form), `owed=0` shows settled customers too, `total_owed` ignores negative balances.
- Permissions: Cashier can sell on account and take payments; Delivery 403; guests 401. Customer with ledger rows cannot be deleted.
- Storefront: verified + linked account sees `dues`; an unverified or unlinked account gets `dues: null`; negative balance shown as "in your favour".
- Admin (Playwright): choose customer, pay the "Due" method, see the customer in Customer Dues, take a cash payment, balance drops, receipt prints "On account".

## Expenses (Part B step 10)
- Create / update / delete an expense; amount 0 or negative, future date, unknown category and bad method are 422; `summary.total` is exact over many rows and respects every filter (dates inclusive, category, note search).
- Categories: add, rename (duplicate name refused), delete only when empty; the migration's starting list exists.
- Permissions: Admin and Manager only; Pharmacist, Cashier, Delivery get 403 on every route; guests 401.
- Expenses feed the profit & loss report by `expense_date` (see Reports step).
- Admin (Playwright): add an expense, filter by category and month, edit, delete, manage categories.

## Reports (Part B step 11)
- Fixture shop: 2 days of POS sales (several VAT rates, a discount, a split payment, one return, one sale on account), one delivered and one cancelled+refunded online order, 2 goods receipts, a supplier return, expenses. Check every report by hand-calculated numbers.
- Sales by day / cashier / method / medicine: totals equal the sum of the sales; day boundaries use Dhaka midnight (a sale at 23:30 Dhaka and one at 00:30 land on different days); returns attributed to the original sale; `due` shows in "by method" and not in the shift totals.
- Profit & loss: revenue excludes VAT in both VAT modes; COGS uses the batch's 4-decimal cost; a partial return reduces both revenue and cost by the returned share; online revenue only when delivered; delivery fee line; expenses by `expense_date`; cancelled+refunded order does not change net profit but appears in the info line.
- VAT: per-rate totals equal the sum of `tax_amount` of the rows; discounted sales use post-discount VAT; return reduces VAT; online delivered included; changing `prices_include_vat` afterwards does not change an old period.
- Stock value and expiry: expired quantity separated; value at cost = sum of qty x batch cost; the `days` filter includes expired batches; depleted batches never listed.
- Controlled register report: same rows as the register page, newest filter bounds, Dhaka times.
- Exports: `format=xlsx` opens as a valid workbook (numbers stored as numbers, header bold, totals row, notes); `format=pdf` starts with `%PDF`, wide reports are landscape, special characters (& < >) are escaped, Content-Disposition names; temp xlsx file is deleted after sending.
- Permissions: Pharmacist gets the 3 allowed reports and 403 on the rest; Cashier / Delivery 403; unknown report 404; bad `group_by`, `days` or `to` before `from` is 422; `GET /reports` only lists allowed ones.
- Admin (Playwright): each report page loads, filters change the table, Excel and PDF links download.

## Dashboard (Part B step 12)
- Per role: Admin/Manager get everything; Pharmacist gets stock, purchases, orders, recent sales but `sales`, `chart`, `top_sellers`, `dues` are null; Cashier only `recent_sales`; Delivery only `orders`; guests 401.
- Today/month totals use Dhaka days (a sale at 23:30 Dhaka belongs to that day) and subtract refunds made in the period; yesterday comparison; empty shop shows zeros without errors.
- Chart has exactly 14 entries including days without sales; top sellers net of returns; low/out/expiring counts agree with the Stock Levels and Expiry pages.
- Dues figures equal the dues reports' totals; negative customer balances are not counted as owed.
- Admin (Playwright): dashboard loads for Admin and for Cashier, with the right cards.

## Agent framework (Part D step 13)
- `propose()` makes a `proposed` task and writes an audit row; the same `dedupe_key` while one is open makes none; after a decision a new one can be made.
- Approval runs `execute()` exactly once; double approve / approve after reject is 422; a throwing `execute()` marks the task `failed` with the message and returns 422, and rolls back the action's own changes (no half-done stock changes).
- Permissions: only the agent's approver roles and Admin can approve / reject (others 403); Pharmacist can view; Cashier / Delivery 403; guests 401.
- Agents never change stock, money or orders before approval: assert stock movements, orders and purchase orders are unchanged after `run()` for every agent (the core "approval required" test).
- `AgentRunner`: tool loop stops at `max_tool_rounds`; an unknown tool name and a throwing tool give an error result, not a crash; every call writes one `agent.llm_call` audit row with prompt, tools_used, result, tokens and cost (price config applied).
- Fake model: no tools returns the prompt text; tool hint match calls the tool then reports its result; `AiProviderClient` throws a clear message without key/model and uses `Http::fake` in its own test (request shape: headers, system, tools, tool_result turn).
- `audit_logs`: update and delete throw (LogicException); logging failure never breaks the caller.
- `php artisan agents:run` runs only enabled scheduled agents; an unknown agent key fails; `agents.enabled.*` switches work; the scheduler registers the cron lines.
- Admin (Playwright): Agent Inbox lists proposals, Approve and Reject (with reason) work, "Run now" for Admin/Manager only.

## The six agents (Part D step 14) - the approval rules are the most important tests
- **For every agent: `run()` / trigger alone changes nothing** (no stock movement, no order status, no purchase order, no supplier return, no prescription status); only approval does, and rejecting leaves everything untouched.
- Reorder: candidates only at or below the reorder level; need = max(2 x level, 21 days of sales) - stock - already on order; box > strip > unit pack choice and rounding up; supplier and cost from the last delivery; no-supplier medicines go into one info task; one open task per supplier (dedupe); approval creates a DRAFT PO with the right lines and does not send it; expired stock is not counted as stock.
- Expiry: expired batch -> write-off task, approval writes one `expiry_write_off` movement; a batch changed to non-expired or empty before approval fails cleanly; 15-90 days with a delivering supplier -> return task, approval records a supplier return of the whole batch; no supplier history -> no return task; 30-day list is one info task; the 25 per kind cap; dedupe by batch.
- Prescription reader: does nothing while the setting `rx_image_to_ai_enabled` is off; with the fake model it only flags "read it yourself"; with `Http::fake` for the provider: image and PDF blocks are sent, JSON is parsed (also with surrounding text), garbage gives the "unreadable" flag, matches never include a substitute decision, controlled matches are marked; approval saves `agent_reading` and leaves the prescription `pending`.
- Order assistant: nothing for `on_hold`, for unpaid online-payment orders, or for non-pending orders; re-triggered by payment and by prescription verification; proposal lists FEFO batches (skipping expired); a shortage gives an info task and no confirm task; approval calls the normal confirm (stock taken, audit row); double approval is refused.
- Chat: health questions (English, Bangla, mixed case) get the fixed reply and a hand-off task and never reach the model; a model reply with dosing text is blocked; stock/price questions use the catalogue and never show prescription or controlled items as orderable; order status only for the verified account of the WhatsApp number (other senders and Messenger refused); `request_order` makes a proposal only, refuses prescription / controlled / out-of-stock; approval creates a pending pickup COD order, fails cleanly without a verified account; replies stored in `chat_messages`.
- Webhooks: GET handshake with the right and wrong verify token; POST with a good signature is processed, a bad / missing signature is 403 and processes nothing, no secret configured is 403 outside local/testing; parsing of real WhatsApp and Messenger payload samples (several messages, non-text, echo); more than 20 messages a minute from one sender are ignored; always 200 after processing; a failing agent does not return an error.
- Weekly report: the numbers in the text match the Sales and Profit & Loss reports for the same dates; stored as `done`; slow movers list only items in stock with no sales in 30 days.
- Triggers: placing an order / uploading a prescription still succeeds when the queue or an agent throws.
- Audit: every model call of every agent writes one `agent.llm_call` row with tokens and cost.

## Refill reminders (Part D step 15)
- Opt-in: creating a reminder without opting in or with an unverified phone is 422; opting in unverified is 422; opting out stops sending but keeps the list; a customer with no opt-in never gets a message even if a reminder row exists.
- Controlled / inactive medicines refused; the same medicine twice updates the interval; interval 6 and 366 refused; deleting another customer's reminder is 404.
- `reminders:send`: only reminders due today or earlier (Dhaka date, with `Carbon::setTestNow` around midnight); one message per customer a day even with several reminders; `next_due_date` moves by the interval and `last_sent_at` is set; a throwing provider leaves it due; message text has no dosing words; the fake provider writes to the log; audit row per customer.
- Second run the same day sends nothing.
- Storefront (Playwright): switch on, add a reminder, remove it, switch off.

## Branches (Part E step 16)
- Migration on a populated database (copy of the dev DB): every existing batch / sale / movement / shift / order / user gets the Main Branch; the new unique index works; nothing else changes (a single-shop run of the whole suite stays green).
- Isolation: a cashier in branch A cannot sell, search, see stock, expiry or batches of branch B (FEFO never picks B's batch; alternatives and POS search show A's stock only); sales and goods-received lists show only the branch's rows; the same batch number can exist in both branches.
- New rows get the branch: batch, movement (from its batch), sale, shift, goods receipt, supplier return; online orders the online branch; `online_branch_id` switch moves the store's stock source and the order assistant follows it.
- Admin: `X-Branch-Id: all` and a specific branch work; the header is ignored for a Manager / Cashier (they cannot read another branch by sending it).
- Branches API: only Admin writes; duplicate code refused; cannot switch off the main branch, the online branch, or one with stock or staff; `makeOnline` refuses an inactive branch.
- Transfers: request does not move stock; approve by the source branch's Manager and by Admin works, by the requester (non-Admin), the destination's Manager, a Pharmacist or a Manager of a third branch is 403; approval creates / tops up the destination batch with the same number, expiry and cost, writes exactly two `transfer` movements per line and the totals add up; a second approval is 422; stock sold in between makes approval fail cleanly with nothing moved; reject needs a reason; wrong-branch batch and the same batch twice are 422.
- Returns of a sale made in another branch still work (history relations ignore the branch scope); the sales detail dialog shows batches from another branch.
- Agent approvals (write-off, supplier return, confirm order) work for a batch / order of another branch than the approver's.
- Admin (Playwright): create a branch, assign staff, switch branch in the header, request and approve a transfer, stock appears in the destination.

## Staff (Part E step 17)
- Admin creates a user (weak / short / letters-only password refused, duplicate email refused); the user logs in, is told to change the password (403 `must_change_password` on other routes, `/auth/me` and `/auth/password` still work), changes it, and everything works.
- Update: role and branch change; the last active Admin cannot be demoted or switched off (422) but can when another active Admin exists; you cannot switch yourself off; Manager can list but not write (403); other roles 403.
- Switch-off: login refused with the message; an existing token / session of that user gets 403 / is deleted from `sessions`; switching back on works.
- Reset: returns a temporary password once (never logged in the audit meta), old password stops working, tokens gone, `must_change_password` set.
- Self change: wrong current password 422, same as old password 422, confirmation mismatch 422, other tokens revoked but the current one stays.
- `last_login_at` is set at login; audit rows for create / update / roles_changed / reset / password_changed with the acting user.
- `GET /roles` counts match; the capability list names only the five roles (a test that every role in `config/capabilities.php` exists).
- Admin (Playwright): create a user, log in as them, forced password change, deactivate and the login fails.

## Security (Part E step 18)
- Login throttle: the 6th wrong password for one email in a minute is 429, the 11th request from one address is 429, a different email / address is not blocked; the limit resets after a minute; staff API 601st request is 429; checkout 21st is 429; store register/login/OTP limits still apply.
- Failed login writes `auth.login_failed` (email lower-cased, no password); successful login does not.
- Audit rows exist, with the acting user and sensible meta, for each action listed in docs/api.md: change a price (only when a price really changed), adjust stock, write off, supplier return, goods received, transfer, return a sale, controlled sale, discount override, close a shift with a difference, refund an online order, supplier payment, customer payment, expense create / update / delete, settings change (only the changed keys), staff changes.
- Audit log API: Admin only (Manager 403); filters (action prefix, actor, user, Dhaka date range, text) and pagination; the model refuses update / delete and a raw `AuditLog::query()->update()` is not used anywhere.
- Idle timeout: with `Carbon::setTestNow` a session idle past the setting gets 401 `idle_timeout` and is logged out; activity within the limit refreshes it; token requests are not affected; the setting validates 5 to 1440.
- Stock adjustments: decrease below zero is 422 and nothing changes, increase raises `qty_received` too, one `adjustment` movement with reason and user, Pharmacist / Cashier 403, another branch's batch is 404, expired and depleted batches can be adjusted.
- Webhook signature tests are in the agents section; payment callbacks with a forged status stay unpaid (store payments tests).
- Admin (Playwright): an idle session returns to the login page; the audit log page lists an action and filters; adjust stock end to end.

## Backups (Part E step 19)
- `backup:run` on a sqlite file database and on MySQL (needs mysqldump): the zip holds the dump and `private/` files; an empty private folder still works; `--no-files` leaves out the files.
- Retention: with 5 existing zips and `--keep=3` only the 3 newest remain; keep is never below 1; a failed dump deletes nothing and returns failure; a missing mysqldump gives a clear message.
- The scheduler entry exists at `BACKUP_TIME` and is absent when `BACKUP_ENABLED=false`.
- A real restore of a MySQL backup into an empty database (do this once on a copy).

## Bangla admin (Part E step 20)
- Header button switches the menu, breadcrumbs and POS to Bangla and back; the choice survives a reload; blocked storage falls back to English without errors.
- A text missing from the dictionary stays in English; no raw key shown.
- Playwright: open /sales/pos in Bangla, search, add to cart, pay; layout does not overflow on a phone width.

## Added after the catalogue import and the pack-size work
- **Run the upgrade rehearsal on MySQL 8** (docs/deploy.md section 9, step 2): restore a backup of the real database into a scratch MySQL 8 database, run `migrate`, record the restore time, the migration time and the row counts before and after, then run `pharmaflow:preflight`. Done only on MariaDB 10.4.32 so far (22,683 medicines: restore 2.5 s, migrate under 1 s, counts identical, marker backfill 18.6 s); this PC has no MySQL 8 and no Docker. Also repeat the search-speed measurement (POS and storefront, p95 under 300 ms) on MySQL 8.
- **e2e for the stock adjustment dialog** (Inventory > Stock Adjustments, increase): a marked medicine asks the pack-size question, the summary step shows "You are adding ..." (and the warning colour when the total changes by more than 5 times or less than a fifth), the last Confirm saves, a decrease never asks. The server rules and the shared summary helper are tested; the screen itself has no browser test yet.
- **Bangla review**: once a reviewer returns the corrected CSV, import it, then check the POS, a receipt and the storefront in Bangla by eye (long Bangla texts can overflow buttons and the 58 mm receipt). Wire the API SMS / error messages to `api/lang/bn.json`, and wire the admin screens to `t()`, as separate tasks.

## Added with the deployment preparation
- **Run `tools/perf/search-bench.mjs` on the real VPS** and record p50 / p95 / p99 (storefront search was 479 ms p95 on the dev PC).
- **MySQL 8 rehearsal** (still pending, see above).
- **Real-browser check of the invoice PDF in Bangla on a phone** (the render was checked by eye in a desktop PDF viewer only).
- **Firewall and exposure test from outside the server** (`nmap`, `curl` checks in docs/deploy.md section 12): cannot be done from this PC.
- **Restore test of an off-server encrypted copy**: needs the real backup host.
- **A test for the heartbeat sending to a real URL** is deliberately not written (nothing here calls a real service); it is tested with `Http::fake`.
- **Nonce-based CSP** (drop `'unsafe-inline'`) for both Next.js apps.

## Seen once (2026-11-22)

- `MedicineRequestsTest > the demand lists the most requested missing medicines` failed in one full backend run (877 tests) and passed in the next full run and when run alone. Not reproduced; probably an ordering tie in the "most requested" list. Check the ordering when someone next touches that code.
