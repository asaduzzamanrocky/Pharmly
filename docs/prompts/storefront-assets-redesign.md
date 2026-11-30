# Task: use my Fonts and Media, then redesign the customer storefront and add what an online pharmacy needs

Read AGENTS.md first. This file is separate from docs/prompts/pos-catalogue-descriptions.md. Do the work of that file first (or finish it if you are already in it), then do this file without waiting for my "continue". In this file, "Part 0" and "Part 6" keep their numbers from the earlier plan. Do Part 0 (assets) first, then Part 6.

Commit each part on its own after lint, types, builds, backend tests and the e2e suites it touches pass. Run both full e2e suites and `git push` (plain, never force) at the end. STOP and report only if a check still fails after two honest attempts, free disk falls below 2 GB, a step needs a real paid service or my credentials, or a decision touches money, legal meaning or deletion of real data that you cannot settle with a safe default (record the default in docs/decisions.md and continue).

Rules: never call real paid services. Never scrape or copy text or pictures from sites that do not give permission. Presentation and data additions must not change stock, money, controlled-drug, prescription or delivery rules.

## PART 0: My brand assets (do this first)

I added two folders on my PC: `C:\Users\Rocky\Desktop\PMS\Fonts` and `C:\Users\Rocky\Desktop\PMS\Media`. Treat them as the source assets for the storefront redesign in PART 6.

Fonts (`Fonts/`): the Hidophin family (Thin to Black with italics) bought from Twinletter, as OTF, TTF and a `Web-TT/` folder with WOFF and WOFF2 and per-weight CSS.
1. Copy only the WOFF2 (and WOFF as fallback) files for the weights actually used into `storefront/public/fonts/hidophin/` and self-host them with `@font-face`, `font-display: swap`, and preload only the one or two weights used above the fold. Do not use the .eot reference from the supplied CSS (the files do not exist). Do not ship OTF/TTF to the browser.
2. Check the glyph coverage. If Hidophin has no Bangla glyphs (very likely), use it for Latin headings and brand text only and keep Hind Siliguri (already in the project) for all Bangla text, with a matching fallback stack so mixed text never shows boxes. Choose a readable body font for long text and small sizes; do not set body text or prices in a display weight.
3. The supplied Readme only says the font was purchased. Add to `docs/licences.md` that the owner must confirm the licence covers web embedding, and for use across several client shops. Keep the original font files in the git-ignored `design-reference/fonts/` and never commit the full set; commit only the web files that are used, and flag in the final report that the repository must stay private.

Media (`Media/`): eight large `.webp` stock photos (pills and capsules, blister packs, pharmacy interior, pharmacy shelves, vaccines, infant medicine) and one `.json` Lottie animation (pharmacy bag illustration). They are 1 to 14 MB each, far too large for web.
1. Keep the originals untouched in git-ignored `design-reference/media/`. Never commit them.
2. Generate optimised copies into `storefront/public/images/brand/`: AVIF and WebP at 640, 1280 and 1920 px wide (under about 200 KB for the 1280 size), with meaningful alt text, correct width/height to avoid layout shift, and a tiny blur placeholder. Use a repeatable script `tools/media/optimise.mjs` so I can add more images later. Only the first screen image is eager; everything else lazy.
3. Use the Lottie `.json` only through a lazy-loaded player (no big library on the first load), pause it for reduced motion and when off-screen, and keep it under the performance budget. Show a static image if it fails.
4. Use the pictures only as decorative or section imagery (hero, category banners, delivery, about, pickup). Never use them as the photo of a specific medicine or imply a brand.
5. These are Envato-style stock assets. Record in `docs/licences.md` the item names from the filenames and that the owner must confirm the licence type covers a commercial shop and each client deployment, and that the files cannot be redistributed on their own. Make the hero, banners and Lottie replaceable from the admin storefront editor (image picker), not hard-coded.

## PART 6: Redesign the customer storefront and add what an online pharmacy needs

Do this after Part 0, without stopping. The storefront must look like a finished, trustworthy online pharmacy using my fonts (PART 0) and photos, built on the existing Schön-style restyle and GSAP setup. Everything stays editable from the admin storefront editor (draft, preview, publish, restore); no section, text or image may be hard-coded.

First inspect the current storefront, list what exists and what is missing, record it in `docs/progress.md`, then build the gaps.

Design:
1. Home: hero with a real brand photo from my Media set, a prominent medicine search with live suggestions, category tiles (by dosage form and common needs), "Upload a prescription" and "Request a medicine" call-outs, delivery coverage and hours, trust strip (licensed pharmacy details from shop settings, pharmacist on call, secure ordering), featured and recently available products, and the Lottie animation only where it adds meaning (for example the empty cart or order success).
2. Typography and colour: Hidophin for headings and brand, readable body font, Hind Siliguri for Bangla; keep the existing contrast validation (WCAG AA) and the colour tokens editable.
3. GSAP: purposeful, subtle motion only (section reveals, product card hover, cart drawer, page transitions), lazy loaded, `prefers-reduced-motion` honoured, no layout shift.
4. Fully responsive from 360 px, large touch targets, sticky mobile bottom bar (search, categories, cart, WhatsApp/call).
5. Header and footer from the editable menus, with shop name, address, licence number, hours, phone, social links, payment methods, delivery policy, returns and privacy links.

Ecommerce features (build only what is missing; none may change stock, money, controlled-drug, prescription or delivery rules):
1. Catalogue browse with filters (category, dosage form, manufacturer, generic, price range, in stock only), sorting, pagination or infinite scroll, and fast search with typo tolerance. Build the medicine-list sort parameter on the API that we agreed earlier.
2. Product page from Part 3 with image gallery, pack and price selector (per tablet, strip, box where allowed), stock status, delivery estimate, "Other brands of the same generic", related items, and structured data.
3. Cart drawer and cart page: quantity limits from stock, prescription-needed items flagged, controlled medicines never purchasable online, totals with delivery charge as its own line (existing delivery zone rules), saved cart for signed-in customers.
4. Checkout: delivery or pickup, address with division/district/area from the existing locations, zone-based delivery charge, payment methods already built (Cash on delivery and the configured gateways in sandbox only), order notes, clear review step, terms and privacy consent.
5. Order confirmation page and order tracking by order number plus phone OTP, with status timeline.
6. Customer account: phone OTP sign-in (fake SMS driver until a provider is chosen), saved addresses, order history, reorder, prescription uploads (existing rules), medicine requests list.
7. Reorder reminders and refills only where the existing refill rules allow, with opt-in notices.
8. Content and trust pages from the editable pages: About, Contact, Delivery information, Returns and refunds, Privacy, Terms, FAQ, Pharmacist advice. Keep the legal pages labelled as templates for lawyer review.
9. Search engine basics: per-page titles and descriptions, sitemap, robots, canonical URLs, Open Graph images, structured data for the pharmacy (LocalBusiness/Pharmacy) and products.
10. Analytics only with the existing consent setting; no tracking before consent.
11. Empty, loading and error states for every screen, and a 404 page with search.

Do not add: reviews or ratings with invented data, fake stock counters, fake "sold" numbers, countdown timers, discounts the admin did not create, health claims, or any text copied from other sites.

Checks: lint, types, builds, backend tests; storefront e2e extended for search, filters, product page, cart, checkout (pickup and delivery), tracking, account, reduced motion, and Bangla toggle; Lighthouse mobile on home, listing, product and checkout (performance 90+, accessibility 100, SEO 100 where possible; report any miss with the cause); check the page weight of the first load stays under 300 KB of JS and the hero image under 200 KB. Update docs (progress, remaining-work, decisions, licences, go-live-checklist), regenerate the Bangla review file, commit by feature, push, and report.
