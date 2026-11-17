# Windows development setup (Laragon)

The supported local workflow is Laragon on Windows. Docker and `/docker` are
optional and are not needed for development. The API is served at
`http://pms-api.test`, WordPress at `http://pms-store.test`, and the Next.js
admin at `http://localhost:3000`.

## 1. Install and start services

1. Install Laragon and add/select PHP 8.3 and MySQL 8 from Laragon's package
   tools. Select PHP 8.3 under **Menu > PHP > Version**.
2. Ensure PHP extensions required by Laravel are enabled, including `pdo_mysql`,
   `mbstring`, `openssl`, `curl`, `fileinfo`, `gd`, and `redis` (phpredis).
   Confirm with `php -v` and `php -m`.
3. Install/start Redis using the Redis package available for the Laragon
   installation. Confirm the Redis server is running and `redis-cli ping`
   returns `PONG`.
4. Start Apache, MySQL, and Redis from Laragon.
5. Add these entries to the Windows hosts file
   (`C:\Windows\System32\drivers\etc\hosts`, edited as Administrator) if
   Laragon's automatic virtual hosts do not already resolve them:

   ```text
   127.0.0.1 pms-api.test
   127.0.0.1 pms-store.test
   ```

## 2. Configure Apache sites

Create Apache virtual hosts in Laragon's `sites-enabled` directory (or use its
automatic virtual-host feature) with these document roots:

```apache
<VirtualHost *:80>
    ServerName pms-api.test
    DocumentRoot "C:/Users/Rocky/Desktop/PMS/api/public"
    <Directory "C:/Users/Rocky/Desktop/PMS/api/public">
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>

<VirtualHost *:80>
    ServerName pms-store.test
    DocumentRoot "C:/Users/Rocky/Desktop/PMS/storefront"
    <Directory "C:/Users/Rocky/Desktop/PMS/storefront">
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

If the checkout is in another location, change both paths to the correct
absolute Windows paths. Restart Apache after editing virtual hosts. The
`storefront` directory is the intended WordPress root; place the WordPress
installation there when setting up the storefront.

## 3. Set up Laravel

Open PowerShell in the repository and run:

```powershell
Set-Location C:\Users\Rocky\Desktop\PMS\api
Copy-Item .env.example .env
composer install
php artisan key:generate
```

Create a MySQL database named `pharmaflow` using Laragon's database tool or
MySQL client. Update `api/.env` if the local MySQL username/password differ
from the Laragon defaults. The checked-in example uses `127.0.0.1:3306`, the
`root` user, and an empty password.

The example environment already sets:

```dotenv
APP_URL=http://pms-api.test
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=pharmaflow
SESSION_DRIVER=database
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=false
SANCTUM_STATEFUL_DOMAINS=localhost:3000,pms-api.test,pms-store.test
CORS_ALLOWED_ORIGINS=http://localhost:3000,http://pms-store.test
QUEUE_CONNECTION=redis
CACHE_STORE=redis
REDIS_HOST=127.0.0.1
```

Then migrate and seed the API:

```powershell
php artisan migrate --seed
```

The Apache virtual host serves the API from `api/public` at
`http://pms-api.test`.

After changing environment or configuration:

```powershell
php artisan optimize:clear
```

## 4. Set up WordPress

Install WordPress into the repository's `storefront` directory and configure
its database credentials in `wp-config.php` for a local MySQL database (for
example, `pharmaflow_wordpress`). Use `http://pms-store.test` as the site URL.
Keep this database separate from `pharmaflow`; Laravel remains the source of
truth for medicines, pricing, and stock.

## 5. Start the Next.js admin

The PharmaLy template files are not in this checkout yet. Once `/admin` has
those files, install its dependencies and start the development server:

```powershell
Set-Location C:\Users\Rocky\Desktop\PMS\admin
npm install
npm run dev
```

The admin should listen on `http://localhost:3000`.

### Sanctum SPA cookie authentication

`api/bootstrap/app.php` enables Sanctum's stateful API middleware. The API
environment example lists the browser origins in
`SANCTUM_STATEFUL_DOMAINS`, sets `SESSION_DOMAIN=null`, and allows credentialed
CORS from the local admin and storefront origins. Do not set `SESSION_DOMAIN`
to `.test` for this layout: `localhost` and `.test` are different cookie
domains, so a `.test` cookie cannot be used by a page on `localhost`.

To keep the admin at the requested `localhost:3000` and avoid third-party
cookie restrictions, proxy the API and CSRF endpoint through Next.js so the
browser sees same-origin requests. Add these rewrites to the existing Next.js
configuration when the PharmaLy files are available:

```javascript
async rewrites() {
  return [
    {
      source: '/sanctum/csrf-cookie',
      destination: 'http://pms-api.test/sanctum/csrf-cookie',
    },
    {
      source: '/api/:path*',
      destination: 'http://pms-api.test/api/:path*',
    },
  ];
}
```

In the admin, request `/sanctum/csrf-cookie` before login, include credentials
on API calls, and send the decoded `XSRF-TOKEN` cookie value as the
`X-XSRF-TOKEN` header on state-changing requests. Keep requests same-origin
through the rewrites; don't call `pms-api.test` directly from the admin
browser. The Laravel CORS configuration also allows `http://pms-store.test` for
credentialed browser requests from the storefront.

## 6. Run background work on Windows

Use separate PowerShell windows opened in `api`:

```powershell
php artisan queue:work redis --tries=3
```

For the scheduler during development, run:

```powershell
php artisan schedule:work
```

Keep both processes running while using features that dispatch queued work or
scheduled tasks. Laravel only executes scheduled tasks that have been defined
in the application. For unattended local runs, create Windows Task Scheduler
tasks that launch these commands at user logon; configure the working directory
as the absolute `api` path and restart the queue worker after code changes.

## 7. Smoke checks

From `api`, verify database connectivity and test the API:

```powershell
php artisan migrate:status
php artisan test
```

Then open `http://pms-api.test/up`, `http://pms-store.test`, and
`http://localhost:3000` after the corresponding apps are installed and running.
