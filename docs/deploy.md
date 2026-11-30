# Deploying PharmaFlow to a small Linux VPS (Ubuntu)

This guide is for the person who sets up the server. Nothing in it is run by the application, and nothing in it calls a real payment, SMS or courier service: those are switched on one at a time at the end (section 14). The shop owner's own to-do list, in plain words, is `docs/go-live-checklist.md`.

One server runs everything: nginx, PHP-FPM (Laravel API), MySQL or MariaDB, Supervisor (queue worker), cron (scheduler), and two Next.js apps (storefront and admin). A 2 vCPU / 4 GB RAM / 60 GB SSD VPS is enough to start. It is a plain install on the server itself (no containers). Commands are for Ubuntu 24.04 LTS.

Replace `example.com` with the real domain and `/var/www/pharmaflow` with the install folder.

## 0. The picture: two domains, one API that is never public

| Address | What | Runs as |
|---|---|---|
| `https://example.com` | Online store (customers) | Next.js `/storefront` on 127.0.0.1:3001 |
| `https://admin.example.com` | Admin (staff) | Next.js `/admin` on 127.0.0.1:3000 |
| `http://127.0.0.1:8081` | Laravel API | nginx + PHP-FPM, **listens on localhost only** |
| `https://api.example.com/health` (optional) | status for an uptime monitor | the same API, only the `/health` path (section 11) |

Both Next.js apps forward `/api/*` (and the admin also `/sanctum/*`) to the Laravel API through their rewrites (`API_PROXY_TARGET`), so **the browser only ever talks to its own domain**:

- **Cookies.** Only staff use cookies (Laravel session + Sanctum). They are set by `admin.example.com`, are **host-only** (`SESSION_DOMAIN=null`, so they are never sent to `example.com`), `Secure` (HTTPS only), `HttpOnly` and `SameSite=Lax`. Customers do not use cookies for login: the storefront keeps a Sanctum token for the customer guard, so a customer's browser holds nothing that works on the admin.
- **Sanctum.** `SANCTUM_STATEFUL_DOMAINS=admin.example.com`: only the admin domain may use cookie login. The storefront is not in the list. The two guards are separate: a customer token never opens a staff route (`actor:staff`), a staff cookie never opens a customer route.
- **CORS.** The browser never calls the API directly, so CORS is not what protects you; it is kept tight anyway: `CORS_ALLOWED_ORIGINS=https://admin.example.com,https://example.com`, credentials allowed, no wildcard.
- **Trusted proxy.** The apps run on the same machine and pass `X-Forwarded-Proto: https`; Laravel trusts `127.0.0.1` / `::1` only, so it knows the visitor used HTTPS (this is what makes HSTS and secure cookies behave).

`php artisan pharmaflow:preflight` (section 17) checks every setting in this section and prints PASS or FAIL for each.

## 1. Server basics

```bash
# fresh Ubuntu 24.04 LTS, logged in as root only for this first step
adduser deploy && usermod -aG sudo deploy
rsync --archive --chown=deploy:deploy ~/.ssh /home/deploy      # your SSH key goes to the new user
# from now on log in as deploy (ssh deploy@server); then, as deploy:
sudo sed -i 's/^#\?PermitRootLogin.*/PermitRootLogin no/; s/^#\?PasswordAuthentication.*/PasswordAuthentication no/' /etc/ssh/sshd_config
sudo systemctl reload ssh      # test a second SSH login BEFORE you close the first one

sudo apt update && sudo apt upgrade -y
sudo apt install -y nginx mariadb-server supervisor git unzip curl ufw fail2ban certbot python3-certbot-nginx logrotate unattended-upgrades \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-gd php8.3-bcmath php8.3-intl
# Node.js 22 LTS (for the two Next.js apps) and Composer
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash - && sudo apt install -y nodejs
curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer

# firewall: SSH and web only. MySQL (3306) and the API (8081) are never opened.
sudo ufw default deny incoming && sudo ufw default allow outgoing
sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw enable
sudo ufw status verbose
sudo dpkg-reconfigure -plow unattended-upgrades      # automatic security updates
sudo timedatectl set-timezone UTC                      # dates are stored in UTC; the app shows Asia/Dhaka
```

MySQL 8 works the same as MariaDB below (`sudo apt install mysql-server`). The development PC only ever ran MariaDB 10.4: see section 14 ("MySQL 8 rehearsal still pending").

## 2. PHP-FPM, fonts and the PDF invoice

The online-order **PDF invoice** is made with mPDF, which needs:

- PHP extensions **mbstring, gd, zlib (built in), xml** (installed above). Without `mbstring` or `gd` the invoice returns an error.
- **Fonts in the repository**, nothing to install on the server: `api/resources/fonts/HindSiliguri-Regular.ttf` and `HindSiliguri-Bold.ttf` (SIL Open Font License; the licence text is next to them). Bangla invoices embed Hind Siliguri; English invoices use DejaVu Sans, which ships inside mPDF. Do not delete these files: the Bangla invoice cannot be made without them. (The thermal receipt uses the same font from `admin/public/fonts`, served by the admin.)
- A **writable temp folder**: `api/storage/app/mpdf` (created on first use; `chown -R www-data:www-data storage` covers it).
- `memory_limit = 256M` in `/etc/php/8.3/fpm/php.ini` (a 100-line invoice needs about 40 MB; a margin avoids surprises) and `upload_max_filesize = 6M`, `post_max_size = 8M` (prescription photos are limited to 5 MB in the app).
- Hide the PHP version: `expose_php = Off`.

`php artisan pharmaflow:preflight` has three PDF rows (fonts, extensions, temp folder). To see a real Bangla PDF, place a cash-on-delivery test order from the storefront in Bangla and open its invoice: conjuncts like প্র, ক্ষ and ৳ must look right, not boxes.

## 3. Database (dedicated user, strong password)

```bash
sudo mysql_secure_installation          # root password, remove test db and anonymous users, no remote root
DBPASS="$(openssl rand -base64 36 | tr -d '/+=' | cut -c1-32)"; echo "$DBPASS"     # copy it into api/.env, then forget it
sudo mysql -e "CREATE DATABASE pharmaflow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'pharmaflow'@'localhost' IDENTIFIED BY '$DBPASS';
GRANT ALL PRIVILEGES ON pharmaflow.* TO 'pharmaflow'@'localhost'; FLUSH PRIVILEGES;"
```

- The application connects as **`pharmaflow`**, never as `root`, and the user can only touch this one database. Preflight fails if `DB_USERNAME` is `root` or the password is shorter than 16 characters.
- The database listens on **localhost only** (`bind-address = 127.0.0.1` in `/etc/mysql/mariadb.conf.d/50-server.cnf`) and ufw does not open 3306.
- The controlled-drug register uses database triggers: the user needs `TRIGGER` (`ALL PRIVILEGES` covers it). With binary logging on, also set `log_bin_trust_function_creators=1` for the migration. **This trigger SQL has been run on MariaDB 10.4 only**: see the MySQL 8 rehearsal in section 14.
- A separate backup user is optional; `backup:run` uses the application's own login.

## 4. Get the code and configure the API

```bash
sudo mkdir -p /var/www/pharmaflow && sudo chown $USER /var/www/pharmaflow
git clone <your-repo-url> /var/www/pharmaflow && cd /var/www/pharmaflow/api
composer install --no-dev --optimize-autoloader
cp .env.example .env && php artisan key:generate
git rev-parse --short HEAD > VERSION      # shown in the daily heartbeat; repeat after every update
```

Edit `api/.env` (never commit it; `chmod 640 .env && sudo chown deploy:www-data .env`):

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.example.com
STOREFRONT_URL=https://example.com
LOG_CHANNEL=daily
LOG_LEVEL=warning
LOG_DAILY_DAYS=14

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=pharmaflow
DB_USERNAME=pharmaflow
DB_PASSWORD=<the 32-character password from section 3>

CACHE_STORE=database
QUEUE_CONNECTION=database
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
SESSION_DOMAIN=null
SANCTUM_STATEFUL_DOMAINS=admin.example.com
CORS_ALLOWED_ORIGINS=https://admin.example.com,https://example.com

BACKUP_PATH=/var/backups/pharmaflow
BACKUP_KEEP=14
ADMIN_SEED_PASSWORD=<10+ characters, letters and numbers, not the default>
PRIVACY_HASH_KEY=<php -r "echo bin2hex(random_bytes(32));">     # its own secret, 32+ characters, never the APP_KEY, never change it later
```

- `APP_URL` is only the name Laravel uses for itself (invoices, signed links); the API is reached through the two Next.js apps. Use `https://`: preflight fails otherwise.
- With `APP_ENV=production` the seeder refuses to run without a strong `ADMIN_SEED_PASSWORD` and refuses `password123`. The first Admin must change that password at the first login. Run `db:seed` before `config:cache`.
- Redis is optional (this guide uses the database for cache, queue and sessions, which is enough for one shop). If you add Redis later, bind it to localhost and give it a password.
- Leave every payment, courier, SMS, WhatsApp, Messenger and AI key **empty** until its step in section 14. Empty keys keep the fake / sandbox drivers.

```bash
php artisan migrate --force
php artisan db:seed --force          # roles, permissions and the first Admin (read the go-live checklist first)
php artisan storage:link             # only the public disk (product images); prescriptions and backups stay private
php artisan config:cache && php artisan route:cache && php artisan event:cache
sudo chown -R www-data:www-data storage bootstrap/cache && sudo chmod -R u+rwX,g+rwX storage bootstrap/cache
sudo mkdir -p /var/backups/pharmaflow && sudo chown www-data:www-data /var/backups/pharmaflow && sudo chmod 750 /var/backups/pharmaflow
```

## 5. nginx

`/etc/nginx/sites-available/pharmaflow` (then `sudo ln -s` into `sites-enabled`, remove `default`). The security headers for the admin and storefront pages are sent by the Next.js apps themselves (CSP, frame, content-type, referrer, permissions) and by the API (`SecurityHeaders` middleware); nginx adds HSTS and hides its version.

```nginx
# /etc/nginx/conf.d/security.conf
server_tokens off;
limit_req_zone $binary_remote_addr zone=perip:10m rate=20r/s;

# Laravel API: local only, reached by the two Next.js apps (and by the uptime monitor through the optional public block below)
server {
    listen 127.0.0.1:8081;
    root /var/www/pharmaflow/api/public;
    index index.php;
    client_max_body_size 8M;                # prescription photos are limited to 5 MB in the app
    location / { try_files $uri /index.php?$query_string; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param PHP_VALUE "upload_max_filesize=6M \n post_max_size=8M";
    }
    location ~ /\.(?!well-known) { deny all; }          # .env, .git ...
    location ~* \.(sql|zip|log|bak)$ { deny all; }      # backups and logs are never served
    # public/ contains only index.php and the public product images (storage link); there is no /storage/prescriptions
}

# Online store
server {
    server_name example.com www.example.com;
    client_max_body_size 8M;
    limit_req zone=perip burst=60 nodelay;
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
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
    client_max_body_size 8M;
    limit_req zone=perip burst=60 nodelay;
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
    # optional: only the shop's own address may open the admin
    # allow 203.0.113.10; deny all;
    location / {
        proxy_pass http://127.0.0.1:3000;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}

# Optional: the health check for the uptime monitor, and NOTHING else of the API
server {
    server_name api.example.com;
    location = /health {
        proxy_pass http://127.0.0.1:8081/health;
        proxy_set_header Host localhost;
    }
    location / { return 404; }
}
```

Chat webhooks (WhatsApp / Messenger) and payment gateway callbacks arrive on the storefront domain and are forwarded to the API by the same rewrite.

## 6. HTTPS

```bash
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d example.com -d www.example.com -d admin.example.com -d api.example.com --redirect --agree-tos -m you@example.com
sudo certbot renew --dry-run                      # renewal works; certbot installs a timer that renews by itself
```

Check from outside: `curl -sI http://example.com` redirects to https; `curl -sI https://admin.example.com | grep -i -E "strict-transport|content-security|x-frame"` shows the headers. Run it through an online TLS test (SSL Labs) once: grade A is the aim. HSTS is already sent; do not submit the domain to a browser preload list until everything has worked over HTTPS for a few months.

## 7. The two Next.js apps

```bash
cd /var/www/pharmaflow/admin
echo "API_PROXY_TARGET=http://127.0.0.1:8081" > .env.production.local
npm ci && npm run build
cd ../storefront
printf "API_PROXY_TARGET=http://127.0.0.1:8081\nAPI_URL=http://127.0.0.1:8081\nNEXT_PUBLIC_SITE_URL=https://example.com\n" > .env.production.local
npm ci && npm run build
cd .. && node tools/deploy/scan-secrets.mjs     # no secret in the repo or in the built files (section 12)
```

`API_PROXY_TARGET` is read when Next builds, so rebuild after changing it. Put **no secrets** in `NEXT_PUBLIC_*` variables: they are copied into the pages every visitor downloads.

### 7b. A new client: their own domain and shop settings

Each client gets their own copy of the code, database and `.env` files. Nothing client-specific is written in the code: the shop name, address, phone, WhatsApp, opening hours, licence number, logo and pages all come from the settings API, and the two addresses come from environment variables.

1. **DNS.** Point the client's domain (for example `example.com`) and an admin name (`admin.example.com`) at the server. Wait until `nslookup` answers, then get the HTTPS certificates (section 6).
2. **API `.env`.** Set `APP_URL`, `STOREFRONT_URL=https://example.com`, `SANCTUM_STATEFUL_DOMAINS=admin.example.com,example.com`, `CORS_ALLOWED_ORIGINS=https://admin.example.com,https://example.com`, and a fresh `APP_KEY` (`php artisan key:generate`). Never copy another client's `.env`.
3. **Storefront `.env.production.local`.** `API_PROXY_TARGET` and `API_URL` (the API, never public) and `NEXT_PUBLIC_SITE_URL=https://example.com` (canonical links, sitemap, share image). Rebuild after any change.
4. **Admin `.env.production.local`.** `API_PROXY_TARGET`. Rebuild.
5. **nginx.** One server block per domain (section 5), each with its own certificate.
5b. **Instant storefront refresh (optional).** Put the same long random string in the API `.env` as `STOREFRONT_REVALIDATE_SECRET` and in the storefront `.env.production.local` as `REVALIDATE_SECRET`. After a publish the API calls `POST <STOREFRONT_URL>/revalidate`; without it the storefront still refreshes itself within 10 seconds. Then run `php artisan storefront:starter` once (it creates the SAMPLE starter storefront if there is none and never overwrites); the dashboard warns until the owner has replaced it and published.
5c. **Admin button and publish preview.** In the admin `.env.production.local` set `NEXT_PUBLIC_STOREFRONT_URL=https://example.com` (the "Visit online store" button). In the storefront `.env.production.local` set `FRAME_ANCESTORS=https://admin.example.com` so the admin may show the storefront in its publish-preview popup (nobody else may frame the shop; the default is none). Rebuild both.
6. **Shop settings, in the admin (Settings > Shop identity):** name in English and Bangla, address, phone, WhatsApp, email, opening hours, DGDA licence number, BIN, logo and favicon. Then Settings > Pages: edit and **review** all eight pages (the template texts must be replaced by the shop's real text).
7. **Check.** `php artisan pharmaflow:preflight`, then open `https://example.com/robots.txt`, `/sitemap.xml` and a product page, and share the home page in WhatsApp to see the card.

Do not reuse one client's database, `APP_KEY`, uploads or backups for another. Run `node tools/deploy/scan-secrets.mjs` before handing over.

## 8. Queue worker, apps and scheduler

Supervisor `/etc/supervisor/conf.d/pharmaflow.conf`:

```ini
[program:pharmaflow-queue]
command=php /var/www/pharmaflow/api/artisan queue:work --sleep=3 --tries=3 --max-time=3600
user=www-data
autostart=true
autorestart=true
stopwaitsecs=3600
stdout_logfile=/var/log/pharmaflow/queue.log
stderr_logfile=/var/log/pharmaflow/queue.err.log

[program:pharmaflow-admin]
command=npm run start -- -p 3000 -H 127.0.0.1
directory=/var/www/pharmaflow/admin
user=www-data
autostart=true
autorestart=true
stdout_logfile=/var/log/pharmaflow/admin.log
stderr_logfile=/var/log/pharmaflow/admin.err.log

[program:pharmaflow-storefront]
command=npm run start -- -p 3001 -H 127.0.0.1
directory=/var/www/pharmaflow/storefront
user=www-data
autostart=true
autorestart=true
stdout_logfile=/var/log/pharmaflow/storefront.log
stderr_logfile=/var/log/pharmaflow/storefront.err.log
```

```bash
sudo mkdir -p /var/log/pharmaflow && sudo chown www-data /var/log/pharmaflow
sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl status
```

The **scheduler** is one cron line for the web user (it runs the six agents, the 10:00 refill reminders, the 02:00 `backup:run`, the nightly `privacy:scrub`, the daily heartbeat and a one-minute `pharmaflow:tick` that tells the preflight and `/health` the scheduler is alive):

```bash
sudo crontab -u www-data -e
* * * * * cd /var/www/pharmaflow/api && php artisan schedule:run >> /dev/null 2>&1
```

systemd instead of Supervisor / cron works too; the two things that must be true are the same: `queue:work` runs all the time and restarts after a crash, and `schedule:run` runs every minute. After each deploy run `sudo supervisorctl restart pharmaflow-queue` so the worker loads the new code. `pharmaflow:preflight` and `GET /health` both fail if the worker or the scheduler has stopped reporting.

## 9. Log rotation

Laravel writes `storage/logs/laravel-YYYY-MM-DD.log` (one file per day, 14 kept because of `LOG_CHANNEL=daily` and `LOG_DAILY_DAYS=14`). The Supervisor logs and nginx logs need logrotate:

```bash
sudo tee /etc/logrotate.d/pharmaflow >/dev/null <<'EOF'
/var/log/pharmaflow/*.log {
    weekly
    rotate 8
    compress
    delaycompress
    missingok
    notifempty
    copytruncate
}
EOF
sudo logrotate --debug /etc/logrotate.d/pharmaflow      # a dry run
```

nginx's own `/var/log/nginx/*.log` is rotated by the nginx package. Logs can contain phone numbers (the fake SMS driver writes the code there) and order numbers: keep them readable by `root` and `www-data` only and do not paste them into chats or tickets.

## 10. Backups: copied OFF the server, and a monthly restore test

`php artisan backup:run` (nightly at 02:00 by the scheduler) writes one zip (database dump + prescription images) into `BACKUP_PATH` and keeps the newest `BACKUP_KEEP`. **A backup on the same disk is lost with the server**, so a second job copies the folder elsewhere every day, and leaves a marker file that the preflight checks.

```bash
# /usr/local/bin/pharmaflow-offsite.sh   (run as the user that owns the remote key; example uses rsync over SSH to another machine or a storage box)
#!/bin/bash
set -euo pipefail
SRC=/var/backups/pharmaflow
rsync -a --delete-after -e "ssh -i /home/deploy/.ssh/backup_key" "$SRC"/ backupuser@backup-host:/srv/pharmaflow-backups/
touch "$SRC/.offsite-last-copy"      # preflight: FAIL if this is older than 48 hours or missing
```

```bash
sudo chmod 750 /usr/local/bin/pharmaflow-offsite.sh
sudo crontab -u www-data -e          # 03:30 every day, after the 02:00 backup
30 3 * * * /usr/local/bin/pharmaflow-offsite.sh >> /var/log/pharmaflow/offsite.log 2>&1
```

- The remote copy should be **encrypted** (for example `rclone` with a `crypt` remote, or an encrypted disk on the backup host) because it contains prescription images. Keep the encryption key somewhere that is **not** on the VPS.
- Keep at least 14 daily copies there, plus one per month for a year.
- **Monthly restore test** (put it in the owner's calendar; the go-live checklist repeats it). On a scratch machine or a scratch database, never on the live one:

```bash
# 1 pick the newest zip from the OFF-SERVER copy (not from the VPS), copy it to the scratch machine
unzip -o pharmaflow_YYYY-MM-DD_HHMMSS.zip -d /tmp/restore-test && ls -l /tmp/restore-test /tmp/restore-test/private | head
# 2 load the dump into a scratch database
mysql -u root -p -e "DROP DATABASE IF EXISTS pharmaflow_restore_test; CREATE DATABASE pharmaflow_restore_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p pharmaflow_restore_test < /tmp/restore-test/db_*.sql
# 3 the numbers must make sense: medicines, batches, sales, orders, users, prescriptions (compare with the live shop's dashboard)
mysql -u root -p pharmaflow_restore_test -e "select count(*) medicines from medicines; select count(*) sales from sales; select max(created_at) last_sale from sales; select count(*) users from users;"
# 4 a prescription image from the zip opens (it is the real file, not empty)
# 5 clean up: DROP DATABASE pharmaflow_restore_test; delete /tmp/restore-test (it holds private data)
```

Write the date, the zip name, the counts and "restore OK" in a log book. A restore that has never been tried is not a backup. To restore for real after a disaster, see the rollback steps in section 16.

## 11. Monitoring: uptime, errors, backups

1. **Uptime check.** Create an external check (UptimeRobot, Better Stack, Healthchecks.io "ping" or any similar service) that requests `https://api.example.com/health` every minute. It returns **200** with `{"status":"ok","checks":{"database":"ok","queue":"ok","storage":"ok","worker":"ok","scheduler":"ok"}}` and **503** when any part fails (in production a stopped queue worker or scheduler counts). The answer contains no names, counts, versions or paths. Also check `https://example.com/` and `https://admin.example.com/login` so a Next.js crash is noticed. Alert by SMS or phone call, not only e-mail.
2. **Error tracking.** Laravel errors go to `storage/logs`. Send them somewhere you will read: add Sentry (or Flare, Bugsnag) to the API **only after** you have decided what it may see: an error report can contain request data. Switch off personal data (`send_default_pii = false`), scrub `phone`, `password`, `code`, `address`, prescription fields, and use the EU / your own region. Do the same for the two Next.js apps if you add a browser error tracker. Until then, look at `tail -n 100 storage/logs/laravel-$(date +%F).log` after every deploy and once a week. No third-party service is called by this repository.
3. **Daily heartbeat.** `php artisan pharmaflow:heartbeat` collects the version, the last sale time, the last backup time and its age, free disk space, and the queue state (pending and failed jobs, worker and scheduler age). **It sends nothing unless `HEARTBEAT_URL` is set** in `.env` (off by default); run `php artisan pharmaflow:heartbeat --print` to see exactly what would be sent. Point `HEARTBEAT_URL` at a dead-man's-switch such as Healthchecks.io: it alerts you when the heartbeat **stops arriving** (server down, scheduler dead).
4. **Alert on a backup older than 24 hours.** The heartbeat contains `backup_ok` and `backup_age_hours`. With Healthchecks.io-style services use two checks: (a) the heartbeat above (alert if it does not arrive within 26 hours) and (b) in the backup script, ping a second URL only after a **successful** `backup:run`: `php artisan backup:run && curl -fsS https://hc-ping.com/<your-uuid>` (a cron line at 02:10). Alert if (b) is silent for 26 hours. `pharmaflow:preflight` also fails when the newest backup is older than 24 hours.
5. **Disk and memory.** `df -h` and `free -m` weekly, or an alert from the VPS provider at 80% disk. The heartbeat reports free disk percent.
6. **Failed jobs.** `php artisan queue:failed` should be empty; the heartbeat shows the count.
7. Test every alert once on purpose (stop the worker, wait; rename the backup folder, wait) and write down who gets the message.

## 12. Security hardening: what is in the code and what to check

**In the code (tested):**

- **Login lockout and rate limits.** Staff login: 10 tries a minute per address, 5 a minute per account and address, and a hard cap of 20 tries in 15 minutes per account from anywhere (then HTTP 429 with `Retry-After`, even with the right password). Customer sign-up 10/min, password reset 5/min, OTP send 5/min, OTP verify 10/min (and a wrong code is burnt after a few tries), medicine requests 10 an hour per address and 5 per phone, checkout 20/min, the public catalogue 120/min per address, `/health` 60/min.
- **Security headers.** The API sends `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Permissions-Policy`, a CSP of `default-src 'none'; frame-ancestors 'none'` (not on PDFs: it breaks the browser's PDF viewer) and HSTS in production / over HTTPS. The admin and the storefront send, from `next.config.ts`: a **CSP** (`default-src 'self'`; scripts and styles `'self' 'unsafe-inline'` because Next.js needs inline scripts; images `'self' data: blob:`; `connect-src 'self'`; `frame-ancestors 'none'`; `object-src 'none'`; `form-action 'self'`), `X-Content-Type-Options`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` and HSTS (production build). A nonce-based CSP without `'unsafe-inline'` would be stricter; it needs a middleware on every request and is listed as future work.
- **Uploads.** Prescription images: JPEG, PNG or PDF only, 5 MB, at most 5 per order; the type is checked from the file's **content** (two rules), never from its name, and the file is stored under a random name on the private disk. A PHP script renamed `.jpg` is refused (tested).
- **Private files.** Prescription images and backups are outside every public folder, are never on the public disk, and the only way to open a prescription is the staff route, which is logged. Tested: `/storage/prescriptions/...` and `/backups/...` answer 404, a guest gets 401, a customer or cashier 403. `pharmaflow:preflight` fails if the private storage or the backup folder is under `public/`.

**On the server (check once, then after changes):**

```bash
# the API port and the database are not reachable from outside
nmap -Pn -p 22,80,443,3000,3001,3306,6379,8081 <server-ip>      # run from ANOTHER machine: only 22, 80, 443 open
curl -sI https://example.com/storage/prescriptions/x.jpg | head -1       # 404
curl -sI https://example.com/backups/ | head -1                           # 404
curl -sI https://admin.example.com/.env | head -1                          # 404, never 200
```

**Dependency audits** (run before every release; the results of the last run are in `docs/go-live-checklist.md`, "Security checks done"):

```bash
cd api && composer audit                 # PHP packages
cd admin && npm audit --omit=dev         # admin
cd storefront && npm audit --omit=dev    # storefront
```

**No secrets in the repository or in the built files:** `node tools/deploy/scan-secrets.mjs` (reads `git ls-files`, the values of `api/.env` and the built `admin/.next` and `storefront/.next`; prints only file names, never a secret; exit code 1 on a finding). If it ever finds a real secret, treat the secret as leaked: rotate it first, then remove it.

## 13. Fixed server IP (Nagad)

Nagad only accepts requests from a registered fixed IP. Use the VPS's public IPv4, make sure it is **static** (not changed by rebuilding the server), and register it with Nagad when you apply for the merchant account. All outbound gateway and courier calls come from the API on this server. Do not put the API behind a proxy or VPN that changes the outbound address. Pathao, Steadfast and RedX may also ask for the IP.

## 14. Switching providers on, one at a time (each with its rollback)

**Rule:** one provider at a time, in this order. Before each one: `php artisan backup:run`, and `php artisan pharmaflow:preflight` is clean apart from the item you are about to change. After each one: wait a full day of normal trading before the next. The system never calls a real provider by itself; nothing below happens until a person puts a key in `.env` and clears the config cache. **None of the payment or courier drivers has been run against the provider's real sandbox yet** (Nagad least certain), and **the real SMS driver is built but has no provider gateway class yet** (it is written from the provider's official documentation): the first step is therefore a short development task, then configuration.

| # | Provider | Before | Switch on | Test | Rollback |
|---|---|---|---|---|---|
| 1 | **SMS gateway** (OTP, availability and refill messages): see the next sub-section | The queued driver, retries, status rows, limits and masking are built and tested; **the provider's own gateway class is written after its official API documentation is read** (name, endpoint, fields, authentication, Unicode rule, balance and delivery-report calls). Then `.env`: `MESSAGE_DRIVER=sms`, `SMS_GATEWAY`, `SMS_API_URL`, `SMS_API_KEY`, `SMS_SENDER_ID`; `php artisan config:cache`; restart the queue worker | **Only when the owner says so:** `php artisan sms:test 01XXXXXXXXX` (dry run) then `php artisan sms:test 01XXXXXXXXX --confirm` sends ONE real message to the owner's own number. Then sign up on the storefront with that number; try a wrong code; try the password reset. | The sixth code request in an hour is refused (429). `php artisan pharmaflow:preflight` shows the SMS balance. Look at `sms_messages` statuses (sent / delivered / failed) after a day. | Set `MESSAGE_DRIVER=fake`, `config:cache`, restart the worker. Customers can no longer verify phones (preflight FAIL again); tell the shop to take phone orders. Messages already queued fail harmlessly. |
| 2 | **bKash or SSLCommerz sandbox** | Provider sandbox account and **test** keys in `.env` (only sandbox base URLs exist in the code; there is no live switch) | In the admin Settings, allow the method; place a storefront order, pay with the provider's **test** wallet; confirm the order turns Paid and the callback is logged; cancel an order and use "Mark refunded" | Underpay, abandon the payment page, replay the callback: the order must not turn Paid by mistake (the app re-checks the payment with the gateway) | Remove the keys from `.env`, `config:cache`: the method disappears from checkout; cash on delivery stays |
| 3 | **Live payments** (a developer change plus the owner's decision) | Merchant contract signed; the accountant confirmed how gateway fees, refunds and VAT are booked; a developer adds the live base URL behind its own setting and gets a **code review**; Nagad needs the fixed IP (section 13) | Put the **live** keys in; place a real 10 BDT order with your own wallet; refund it through the provider's dashboard and "Mark refunded"; reconcile with the provider's statement the next day | Compare the provider's report with the Online Orders page for a week before announcing it | Remove the live keys, `config:cache`; for any order stuck "paid online" without stock movement, refund it from the provider dashboard and cancel it in the admin |
| 4 | **Courier: Pathao** | Sandbox (merchant) keys first, then store id | Settings > Delivery: choose the courier for one test zone; confirm an order, "Hand to courier": a tracking number is saved | Cancel the parcel in the courier's dashboard and confirm the order shows it | Set the zone's partner back to "Own riders" / manual, or remove the keys: orders fall back to manual booking |
| 5 | **Courier: Steadfast** | Keys | same as above | same | same |
| 6 | **Courier: RedX** | Access token | same as above | same | same |
| 7 | **WhatsApp / Messenger chat** | Meta business verification, webhook URL on the storefront domain, signing secret in `.env`, `CHAT_CHANNEL_DRIVER=whatsapp` | Send a message from your phone: the agent answers stock and price questions, hands any health question to a pharmacist (it must never give dosing advice) | Send a health question in Bangla and English: both must hand over | `CHAT_CHANNEL_DRIVER=fake`; the webhook then ignores messages |
| 8 | **AI provider** (agents, prescription reading) | `AI_API_KEY`, `AI_MODEL`, `AGENTS_DRIVER=live`; `rx_image_to_ai_enabled` stays OFF until the owner agrees prescription images may be sent out | Run `php artisan agents:run reorder`: a proposal appears in the Agent Inbox; nothing changes stock or money until a person approves | Watch the cost for a week (AI price settings in `.env`) | `AGENTS_DRIVER=fake` |

### The SMS driver (what is built, how to switch it on, what it costs)

**Built and tested without any provider** (nothing in the repository calls a real SMS service; the tests use a scripted stand-in and refuse every HTTP request):

- `MESSAGE_DRIVER=fake` stays the default. `MESSAGE_DRIVER=sms` switches the same `MessageProvider` interface to the queued driver. Settings come only from `.env` (`config/sms.php`): `SMS_GATEWAY`, `SMS_API_URL`, `SMS_API_KEY`, `SMS_SENDER_ID`, optional `SMS_TIMEOUT`, `SMS_DAILY_CAP` (default 1000), `SMS_OTP_PER_PHONE_HOUR` (5), `SMS_OTP_PER_PHONE_DAY` (10), `SMS_OTP_PER_IP_HOUR` (20), `SMS_LOW_BALANCE` (200).
- **The provider-specific class is not written yet.** `App\Services\Messaging\Sms\GatewayManager::GATEWAYS` is empty on purpose: a provider class (endpoint, request fields, authentication, response and error codes, Unicode flag, balance call, delivery report) is added from that provider's official documentation, implementing `SmsGateway` (`send`, `balance`) and throwing `SmsTransientException` (retry) or `SmsPermanentException` (stop). Until it exists, `MESSAGE_DRIVER=sms` fails the preflight with "No SMS gateway named ... has been written yet".
- **Queue, retry and backoff.** Each message is a `SendSmsJob` on the queue (a worker must be running, section 8): 5 tries, waiting 10 s, 1 min, 5 min, 15 min. A temporary failure (timeout, 5xx, rate limited) is retried; a permanent one (bad number, bad key, rejected sender, no balance) is not. A message that was already sent is never sent twice. The queued job is **encrypted** in the `jobs` table, because it holds the phone number and a code.
- **Status.** One row per message in `sms_messages`: `queued`, `sent`, `delivered`, `undelivered`, `failed`, the number of SMS parts, the provider's reference, the number of tries and a masked error. **No message text and no full phone number are stored** (a masked label such as `01712****78` and a keyed hash only). `SmsDeliveryReports::apply(providerMessageId, status)` moves a message forward when the gateway receives a delivery report (callback or status lookup, if the provider offers one); a late "sent" never undoes "delivered". The daily heartbeat carries only counts by status.
- **Masking.** Logs, status rows, error messages and the preflight never contain a full phone number, a code or the API key (numbers of 4+ digits become `****`, the configured key and URL become `***`; the queue worker's own exception report is cleaned too). Tested with a hostile provider error that repeats the number, the code and the key. The **fake** driver is different: it writes the whole message to the log so you can read the code on a development PC; never use it in production (the preflight fails it).
- **Limits.** OTP sends: per phone per hour and per day, and per address per hour (HTTP 429 with `Retry-After`, nothing sent), on top of the older 3 codes per 10 minutes per phone. A **daily cap** of messages in total (`SMS_DAILY_CAP`): over it nothing is sent until the next day and the customer sees "The code could not be sent right now". Sign-up itself still works when a limit stops the code.
- **Balance in the preflight.** When the driver is `sms` and fully configured, `php artisan pharmaflow:preflight` asks the provider for its balance (the only check that talks to anything outside the server; skip it with `--no-network`). PASS above `SMS_LOW_BALANCE`, FAIL below it or when the provider cannot be asked, WARN when the provider has no balance call (then look at its dashboard weekly).

**Bangla and the cost per part.** An SMS with any Bangla letter (or the taka sign, a curly quote, an emoji) is sent as **Unicode (UCS-2)**: **70 characters fit in one SMS, and only 67 per part once the text needs two or more**. A plain English text is 160 / 153 (GSM-7). So the same sentence costs about 2.5 times as many parts in Bangla, and **one stray non-GSM character turns an English message into a Unicode one**: a shop name with a special letter, or a customer's name in Bangla inside an English text. Run `php artisan sms:estimate` to see every message the system sends with its parts in English and Bangla (it flags a Bangla text that has not been translated yet); `php artisan sms:estimate "any text"` checks one text. **Rule for the Bangla reviewer:** keep the OTP texts under 70 characters so they stay one part; the refill reminder is already two parts even in English (163 characters with a long medicine list). Cost risk in numbers: at the default cap of 1000 messages a day, if every message were a 3-part Bangla text the day's worst case is 3000 parts; multiply by the provider's price per part (ask the provider whether it bills by 70 / 67 or by another rule: the sizes are in `config/sms.php` and must match what it documents).

**Order of switching on.**
1. Read the provider's official documentation with the developer; write the gateway class and its tests with HTTP fakes (no real call).
2. Put the four values in `.env`, `php artisan config:cache`, `sudo supervisorctl restart pharmaflow-queue`.
3. `php artisan pharmaflow:preflight` (SMS driver PASS, SMS balance PASS).
4. **Only when the owner says so:** `php artisan sms:test 01XXXXXXXXX` (shows what it would do), then with `--confirm` (sends ONE real message, 1 part, English, to that number). It refuses to run unless the driver is `sms` and everything is configured.
5. A real sign-up on the storefront with the same number; a wrong code; the password reset; check `sms_messages` and the provider's own report.
6. Rollback: `MESSAGE_DRIVER=fake`.

After every step: `php artisan pharmaflow:preflight`, look at `storage/logs`, and write the date, who did it and what was tested in the log book.

## 15. Performance: targets and how to measure

**Targets:** the POS search and the storefront search answer in **p95 under 300 ms** over HTTP with the full catalogue loaded (about 22,000 medicines now; the design target is 50,000). The measurements on the development PC (MariaDB 10.4, plain PHP, one request at a time) are in `docs/decisions.md`; they say nothing about the VPS.

On the real server, from your own computer or from the server itself:

```bash
read -s BENCH_PASSWORD; export BENCH_PASSWORD        # a Cashier login, not the owner's
node tools/perf/search-bench.mjs --admin https://admin.example.com --store https://example.com \
     --email cashier@example.com --password-env BENCH_PASSWORD --n 200 --target 300
```

It prints p50, p95, p99 and the slowest answer for the POS search and the storefront search and exits with an error (code 1) if any p95 is above the target or any request failed. It only reads data (the one write is the login session). If it fails: check `EXPLAIN` of the search query, `innodb_buffer_pool_size` (about 50% of the RAM), `php8.3-fpm` `pm.max_children`, and that OPcache is on.

**The MySQL 8 rehearsal is still pending.** Everything in this repository (the migrations, the controlled-drug-register triggers, the search queries, the backup / restore and the upgrade procedure) has been run on MariaDB 10.4.32 only: this development PC has no MySQL 8. Before the first real go-live, do the rehearsal described in section 16 on MySQL 8, record the restore time, the migration time and the row counts, and run the benchmark above on that server. Until then "works on MySQL 8" is an assumption, and the go-live checklist keeps the item open.

## 16. Updating

Short form (for a small update with no migration):

```bash
cd /var/www/pharmaflow && git pull && git rev-parse --short HEAD > api/VERSION
cd api && composer install --no-dev --optimize-autoloader && php artisan migrate --force \
  && php artisan config:cache && php artisan route:cache && php artisan event:cache
cd ../admin && npm ci && npm run build
cd ../storefront && npm ci && npm run build
sudo supervisorctl restart all
php artisan pharmaflow:preflight
```

Take a `php artisan backup:run` before every update that includes migrations. Anything with a migration or an import follows the full procedure:

### Upgrade procedure (backup, rehearse on a copy, migrate, verify, roll back)

Use this for every update that contains a migration, a new setting that changes behaviour, or an import. Do the steps in order and write the times and counts down.

**0. Before you start.** Pick a quiet time. Run `php artisan pharmaflow:preflight` and `git status` on the server (no local edits). Note the version you are on: `git rev-parse --short HEAD`, and tag it: `git tag before-upgrade-$(date +%F)`.

**1. Back up, then check the backup.**
```bash
cd /var/www/pharmaflow/api
php artisan backup:run                                   # database dump + private files (prescription images) in BACKUP_PATH
STAMP=$(date +%F_%H%M)
mysqldump --single-transaction --routines --triggers --default-character-set=utf8mb4 -u root -p pharmaflow > /var/backups/pharmaflow/pharmaflow_before-upgrade_$STAMP.sql
ls -l /var/backups/pharmaflow/pharmaflow_before-upgrade_$STAMP.sql      # not empty
tail -1 /var/backups/pharmaflow/pharmaflow_before-upgrade_$STAMP.sql    # must say "-- Dump completed on ..."
grep -c '^CREATE TABLE' /var/backups/pharmaflow/pharmaflow_before-upgrade_$STAMP.sql   # about as many tables as the database has
```
Copy the file off the server (docs section 7). Do not continue until the file exists, is not empty and ends with the "Dump completed" line.

**2. Rehearse on a copy (never on the real database).** Use the **same database engine and version as production (MySQL 8)**.
```bash
mysql -u root -p -e "DROP DATABASE IF EXISTS pharmaflow_rehearsal; CREATE DATABASE pharmaflow_rehearsal CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
time mysql -u root -p pharmaflow_rehearsal < /var/backups/pharmaflow/pharmaflow_before-upgrade_$STAMP.sql     # restore time
# row counts BEFORE (medicines, generics, brands, batches, stock_movements, sales, orders, users, audit_logs, ...)
mysql -u root -p pharmaflow_rehearsal -e "select 'medicines' t, count(*) n from medicines union all select 'batches', count(*) from batches union all select 'stock_movements', count(*) from stock_movements union all select 'sales', count(*) from sales union all select 'orders', count(*) from orders union all select 'users', count(*) from users"
# point the app at the copy for this one command only
DB_DATABASE=pharmaflow_rehearsal php artisan migrate --pretend          # what will run
time DB_DATABASE=pharmaflow_rehearsal php artisan migrate --force       # migration time
# row counts AFTER: they must be the same as before (a migration that only adds columns never changes a count)
DB_DATABASE=pharmaflow_rehearsal php artisan pharmaflow:preflight
DB_DATABASE=pharmaflow_rehearsal php artisan privacy:scrub --dry-run
mysql -u root -p -e "DROP DATABASE pharmaflow_rehearsal;"               # only this scratch database
```
Record: restore time, migration time, the counts before and after. If a count changed, or a migration failed, **stop**: fix it and rehearse again. The rehearsal on this development PC (22,683 medicines) restored in 2.5 s and migrated in under a second on MariaDB 10.4; **it has not been run on MySQL 8** (see the going-live checklist).

**3. Migrate the real database.**
```bash
cd /var/www/pharmaflow && php api/artisan down --retry=60                # visitors see "back soon"
git pull
cd api && composer install --no-dev --optimize-autoloader
time php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan event:cache
cd ../admin && npm ci && npm run build
cd ../storefront && npm ci && npm run build
sudo supervisorctl restart all
cd ../api && php artisan up
```
A command that imports or backfills data (for example `medicine:import ... --apply`) is run only after its dry run was read, and only once.

**4. Verify.**
1. `php artisan pharmaflow:preflight`: no FAIL.
2. The row counts equal the counts you recorded before (plus what the upgrade is meant to add).
3. Smoke test with a test account: sign in, search a medicine at the POS, make a test sale and a return, open the storefront home and a product, place a cash-on-delivery test order and cancel it, open Settings.
4. `tail -n 100 storage/logs/laravel.log` shows no new errors; `sudo supervisorctl status` shows everything running; the queue worker is processing.

**5. Roll back (if step 3 or 4 fails).** Do **not** run `php artisan migrate:rollback` on production: some migrations copy or fill data and cannot be undone safely.
```bash
cd /var/www/pharmaflow/api && php artisan down
mysqldump --single-transaction --routines --triggers -u root -p pharmaflow > /var/backups/pharmaflow/pharmaflow_failed-upgrade_$STAMP.sql   # keep what was entered since the backup
mysql -u root -p -e "DROP DATABASE pharmaflow; CREATE DATABASE pharmaflow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p pharmaflow < /var/backups/pharmaflow/pharmaflow_before-upgrade_$STAMP.sql
cd .. && git checkout before-upgrade-<date>                              # the tag from step 0
cd api && composer install --no-dev --optimize-autoloader && php artisan config:cache && php artisan route:cache
cd ../admin && npm ci && npm run build && cd ../storefront && npm ci && npm run build
sudo supervisorctl restart all && cd ../api && php artisan up
```
Anything entered between the backup and the rollback (sales, orders, stock) is only in the `failed-upgrade` dump: tell the shop and re-enter it by hand, or fix forward instead. Decide fast; the longer the shop trades on the new version, the more there is to lose.

## 17. Before going live

`php artisan pharmaflow:preflight` is the machine's checklist: it prints **PASS**, **FAIL** or **WARN** for each of these and exits with an error if anything FAILs (run it after every deploy; it changes nothing and calls nothing outside the server):

| Group | Checks |
|---|---|
| Application | `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` and `PRIVACY_HASH_KEY` present and long enough, no placeholder passwords or keys |
| HTTPS and cookies | `APP_URL`, `STOREFRONT_URL` and the CORS origins are `https://` and not localhost / `.test`; Secure, HttpOnly and SameSite cookies; Sanctum domains are real |
| Drivers | SMS driver is not `fake` (FAIL); chat and AI drivers `fake` (WARN); payment / courier drivers sandbox-only (WARN) |
| Accounts | the default admin password was changed; the seeded admin's forced password change is done |
| Database | not `root`, password 16+ characters, no pending migrations |
| Backups | folder exists and is writable, nightly backup on, newest backup under 24 hours, copied off the server in the last 48 hours |
| Processes | queue worker and scheduler reported in the last 5 minutes |
| Private files | prescriptions and backups are outside every public folder |
| PDF | Bangla invoice fonts present, PHP extensions, temp folder writable |
| Shop details | BIN, DGDA licence number, VAT confirmed by the accountant |
| Delivery | zones enabled implies active zones with an active partner and a started rate |
| Medicines | the controlled list is loaded from an official source; the catalogue review gate is clear; the catalogue is confirmed as the verified list; no demo stock; no SAMPLE zones |

The things a program cannot know are in `docs/go-live-checklist.md` (accountant, DGDA, the verified catalogue, the Bangla review, rotating keys, the first-client acceptance test). Also keep these open until they are done:

- [ ] **Run the upgrade rehearsal on MySQL 8** (section 16, "Upgrade procedure", step 2) on a copy of the real database, with the restore time, migration time and row counts written down. Only MariaDB 10.4 has been tried.
- [ ] Payment and courier drivers are unverified against live sandboxes (section 14).
- [ ] Redis, MySQL and port 8081 are not reachable from outside (`nmap` check in section 12).
- [ ] Staff trained on the Agent Inbox: agents only propose; a person approves.

## 18. Licences

mPDF (the invoice PDF library) is GPL-2.0, which matters if the code is ever shipped to other people (for example in a desktop app). See `docs/licences.md` before doing that.

## 19. The smaller deployable package (dist\)

Instead of copying the whole project with its `node_modules` and `.next` folders (about 1.9 GB), build a production package on the PC that has the project:

```powershell
.\tools\package\build-dist.ps1 -ApiProxyTarget http://127.0.0.1:8000 -SiteUrl https://your-domain
```

It writes `dist\` (git-ignored, about 207 MB): `dist\api` (Laravel without dev packages and tests, an empty `storage` skeleton, no `.env`), `dist\admin` and `dist\storefront` (Next.js standalone servers: `node server.js` with `PORT` and `HOSTNAME`; no source maps). Upload `dist\` to the server, add the real `.env` to `dist\api`, and run the usual steps of this guide (migrations, `php artisan optimize`, nginx, Supervisor). The web apps bake their API address in at build time, so build the package for its target. To prove a package works before you ship it: `.\tools\package\smoke-dist.ps1` (spare ports, throwaway database, removes everything afterwards). Add `-StripCjkFonts` to `build-dist.ps1` only if the owner agrees to drop mPDF's Chinese, Japanese and Korean fonts (about 50 MB; docs/slim-report.md).

## MySQL 8 and monitoring (added 2026-12-01)

- **Check the server first** (on the server, with an account allowed on databases `pharmaflow_ci_%` and `pharmaflow_verify_%`): `MYSQL_USER=... MYSQL_PWD=... tools/db/check-mysql.sh` (the test step needs the dev packages: add `--no-tests` on a production install). It works only in a throwaway database that it creates and drops.
- **Trigger setting:** with the binary log on (the MySQL 8 default) add `log_bin_trust_function_creators=1` to the MySQL settings and restart, or the register migration stops with error 1419.
- **Alerts:** set `ALERT_EMAIL` (and a real `MAIL_MAILER` once the owner chooses an e-mail service). `ops:check` and `backup:verify` run from the scheduler. For `backup:verify` set `BACKUP_MYSQL` and, if the app account may not create databases, `BACKUP_VERIFY_USER` / `BACKUP_VERIFY_PASSWORD`.
- **Outside watch:** point an uptime service at `GET /health` (a stopped scheduler cannot report itself). `HEALTH_TOKEN` switches on `GET /health/details` for you.

