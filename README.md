# PharmaFlow

An agentic pharmacy management system for Bangladesh: point of sale, stock and batches, purchasing, delivery, and an online pharmacy storefront, with Bangla support.

> **Status: in development. Not live.** No real SMS, payment or courier service has been connected, and the controlled-medicine list, VAT settings and legal pages still need review by a pharmacy lawyer, DGDA and an accountant before real customers use it. See [docs/remaining-work.md](docs/remaining-work.md).

## What is in it

| Part | What it does | Stack |
|---|---|---|
| `api/` | The backend: stock, sales, purchasing, orders, delivery, roles, audit log, privacy and retention jobs | Laravel 12, PHP 8.3, MariaDB or MySQL (SQLite in tests) |
| `admin/` | Staff screens: POS, inventory, purchasing, reports, settings, storefront editor | Next.js 16, React 19, Tailwind |
| `storefront/` | Customer website: shop, medicine directory, cart, checkout, order tracking, medicine requests | Next.js 16, GSAP, Tailwind |
| `tools/` | Bangla export and import, image optimiser, image worker, packaging scripts | Node.js and PowerShell |
| `deploy/` | Windows client-demo launcher (fake data only) | PowerShell, Caddy, Cloudflare Tunnel |
| `docs/` | Setup, API, decisions, licences, deployment, audit and go-live checklists | Markdown |

### Main features

- **POS and stock:** stocked-only search with in-stock alternatives, FEFO batches, expiry alerts, stock changed only through stock movements, and pack-size confirmation on every stock-adding path.
- **Catalogue:** import of a medicine catalogue with a review gate, suggested prices, generic monographs with a pharmacist review queue, and an optional public Medicine directory.
- **Controlled medicines:** one rule across POS, online orders and refills; never sold online.
- **Online store:** editable from the admin (draft, preview, publish, restore), delivery zones and rates, pickup, order tracking, saved cart, and medicine requests.
- **Privacy and safety:** role-based access (Admin, Manager, Pharmacist, Cashier, Delivery), audit log, retention and scrub jobs, private prescription storage, rate limits.
- **Bangla:** only reviewed Bangla text is shown; the review file is `docs/bangla-review.csv`.

## Quick start (Windows, XAMPP)

Requirements: XAMPP with PHP 8.3+, Composer, Node.js 22 LTS, and at least 10 GB of free disk space. Full instructions are in [docs/setup.md](docs/setup.md).

```powershell
# 1. API
cd api
copy .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed
php artisan serve                 # http://127.0.0.1:8000

# 2. Admin (new terminal)
cd admin
npm ci
npm run dev                       # http://localhost:3000

# 3. Storefront (new terminal)
cd storefront
npm ci
npm run dev                       # http://localhost:3001
```

Open http://localhost:3000 for the admin. Start MariaDB from the XAMPP Control Panel first, and create the `pharmaflow` database (see docs/setup.md). Never use real patient data in a development database.

## Tests and checks

```powershell
cd api;        php artisan test            # backend tests
cd api;        vendor\bin\pint --test      # code style
cd admin;      npm run lint; npm run e2e   # lint and browser tests
cd storefront; npm run lint; npm run e2e
cd api;        php artisan pharmaflow:preflight   # go-live readiness check
```

Use `npm run e2e`, not `npx playwright test`, so the test build folder is cleaned up afterwards.

## Documentation

- [docs/setup.md](docs/setup.md): development setup
- [docs/deploy.md](docs/deploy.md): production deployment on a Linux server
- [docs/api.md](docs/api.md): API notes
- [docs/decisions.md](docs/decisions.md): design and safety decisions
- [docs/go-live-checklist.md](docs/go-live-checklist.md) and [docs/remaining-work.md](docs/remaining-work.md): what is left before launch
- [docs/audit-report.md](docs/audit-report.md): what is built and tested
- [docs/demo-windows.md](docs/demo-windows.md): fake-data demo for a client
- [docs/desktop-plan.md](docs/desktop-plan.md): plan for an offline Windows edition
- [docs/licences.md](docs/licences.md): third-party licences and open questions

## Security

Never commit `.env` files, passwords, API keys, backups, uploads or prescription images. Secrets stay on the server. Run `node tools/deploy/scan-secrets.mjs` before pushing. Report a security problem privately to the owner, not in a public issue.

## Licence

Copyright (c) Asaduzzaman Rocky. All rights reserved. This is a private project: no licence is granted to copy, use or redistribute it. Third-party fonts, photos and templates used on the developer's computer are **not** part of this repository and are not licensed by it.
