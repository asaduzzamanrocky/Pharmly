# Go-live checklist (for the shop owner)

This list is written for you, not for a programmer. Nothing here needs you to type code: where a programmer or the person who looks after the server must do something, it says **ask the server person**. Tick every box with a pen. **Do not open the shop to real customers until every box in parts A to H is ticked.** Keep this sheet: it is your record.

The computer can check many things by itself. Ask the server person to run `php artisan pharmaflow:preflight` and show you the table: every line must say **PASS** (a few may say WARN: for each WARN you decide on purpose, and write the decision at the bottom). Any **FAIL** means "not ready".

Date: ____ / ____ / ________   Shop: ______________________   Filled in by: ______________________

---

## A. The accountant (VAT and money) — about one meeting

Take the accountant a printout of Settings > Business, one receipt and one online-order invoice (the server person can print them).

- [ ] **VAT mode.** The accountant confirms: do our prices already **include VAT** (the default) or is VAT added on top? Our setting says: ______________
- [ ] **VAT rate per medicine.** The accountant confirms the VAT percentage for the medicines we sell (many medicines have their own rule). Written down: ______________
- [ ] **VAT on the delivery charge.** Today the home-delivery charge is its own line and is **not** part of the goods VAT. The accountant confirms that this is correct, or tells us what to change: ______________
- [ ] **Tax invoice or receipt.** The accountant confirms whether we may issue NBR "TAX INVOICE" (Mushak 6.3). Setting "Receipts are tax invoices": on / off.
- [ ] **BIN** typed in Settings > Business and checked against the registration certificate: ______________
- [ ] How **bKash / Nagad / card fees** and **refunds** are booked: ______________
- [ ] When all of the above are settled, tick **"The accountant has confirmed the VAT settings"** in Settings > Business (Admin only). The computer fails the check until you do.

## B. DGDA and the law

Ask the pharmacist-in-charge or a lawyer; write the answer next to each line.

- [ ] **Drug licence number** typed in Settings > Business and correct (it is printed in every storefront footer and on every invoice): ______________
- [ ] **Selling prescription medicines online.** Is it allowed for us, and under which conditions? Answer: ______________. The setting "Allow prescription medicines to be ordered online" stays **OFF** until this line says yes in writing.
- [ ] **Controlled medicines** (narcotic and psychotropic): the shop confirms they are **never sold online** and only at the counter with a prescription, the patient's details and the doctor's registration number.
- [ ] **The official controlled list is loaded.** Get the current list from DGDA (or the source they name) and load it in Admin > Inventory > Controlled List with "this is an official list" ticked and the source written (name and year). Until this is done the system holds back all imported medicines from the online shop on purpose. Source and date: ______________
- [ ] **Prescription images** are private health records: only the pharmacist and the Admin can open them, and each opening is logged. Confirm with the server person that no prescription file can be opened by a web address.
- [ ] **Privacy.** The shop has decided how long personal text is kept (Settings > Business: audit log, chat messages, closed requests, task notes). Written: ______________

## C. The medicine catalogue

- [ ] **The test catalogue is gone.** The ~22,000 medicines that were loaded while we were testing came from a file whose licence is **unknown**. They must not be used with customers. Ask the server person to wipe them and import the **verified list** that you have the right to use. Source of the verified list: ______________ Date imported: ______________
- [ ] **A sample of 30 medicines checked by a pharmacist** against the packs on the shelf: brand, strength, dosage form, strips per box, price. Mistakes found and fixed: ______
- [ ] **Pack sizes reviewed.** Admin > Inventory > Pack Sizes to Review is empty (or every line was decided by a pharmacist).
- [ ] **Medicines to sell online** chosen (Admin > Inventory > Medicines, or the bulk "Sell online" tool). Prescription-only medicines are switched on one by one, and only after line B2 allows it.
- [ ] **Demo data is gone.** There is no demo stock (the "pos:demo" medicines and batches) and no "SAMPLE" delivery zones. The computer checks this.
- [ ] Tick **"The medicine catalogue is the verified list"** in Settings > Business. The computer fails the check until you do.
- [ ] **Real stock entered** with real batch numbers and expiry dates (Receive Stock or Goods Received). A pharmacist counted at least the 50 fastest-moving medicines.

## D. Delivery

Skip this part if you will use pickup only at first. Then Settings > Delivery > "Use delivery zones" stays off and the flat delivery fee applies.

- [ ] Real **zones, delivery partners and rates** entered from the delivery price list (not the sample ones).
- [ ] District and area spellings checked (Settings > Locations > export, correct, import).
- [ ] The shop's own district is set (Settings > Branches).
- [ ] A test order to each kind of zone shows the right charge.

## E. Bangla

- [ ] **Bangla review done.** A Bangla speaker went through `docs/bangla-review.csv` (the rows marked "yes" first: medicine, dose, expiry, cash, VAT, refund, prescription and controlled-drug words), corrected the Bangla column and returned the file. Reviewer: ______________ Date: ______________
- [ ] The server person imported it (preview first, then apply) and no row was rejected.
- [ ] **Looked at on a real phone and a real counter PC:** the POS, a receipt (58 mm and 80 mm), the storefront home, product, cart and checkout pages, and an online invoice PDF. No cut-off words, no boxes where letters should be, medicine names and strengths unchanged.
- [ ] Decision on **Bangla numerals** (০-৯) in Settings > Business: on / off. (Off keeps 0-9 as the shop has today.)
- [ ] SMS texts in Bangla read by the reviewer: ______________

## F. Passwords and keys

- [ ] **The first Admin changed the password** at the first login (the system forces it). The default `password123` works nowhere.
- [ ] **Every staff member has their own account** and role (Cashier, Pharmacist, Manager, Delivery). Nobody shares a login. The seeded `admin@pharmaflow.test` account is renamed or given to a real person.
- [ ] **Every key and password was created new for this shop**, none copied from the test PC: database password, application key, privacy key, the Admin seed password. They are stored in a password manager (and the printed sealed envelope for the owner), **not** in chat, e-mail or a shared note.
- [ ] **Rotate everything that was ever used during testing**: if a payment, SMS, courier or AI key was ever pasted into a chat, a screenshot or a ticket, treat it as leaked and ask the provider for a new one. Keys used: ______________ Rotated on: ______________
- [ ] Two people know how to get into the server and the backups (the owner and one trusted person). Where the instructions are kept: ______________

## G. Backups and safety

- [ ] **Nightly backup** runs and the newest backup is under 24 hours old (the computer checks).
- [ ] **A copy leaves the server every day**, encrypted, to a place that is not the server. Where: ______________ (the computer checks that the copy job ran in the last 48 hours).
- [ ] **A restore was tested on another machine** and the numbers (medicines, sales, users) matched. Date: ______________ Done by: ______________ **Repeat every month**: first Monday, put it in the calendar.
- [ ] **Monitoring:** an uptime alert is set for the shop address, the admin address and the health address; a "backup older than 24 hours" alert exists; **someone's phone really rings** when it fires (test it once on purpose). Who gets the alert: ______________
- [ ] **Alerts:** `ALERT_EMAIL` set with a working mail service, so a failed backup, a stopped queue or a full disk sends a message (the server person runs `php artisan ops:check`); `php artisan backup:verify` says PASS. Who receives alerts: ______________
- [ ] Heartbeat: decided on / off. (Off by default: the server sends nothing anywhere unless you set a web address for it.)

## H. First-client acceptance test (with real things)

Do this with the shop's real till, a real thermal printer, the real shelf and real money, **before** the first customer. Two people: one sells, one watches and writes down.

- [ ] **A real sale at the counter.** Search a medicine by brand name and by the generic name; sell one **strip** and one **tablet**; take cash; print the receipt. Check on the printed receipt: shop name, address, phone, BIN, licence number, the correct medicine name and strength, quantity, VAT, total, change given. Receipt printed in English: ____ and in Bangla: ____ . Receipt number: ______________
- [ ] **Stock went down** by exactly what was sold (look at Stock Levels: boxes · strips · tablets).
- [ ] **A return** of that sale (Manager): the stock comes back to the same batch; the refund equals what was paid; the cash register shift shows it.
- [ ] **A prescription medicine at the counter:** the system asks for the pharmacist's confirmation. A **controlled** medicine asks for the patient, the doctor's name and registration number, and writes a line in the Controlled Drug Register.
- [ ] **Expired stock cannot be sold** (try, on purpose, with a batch that is expired or near expiry: expired is refused).
- [ ] **A shift:** open it with the cash in the drawer, sell, close it with the counted cash; the difference is ৳0 or explained.
- [ ] **A storefront order from a customer's phone:** sign up with your own number (a real SMS code arrives, see part I), order one medicine with **cash on delivery**, see it in Admin > Online Orders, confirm it, pack it, hand it over, mark delivered, then check the **PDF invoice** (English and Bangla).
- [ ] **A prescription order** (only if B2 allows it): upload a photo, the order waits "on hold", the pharmacist verifies it, then it can be confirmed.
- [ ] **A medicine the shop does not stock** is requested on the storefront; staff see it under Requests.
- [ ] **Backup and restore** once more with this real data (part G).
- [ ] The test sales and test orders made during this test are **returned / cancelled and written down**, so the books are clean for day one.
- [ ] Everyone who will use the system has done their own part of this test once: ______________

Tester: ______________ Date: ______________ Result: passed / failed (what failed): ______________

## I. Providers (do these after the shop works with cash and pickup; one at a time, in this order)

Each step has its own test and its own "undo" in `docs/deploy.md`, section 14. Tick a step only after a full normal day without problems.

- [ ] 1. **SMS** (needed so customers can verify their phone). The sending machinery is built and tested (queue, retries, limits, daily cost cap, no phone numbers or codes in logs). **What is still needed:** the SMS provider chosen, its official API documentation given to the developer (the provider's own connector is written from it), a sender ID approved, and the balance topped up. Then the server person runs `php artisan sms:estimate` (cost per message, English and Bangla: Bangla messages cost about 2.5 times more parts) and **you** say when to send ONE real test message to your own phone (`php artisan sms:test <your number> --confirm`). Until then the computer FAILS the SMS check, because verification codes would only be written to a log.
- [ ] 2. **bKash / SSLCommerz in the provider's test mode** (no real money).
- [ ] 3. **Live payments.** Only after the provider contract, the accountant's answer in A, and a code review. First a real 10 BDT order with your own wallet.
- [ ] 4. **Each courier** (Pathao, then Steadfast, then RedX) in test mode, then live, one at a time.
- [ ] 5. **WhatsApp / Messenger chat** and **AI** (optional; the AI only suggests, a person always approves).

## J. Decisions I still have to make (write the answer)

| Decision | Answer | Date |
|---|---|---|
| Which SMS provider? |  |  |
| Which payment provider(s)? |  |  |
| Server provider and where the off-server backups go? |  |  |
| May we sell prescription medicines online? (DGDA) |  |  |
| Bangla numerals on or off? |  |  |
| Pickup only at the start, or home delivery too? |  |  |
| If this software will ever be given or sold to another shop or put in a downloadable program: ask a lawyer about the licence of the PDF library (see `docs/licences.md`). |  |  |

## K. WARN lines I accepted on purpose

(Copy each WARN from the preflight table and write why it is fine for now.)

1. ______________________________________________
2. ______________________________________________
3. ______________________________________________

- [ ] **Medicine descriptions:** a pharmacist (or the Admin) has read and reviewed the descriptions of the most important generics before launch (Inventory > Medicine descriptions; start with "best-selling and stocked first"; the openFDA drafts are US label text and must be read and corrected). Until a text is reviewed, customers see only the catalogue facts and "Ask the pharmacist". The preflight WARN `medicine descriptions` shows the share of stocked medicines with a reviewed text. Photos: only pictures taken by the shop or supplied with written permission (keep the permission); the "Photos missing" report lists what is left.
- [ ] **Pictures:** every shown picture is your own, supplied with written permission (kept in your records) or openly licensed. Review the waiting queue (Inventory > Picture review) and approve only what shows exactly that medicine; when in doubt, reject. Leave DailyMed off unless a lawyer cleared it in writing. If you allow CC BY or CC BY-SA, check the credit line shows under the picture.
- [ ] **Image worker (if you use it):** only hosts you have permission for are in `allowed-hosts.txt`, each sheet row has a real permission or licence note and you keep the proof; the upload page is off, or reachable only through SSH.
- [ ] **Prices:** the Admin setting "selling price above the catalogue MRP needs a Manager and a reason" (`enforce_mrp_cap`) stays ON unless the accountant or a lawyer says otherwise.
- [ ] **Storefront content:** the sample starter storefront is replaced: Storefront > Home page and Header and footer edited (Bangla filled in where the shop wants it), Theme and sharing set by an Admin, and **Published** (the dashboard warning and the preflight check `storefront content` clear). The legal pages (Settings > Content pages) are replaced and reviewed. Optional: `STOREFRONT_REVALIDATE_SECRET` / `REVALIDATE_SECRET` set so a publish shows at once.
- [ ] **Shop basics:** Settings > Shop identity filled in (name, phone, WhatsApp, address, hours, DGDA licence, logo); all eight content pages edited and marked reviewed by an Admin (the sitemap lists only reviewed pages); `/robots.txt`, `/sitemap.xml` and a shared home page card checked on the real domain (docs/deploy.md 7b).

---

**Go-live decision:** all boxes in A to H ticked, preflight shows no FAIL.   Signed: ______________   Date: ______________


## Public Medicine directory (owner)

The directory is **off** until you turn it on. Before you do, in this order:

1. Load the **official controlled list** (Inventory > Controlled list, marked official). This lifts the ordering gate and is the proper fix. Until then the directory can only show the catalogue as information through the interim switch (below).
2. Confirm the **licence and accuracy of the catalogue data** (docs/licences.md). Until you do, leave "Directory verified" OFF: every directory page stays hidden from search engines and has no sitemap.
3. Decide on **catalogue prices** ("Show catalogue prices in the directory", default OFF): the test catalogue's prices are unverified. The shop always shows the real shop price.
4. Optional interim step: "Show unverified catalogue as information only" (Storefront > Medicine directory). It hides everything on the controlled list and everything matching a built-in screen of international schedule names. **The screen is not the Bangladesh list.** Ask a pharmacy lawyer before using it with the public. It never enables ordering or requests.
5. Write the title, intro and disclaimer (English and Bangla) and pick the hero picture; add a "Medicine directory" link to the header or footer menu (Storefront > Header and footer): it shows only while the directory is on.
6. Have a pharmacist review the most important generic descriptions (Inventory > Medicine descriptions): the directory shows reviewed text only.
7. Turn "Show the directory" on. Check Inventory > Controlled list: the banner shows how many medicines are visible, hidden as controlled, hidden by the gate and hidden by the screen.
8. Only when 1 and 2 are done: turn "Directory verified" on, then submit `/sitemap.xml` to the search engines.

## The client demo is NOT production

The client demo (docs/demo-windows.md) is a separate, fake-data setup on the owner's PC behind a free quick tunnel. It is not a launch and none of its settings count toward this checklist: its database is called `pharmaflow_demo`, its env file is `deploy/demo/.env.demo`, its preflight shows FAIL lines on purpose (HTTPS, backups, SMS, demo zones), and it must never hold real patient, prescription, order or stock data. For the real launch follow docs/deploy.md and the lists above.
