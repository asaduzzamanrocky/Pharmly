# Task: restyle the storefront to the "Schön" look, with GSAP animation

The design reference is the Envato HTML template "Schön" in `design-reference/schon-template.zip` (Bootstrap 3 + jQuery + slick; its pages are in the `placeholder/` folder inside the zip). It is a furniture shop, so we take its LOOK, not its content.

Do the work in steps. Stop after each step, report, and wait for me to say "continue". Never call real paid services. Follow AGENTS.md.

## Hard rules

1. **Presentation only.** Do not change API contracts, business rules, stock logic, prices, delivery or request logic. Every existing feature and every test must keep working. Update e2e selectors only where the page structure changed, and add `data-testid` attributes so tests do not depend on styling.
2. **Reimplement, do not copy.** Unzip the template into `design-reference/schon/` and add `design-reference/` to `.gitignore` (it is licensed material and must never be committed or shipped). Rebuild the look in the storefront with React + Tailwind. Do NOT copy the template's CSS, JS, fonts, icons or images into the storefront. Do NOT use Bootstrap 3, jQuery, slick or particles. No furniture words or images anywhere.
3. **Fonts:** Montserrat for Latin text and the existing Hind Siliguri for Bangla, both self-hosted through `next/font` (no runtime calls to Google), matching the existing CSP.
4. **Colour:** the template accent is coral `#ff6060`. Put brand colours in CSS variables (`--brand`, `--brand-contrast`, plus neutrals from the template: `#494949`, `#868686`, `#f6f6f6`) so each shop can recolour from the shop-identity settings if they exist. Keep sufficient contrast (WCAG AA) for text on every brand colour, and show stock status with text and an icon, never colour alone.
5. **No template images.** Use the existing placeholder by dosage form for medicines, the shop's own logo from settings, and neutral SVG/CSS shapes for banners.
6. Keep English and Bangla working everywhere. Check long Bangla text at 360 px width: nothing cut off, no sideways scroll.

## STEP 1: Foundation

- Add `gsap` and `@gsap/react` (GSAP is free for commercial use under its standard licence; note the licence link in `docs/licences.md`).
- Build the shared layout in the template's style: a header with logo, main navigation, search, cart icon with count and a language switch; a mobile drawer menu; a footer with shop details, links to the content pages, delivery and prescription notices; a calm top bar with the shop phone/WhatsApp.
- Typography scale, spacing, buttons, badges (In stock / Low stock / Out of stock, Request, Controlled "in store only"), cards and form fields, as reusable components.
- A `motion` helper module: registers GSAP plugins once, loads GSAP with a dynamic import so it is not in the first page bundle where possible, and exposes `useReveal`, `useStagger` and `useHeaderShrink` hooks built on `useGSAP` with proper cleanup.

## STEP 2: Pages, using these template pages as the visual reference

| Our page | Template reference |
|---|---|
| Home | `homepage1.html` (header, hero, tabbed product rows: Featured / New / Most requested, category tiles) |
| Medicine list with filters | `product-grid-view.html` (filter sidebar: category, brand, generic, stock status; sort; pagination capped at 100 pages) |
| Medicine detail | `product-detail.html` (placeholder gallery by dosage form, stock badge, price, pack selector, alternatives as tabs or a row, Request button, call/WhatsApp button) |
| Cart | `order-shopping-cart.html` |
| Checkout | `order-checkout.html` (address with division/district/area picker, delivery charge and time, COD, prescription upload, order summary) |
| Order tracking and order page | `ordertracking.html` |
| Login / register / OTP | `loginpage.html`, `registerpage.html` |
| About, Contact, FAQ, content pages | `about-us.html`, `contact-us.html`, `faq.html` |
| Not found / error | `404-page.html` |

Home content for a pharmacy: hero with the shop name and a prominent search box; strip with licensed-pharmacy details, delivery information and phone/WhatsApp; category tiles; "Can't find your medicine? Request it" banner; most requested items; footer. Do not build blog, coming-soon, newsletter popup, wishlist or the other nine home variants.

## STEP 3: GSAP animation (tasteful, fast, accessible)

- **Home hero:** an entrance timeline for heading, text and search box (opacity and translate only), once per visit.
- **Scroll reveals:** sections and product cards fade and rise with `ScrollTrigger`, `once: true`, with a small stagger. Content must be visible without JavaScript and must never cause layout shift: animate `transform` and `opacity` only, never width, height or position. Do not hide content before hydration in a way that leaves it invisible if animation fails.
- **Header:** shrinks and gains a shadow after a small scroll; the mobile drawer opens and closes with a GSAP timeline and traps focus.
- **Product cards:** subtle hover lift and image zoom (pointer devices only).
- **Add to cart:** a small "fly to cart" micro-animation and a cart badge bump. Request and OTP buttons get a short success state.
- **Filters and pagination:** animate the grid only on first load and page change, not on every keystroke or filter click.
- **Cart, checkout, prescription upload and OTP pages: no decorative animation**, only button and validation feedback. These pages must stay calm and fast.
- No scroll hijacking and no smooth-scroll libraries.
- Respect `prefers-reduced-motion` with `gsap.matchMedia()`: with reduced motion, show everything immediately with no movement. Configure Playwright with `reducedMotion: 'reduce'` so e2e tests are stable.
- Pause animations when the tab is hidden; kill every tween and ScrollTrigger on unmount; call `ScrollTrigger.refresh()` after images and fonts load.

## STEP 4: Quality checks

- Run Lighthouse (mobile and desktop) on home, medicine list, medicine detail and checkout and report the scores. Targets: accessibility 95 or more, performance 80 or more on mobile for home and detail. If performance is below target, fix the largest causes (bundle size, fonts, image sizes, animation work) and report what you changed.
- Check at 360, 768 and 1280 px in English and Bangla, with screenshots saved to `docs/screenshots/` (not committed if large).
- Keyboard navigation and focus styles work everywhere; the drawer, filters and forms have labels.
- Update the Playwright e2e specs for the new structure (storefront: catalogue, out-of-stock alternatives, request with OTP, area charge, no-delivery fallback, COD order with delivery line, Bangla switch, reduced-motion run). All must pass.
- Update `docs/decisions.md`, `AGENTS.md` and `docs/licences.md` (GSAP; the template is design reference only and is not shipped).
- Run lint, types, the production build, the backend tests and both e2e suites. Commit each step separately and report with the Lighthouse numbers and anything that needs my decision.
