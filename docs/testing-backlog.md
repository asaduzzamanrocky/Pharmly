# Testing backlog

Tests that were deliberately **not written yet** while building ("syntax checks only" mode). Part F
(full testing) writes and runs them. Each item says what to prove. Existing tests were run after each
step only as a regression check.

## VAT mode (prices_include_vat)
- `Vat::line`: inclusive and exclusive, rates 0 / 5 / 15, odd paisa rounding; `net + tax = gross` always.
- POS sale with prices inclusive (default): total equals the sum of prices, `sale_items.line_total` is the
  net amount, `tax_amount` the VAT inside it, `sales.prices_include_vat` is true.
- Same sale with the setting off: VAT added on top (the old behaviour), flag false.
- Flipping the setting after a sale does not change that sale, its receipt data or its return refund.
- Return of an inclusive-VAT sale refunds exactly the price paid (with and without a bill discount, partial returns).
- Online order quote and order in both modes; `orders.prices_include_vat` stored; the storefront quote returns the flag.
- `PUT /settings/business` saves `prices_include_vat` and `tax_invoice_enabled` as "1"/"0".
- Receipt (admin, Playwright): title "Receipt" by default, "TAX INVOICE" when `tax_invoice_enabled`; item lines show the
  price paid in inclusive mode; the note "Prices include VAT" appears.

## Store search (typo tolerance)
- `GET /store/products?search=paracetmol` finds Paracetamol; a controlled, offline, inactive or out-of-stock medicine
  never appears even when its name is the closest match; multi-word search; very short terms (under 3 letters) do not use typo matching.

## Store accounts, OTP and password reset
- Register creates an unverified account; a shop customer with the same phone is untouched, not linked, and `me/history` says `linked:false`.
- Registering again on an unverified number replaces it and revokes its old tokens; on a verified number it is refused.
- OTP: 6 digits; valid for 5 minutes (use `Carbon::setTestNow`); the 5th wrong try burns the code even if the 6th is right;
  a code works once; a new code cancels the older one; the 4th request in 10 minutes is refused; hash only stored (no plain code in the table).
- The fake driver writes the code to the log (assert with `Log::spy()` or a log handler).
- Verify links the shop customer (same phone) and `me/history` then lists that customer's sales; a different phone stays unlinked.
- Placing an order with an unverified account: 403 `phone_not_verified`, nothing created; after verifying it works.
- Password reset: `forgot` answers the same for unknown and known numbers; reset needs the `reset` code (a `verify` code does not work);
  reset revokes old tokens, marks the phone verified, new password works, old one does not.
- Rate limits: `otp/send`, `forgot` (5 per minute) return 429 on the 6th call.
- Migration: an old `customers.password` row becomes an unverified `store_accounts` row with its addresses, orders and prescriptions moved (run against a copy of a populated database).
- Storefront (Playwright): sign-up leads to /verify; code from the log verifies; checkout banner for unverified; forgot/reset pages.

## Online refunds ("Mark refunded")
- Only an order with payment status `refund_due` can be refunded; paid-and-delivered, unpaid and already refunded orders are refused (422).
- Manager and Admin only (Pharmacist, Cashier, Delivery get 403); non-cash methods need a reference; cash does not.
- Creates exactly one `order_refunds` row for the full order total, sets payment status `refunded`; a second call is refused.
- `GET /online-orders/refunds?from=&to=` sums refunds in the shop-timezone date range and is Manager/Admin only.
- Cancel paid online order, then refund: end-to-end with the admin dialog (Playwright).
