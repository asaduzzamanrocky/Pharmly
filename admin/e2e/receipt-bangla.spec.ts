import { expect, test } from "@playwright/test";
import { buildReceiptHtml, type ReceiptSale } from "../src/lib/receipt";
import { FALLBACK_SETTINGS } from "../src/lib/settings";

// The Bangla receipt: labels from the receipt dictionary, the embedded Bangla font, medicine names / strengths / numbers untouched,
// Bangla numerals only when the shop setting asks for them.

const sale = {
  invoice_no: "INV-2026-000123",
  created_at: "2026-11-20T04:30:00Z",
  subtotal: "190.48",
  tax_total: "9.52",
  prices_include_vat: true,
  discount: "0.00",
  total: "200.00",
  amount_paid: "500.00",
  change_given: "300.00",
  items: [
    {
      line_no: 1, sale_unit: "strip", unit_size: 10, base_qty: 20, unit_price: "1.00", tax_amount: "9.52", tax_rate: "5.00", line_total: "190.48",
      medicine: { name: "Napa Extra", strength: "500 mg" },
    },
  ],
  payments: [{ method: "cash", amount: "500.00", reference: null }],
  cashier: "Rahim",
} as unknown as ReceiptSale;

const settings = { ...FALLBACK_SETTINGS, shop_name: "Rahman Pharmacy", shop_phone: "01712345678", bin: "000123456-0101", licence_no: "DGDA-777" };

test("a Bangla receipt uses the Bangla labels and embeds the Bangla font; English does not", () => {
  const bn = buildReceiptHtml(sale, settings, { width: "80", lang: "bn" });
  expect(bn).toContain('<html lang="bn">');
  expect(bn).toContain("রসিদ");               // title
  expect(bn).toContain("সর্বমোট");            // grand total
  expect(bn).toContain("@font-face");
  expect(bn).toContain("/fonts/HindSiliguri-Regular.ttf");
  expect(bn).toContain("'Hind Siliguri'");

  const en = buildReceiptHtml(sale, settings, { width: "80", lang: "en" });
  expect(en).toContain("RECEIPT");
  expect(en).not.toContain("@font-face");
  expect(en).not.toContain("Hind Siliguri");
});

test("medicine name, strength, phone, BIN, licence, invoice number and every amount are the same in both languages", () => {
  const bn = buildReceiptHtml(sale, settings, { width: "58", lang: "bn" });
  const en = buildReceiptHtml(sale, settings, { width: "58", lang: "en" });
  for (const keep of ["Napa Extra 500 mg", "01712345678", "000123456-0101", "DGDA-777", "INV-2026-000123", "Rahman Pharmacy"]) {
    expect(bn, keep).toContain(keep);
    expect(en, keep).toContain(keep);
  }
  const amounts = (h: string) => h.match(/৳[\d,]+\.\d{2}/g);
  expect(amounts(bn)).toEqual(amounts(en));
  expect(amounts(bn)?.length).toBeGreaterThan(3);
});

test("Bangla numerals only when the setting is on, and never in names, strengths, phone numbers or the invoice number", () => {
  const off = buildReceiptHtml(sale, { ...settings, bangla_digits: "0" }, { width: "80", lang: "bn" });
  expect(off).not.toMatch(/[০-৯]/);

  const on = buildReceiptHtml(sale, { ...settings, bangla_digits: "1" }, { width: "80", lang: "bn" });
  expect(on).toContain("৳২০০.০০");
  for (const keep of ["Napa Extra 500 mg", "01712345678", "000123456-0101", "DGDA-777", "INV-2026-000123"]) expect(on, keep).toContain(keep);
  expect(on).toContain("font-size: 10px");   // numbers in the style block are untouched

  const en = buildReceiptHtml(sale, { ...settings, bangla_digits: "1" }, { width: "80", lang: "en" });
  expect(en).not.toMatch(/[০-৯]/);          // English receipts always keep 0-9
});

test("the embedded font really loads in a browser", async ({ page }) => {
  const html = buildReceiptHtml(sale, settings, { width: "80", lang: "bn" });
  await page.goto("/login");                  // same origin as the print window, so /fonts/... resolves
  const result = await page.evaluate(async (doc) => {
    document.open();
    document.write(doc);
    document.close();
    await document.fonts.load("16px 'Hind Siliguri'", "রসিদ");
    await document.fonts.ready;
    return { loaded: [...document.fonts].filter((f) => f.family.includes("Hind Siliguri") && f.status === "loaded").length, check: document.fonts.check("16px 'Hind Siliguri'", "রসিদ") };
  }, html);
  expect(result.loaded).toBeGreaterThan(0);
  expect(result.check).toBe(true);
});
