# Deploying PharmaFlow to a small Linux VPS (Ubuntu)

One server runs everything: nginx, PHP-FPM (Laravel API), MySQL, Redis, Supervisor (queue worker), cron
(scheduler), and two Next.js apps (storefront and admin). A 2 vCPU / 4 GB RAM / 60 GB SSD VPS is enough to start.
This is a plain install on the server itself (no containers). Commands are for Ubuntu 24.04 LTS; other Linux distributions work the same with their own package names.

Replace `example.com` with the real domain and `/var/www/pharmaflow` with the install folder.

| Address | What | Runs as |
|---|---|---|
| `https://example.com` | Online store (customers) | Next.js `/storefront` on 127.0.0.1:3001 |
| `https://admin.example.com` | Admin (staff) | Next.js `/admin` on 127.0.0.1:3000 |
| `http://127.0.0.1:8081` | Laravel API (never public) | nginx + PHP-FPM, local only |

Both Next.js apps forward `/api/*` and `/sanctum/*` to the Laravel API through their rewrites
(`API_PROXY_TARGET`), so the browser only ever talks to its own domain: no CORS, and the staff login cookie stays on
`admin.example.com`, separate from customers on `example.com`.

## 1. Server basics

```bash
# fresh Ubuntu 24.04 LTS, as a sudo user (not root)
sudo apt update && sudo apt upgrade -y
sudo apt install -y nginx mysql-server redis-server supervisor git unzip curl ufw certbot python3-certbot-nginx \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-gd php8.3-bcmath php8.3-intl php8.3-redis
# Node.js 22 LTS (for the two Next.js apps) and Composer
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash - && sudo apt install -y nodejs
curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer
sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw enable
```

Set the server timezone to UTC (dates are stored in UTC; the shop timezone `Asia/Dhaka` is applied by the app).

## 2. Database

```bash
sudo mysql -e "CREATE DATABASE pharmaflow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'pharmaflow'@'localhost' IDENTIFIED BY 'USE-A-LONG-RANDOM-PASSWORD';
GRANT ALL ON pharmaflow.* TO 'pharmaflow'@'localhost'; FLUSH PRIVILEGES;"
```

The controlled-drug register uses MySQL triggers, so the migration user needs the `TRIGGER` privilege (`ALL` covers it).
If the server has binary logging on, also set `log_bin_trust_function_creators=1` or give the user `SUPER` for the
migration only. Check the triggers exist after migrating (see Part F notes in `docs/testing-backlog.md`: this SQL has
not yet been run on MySQL).

## 3. Get the code and configure the API

```bash
sudo mkdir -p /var/www/pharmaflow && sudo chown $USER /var/www/pharmaflow
git clone <your-repo-url> /var/www/pharmaflow && cd /var/www/pharmaflow/api
composer install --no-dev --optimize-autoloader
cp .env.example .env && php artisan key:generate
```

Edit `api/.env` (never commit it):

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://admin.example.com
STOREFRONT_URL=https://example.com
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=pharmaflow
DB_USERNAME=pharmaflow
DB_PASSWORD=...
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
SESSION_DOMAIN=null
SANCTUM_STATEFUL_DOMAINS=admin.example.com
CORS_ALLOWED_ORIGINS=https://admin.example.com
BACKUP_PATH=/var/backups/pharmaflow
BACKUP_KEEP=14
ADMIN_SEED_PASSWORD=choose-a-long-password-with-numbers-1
PRIVACY_HASH_KEY=run: php -r "echo bin2hex(random_bytes(32));"   (32+ random characters, not the APP_KEY, never change it later)
```

With `APP_ENV=production` the seeder refuses to run without a strong `ADMIN_SEED_PASSWORD` (10+ characters, letters and numbers) and refuses `password123`.
The first Admin must change that password at the first login before using anything. Run `db:seed` before `config:cache` (the seeder reads `.env` directly).

Leave every payment, courier, SMS, WhatsApp, Messenger and AI provider key **empty** until the matching item in the
checklist at the end is done. Empty keys keep the fake / sandbox drivers.

```bash
php artisan migrate --force
php artisan db:seed --force          # creates roles, permissions and the first Admin; see the checklist
php artisan storage:link             # only public product images; prescriptions stay private
php artisan config:cache && php artisan route:cache && php artisan event:cache
sudo chown -R www-data:www-data storage bootstrap/cache
sudo mkdir -p /var/backups/pharmaflow && sudo chown www-data /var/backups/pharmaflow
```

## 4. nginx

`/etc/nginx/sites-available/pharmaflow` (then `sudo ln -s` into `sites-enabled`, remove `default`):

```nginx
# Laravel API: local only, reached by the two Next.js apps
server {
    listen 127.0.0.1:8081;
    root /var/www/pharmaflow/api/public;
    index index.php;
    client_max_body_size 12M;               # prescription uploads
    location / { try_files $uri /index.php?$query_string; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
    location ~ /\.(?!well-known) { deny all; }
}

# Online store
server {
    server_name example.com www.example.com;
    client_max_body_size 12M;
    location / {
        proxy_pass http://127.0.0.1:3001;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}

# Admin
server {
    server_name admin.example.com;
    client_max_body_size 12M;
    location / {
        proxy_pass http://127.0.0.1:3000;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```

Chat webhooks (WhatsApp / Messenger) and payment gateway callbacks arrive on the storefront domain and are forwarded to
the API by the same rewrite. Optionally restrict the admin to your shop's IP address with `allow x.x.x.x; deny all;`.

```bash
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d example.com -d www.example.com -d admin.example.com    # HTTPS + auto-renewal
```

## 5. The two Next.js apps

```bash
cd /var/www/pharmaflow/admin
echo "API_PROXY_TARGET=http://127.0.0.1:8081" > .env.production.local
npm ci && npm run build
cd ../storefront
printf "API_PROXY_TARGET=http://127.0.0.1:8081\nAPI_URL=http://127.0.0.1:8081\nNEXT_PUBLIC_SITE_URL=https://example.com\n" > .env.production.local
npm ci && npm run build
```

`API_PROXY_TARGET` is read when Next builds, so rebuild after changing it.

## 6. Supervisor (apps and queue worker)

`/etc/supervisor/conf.d/pharmaflow.conf`:

```ini
[program:pharmaflow-queue]
command=php /var/www/pharmaflow/api/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=www-data
autostart=true
autorestart=true
stopwaitsecs=3600
stdout_logfile=/var/log/pharmaflow-queue.log

[program:pharmaflow-admin]
command=npm run start -- -p 3000 -H 127.0.0.1
directory=/var/www/pharmaflow/admin
user=www-data
autostart=true
autorestart=true

[program:pharmaflow-storefront]
command=npm run start -- -p 3001 -H 127.0.0.1
directory=/var/www/pharmaflow/storefront
user=www-data
autostart=true
autorestart=true
```

```bash
sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl status
```

The queue worker runs the AI agents' jobs, refill reminders and prescription reading. After each deploy run
`sudo supervisorctl restart pharmaflow-queue` so it picks up new code.

## 7. Cron (scheduler and backups)

```bash
sudo crontab -u www-data -e
* * * * * cd /var/www/pharmaflow/api && php artisan schedule:run >> /dev/null 2>&1
```

That single line runs the six agents, the daily 10:00 refill reminders and the 02:00 `backup:run`. Copy
`/var/backups/pharmaflow` off the server every day (for example `rclone` or `rsync` to another machine); a backup on
the same disk does not survive losing the server. Test a restore (docs/setup.md, section 5b) before you rely on it.

## 8. Fixed server IP (Nagad)

Nagad only accepts requests from a registered fixed IP. Use the VPS's public IPv4, make sure it is **static** (not
changed by rebuilding the server), and register it with Nagad when you apply for the merchant account. All outbound
gateway and courier calls come from the API on this server. Do not put the API behind a proxy or VPN that changes the
outbound address. Pathao, Steadfast and RedX may also ask for the IP.

## 9. Updating

```bash
cd /var/www/pharmaflow && git pull
cd api && composer install --no-dev --optimize-autoloader && php artisan migrate --force \
  && php artisan config:cache && php artisan route:cache && php artisan event:cache
cd ../admin && npm ci && npm run build
cd ../storefront && npm ci && npm run build
sudo supervisorctl restart all
```

Take a `php artisan backup:run` before every update that includes migrations.

## 10. Before going live checklist

- [ ] **The seeded Admin** is forced to change the password at the first login; the seeder refuses the default in production (set `ADMIN_SEED_PASSWORD`). Create each staff member their own account and consider renaming / replacing the `admin@pharmaflow.test` email.
- [ ] **Replace the test catalogue.** `data/import/medicine.csv` and the ~22,000 medicines imported from it on the development PC are **development / test data of unknown licence**: do not take them to a client. Load a verified catalogue the owner has the right to use, and the official controlled list (the "catalogue under review" gate lifts only then; `pharmaflow:preflight` fails while it holds medicines back).
- [ ] **Delete demo data**: do not run `pos:demo` or the demo seeders on production; remove any demo medicines, customers, sales and stock created while testing. (Ask the owner before deleting anything real.)
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, a fresh `APP_KEY`, strong database password, `.env` readable by the app user only.
- [ ] **`php artisan pharmaflow:preflight` passes** (run it after every deploy; it changes nothing). It exits with an error and prints FAIL when, for example, **delivery zones are enabled but there are no active zones, no active partner, or no rate that has started** (no order could be delivered), when migrations are pending, when `PRIVACY_HASH_KEY` is missing or when `APP_DEBUG` is on in production. WARN lines (for example "Controlled list not loaded from an official source", delivery zones that cannot deliver yet, `online_rx_enabled` on) must each be decided on purpose.
- [ ] **Business settings** filled in: shop name, address, BIN, **pharmacy licence number** (shown in every storefront footer), phone, receipt language.
- [ ] **Accountant confirms VAT**: prices include VAT (the default) or not, VAT rates per medicine, and whether "TAX INVOICE" is turned on. Also confirm **whether the home-delivery charge carries VAT**: today it is a separate line outside the goods VAT.
- [ ] **DGDA confirmation** before turning `online_rx_enabled` on. Controlled medicines are never sold online.
- [ ] **Real keys, one at a time, each tested in the provider's sandbox first**: bKash, Nagad, SSLCommerz (`PaymentProvider`), Pathao / Steadfast / RedX (`CourierProvider`), a real SMS gateway (`MessageProvider`: OTP and reminders), WhatsApp / Messenger (webhook signatures), and the AI provider key with `AI_MODEL`. The payment and courier drivers are written from the providers' documents and are **unverified against live sandboxes** (Nagad least certain).
- [ ] **Fixed server IP** registered with Nagad (section 8).
- [ ] **HTTPS** works on all three names, certbot renewal tested (`sudo certbot renew --dry-run`), HTTP redirects to HTTPS.
- [ ] **Backups scheduled and restore tested**, with a daily copy off the server.
- [ ] Scheduler cron and the Supervisor queue worker are running (`supervisorctl status`; agents appear in the Agent Inbox the next morning).
- [ ] Rate limits and the idle timeout (Settings > Business) reviewed; Redis is not reachable from outside (`ufw` allows only SSH and web).
- [ ] Prescription images are not reachable by URL (`/storage/prescriptions/...` must 404); `storage/app/private` is not served by nginx.
- [ ] A test order on the storefront end to end (cash on delivery), a test sale and return at the POS, a cash shift opened and closed.
- [ ] Staff trained on the Agent Inbox: agents only propose; a person approves.
- [ ] Monitoring: disk space and uptime alerts on the VPS, and a weekly look at the audit log.
