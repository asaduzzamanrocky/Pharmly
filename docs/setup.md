# Windows development setup (XAMPP)

Local development runs on Windows with **XAMPP** (`C:\xampp`). Nothing else is needed (no containers or virtual machines).
Production is a plain Linux VPS: see docs/deploy.md.

| Part | How it runs | Address |
|---|---|---|
| Laravel API | `php artisan serve` | http://127.0.0.1:8000 |
| Admin (PharmaLy, Next.js) | `npm run dev` | http://localhost:3000 |
| MySQL / MariaDB | XAMPP Control Panel | 127.0.0.1:3306 |
| Online store (Phase 4, Next.js) | `npm run dev` in `/storefront` | http://localhost:3001 |

You only open **http://localhost:3000** in the browser. The admin forwards
`/api/*` and `/sanctum/*` to the API (see `admin/next.config.ts`), so the
login cookie works without any CORS or virtual-host setup.

### Online store (storefront)

```powershell
cd C:\Users\Rocky\Desktop\PMS\storefront
npm install        # first time
npm run dev        # http://localhost:3001
```

It forwards `/api/*` to the Laravel API (`API_PROXY_TARGET`, default `http://127.0.0.1:8000`, read when
Next starts or builds). Server-rendered pages (home, product pages, sitemap) read the API through
`API_URL` (falls back to `API_PROXY_TARGET`). For payment gateway redirects set `STOREFRONT_URL` in
`api/.env` and `NEXT_PUBLIC_SITE_URL` for the storefront. Prescription orders and online payments are
off or in test mode until you change them in Settings > Business and `.env` (see docs/api.md).
Uploaded prescriptions are kept in `api/storage/app/private/prescriptions` and must never be made public.

## 1. Requirements

- XAMPP with **PHP 8.3+** (`C:\xampp\php\php.exe -v`). In `C:\xampp\php\php.ini`
  make sure these lines are enabled (no `;` in front): `extension=pdo_mysql`,
  `extension=mbstring`, `extension=openssl`, `extension=fileinfo`,
  `extension=curl`, `extension=zip`, `extension=intl`.
- Composer (uses XAMPP's PHP).
- Node.js 20.9+ (22 LTS recommended).
- At least ~25 GB free disk space. With a nearly full disk, Windows can't grow
  its paging file and `npm install` fails with "JavaScript heap out of memory".
- Redis is **not** needed locally. Queue and cache use the database. Switch
  them to Redis on the VPS.

## 2. Database

1. Start **MySQL** in the XAMPP Control Panel.
2. Open http://localhost/phpmyadmin, then **New**, create a database named
   `pharmaflow` with collation `utf8mb4_unicode_ci`.

## 2b. Switching the development database: MariaDB (XAMPP) or sqlite

Both work. `api/.env` is local and git-ignored; `.env.example` keeps placeholders. **The automated tests always use an in-memory sqlite database**
(`phpunit.xml` forces it), so they can never touch either development database.

**MariaDB (XAMPP), the current setup**
1. Start MySQL in the XAMPP Control Panel (or run `C:\xampp\mysql\bin\mysqld.exe --defaults-file=C:\xampp\mysql\bin\my.ini --standalone`).
2. One time: `C:\xampp\mysql\bin\mysql.exe -uroot -e "CREATE DATABASE pharmaflow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"`.
3. In `api/.env`: `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=pharmaflow`, `DB_USERNAME=root`, empty `DB_PASSWORD` (local only; use a real user and password anywhere else).
4. `php artisan migrate`, then `php artisan db:seed` and `php artisan pos:demo`.

**Back to sqlite (the fallback, untouched)**
1. In `api/.env`: `DB_CONNECTION=sqlite` (the `DB_HOST` ... `DB_PASSWORD` lines are then ignored).
2. The file is `api/database/database.sqlite`. It still holds the earlier development data. Run `php artisan migrate` once, because some migrations were added after it was last used.

The two databases are separate: changes in one do not appear in the other. Back up before switching (copy the sqlite file; for MariaDB use `php artisan backup:run`).

**If XAMPP's MariaDB will not start** and `C:\xampp\mysql\data\mysql_error.log` says "Failed to initialize multi master structures", the file `multi-master.info` in the data folder is corrupt. Stop MySQL, copy the whole data folder somewhere safe, move `multi-master.info` and the stray `master-*` / `*relay-bin-*` / `relay-log-*` files (names full of `@00` codes) out of the data folder, and start again. Nothing in your databases is touched.

**End-to-end tests on MariaDB:** `E2E_DB=mysql npm run e2e` (PowerShell: `$env:E2E_DB="mysql"; npm run e2e`) uses the scratch database `pharmaflow_e2e` (create it once like step 2). The script refuses any database name that does not end in `_e2e`, so `pharmaflow` is never wiped.

## 3. API (first time)

```powershell
cd C:\Users\Rocky\Desktop\PMS\api
copy .env.example .env      # skip if .env already exists
composer install
php artisan key:generate
php artisan migrate --seed
```

The seed includes POS demo data (Bangladeshi brands, pack sizes, batches). If the
database already exists, run `php artisan migrate` and then
`php artisan db:seed --class=PosDemoSeeder`. Demo searches: `ace` (out of stock, shows
similar products), `reset` (only expired stock), `napa` (sell by tablet / strip / box),
`moxacil` (prescription).

### Resetting the demo stock

```powershell
cd C:\Users\Rocky\Desktop\PMS\api
php artisan pos:demo           # create the demo medicines and stock if missing
php artisan pos:demo --fresh   # first delete demo sales, stock movements and batches, then re-seed
```

`--fresh` only removes rows it can prove are demo data (the medicines and batch numbers listed
in `database/seeders/PosDemoSeeder.php`). Your own medicines and batches, and real batches
received on a demo medicine, are left alone. If a sale mixes demo and real stock the command
stops without deleting anything. It refuses to run when `APP_ENV=production`.

### Checks before you commit

```powershell
cd C:\Users\Rocky\Desktop\PMS\api
php artisan test
vendor\bin\pint --test        # drop --test to fix style problems automatically

cd ..\admin
npm run build
```

Selling needs an open cash register shift: the first time (and every shift) open one under
Finance -> Cash Register, or from the banner on the POS screen. After a database reset, log in,
open a shift, then sell. Shop name, address, BIN and VAT rate are set under Settings -> Business.

Receiving stock from the screen: Inventory -> Receive Stock. Search the medicine, enter the batch
number, expiry date, purchase price (per tablet) and the quantity in boxes, strips or tablets.

`api/.env` must contain (these are the defaults in `.env.example`):

```dotenv
APP_URL=http://127.0.0.1:8000
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=pharmaflow
DB_USERNAME=root
DB_PASSWORD=
SESSION_DRIVER=database
QUEUE_CONNECTION=database
CACHE_STORE=database
SANCTUM_STATEFUL_DOMAINS=localhost:3000,127.0.0.1:3000,pms-store.test
CORS_ALLOWED_ORIGINS=http://localhost:3000,http://127.0.0.1:3000,http://pms-store.test
```

If your existing `.env` still says `QUEUE_CONNECTION=redis` or
`CACHE_STORE=redis`, change both to `database` (XAMPP has no Redis).

Seeded login: **admin@pharmaflow.test** / **password123**. Change it before going
live.

## 4. Admin (first time)

```powershell
cd C:\Users\Rocky\Desktop\PMS\admin
copy .env.example .env.local
npm install
```

`admin/.env.local` sets where the API runs:

```dotenv
API_PROXY_TARGET=http://127.0.0.1:8000
```

## 5. Daily start

Open two PowerShell windows:

```powershell
# Window 1 – API
cd C:\Users\Rocky\Desktop\PMS\api
php artisan serve
```

```powershell
# Window 2 – Admin
cd C:\Users\Rocky\Desktop\PMS\admin
npm run dev
```

Then open http://localhost:3000 and log in.

Optional background workers (needed from Phase 2 onwards):

```powershell
php artisan queue:work      # queued jobs
php artisan schedule:work   # scheduled tasks (expiry alerts, agents)
```

## 5b. Backups and the scheduler

`php artisan backup:run` writes one zip (database dump + private files such as prescription images) to `BACKUP_PATH`
(default `api/storage/backups`) and keeps the newest `BACKUP_KEEP` (default 14). It never uploads anything: copy the
folder to another drive or a synced cloud folder yourself. On MySQL it needs `mysqldump` (XAMPP:
`BACKUP_MYSQLDUMP=C:\xampp\mysql\bin\mysqldump.exe`); on sqlite it copies the file. The password is passed to
mysqldump through the environment, not the command line.

The nightly backup (02:00 Dhaka, `BACKUP_TIME`), the AI agents and the refill reminders all run from the Laravel
scheduler, so one task must call it every minute.

**Windows (Task Scheduler)** - run once in an Administrator PowerShell, adjust the paths:

```
schtasks /Create /SC MINUTE /MO 1 /TN "PharmaFlow scheduler" /TR "C:\xampp\php\php.exe C:\Users\Rocky\Desktop\PMS\api\artisan schedule:run" /F
```

**Linux (cron)**: `* * * * * cd /var/www/pharmaflow/api && php artisan schedule:run >> /dev/null 2>&1`

Restore: unzip, import `database.sql` into an empty database (`mysql pharmaflow < database.sql`) or replace the sqlite
file with `database.sqlite`, and copy `private/` back to `api/storage/app/private`. Test a restore before you need it.

## 5c. Working without internet: the shop PC (Option A)

This is the supported way to keep billing when the internet is down. The whole system (MySQL, API, admin) runs
on **one PC inside the shop**, and the billing counters open it over the shop's local network. Nothing is
synced, so there is only one copy of the stock and no stock conflicts between devices.

1. Pick one always-on PC as the **shop server**. Give it a fixed local address in the router (for example `192.168.0.10`).
2. Install XAMPP (MySQL) and set up the API and admin as in sections 1-4. Run them in production mode:
   `npm run build` then `npm run start` in `/admin`, and `php artisan serve --host=0.0.0.0 --port=8000` (or an Apache virtual host).
3. In `admin/.env.local` set `API_PROXY_TARGET=http://127.0.0.1:8000`, and in `api/.env` set `SESSION_DOMAIN=` empty and
   `SANCTUM_STATEFUL_DOMAINS=192.168.0.10:3000`.
4. Allow ports 3000 (and 8000 if the API is opened directly) in Windows Firewall for **Private networks** only.
5. On every counter PC or tablet open `http://192.168.0.10:3000`. Receipts print from the browser on that device.
6. Start everything automatically after a power cut: Task Scheduler "At startup" tasks for MySQL, the API, the admin and
   the scheduler (section 5b). Put the server PC on a UPS.
7. Backups (section 5b) are even more important here: the shop PC is the only copy. Copy the backup folder to a USB drive or
   cloud-synced folder every day.

What still needs the internet: the online store, online payments, couriers, SMS / WhatsApp, and the AI agents' provider calls.
Point of sale, stock, receipts, returns, the controlled-drug register and reports work without it. A shop that runs
the online store should host that part on the VPS (docs/deploy.md); the two systems then have separate databases, so
decide first which one is the master for stock (a decision for the owner).

**Not built (later project):** a separate desktop app (NativePHP) and browser offline mode with sync. Offline sync risks
stock conflicts between devices and is deliberately not attempted now.

## 6. Tests

```powershell
cd C:\Users\Rocky\Desktop\PMS\api
php artisan test
vendor\bin\pint --test

cd C:\Users\Rocky\Desktop\PMS\admin
npm run build
```

## 6b. End-to-end tests (Playwright)

Two small suites drive the real screens in a browser: `admin/e2e` (login, POS tablet / strip / box, split payment, discount, alternatives,
prescription confirmation, controlled sale, return, shift close, purchase order -> goods received, supplier dues, sale on account + part
payment, agent inbox approval, staff) and `storefront/e2e` (catalogue, alternatives, sign-up with the SMS code, cash-on-delivery order,
prescription order that stays on hold until a pharmacist verifies it).

```powershell
cd C:\Users\Rocky\Desktop\PMS\admin
npm run e2e            # about 2 minutes
cd ..\storefront
npm run e2e
```

Each run starts its **own** throw-away API (a sqlite file under `api/storage/e2e/`, fresh migrations, demo data, fake SMS / payment / courier /
AI drivers, ports 8010 / 8011) and its own Next.js dev server (ports 3010 / 3011), so your development database is never touched and
nothing real is sent. It uses the Microsoft Edge that comes with Windows (no browser download). Do not run the admin and the storefront suite
at the same time (they share the API log file the fake SMS driver writes to). If a run is killed half way, stop the leftover `php` and `node`
processes on those ports before starting again. Failures leave a screenshot and a trace in `test-results/`.

## 7. Troubleshooting

| Problem | Fix |
|---|---|
| Admin shows "Can't connect to the PharmaFlow API" | `php artisan serve` isn't running, or `API_PROXY_TARGET` is wrong. |
| Login says "CSRF token mismatch" (419) | Open the admin at `http://localhost:3000` (not 127.0.0.1), or add the host you use to `SANCTUM_STATEFUL_DOMAINS`. Then run `php artisan config:clear`. |
| 500 errors | Read `api\storage\logs\laravel.log`. |
| `could not find driver` | Enable `extension=pdo_mysql` in `C:\xampp\php\php.ini`. |
| `Connection refused` to Redis | Set `QUEUE_CONNECTION=database` and `CACHE_STORE=database` in `api/.env`, then `php artisan config:clear`. |
| `npm install` runs out of memory | Free disk space (25 GB+), close heavy apps, try again. |

## Commit check for big files (pre-commit hook)

A hook blocks commits that contain a file over 1 MB which is not on the allowlist in `tools/deploy/check-large-files.mjs` (stock photos, fonts, zips, builds and dumps must stay out of git). It is switched on in this clone with `git config core.hooksPath .githooks`; in a fresh clone run that command once. To check every tracked file (for example in CI): `node tools/deploy/check-large-files.mjs --all`.

## Medicine picture import (ZIP)
The Admin "Import images (ZIP)" accepts ZIP files up to `IMAGES_ZIP_MAX_MB` (default 100). PHP must allow it too: in `C:\xampp\php\php.ini` set `upload_max_filesize` and `post_max_size` to at least that size (XAMPP default: 40M) and restart Apache or `php artisan serve`. After updating to the picture-review version run `php artisan migrate` (take a backup first).

