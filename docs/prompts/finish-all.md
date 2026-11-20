# Task: finish all remaining code work in one run ("autopilot")

Read AGENTS.md and the prompt files named below. Do all the work in this file in order, without waiting for my "continue" between steps. Keep going until everything is done, or until one of the STOP conditions below happens.

## Work order

1. `docs/prompts/storefront-shop-basics.md`, Steps 4, 5, 6 and 7 (Steps 0 to 3 are done and committed). Also add the missing e2e specs that earlier steps deferred: admin shop identity, admin content pages, admin medicine photo upload and bulk photos, and order tracking.
2. `docs/prompts/storefront-editable.md`, Steps 1 to 4.
3. `docs/prompts/storefront-schon-restyle.md`, Steps 1 to 4 (its first hard rule says to stop if the editable work is not finished; it will be).
4. Regenerate `docs/bangla-review.csv` with every new English string from all of the above (English only; do not write or apply any Bangla), flagged first where medical or financial.
5. `docs/prompts/` desktop plan: create `docs/desktop-plan.md` only (plan only, no app code) using NativePHP Desktop + SQLite, covering: what runs locally and what stays on the server, SQLite changes, a static admin export calling the local API, the sync design with conflict rules (stock stays the sum of movements, never overwrite), receipt printer, barcode scanner and backups, installer, code signing, auto-update, licence check, a clean-Windows-PC offline test checklist, risks and what I must decide or pay for. Evaluate the PDF licence (mPDF is GPL-2.0): recommend Chromium print-to-PDF inside the desktop app and list what needs a lawyer.
6. Final acceptance: run `pharmaflow:preflight` and write `docs/remaining-work.md` that lists every remaining FAIL and WARN grouped by WHO must act (owner, accountant, DGDA or pharmacy lawyer, SMS provider, payment/courier provider, developer), with one plain sentence each on what to do.

## Rules while working

- Follow every rule in the referenced prompt files and in AGENTS.md. Presentation work must not change business rules, stock, money, delivery or request logic. Never call a real paid service; use fake and sandbox drivers only. Never send a real SMS.
- After EACH step: run lint, types, builds, the backend tests and the e2e suites that the step touches, commit the step on its own with a clear message, and append one line to `docs/progress.md` (date, step, commit id, result). At the end of EACH numbered work item above run BOTH full e2e suites, then `git push` (plain push to `origin master`, never force, never `--mirror`). If the push asks for a login you cannot complete, keep working and tell me at the end.
- Keep AGENTS.md section 9 ("Next step") current so that if the session stops, a fresh session can resume with "Continue from docs/progress.md and AGENTS.md section 9".
- Keep `git status` clean at every commit. Never commit `.env` files, `design-reference/`, `data/import/`, backups or SQL dumps. Run the secret scan before each push.

## STOP conditions (stop and report instead of continuing)

- A test, build or lint check still fails after two honest attempts to fix the cause (never skip, disable or weaken a test to get green).
- A decision that touches real money, deleting real data, legal or regulatory meaning (controlled drugs, prescriptions, VAT, retention), or a paid service. Write the decision and your recommendation in `docs/remaining-work.md` and stop only if you cannot continue without it; otherwise choose the safe default, record it in `docs/decisions.md` and continue.
- Anything that needs my credentials or a real provider.
- Free disk space below 2 GB (this PC has had disk trouble).

## Final report

When everything is done (or stopped), report: what was built, the commit ids, the test and Lighthouse results, `docs/remaining-work.md` in short, and anything you stopped on.
