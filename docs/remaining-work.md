# Remaining work, grouped by who must act

Made from `php artisan pharmaflow:preflight --no-network` on the development PC on 2026-12-01 (PASS 14, FAIL 24, WARN 6) plus the open decisions in docs/decisions.md. On a development PC many "FAIL" lines are expected (local URLs, root database user, demo data): they are listed under the person who clears them on the production server. After each action run the preflight again; go live only when it shows no FAIL (docs/go-live-checklist.md).

## Do this first (new on 2026-12-01)

- **Back up, then run `php artisan migrate`** on the development database (three new migrations: picture review, saved cart, webhook events). Until then the medicine-picture pages and the saved cart do not work on that database, and the preflight shows FAIL `migrations` and WARN `photo coverage`.
- New WARN `medicine descriptions` and `photo coverage` are normal until a pharmacist reviews descriptions and photos are added.

## Owner (the shop owner)

1. APP_ENV is "local", not production: set `APP_ENV=production` on the live server (FAIL `APP_ENV`).
2. APP_DEBUG is on: set `APP_DEBUG=false` on the live server (FAIL `APP_DEBUG`).
3. The BIN is empty: enter it in Settings > Shop identity (FAIL `BIN`).
4. The DGDA drug licence number is empty: enter it in Settings > Shop identity; it shows in every storefront footer (FAIL `DGDA licence`).
5. Eight content pages (about, contact, delivery, returns, privacy, terms, prescription policy, FAQ) are still template text: edit them, and an Admin marks each as reviewed (FAIL `content pages`).
6. The online store still shows the sample starter content: edit Storefront > Home page and Header and footer, set the theme, and publish (FAIL `storefront content`).
7. The seeded admin still has the default password: change it at first login on the live server (FAIL `default admin password`).
8. The controlled list is not loaded from an official source: load the official DGDA list (Inventory > Controlled List, marked official) (FAIL `controlled list`).
9. 22,671 imported medicines are hidden from the online store until the official controlled list is loaded (FAIL `catalogue review`); then choose which medicines are sold online and switch them on in bulk.
10. The development test catalogue is not the verified list: wipe it, import the verified catalogue and tick "catalogue verified" in Settings > Business (FAIL `catalogue verified`).
11. Ten demo stock batches from `pos:demo` exist: ask for the cleanup step and confirm before they are removed; real stock is received through Receive Stock (FAIL `demo stock`).
12. Decide whether prescription medicines may be sold online (`online_rx_enabled` stays off until DGDA confirms) and whether the sample delivery zones are replaced with the real zones and rates from the delivery price list.
13. Choose the SMS provider and give its official API documentation and a test account (no provider is chosen yet; see "SMS provider" below).
14. Decide on the optional items: the desktop / offline edition (docs/desktop-plan.md, section 12), and whether the two accidentally committed prompt files `docs/prompts/storefront-editable.md` and `storefront-schon-restyle.md` stay in the repository.
15. Pay for or arrange: the domain and server, a code-signing certificate and a lawyer's hours if the desktop edition goes ahead (docs/desktop-plan.md).

## Accountant

1. Confirm whether "prices include VAT" (the default) is right, and how VAT applies to the delivery charge; then tick "The accountant has confirmed the VAT settings" in Settings > Business (FAIL `VAT confirmed`).
2. Confirm the receipt / "TAX INVOICE" wording and the BIN format used on invoices.

## DGDA or a pharmacy lawyer

1. Confirm the rules for selling prescription-only medicines online before `online_rx_enabled` is turned on (docs/decisions.md, AGENTS.md section 8).
2. Confirm that controlled medicines stay in-store only, and supply or confirm the official controlled list and its licence to store it.
3. Review the legal page texts (privacy, terms, returns, prescription policy) and the retention periods for prescription images, customer phones and chat text; also the controlled-drug register export for DGDA.
4. Licences (docs/licences.md): the mPDF GPL-2.0 question for any desktop bundle, trademark use of bKash, Nagad and courier names, the licence of the medicine catalogue.

## SMS provider

1. No SMS gateway class exists yet: `MESSAGE_DRIVER=sms` has no gateway until the provider's official API documentation arrives (FAIL `SMS driver`, `MESSAGE_DRIVER` is "fake").
2. Provide an account, sender ID, API key (kept only in `.env`), the price per SMS and Bangla (Unicode) support, and the delivery-report method (callback or lookup).
3. Run `php artisan sms:test --confirm` (one real SMS to the owner's own number) only when the owner says so.

## Payment and courier providers (bKash, Nagad, SSLCommerz, Pathao, Steadfast, RedX)

1. The gateway and courier drivers are written only against sandbox documentation and are unverified (Nagad least certain): each needs sandbox credentials and a real test run (WARN `payment and courier drivers`).
2. Courier status webhooks are not built: Pathao, Steadfast and RedX publish no webhook documentation (searched 2026-12-01): ask each for it. Payment notifications are built for bKash and SSLCommerz (off by default, never run against a sandbox); Nagad publishes none.
3. Nagad needs a fixed server IP (docs/deploy.md section 13).

## Developer (me or the next developer)

1. Production server configuration (when the server exists): HTTPS URLs and real domains, `SESSION_SECURE_COOKIE=true`, `SANCTUM_STATEFUL_DOMAINS` set to the admin domain only, a dedicated database user and a long password, a backup folder that is writable, the nightly backup with an off-server copy, the queue worker under Supervisor and the every-minute scheduler (FAILs `HTTPS URLs`, `public domains`, `secure cookies`, `Sanctum domains`, `database user`, `database password`, `backup folder`, `last backup`, `off-server backup`, `queue worker`, `scheduler`; docs/deploy.md sections 3 to 10).
2. Optional: set `STOREFRONT_REVALIDATE_SECRET` and `REVALIDATE_SECRET` so a published storefront change shows at once (WARN `storefront refresh`).
3. Set `CHAT_CHANNEL_DRIVER` and `AGENTS_DRIVER` to real drivers when WhatsApp / Messenger chat and the AI agents are launched (WARN `chat driver`, `AI driver`; needs the owner's keys).
4. When the SMS documentation arrives, build the connector from the tested template (docs/sms-connector.md); verify the payment and courier drivers and the two webhooks against sandboxes (then add them to `store.verified_drivers`).
5. Run `tools/db/check-mysql.sh` against the real MySQL 8 (nothing has been run on MySQL 8; set log_bin_trust_function_creators=1 for the triggers). Run the MySQL trigger SQL on the real MySQL 8 (it passes on MariaDB 10.4 and SQLite only); XAMPP's own MariaDB on the development PC needs the manual start command in docs/setup.md.
6. On the server: ALERT_EMAIL, HEALTH_TOKEN and an outside uptime check (alerts and backup:verify are built); encrypted off-site backups; Bangla for the admin screens that still show English: the screens now use every approved text; the rest waits for a Bangla speaker to review `docs/bangla-review.csv`.
7. Customer dues shown to linked accounts (open Phase 4 item); real SMS delivery reports start working once the connector implements them (the route is built).

## Medicine pictures: still to do

- Owner: ask manufacturers and distributors for picture sets (keep their written permission), import them with Inventory > Import images (ZIP), and take photos while receiving; the "Photos missing" report lists what is left. Open sources will cover very few Bangladeshi brands.
- Owner: enter the fetch contact if you want to use the open-licence fetch; decide on CC BY / CC BY-SA (credit lines).
- Pharmacy lawyer: confirm the CC BY-SA attribution is enough for resized copies, and only then consider DailyMed.
- Developer: after pulling this version run `php artisan migrate` on each database (take a backup first).
- Developer: try `tools/image-worker/install-ubuntu.sh` and the systemd units on a real Ubuntu server (only syntax-checked on Windows).

## Storefront redesign: still to do

- Confirm the Hidophin licence allows web embedding and use for several clients (docs/licences.md); keep the repository private until then.
- OTP-only sign-in and OTP-protected tracking (after a real SMS gateway exists).
- Consent-based analytics, if the owner wants any.

See docs/audit-report.md (2026-11-22) for the full checklist with proof and the next ten steps in order.

## Medicine directory: still to do

- Owner: load the official controlled list, confirm the catalogue licence and accuracy, decide on catalogue prices, then turn the directory on and, last, mark it verified (docs/go-live-checklist.md "Public Medicine directory").
- Pharmacy lawyer: confirm that showing the unverified catalogue as information only (the interim switch) is acceptable, and review the interim screen file; replace it by the official list.
- Pharmacist: review the most important generic descriptions; the directory shows reviewed text only.
- Developer: a Bangla review of the new directory texts (docs/bangla-review.csv, English only for now); the filter lookups for generics and manufacturers are prefix-only.
