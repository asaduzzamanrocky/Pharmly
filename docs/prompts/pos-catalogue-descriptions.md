# Task: catalogue-driven product adding, suggested prices, medicine descriptions and photo capture

Read AGENTS.md first. First inspect what already exists (POS search, Goods Received, Receive Stock on Batches, the medicine and generic models, the storefront medicine page, the bulk photo tool) and list what is missing. Build only the gaps.

Work through all parts in order without waiting for my "continue". Commit each part on its own after lint, types, builds, backend tests and the e2e suites it touches pass. Run both full e2e suites and `git push` (plain, never force) at the end. STOP and report only if a check still fails after two honest attempts, free disk falls below 2 GB, a step needs a real paid service or my credentials, or a decision touches money, legal meaning or deletion of real data that you cannot settle with a safe default (record the default in docs/decisions.md and continue).

Rules: never call real paid services. Never scrape Google, Google Images, Medex or any other site that does not give permission. Never copy text or pictures from a site that is not public domain or openly licensed. Presentation and data additions must not change stock, money, controlled-drug, prescription or delivery rules.

## PART 1: POS shows what can be sold; adding stock starts from the catalogue

1. POS search and the default POS list show only medicines with sellable stock. A catalogue medicine that matches a search but has no stock is shown once as a greyed "Out of stock" row that cannot be added to the cart, with the existing alternatives (levels 1 and 2). The POS never lists the whole catalogue by default, and an empty search shows recent and frequently sold stocked items.
2. Goods Received, Receive Stock (Batches) and positive stock adjustment all start with a search-as-you-type over the whole catalogue (brand, generic, strength, manufacturer, barcode; typo tolerant; fast on 22,000+ rows). Clicking a result adds the line with everything filled in from the catalogue: brand, form, strength, manufacturer, pack sizes, pack confirmation question if marked, and the suggested price below.
3. If the medicine is not in the catalogue, show "Can't find it? Add a new medicine" with a quick form (brand, generic picked from the generics list or created, strength, form, manufacturer, units per strip, strips per box, MRP). Check for duplicates against the catalogue first and show close matches before saving. Audit-log new medicines.
4. Controlled medicines keep the existing controlled flow (register entry, pharmacist confirmation).

## PART 2: Suggested price

1. The catalogue price is the suggested MRP. On every stock line show: pack size, "Suggested price: ৳X (from catalogue)" per tablet, per strip and per box, a "Use suggested price" button that is the default, and an editable price field. Round to whole taka by a setting.
2. Purchase price is entered by the receiver and prefilled with the last purchase price for that medicine and supplier when one exists. Show margin (amount and percent) live. Warn when the selling price is below purchase price.
3. A selling price above the catalogue MRP needs a Manager or Admin override with a reason (audit-logged), because the printed MRP is the maximum retail price. Make this an Admin-controlled setting with the safe default ON.
4. The batch stores its own MRP and selling price. Changing a price later is audit-logged with old and new values and never rewrites past sales.
5. Tests: suggested price prefilled per unit, strip and box and equal to the catalogue price conversion; override rules; margin; audit entries; roles.

## PART 3: Medicine descriptions in the Medex style (generic monographs)

Data model:
- A `generic_monographs` record per generic (shared by every brand of that generic) with bilingual-ready sections: overview/description, indications, dosage and administration, contraindications, warnings and precautions, side effects, drug interactions, pregnancy and lactation, overdose, storage, plus `source`, `source_url`, `retrieved_at`, `licence_note`, `status` (draft, reviewed), `reviewed_by`, `reviewed_at`.
- Brand-level fields on the medicine: short description, pack details text, storage note (optional overrides).
- Combination generics ("A + B + C"): link the brand to each component generic's monograph, and let an Admin or Pharmacist write a combined text.

Filling it (no scraping):
- A command `monograph:import-openfda` that an Admin or Pharmacist runs (and an Admin screen button) to draft monographs from the free, public-domain US FDA drug-label data (openFDA `drug/label`), matching by generic name. It is dry-run first, rate-limited, never called from the storefront or from POS requests, stores the source and date, and sets every draft to `status = draft`. Verify the openFDA terms before use and record the attribution and disclaimer text in `docs/licences.md`. Tests use saved fixtures and make no network call.
- US labels may differ from Bangladesh practice (doses, forms, brands). Say so in the draft notice. Do not translate or paraphrase medical content with AI in this task.
- An Admin or Pharmacist can edit every section by hand, in English and Bangla, and mark it Reviewed. Any later edit sets it back to draft.

Showing it:
- A review queue in the admin (generic, source, status, who, when), filters, bulk "mark as reviewed" only for Admin and Pharmacist, and a list of the most-viewed or best-selling generics without a reviewed monograph so work goes where it matters.
- **The storefront shows description sections only when the monograph is reviewed.** Unreviewed medicines show only facts from the catalogue (brand, generic, strength, form, manufacturer, pack, price) plus "Ask the pharmacist" with the Call and WhatsApp buttons.
- Medicine page layout like a drug reference, as tabs or sections: Overview, Indications, Dosage and administration, Contraindications, Warnings, Side effects, Interactions, Pregnancy and lactation, Storage, Pack and price, Manufacturer, and "Other brands of the same generic" with their strengths, packs and prices (from the catalogue). Add a clear note: "General information, not a substitute for advice from a doctor or pharmacist."
- The POS item panel shows the same reviewed text for the pharmacist.
- Controlled medicines still never appear on the storefront. The catalogue review gate stays exactly as it is (imported medicines are hidden online until the official controlled list is loaded); do not bypass it. Show an Admin banner explaining that this is why medicines are not yet visible.
- Medicine detail pages keep their SEO and structured data, now with the reviewed description.
- Tests: import dry run and fixtures, statuses, edit resets review, storefront hides unreviewed sections, shows reviewed ones, combination generics, roles, audit entries, gate unchanged.

## PART 4: Photos without scraping

1. Photo at receiving: when a medicine without a photo is received, show an optional "Add photo" step that works with a phone camera (a file input with the camera capture attribute) as well as a normal upload. Use the existing upload checks and resizing. It must never block receiving.
2. "Photos missing" report for stocked medicines first, then by sales, with the existing bulk attach tool one click away.
3. A documented, optional manufacturer-images import: a CSV or folder of images that a manufacturer or distributor has given the shop permission to use, with a required "source and permission" note per batch of images stored in the audit log. No downloading from the web in code.
4. Placeholders by dosage form stay for everything else. Add a statement in `docs/decisions.md` that photos must be taken by the shop or supplied with permission, and why.

## PART 5: Docs, checks and the Bangla file

- Update docs/api.md, docs/decisions.md, docs/go-live-checklist.md (the owner reviews the most important monographs before launch; preflight WARN, not FAIL, with the percentage of stocked medicines that have reviewed descriptions), docs/licences.md and AGENTS.md.
- Regenerate docs/bangla-review.csv with the new strings (English only).
- Add e2e specs: search the catalogue and add a line with the suggested price, the "Add a new medicine" quick form, the monograph review flow, an unreviewed medicine on the storefront, a reviewed one with tabs, and the photo step at receiving.
- Final report: what was built, commit ids, test results, Lighthouse for the medicine page, and what I must do (who reviews monographs, who supplies permitted photos).
