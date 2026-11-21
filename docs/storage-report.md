# Storage report (measured 2026-11-22, read-only; nothing was deleted, moved or changed)

Not committed. Raw numbers: the PowerShell output was saved in the session scratchpad (`measure.txt`).

## Drives

| Drive | Free | Total |
|---|---|---|
| C: (the project, XAMPP, npm cache, temp) | **7.1 GB** | 117.8 GB |
| E: | 4.6 GB | 668.8 GB |
| F: | 38.8 GB | 262.7 GB |

C: is the tight one. The work-stop limit I was given is 2 GB free.

## Total PMS size: 6.56 GB (7,045,875,070 bytes)

| Top-level folder | Size | Share |
|---|---|---|
| admin | 4.67 GB | 71% |
| storefront | 1.60 GB | 24% |
| api | 174 MB | 2.6% |
| .git | 51 MB | 0.8% |
| Media | 46 MB | 0.7% |
| design-reference | 11 MB | 0.2% |
| docs | 9 MB | 0.1% |
| Fonts | 4 MB | 0.06% |
| data | 4 MB | 0.06% |
| tools | 0.2 MB | ~0 |

Almost all of `admin` and `storefront` is build output and Turbopack cache, not source.

## Where the space is

| Path | Size | Can be regenerated? | How | Safe to remove? |
|---|---|---|---|---|
| `admin\.next-e2e` | 3.14 GB | yes | recreated by the next `npx playwright test` (dev server cache) | **yes** (stop e2e runs first) |
| `admin\.next` | 1.03 GB | yes | `npm run dev` / `npm run build` | **yes** (stop the dev server on :3000 first; it is running now) |
| `storefront\.next-e2e` | 813 MB | yes | next `npm run e2e` | **yes** |
| `storefront\.next` | 311 MB | yes | `npm run dev` / `npm run build` | **yes** (stop the dev server on :3001 first; it is running now) |
| `storefront\.next-lh` | 54 MB | yes | the Lighthouse build recipe in docs/lighthouse-results.md | **yes** |
| `admin\node_modules` | 505 MB | yes | `npm ci` (needs internet or the npm cache) | **ask me** (dev servers and e2e stop working until reinstalled) |
| `storefront\node_modules` | 458 MB | yes | `npm ci` | **ask me** |
| `api\vendor` | 167 MB | yes | `composer install` then `composer dump-autoload -o` | **ask me** (the API stops working until reinstalled) |
| `docs\screenshots` | 4.0 MB | yes | `SHOTS=1 npx playwright test e2e/screenshots.spec.ts` | yes (git-ignored) |
| `docs\lighthouse` | 4.1 MB | yes | the Lighthouse commands in docs/lighthouse-results.md | yes (git-ignored) |
| `admin\test-results`, `storefront\test-results`, `admin\e2e\.auth` | ~0 MB | yes | next e2e run | yes (nothing worth freeing) |
| `.git` | 51 MB | no | it is the history | **no** |
| `api\storage` (logs 0.1 MB, app 2.2 MB, e2e 1.6 MB) | 4.2 MB | partly | e2e files and logs regenerate; `storage\app` holds uploads | **ask me** (nothing to gain: 4 MB) |
| `Media` | 46 MB | no | not in git | **no** |
| `Fonts` | 4 MB | no | not in git (Hidophin fonts you added) | **no** |
| `data` | 4 MB | no | not in git (`data/import/`) | **no** |
| `design-reference` | 11 MB | no | the licensed template zip and its unzipped copy | **no** |

The 20 largest single files under PMS (excluding node_modules and .git) are all Turbopack `.sst` cache files inside `admin\.next-e2e` (up to 249 MB each, several versions of Next kept side by side), `storefront\.next-e2e` and `admin\.next`.

## Backups (`C:\Users\Rocky\Backups\pharmaflow`): 14.7 MB in total, never to be removed

| Item | Size |
|---|---|
| `import-backfill` | 3.6 MB |
| `import-rehearsal` | 3.6 MB |
| `import-applied` | 0.4 MB |
| `import-dryrun`, `import-dryrun2`, `import-dryrun3` | 0.4 MB each |
| `pharmaflow_before-pack-review_2026-11-20_0024.sql` | 5.5 MB |
| five other `pharmaflow_before-*.sql` dumps | 0.1 MB each |

Tiny, and they are the only safety copies of the development database: **do not remove**.

## XAMPP

| Path | Size | Safe to remove? |
|---|---|---|
| `C:\xampp\mysql\data` (the whole MariaDB data folder) | 152 MB | **no** |
| `C:\xampp\mysql\data\pharmaflow` (the project database) | 31 MB | **no** |
| `C:\xampp\mysql\backup` (XAMPP's own stock backup folder) | 38.5 MB | **no** (not mine to judge; ask me) |

No quarantined copy of the data folder was found under `C:\xampp\mysql` or `C:\xampp` (searched for names containing data, quarantine, backup, old, bak).

## Caches outside the project

| Path | Size | Can be regenerated? | Safe to remove? |
|---|---|---|---|
| npm cache `C:\Users\Rocky\AppData\Local\npm-cache` | **6.77 GB** | yes, packages are downloaded again on the next `npm install` | **ask me** (`npm cache clean --force`; the next install is slower and needs internet) |
| `%TEMP%` (`C:\Users\Rocky\AppData\Local\Temp`) | 886 MB | mostly yes | **ask me** (it holds this session's scratchpad and may hold other programs' files) |
| Composer cache `C:\Users\Rocky\AppData\Local\Composer` | 106 MB | yes | yes (re-download on the next `composer install`) |
| Playwright browsers | none (tests use the Microsoft Edge that comes with Windows) | n/a | n/a |

## Space I would free

| What | Frees |
|---|---|
| Only the regenerable build folders of the project (`admin\.next-e2e` 3.14 GB + `admin\.next` 1.03 GB + `storefront\.next-e2e` 0.81 GB + `storefront\.next` 0.31 GB + `storefront\.next-lh` 0.05 GB) | **about 5.3 GB** |
| plus the generated `docs\screenshots` and `docs\lighthouse` | about 5.3 GB (+8 MB) |
| plus the Composer cache | about 5.4 GB |
| plus the npm cache (ask) | about 12.2 GB |
| plus `%TEMP%` (ask) | about 13.1 GB |

C: would go from 7.1 GB free to about 12.4 GB with the build folders only, and to about 20 GB with the caches too.

## Recommendation (nothing done yet)

1. Clearing the five `.next*` build folders and the generated screenshots and Lighthouse reports is the safe step: about 5.3 GB, all rebuilt automatically, but the two dev servers (:3000 and :3001) and any running e2e must be stopped first.
2. The npm cache (6.77 GB) is the other big item; it is only a download cache.
3. Do not touch the backups, the database folders, `data`, `Media`, `Fonts`, `design-reference` or `api\storage\app`.
4. Drive F: has 38.8 GB free if the project (or only the caches) is ever moved.

Waiting for you to say what to clear.
