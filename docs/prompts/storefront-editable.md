# Task: make the storefront editable from the admin (a "Storefront" editor)

Goal: a shop owner or manager can change the storefront's content and look from the admin without a developer. The storefront then renders everything from this data. A later restyle task will build the visual design on top of it, so keep the section types fixed and well named.

Work in steps. Stop after each step, report, and wait for my "continue". Never call real paid services. Follow AGENTS.md. First inspect what already exists (shop identity settings, content pages, settings API) and build only the gaps.

## Safety rules (apply to every step)

1. **No arbitrary code.** The editor offers fixed section types with simple fields. No raw HTML, script, iframe or style fields. Rich text is limited to a safe set (paragraph, heading, bold, italic, list, link) and is sanitised on the server on save and again on output. Links must be http(s), tel:, mailto: or internal paths, never `javascript:`.
2. **Permissions.** Admin and Manager can edit content (sections, banners, menus, pages). Only Admin can change shop identity, brand colours, domain and SEO defaults. Cashier, Pharmacist and Delivery cannot edit. Every change is audit-logged with who, what and old and new values (store a short summary for long text, not the full body).
3. **Draft, preview, publish.** Edits are saved as a draft. A "Preview" opens the storefront with the draft. "Publish" makes it live in one transaction, keeps the previous published version, and offers "Restore previous". Only the published version is public.
4. **Medicine safety.** Anything that shows medicines (featured rows, collections, banners linking to a medicine) can only include medicines that are active, not controlled (flag OR controlled list) and not held by the catalogue review gate. The server filters them at publish time and at render time, so a medicine that becomes controlled later disappears automatically. Prescription-only medicines may be featured only if online prescriptions are enabled.
5. **Images.** Upload limits (type, size, dimensions), resized to a few widths, stored safely with generated file names, alt text required in both languages, and a clear placeholder if the image is missing.
6. **Bilingual.** Every text field has English and Bangla values. If Bangla is empty, the storefront falls back to English and the editor shows a "Bangla missing" badge.
7. **Fast.** The storefront reads one cached "storefront config" response and revalidates it when something is published (use Next.js revalidation by tag or path), so changes appear within seconds without a rebuild.

## STEP 1: Data model and API

- Tables and models for: storefront versions (draft/published, created by, published at), sections (type, position, enabled, settings JSON validated per type), banners/slides, menu items (header, footer, with nested items), and announcement bars.
- Section types (fixed list): hero (headline, subtext, up to 5 slides, each with image, button text and link), announcement bar (text, link, start and end date), trust strip (up to 4 items with icon from a fixed list, title, text), category tiles (choose categories, order, image), medicine row (title and one source: manually picked medicines, newest in stock, most requested, or by category/brand; item limit), request banner ("Can't find your medicine?"), delivery information strip, text block, contact/hours block, FAQ list.
- Theme settings (Admin only): logo, favicon, brand colour, accent colour, button style (square/rounded), font size scale within safe limits. Validate contrast (WCAG AA) and refuse a brand colour that makes button text unreadable.
- Public read endpoint `GET /store/config` (published version only) with caching headers, plus an authenticated preview endpoint that returns the draft for staff only.
- Validation per section type, with clear error messages. Backend tests for validation, sanitising, permissions, draft vs published, restore, the medicine safety filter and the audit entries.

## STEP 2: Admin editor screens (Storefront menu)

- **Pages overview:** Home, Header and footer, Content pages (About, Contact, Delivery information, Returns, Privacy, Terms, Prescription policy, FAQ), Theme.
- **Home editor:** a list of sections that can be reordered (drag handle plus up/down buttons for keyboard use), enabled or disabled, added from the fixed types, duplicated and deleted, each with a simple form and a live mini-preview.
- **Menu editor:** header and footer links, nesting up to two levels, language-specific labels.
- **Theme screen** with contrast warning and a preview of buttons and text on the chosen colours.
- Medicine picker with search (by brand, generic), showing only medicines allowed by the safety rule.
- Draft, Preview, Publish, Restore previous, and a list of past versions with who published them.
- "Bangla missing" and "alt text missing" warnings listed before publishing, which Admin can override with a confirmation.
- Admin e2e: edit the hero text in English and Bangla, add a medicine row, reorder sections, preview, publish, and see the change on the storefront; and a Manager can edit content but not the theme or identity.

## STEP 3: Storefront reads the config

- The storefront home, header, footer, announcement bar, content pages and SEO (title, description, share image) render from the published config. Remove any hard-coded home content, keeping sensible defaults only for a brand-new install (a "starter" config seeded by a command and by the installer, marked as sample text that must be replaced; show a dashboard warning until the owner has edited and published).
- Fallbacks: if config is missing or invalid, show the starter layout and never a blank or broken page.
- Revalidation on publish, and a test that a published change appears on the storefront without a rebuild.
- Storefront e2e: change a banner in the admin and see it on the site, in English and Bangla; disabled sections do not appear; a controlled medicine in a featured row never shows.
- Keep the section markup simple and class names stable, because the next task will restyle the sections and add GSAP animation to them. Give every section a `data-section` attribute with its type.

## STEP 4: Docs and checks

- Update `docs/api.md`, `docs/decisions.md`, `docs/go-live-checklist.md` (the owner must replace the starter content and legal pages before going live; add a `pharmaflow:preflight` check for it) and `AGENTS.md`.
- Run lint, types, builds, the backend tests and both e2e suites, commit each step separately, and report what needs my decision.
