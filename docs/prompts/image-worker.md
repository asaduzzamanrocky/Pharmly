# Task: "image worker" tool for my Ubuntu server: spreadsheet in, optimised images out

Read AGENTS.md, docs/decisions.md, docs/licences.md and docs/prompts/open-licence-images.md first. Inspect what exists (ZIP image import, optimise script tools/media/optimise.mjs, medicine_images and provenance fields) and build only the gaps. Work through all parts in order without waiting for my "continue". Commit each part on its own after tests and lint pass; plain `git push` (never force) at the end. STOP and report only if a check still fails after two honest attempts, free disk on C: falls below 2 GB, a step needs a real paid service or my credentials, or a decision touches money, legal meaning or deletion of real data that you cannot settle with a safe default (record it in docs/decisions.md and continue).

## What I want
A standalone tool in `tools/image-worker/` that runs on my Ubuntu server (not inside the pharmacy app). I give it an Excel sheet (.xlsx, or .csv) listing images I am allowed to use. It downloads each image, checks it, optimises it for the web, and produces a ready ZIP plus a report that I can import into PharmaFlow with the existing one-click ZIP import.

## Rules (never bypass)
- It only downloads URLs from a spreadsheet row that has all of: medicine identifier (PharmaFlow medicine id, barcode, or exact brand + strength + form), image_url, source_name, and a permission_or_licence note (for example "written permission from X on 2026-11-20" or "CC0, Wikimedia Commons"). Rows missing any of these are skipped and reported, never guessed.
- It only downloads from hosts listed in an editable `allowed-hosts.txt` that I maintain. Default list is empty except hosts I add. It never searches, never crawls, never follows links on a page, and never scrapes Google, Google Images, Bing, Medex, pharmacy shops or any site not in the allowlist. It must not contain a search or crawl feature at all.
- Be polite: honour robots.txt for each host, identify itself with a clear User-Agent and my contact email setting, limit to a configurable rate per host (default 1 request per second, max 2 parallel per host), exponential back-off on 429 or 5xx, give up on a row after a few tries.
- Safe downloading: https only (http optional per host in the allowlist), block private, loopback and link-local addresses and any redirect to a host that is not allowlisted (SSRF protection), limit redirects, a size cap (default 15 MB) and a timeout, detect the real file type by its content (JPEG, PNG, WebP, AVIF only), reject anything else, strip metadata, never execute downloaded content.
- No secrets in logs or the spreadsheet. Run as an unprivileged user.
- It never touches the PharmaFlow database or stock. Output is files only.

## PART 1: The worker
1. Language: Node (reuse sharp and the existing optimise logic) or Python (Pillow, openpyxl); pick one, justify in docs/decisions.md, and keep dependencies minimal and licensed for commercial use.
2. Input: `inbox/*.xlsx` or `.csv`. Read the first sheet; accept the column names above (case-insensitive, with a template file `image-sheet-template.xlsx` I can copy). Validate the whole sheet first and show a preview summary before downloading (counts of valid, invalid, blocked-host, duplicate URLs). A `--dry-run` flag stops there.
3. For each valid row: download, validate, de-duplicate by content hash and perceptual hash, reject images under a minimum size (default 400 px short side), optimise to AVIF and WebP at 640, 1280 and 1920 px wide (1280 px under about 200 KB), keep the original in a private `originals/` folder, record width, height and hashes.
4. Resume and idempotency: keep a small local SQLite state file so a stopped run continues where it stopped and a row already done is not downloaded again. Batch size and a `--limit` flag for testing.
5. Output per run in `outbox/<date-time>/`: `images/` (named by medicine id or barcode, in the layout the PharmaFlow ZIP import expects), `manifest.csv` (medicine identifier, file, source_name, source_url, permission_or_licence, author if given, retrieved_at, hashes), `report.xlsx` (every row with status: ok, skipped with reason, failed with reason), and `import-<date-time>.zip` containing images and manifest, ready for the admin "Import images (ZIP)" button. Imported images still arrive as pending for review.

## PART 2: Running on Ubuntu
1. Install script and README for Ubuntu 22.04 or 24.04: dependencies, a dedicated unprivileged user, folders (`inbox`, `outbox`, `originals`, `state`, `logs`), file permissions.
2. Two ways to run: (a) manually `image-worker run inbox/mysheet.xlsx`, (b) a systemd service plus path unit or timer that watches `inbox/` and processes new sheets automatically, with log rotation and a disk-space guard (stop if free space falls under a configurable limit, default 5 GB).
3. A simple way to get files in and out from my Windows PC: document using scp or SFTP, and an optional tiny password-protected local web page (off by default) to upload a sheet and download the ZIP. If you build the web page, bind it to localhost, require a long random token, limit upload size, and explain how to reach it through SSH tunnelling; do not expose it to the internet.
4. Notifications: a short summary written to a `last-run.txt` and logs; no external services.

## PART 3: Tests, docs, report
1. Tests with a local fake HTTP server and fixture images (no real internet): valid row, missing permission, host not allowlisted, redirect to a blocked host, private IP, oversized file, wrong file type disguised as .jpg, duplicate image, tiny image, 429 back-off, resume after a stop, ZIP layout accepted by the PharmaFlow ZIP import (run the import test against it).
2. docs/image-worker.md (setup, sheet columns with an example, allowlist rules, running, troubleshooting), update docs/decisions.md, licences.md (the tool downloads only what I have permission for; I am responsible for the permission notes), go-live-checklist.md, AGENTS.md and the Bangla review file if any UI strings were added.
3. Final reply to me: what was built, commit ids, test results, the install steps, the sheet template location, and what I must do (collect permission, fill the sheet, copy to the server, import the ZIP, review the pending queue).
