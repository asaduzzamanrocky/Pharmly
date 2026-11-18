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
