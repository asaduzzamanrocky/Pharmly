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
using Laragon. Production should remain deployable to one small VPS.

---

## 2. Stack (decided)

| Layer | Choice | Notes |
|---|---|---|
| Backend API | **Laravel 12 (PHP 8.3)** | REST API, Sanctum auth, queues, scheduler |
| Database | **MySQL 8** | Redis for cache + queues |
| Admin UI | **PharmaLy Next.js template** (Envato) | Lives in `/admin`. Replace its mock data with API calls. Keep its design. |
| Online store | **WordPress + WooCommerce + Elementor** | Lives in `/storefront` (theme/child-theme + custom plugin). Products and stock come from the Laravel API — Laravel is the master. |
| AI agents | **Claude API** (tool use) | Agent code lives in Laravel (`app/Agents`). Model name in `.env`, never hard-coded. |
| Messaging | WhatsApp Cloud API, Facebook Messenger | For the customer chat agent |
| Local development | **Laragon on Windows** | PHP 8.3, MySQL 8, Redis, Apache virtual hosts |
| Optional deployment | Docker Compose | nginx, php-fpm, mysql, redis, wordpress, next |

Do not add new frameworks, databases or paid services without asking.

---

## 3. Repository layout

```
/api            Laravel backend (the only thing that writes to the main DB)
/admin          Next.js admin (PharmaLy template)
/storefront     WordPress child theme + plugin "pharmaflow-sync"
/docker         optional Docker Compose and nginx deployment configuration
/docs           setup.md, decisions.md, api.md (keep updated)
AGENTS.md
```

---

## 4. Core data model (Laravel migrations)

- `branches` (start with one)
- `users`, `roles`, `permissions` — roles: Admin, Manager, Pharmacist, Cashier, Delivery
- `medicines` — name, generic_name, brand_id, category_id, dosage_form, strength,
  unit_id, barcode, `requires_prescription` (bool), `is_controlled` (bool),
  mrp, selling_price, tax_rate, reorder_level, is_online (show in store)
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
- `sales`, `sale_items` (link to batch), `payments`, `returns`
- `orders` (online), `order_items`, `deliveries`
- `expenses`, `cash_registers`
- `agent_tasks` — agent name, input, proposed action, status
  (proposed / approved / rejected / done), approved_by
- `audit_logs`

Sell from the batch with the **earliest expiry first (FEFO)**. Never sell an expired batch.

---

## 5. Build phases — finish and test each before the next

**Phase 1 — Foundation**
Windows/Laragon setup, Laravel API with auth and roles, medicines/brands/categories/units/
suppliers CRUD, connect PharmaLy login + medicines pages to the API.

Docker is an optional deployment path, not required for local development.

**Phase 2 — Inventory & POS**
Batches, stock movements, FEFO, expiry alerts (7/30/60/90 days), POS with
barcode search, receipts, cash register, sales returns.

**Phase 3 — Purchasing & finance**
Purchase orders, goods received, supplier returns, expenses, reports
(sales, purchase, stock value, expiry, profit & loss).

**Phase 4 — Online store**
`pharmaflow-sync` plugin: pull products/prices/stock from the API into
WooCommerce (webhooks + 15-min fallback sync), push orders back to the API.
Prescription upload at checkout for `requires_prescription` items; such orders
stay "on hold" until a pharmacist verifies the prescription in admin.
Payments: bKash, Nagad, SSLCommerz, cash on delivery.
Couriers: Pathao, Steadfast, RedX (behind a `CourierProvider` interface).

**Phase 5 — AI agents** (see section 6)

**Phase 6 — Hardening**
Backups, rate limits, monitoring, multi-branch, Bangla translations.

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
- Use `docs/setup.md` for the supported Windows/Laragon development workflow.
- Treat `/docker` as optional; do not require Docker or a Linux server for local work.
- Keep `/docs/decisions.md` updated with any design choice you make.
- Ask before: deleting data, changing the stack, adding a paid service,
  or anything touching real payments.

---

## 8. Compliance notes (confirm with the owner before launch)

- Online sale of prescription-only medicines must follow DGDA (Bangladesh)
  rules — check current requirements before enabling online orders for them.
- Controlled medicines: in-store only unless the owner confirms otherwise.
- Keep prescription images private (not in public storage), access logged.
- Show the pharmacy's licence number on the storefront.
