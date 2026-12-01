# Licences: the PDF library question (mPDF is GPL-2.0)

This is an engineering assessment, **not legal advice**. The last section lists what needs a lawyer's answer.

## What is used now

| Where | Library | Licence | What for |
|---|---|---|---|
| `api` (server) | **mPDF 8.3** | **GPL-2.0-only** | the online-order PDF invoice, because it shapes Bangla conjuncts correctly |
| `api` (server) | dompdf 3.1 (+ php-font-lib, php-svg-lib) | LGPL-2.1 / LGPL-2.1-or-later / LGPL-3.0-or-later | report PDFs (English only) |
| `api` | `nette/schema`, `nette/utils` | BSD-3-Clause **or** GPL-2.0 **or** GPL-3.0 (your choice) | pulled in by Laravel; use the BSD-3 option |
| `api` | the other 80+ production packages (Laravel, Symfony, openspout, ...) | MIT, BSD-3-Clause, Apache-2.0 | |
| fonts | Hind Siliguri | SIL Open Font License 1.1 | Bangla in receipts and PDFs (shipped with its licence text) |
| `admin`, `storefront` | Next.js, React, ... | MIT / ISC | |

(`composer licenses --no-dev` lists them; the front-end licences should be listed the same way before shipping a product: this was not done for the 600+ npm packages.)

## Why mPDF's licence matters

The GPL says: if you **distribute** a program that contains or links GPL code, the whole combined program must be offered under the GPL, with source code, to everyone who receives it. Using GPL software on **your own server** is not distribution: your customers use the website, they do not receive the code, so the GPL's obligations are not triggered (the GPL, unlike the AGPL, has no "network use" clause). That is the situation today: the code runs only on the shop's own VPS, so **today there is no problem.**

It becomes a problem if the PHP code is **given to other people**:

- a **desktop app** (for example PHP bundled inside an installer, NativePHP or Electron) that is installed on a shop owner's PC: the installer would contain mPDF, so you would be distributing it;
- **selling or handing the system to another pharmacy** as an installable package, or putting the repository where clients can download it;
- handing a client a copy of the server image.

In those cases you must either release the combined work under GPL-2.0 (source code included, no closed licence for the PharmaFlow code in that package), or not ship mPDF. Dual-licensing mPDF commercially is not offered by its authors as far as we know (check; this is a question for them or a lawyer).

dompdf (LGPL) is much easier: LGPL allows closed code to use the library if the user can replace the library (keep it as a normal separate package, ship the licence text and the notice, and offer its source). But **dompdf cannot shape Bangla** (conjuncts such as প্র, ক্ষ come out wrong), so it is acceptable only for English documents.

## Recommendation if a desktop app (or any shipped package) is planned

**Do not put a GPL PDF library inside what you ship.** In order of preference:

1. **Make the invoice and the receipt with the browser's own print engine, which shapes Bangla correctly and ships no library from us.** The receipt already works this way (an HTML page with the embedded Hind Siliguri font, printed with the system dialog). Do the same for the invoice: render it as an HTML page (the API already builds the HTML in `OrderInvoice::html()`), show it in the app's window, and use the browser's "Print / Save as PDF". In an Electron or similar app this is `webContents.printToPDF`, which uses the Chromium that is already part of the app (Chromium is under a permissive BSD licence mix; its notices must be shipped). No PHP PDF library is needed on the customer's machine. The customer-facing **storefront invoice** stays server-side (we host it: no distribution), so mPDF can stay on the VPS.
2. **Keep mPDF only on the server you operate.** The desktop app calls your server (or its own local copy of the API that has **no** mPDF: invoices in the desktop edition use option 1). Keep PDFs out of the `composer.json` that is bundled into the desktop build: use a separate `composer.json` / `--no-dev` profile with a `suggest` entry, or a feature flag so the bundle does not include `mpdf/mpdf`.
3. **A permissively licensed Bangla-capable engine**: headless Chromium / Playwright (`page.pdf()`) on the server, or a commercial library (for example a paid PDF SDK whose licence allows redistribution). These cost memory (Chromium) or money; option 1 is cheaper.
4. Make the desktop edition itself GPL-2.0 (open source) if that fits the business. That is a business decision, not a technical one.

Also: **do not ship the development test catalogue** (unknown licence, see `docs/go-live-checklist.md` part C), and ship the licence texts: `api/resources/fonts/OFL-Hind.txt` with the font, plus the notices of Laravel and the other packages (`composer licenses`, `npm` license lists).

## What needs a lawyer's answer

1. Is a PHP bundle (our code + vendor folder with mPDF) inside a desktop installer a "distribution" of mPDF, and does our code then count as part of the combined work under GPL-2.0 (or only an aggregate)? The answer depends on how it is packaged and on the jurisdiction (Bangladesh, and wherever the clients are).
2. Does a **server image / managed installation** that we deploy for a client on **the client's** server count as distribution to the client? (If we host it ourselves on our server, almost certainly not.)
3. Is mPDF's GPL-2.0-only compatible with the other licences in the same distribution (Apache-2.0 packages are not compatible with GPL-2.0-only; MIT and BSD are)? This matters for any bundle that would include mPDF *and* Apache-2.0 code such as `phpoption/phpoption`.
4. If the answer is "ship mPDF anyway", what exactly must be offered (the corresponding source of our whole application?) and for how long?
5. Whether an **authors' commercial licence** for mPDF exists and what it costs.
6. The **licence of the medicine catalogue** the shop will actually use (the verified list, and the official DGDA controlled list): who owns it, may we store and show it, may we resell access to it in a product?
7. Whether the **SIL OFL** font may be embedded in PDFs and receipts we give to customers (normally yes: OFL allows embedding; keep the licence file).
8. Brand and trademark: names such as "bKash", "Nagad", "Pathao" shown in the product.
9. The shop's own legal duties for **storing prescription images and customer phone numbers** (privacy law, DGDA record keeping, retention periods): the retention settings in the system are technical, the right numbers are legal.

## Storefront restyle: fonts, GSAP and the design reference

| Item | Licence | Shipped? | Note |
|---|---|---|---|
| **GSAP** (`gsap`, `@gsap/react`, ScrollTrigger) | GreenSock Standard "no charge" licence, https://gsap.com/standard-license | Yes (in the storefront bundle) | Free for commercial use, including the plugins used here. It is NOT free to use GSAP inside a product that competes with Webflow-style visual animation builders; a pharmacy shop is not that. Re-read the licence when the use changes. |
| **Montserrat** (`@fontsource-variable/montserrat`) | SIL Open Font License 1.1 | Yes, self-hosted through `next/font` | No call to Google at run time. |
| **Hind Siliguri** (`@fontsource/hind-siliguri`, Bengali subset) | SIL Open Font License 1.1 | Yes, self-hosted | Same font family the invoices already use. |
| **"Schön" HTML template** (Envato) | Envato licence | **No.** Design reference only | Unzipped into `design-reference/` (git-ignored). No CSS, JS, font, icon or image of it is copied; the look was rebuilt in React + Tailwind. |

## openFDA drug label data (generic descriptions)

| Item | Licence | Shipped? | Note |
|---|---|---|---|
| **openFDA drug label data** (https://open.fda.gov, endpoint `drug/label`) | Public domain, CC0 1.0 Universal dedication ("Data Rights and Usage" at https://open.fda.gov/terms/, read 2026-11-22). Third-party-copyright items are excluded and marked on openFDA; label text for a generic is normally FDA-approved labeling. | Drafts are stored in our database, never shipped as files | Attribution is optional but requested; we give it with every draft: "Data provided by the U.S. Food and Drug Administration (https://open.fda.gov)." Disclaimers we keep with every draft and show next to the text: "The drug labeling has been reformatted but its content has neither been altered nor verified by FDA", labels "may not be the labeling on currently distributed products", and "Do not rely on openFDA to make decisions regarding medical care." US labels can differ from Bangladesh practice (doses, forms, brands): every draft carries that notice and is NOT shown to customers until a pharmacist reviews it. Called only by `monograph:import-openfda` / the admin button, never by the storefront or the POS. The rate limits and the field list were not on the pages read: confirm them (https://open.fda.gov/apis/) before large runs; the importer is deliberately slow (one request per 1.1 s, at most 30 generics per run). |
| **Medicine photos** | taken by the shop, supplied with written permission, or openly licensed (below) | Only approved ones are shown | Nothing is scraped. The only code that downloads a picture is the open-licence fetch below. Keep the written permission of a manufacturer or distributor with the shop's records (see docs/decisions.md Part 4). A lawyer should confirm the terms for any source. |

## Open-licence medicine pictures: allowlist, attribution, source terms (read 2026-12-01)

**Allowlist (code: `LicencePolicy`).** Always: public domain and CC0. Only when an Admin switches them on (default off): CC BY and CC BY-SA (any version 1.0 to 4.0, ports included). Never: anything with NC or ND, "all rights reserved", "fair use", GFDL-only or a licence without a readable code (for example Commons' bare "Attribution"): unknown means refused. A licence switched off later cannot be approved any more.

**Attribution (CC BY / CC BY-SA).** The author, the licence name, the source and "(resized)" are stored with the picture and shown under it on the product page, with links to the source page and the licence text. A picture without an author is refused. Resizing and re-encoding is the only change made. CC BY-SA asks that adapted versions be shared under the same licence: our resized copies are offered under the same licence by that credit; a lawyer should confirm this is enough.

**Trademarks and brands.** A free licence of a photo says nothing about the trademarks on a pack, and a free photo may show another brand or strength. That is why nothing is public before an Admin or Pharmacist confirms the match.

| Source | What we found | How we use it |
|---|---|---|
| **Wikimedia Commons** (official Action API, `commons.wikimedia.org/w/api.php`; files from `upload.wikimedia.org` and `thumb.wikimedia.org`) | Each file has its own licence in `extmetadata` (`License`, `LicenseShortName`, `LicenseUrl`, `Artist`, `AttributionRequired`, `Restrictions`; names confirmed with a live request). API etiquette and the User-Agent policy: identify the client with contact details, stay serial (unauthenticated: 1 at a time, under 5 a second), use `maxlag`, obey `Retry-After`; robot policy: at most 2 downloads at once, 25 Mbps, originals or standard thumbnail widths only (https://www.mediawiki.org/wiki/API:Etiquette, https://foundation.wikimedia.org/wiki/Policy:User-Agent_policy, https://wikitech.wikimedia.org/wiki/Robot_policy) | One request at a time, at least 1.1 s apart (5 s after a slow answer), `maxlag=5`, 429 / 503 retried after `Retry-After`, 1280 px thumbnails (a standard width), User-Agent `open-licence-image-fetch/1.0 (bot; <the contact the Admin entered>)`. Nothing is sent until a contact is entered. |
| **US NLM DailyMed** (web services v2, `spls.json`, `spls/{setid}/media.json`) | **No statement that label or pill pictures are public domain was found.** Labels are submitted by drug companies; NLM's web policies say works of the US government are not protected, but content contributed by companies "may be protected by U.S. and international copyright laws" and users must determine restrictions themselves (https://www.nlm.nih.gov/web_policies.html; https://dailymed.nlm.nih.gov/dailymed/about-dailymed.cfm). No rate limits were stated. The Pillbox site did not resolve. | The licence therefore counts as **unknown and is refused**: DailyMed is not even asked unless an Admin switches it on with a note saying who cleared it (a lawyer). Even then: pending, generic illustrations only, never a brand's photo, labelled "Illustrative picture of a US product". |


## Image worker (tools/image-worker, runs on the owner's server, not shipped with the app)

| Package | Licence | Note |
|---|---|---|
| sharp 0.35.5 | Apache-2.0 | its prebuilt libvips (`@img/sharp-libvips-*`) is LGPL-3.0-or-later, loaded dynamically; fine for use on a server |
| read-excel-file 9.3.20, write-excel-file 4.1.1, fflate 0.8.3 | MIT | |
| indirect: detect-libc, @img/colour, @emnapi/runtime, semver, tslib, saxen, unzipper-esm, worker-f, node-int64, graceful-fs | Apache-2.0 / MIT / ISC / 0BSD / BlueOak-1.0.0 | |

The tool downloads only the addresses in the owner's sheet, from hosts the owner listed. **The owner is responsible for every permission or licence note**: the tool cannot check that a permission is real; keep the e-mails and letters.

## Webhook and SMS documentation used (2026-12-01)

Facts about message formats were read from public documentation; no code or text was copied: bKash "Instant Payment Notification" (developer.bka.sh), SSLCommerz IPN and validation API (developer.sslcommerz.com), AWS "verifying the signature of an Amazon SNS message" (docs.aws.amazon.com). Pathao, Steadfast, RedX and Nagad publish no webhook documentation. Trademark use of provider names stays a lawyer question (above). No new library was added for any of this.

## Storefront assets: Hidophin font, brand pictures, Lottie animation

| Item | Licence | Shipped? | Note |
|---|---|---|---|
| **Hidophin** (SemiBold and Bold only, converted to WOFF2 in `storefront/public/fonts/hidophin/`) | Supplied by the owner in `Fonts/` (git-ignored, originals never committed). The licence text was not in the folder. | Yes, two weights, self-hosted | **Owner must confirm** that the licence allows web embedding (webfont) and use for more than one client or site. The repository must stay private until confirmed. Used for Latin headings and the brand name only; Bangla text uses Hind Siliguri. |
| **Photos in `Media/`** (optimised by `tools/media/optimise.mjs` into AVIF and WebP at 640 / 1280 / 1920 px in `storefront/public/images/brand/`) | Owner-supplied stock files (Envato-style, item names kept in the file names). | Yes, as optimised decorative images | Stock licences normally forbid redistributing the files on their own: they are only used inside the site as decorative section pictures, never as medicine photos. The owner keeps the licence receipt for each item. Originals stay in `Media/` (git-ignored). |
| **Lottie animation** (`pharmacy-bag-with-medicines.json`) | Owner-supplied, same stock licence note | Yes, loaded lazily by `lottie-web` (MIT) | Admin can switch it off (Theme > Animation). Static drawing is the fallback and is used with reduced motion. |


## Public Medicine directory: catalogue data and the interim screen

| Item | Licence | Shipped? | Note |
|---|---|---|---|
| **The medicine catalogue shown in the directory** (22,683 medicines, imported by `medicine:import`) | **Unknown.** The licence and the accuracy of the development test catalogue are unverified (see "Medicine catalogue" above). | Shown to the public only if an Admin turns the directory on | The directory is **OFF and noindex until the owner marks it verified**; catalogue prices are OFF by default. Do not turn on "Directory verified" before the licence of the catalogue data and its accuracy are confirmed, and replace the development catalogue with a verified list before go-live. No text or picture from another site is copied. |
| **Interim screen** (`api/resources/interim-screen.json`) | Substance names only (facts). Source: publicly known names from the UN INCB narcotic (Yellow) and psychotropic (Green) lists. | Yes, as data | Typed in by the developer, NOT checked line by line against the current INCB publication, NOT the Bangladesh list; it must be replaced by the official list. Facts are not copyrightable but the INCB name and any list text are not reproduced beyond the names. |
| **Reviewed descriptions in the directory** | Same as the shop: only pharmacist-reviewed monograph text; openFDA drafts are public domain with the notices kept. | Reviewed text only | Unchanged. |


## Client demo: Caddy, cloudflared and the Cloudflare Tunnel free plan

| Item | Licence / terms | Shipped? | Note |
|---|---|---|---|
| **Caddy** 2.11.9 (https://caddyserver.com) | Apache License 2.0 (from the project; not re-read in this session) | **No.** Downloaded by `setup-demo.ps1` into the git-ignored `deploy/demo/bin/` | Free for any use including commercial. SHA-512 of the release zip is pinned in `deploy/demo/lib.ps1`. |
| **cloudflared** 2026.11.1 (https://github.com/cloudflare/cloudflared) | Apache License 2.0 (from the project; not re-read in this session) | **No.** Same: downloaded, SHA-256 pinned | Outbound connection only: no router port is opened. |
| **Cloudflare Tunnel, free plan, "quick tunnel" (trycloudflare.com)** | Cloudflare's own terms (https://www.cloudflare.com/terms/ and the Tunnel documentation). **Not read in this session: the owner must read the current terms before relying on it.** As understood: a quick tunnel is for testing and development, needs no account, gives a random address on every start and has **no uptime guarantee** and usage limits; a named tunnel and Cloudflare Access (free plan) need a domain on Cloudflare | No (a service) | The demo uses only fake data, so nothing personal passes through it, and the gate password keeps strangers out. Do not use a quick tunnel for the real shop. |
| **XAMPP, PHP and MariaDB** | as before (docs/licences.md) | No | The demo only uses the XAMPP the owner already has. |
| **Demo data** | invented by `demo:seed` (made-up brand words, real generic names, fake people and numbers) | In the repository as code, not as a data file | The demo shows only this data. It never reads `data/import/medicine.csv` or any catalogue of unknown licence; `medicine:import` is blocked in demo mode. |
