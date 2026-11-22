# Desktop / offline edition: plan (nothing is built)

Status: **plan only.** No app code exists. The supported way to keep billing alive when the internet is down is still "Option A" (the shop PC on the local network, docs/setup.md 5c). Build this only if the owner decides the shop needs a PC that works with no server at all. This file lists what that would take, what it costs, what can go wrong and what the owner must decide.

## 1. The idea in one paragraph

A Windows installer puts **NativePHP Desktop** (Laravel running inside an Electron-style shell) on the shop PC. It runs its own copy of the Laravel API with a local **SQLite** database, and shows the existing admin (Next.js, exported as static files) in the app window, talking to the local API. The cashier sells, receives stock and prints receipts with no internet. When the internet is back, the PC and the online server exchange what changed (**sync**). The online store, SMS, payments, couriers and the AI agents stay on the server; the desktop edition never talks to them directly.

## 2. What runs where

| Runs on the shop PC (offline) | Runs only on the server (online) |
|---|---|
| POS, sales, receipts, returns, cash shifts | Online store (storefront, orders, checkout, tracking) |
| Medicines (read), batches, stock movements, FEFO | Payments (bKash, Nagad, SSLCommerz), couriers |
| Customers, doctors, dues (baki khata) | SMS and OTP, WhatsApp / Messenger chat |
| Controlled drug register (append-only) | AI agents (reorder, expiry, prescription reader, chat, reports) |
| Purchases and goods received, supplier dues | Scheduled jobs for the web (reminders, backups of the server DB) |
| Expenses, reports from local data | Master catalogue import, controlled-list loading |
| Staff login against local copies of users | Staff and role administration, branch administration |
| Local backups | Off-site backup, monitoring |

Rule: anything that needs the internet or a secret (API keys, payment, SMS) is **not** in the desktop build, so the PC never holds a provider key.

## 3. Changes needed for SQLite

The API is tested on SQLite and MariaDB 10.4; production is MySQL 8. A desktop install runs SQLite, so these are the known differences to handle (each needs a test run on SQLite, most already pass because the test suite uses SQLite):

- **Database triggers** (append-only controlled drug register, no update / delete): written for MySQL / MariaDB; the SQLite versions already exist for the tests. Keep both and test them again in the packaged app.
- **FULLTEXT search** (if it is ever switched on for 50,000 medicines): not in SQLite. Use FTS5 or keep the typo-tolerant `LIKE` search; measure with 50,000 rows (`tools/perf/search-bench.mjs`).
- **Concurrency:** SQLite allows one writer. One cashier PC is fine; two PCs must not share one SQLite file (use Option A for that). Turn on WAL mode and a busy timeout.
- **JSON columns, `DECIMAL`:** SQLite stores decimals as numbers: money must stay integer paisa or strings at the edges (the code already uses `Money` helpers and decimal strings; add a test that no total loses a paisa).
- **Time:** stored in UTC, shown in Asia/Dhaka (already so). The PC clock is not trusted for expiry: see section 6 (clock).
- **Migrations:** the same migrations run on both; a `desktop` migration set may add the sync tables (section 5). No MySQL-only SQL in new migrations.
- **Queue and cache:** use the `database` queue and `file` cache drivers (no Redis).

## 4. The admin as static files calling the local API

- The admin is Next.js with Sanctum cookie auth and `/api` rewrites. For the desktop edition build it with `output: "export"` (static HTML / JS), served by the app window from local files, and point it at `http://127.0.0.1:<port>` (the local API).
- Static export has limits: no server components that fetch, no route handlers, no `rewrites`. The admin pages are client components that call `/api`, so most of it exports as is; the few server-side pieces must be checked page by page (a list in the build checklist).
- Cookies and CSRF across `file://` or a custom scheme are awkward: serve the exported files from the local PHP server too (same origin as the API, so Sanctum cookies work unchanged). This is the recommended path.
- Auth: the PC keeps a local copy of staff accounts (password hashes) synced from the server; the owner decides how long an offline login stays valid (section 12).
- Bangla and English both work offline (fonts are bundled).

## 5. Sync design

Goal: nothing sold or received on the PC is lost, nothing is double-counted, and **stock stays the sum of its movements**.

### What is synced

- **Down (server to PC):** medicines and catalogue, categories, brands, generics, prices, controlled list, customers and doctors (changed since last sync), staff users and roles, shop settings, batches and the movements the server made (online orders confirmed, purchases received at another branch, adjustments).
- **Up (PC to server):** sales and their items and payments, returns, cash shifts, stock movements made at the PC, controlled drug register rows, customer dues and due payments, purchases and goods received, expenses, audit log entries.

### How

- Every row that can be created offline gets a **UUID** (created on the PC) next to its numeric id, and an `origin` (device id). The server maps UUIDs to its own ids. A row is never "updated by overwriting": changes are **events**.
- The PC keeps an **outbox** table (event type, UUID, payload, created at, sent at). Sync sends the outbox in order, in batches, over HTTPS with a device token; each event is idempotent (re-sending the same UUID changes nothing). The server answers with its own new events since the last cursor.
- Sync runs when the PC sees the server (every few minutes) and on demand ("Sync now"). Nothing blocks selling.

### Conflict rules (decided here, owner to confirm)

1. **Stock is never overwritten.** `batches.qty_available` is not a synced value; it is the sum of `stock_movements`. Both sides send movements; each side recomputes the total. Two sales of the last strip offline on two machines give a total of minus one strip: the stock page shows **negative stock as a problem to fix** (a stock adjustment with a reason), never silently clamps it.
2. **Money rows are append-only.** A sale, payment, return or due payment is created once and never edited by sync. A correction is a new row (a return, a reversal), as today.
3. **Invoice numbers:** each device owns a prefix (for example `A-`, `B-` or the branch code) so two devices never create the same invoice number offline. The server keeps the prefix.
4. **Master data** (medicine price, customer phone): last change wins by server timestamp, **except** fields that must not be lost (the customer's dues, the controlled flag): those use "most restrictive wins" and are listed.
5. **Controlled drug register:** append-only on both sides; sync only appends; a gap in sequence or a clock jump is reported, never repaired.
6. **Expired and recalled batches:** if the server marks a batch blocked while the PC sold from it offline, the sale stays (it happened) and an alert is raised for the pharmacist.
7. **Deleted or deactivated users, medicines:** deactivated on the PC at the next sync; offline sales by a user deactivated meanwhile stay valid, flagged.
8. Anything the rules cannot decide goes to a **sync conflicts page** for a Manager; sync never guesses on money or stock.

### Safety

- Every sync run writes an audit entry (counts, cursor, device).
- A dry-run mode shows what would be sent before the first real sync.
- The server can **revoke a device** (lost PC): its token stops working; its data already synced stays.

## 6. Receipt printer, barcode scanner, cash drawer

- **Receipt printer:** the receipt is an HTML page with the embedded Hind Siliguri font, 58 mm or 80 mm, printed through the system print dialog. In the app: silent printing to a chosen printer via the shell's print API (`webContents.print({ silent: true, deviceName })`); the printer name goes in a local setting. ESC/POS direct printing is a later option if a printer ignores the driver. Test the Bangla receipt on every printer model the shop uses.
- **Barcode scanner:** USB scanners act as a keyboard: the POS search box already accepts a barcode; check the "Enter" suffix and that scanning works while the window is focused. No driver code.
- **Cash drawer:** most open from the receipt printer (kick pulse on print); needs a per-printer setting; test with the real hardware.
- **Customer display / label printer:** out of scope.

## 7. Backups

- Nightly local backup of the SQLite file (and uploads) to a second folder / USB drive, zipped with a date; keep 14 days.
- The same sync that sends data to the server is also an off-site copy (data not yet synced is the only data at risk).
- A "restore" screen restores a chosen backup after an automatic safety copy of the current file.
- **Encrypt** the backup and the database at rest on the PC (the file holds customer phones and controlled-drug records): Windows BitLocker is the owner's side; a passphrase-protected backup is ours. Decide (section 12).
- Backups are monitored: the admin warns when the last backup is older than 24 hours (the same idea as `pharmaflow:preflight`).

## 8. Installer, signing, updates, licence check

- **Installer:** an MSI / NSIS installer from the NativePHP build (it bundles a PHP runtime, the app and the static admin). Installs per machine, creates the data folder under `%ProgramData%\PharmaFlow`, adds a Start menu entry, and starts the local API on a random free local port bound to `127.0.0.1` only.
- **Code signing:** an unsigned installer shows Windows SmartScreen warnings and some antivirus products block it. A **code-signing certificate** (an OV certificate, or an EV certificate for instant reputation) is a yearly cost and needs a registered business. Plan for it; do not ship to clients unsigned.
- **Auto-update:** the shell's updater (Electron-style) checks the vendor's update server over HTTPS, downloads a **signed** update and installs it on restart. Rules: never update in the middle of a sale or a shift; migrations run with an automatic backup first and a rollback if they fail; a minimum supported version is enforced by the server at sync so an old client cannot upload bad data.
- **Licence check:** one licence key per shop (and per device count). The app checks it against the vendor server when online and caches a signed licence file valid for N days offline (the owner decides N, section 12); after that it asks to go online, but **never blocks a sale in progress** and never deletes data. This is a commercial control, not copy protection.

## 9. PDFs and the licences (mPDF is GPL-2.0)

Facts (docs/licences.md): the server uses **mPDF 8.3 (GPL-2.0-only)** for the online-order invoice because it shapes Bangla correctly, and **dompdf (LGPL)** for English report PDFs. dompdf cannot shape Bangla conjuncts.

Evaluation for the desktop edition:

- Shipping mPDF inside the installer is **distribution** of a GPL-2.0 work on a client's PC. The safe reading is that the bundle would then have to be offered under the GPL with source. That conflicts with a closed-source product and is also doubtful together with Apache-2.0 packages in the same bundle.
- **Recommendation: do not ship mPDF (or any PHP PDF library) in the desktop app. Use Chromium print-to-PDF inside the app.** The app shell already contains Chromium; `webContents.printToPDF` renders the same HTML invoice (`OrderInvoice::html()` and the receipt HTML) with the embedded Hind Siliguri font, shapes Bangla correctly, and adds no GPL code. Chromium's own licences (BSD-style and others) need their notices shipped, which the packaging tooling normally does.
- The customer-facing PDF invoice for the **online store stays on the server** (we host it: no distribution), so mPDF can remain there.
- Build the desktop bundle with a separate Composer profile (`--no-dev`, without `mpdf/mpdf`, `dompdf` optional) and a test that fails the build if `mpdf` appears in the bundle.
- Report PDFs on the PC: use the same Chromium print-to-PDF from the report's HTML view, or keep Excel export (openspout, MIT) and print.

**What needs a lawyer** (also listed in docs/licences.md): whether bundling mPDF would be distribution and what source we would owe; whether our code plus the bundle counts as one combined work or an aggregate; GPL-2.0-only versus Apache-2.0 packages in one bundle; whether an authors' commercial licence for mPDF exists and its price; the GSAP, font and Chromium notices; **the shop's duties for storing prescription images, customer phones and controlled-drug records on a PC** (privacy law, DGDA record keeping, retention); the licence terms between us and the shop (liability for lost data on a PC without backups); the licence of the medicine catalogue and the official controlled list that would be copied to each PC; **trademark use** of bKash, Nagad and courier names; and what happens legally when a sale is made offline against a recalled batch.

## 10. Clean-PC offline test checklist

Run on a Windows 10 / 11 PC that has never had PHP, Node or XAMPP, with the network cable out after the first step:

1. Install from the signed installer; no SmartScreen or antivirus warning; app starts in under 10 seconds.
2. First run: licence activation online (one time); then unplug the network.
3. Log in as Admin, then as a Cashier; wrong password is refused; the idle timeout works.
4. Open a cash shift with opening cash; POS is blocked without one.
5. Search by brand, generic, typo and barcode (scanner); stock and prices are right; alternatives show for an out-of-stock medicine.
6. Sell a mix: unit, strip, box, FEFO across two batches, cash and split payment (cash + bKash reference), a customer on credit; a prescription item needs the pharmacist; a controlled item records patient and doctor.
7. Print the receipt on 58 mm and 80 mm: Bangla and English, VAT lines, shop details, no clipped text; the drawer opens.
8. Return one item (refund by the original method); receive stock (boxes / strips / tablets); expense; close the shift with a counted difference.
9. Reports run offline; export Excel; print a report to PDF (Chromium) with Bangla text correct.
10. Kill the app during a sale (end task); restart: no half sale, no negative surprise, the open shift is still open.
11. Pull the power on a sale in progress (or simulate): SQLite integrity check passes; the last complete sale is there.
12. Change the PC clock forward and back: expiry rules do not sell an expired batch; the clock jump is logged.
13. Plug the network back: sync runs; sales appear on the server once (run sync twice: nothing doubles); online stock matches the sum of movements.
14. Create a conflict on purpose (sell the last strip on the PC and online): the conflicts page shows it; nothing is lost.
15. Backup runs; restore on a second clean PC; the data matches.
16. Update test: install an older version, publish a newer one; the update applies after the sale, with a backup and no data change lost.
17. Uninstall keeps the data folder (or asks); reinstall finds it.

## 11. Risks

- **Two sources of truth.** The biggest risk. Mitigation: stock as movements, append-only money, UUIDs, idempotent sync, a conflicts page, and a short list of rules the owner signs off.
- **Data on a PC:** theft, spills, no backup, ransomware. Mitigation: encryption, nightly backup, sync as an off-site copy, device revocation.
- **Support cost.** Every client PC is a separate installation (Windows versions, printers, antivirus). Budget for remote support.
- **GPL exposure** if mPDF slips into the bundle (test in the build).
- **NativePHP maturity.** It is a young project: PHP version bundled, auto-update, printing and signing need a spike (two to three weeks) before any promise.
- **SQLite differences** (triggers, decimals, FTS): covered by running the full test suite on SQLite in the packaged app.
- **Clock trust** (expiry, controlled-drug register times): log clock jumps, compare with the server at every sync, flag differences over a few minutes.
- **Staff turnover offline:** a fired cashier can still log in until the next sync (section 12).
- **Old versions:** a client who never updates keeps selling with old rules; the server refuses sync below a minimum version.

## 12. What the owner must decide or pay for

Decide:

1. Is there a real need? (Option A, a PC on the shop network with the server also in the shop, already survives an internet outage; the desktop edition is for a shop with no local server.)
2. One PC per shop or several? (Several PCs offline at once need the sync rules above and a conflicts page.)
3. The conflict rules in section 5, especially negative stock and the last-strip case.
4. How many days an offline PC may keep selling before it must connect (the licence file and staff-login validity): suggestions 7 days for the licence, 24 hours for a deactivated user to be cut off after the next sync.
5. Whether the PC may hold prescription images and controlled-drug records, or only the register rows (privacy and DGDA advice needed).
6. Encrypted backups: passphrase held by the owner (lost passphrase = lost backup).
7. Receipt printer model(s) and whether a cash drawer is used.
8. Language and digits on receipts offline (same settings as online).

Pay for (estimates to be quoted, not promised):

- A **code-signing certificate** (yearly), and a registered business to get it.
- An **update and licence server** (a small VPS or the existing server).
- Test hardware: a clean Windows PC, one 58 mm and one 80 mm printer, a barcode scanner, a cash drawer.
- A **lawyer's hour(s)** for section 9, plus privacy advice.
- Developer time: a 2 to 3 week spike (NativePHP, SQLite, printing, signing), then the sync work (the largest part), then installer, updater, licence and the test checklist.
- Ongoing support for client PCs.

## 13. Suggested order if the owner says go

1. Spike (2 to 3 weeks): NativePHP shell + SQLite + the local API + static admin + silent receipt printing + Chromium PDF; run the whole test suite on SQLite in the shell.
2. Decide section 12 items 1 to 6 with the owner and the lawyer.
3. Sync: UUIDs, outbox, idempotent endpoints, conflicts page, revoke-device.
4. Installer, signing, auto-update, licence check.
5. Run the clean-PC checklist, fix, run it again on a second PC.
6. One pilot shop for a month before any other client.

## Update (2026-11-23): the package is smaller

`tools/package/build-dist.ps1` builds a production package of about **207 MB** (api 129 MB, admin 39 MB, storefront 38 MB) instead of the roughly 1.9 GB of project folders with `node_modules` and `.next`. That is the size a Windows desktop installer would start from (before a bundled PHP and Node, which are separate). About 50 MB of it are mPDF's CJK fonts, which a Bangladesh-only desktop edition could drop (owner's decision, docs/slim-report.md). mPDF is still GPL-2.0: see docs/licences.md before bundling it.
