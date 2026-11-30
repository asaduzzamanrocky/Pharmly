# Task: bulk medicine images from openly licensed sources only (plus one-click ZIP import)

Read AGENTS.md, docs/decisions.md and docs/licences.md first. Inspect the existing photo features (receiving "Add photo", photos-missing report, bulk attach tool, manufacturer-images import) and list the gaps in docs/progress.md; build only the gaps. Work through all parts in order without waiting for my "continue". Commit each part on its own after lint, types, builds, backend tests and the e2e suites it touches pass; run both full e2e suites with npm run e2e and a plain `git push` (never force) at the end. STOP and report only if a check still fails after two honest attempts, free disk on C: falls below 2 GB, a step needs a real paid service or my credentials, or a decision touches money, legal meaning or deletion of real data that you cannot settle with a safe default (record it in docs/decisions.md and continue).

## Rules
- Never scrape or download from Google, Google Images, Bing, Medex, pharmacy shops, manufacturer sites or any site that has not given permission. Only the sources named below, only through their official public APIs or documented bulk files, rate-limited, with a descriptive User-Agent, never from the storefront or from POS requests, run only by an Admin command or button.
- Only accept an image whose licence is on an Admin-managed allowlist. Default allowlist: public domain (PD), CC0. Optional, default OFF: CC BY and CC BY-SA (they require attribution, so the attribution text must be stored and shown on the product page). Never accept NC, ND, "all rights reserved", "fair use" or unknown licences.
- A free photo of a pack can still show a trademark or a different brand. The match between an image and a catalogue medicine must be confirmed by an Admin or Pharmacist before the image is shown on the storefront. An unconfirmed image is never public. A wrong or doubtful match is rejected, not guessed.
- Do not change stock, money, controlled-drug, prescription or delivery rules.

## PART 1: Image store with provenance
1. Add a `medicine_images` record per image: medicine or generic link, file paths (original kept private, optimised AVIF/WebP public via the existing pipeline), width, height, `source` (own_photo, manufacturer_permission, wikimedia_commons, dailymed, zip_import), `source_url`, `author`, `licence` (name and URL), `attribution_text`, `retrieved_at`, `status` (pending, approved, rejected), `approved_by`, `approved_at`, `perceptual_hash` (to detect duplicates).
2. Storefront shows only approved images, with the attribution line where the licence needs it, and falls back to the dosage-form placeholder. Admin can replace or remove any image; removal and approval are audit-logged.
3. Admin screen: queue of pending images with the suggested medicine, side by side with the catalogue entry, licence and source link; approve, reject, re-match, bulk approve for high-confidence matches only (Admin or Pharmacist roles).

## PART 2: Open-licence bulk fetch (one command and one admin button)
1. `images:fetch-open` (dry run by default, `--apply` to store): for each generic and brand, query the official Wikimedia Commons API and the US NLM DailyMed image data (public domain, pill images) by generic name, brand name and strength; read the licence and author from the API metadata; keep only allowlisted licences; download only the image the API returns; rate-limit and resume safely; skip duplicates by perceptual hash.
2. Matching confidence: exact generic and form and strength match = high, generic only = medium, anything else = discard. Everything lands as `pending`; nothing is auto-approved. DailyMed shows US products, so mark them "illustrative, US product" and do not assign them to a Bangladeshi brand automatically; offer them as generic-level illustrations only.
3. Write a report CSV (fetched, kept, rejected with reason, per licence counts) and show it in the admin. Tests use saved API fixtures and make no network call. Record the terms, attribution rules and allowlist in docs/licences.md.

## PART 3: One-click ZIP import for images I am allowed to use
1. Admin button "Import images (ZIP)": upload a ZIP or a folder of images plus an optional CSV; required fields: source name, written-permission note (stored in the audit log), licence note.
2. Auto-match each file by barcode first, then by filename pattern `brand_strength_form`, then by exact brand name; show a preview report (matched, ambiguous, unmatched, duplicates, too small, wrong type) before anything is stored; unmatched files go to a manual-pairing screen.
3. Validate every file (type by content, size limit, malware-safe handling, strip metadata), resize and compress to web sizes with the existing script, keep originals private. Imported images start `pending` unless the Admin ticks "approve all matched" after seeing the preview. Undo the whole batch with one click.

## PART 4: Original placeholders and own photos (no licence problem)
1. Create original, brand-consistent placeholder illustrations by dosage form (tablet, capsule, syrup, suspension, drops, injection, cream, ointment, gel, inhaler, sachet, other) as optimised SVG or WebP made in this project, used wherever there is no approved image. Make them editable from the brand library.
2. Keep the receiving "Add photo" step and the photos-missing report; add a "photo coverage" figure (approved photos as a percentage of stocked medicines and of the catalogue) to the admin dashboard and the preflight as WARN.

## PART 5: Tests, docs, report
1. Tests: licence allowlist (accept PD and CC0, reject NC, ND, unknown), attribution stored and shown, nothing unapproved is public, controlled medicines unaffected, duplicate detection, ZIP matching and undo, roles, audit entries, no network in tests.
2. e2e: approve and reject in the queue, product page with attribution, ZIP import preview and undo, placeholder fallback.
3. Update docs/api.md, decisions.md, licences.md, go-live-checklist.md, remaining-work.md, AGENTS.md; regenerate docs/bangla-review.csv (English only).
4. Final reply to me: what was built, commit ids, test results, how many images were fetched, kept, rejected and pending, the expected coverage (be honest about how low it will be for Bangladeshi brands), free disk, and what I must do (review the pending queue, request manufacturer image sets, take photos at receiving).
