# Image worker (tools/image-worker)

For the person who runs the picture downloads on an Ubuntu server. It turns a spreadsheet of pictures **you have permission to use** into a ZIP for PharmaFlow. It does not search, crawl, follow links or scrape; it downloads exactly the addresses in your sheet, and only from hosts you allow. It never opens the PharmaFlow database.

**You are responsible for the permission notes.** The tool checks that a note is there (and refuses notes that name a non-commercial, no-derivatives, "all rights reserved" or "fair use" licence), but it cannot know whether a permission is real. Keep the e-mails or letters.

## 1. Install (Ubuntu 22.04 or 24.04)

1. Install **Node.js 22 LTS** (22.13 or newer) from https://nodejs.org/en/download or the NodeSource repository. Ubuntu's own `nodejs` package is too old.
2. Copy the `tools/image-worker` folder to the server (see section 5), then run `sudo ./install-ubuntu.sh` inside it. It creates the unprivileged user `imageworker` (no login), installs the program in `/opt/image-worker`, makes the data folders in `/var/lib/image-worker` (`inbox`, `outbox`, `originals`, `state`, `logs`), sets up the systemd units and log rotation, and adds the command `image-worker`. Running it again keeps your settings and data.
3. Edit `/var/lib/image-worker/config.json`: set `contact` (your e-mail address or website; it is sent with every request in the User-Agent). Other settings: 1 request per second per host, at most 2 at a time per host, 15 MB per file, 30 s timeout, shorter side at least 400 px, stop below 5 GB free disk.
4. Edit `/var/lib/image-worker/allowed-hosts.txt` (section 3).
5. `sudo adduser <your login> imageworker`, then log in again, so you can copy sheets in and results out.

## 2. The sheet

Copy `image-sheet-template.xlsx`. The first sheet is read (`.xlsx` or `.csv`); column names ignore upper / lower case.

| Column | Needed | What to write |
|---|---|---|
| `medicine_id` | one identifier | The PharmaFlow medicine id |
| `barcode` | one identifier | Format the column as **Text** so Excel keeps every digit |
| `brand`, `strength`, `form` | one identifier (all three) | For example `Napa`, `500 mg`, `Tablet` |
| `image_url` | yes | The direct address of the picture file (https) |
| `source_name` | yes | Who the picture comes from |
| `permission_or_licence` | yes | `Written permission from X on 2026-11-20`, or `CC0, Wikimedia Commons` |
| `author` | for CC BY / BY-SA | The photographer or owner |
| `source_url` | no | The page that describes the picture and its licence |

Example row: barcode `8941100000000`, image_url `https://images.maker.example/pictures/pack.jpg`, source_name `Maker Ltd.`, permission_or_licence `Written permission from Maker Ltd. by e-mail on 2026-11-20`.

Rows with a missing identifier, address, source or permission are skipped and reported, never guessed. The same `image_url` twice is downloaded once. PharmaFlow checks the licence again: CC BY and CC BY-SA are only accepted there if an Admin switched them on, and need the author.

## 3. allowed-hosts.txt

- One host per line, exactly as in the address (`images.maker.example`, not `https://images.maker.example/path`). No wildcards.
- `http://host` only for a host that really has no https; `host:port` only for an unusual port.
- Empty by default: nothing can be downloaded until you add hosts.
- Add a host only if you may use its pictures **and** its terms allow automated downloads.
- Google, Google Images and other search engines, and Medex, are refused even if listed.
- Redirects must stay on allowed hosts. Addresses that resolve to private, loopback, link-local or other non-public addresses are refused (also after a redirect), and the connection goes to exactly the checked address.
- Every host's `robots.txt` is obeyed. A missing file (404) allows; an unreadable one (server error, timeout) means nothing is downloaded from that host this time.

## 4. Running

- **By hand:** `sudo -u imageworker image-worker run /var/lib/image-worker/inbox/mysheet.xlsx` (add `--dry-run` to check only, or `--limit 5` for a first test).
- **Automatically:** copy a sheet into `/var/lib/image-worker/inbox/`. `image-worker.path` starts the work when a file arrives, and `image-worker.timer` looks again every hour. A finished sheet moves to `inbox/done/`.
- **Stop and continue:** a stopped run (limit, low disk, power cut) continues in the same output folder next time; finished rows are not downloaded again. Pictures refused for what they are (too small, wrong type, a copy) are remembered too; network failures are tried again.
- **Output** (`outbox/<date-time>/`): `images/` (AVIF and WebP at 640, 1280 and 1920 px, never enlarged; 1280 px kept under about 200 KB; camera data removed), `manifest.csv`, `report.xlsx` (every row: ok, skipped or failed, with the reason) and `import-<date-time>.zip` (one WebP per row plus the manifest). Originals stay private in `originals/`.
- **What happened:** `last-run.txt` and `logs/worker.log` (rotated weekly). Addresses are logged without their query string. No e-mail or other outside service is used.
- **Then, in PharmaFlow:** Inventory > Import images (ZIP): upload the ZIP, check the preview, import. The pictures arrive **waiting for review** (Inventory > Picture review) unless the Admin ticks "approve all matched".

## 5. Getting files in and out from Windows

With the OpenSSH client built into Windows (PowerShell):

```
scp C:\Pictures\mysheet.xlsx you@your-server:/var/lib/image-worker/inbox/
scp -r you@your-server:/var/lib/image-worker/outbox/2026-12-01_101500 C:\Pictures\
```

(To copy the program itself the first time: `scp -r tools\image-worker you@your-server:~/image-worker`.) WinSCP or FileZilla over SFTP work too.

### The optional upload page (off by default)

A tiny page to upload a sheet and download the ZIP. It listens **only on 127.0.0.1** of the server and must stay that way: never open its port to the internet and never put it behind a public proxy.

1. On the server: `sudo install -d -m 0700 /etc/image-worker`, then `echo "IMAGE_WORKER_WEB_TOKEN=$(openssl rand -hex 32)" | sudo tee /etc/image-worker/web.env`, `sudo chmod 600 /etc/image-worker/web.env`, `sudo systemctl enable --now image-worker-web`.
2. On Windows, open an SSH tunnel: `ssh -L 8787:127.0.0.1:8787 you@your-server`, then browse to http://localhost:8787. Any user name; the password is the token.

It accepts only `.xlsx` and `.csv` up to 5 MB, only from its own page, and only when addressed as `localhost`.

## 6. Troubleshooting

| What you see | What to do |
|---|---|
| `Set "contact" ... first` | Put your e-mail or website into `config.json` |
| `host not in allowed-hosts.txt` | Add the host exactly as in the address (check `www.` and redirects) |
| `blocked: ... private, loopback or reserved address` | The host points at an internal address: it cannot be used |
| `robots.txt of the host does not allow this address` | The site does not want automated downloads of that path: ask the owner for the files instead |
| `too small` | Ask for a larger picture (shorter side 400 px or more) |
| `not a JPEG, PNG, WebP or AVIF picture` | The address is a web page, not a picture file: you need the direct file address |
| `gave up after 3 tries` | The server is busy or limiting: run the sheet again later |
| `Less than 5 GB free` | Free space, or lower `minFreeGB` |
| Nothing happens after copying a sheet | `systemctl status image-worker.path image-worker`, `journalctl -u image-worker -n 50`, and check the file permissions (the `imageworker` group must read it) |

## 7. Tests

`npm test` in `tools/image-worker` uses a local fake web server and made-up pictures: no internet. It covers a valid row, missing permission, hosts not allowed, redirects to blocked hosts, private addresses, oversized and disguised files, duplicates, tiny pictures, 429 back-off, resume, robots.txt, the upload page and the ZIP layout. `api/tests/Feature/ImageWorkerZipTest.php` imports a ZIP the worker made through the real PharmaFlow import. The install script and systemd units were syntax-checked on Windows only: they have not been run on Ubuntu yet.
