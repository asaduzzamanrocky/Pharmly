# Task: make PharmaFlow smaller without changing how it works

Read AGENTS.md, docs/storage-report.md, docs/cleanup-report.md, docs/audit-report.md and docs/decisions.md first. Run this after the current prompt in the queue has finished and been committed. Work through all parts in order without waiting for my "continue". Commit each part on its own after lint, types, builds, backend tests and the e2e suites it touches pass; run both full e2e suites with npm run e2e and a plain `git push` (never force) at the end. STOP and report only if a check still fails after two honest attempts, free disk on C: falls below 2 GB, or something would delete real data.

## Goal and rule
Reduce three sizes and report each before and after: (A) the working folder on disk, (B) the git repository (.git and tracked files), (C) the deployable package a server or the future Windows desktop app would ship (production builds, no dev tools). Behaviour must stay identical: same features, same screens, same API, same data, same permissions, same Bangla text. If a size reduction needs a behaviour change, do not do it; list it under "needs my decision".

## NEVER touch
The database and XAMPP files, my dev database `pharmaflow`, api\storage (uploads, prescriptions, logs in use), .env files, design-reference\, Media\, Fonts\ (original files), docs\prompts\, migrations and seeders, lock files (only change them through npm and composer commands), git history (do not rewrite it, do not force-push), safety code (pack-size confirmation, controlled-medicine checks, stock guards, audit logging, privacy scrub, rate limits, OTP). Do not disturb running dev servers on ports 3000 and 3001; anything they use stays until I stop them.

## PART 0: Measure
1. Free space on C:, then the size of every top-level folder in the project, the .git folder, node_modules and vendor in each app, every .next* folder, public\ assets, tools\, docs\, and the 30 largest files outside node_modules and .git. Write docs/slim-report.md with a before table (A, B, C). Make sure a git tag `slim-before` exists.

## PART 1: Backups and old output (careful: this is real data)
1. List every backup, dump, export and archive INSIDE the project folders (not C:\Users\Rocky\Backups). Move any that are tracked or sit in the repo to a compressed archive in C:\Users\Rocky\Backups\pharmaflow\project-leftovers\ (zip or 7z, with a checksum file), verify the archive by reading it back, and only then remove the originals from the project. Never remove a backup that has no verified copy elsewhere.
2. For C:\Users\Rocky\Backups\pharmaflow itself: do not delete anything. Compress uncompressed dumps with gzip or zip and verify them, keeping the originals until the compressed copy is verified, then ask me (in the final report) before removing the originals. Propose a retention rule (keep the latest 7 daily, 4 weekly, 3 monthly) and add the setting and pruning command to backup:run, with a dry-run default and a required flag to actually prune; do not run the prune yourself.
3. Remove regenerable output that is not in use: .next-e2e, .next-lh, test-results, coverage, playwright-report, tsbuildinfo, PHPUnit and other caches, docs screenshots and lighthouse reports that can be regenerated (keep the summaries in docs). Not the .next folders used by running dev servers.

## PART 2: Dependencies and code size
1. Run knip, depcheck and composer unused checks; remove packages that nothing uses (npm uninstall, composer remove only; never hand-edit lock files). Move tool-only packages from dependencies to devDependencies (npm) and require-dev (composer) where correct, so production installs are smaller. Replace any heavy package that is used for one tiny function with a few lines of our own code only when tests cover it and behaviour is identical.
2. Check for duplicate or very large packages in the production bundle (use the Next.js bundle analyser, or the build's route size table), lazy-load heavy libraries (charts, editor, PDF, GSAP plugins, Lottie) so they load only where used, and remove unused fonts, icon sets and locale data from bundles. Report the JS size per key route before and after; the storefront must stay under 300 KB of JS on the home and directory pages, and must not get slower on Lighthouse.
3. Remove unused PHP packages, unused service providers and unused config; run `composer install --no-dev --optimize-autoloader` for the production-package measurement.

## PART 3: Assets
1. Fonts: ship only the Hidophin weights and styles actually used, as WOFF2 only; subset Latin glyphs if a tool is available and the licence permits subsetting (check docs/licences.md; if unclear, do not subset and say so). Keep the original font files in the git-ignored Fonts\ folder untouched.
2. Images: check every image in public\ and src\: remove unused ones, convert oversized ones to AVIF or WebP at the sizes the pages need, strip metadata, and make sure each page loads only the size it needs (srcset, correct width and height). Keep the originals in git-ignored Media\.
3. Remove unused Lottie, SVG and icon files. No visual change allowed: compare screenshots of the main storefront and admin pages before and after (a Playwright visual check at 360 px and 1280 px), and keep the ones that differ for me to look at.

## PART 4: Repository size
1. Do NOT rewrite history. Run `git gc --prune=now` and `git repack -ad` for local size, and report .git before and after. If large files are in history (find them with git rev-list and sizes), list them with commit ids and tell me what rewriting history would save and what it would risk; do not do it.
2. Check .gitignore so nothing generated, large or licensed (Media, Fonts originals, design-reference, data\import, backups, build output, logs, uploads) can be committed in future; add a pre-commit or CI check that fails on files over 1 MB that are not on an allowlist.

## PART 5: Deployable package
1. Add a script that builds the production package into dist\ (git-ignored): Laravel without dev dependencies and without tests, docs and stubs; Next.js admin and storefront in standalone output mode (`output: standalone`, copying only what is needed); no source maps unless I ask; no node_modules except what standalone needs. Measure it and compare with the folder sizes before.
2. Prove the package works: start it from dist\ on spare local ports against a throwaway copy of the demo database (never my dev database), run the key e2e specs against it, then stop it and remove the throwaway.
3. Note in docs/desktop-plan.md how the smaller package helps the Windows desktop app, and what size it is.

## PART 6: Prove nothing changed
1. Run the backend tests, Pint, lint, type checks, both builds, both full e2e suites (npm run e2e), Lighthouse on storefront home, listing, product, directory and checkout, the secret scan, and `php artisan pharmaflow:preflight`. Results must be equal or better than before (compare to the numbers in docs/audit-report.md). Anything worse is reverted.
2. Update docs/slim-report.md (before and after for A, B and C, what was removed and why, commit ids), docs/decisions.md, docs/progress.md, AGENTS.md. Commit and push.
3. Final reply to me: free space on C: before and after, sizes A, B and C before and after, what was removed, what was only compressed and what is waiting for my decision (backup originals to delete, history rewrite), check results, and anything that could not be made smaller and why.
