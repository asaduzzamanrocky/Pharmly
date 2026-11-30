# PharmaFlow API Reference

Base URL: `http://pms-api.test/api`

Send `Accept: application/json` with requests. Authenticated requests use a
Sanctum session cookie for stateful browser clients or a bearer token for
non-stateful API clients. Write requests should use
`Content-Type: application/json`.

All catalog endpoints require Sanctum authentication. Unauthorized requests
return `401`; authenticated users denied by a policy receive `403`.
Validation failures return `422` with field errors.

## Authentication

### `POST /auth/login`

Request:

```json
{ "email": "admin@example.com", "password": "password123" }
```

For stateful browser requests, stores the login in the session and returns user
details, including role names:

```json
{
  "user": {
    "id": 1,
    "name": "PharmaFlow Admin",
    "email": "admin@example.com",
    "roles": ["Admin"]
  }
}
```

Non-stateful API clients receive a Sanctum bearer token alongside the same user
data. Invalid credentials return `422`.

### `POST /auth/logout`

Revokes the current access token, or logs out and invalidates the session for
stateful browser requests.

### `GET /auth/me`

Returns the authenticated user's ID, name, email, and roles.

## Catalog endpoints

Collection endpoints return Laravel's paginated response, with 25 records per
page. Use `?page=2` to select a page. Search and catalog filters are not
implemented yet.

### Medicines

| Method | Path | Action |
|---|---|---|
| GET | `/medicines` | List |
| POST | `/medicines` | Create |
| GET | `/medicines/{id}` | View |
| PUT/PATCH | `/medicines/{id}` | Update |
| DELETE | `/medicines/{id}` | Delete |

### Catalogue import (`/medicine-imports`, Admin only)

`GET /medicine-imports` (log, field list, controlled-list status, gate status), `POST /medicine-imports` (multipart `file` .csv or .xlsx up to 30 MB, optional `sheet`: keeps the file, returns type, sheets, `rows`, `columns`, 5 `sample` rows and a `suggested_mapping`), `GET /medicine-imports/{id}`, `POST /medicine-imports/{id}/dry-run {mapping}` (reads and checks everything, changes no catalogue data, writes the report, an errors file and a review file), `POST /medicine-imports/{id}/apply {mapping}` (one transaction; 409 unless a dry run of this file with exactly this mapping came first, and refused a second time for the same upload; audit `medicine_import.applied`), `GET /medicine-imports/{id}/file/errors|review` (CSV). `GET /medicines/controlled-review` and `POST /medicines/controlled-review {ids, decision: controlled|dismiss}` handle imported medicines whose generic is on the controlled list. `GET /catalogue/review-status` (any staff who see medicines) says whether the catalogue-review gate holds imported medicines back from the online store. The CLI is `php artisan medicine:import {file} [--map=] [--sheet=] [--apply]` (dry run unless `--apply`). Rules: see docs/decisions.md, Step 4.

### Pack-size confirmation at goods receipt

`POST /goods-receipts/pack-check {medicine_ids}` (Admin, Manager) returns `needs_confirmation`: the medicines among them that an import marked `maybe_box` / `pack_gap` and nobody has checked yet, with `units_per_strip`, `strips_per_box`, `review`, the `question`, `has_stock_movements`, `stock_in_smallest_unit` and `stock_display_now`. `POST /goods-receipts` takes an optional `items[].pack_confirm {units_per_strip, strips_per_box, confirm_stock_change?}`; for a marked medicine it is **required** (422 `items.N.pack_confirm`), is applied before the line's pack size is used, goes through the same audited code path as the pack-size tool (`medicine.pack_changed`, or `medicine.pack_confirmed` when nothing changes), clears the marker, and for a medicine with stock movements needs `confirm_stock_change: true` to change the sizes. All in the receipt's one transaction. Rules: docs/decisions.md, "Confirm the pack size at goods receipt".

`POST /batches` (Receive Stock) and `POST /stock-adjustments` with `direction: increase` take the same optional `pack_confirm {units_per_strip, strips_per_box, confirm_stock_change?}` (top level, not per item) and apply the same rule in one transaction (422 on `pack_confirm` for a marked medicine without it). `POST /batches/pack-check {medicine_ids}` (Admin, Manager, Pharmacist) is the question list for these two screens. A decrease never asks. The complete list of stock paths and which ask: docs/decisions.md, "Every way stock can be added".

### Pack-size review (`/pack-review`, Admin only)

`GET /pack-review` (counts per kind: `maybe_box`, `pack_gap`), `GET /pack-review/export?kind=` (CSV of the marked imported medicines), `POST /pack-review/import` (multipart `file`, `preview` 0/1, `confirm_stock_changes` 0/1). Preview returns `will_change`, `confirmed_unchanged`, `with_stock_movements`, `stock_warnings` (stock in the smallest unit, how it reads before and after) and the bad rows; applying refuses a file with any bad row, and refuses (422) medicines with stock movements until `confirm_stock_changes` is sent. One audit entry per changed medicine (`medicine.pack_changed`, old and new values). Rules: docs/decisions.md, "Pack-size review".

### Controlled list (`/controlled-generics`, Admin only)

The Admin-managed table of controlled generics. **A medicine is controlled when its own flag `is_controlled` is on OR its generic is on this list** (one rule, `App\Services\ControlledList`, used by the storefront listing and product page, medicine requests, bulk Sell online, online checkout / confirmation, refill reminders and the catalogue import). It is **never pre-filled from memory**: it starts with the generics of medicines already marked controlled (source "Generic of a medicine already marked controlled"), and a medicine later marked controlled adds its generic automatically (audit `controlled_list.auto_added`). Everything else is added by an Admin.

| Endpoint | Does |
|---|---|
| `GET /controlled-generics?search=` | Paginated entries (name, drug class, source, `is_official`, added by) |
| `GET /controlled-generics/status` | `{official_loaded, entries, official_entries, warning}`; `warning` is "Controlled list not loaded from an official source" until an Admin has imported a list marked official (the same object is in `GET /dashboard` as `controlled_list`, Admin only) |
| `POST /controlled-generics` `{name, drug_class_id?, source?}` | Add one by hand (never official). Names are unique ignoring case, punctuation and spacing (422). Audit `controlled_list.added` |
| `DELETE /controlled-generics/{id}` | Remove. Audit `controlled_list.removed`. Medicines already flagged stay controlled |
| `POST /controlled-generics/import` (multipart) `file` (CSV, 2 MB), `official` (0/1), `source_label`, `preview` (0/1) | CSV with a `name` / `generic` / `generic_name` column (optional `drug_class`), or one column of names. **Preview changes nothing** and returns rows read, `new`, `already_on_list`, `will_be_marked_official`, `duplicates_in_file`, `unknown_drug_class`, bad rows (with line numbers) and examples. Applying runs in one transaction with one audit entry `controlled_list.imported`. `official=1` needs a `source_label` (422) and also marks names already on the list as official |

Matching of a typed name (`ControlledList::matchText`): case, punctuation and spacing are ignored; a one-letter slip is tolerated for names up to 8 letters and two letters above that (names under 5 letters must match exactly); each word of the typed text is compared too ("diazepam 5mg tablet"); both generic names (the list and the generics of controlled medicines) and brand names (controlled medicines and every brand of a listed generic) are checked. All other roles get 403, a guest 401.

### `POST /medicines/bulk-online` (Admin only)

Switch "sold online" on or off for many medicines. Body: `action` (`on` / `off`), at least one filter (`search`, `category_id`, `brand_id`, `generic_id`; never the whole catalogue), and either `preview: true` or `expected_count` (the `will_change` the admin saw).
- `preview: true` returns `{matched, will_change, skipped: {reason: count}, reasons}` and changes nothing.
- Applying with the wrong `expected_count` is 409 (preview again); without it 422.
- **ON** changes only medicines that are **active, not controlled and not prescription-only**. Controlled, prescription-only, inactive and already-online ones are skipped and counted (`controlled`, `prescription`, `inactive`, `already_online`). The refusal is in the write itself (the UPDATE excludes them and a controlled medicine that is online afterwards rolls everything back), not only in the filter. **OFF** works for every medicine that is online (`already_offline` are counted).
- One audit entry per action (`medicines.bulk_online_on` / `medicines.bulk_online_off`) with who, the filter, `matched`, `changed` and the skipped counts, written in the same transaction (no audit entry, no change). A Manager, Pharmacist, Cashier or Delivery user gets 403.
- Imports (`medicine:import`, and the Step 4 import) always create medicines with `is_online = false`.


Fields: `name` (required), `generic_name`, `brand_id`, `category_id`,
`dosage_form` (required), `strength` (required), `unit_id` (required),
`barcode`, `requires_prescription` (boolean), `is_controlled` (boolean),
`mrp` (required non-negative decimal), `selling_price` (required non-negative
decimal), `tax_rate` (required, 0–100), `reorder_level` (non-negative integer),
`is_online` (boolean), and `is_active` (boolean).

Responses include the related brand, category, and unit on list, detail, and
update endpoints. Money values are stored as decimal amounts in BDT.

### Generics and drug classes

Same list / search / pagination pattern as the other catalogue endpoints (`search`, `page`,
`per_page`, `all=1`) and the same role access (everyone but Delivery can view; Admin,
Manager and Pharmacist can create and update; only Admin and Manager can delete).

| Method | Path | Action |
|---|---|---|
| GET / POST | `/generics` | List / create |
| GET / PUT / PATCH / DELETE | `/generics/{id}` | View / update / delete |
| GET / POST | `/drug-classes` | List / create |
| GET / PUT / PATCH / DELETE | `/drug-classes/{id}` | View / update / delete |

- Generic fields: `name` (required, unique, max 255) and `drug_class_id` (nullable, must exist).
  Responses include `drug_class` and `medicines_count`. Extra list filters:
  `drug_class_id=3` and `unassigned=1` (generics that still have no drug class).
- Drug class field: `name` (required, unique, max 255). Responses include `generics_count`.
- A generic gets its drug class here; the POS uses it for level 3 ("same drug class")
  alternatives.
- Deleting a generic that medicines use, or a drug class that generics use, returns `422`
  with a message, and nothing is deleted.

### Brands

| Method | Path | Action |
|---|---|---|
| GET | `/brands` | List |
| POST | `/brands` | Create |
| GET | `/brands/{id}` | View |
| PUT/PATCH | `/brands/{id}` | Update |
| DELETE | `/brands/{id}` | Delete |

Fields: `name` (required), `country_of_origin`.

### Categories

| Method | Path | Action |
|---|---|---|
| GET | `/categories` | List |
| POST | `/categories` | Create |
| GET | `/categories/{id}` | View |
| PUT/PATCH | `/categories/{id}` | Update |
| DELETE | `/categories/{id}` | Delete |

Fields: `name` (required), `parent_id` (nullable category ID).

### Units

| Method | Path | Action |
|---|---|---|
| GET | `/units` | List |
| POST | `/units` | Create |
| GET | `/units/{id}` | View |
| PUT/PATCH | `/units/{id}` | Update |
| DELETE | `/units/{id}` | Delete |

Fields: `name` and `abbreviation` (both required on create).

### Suppliers

| Method | Path | Action |
|---|---|---|
| GET | `/suppliers` | List |
| POST | `/suppliers` | Create |
| GET | `/suppliers/{id}` | View |
| PUT/PATCH | `/suppliers/{id}` | Update |
| DELETE | `/suppliers/{id}` | Delete |

Fields: `name` (required), `contact_person`, `phone`, `email`, `address`,
`is_active`.

## Catalog role access

| Role | View catalog | Create/update catalog | Delete catalog |
|---|---:|---:|---:|
| Admin | Yes | Yes | Yes |
| Manager | Yes | Yes | Yes |
| Pharmacist | Yes | Yes | No |
| Cashier | Yes | No | No |
| Delivery | No | No | No |

User-management policies permit Admin and Manager only. User-management API
routes are not exposed yet.

## Listing, search and pagination

All catalogue list endpoints (`GET /api/brands`, `/api/categories`, `/api/units`,
`/api/suppliers`, `/api/medicines`) accept:

| Parameter | Meaning |
|---|---|
| `search` | Text search. Medicines: brand name, generic name, strength, barcode. Suppliers: name, contact person, phone, email. Brands/units/categories: name (and country / abbreviation). |
| `page` | Page number (default 1). |
| `per_page` | Page size, 1–100 (default 25). |
| `all=1` | Return every row as a plain JSON array sorted by name (max 1000), for dropdowns. |

`GET /api/medicines` also accepts `category_id`, `brand_id`,
`requires_prescription` (1/0) and `is_active` (1/0).

Paginated responses use Laravel's standard shape: `data`, `current_page`,
`last_page`, `per_page`, `total`, `from`, `to`.

Medicine `barcode` must be unique.

## Admin client

The Next.js admin calls the API through its own origin (`/api/*`, `/sanctum/*`),
proxied by `admin/next.config.ts`. It uses Sanctum cookie auth:
`GET /sanctum/csrf-cookie`, then `POST /api/auth/login`. After that every
request sends the session cookie plus the `X-XSRF-TOKEN` header. See
`admin/src/lib/api.ts`.

## POS, stock and sales (Phase 2)

All quantities are in the **smallest unit** (one tablet / capsule / bottle). A medicine
has `units_per_strip` and `strips_per_box` (both default 1). The POS can sell it by
`unit`, by `strip` (only if `units_per_strip` > 1) or by `box` (only if the box holds
more than one unit and differs from a strip). `selling_price` and `mrp` are per unit;
a strip or box costs unit price x its size. Saving a medicine with a `generic_name`
links it to a `generics` row (created if new), which drives the "same generic" lookups.

Allowed roles: Admin, Manager, Pharmacist, Cashier (Delivery gets `403`).

### `GET /pos/search?q=napa&limit=20`

Matches brand name, generic name, strength and barcode (every typed word must match);
tolerates small typos; an exact barcode returns just that product. In-stock items come
first. "In stock" means batches with `qty_available > 0` and `expiry_date` today or later.

Each result: `id, name, generic_name, brand, dosage_form, strength, barcode,
requires_prescription, is_controlled, tax_rate, mrp, in_stock, stock_qty, next_expiry,
sale_units[], batches[]`.

```json
"sale_units": [
  { "key": "unit",  "label": "Tablet", "size": 1,   "price": "1.20",   "max_qty": 540 },
  { "key": "strip", "label": "Strip",  "size": 10,  "price": "12.00",  "max_qty": 54 },
  { "key": "box",   "label": "Box",    "size": 100, "price": "120.00", "max_qty": 5 }
],
"batches": [ { "id": 7, "batch_no": "NAPA-24A", "expiry_date": "2026-12-28", "qty_available": 40 } ]
```

`batches` are unexpired batches in FEFO order (earliest expiry first).

### `GET /pos/medicines/{id}/alternatives`

In-stock substitutes for a medicine (used when it is out of stock), in three levels:

1. `Same generic, same strength and form` (other brands) - main substitutes.
2. `Same generic, different strength or form` - with a warning.
3. `Same drug class` - information only.

Response: `{ medicine, blocked, blocked_reason, levels: [{ level, label, warning, items[] }] }`.
Items have the same shape as search results. Only unexpired in-stock products appear and
controlled medicines are never suggested. If the searched medicine is controlled,
`blocked` is `true` and `levels` is empty. The system never substitutes on its own; the
pharmacist chooses.

### `POST /pos/sales`

```json
{
  "items": [
    { "medicine_id": 2, "sale_unit": "strip", "quantity": 2 },
    { "medicine_id": 10, "sale_unit": "unit", "quantity": 8, "pharmacist_confirmed": true }
  ],
  "discount": 2.00,
  "payments": [
    { "method": "bkash", "amount": 100, "reference": "TRX9A81K2" },
    { "method": "cash", "amount": 50 }
  ]
}
```

`sale_unit`: `unit | strip | box`.

**Payments** (one or more, up to 5 - a split payment):

| Field | Rule |
|---|---|
| `method` | `cash`, `card`, `bkash` or `nagad` |
| `amount` | greater than 0, the amount tendered |
| `reference` | **required** for `card`, `bkash` and `nagad` (bKash / Nagad transaction ID, card approval code or last digits); optional for `cash`; max 100 characters; blank counts as missing. A reference can be used only once per method: reusing it (ignoring case and surrounding spaces), on another sale or twice in the same sale, is a `422` on `payments.N.reference`. The same reference on a different method, and repeated cash references, are allowed |

Together the payments must cover the total. Only cash can be overpaid (cash is the only
thing that can be handed back as change), so the total of card + bKash + Nagad payments
must not be more than the bill. The sale keeps `amount_paid` (everything tendered) and
`change_given`. The `payments` rows record what the sale actually received, so they always
add up to `total` (cash tendered minus change); in the example above the bill is 120.00,
bKash covers 100.00 and the cash row is stored as 20.00 with 30.00 change given.

Stock is taken FEFO and a line can be split across batches (one `sale_items` row per
batch). Expired batches are never used. The whole sale is one transaction: if any line
lacks stock, the discount is larger than the bill, or the payments are short, over for
non-cash, or missing a reference, nothing is saved (`422`; errors are keyed
`payments`, `payments.0.reference` and so on). Prescription-only and controlled medicines
can only be sold by Admin / Manager / Pharmacist and need `pharmacist_confirmed: true`.
Every sold batch gets a `sale` row in `stock_movements`. Returns `201` with the sale, its
`items` (with `medicine` and `batch`) and `payments` (`method`, `amount`, `reference`).
Totals: `subtotal + tax_total - discount = total`; `change_given = amount_paid - total`.

> Changed from the first version: `payment_method` and `amount_paid` are replaced by the
> `payments` array.

### `POST /batches`

Receive stock (Admin, Manager, Pharmacist). Fields: `medicine_id`, `batch_no` (unique per
medicine), `mfg_date`, `expiry_date` (must be in the future), `purchase_price` (per unit)
and `qty` (smallest units). Writes a `purchase` row in `stock_movements`.

### Medicine fields added

`generic_id`, `units_per_strip`, `strips_per_box` (integers >= 1). Medicine responses
include `generic`.

## Stock pages

Quantities are in the smallest unit (tablets). Roles that can view: Admin, Manager,
Pharmacist, Cashier. "Today" is the shop's day (`SHOP_TIMEZONE`, default `Asia/Dhaka`):
a batch is valid through its `expiry_date` and expired from the next Dhaka midnight.

### `GET /batches`

Paginated batches, earliest expiry first. Filters: `search` (batch no, medicine name or
generic), `status` (`active`, `expired` = past its date with stock left, `depleted` = nothing
left), `medicine_id`, `per_page`. Each batch has `status`, `days_to_expiry` (negative =
expired, 0 = last valid day) and its `medicine` (with `unit`, `units_per_strip`,
`strips_per_box`, so the client can show boxes / strips / tablets).

### `GET /stock`

Paginated active medicines with what their **unexpired** batches hold: `stock_qty`,
`expired_qty` (stock left in expired batches, not sellable), `next_expiry`, `stock_value`
(at purchase price), `reorder_level` and `status`: `out` (0), `low` (at or below the reorder
level) or `in`. Filters: `search`, `status=in|low|out`, `per_page`. The response also has
`summary: { total, in, low, out, stock_value }` for all active medicines.

### `GET /expiry?window=expired|7|30|60|90`

Batches **with stock left** that are expired (`expired`) or expire from today up to N days
ahead. Windows are cumulative (30 includes 7). Also `search` and `per_page`.

### `GET /expiry/summary`

`{ expired, within_7, within_30, within_60, within_90 }`, each `{ batches, qty, value }`
(`value` at purchase price). Used by the Expiry page tabs and the dashboard alert card.

### `POST /batches/{id}/write-off`

Admin or Manager. Only a batch that is expired and still has stock. Body: optional `reason`.
Sets the quantity to 0 and writes an `expiry_write_off` stock movement for the removed
quantity. Anything else is `422`.

## Customers and doctors

Same list pattern as the catalogue (`search`, `page`, `per_page`, `all=1`).

| Method | Path | Action |
|---|---|---|
| GET / POST | `/customers` | List / create |
| GET / PUT / PATCH / DELETE | `/customers/{id}` | View / update / delete |
| GET / POST | `/doctors` | List / create |
| GET / PUT / PATCH / DELETE | `/doctors/{id}` | View / update / delete |

- **Customer**: `name` (required), `phone` (required, unique), `address`. Responses include
  `sales_count`. Search matches name or phone; spaces and dashes in a phone search are ignored
  (`017 1234` finds `01712345678`).
- **Phone numbers** are stored in one form: spaces, dashes and brackets are removed and a
  Bangladesh mobile written `+8801712345678` or `8801712345678` becomes `01712345678`, so
  the same person cannot be added twice. Must be 7 to 15 digits (optional leading `+`).
- **Doctor**: `name` and `registration_no` (BMDC number, required, unique) plus `phone` and
  `speciality`.
- A customer who has sales cannot be deleted (`422`).
- Roles: Admin, Manager, Pharmacist and Cashier can view and add / edit customers; doctors can be
  added and edited by Admin, Manager and Pharmacist (Cashier can only view them). Only Admin and
  Manager can delete. Delivery has no access.
- `POST /pos/sales` accepts an optional `customer_id`; the sale response includes `customer`.

## Controlled drug register

### Selling a controlled medicine (`POST /pos/sales`)

When the cart has an `is_controlled` medicine the request must also contain:

```json
"controlled": { "patient_name": "Karim Uddin", "patient_phone": "01712345678", "doctor_id": 4 }
```

plus `pharmacist_confirmed: true` on the controlled line, and the seller must be an Admin,
Manager or Pharmacist. Missing patient name, patient phone or doctor are all reported at once
(`controlled.patient_name`, `controlled.patient_phone`, `controlled.doctor_id`, `422`) and
nothing is sold. `controlled` is ignored when the cart has no controlled medicine. The phone is
stored in the normal form (`+8801712345678` becomes `01712345678`).

For **every batch** a controlled medicine is taken from, one row is written to
`controlled_drug_register` in the same transaction as the sale: sale, sale line, medicine,
batch, quantity (smallest unit), patient name and phone, doctor id plus a **copy** of the
doctor's name and registration number, the pharmacist, and the time. If the sale fails, no row
is written.

### `GET /controlled-register`

Read-only (Admin, Manager, Pharmacist). Newest first. Filters: `from` and `to` (`YYYY-MM-DD`
Asia/Dhaka days, inclusive), `search` (patient, phone, doctor, registration no, medicine,
invoice), `per_page`. There is no endpoint to create, change or delete entries.

**The register is append-only.** Rows can never be updated or deleted: the model throws, mass
`update()` / `delete()` through the model throw, and database triggers reject raw `UPDATE` and
`DELETE`. A doctor who appears in the register cannot be deleted. Sales, batches and users in
the register cannot be deleted either (restricted foreign keys).

## Sales list, invoices and returns

### `GET /sales`

Admin, Manager, Pharmacist, Cashier. Newest first. Filters: `search` (invoice number, customer
phone or name; a phone can be typed as `01712345678`, `+880 1712...` or a fragment), `from` /
`to` (`YYYY-MM-DD` Asia/Dhaka days), `status` (`completed`, `partially_returned`, `returned`),
`per_page`. Rows: `id, invoice_no, created_at, status, total, refunded_total, items_count,
customer, cashier, payment_methods`.

### `GET /sales/{id}`

Everything for the invoice view, a receipt reprint and the return screen: totals, `customer`,
`cashier`, raw `items` (same shape as the POS response, so a receipt can be reprinted), `lines`
(one per cart line with `base_qty`, `returned_base_qty`, `remaining_base_qty`, the `batches` it
came from and the medicine's pack sizes), `payments` (with `reference` and how much was
`refunded`) and `returns`.

### `POST /sales/{id}/returns`

**Admin or Manager only.** Body:

```json
{ "items": [{ "line_no": 1, "unit": "strip", "quantity": 1 }], "reason": "Wrong medicine" }
```

`line_no` is the cart line, `unit` is `unit | strip | box` (does not have to be the unit it was
sold in), `quantity` is a whole number of that unit.

- You cannot return more than was sold, counting earlier returns (`422` on `items.N.quantity`).
  The whole return is refused if any line is invalid; nothing changes.
- Stock goes back into **the batch it was sold from** (a line that came from two batches is
  refilled batch by batch, last batch first) with a `return` stock movement. This also applies to
  a batch that has expired since; it is back in stock but not sellable.
- The refund is the price of what came back plus its tax, minus its share of the bill's
  discount, and is paid back **by the original payment method(s)**: shared over the original
  payments in proportion to what each paid (bKash 100 + cash 20 refunds 5:1), never more than a
  payment still holds. The last return of a sale refunds exactly what is left, so the customer
  gets back precisely what they paid.
- The sale `status` becomes `partially_returned`, then `returned`.
- A controlled medicine can be returned; the controlled drug register entry is not changed.

Response `201`: the return with `refund_total`, `refunds` (`method`, `amount`) and `items`.

### `GET /sale-returns`

Admin or Manager. Every return, newest first, with `invoice_no`, `refund_total`, `refunds`,
`user` and `reason`. Filter `search` (invoice number or reason).

## Cash register shifts

A user opens a shift with the cash in the drawer, sells, then counts the drawer and closes it.
Roles: Admin, Manager, Pharmacist, Cashier (Delivery has no access).

**`POST /pos/sales` now needs the seller's open shift.** Without one the sale is refused
(`422`, error key `shift`: "Open a cash register shift before selling.") and nothing changes.
Every sale stores `cash_shift_id`.

### `GET /shifts/current`

`{ "shift": null }` or the signed-in user's open shift with live figures.

### `POST /shifts/open`

`{ "opening_cash": 500 }` (number, 0 or more). `201` with the shift. A user can have only one open
shift (`422` on `shift`); this is also enforced by a unique index.

### `POST /shifts/{id}/close`

`{ "counted_cash": 615, "notes": "..." }`. The owner of the shift, a Manager or an Admin. Saves
what the system expected and what was counted, and returns the shift:

| Field | Meaning |
|---|---|
| `expected_cash` | opening cash + cash sales - cash refunds |
| `counted_cash` | what was counted |
| `difference` | counted - expected (negative = the drawer is short) |
| `methods.{cash,card,bkash,nagad}` | `sales`, `refunds`, `net` for the shift |

Closing an already closed shift is `422`.

### `GET /shifts` and `GET /shifts/{id}`

History, newest first. A Manager or Admin sees everyone's (filter `user_id`); everyone else only
their own. Filters: `status` (`open` / `closed`), `from`, `to` (Asia/Dhaka days the shift was
opened), `per_page`. Same fields as above.

**Cash in the drawer** is what the till actually received: cash handed over minus change.
Payment rows store that figure, so cash sales add up to the drawer.

**Refunds and shifts.** A cash refund (see Sales returns) is paid out of the refunding user's own
open shift, or, if they have none, the shift the sale was rung up in if it is still open. If
neither is open a cash refund is refused (`422` on `shift`). Card, bKash and Nagad refunds do not
need a shift.

## Business settings and the receipt

### `GET /settings/business`

Admin, Manager, Pharmacist, Cashier (sellers read it to print receipts). Returns every key, with
defaults when nothing is saved yet:

| Key | Meaning |
|---|---|
| `shop_name` | printed at the top of the receipt (default `PharmaFlow Pharmacy`) |
| `shop_address`, `shop_phone` | printed under the name |
| `bin` | NBR Business Identification Number, printed on every receipt |
| `licence_no` | DGDA drug licence number |
| `vat_rate` | standard VAT %, the default tax rate for a new medicine (default `0.00`) |
| `receipt_footer` | last line of the receipt |
| `online_rx_enabled`, `delivery_fee` | online store switches (see the store section below) |

### `PUT /settings/business`

**Admin only** (a Manager gets 403; everyone who sells can still read). Validated: `shop_name` required (max 120), `vat_rate` 0 to 100, `bin` digits and a
dash only (for example `000123456-0101`, 8 to 20 characters) or empty, text limits on the rest.
Only these keys are saved; anything else in the request is ignored.
Every change is audit-logged as `settings.changed` in the same transaction: the row stores who changed it and `meta.changes`, for each
setting that really changed, `{old, new}`. Saving the same values writes nothing. If the audit row cannot be written the change is undone.
Branch changes (`branch.updated`, `branch.online`) are Admin-only and carry the same `meta.changes`.

### `PUT /settings/stock-defaults`

Admin **and Manager**: `{ "default_reorder_level": 25 }` (integer 0 to 1,000,000) and nothing else; other keys are ignored. Same audit entry as above
(who, old, new). The discount cap (`max_discount_percent`) and every other setting stay Admin-only on `PUT /settings/business`; a Cashier or
Pharmacist gets 403 on both. `rx_image_to_ai_enabled` (`"0"`/`"1"`, default off, Admin only) is the switch that lets the prescription reader
send an uploaded image to the AI provider.

### Owner controls (all changed by an Admin only; every change is audit-logged with who, old and new value)

Keys of `PUT /settings/business` (all default to "off" / the values below, so nothing changes until the Admin switches them on):

| Key | Default | What it does |
|---|---|---|
| `cash_paid_affects_shift` | `0` | `1`: a supplier payment or expense paid in **cash** while the payer has a shift open reduces that shift's expected cash. The payment is linked to the shift at the moment it is made (`supplier_payments.cash_shift_id`, `expenses.cash_shift_id`), so turning the setting on later never changes past shifts. Card, bKash, Nagad and bank payments never count. |
| `credit_limit_enabled` | `0` | `1`: a sale on account is checked against the customer's credit limit. |
| `default_credit_limit` | `0.00` | The limit for customers who have none of their own. 0 = no credit allowed. |
| `audit_retention_days` | `365` | Audit rows older than this lose personal free text (nightly `privacy:scrub`). Minimum 90 (422 below it, and the command never goes below 90 either). |
| `chat_retention_days` | `90` | Customer chat messages (`chat_messages`) older than this lose their text and phone number. Minimum 30 (422 below it; the job never goes below 30). |
| `task_note_retention_days` | `90` | Closed agent tasks (`agent_tasks`: done, rejected, failed) lose notes and personal text this many days after they closed (`executed_at`, else `decided_at`). Minimum 30. |

**Shifts.** `GET /shifts/current`, `GET /shifts/{id}` and the close response carry `cash_supplier_payments`, `cash_expenses` (own lines of the summary) and
`cash_paid_affects_shift`. `expected_cash = opening + net cash takings - cash paid to suppliers - cash expenses`. With the setting off both lines are `0.00`
and the figures are exactly what they were. A closed shift keeps the values saved when it closed.

**Credit limit.** `customers.credit_limit` (default 0 = use the shop default). Every customer response (`GET /customers`, `GET /customers/{id}`, create,
update) has `credit: { enabled, credit_limit, effective_limit, owed, remaining }`; `remaining` is `null` while limits are off.
`PUT /customers/{id}` and `POST /customers` accept `credit_limit` **from an Admin only** (anyone else gets 403); a change writes
`customer.credit_limit_changed` with `meta.changes.credit_limit = {old, new}`.
`POST /pos/sales`: when part of the bill is on account (`payments[].method = due`) and `owed + new due > limit`, the sale is refused with 422
`errors.credit_limit` (a message such as "Credit limit reached: Karim owes 200.00 BDT of a 300.00 BDT limit, and this sale on account is 150.00 BDT (50.00 BDT over)").
A **Manager or Admin** may send `credit_override_reason` (3 to 255 characters; without it the sale stays refused, a too-short reason is 422 on
`credit_override_reason`); the sale is then saved and `sale.credit_override` is audit-logged (who, `customer_id`, `amount`, `limit`, `owed_before`, `reason`).
A **Cashier** (or Pharmacist) who sends a reason gets 403; one who does not gets the 422 above. A reason is ignored when the sale is within the limit.

**Chat and task retention.** `php artisan privacy:scrub [--dry-run]` is the nightly job (03:30 Dhaka): it runs the audit scrub below and the two retention rules here. `chat_messages`: `body` becomes `[removed]` and `sender_id` (the phone number) becomes the one-way label `anon-` + the first 16 hex characters of **HMAC-SHA256(`channel|sender`, `PRIVACY_HASH_KEY`)** (one sender is still one conversation; without the secret key the number cannot be worked out, not even by trying every number, which a plain hash would allow). `PRIVACY_HASH_KEY` is its own secret in `.env` (32+ characters, never the APP_KEY, never in the database; `config/privacy.php`); if it is missing, too short or equal to the APP_KEY the chat scrub refuses to run (the command reports a failure and changes nothing in `chat_messages`; the audit and task parts still run). Do not change the key later: the same sender would get a different label; the row, id, channel, direction and `created_at` stay. `agent_tasks` (closed only): `summary` and `decision_note` become `[removed]`, phone numbers / e-mail addresses are masked in `title` and `error`, a chat request's title is blanked, and free text inside `input` / `proposal` / `result` (`display`, `written`, `text`, `note`, `phone`, `sender`, `reading`...) becomes `[removed]`; ids, numbers, links (`subject_*`, `order_id`, `prescription_id`), status and timestamps stay. `scrubbed_at` marks a processed row and each row is processed once. **Never touched:** open tasks (`proposed`, `approved`), tasks whose subject or proposal points to an online order that needs a prescription and has none verified (and is not cancelled) or to a pending prescription, and the chat messages of the customer who placed such an order (matched by phone). They become eligible on the next run after a pharmacist verifies the prescription or the order is cancelled. Each run that changes rows writes one `privacy.scrubbed` audit entry with the counts. `prescriptions.agent_reading` (the AI's suggested reading) is part of the prescription record and is not scrubbed.

**Dry run.** `php artisan privacy:scrub --dry-run` prints, per table (`audit_logs`, `chat_messages`, `agent_tasks`), the rows older than the setting, how many would change and how many are kept (still needed), plus up to 3 **already masked** examples per table (the report never repeats a phone number or message). `--as-of=YYYY-MM-DD` (dry run only; a real run refuses it) shows what would be scrubbed if it were that day. The dry run needs no key and changes nothing.

**Prescription files.** Uploads are stored on the private disk (`storage/app/private/prescriptions`), never on the public disk and never inside the web root; the private disk serves no URLs (`filesystems.disks.local.serve = false`, so there is no `/storage/...` route at all, not even a signed one). The only ways to read a file: `GET /api/prescriptions/{id}/file` for an **Admin or Pharmacist** (a Manager, Cashier, Delivery or a customer token gets 403, a guest 401; every opening is written to `prescription_access_logs`), and `GET /api/store/prescriptions/{id}/file` for the **customer who uploaded it** (another customer gets 403; a staff login is not a customer login). Both send `Cache-Control: private, no-store` and `X-Content-Type-Options: nosniff`. The list and detail endpoints (`GET /prescriptions`, `/prescriptions/{id}`) are **Admin and Pharmacist only** too (a Manager gets 403). **Online orders for a Manager:** on an order that needs a prescription, `GET /online-orders` returns only `id`, `order_no`, `status`, `total`, `requires_prescription` and `restricted: true` (no customer, items, address, note or payment), `GET /online-orders/{id}` returns 403, the search cannot match such an order by customer name or phone, and a Manager's action on it (cancel, refund...) answers with the same restricted shape. Orders without a prescription are unchanged. The customer opening their own file is not logged (decision 2). **Delivery role:** `GET /online-orders` and `/online-orders/{id}` return the delivery view (`restricted: "delivery"`): recipient name / phone, address, items, totals, payment method / status, `cod_amount`, courier; `prescriptions` and `batches` are empty, `note` and `refund` are null, `requires_prescription` is false.

**Audit privacy.** `php artisan audit:scrub [--days=N] [--dry-run]` (part of `privacy:scrub`) replaces personal free text (`prompt`, `result`, `message`,
`text`, `note(s)`, `patient*`, `phone`, `sender`, `email`, `address`, `body` keys) with `[removed]` and masks phone numbers and e-mail addresses in the
description and other text, for audit rows older than the retention. Rows are **never deleted**; `user_id`, `actor`, `action`, `subject`, `created_at`,
tokens / cost and everything under `meta.changes` / `before` / `after` (the old and new values) stay exactly as written; `scrubbed_at` marks the row.
It only updates `audit_logs`: sales, returns, payments, stock movements, customers and the controlled drug register are never touched.
Going forward the customer chat agent writes no text at all to the audit log (`prompt_chars`, `result_chars`, tools, tokens, cost only), and
`agent.*` entries have phone numbers and e-mail addresses masked in their description.

**Passwords.** `php artisan db:seed` creates the first Admin with `must_change_password = true`: until it chooses a new password only `/auth/*` and `/user` work
(403 `must_change_password` elsewhere). With `APP_ENV=production` the seeder refuses (`RuntimeException`) to run with the default `password123` or a weak
password: set `ADMIN_SEED_PASSWORD` (10+ characters, letters and numbers). An existing admin is never changed by re-seeding.

### What a receipt prints

The admin builds the receipt from `GET /sales/{id}` (or the `POST /pos/sales` response) and the
settings above: shop name, address, phone, BIN and licence; invoice number, date and time
(Asia/Dhaka), cashier and customer; each item with quantity, unit price and the **VAT rate it was
sold at** (`sale_items.tax_rate`, stored at sale time, so a reprint is unchanged if the medicine's
rate changes later); subtotal without VAT, VAT per rate, discount, total; each payment with its
reference, and cash tendered and change. 58 mm or 80 mm layout; English or Bangla labels.

## Online store API (`/api/store/*`)

Public endpoints need no login. Customer endpoints need `Authorization: Bearer <token>` from
`/store/auth/login` or `/store/auth/register`. Tokens belong to the separate **`customer` guard**:
a customer token is refused (403) on every staff route, and a staff token or browser session is
refused on every `/store/*` customer route. A request without a login always gets **401 JSON**
(also without an `Accept` header). Money is returned as strings with two decimals.

### Public

| Endpoint | Returns |
|---|---|
| `GET /store/settings` | shop name, address, phone, `licence_no`, `delivery_fee`, `online_rx_enabled`, `payment_methods` |
| `GET /store/home` | `featured` products and `categories` (with `product_count`) |
| `GET /store/categories` | top-level categories that have at least one listed (active, non-controlled) medicine, with the count |
| `GET /store/products?search=&category_id=&brand_id=&generic_id=&stock=in\|out&rx=only\|none&page=&per_page=` | the **whole** active, non-controlled master catalogue, in stock or not (in-stock first, then by name). Each row has `stock_status` (`in_stock` / `low_stock` / `out_of_stock`, calculated from unexpired batches and the medicine's reorder level), `sold_online`, `can_order_online` (= in stock **and** marked `is_online` **and** prescription rule), `can_request` (out of stock, for the Step 2 request button) and the price only matters when in stock. Controlled medicines are never in the list. Search uses the POS typo-tolerant matching |
| `GET /store/brands?q=`, `GET /store/generics?q=` | up to 20 names starting with `q`, for the filter boxes |
| `GET /store/products/{id}` | one product; when out of stock also `alternatives` and `alternatives_note`: only medicines that can be bought now, level 1 (same generic, strength, form) and level 2 (same generic, other strength or form, `alt_level: 2`, shown with a warning); level 3 (same class) is never shown. A **controlled** medicine answers with a stub (`controlled`, `store_only`, no price, stock, packs or alternatives, `can_order_online` and `can_request` false); an inactive or unknown id is 404 |

Every medicine that is `is_active` and **not controlled** is listed, with or without stock (an
inactive product is a 404 by id; a controlled one answers with the shop-only stub described above).
A product has `packs` (unit, strip, box with
`price` and `max_qty`, capped at 100), `in_stock`, `low_stock`, `stock_status`, `requires_prescription` and
`can_order_online` (false when out of stock, not marked `is_online`, or a prescription medicine while the setting `online_rx_enabled` is off).
Exact stock numbers are never exposed.

### Account (rate limited: 10 per minute on register and login)

- `POST /store/auth/register {name, phone, password}` and `POST /store/auth/login {phone, password}`
  return `{token, customer}`; `customer` has `phone_verified` and `linked_to_shop_customer`. Phones are
  normalised (`+8801712345678` is `01712345678`) and must be a Bangladesh mobile number.
- **Accounts are separate from the shop's customers.** Registering creates an **unverified**
  `store_accounts` row and never touches a shop customer, even when the phone matches. A new sign-up on a
  number whose earlier account was never verified replaces that account (its old logins stop working).
- **Phone verification (one-time code).** `POST /store/auth/otp/send` (logged in) sends a 6-digit code
  by SMS; `POST /store/auth/otp/verify {code}` checks it. Codes last 5 minutes, allow 5 wrong tries
  (then the code is burnt), work once, and at most 3 codes per phone and purpose are sent in 10 minutes
  (plus route throttles). Only after verification is the account **linked** to the shop customer with
  the same phone, and `GET /store/me/history` then lists that customer's in-store purchases (until then
  `{linked:false, purchases:[]}`). **Placing an order needs a verified phone** (403 with
  `code: "phone_not_verified"`).
- **Password reset** with the same codes: `POST /store/auth/password/forgot {phone}` (always the same
  answer, so it cannot be used to find accounts) and `POST /store/auth/password/reset {phone, code,
  password}`, which ends all old logins and also verifies the phone.
- SMS goes through `MessageProvider`. The default `fake` driver writes the message, including the code,
  to `api/storage/logs/laravel.log` (`MESSAGE_DRIVER=fake`); no real SMS gateway exists yet.
- `POST /store/auth/logout`, `GET /store/me`, `PUT /store/me {name}`.
- `GET/POST /store/addresses`, `PUT/DELETE /store/addresses/{id}` (own addresses only; one default).

### Checkout and orders

- `POST /store/checkout/quote {items, delivery_option}` returns totals, or 422 with the problem.
- `POST /store/orders {items:[{medicine_id, sale_unit, quantity}], delivery_option: delivery|pickup,
  payment_method: cod|bkash|nagad|sslcommerz, address_id | address{...}, note}` returns
  `{order, payment:{redirect_url, error}}`. Prices, VAT (added on top, like the POS) and the delivery
  fee are always calculated by the server. Refused (422, nothing created): unknown, offline or
  **controlled** medicines, a unit the medicine is not sold in, more than the sellable stock (two
  lines of the same medicine count together), and prescription medicines while `online_rx_enabled` is
  off. Stock is **not** taken at this point.
- `GET /store/orders`, `GET /store/orders/{order_no}` (own orders only).
- `POST /store/orders/{order_no}/pay` starts or restarts an online payment.
- `POST /store/orders/{order_no}/cancel` only while `pending` or `on_hold`.
- `POST /store/orders/{order_no}/prescriptions` (multipart: `file` jpg/png/pdf up to 5 MB,
  `doctor_name`, `issued_date`; at most 5 per order). Files go to the **private** disk.
- `GET|POST /store/payments/{provider}/callback?order=` is where a gateway sends the browser back.
  Nothing in the request is trusted: the gateway is asked whether the payment really happened, then
  the browser is redirected to `<STOREFRONT_URL>/orders/{order_no}?payment=success|failed`.

### Order statuses

`pending` (or `on_hold` when it holds prescription medicine) -> `confirmed` -> `packed` -> `shipped` ->
`delivered`, or `cancelled` before shipping. A prescription order stays `on_hold` until a pharmacist
verifies a prescription (then it becomes `pending`). **Confirming** takes the stock from the
earliest-expiring unexpired batches (FEFO, one `order_item_allocations` row per batch, a `sale`
stock movement each); an order paid online must be paid before it can be confirmed. Cancelling after
confirmation puts the stock back into the same batches (`return` movements). A paid online order that
is cancelled gets payment status `refund_due`: refunds are done by hand. Pickup orders skip shipping
(packed -> delivered). Cash on delivery is marked paid when the order is delivered.

### Staff endpoints

| Endpoint | Who |
|---|---|
| `GET /online-orders?status=&search=`, `GET /online-orders/summary`, `GET /online-orders/{id}` | Admin, Manager, Pharmacist, Delivery |
| `POST /online-orders/{id}/confirm`, `/pack`, `/ship {courier, tracking_no}`, `/cancel {reason}` | Admin, Manager, Pharmacist |
| `POST /online-orders/{id}/deliver` | also Delivery |
| `GET /prescriptions?status=`, `GET /prescriptions/{id}`, `GET /prescriptions/{id}/file` | Admin, Pharmacist (a Manager gets 403) |
| `POST /prescriptions/{id}/verify`, `/reject {reason}` | Admin, Pharmacist |

Opening a prescription file writes a row to `prescription_access_logs`. The file response is
`Cache-Control: private, no-store`.

### Delivery zones and charges

Off by default (`delivery_zones_enabled`, Admin only, audited, in `PUT /settings/business`): the flat `delivery_fee` applies exactly as before. **When on**, a home-delivery order needs a deliverable area; otherwise store pickup.

- **Locations** (`locations`): 8 divisions and 64 districts are seeded by the migration; areas / upazilas are imported (`POST /delivery/locations/import-areas`, CSV with columns `district`, `area`, optional `division`, `area_bn`; `preview=1` writes nothing; all-or-nothing; one audit entry). Public: `GET /store/locations?parent_id=` (divisions when no parent; only active places).
- **Shop district** = `branches.district_id` of the branch that serves the online store (`PUT /branches/{id}` with `district_id`, a district). It is the "inside city" district.
- **Partners** (`/delivery/partners`): `own_riders` or `courier` (a `CourierProvider` key: pathao, steadfast, redx, manual; sandbox only until verified). **Zones** (`/delivery/zones`): `kind` inside (shop district and its areas, own riders) or outside (any other district, courier), `is_serviceable`, partner, `cod_allowed`, `free_delivery_threshold`, `estimated_time`, `is_active`, and `location_ids` (districts or areas). A place belongs to **one zone only** (422 otherwise); the zone of an address is the one linked to its **area**, else the one linked to its **district**.
- **Rates** (`delivery_rates`): `base_charge` + `extra_per_item` (for every item after the first; items = packs in the cart) from `effective_from` (a shop calendar day, **today or later**, never the past). `POST /delivery/zones/{id}/rates` adds a row for a new day (old rows are kept) or replaces the row of the same day; `GET /delivery/zones/{id}/rates` is the history. The rate in force is the latest one that has started. `GET /delivery/rates/export` downloads a CSV (`zone,kind,base_charge,extra_per_item,effective_from`) and `POST /delivery/rates/import` takes `zone,base_charge,extra_per_item,effective_from` (the last two optional); `preview=1` lists every bad row (unknown zone, bad amount, bad or past date, duplicates) and changes nothing; applying runs in **one transaction and refuses a file with any bad row**. Every rate change is audited with old and new values (`delivery.rate_changed`, plus `delivery.rates_imported`); zones, partners, areas and places have their own audit actions.
- **Checkout** (`POST /store/checkout/quote` takes `district_id`, `area_id`; `POST /store/orders` takes `address.district_id`, `address.area_id`, or a saved address that has them): the response has `delivery` (`zone_name`, `kind`, `partner_name`, `estimated_time`, `cod_allowed`, `free`, `free_delivery_threshold`) and `delivery_fee`. **No usable area** (no district, no zone, zone off, not serviceable, no active partner, or no rate started yet) is `422` with `errors.delivery_area` = "We can't deliver to this area yet. You can choose store pickup instead."; pickup is always allowed and is free. A zone with `cod_allowed = false` refuses `payment_method = cod` (422).
- **On the order** (own columns, copies that later changes never touch): `delivery_fee` (its own line, never inside the goods lines; not VAT-taxed in either VAT mode, as before), `delivery_zone_id`, `delivery_partner_id`, `delivery_zone_name`, `delivery_eta`, `ship_division`, `ship_district`; the order JSON has `delivery_zone` and `address.division` / `address.district`. Shipping without a chosen courier uses the zone partner (`own riders` = manual).
- **Staff** (all Admin only, 403 for everyone else): `GET /delivery/locations/export` (CSV of every place), `PUT /delivery/locations/{id}` (rename a division, district or area, Bangla name, switch off; audited with old and new names; 422 on a repeated name under the same parent), `GET /delivery/status`, partners, zones (`DELETE` only when no order used the zone, else 409), rates, locations (`GET /delivery/locations`, `PUT /delivery/locations/{id}` to fix a spelling or switch a place off).
- `php artisan delivery:demo` creates SAMPLE partners, five zones and rates (clearly marked, not real prices) and does not switch zones on.

### Online order invoice (PDF)

`GET /online-orders/{id}/invoice` (Admin, Manager, Pharmacist; 403 for a Manager on a prescription order, for Cashier, Delivery and customers) and `GET /store/orders/{order_no}/invoice` (the customer's own order; 404 for someone else's or a cancelled one) return `application/pdf` (`Cache-Control: private, no-store`). Contents and rules: see docs/decisions.md, "Item 6".

### Medicine requests (customer side)

A customer asks for a medicine the shop does not have. **A request never reserves stock and never takes payment.** All three endpoints need the customer login; creating needs a **verified phone** (403 with `code: phone_not_verified` otherwise).

| Endpoint | Does |
|---|---|
| `POST /store/requests` `{medicine_id}` or `{name, strength?, dosage_form?}`, `quantity?` (1-1000), `note?` (500 chars) | Creates a request (status `new`). Refused (422) when: the medicine is **controlled** (by id, or a typed name / generic that matches a controlled medicine: "Available in store only, with prescription"), it is **in stock** (order it instead), or the same phone already has an **open** request (new / contacted / available) for the same medicine (or the same free-text name and strength). A typed name equal to a catalogue medicine is linked to it. **Rate limit:** 5 per hour per phone and 10 per hour per IP (429) |
| `GET /store/requests` | The customer's own requests |
| `POST /store/requests/{id}/cancel` | Cancels the customer's own open request (404 for someone else's) |

### Medicine requests (staff side, Admin / Manager / Pharmacist; Cashier and Delivery get 403)

| Endpoint | Does |
|---|---|
| `GET /medicine-requests?status=&medicine_id=&search=&from=&to=&per_page=` | Paginated list (dates are shop days, Asia/Dhaka) |
| `GET /medicine-requests/summary` | `counts` per status and `demand`: open requests grouped by medicine (or typed name), most requested first |
| `PUT /medicine-requests/{id}` `{status?, assigned_to?, staff_note?}` | Statuses: new, contacted, available, cancelled, fulfilled. Audit entry `medicine_request.updated` with old / new status |
| `POST /medicine-requests/{id}/notify` | Sends "it is available" through `MessageProvider` (fake driver: written to the log). Only for status `available` (422 otherwise). Audit `medicine_request.notified` (no phone number in the text) |

**Retention:** `request_retention_days` (Admin only, audited, default 90, minimum 30; `PUT /settings/business`). The nightly `php artisan privacy:scrub` blanks the customer name, phone, note, staff note and IP, and clears the link to the customer's store account (`store_account_id` becomes null), of requests that are `fulfilled` or `cancelled` and were closed more than that many days ago (`closed_at`; the clock stops if a request is reopened). Rows, ids, the medicine link, the typed medicine name, status, quantity and all timestamps stay; `scrubbed_at` marks a done row; open requests (new, contacted, available) are never touched. `privacy:scrub --dry-run [--as-of=YYYY-MM-DD]` has a `medicine_requests (closed)` line and masked examples.

When a sellable batch (not expired, quantity above zero) is created, or a batch's quantity goes up, every `new` / `contacted` request for that medicine becomes `available` (closed ones stay closed). `GET /dashboard` has `requests` (`new`, `available`, `top_missing`) for Admin, Manager and Pharmacist; the reorder agent adds an information proposal "Customers are asking for N medicines you do not stock" (it orders nothing).

### Providers (sandbox only)

Configured in `api/config/store.php` and `.env`. Every driver points at the provider's **sandbox**
URL; there is no switch for live ones.

- `PaymentProvider`: `cod` (works), `sslcommerz`, `bkash`, `nagad`. Without keys a driver says
  "not configured" and the order is still saved (the customer can retry from the order page).
- `CourierProvider`: `manual` (default; staff type a tracking number, or `MAN-<order_no>` is made up),
  `steadfast`, `pathao`, `redx`. A courier that is not configured or refuses leaves the order packed.
- `MessageProvider`: interface plus a fake driver that only logs (for OTP later).

The gateway and courier drivers were written from the providers' public documentation and are tested
only with faked HTTP answers. **None has been run against a live sandbox, and the Nagad driver is
the least certain** (RSA signing written from memory). Treat them as unverified until each is
tried with real sandbox keys.

### New settings keys

`online_rx_enabled` (`"0"`/`"1"`, default off) and `delivery_fee` (default `60.00`), saved with
`PUT /settings/business`.

### Refunds of cancelled paid online orders

A paid online order that is cancelled gets payment status `refund_due`. The shop pays the customer back
outside the system, then a Manager or Admin records it:

- `POST /online-orders/{id}/refund {method: bkash|nagad|card|bank|cash, reference, note}` writes one
  `order_refunds` row (a payment reversal of the whole order amount, with who and when) and sets the
  payment status to `refunded`. A reference (the refund's transaction ID) is required unless the method is `cash`.
- `GET /online-orders/refunds?from=&to=` lists the reversals (and their total) for the reports; the
  staff order detail also carries a `refund` object.

### Saved cart (signed-in customers)

`GET|PUT|DELETE /api/store/me/cart` and `POST /api/store/me/cart/merge` (customer login; always the caller's own cart). Body `{items: [{medicine_id, sale_unit: unit|strip|box, quantity 1-999}]}` (at most 50 lines): PUT replaces, merge adds the browser's guest lines (a line in both keeps the larger quantity). Answer `{lines: [{medicine_id, name, strength, sale_unit, quantity, price (one pack, today), max_qty (from stock now), requires_prescription, available}]}`. Nothing is reserved; checkout checks everything again. Controlled, review-held and inactive medicines and packs not sold are never kept; lines not changed for 90 days are forgotten.

### Payment webhooks (off by default)

Switched on only in `.env`; never tested against a live sandbox. A message is processed once (a repeat answers `already received`). **No notification marks an order paid on the sender's word.**

- `POST /api/webhooks/payments/sslcommerz` (`SSLCOMMERZ_IPN_ENABLED`; fields `tran_id`, `val_id`, `status` ...; source address in `SSLCOMMERZ_IPN_IPS`, default the documented sandbox address, empty = no check). SSLCommerz documents the notification but no signature, so the payment is confirmed with its validation API (the same check as the browser callback); a notification never marks a failure. 503 when it cannot be checked (nothing remembered).
- `POST /api/webhooks/payments/bkash` (`BKASH_WEBHOOK_ENABLED` and `BKASH_WEBHOOK_TOPIC_ARN`; SNS style JSON, `text/plain`). Checks the topic, the signature (AWS SNS rules, version 1 SHA1 or 2 SHA256, certificate only from `https://sns.<region>.amazonaws.com/*.pem`) and that the message is at most 24 h old; a signed subscription confirmation is confirmed (Amazon addresses only). A payment notice is **only recorded** (audit `payment.webhook`; transaction id, amount, invoice; no phone number): staff check it in the bKash portal.
- Pathao, Steadfast, RedX and Nagad publish no webhook documentation (searched 2026-12-01), so none is built.
- `GET /api/settings/integrations` (Admin): drivers (keys filled in or not, never the keys; `verified` false until a real sandbox run, shown as "Unverified until sandbox-tested"), webhooks on / off, SMS driver.

## Purchasing

### Purchase orders (`/purchase-orders`)

Admin and Manager create and change; Admin, Manager and Pharmacist can read.

- `GET /purchase-orders?search=&status=&supplier_id=` (search: PO number or supplier), `GET /purchase-orders/{id}`.
- `POST /purchase-orders` and `PUT /purchase-orders/{id}` (draft only): `{supplier_id, order_date, expected_date,
  notes, items:[{medicine_id, purchase_unit: unit|strip|box, quantity, pack_cost}]}`. `pack_cost` is what the
  supplier charges for ONE pack of that unit. The server stores the quantity in the smallest unit (`base_qty`) and the cost
  per smallest unit (`unit_cost`, 4 decimals; `batches.purchase_price` also keeps 4 decimals). A medicine can be on an order
  once per unit; a unit the medicine is not packed in is refused.
- `POST /purchase-orders/{id}/send` (draft with at least one item), `POST /purchase-orders/{id}/cancel` (draft or sent, before any receipt).
- Statuses: `draft` -> `sent` -> `partially_received` -> `received`, or `cancelled`. The two "received" statuses are set by goods received.
- PO numbers look like `PO-20261123-000012`.

### Goods received (`/goods-receipts`)

- `GET /goods-receipts?search=&supplier_id=&from=&to=` (search: GRN number, supplier invoice number, supplier name), `GET /goods-receipts/{id}`:
  Admin, Manager, Pharmacist.
- `POST /goods-receipts` (Admin, Manager): `{supplier_id, purchase_order_id?, received_date (not in the future), supplier_invoice_no, notes,
  items:[{medicine_id, purchase_order_item_id?, batch_no, mfg_date?, expiry_date, purchase_unit, quantity, pack_cost}]}`.
  In ONE transaction every line creates a batch (`batches.purchase_price` = cost per smallest unit) and a `purchase` stock movement that
  references the receipt, and the receipt total is what is owed to the supplier.
- Refused (422, nothing saved): an expiry date that is today or earlier, a batch number the medicine already has (also twice in one request),
  a purchase order of another supplier or not `sent` / `partially_received`, a line that is not on the purchase order, and receiving more
  than is still outstanding on a purchase order line. Extra stock is received without a purchase order.
- A purchase order becomes `partially_received`, or `received` once every line is complete.
- GRN numbers look like `GRN-20261123-000012`.

### Supplier returns (`/supplier-returns`)

- `GET /supplier-returns?search=&supplier_id=` (Admin, Manager, Pharmacist); `POST /supplier-returns` (Admin, Manager):
  `{supplier_id, batch_id, purchase_unit, quantity, reason (required), credit_amount?}`.
- The stock leaves the chosen batch through a `supplier_return` stock movement (negative, referencing the return); the batch can be expired.
  Refused (422): more than is left in the batch, a unit the medicine is not packed in, and a supplier other than the one that delivered the batch
  (batches that did not come from a goods receipt can go to any supplier).
- `credit_amount` is what the supplier credits; if left out it is the batch's cost x quantity. The credit lowers what is owed to the supplier (supplier dues).
- Return numbers look like `SR-20261123-000012`. `pos:demo --fresh` refuses to run when goods received or supplier returns refer to demo batches.

### Supplier dues and payments

What is owed to a supplier is **calculated, never stored**: goods received - return credits - payments.

- `GET /supplier-dues?owed=1` (Admin, Manager, Pharmacist): one row per supplier with activity (`purchased`, `credits`, `paid`, `balance`) and `total_owed`.
- `GET /supplier-dues/{supplier}`: totals plus the ledger (deliveries, return credits, payments) oldest first with a running balance.
- `POST /supplier-payments` (Admin, Manager): `{supplier_id, amount, method: cash|bank|bkash|nagad, reference, paid_date, note}`.
  The reference (bank slip / transaction ID) is required unless the method is `cash`. A payment larger than what is owed is refused (422).
  Payments are not linked to a cash register shift (see docs/decisions.md).

## Customer dues (baki khata)

- **Selling on account.** `POST /pos/sales` accepts a payment `{method: "due", amount}` (no reference). It needs a `customer_id`; the due amount
  counts like card / bKash / Nagad (it cannot be more than the bill, only cash gives change), so cash + due or card + due can be mixed. A
  `payments` row with method `due` is stored (payment amounts still add up to the sale total) and a `charge` line is written to `customer_dues`.
- **Balance** = charges - payments received - credits, calculated from `customer_dues` (append-only), never stored. A negative balance means the
  shop owes the customer (goods were returned after they had paid part).
- `GET /customer-dues?search=&owed=1|0` (default only customers who owe) with `total_owed`; `GET /customers/{id}/dues` balance and ledger;
  `POST /customers/{id}/due-payments {amount, method: cash|card|bkash|nagad, reference, note}`. Admin, Manager, Pharmacist, Cashier.
- A payment cannot be more than the balance. **Cash** needs the receiving user's open shift and is counted in that shift's expected cash; card /
  bKash / Nagad need a transaction reference that was never used before (checked against sales payments and earlier due payments) and are
  counted in the shift's totals when the user has one open.
- **Returns** of a sale made partly on account refund the due share as a `credit` line (it is taken off the balance, nothing is paid out); the
  `sale_return_refunds` row has method `due`.
- Storefront: `GET /store/me/history` also returns `dues: {balance, entries}` once the account's phone is verified and linked.
- No credit limit exists (see docs/decisions.md).

## Expenses

Admin and Manager only.

- `GET /expense-categories`, `POST /expense-categories {name}`, `PUT /expense-categories/{id}`, `DELETE /expense-categories/{id}` (refused while the category has
  expenses). A starting list (Rent, Salaries, Electricity and water, Transport, Repairs and maintenance, Marketing, Licences and fees, Other) is created by the migration.
- `GET /expenses?from=&to=&category_id=&search=` (search: note) paginated, with `summary.total` of everything matching;
  `POST /expenses` and `PUT /expenses/{id}`: `{expense_category_id, amount (> 0), method: cash|bank|bkash|nagad|card, expense_date (not in the future), note}`;
  `DELETE /expenses/{id}`.
- `expense_date` is the shop's calendar day (Asia/Dhaka), so reports filter by plain dates.

## Reports

`GET /reports` lists the reports the signed-in user may open; `GET /reports/{report}?from=&to=&group_by=&days=&format=json|xlsx|pdf` returns one.
Admin and Manager open all of them; a Pharmacist only `stock-value`, `expiry` and `controlled-register`; others get 403. Dates are the shop's
calendar days (Asia/Dhaka), both ends included. `format=xlsx` / `pdf` download the same data (the PDF labels amounts BDT). Every report returns
`{title, subtitle, columns:[{key,label,type}], rows, totals, notes}`.

| Report | Filters | What it shows |
|---|---|---|
| `sales` | from, to, `group_by` day / cashier / method / medicine | counter sales: bills, total incl. VAT, discounts, VAT, returns (counted against the sale they came from), net; by method: received and refunded |
| `purchases` | from, to | per supplier: deliveries, purchased, return credits, net |
| `stock-value` | (as of now) | per medicine: quantity, expired quantity, value at batch cost and at selling price |
| `expiry` | `days` 0 / 7 / 30 / 60 / 90 / 180 / 365 | expired and expiring batches with their value |
| `profit-loss` | from, to | revenue (excl. VAT) - returns + delivered online orders, cost of goods from batch purchase prices, gross profit, delivery fees, expenses by category, net profit |
| `vat` | from, to | output VAT per rate: counter, online (delivered), VAT returned, VAT to pay |
| `controlled-register` | from, to | the controlled drug register for DGDA |
| `customer-dues` | - | customers who owe (baki khata) |
| `supplier-dues` | - | what is owed to suppliers |

VAT and revenue come from the amounts stored on each sale / order item (after discounts, in the VAT mode of that sale), so they never change
when the setting changes. Online orders count on the day they are delivered; an online refund (cancelled paid order) is shown in the profit and
loss report for information only, because that order was never revenue.

## Dashboard

`GET /dashboard` returns only what the signed-in role may see (other parts are `null`):

| Part | Roles | Content |
|---|---|---|
| `sales` | Admin, Manager | today / this month counter sales (total net of refunds, bills), yesterday's total, online orders placed today |
| `chart` | Admin, Manager | total sales per Dhaka day for the last 14 days |
| `top_sellers` | Admin, Manager | top 6 medicines of the last 30 days (quantity net of returns, revenue incl. VAT) |
| `dues` | Admin, Manager | what customers owe, what is owed to suppliers |
| `stock` | Admin, Manager, Pharmacist | medicines, stocked, low, out of stock, batches expiring within 30 days, expired batches with stock |
| `purchases` | Admin, Manager, Pharmacist | open purchase orders |
| `orders` | Admin, Manager, Pharmacist, Delivery | online orders by stage |
| `recent_sales` | Admin, Manager, Pharmacist, Cashier | the last 6 sales |

"Low stock" and "out of stock" count medicines that have had stock (at least one batch) and are active: low = sellable stock above 0 and at or below the reorder level.

## AI agents

Agents are classes in `api/app/Agents/` (system prompt, tools, schedule). They **only propose**: a proposal is a row in `agent_tasks`
(`proposed` -> `approved` -> `done`, or `rejected` / `failed`). Nothing changes stock, money or orders until a person approves it.

- `GET /agents` (Admin, Manager, Pharmacist): the agents with schedule, approver roles and how many proposals wait.
- `GET /agent-tasks?status=&agent=`, `GET /agent-tasks/{id}`: the Agent Inbox. Each task has `title`, `summary` (plain language), `proposal`
  (`display` lines say what approval will do), `result`, `error`, and `can_decide` for the caller.
- `POST /agent-tasks/{id}/approve {note}` carries the action out now (if it cannot run the task becomes `failed` with the reason, 422);
  `POST /agent-tasks/{id}/reject {reason}`. Only roles listed for that agent (and Admin) can decide; others get 403. A decided task cannot be decided again.
- `POST /agents/{agent}/run` (Admin, Manager): run a scheduled agent now. `php artisan agents:run [agent]` does the same from the command line; the
  scheduler runs each agent on its own schedule (needs `php artisan schedule:run` every minute, see docs/setup.md).
- **Model.** `AGENTS_DRIVER=fake` (default) uses a built-in fake model: no network, no key, no cost. `AGENTS_DRIVER=live` calls the AI provider and needs
  `AI_API_KEY` and `AI_MODEL` in `.env` (the model name is never in the code); optional `AI_PRICE_INPUT` / `AI_PRICE_OUTPUT` (USD per
  million tokens) for the cost log. The real driver has never been run against the live API.
- **Audit log.** Every model call is written to `audit_logs` (actor `agent`): prompt, tools used, result, model, token counts and cost. So are
  proposals, approvals, rejections and failures. `audit_logs` is append-only (the model refuses update and delete).

### The six agents

| Agent | Runs | Proposes | Approving does | Who approves |
|---|---|---|---|---|
| `reorder` | daily 08:00 | one purchase order per supplier (stock at or below reorder level, sales of the last 30 days, 21 days of cover, minus what is already on order; supplier and price from the last delivery) | creates a **draft** purchase order (not sent) | Manager, Admin |
| `expiry` | daily 07:30 | write off an expired batch; return a batch expiring in 15 to 90 days to its supplier; one list of batches expiring within 30 days (information) | expiry write-off movement / supplier return / nothing | Manager, Admin |
| `prescription_reader` | when a prescription is uploaded | a reading: medicines as written, matches in the catalogue, unclear items | saves the reading on the prescription for the pharmacist. **Never verifies it.** Off by default (setting `rx_image_to_ai_enabled`, Admin only) | Pharmacist, Admin |
| `order_assistant` | when an online order is pending (placed, paid, or its prescription verified) | confirm the order with the batch picking (earliest expiry first), or a shortage note | the normal "confirm order" step (takes the stock) | Admin, Manager, Pharmacist |
| `customer_chat` | when a customer writes on WhatsApp / Messenger | a pharmacist hand-off, or an order request | records the hand-off, or creates a pending **pickup** order (pay on collection) for the verified account with that phone number | Admin, Manager, Pharmacist |
| `weekly_report` | Sunday 09:00 | nothing to approve: a finished plain-language summary of the week in the Inbox | - | - |

**Chat webhooks.** `GET|POST /webhooks/whatsapp` and `/webhooks/messenger`. The GET answers Meta's handshake with the verify token. Every POST needs a valid
`X-Hub-Signature-256` (HMAC-SHA256 of the raw body with the app secret); with no secret configured the endpoint refuses (403), except on a local or test machine with
the fake channel driver. At most 20 messages a minute are handled per sender; the endpoint always answers 200 so Meta does not retry. `CHAT_CHANNEL_DRIVER=fake`
(default) only logs the replies; `real` sends through the WhatsApp Cloud API / Messenger Send API with the keys in `.env`.

**Chat limits (in code, not only in the prompt).** A health question (English and Bangla keywords: dose, side effects, pregnancy, symptoms, "can I take"...) is not
answered: the customer is told a pharmacist will contact them and a hand-off proposal is made. A reply that looks like dosing instructions is replaced the same way.
Prescription-only and controlled medicines are never offered or ordered through chat. Order status is shown only to the verified online account whose phone number is the
WhatsApp sender; Messenger senders cannot be matched, so they get no order information. Conversations are stored in `chat_messages`.

**Queue.** The event-driven agents run on the queue (`php artisan queue:work`; with `QUEUE_CONNECTION=sync` they run at once). A failure never stops the checkout, upload or payment that triggered it.

## Refill reminders

Strictly opt-in. A customer needs a **verified phone** and must switch reminders on first; switching off stops all of them at once.

- `GET /store/reminders` -> `{opt_in, can_opt_in, reminders:[{id, medicine, interval_days, next_due_date}]}`.
- `PUT /store/reminders/consent {opt_in}`; `POST /store/reminders {medicine_id, interval_days (7 to 365)}` (needs opt-in; not for controlled or inactive medicines; the same
  medicine again just changes the interval); `DELETE /store/reminders/{id}`.
- `php artisan reminders:send` (scheduled daily at 10:00, shop time): for reminders that are due, whose account opted in and is verified, sends **one message per customer
  a day** listing the medicines, then moves each reminder on by its interval. A message that could not be sent stays due and is tried again the next day.
  Messages go through `MessageProvider` (the fake driver only writes them to `storage/logs/laravel.log`) and only say that it may be time to refill: no dosing or medical advice.

## Branches and stock transfers

A single shop has just the **Main Branch** (made by the migration; every existing row belongs to it) and never notices any of this.

- **Branch-scoped data.** `branch_id` is on users, batches, stock movements, sales, cash shifts, online orders, goods receipts and supplier returns. A staff request works in the
  user's branch (`users.branch_id`, empty = main): batches (the stock) are filtered by a global scope, so the POS, stock pages, expiry pages, FEFO picking and alternatives only see
  that branch's stock; new rows are filed under it; the sales and purchases lists show the branch's own rows. History keeps working across branches (a sale's batch is still
  shown to another branch). Customers, medicines, suppliers, purchase orders and the reports / dashboard are company-wide.
- An **Admin** can work in another branch or in all of them: send `X-Branch-Id: <id>` or `all` (the admin header switcher does). For everyone else the header is ignored.
- **The online store** (store API, webhooks, the event-driven agents) works in the branch set by `online_branch_id` (default the main branch); online orders are filed under it.
- `GET /branches` (every staff member): `{my_branch_id, current_branch_id, branches[{id, name, code, is_main, is_active, is_online, staff}]}`.
  Admin: `POST /branches {name, code, address, phone}`, `PUT /branches/{id}` (a branch with stock or staff cannot be switched off; neither can the main branch or the online one),
  `POST /branches/{id}/online`. `GET /auth/me` includes the user's `branch`.
- `batches` are unique per medicine, **branch** and batch number, so the same batch can exist in two branches.
- **Transfers.** `POST /stock-transfers {from_branch_id? (Admin only), to_branch_id, note, items:[{batch_id, purchase_unit, quantity}]}` makes a `pending` request (no stock moves);
  `POST /stock-transfers/{id}/approve` (Admin, or a Manager of the sending branch who did not make the request) moves it in one transaction: a negative `transfer` movement on the
  source batch and a positive one on the destination batch (same batch number, expiry date and cost; it is created or topped up); `POST .../reject {reason}` (approver or requester).
  `GET /stock-transfers?status=` lists the transfers that involve the caller's branch (an Admin sees all). Approval re-checks the stock and refuses if it is gone.

## Staff accounts and passwords

- `GET /staff?search=&role=&active=` and `GET /roles` (Admin, Manager). `POST /staff {name, email, password, roles[], branch_id}`, `PUT /staff/{id} {name, email, roles[], branch_id, is_active}`,
  `POST /staff/{id}/reset-password` (Admin only). New accounts must choose their own password at the first login. Accounts are never deleted: they are switched off (`is_active`).
- Passwords: at least 10 characters with letters and numbers. `POST /auth/password {current_password, password, password_confirmation}` changes your own and signs your other devices out.
  A reset gives a generated temporary password (returned once) and ends the person's sessions and tokens; until they change it, every staff route answers 403 `must_change_password`
  except `/auth/*`. A switched-off account cannot log in, and its existing sessions and tokens stop working at once.
- Safety rules: the last active Admin cannot lose the Admin role or be switched off; you cannot switch off your own account. Changes are written to the audit log
  (`staff.created`, `staff.updated`, `staff.roles_changed`, `staff.password_reset`, `staff.password_changed`).
- **Roles are fixed** (Admin, Manager, Pharmacist, Cashier, Delivery); what each may do is enforced by the policies. `GET /roles` also returns `config/capabilities.php`, a written list of what each
  role can do, shown on the Permissions page. There is no editable permission set.

## Security: rate limits, audit log, idle timeout, stock adjustments

- **Rate limits.** Staff login: 10 a minute per address and 5 a minute per account name and address (429 after that). Staff API: 600 a minute per user. Store API: 120 a minute per address
  (register / login / OTP / password reset also have their own tighter limits); checkout: 20 a minute per customer. Chat webhooks: 120 a minute plus 20 messages a minute per sender.
- **Webhook signatures.** The WhatsApp and Messenger webhooks need a valid `X-Hub-Signature-256` (HMAC-SHA256 of the raw body with the app secret); payment gateway callbacks never trust the browser and re-check with the
  gateway.
- **Audit log** (`GET /audit-logs?action=&actor=&user_id=&from=&to=&search=`, Admin only, read-only, append-only). Written for: staff created / changed / roles changed / password reset or changed, price changes
  (`medicine.price_changed` with old and new MRP, selling price, VAT rate), stock adjustments, expired write-offs, supplier returns, goods received, stock transfers, sales returns, controlled medicine sold, discount above the
  shop limit, cash shifts closed (with the difference), online order refunds, supplier and customer payments, expenses (created, changed, deleted), business settings changes, failed logins, and every AI agent call and decision.
- **Idle timeout.** `session_timeout_minutes` in Settings > Business (default 120, 5 to 1440): a browser session idle for longer is signed out (401 `idle_timeout`) and the admin returns to the login page. API tokens are not affected.
- **Stock adjustments.** `GET /stock-adjustments`, `POST /stock-adjustments {batch_id, direction: increase|decrease, purchase_unit, quantity, reason}` (Admin, Manager): an `adjustment` stock movement of the batch of the branch being
  worked in, never below zero, audit-logged with before and after.

## Health and operations (deployment)

### `GET /health` (public, outside `/api`)
For an uptime monitor. No login, no private data: only `ok` / `fail` per part, no version, counts, names or paths. `200` when everything works, `503` otherwise. `Cache-Control: no-store`, 60 requests a minute per address.

```json
{ "status": "ok", "checks": { "database": "ok", "queue": "ok", "storage": "ok" } }
```
In production (`APP_ENV=production`, queue not `sync`) it also has `"worker"` and `"scheduler"`: `fail` when the queue worker / the scheduler has not reported in the last 5 minutes. (`GET /up` is Laravel's own bare liveness check.)

### Commands (no HTTP)
- `php artisan pharmaflow:preflight`: read-only go-live check, prints PASS / FAIL / WARN per item, exit code 1 on any FAIL (list: docs/deploy.md section 17).
- `php artisan pharmaflow:heartbeat [--print]`: version, last sale time, last backup time and age, disk space, queue state (pending, failed, worker and scheduler age). Sends it as JSON **only** to `HEARTBEAT_URL`; with no URL it prints and sends nothing. Scheduled daily only when the URL is set.
- `php artisan pharmaflow:tick`: every minute from the scheduler; leaves the timestamp the preflight and `/health` read. The queue worker leaves its own timestamp (every 30 seconds) in the same way.

### Settings added (Admin, audited): `catalogue_verified`, `vat_confirmed`
Both default `0`. They record the owner's / accountant's confirmation (docs/go-live-checklist.md parts A and C); the preflight FAILS until they are `1`. `bangla_digits` (earlier) is public in `GET /api/store/settings`.

### Headers and limits
Every API answer carries `X-Content-Type-Options`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Permissions-Policy`, and (not on PDFs) `Content-Security-Policy: default-src 'none'`; `Strict-Transport-Security` over HTTPS and in production. Staff login is locked after 20 wrong tries in 15 minutes per account (HTTP 429 with `Retry-After`). Prescription uploads are checked by content (JPEG, PNG, PDF; 5 MB).

### Alerts, health details and backup verification

- `GET /health/details`: 404 unless `HEALTH_TOKEN` (32+ characters) is set; then only with the header `X-Health-Token`: database, storage, disk, queue (pending, failed, worker / scheduler ages), backup age, version. No names, paths or amounts.
- `php artisan ops:check` (every 10 minutes): no backup or older than 24 h, a job waiting over 15 minutes or a silent worker, less than 10% disk free. `backup:run` and `backup:verify` failures alert too. Alerts are logged (`critical`) and e-mailed to `ALERT_EMAIL` when set (with `MAIL_MAILER=log` nothing is sent); the same problem repeats at most every 6 hours.
- `php artisan backup:verify [file]` (weekly): checks the newest zip, restores its database into a temporary sqlite file or a new `pharmaflow_verify_<random>` MySQL / MariaDB database (dropped afterwards; never the shop's), checks the key tables, users and migrations, and prints PASS or FAIL. `backup:prune` stays a dry run unless `--apply`.

## Shop basics (identity, content pages, photos, tracking, SEO)

Staff (Sanctum session or token):
- `GET/PUT /api/settings/identity` (Admin): shop name (English / Bangla), address, phone, WhatsApp, email, map link, social links, DGDA licence, BIN, opening hours (per day `closed | 24h | hours`, at most two ranges, a close not after the open means after midnight, overlaps refused). `POST/DELETE /api/settings/identity/{logo|favicon}`. Audited (who, old, new).
- `GET /api/content-pages`, `GET/PUT /api/content-pages/{slug}` (Admin, Manager), `POST /api/content-pages/{slug}/review` (Admin only). Text is cleaned on save and on output; an edit clears the review; a page still holding the TEMPLATE notice cannot be reviewed.
- `POST /api/medicines/{id}/image`, `PUT` (alt text), `DELETE` (Admin, Manager); bulk: `POST /api/medicine-images/bulk/preview`, `GET /api/medicine-images/bulk/{batch}/{key}`, `POST /api/medicine-images/bulk/apply`.

Public (`/api/store/*`, rate limited):
- `GET /api/store/settings` shop details; `GET /api/store/pages` (`slug`, `title`, `indexable` = reviewed); `GET /api/store/pages/{slug}` (language from `X-Language` or the saved language).
- `GET /api/store/medicine-images/{token}/{width}[/webp|/avif]` (immutable cache). Only **approved** pictures. Controlled medicines never have a photo.
- `POST /api/store/orders/track {order_no, phone}`: no login. Limits: per address 10 a minute and 40 an hour, per order number 8 an hour, per phone 15 an hour (HTTP 429). Any mismatch gives the same 404 text. Shows status, items, area and district (never the street), courier tracking and a 15-minute signed invoice link `GET /api/store/track/invoice/{order}`.
- Storefront (not the API): `/sitemap.xml`, `/robots.txt`, `/opengraph-image`; see docs/decisions.md "Step 5".

## Editable storefront (Storefront menu in the admin)

Staff (Admin and Manager; Cashier, Pharmacist and Delivery get 403). Everything edits the DRAFT; only the published version is public.
- `GET /api/storefront/draft` the draft: `sections[]` (`type`, `enabled`, `settings`), `menus.header|footer` (two levels: `label_en`, `label_bn`, `url`, `children`), `theme`, `seo`, `warnings[]` (`bangla_missing`, `alt_missing`), `section_types`, `icons`, `has_changes`, `live_is_sample`.
- `PUT /api/storefront/draft {sections?, menus?, theme?, seo?}` replaces the parts sent. Everything is checked first (422 with the field path, e.g. `sections.0.settings.slides.0.link`); nothing is saved on an error. `theme` and `seo` are Admin only (a Manager sending different values gets 403; the unchanged values are fine). Theme: `brand_color` (4.5 : 1 with white), `accent_color` (4.5 : 1 with the brand colour), `button_style` square | rounded, `font_scale` 0.9 to 1.15.
- Section types: `hero` (1 to 5 slides: `title_*`, `subtext_*`, `button_*`, `link`, `image`), `announcement` (`text_*`, `link`, `start_date`, `end_date`), `trust_strip` (1 to 4 items, `icon` from `icons`), `category_tiles` (`tiles[{category_id,image}]`), `medicine_row` (`source` manual | newest | most_requested | category | brand, `limit` 1 to 24, `medicine_ids`, `category_id`, `brand_id`), `request_banner`, `delivery_strip`, `text_block` (rich text), `contact_hours`, `faq_list`. English fields are required where marked, Bangla is optional (English is shown when it is empty). Links: https, http, tel, mailto or a shop path.
- `POST /api/storefront/publish {confirm_warnings?, note?}`: makes the draft live in one transaction and keeps the previous version. With warnings and no confirmation: 422 `{message, warnings}`; only an Admin may confirm. Medicines that are not allowed are taken out of manual rows (`removed_medicines`). Calls the storefront's `/revalidate` when `STOREFRONT_REVALIDATE_SECRET` is set.
- `GET /api/storefront/versions`, `POST /api/storefront/versions/{id}/restore` (copies into the draft, nothing goes live), `POST /api/storefront/draft/discard`.
- `POST /api/storefront/preview` returns `{token, url}`: a 30-minute link `<storefront>/preview?token=` that shows the draft to whoever has it.
- `POST /api/storefront/images` (multipart `file`, `alt_en` required, `alt_bn`), `GET|PUT /api/storefront/images/{token}`, `GET /api/storefront/medicines?q=` (only allowed medicines) or `?ids=1,2` (names them and says which are `allowed`).

Public:
- `GET /api/store/config` (`X-Language`): the published storefront in one language: `version`, `theme`, `seo`, `menus`, `sections[]` with medicines looked up and filtered at this moment (active, not controlled, not held by the catalogue review, prescription-only only when `online_rx_enabled`). `Cache-Control: public, max-age=10`. With `?preview=TOKEN`: the draft, `no-store`, `X-Robots-Tag: noindex`; an unknown token is 404.
- `GET /api/store/storefront-images/{token}/{width}` (immutable cache).
- Storefront (not the API): `GET /preview?token=`, `GET /preview-exit`, `POST /revalidate` (secret header).

## Catalogue stock entry, prices, descriptions and photos

Staff (Admin, Manager, Pharmacist unless noted):
- `GET /api/catalogue/search?q=&supplier_id=&limit=` search over the whole catalogue (brand, generic, strength, manufacturer, barcode, typos). Each result: `pack_sizes`, `needs_pack_confirmation`, `is_controlled`, `mrp`, `selling_price`, `suggested {unit, strip, box, rounded}` (catalogue price per smallest unit, times the pack size; never above the MRP), `last_purchase_price` (the supplier's last delivery, else the last batch), `stock_qty`.
- `GET /api/catalogue/similar?name=&strength=` close matches. `POST /api/catalogue/medicines` adds a medicine that is not in the catalogue (`name`, `strength`, `dosage_form`, `mrp`, `generic_id` or `generic_name`, `manufacturer`, `units_per_strip`, `strips_per_box`, `requires_prescription`); close matches give 409 `{message, matches}` until `confirm_not_duplicate` is sent; never online, never controlled; audit `medicine.created`.
- `GET /api/pos/suggested`: stocked medicines sold most often in the last 30 days (shown when nothing is typed).
- Stock lines (`POST /api/batches`, `POST /api/goods-receipts` items): optional `selling_price` (per smallest unit), `price_override_reason`, `set_current_price`. A price above the catalogue MRP needs a Manager or Admin and a reason while the Admin setting `enforce_mrp_cap` is on (default); `set_current_price` is Manager / Admin only and audited (`medicine.price_changed` old / new). A batch stores `mrp` and `selling_price`. Admin settings `enforce_mrp_cap` (default 1) and `round_prices_to_taka` (default 0) are in `PUT /api/settings/business`.
- Generic monographs: `GET /api/monographs?status=none|draft|reviewed&q=&priority=1` (queue with `coverage`), `GET|PUT /api/monographs/generic/{id}` (PUT: Admin / Pharmacist; `sections {key: {en, bn}}`, `notice`), `POST /api/monographs/generic/{id}/review`, `POST /api/monographs/bulk-review {generic_ids}`, `POST /api/monographs/import-openfda {generic_ids?, limit?, apply?}` (dry run unless `apply`; throttled), `GET /api/pos/medicines/{id}/monograph` (reviewed text, or only the state). Sections: overview, indications, dosage, contraindications, warnings, side_effects, interactions, pregnancy, overdose, storage.
- Photos: `GET /api/medicine-images/missing?stocked=1&q=` (Admin / Manager); `POST /api/medicine-images/bulk/apply` now requires `source_note`.

Public: `GET /api/store/products/{id}` now also returns `facts {manufacturer, pack_details}`, `description` (the reviewed generic text in the visitor's language with `sections[]`, `components[]`, `notice`, `short_description`, `storage_note`; `null` unless reviewed) and `other_brands[]` (same generic, from the catalogue; never controlled or held by the catalogue review gate).

Commands: `php artisan monograph:import-openfda [--generic=*] [--limit=10] [--apply --user=<email>]`, `php artisan medicine:images-import <folder> [--csv=] [--replace] [--apply --source="..." --user=<email>]`.


## Pictures: review, open-licence fetch, ZIP import

Every picture has a record with its source (`own_photo`, `manufacturer_permission`, `wikimedia_commons`, `dailymed`, `zip_import`), source address, author, licence, attribution line, date, `status` (`pending` / `approved` / `rejected`), who approved it, a perceptual hash and the private original. A record belongs to a medicine (its photo) or to a generic (an illustration for one dosage-form kind and, optionally, one strength). **Only approved records are public.** A staff upload for a chosen medicine (single, receiving step, bulk attach, folder import) is approved at once; fetched and ZIP-imported pictures start pending.

Staff:
- `GET /api/medicine-images/review?status=&source=&confidence=&batch_id=&q=` (Admin, Manager, Pharmacist): the queue with the catalogue entry, licence, source and match note; `status_counts`. `GET /api/medicine-images/{id}/file` (staff only, any status).
- `POST /api/medicine-images/{id}/approve {form?, strength?}` (Admin, Pharmacist): a generic illustration needs `form`; a licence switched off since is refused; an earlier approved picture for the same target becomes rejected ("replaced"). `POST .../reject {note?}`, `POST .../rematch {medicine_id | generic_id, form?, strength?}` (back to pending; a DailyMed picture can only be a generic illustration). `POST /api/medicine-images/bulk-approve {ids}` (high-confidence pending only). `DELETE /api/medicine-images/{id}` (Admin). All audited.
- `GET|PUT /api/medicine-images/settings` (PUT Admin, audited): `allow_cc_by`, `allow_cc_by_sa` (default false), `dailymed_cleared` (default false, needs `dailymed_note` of 20+ characters), `fetch_contact`.
- `GET|PUT /api/medicine-images/placeholders` (PUT Admin): `{placeholders: {kind: "brand:slug" | storefront image token | null}}`; kinds: tablet, capsule, syrup, suspension, drops, injection, cream, ointment, gel, inhaler, sachet, other.
- `POST /api/medicine-images/fetch {apply?, limit? <= 3, generic_ids?}` (Admin, 6 a minute; 403 in the demo). Command: `php artisan images:fetch-open [--generic=*] [--limit=10] [--source=*] [--contact=] [--apply --user=<Admin e-mail>]` (dry run unless `--apply`).
- `GET /api/medicine-images/batches`, `GET .../batches/{id}`, `GET .../batches/{id}/report.csv`, `POST .../batches/{id}/undo` (Admin): removes the batch's pictures and restores any photo they replaced.
- ZIP import (Admin; 403 in the demo): `POST /api/medicine-images/zip/preview` (multipart `zip` or `files[]`, `csv?`, `source_name`, `permission_note` (10+), `licence_note`) returns rows `matched | ambiguous | unmatched | duplicate | too_small | too_large | wrong_type | refused`; `GET .../zip/{batch}/files/{key}`; `POST .../zip/{batch}/apply {items:[{key, medicine_id}], approve_all?}` (approve_all covers only exact matches; hand-paired ones stay pending). CSV columns: `file`, then `medicine_id` or `barcode` or `brand` + `strength` + `form`, plus optional `source_name`, `source_url`, `permission_or_licence`, `author`, `retrieved_at` (a `manifest.csv` inside the ZIP works too). Matching order: CSV, barcode file name, `brand_strength_form` file name, exact brand name. Limits: 500 files, 15 MB each, 400 MB unpacked, short side 300 px, ZIP up to `IMAGES_ZIP_MAX_MB` (100; PHP's `upload_max_filesize` / `post_max_size` must allow it).
- `GET /api/medicine-images/coverage` and `photo_coverage` in `GET /api/dashboard`: approved photos among stocked medicines and the active catalogue. Preflight WARN `photo coverage` below 80% of stocked medicines.

Public: `image` in product data is `{src, srcset, sources[{type, srcset}], width, height, alt, attribution? {text, url, licence, licence_url}, illustrative?, note?}` or null. `attribution` appears for CC BY / CC BY-SA; `illustrative` (generic illustration) only on `GET /api/store/products/{id}`, never in lists. `GET /api/store/config` carries `placeholders` (the Admin's replacement drawings).

## Public Medicine directory (read-only, information only)

A browsable A to Z reference of the master catalogue for customers. It is separate from the shop, the POS and the inventory: it never creates stock, a cart line, a request, an order or an inventory record, and it returns only safe public fields (no purchase price, batch, quantity or barcode). **Off by default.** Code: `api/app/Services/Directory/*`, controllers in `api/app/Http/Controllers/Directory/`.

**Who sees what (one rule, `MedicineDirectory::visible()`):** an active medicine that is not controlled (its own flag, or its generic on the Admin-managed controlled list). While no OFFICIAL controlled list is loaded (the catalogue-review gate), unreviewed catalogue imports are not shown, unless an Admin switched on "Show unverified catalogue as information only"; then the interim screen is added (international schedule names, NOT the Bangladesh list, `api/resources/interim-screen.json`). Controlled medicines are never returned: not by list, search, suggestion, id, generic page, home counts or sitemap. Ordering and medicine requests keep using the existing gate (`ControlledList::isBlockedOnline`), unchanged.

### Public endpoints (no login, `throttle:store`, `Cache-Control: public, max-age=60`)

All answer **404 `{"message":"The medicine directory is not available."}` while the directory is switched off**, except `config`.

| Endpoint | Returns |
|---|---|
| `GET /api/public/directory/config?lang=` | `enabled`, `indexable` (on AND verified), `requests_allowed` (gate lifted), and when on: `title`, `intro`, `disclaimer`, `hero` (brand-library picture), `sections`, `show_prices` |
| `GET /api/public/directory/home` | `letters` (A to Z with counts, `#` for other) and `popular_generics` (most brands) |
| `GET /api/public/directory/medicines?letter=&q=&form=&generic_id=&brand_id=&page=&per_page=` | A page of rows. `letter` is `A` to `Z`, `#` or `other`. `q` searches by prefix of the brand name, generic name or manufacturer (extra words must appear in name, generic or strength) with typo tolerance when nothing matches. 24 per page (max 48). |
| `GET /api/public/directory/suggest?q=` | Up to 8 rows for search as you type (2 letters minimum) |
| `GET /api/public/directory/medicines/{id}` | One medicine: row, `facts`, `drug_class`, reviewed `description` (only reviewed monograph sections), `other_brands`, in-stock `alternatives` (when not in stock), `can_request`. **404** for anything not visible. Never cached. |
| `GET /api/public/directory/generics/{id}` | A generic: strengths, forms, brand count, reviewed description, every visible brand. 404 when it has no visible medicine. |
| `GET /api/public/directory/forms`, `lookup/{brands\|generics}?q=` | Filter lists (visible only) |
| `GET /api/public/directory/sitemap`, `sitemap/{n}` | `{indexable, chunks, per_file}`; chunk 0 = home, letters and generics, chunk n = the n-th 5,000 medicines. **404 until the directory is on AND verified**, and past the last chunk. |

A row: `id`, `slug` (`123-napa-500-mg`), `name`, `generic {id, slug, name}`, `strength`, `dosage_form`, `manufacturer` (the brand / company record), `pack`, `in_stock` (yes or no, never a quantity), `in_shop` (the shop page exists), and `price {per_unit, per_strip, note}` ONLY when an Admin switched catalogue prices on.

`GET /api/store/products/{id}` (the shop) gained `directory: {id, slug}` or `null`: a link from a stocked medicine to its directory entry.

### Admin (Admin only; 403 for everyone else)

- `GET /api/directory/settings`: `settings`, `counts {total, visible, controlled, held_by_gate, held_by_screen}`, `states {directory, ordering_gate, controlled_list}`, `interim_screen {source, compiled_on, note, terms}`.
- `PUT /api/directory/settings`: any of `enabled`, `show_prices`, `verified`, `interim_info_only` (booleans, all default **false**), `title_en/bn`, `intro_en/bn`, `disclaimer_en/bn`, `hero_image` (a brand-library reference or empty), `sections {search, az, popular_generics, description, other_brands, alternatives}`. Every change is written to the audit log as `directory.settings.changed` with who, old and new; a save with no change writes nothing; if the audit entry cannot be written the change is undone. Saving also tells the storefront to refresh (best effort).

### Storefront pages (`/storefront`)

`/directory` (search, A to Z, popular generics), `/directory/letter/{a-z|other}`, `/directory/search?q=`, `/directory/generic/{id-slug}`, `/directory/medicine/{id-slug}`, `/sitemap.xml` (an INDEX), `/sitemap-main.xml` (the shop pages as before), `/sitemap-directory/{n}.xml`. Every page carries the disclaimer, is `noindex` until "Directory verified" is on (search results always), and has a canonical link. The header / footer menu link `/directory` is hidden while the directory is off.
