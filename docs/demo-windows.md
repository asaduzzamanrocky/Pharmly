# PharmaFlow client demo on your Windows PC

Written for: you, the owner, with no server experience. Everything here is copy and paste.

A **demo** lets a client use PharmaFlow (online store, admin, POS, orders, delivery zones, medicine directory) through one web link, while it runs on **this Windows PC**. It uses **fake data only**, a **free Cloudflare Tunnel**, and a **password gate** so only your client can open it.

> **The demo only works while this PC is on, awake and online.** When the PC sleeps, shuts down or loses the internet, the link stops working. Keep it plugged in. Stop the demo when you do not need it.

## What you need

- This PC (Windows 10 or 11) with the project and **XAMPP** (the same XAMPP you already use).
- **Node.js**, **npm** and **Composer** (already installed if the project runs for you).
- Internet.
- **At least 5 GB free disk** on the drive of the project (the demo makes its own copy of the code, about 2 to 3 GB with node packages). The setup stops by itself if there is less.
- About **3 GB of free memory** while the setup builds (close the browser and other programs for that step).

You do **not** need: Administrator rights, a router change, a Windows Firewall rule, a domain, a credit card or a server.

## Is it safe? (what it can and cannot touch)

- It runs in its **own database** `pharmaflow_demo` with its **own non-root user**. It never reads, changes or deletes your development database `pharmaflow`, its backups or `api\storage`.
- It runs from its **own copy of the code** in `deploy\demo\data\release`. Your dev servers on ports 3000, 3001 and 8000 keep running and are not touched.
- Everything it starts listens on `127.0.0.1` only. The tunnel makes an **outbound** connection, so **no port is opened** on your router or firewall.
- **DEMO_MODE** is a hard switch. In demo mode: SMS, payment, courier, chat and AI are the fake ones and cannot be changed from the admin; nothing leaves this PC (every outgoing web request to the internet is blocked inside the app); phone numbers must be **fake** (`01700000123` style: only `01[3-9]00000` followed by 3 digits is accepted); prescription upload is off; catalogue import is off. The medicine list is invented by the demo seeder, never read from `data\import\medicine.csv`.
- Every page says **DEMO: fake data, nothing here is real**, and every page is `noindex` (search engines are told to ignore it; `robots.txt` disallows everything).
- Nobody can open the demo without the **gate password** (see below).

## One time: set it up

1. Open **PowerShell** in the project folder: in File Explorer open the folder `PMS`, click the address bar, type `powershell`, press Enter.
2. Allow scripts **for this window only** (this changes nothing permanent):

   ```powershell
   Set-ExecutionPolicy -Scope Process -ExecutionPolicy Bypass
   ```

3. Run the setup (it takes **10 to 25 minutes** the first time: it installs and builds two web apps):

   ```powershell
   .\deploy\demo\setup-demo.ps1
   ```

   It: checks disk and memory; starts XAMPP MariaDB if it is not running; creates the database `pharmaflow_demo` and its own user; writes the demo settings with fresh secrets (`deploy\demo\.env.demo`); downloads **Caddy** and **cloudflared** (exact versions, checksums verified); makes the demo's own copy of the code; installs and builds everything into separate folders; builds the fake pharmacy; and prints the preflight. On the preflight, lines about HTTPS, backups, SMS and "demo zones" show **FAIL**: that is expected for a demo.

   Safe to run again at any time. If it stops, read the message (it says what to do) and run it again.

## Every time: start it

```powershell
.\deploy\demo\start-demo.ps1
```

After about a minute it prints a box like this:

```
 PUBLIC ADDRESS : https://something-random.trycloudflare.com
 GATE LOGIN     : user  demo     password  <24 random characters>
```

and the demo logins. The same information is stored in these private files (they are **not** in git): `deploy\demo\current-url.txt`, `deploy\demo\gate-password.txt`, `deploy\demo\demo-logins.txt`.

**You can close the PowerShell window: the demo keeps running** (the programs run hidden).

### Test it from your phone first

Turn **Wi-Fi off** on your phone (use mobile data), open the address, type the gate user and password, and look around. Then check from the PC:

```powershell
.\deploy\demo\demo-doctor.ps1
```

Every line should say **PASS**.

### Send it to your client

Send **one message** with: the address, the gate user (`demo`) and password, and the logins you want them to use (`admin@demo.test` and its password is the easiest). Add the client page `docs/demo-client-page.md` (English and Bangla).

**Quick tunnel addresses change every time the demo starts**, and have **no uptime guarantee** (it is a free service meant for tests). Tell the client the link works only while you have it running, and send the new address after a restart.

### The logins

| Who | Login | What it shows |
|---|---|---|
| Admin | `admin@demo.test` | everything, including **Reset demo** |
| Manager | `manager@demo.test` | purchasing, reports, online orders |
| Pharmacist | `pharmacist@demo.test` | prescriptions, the controlled flow |
| Cashier | `cashier@demo.test` | POS (a shift is already open) |
| Delivery | `delivery@demo.test` | the delivery screens |
| Customer (online store) | phone `01700000101` to `01700000130` | orders, addresses, account |

Passwords are in `deploy\demo\demo-logins.txt`. They are generated once and **stay the same after a reset**.

## Daily commands (all in PowerShell, in the project folder)

| What | Command |
|---|---|
| Start | `.\deploy\demo\start-demo.ps1` (add `-NoTunnel` to test only on this PC at `http://127.0.0.1:8080`) |
| Check everything | `.\deploy\demo\demo-doctor.ps1` |
| Stop (nothing is left running) | `.\deploy\demo\stop-demo.ps1` |
| Reset to fresh fake data (about a minute; everyone is signed out) | `.\deploy\demo\reset-demo.ps1` (or the **Reset demo** button in the admin, Admin only) |
| Update to the latest project code | `git pull`, then `.\deploy\demo\update-demo.ps1` (add `-SkipBuild` if only PHP changed) |
| Logs | `deploy\demo\logs\` (one file per program; they rotate at 5 MB) |

A **nightly reset** runs by itself at 04:00 (shop time) while the demo is running; change `DEMO_RESET_HOUR` in `deploy\demo\.env.demo` (`-1` switches it off) and run `update-demo.ps1 -SkipBuild`. After a reset, `/health` can show a failure for up to about a minute until the scheduler ticks again: that is normal.

### Keep the PC awake

Windows sleeps after a while and the demo disappears with it. Either:

- **Settings > System > Power & battery > Screen and sleep**: set "When plugged in, put my device to sleep after" to **Never**; or
- in PowerShell: `powercfg /change standby-timeout-ac 0` (never sleep while plugged in) and `powercfg /change hibernate-timeout-ac 0`.

Keep the laptop **plugged in** and the lid open (or set "when I close the lid" to "Do nothing"). When the client is done, run `stop-demo.ps1` and, if you like, put the sleep setting back.

## What the client can and cannot do

**Can:** browse the store, search medicines, use the medicine directory and the search popup, add to the cart, check out (cash on delivery or pickup), see their orders; in the admin: sell at the POS, receive stock, see batches and expiry, create purchase orders, handle online orders, change the storefront (menus, home page, theme), see reports, use delivery zones, try every role.

**Cannot (by design):** enter a real phone number (only `01700000xxx`-style fake numbers), upload a prescription, import a medicine catalogue or photos in bulk, send a real SMS, e-mail or chat message, pay with a real gateway or book a real courier, change the drivers, or reach anything outside the demo. Nothing they type is kept after a reset.

## How it is built (for the curious)

One public address, one local reverse proxy (Caddy) on `127.0.0.1:8080`:

| Address path | Goes to |
|---|---|
| `/__gate` | the login gate (password), then a cookie |
| `/api/*`, `/sanctum/*`, `/health`, `/up` | Laravel, through 4 `php-cgi` workers (XAMPP PHP) on ports 9101 to 9104 |
| `/storage/*` | public uploads, served from the demo's own storage folder |
| `/admin*` | the admin (`next start`, port 3200, built with base path `/admin`) |
| everything else | the storefront (`next start`, port 3201) |

A second internal-only address `127.0.0.1:8081` lets the storefront's own server call the API (it cannot send the gate cookie). Also running: a queue worker and a scheduler (both restart themselves if they stop) and `cloudflared`.

| Port | Program |
|---|---|
| 8080 | Caddy (the tunnel points here) |
| 8081 | Caddy, internal API only |
| 3200, 3201 | admin, storefront |
| 9101 to 9104 | php-cgi workers |
| 3306 | XAMPP MariaDB (shared, but the demo uses only its own database) |

Why a **cookie gate** and not plain basic auth on everything: the storefront sends `Authorization: Bearer ...` on its own API calls, which basic auth on every path would reject. The browser asks for the password once at `/__gate`, then carries a cookie (valid 12 hours).

## Troubleshooting

**The tunnel does not start / no address after two minutes.** Check that this PC is online. Read `deploy\demo\logs\cloudflared.log`. A company network, VPN or antivirus can block it: try another network (for example your phone's hotspot). Test locally with `.\deploy\demo\start-demo.ps1 -NoTunnel` to separate "the demo is broken" from "the tunnel is blocked".

**The build runs out of memory** (the message mentions "heap" or "JavaScript heap out of memory"). Close the browser and other programs, then run `.\deploy\demo\setup-demo.ps1` again (it continues). If it still fails, raise `--max-old-space-size=3072` in `setup-demo.ps1` and `update-demo.ps1` to `4096`.

**A login loop, or "CSRF token mismatch".** Open the demo again through the **current** address (an old link from before a restart points at a dead tunnel). Clear the site's cookies. The admin uses a cookie login limited to pages under `/admin`; the storefront uses its own token. If it persists, run `demo-doctor.ps1` and check `SANCTUM_STATEFUL_DOMAINS` in `deploy\demo\.env.demo` ends each entry with `/admin`, then `update-demo.ps1 -SkipBuild`.

**"429 Too many requests" at login.** A built-in safety limit (10 logins a minute from one address). Wait a minute.

**502 or a blank page from the proxy.** A program behind Caddy is down. Run `demo-doctor.ps1`: it says which one (`FAIL process ...`). Then `stop-demo.ps1` and `start-demo.ps1`. Look at the matching file in `deploy\demo\logs\` (for example `admin.log`, `storefront.log`, `php-cgi-9101.log`).

**MariaDB is not running** (`FAIL MariaDB on 3306`). The scripts start it with the documented XAMPP command. If it still does not start, open the XAMPP Control Panel and start MySQL. If it says "Failed to initialize multi master structures", see `docs/setup.md` (the "If XAMPP's MariaDB will not start" paragraph).

**A port is in use** (setup or start says "Port ... is already in use by ..."). Run `.\deploy\demo\stop-demo.ps1` first. If the program named is not part of the demo (for example another web server on 8080), stop that program, or tell me which port to move (the ports are at the top of `deploy\demo\lib.ps1`).

**The client sees the gate prompt again and again.** The cookie lasts 12 hours and is tied to the address: after a restart the address changed, so send the new one.

**I forgot the gate password.** It is in `deploy\demo\gate-password.txt`.

## Later: a fixed address (optional, needs a domain)

The free quick tunnel gives a random address every time. If you add a **domain to Cloudflare** (the free plan is enough) you can use a **named tunnel** with a stable address such as `demo.yourdomain.com`:

1. In PowerShell: `.\deploy\demo\bin\cloudflared.exe tunnel login` (a browser opens; pick the domain).
2. `.\deploy\demo\bin\cloudflared.exe tunnel create pharmaflow-demo` (it prints a tunnel id and writes a credentials file).
3. Create `%USERPROFILE%\.cloudflared\config.yml`:

   ```yaml
   tunnel: pharmaflow-demo
   credentials-file: C:\Users\<you>\.cloudflared\<tunnel id>.json
   ingress:
     - hostname: demo.yourdomain.com
       service: http://127.0.0.1:8080
     - service: http_status:404
   ```

4. `.\deploy\demo\bin\cloudflared.exe tunnel route dns pharmaflow-demo demo.yourdomain.com`
5. Start the demo **without** the quick tunnel and give it the address: `.\deploy\demo\start-demo.ps1 -PublicUrl https://demo.yourdomain.com`, then in a second window run the tunnel: `.\deploy\demo\bin\cloudflared.exe tunnel run pharmaflow-demo`.

**Cloudflare Access (free for up to 50 people)** can replace the Caddy password gate: in the Cloudflare **Zero Trust** dashboard add a **self-hosted application** for `demo.yourdomain.com` with a policy "Emails: the client's address" (a one-time code is e-mailed to them). Cloudflare then asks for the code before anything reaches your PC. You can keep the Caddy gate as a second lock. (Access needs the domain on Cloudflare; it does not work with quick tunnels.)

## Taking the demo away completely

1. `.\deploy\demo\stop-demo.ps1`
2. Delete the folders `deploy\demo\data`, `deploy\demo\bin`, `deploy\demo\logs` and the private files in `deploy\demo\` (`.env.demo`, `state.json`, `Caddyfile`, `gate-password.txt`, `demo-logins.txt`, `current-url.txt`).
3. Drop the demo database (only this one): open `C:\xampp\mysql\bin\mysql.exe -uroot` and run `DROP DATABASE pharmaflow_demo; DROP USER 'pharmaflow_demo'@'127.0.0.1'; DROP USER 'pharmaflow_demo'@'localhost';`

## This is not production

The demo is **not** a live pharmacy: it has fake data, fake drivers and a free tunnel with no uptime promise. For the real launch see `docs/deploy.md` and `docs/go-live-checklist.md`.

## What was checked on this PC (2026-11-23)

Run for real through a free quick tunnel: setup (database, own user, builds, seed), start, the doctor (every check PASS, locally and through the public address), the login gate, 10 browser tests of the running demo (banner, `noindex`, the role logins, the admin under `/admin`, fake numbers only, blocked actions, a customer order, the directory, **Reset demo**), a reset with unchanged logins, and a check that the development database `pharmaflow` was untouched. See `docs/progress.md`.

**Not checked here:** the PowerShell scripts could not be run through PSScriptAnalyzer in this session (installing or loading it was refused by the tool's safety rules). Run it yourself: `Install-Module PSScriptAnalyzer -Scope CurrentUser`, then `Invoke-ScriptAnalyzer -Path .\deploy\demo -Recurse -Settings .\deploy\demo\PSScriptAnalyzerSettings.psd1`. The scripts do pass the PowerShell parser.
