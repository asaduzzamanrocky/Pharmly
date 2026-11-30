# Image worker

Reads a spreadsheet of pictures **you have permission to use**, downloads each one only from hosts you listed, checks and optimises it, and makes a ZIP that PharmaFlow imports with **Inventory > Import images (ZIP)**. It never searches or crawls, never follows links on a page, and never touches the PharmaFlow database or stock. Full guide: [docs/image-worker.md](../../docs/image-worker.md).

## Install on Ubuntu 22.04 or 24.04

1. Install Node.js 22 LTS (22.13 or newer) from nodejs.org or NodeSource.
2. Copy this folder to the server, then `sudo ./install-ubuntu.sh`.
3. Set `contact` in `/var/lib/image-worker/config.json` and add your hosts to `/var/lib/image-worker/allowed-hosts.txt`.
4. Copy a sheet (start from `image-sheet-template.xlsx`) into `/var/lib/image-worker/inbox/`.

Results: `/var/lib/image-worker/outbox/<date-time>/` (`images/`, `manifest.csv`, `report.xlsx`, `import-<date-time>.zip`) and `/var/lib/image-worker/last-run.txt`.

## Run by hand (any machine with Node 22.13+)

```
npm ci
node bin/image-worker.mjs run my-sheet.xlsx --dry-run     # check the sheet; downloads nothing
node bin/image-worker.mjs run my-sheet.xlsx --limit 5     # a small first go
node bin/image-worker.mjs run my-sheet.xlsx               # the rest (continues the same output)
npm test                                                  # local fake server, no internet
```

The working folder is the current folder, or `--home <dir>` (it holds `config.json`, `allowed-hosts.txt`, `inbox/`, `outbox/`, `originals/`, `state/`, `logs/`).
