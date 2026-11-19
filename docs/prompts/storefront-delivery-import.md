# Task: prescription access, client storefront, delivery zones, medicine import

Do TASK 1 first. Finish and commit it (tests green) and report before starting TASK 2. Then run TASK 2 one step at a time, stopping after each step to report, and wait for me to say "continue".

Rules: never call real paid services (fake/sandbox drivers only). Follow AGENTS.md: money in paisa/DECIMAL, stock from batches only, Dhaka dates, Admin-only audited settings.

## TASK 1: PRESCRIPTION ACCESS

- Decision 1: restrict prescription details in the admin (patient name, doctor, items, notes, image) to Admin and Pharmacist only. Managers see only the order number, total and status, with the same 403 on the API for the detail fields.
- Decision 2: do not log customer views of their own file.
- Add tests for the Manager restriction, update docs/decisions.md, run lint, types, builds, backend tests and the e2e, commit, and report.

## TASK 2: CLIENT STOREFRONT, DELIVERY AND MEDICINE IMPORT

First inspect the existing code and AGENTS.md, list what already exists and what is missing, then build only the gaps.

### STEP 1: FULL CATALOGUE ON THE STOREFRONT

- The storefront lists ALL non-controlled active medicines from the master catalogue, not only those in stock. Each shows: In stock (with the price), Low stock, or Out of stock.
- Stock shown comes from the batch/stock tables via the existing store API, never from a separate copy. Out-of-stock items show alternatives (levels 1 and 2) and a "Request this medicine" button.
- Controlled/narcotic medicines are never purchasable or requestable online; show "Available in store only, with prescription".
- Search, filter by category/brand/generic, pagination, fast on 50,000 medicines.

### STEP 2: MEDICINE REQUESTS

- New table medicine_requests: medicine_id (or free-text name if not in the catalogue), strength/form, quantity, customer (store account or verified phone), note, status (new, contacted, available, cancelled, fulfilled), assigned_to, timestamps.
- Customer: "Request this medicine" on out-of-stock items, plus a "Can't find your medicine? Request it" form that accepts free text. Requires a verified phone (OTP, as for accounts). Rate-limit it per phone and per IP, and reject duplicates for the same medicine.
- Admin: a Requests page (filter by status/medicine/date, a demand count per medicine, mark as contacted/available/fulfilled). When the medicine is received into stock, requests for it are flagged "available" and the pharmacist can send an SMS through MessageProvider (fake driver by default). Show "most requested missing medicines" in the dashboard and in purchasing suggestions.
- Requests never reserve stock and never take payment.

### STEP 3: DELIVERY ZONES AND CHARGES

- Tables: locations (division, district, upazila/area, with a seeded Bangladesh list of 8 divisions and 64 districts; upazila/area importable), delivery_zones, delivery_rates, delivery_partners.
- A zone links to locations and has: serviceable yes/no, delivery partner (own riders, or a courier through the existing CourierProvider interface, for example Pathao/Steadfast/RedX), base charge, extra charge per additional kg or per extra item, free-delivery threshold, COD allowed yes/no, estimated delivery time, active.
- The shop's own district (from the branch settings) is "inside city": own riders, rate set by the Admin per area. Every other district is "outside city": courier partner rate.
- Checkout: the customer picks division, district and area. If the area has an active zone, show the delivery charge and estimated time and add it to the order total. If there is no partner or the zone is inactive, say "We can't deliver to this area yet" and offer store pickup instead. Never let an order proceed without a valid zone or pickup.
- Admin: Delivery settings pages for zones, partners and rates, with CSV import/export of the rate table (validate, preview errors, apply in one transaction, keep old rates with an effective-from date so past orders keep their original charge). Every rate change is audit-logged with old and new values.
- The delivery charge is stored on the order as its own line and shown on the receipt/invoice; VAT handling follows the existing VAT mode.
- Start with a few sample zones so it can be tested. Real rates will be imported later from my delivery price list.

### STEP 4: MEDICINE IMPORT FROM MY FILE

My medicine list is in `data/import/` (one CSV or XLSX file; find it there, and if there is more than one file, ask me which). Stop for my approval before the real import.

a) Add `data/import/` to .gitignore, and confirm the file is not tracked.
b) Read the file with a script (do not paste its content into chat). Report: file type, number of sheets, number of rows, the column names, and 5 sample rows.
c) Check whether medicine:import (Part A of docs/build-plan.md) exists. If not, build it: CSV/XLSX import of brands, generics, strengths, forms, manufacturers, pack sizes and prices; matched on DGDA registration number when present, otherwise on name + strength + form + manufacturer; one transaction; an import log table; an Admin import screen with upload, column mapping, dry-run preview and error list.
d) Map my file's columns to the system fields and show me the mapping to confirm. Use only what is in my file; never invent, guess or download extra data. Create missing generics, drug classes, manufacturers, categories and dosage forms from the file's own values.
e) Pack sizes: from the file work out units_per_strip and strips_per_box where present. List every row where it cannot be worked out, so I can fix it, and do not guess.
f) Prices: store the file's price as the catalogue price only. This import creates the catalogue ONLY. It must create no batches, no stock and no stock movements.
g) Controlled drugs: do NOT decide which medicines are controlled by guessing. If the file has a controlled/narcotic column, use it. Otherwise flag, for my review, every row whose generic name matches the narcotic/psychotropic/controlled list already in the system, and put them in a "needs review" list. Anything flagged stays hidden from the online store until I confirm it.
h) Duplicates and bad rows: detect duplicates inside the file and against the existing database; list rows with missing names, strange strengths or forms, or prices that are zero or very high. Write them to a downloadable errors file, import nothing from bad rows, and never stop the whole import because of a few bad rows.
i) Run a DRY RUN first and report: rows read, rows that would be created, updated and skipped, new generics, manufacturers and categories, the "needs review" controlled list, pack-size gaps and errors. Do not write anything. Stop and wait for me to say "apply".
j) After I say "apply": import in one transaction (or in safe chunks with a resumable log if it is too large), never delete a medicine that has stock or sales history, flag medicines missing from the file as "not in latest list" instead of deleting them, then report the final counts, rebuild the search index if there is one, and re-run the POS search speed check.
k) Add tests with a small sample file: dry run changes nothing, create, update, skip duplicates, bad rows reported, no stock created, controlled-flagged rows hidden online, and no deletion of medicines with stock.

### STEP 5: TESTS AND DOCS

- Backend tests for each rule above (controlled meds hidden/blocked, request rate limits and OTP, requests flagged on receipt of stock, zone selection and charges, no-zone fallback to pickup, rate import with effective dates, old orders keep their charge).
- Playwright e2e for the storefront: see an out-of-stock medicine and alternatives, submit a request with OTP, choose an area and see the charge, an area with no partner offering pickup, and a full COD order with the delivery line. Admin e2e: handle a request, import a rate CSV and import a small sample medicine file.
- Update docs/api.md, docs/decisions.md and AGENTS.md. Run lint, types, both builds, the full backend tests and the e2e, commit each step separately, and report what is left or needs my decision.
