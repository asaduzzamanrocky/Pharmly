# Task: shop basics for the storefront (identity, content pages, images, tracking, SEO)

This is the first of two storefront tasks. The second is `docs/prompts/storefront-editable.md` (the editable home page, menus and theme). Do this file first, and make sure everything here is stored so that the editor can use it. Where the editor file would build the same thing, build it once and tell me.

Work in steps. Stop after each step, report, and wait for my "continue". Never call real paid services. Follow AGENTS.md. First inspect what already exists and list what is missing, then build only the gaps.

## STEP 0: Housekeeping

- Add `design-reference/` to `.gitignore`. Run `git ls-files design-reference` and make sure it lists nothing. If any file there is tracked, untrack it with `git rm --cached` and tell me. Never commit or ship the files in that folder.
- Confirm the six unused Noto font files are gone from `admin/public/fonts` and `api/resources/fonts`. If they are still there, tell me, and do not delete them yourself if a safety check blocks it.
- Confirm `git status` is clean and report the branch name.

## STEP 1: Shop identity (Admin-only, audited)

- Settings for: shop name (English and Bangla), logo, favicon, phone, WhatsApp number, email, address with a map link, opening hours (per day, with a "24 hours" option), DGDA licence number, BIN, social links.
- Show them in the storefront header and footer, on the invoice and on receipts. Validate phone and WhatsApp formats for Bangladesh, and make "Call" and "WhatsApp" buttons from them.
- Show a dashboard warning until the shop name, phone, address, DGDA licence and opening hours are filled in.

## STEP 2: Content pages

- A simple content-pages feature, editable by Admin and Manager, with English and Bangla fields and safe rich text (paragraph, heading, bold, italic, list, link), sanitised on save and on output.
- Pages: About, Contact, Delivery information, Returns and refunds, Privacy policy, Terms, Prescription medicine policy, FAQ.
- Seed clearly marked TEMPLATE texts that say "This text must be reviewed by the shop and a lawyer before going live". Show a dashboard warning and a `pharmaflow:preflight` failure until each page has been edited and marked as reviewed by an Admin. The Privacy policy template must describe what the system really stores (name, phone, address, orders, requests, prescriptions) and the retention periods from the privacy settings.
- The footer links to these pages. Each page has its own title and description for search engines.

## STEP 3: Medicine images

- A clean placeholder image by dosage form (tablet, capsule, syrup, injection, cream, drops, inhaler, other), drawn as simple SVG, instead of broken or empty images.
- Admin upload of a real photo per medicine: type and size limits, content check (not only the file name), resized to several widths, stored on a safe disk with generated file names, alt text in English and Bangla. Include a bulk "attach images by file name or barcode" upload with a preview.
- Medicine pages and lists use the photo if present and the placeholder otherwise, with lazy loading and fixed dimensions so the layout does not shift.

## STEP 4: Shop essentials

- A "Call" and "WhatsApp" button on every medicine page and in checkout.
- Order tracking: a page where the customer enters the order number and phone and sees the order status, the delivery details and the invoice link. Rate-limit it and never reveal anything if the pair does not match.
- Order status page after checkout, clear empty-cart and error states, and a clear message when delivery is not available for the chosen area.

## STEP 5: SEO and sharing

- Page titles and descriptions built from the shop name and page content, an Open Graph share image, `sitemap.xml` and `robots.txt` that list public pages only (never carts, accounts, orders, prescriptions, or medicines that are controlled or held by the catalogue review gate).
- Product structured data (name, price, availability) only for medicines that can be bought online.
- Canonical URLs and correct language alternates for English and Bangla.

## STEP 6: Per-client domain and settings

- The storefront reads its API address and the shop settings from environment variables and the settings API, so each client's install can use its own domain. Document the steps in `docs/deploy.md`.

## STEP 7: Tests, docs and checks

- Backend tests: identity and pages are Admin or Manager only as specified, audited, sanitised, validation, the image upload checks, tracking rate limit and no leak on a wrong pair, sitemap excludes private and controlled items.
- Admin e2e: edit the shop name and a page in English and Bangla and see the change on the storefront; upload a medicine image. Storefront e2e: placeholder image, call/WhatsApp buttons, order tracking.
- Update `docs/api.md`, `docs/decisions.md`, `docs/go-live-checklist.md` and `AGENTS.md`.
- Run lint, types, builds, backend tests and both e2e suites. Commit each step separately and report what needs my decision.

After this file is finished and committed, stop and wait for me to start `docs/prompts/storefront-editable.md`.
