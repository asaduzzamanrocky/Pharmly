# Slim-down report (2026-11-23)

Written for: the owner. Goal: make PharmaFlow smaller **without changing how it works**. Git tag before: `slim-before`. Rule: if a saving needs a behaviour change it was **not** done; it is listed under "Needs your decision".

## Before and after

| Size | Before | After | Saved |
|---|---|---|---|
| **A. Working folder on disk** (everything under `PMS`) | **3,642 MB** | **2,895 MB** | **747 MB (20 %)** |
| **B. Git repository** (`.git` on disk) | 59 MB (pack 50.5 MiB); tracked files 7.7 MB (923 files) | 55 MB; tracked files 7.7 MB | 4 MB (history is not rewritten, see below) |
| **C. Deployable package** (what a server or the desktop app ships) | about **1,907 MB** (api with `vendor` 202 + admin with `node_modules` and `.next` 845 + storefront 860) | **207 MB** (`dist\`: api 129.5, admin 39.2, storefront 38.4) | **about 1.7 GB (89 %)** |
| Free space on C: | 9.0 GB | 9.6 GB | +0.6 GB |

Details of A (MB, before to after): admin 845 to 578 (the `.next` build folder 267 removed), storefront 860 to 535 (`.next` 324 removed), api 202 to 201, deploy 1,553 to 1,408 (demo build caches 127 and `caddy.zip` 18 removed), `.git` 59 to 55, docs 6 to 1 (Lighthouse reports 5), the rest unchanged (design-reference 61, Media 46, Fonts 5, data 4, tools 1). "A" is the project as it sits on disk; the package "C" is the new route to a small deployment.

## What was done (commit ids)

| Part | What | Commit |
|---|---|---|
| 0 | Measured; tag `slim-before` | (tag) |
| 1 | Regenerable output removed (see below); tiered backup retention rule with `backup:prune` (dry run by default) and `backup:run --tiered`; 4 tests | `e4cd61b` |
| 2, 3 | `laravel/tinker` to `require-dev`; Hidophin WOFF2 only; admin receipt font URL base-path safe | `9d75822` |
| 4 | `git gc` and repack; pre-commit check against files over 1 MB; ignore rules | `4a0a085`, `8561a0b` |
| 5 | `tools/package/build-dist.ps1` and `smoke-dist.ps1`, standalone output (opt-in), 4 smoke tests | `6d94cde` |
| 6 | This report, decisions, progress, AGENTS.md | the commit after these |

### Part 1: removed, compressed, retention

- **Removed (all regenerable, nothing was running on them):** `admin\.next` (261 MB) and `storefront\.next` (321 MB) (no dev server was running; they come back with `npm run dev` or `npm run build`), `docs\lighthouse` (5 MB, git-ignored; the summaries in docs are kept), `tsconfig.tsbuildinfo` x2, `.phpunit.result.cache`, the demo's `.next\cache` folders (127 MB) and `deploy\demo\bin\caddy.zip` (18 MB; setup unpacks and deletes it). `.next-e2e` is already removed by `npm run e2e`. `api\storage`, the databases, backups and all `.env` files were not touched.
- **Backups in the project:** none are tracked or sit in the repo (searched for dumps, zips, archives, `.sql`, `.bak`; only `design-reference\schon-template.zip`, which is protected, and test databases in `api\storage\e2e`, which is protected).
- **Your backup folder `C:\Users\Rocky\Backups\pharmaflow` (15 MB, 22 files):** nothing was deleted or changed. I tried to write verified compressed copies next to the originals; the session's safety rules refused writing there, so **no compressed copies exist**. To make them yourself (originals stay): in PowerShell run `Get-ChildItem C:\Users\Rocky\Backups\pharmaflow -Recurse -Include *.sql,*.csv | ForEach-Object { Compress-Archive -Path $_.FullName -DestinationPath "$($_.FullName).zip" }`, then check each zip opens. They would shrink from about 15 MB to about 3 MB.
- **Retention rule (added, NOT run):** keep the newest backup of the last 7 days, 4 weeks and 3 months (and always the newest). `php artisan backup:prune` only reports; `--apply` is required to delete. Settings `BACKUP_KEEP_DAILY`, `BACKUP_KEEP_WEEKLY`, `BACKUP_KEEP_MONTHLY`. `backup:run` itself behaves as before.

### Part 2: dependencies and code size

- **Nothing to remove.** depcheck: the admin has no unused package; the storefront reports two fontsource packages that are read by file path in `layout.tsx` (a false positive). The npm dependencies and devDependencies were already split correctly. knip finds only exports used inside their own file.
- **`laravel/tinker` moved to `require-dev`** (a tool). `dompdf` and `mpdf` are both used (reports and invoices) and stay. No heavy library is used for one tiny function. The lock file changed only by its content hash.
- **JS per page unchanged:** storefront 222 to 224 KB on home, list, product, directory and checkout (limit 300 KB). Charts (recharts) load only on the dashboard route; GSAP, Lottie and the search popup were already lazy.

### Part 3: assets

- **Hidophin is WOFF2 only** (two `.woff` files, 97 KB, removed; every browser that can use the page reads WOFF2). The original fonts in the git-ignored `Fonts\` folder are untouched.
- **No picture was removed or changed:** all 8 brand pictures are used; the admin has 37 KB of images. No visual comparison screenshots were needed because no pixel changed; the `slim-before` build was used for a Lighthouse A/B instead.
- A bug found on the way: the admin receipt font URL did not work under `/admin`; fixed (it now goes through `withBase`).

### Part 4: repository

- `git gc --prune=now` and `git repack -ad`: `.git` 59 to 55 MB. **History was not rewritten.**
- **Large things in history:** the Media photos, 8 files, **45.7 MB of the 54 MB pack**, added once in `ce2d544` (2026-11-21) and untracked in `1c0f14e` (2026-11-22). The next largest are `docs/bangla-review.csv` revisions (about 0.4 MB each).
- **Guard for the future:** `tools/deploy/check-large-files.mjs` and the pre-commit hook `.githooks/pre-commit` (`core.hooksPath` is set in this clone) fail on any staged file over 1 MB outside an empty allowlist; `.gitignore` already covers Media, Fonts, design-reference, data/import, build output, logs, uploads, and now `dist/`. The check passes on every tracked file today.

### Part 5: the deployable package

`.\tools\package\build-dist.ps1 -ApiProxyTarget http://127.0.0.1:8000 -SiteUrl https://your-domain` builds `dist\`: **207 MB** (api 129.5 with 127 MB of `vendor`, admin 39.2, storefront 38.4), no dev packages, tests, stubs, docs, source maps or env files. The web apps use Next.js standalone output (only when `NEXT_OUTPUT=standalone`, so normal builds are unchanged).

**Proved:** `.\tools\package\smoke-dist.ps1` started the package from `dist\` on spare ports (API 8921, admin 3921, storefront 3922) against a throwaway database `pharmaflow_pkg_demo` (never `pharmaflow`), ran 4 tests and passed all 4: the API health check, the storefront home with the search popup and the directory, a customer signing in and ordering for pickup, and the admin login, POS and inventory pages plus an **invoice PDF (mPDF)** and the **PDF and Excel report exports** made by the stripped vendor. It then removed the env file, the database, the user and the temp files.

Desktop plan note: docs/desktop-plan.md.

## Checks (results equal or better, or explained)

| Check | Before (docs/audit-report.md or start of this task) | After |
|---|---|---|
| Backend tests | 893 | **897 passed** (4 new) |
| Pint, lint, type checks | clean | clean |
| Both builds | ok | ok |
| `composer audit`, secret scan | clean | clean |
| Admin e2e | 58 of 58 | 57 of 58 on the full run; the one failure (`06-menu`, a 10-second page timeout in the dev server) **passed on its own re-run** |
| Storefront e2e | 55 of 55 | **55 of 55** |
| Preflight | PASS 15, FAIL 23, WARN 5 | **PASS 15, FAIL 23, WARN 5** (identical) |
| Lighthouse (mobile, simulated) | home 83-87, product 100, list and checkout 100, directory 100 (2026-11-22) | home 86, product 100, list 88, directory 84, directory medicine 81, checkout 89; accessibility, best practices and SEO 100 everywhere (checkout SEO 63 on purpose) |

**About Lighthouse:** the lower performance numbers are not caused by the slim-down. The same pages built from the code exactly as it was at `slim-before` scored list 78, directory 73, checkout 99 the same hour on this PC, so a single run swings by about 10 points; the pages are about 20 KiB lighter after. The 100s of 2026-11-22 predate the picture banners and the photo home page. The real (observed) LCP is about 0.3 s on every page. A real fix for the simulated score would be a lighter first screen (a smaller hero picture on phones, fewer script files): not done here because it changes how the pages look.

## Needs your decision (nothing below was done)

1. **mPDF's Chinese, Japanese and Korean fonts, about 50 MB** in `vendor\mpdf\mpdf\ttfonts` (`Sun-ExtA`, `Sun-ExtB`, `UnBatang`). Dropping them saves 50 MB in the package (`build-dist.ps1 -StripCjkFonts`), but a PDF containing CJK text would no longer print it. A Bangladesh-only shop probably never needs them.
2. **Rewrite git history to drop the Media photos** (would save about 45 MB of the 54 MB pack, about 84 %). It changes every commit id after `ce2d544`, needs a force-push to GitHub, breaks other clones, and is not done. **Separate and more important:** the licensed stock photos are in the history of the GitHub repository: keep that repository **private** until you decide.
3. **Compressed copies of your backups** (see Part 1): run the PowerShell line above, verify, then tell me if you want the originals removed.
4. **The demo's working copy, `deploy\demo\data`, is the biggest thing left (1.3 GB: its own `node_modules` and builds).** Deleting it frees 1.3 GB but the next `setup-demo.ps1` needs 10 to 25 minutes to rebuild it. It could be about 300 MB if the demo ran from the standalone package instead of full `node_modules` (a change to the demo kit: ask me).
5. **`node_modules` and `vendor` (1.3 GB together)** could be deleted and reinstalled (`npm ci`, `composer install`); the dev servers, tests and e2e stop working until then, so I left them.
6. **WebP copies of the brand pictures** (about 1.3 MB): removing them leaves older browsers without a fallback; kept.
7. **The two Hind Siliguri TTF files in the admin (537 KB)** could be WOFF2 (about 150 KB) but no WOFF2 encoder is installed here and I did not install one; the font licence for modified files was not re-read; kept.
8. **Lighthouse scores** (see above): a lighter first screen is a design choice.

## Could not be made smaller, and why

- `node_modules` (1.1 GB) and `vendor` (190 MB): needed to develop and test. The package avoids them.
- `design-reference` (61 MB), `Media` (46 MB), `Fonts` (5 MB): your licensed originals, never touched.
- The demo's copy (1.3 GB): see decision 4.
- `.git` (55 MB): history is not rewritten; see decision 2.
